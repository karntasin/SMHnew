<?php

namespace App\Http\Controllers\Quality;

use App\Http\Controllers\Controller;
use App\Models\QualityMedicalChecklistTemplate;
use App\Models\QualityMedicalEquipmentProfile;
use App\Models\QualityMedicalInspection;
use App\Models\QualityMedicalSetting;
use App\Services\Quality\QualityMedicalEquipmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class QualityMedicalEquipmentController extends Controller
{
    public function __construct(
        protected QualityMedicalEquipmentService $service
    ) {}

    /**
     * Dashboard ภาพรวมงานเครื่องมือแพทย์
     */
    public function dashboard(): Response
    {
        $metrics = $this->service->getDashboardMetrics();

        return Inertia::render('Quality/MedicalEquipment/Dashboard', [
            'metrics' => $metrics,
        ]);
    }

    /**
     * ทะเบียนเครื่องมือแพทย์
     */
    public function index(Request $request): Response
    {
        $filters = [
            'q' => $request->query('q', ''),
            'risk_level' => $request->query('risk_level', ''),
            'device_category' => $request->query('device_category', ''),
            'status' => $request->query('status', ''),
        ];

        $profiles = $this->service->getPaginatedProfiles($filters, perPage: 25);

        $categories = QualityMedicalEquipmentProfile::query()
            ->whereNotNull('device_category')
            ->distinct()
            ->orderBy('device_category')
            ->pluck('device_category')
            ->values();

        $metrics = $this->service->getDashboardMetrics();

        return Inertia::render('Quality/MedicalEquipment/Index', [
            'profiles' => $profiles,
            'filters' => $filters,
            'categories' => $categories,
            'metricsSummary' => $metrics['summary'],
            'actionAlerts' => $metrics['action_alerts'],
        ]);
    }

    /**
     * รายละเอียดเครื่องมือและประวัติการตรวจสอบ
     */
    public function show(int $id): Response
    {
        $profile = QualityMedicalEquipmentProfile::with([
            'asset.line',
            'defaultTemplate',
            'inspections.inspector:id,name',
            'inspections.template:id,name',
        ])->findOrFail($id);

        $masterPartsJson = QualityMedicalSetting::get('master_maintenance_parts', '[]');
        $masterParts = json_decode($masterPartsJson, true) ?: [];

        return Inertia::render('Quality/MedicalEquipment/Show', [
            'profile' => $profile,
            'asset' => $profile->asset,
            'inspections' => $profile->inspections,
            'masterParts' => $masterParts,
        ]);
    }

    /**
     * ดึงรายชื่อผู้ใช้ในระบบทั้งหมดสำหรับเลือกลงชื่อผู้ตรวจ
     */
    private function getUsersList(): array
    {
        return \App\Models\User::query()
            ->orderBy('name')
            ->get(['id', 'name', 'position', 'department_id'])
            ->map(fn (\App\Models\User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'position' => $u->position,
                'label' => $u->name . ($u->position ? " ({$u->position})" : ''),
            ])
            ->values()
            ->toArray();
    }

    /**
     * สแกน QR Code เข้าดูข้อมูลและตรวจเช็ค (Mobile-Friendly - Public Route)
     */
    public function scan(string $token): Response
    {
        $profile = QualityMedicalEquipmentProfile::with([
            'asset.line',
            'defaultTemplate',
            'inspections.inspector:id,name',
        ])->where('qr_token', $token)->firstOrFail();

        $templates = QualityMedicalChecklistTemplate::where('is_active', true)->get();

        return Inertia::render('Quality/MedicalEquipment/Scan', [
            'profile' => $profile,
            'asset' => $profile->asset,
            'templates' => $templates,
            'recentInspections' => $profile->inspections->take(5)->values(),
        ]);
    }

    /**
     * แบบฟอร์มตรวจเช็คแยกเฉพาะสำหรับ Mobile Scan (ไม่ต้อง Login)
     */
    public function scanInspectForm(string $token): Response
    {
        $profile = QualityMedicalEquipmentProfile::with([
            'asset',
            'defaultTemplate',
        ])->where('qr_token', $token)->firstOrFail();

        $templates = QualityMedicalChecklistTemplate::where('is_active', true)->get();
        $users = $this->getUsersList();
        $currentUser = Auth::user();

        return Inertia::render('Quality/MedicalEquipment/ScanInspect', [
            'profile' => $profile,
            'asset' => $profile->asset,
            'templates' => $templates,
            'defaultTemplateId' => $profile->default_template_id ?: ($templates->first()?->id),
            'users' => $users,
            'currentUserId' => $currentUser?->id,
            'currentUserName' => $currentUser?->name ?: '',
        ]);
    }

    /**
     * บันทึกผลการตรวจเช็คจาก Mobile Scan (Public Route)
     */
    public function storeScanInspection(Request $request, string $token): RedirectResponse
    {
        $profile = QualityMedicalEquipmentProfile::where('qr_token', $token)->firstOrFail();

        $validated = $request->validate([
            'inspection_type' => ['required', 'string', 'in:pm,routine,calibration,battery_gasket,emergency'],
            'inspection_date' => ['required', 'date'],
            'inspector_id' => ['nullable', 'integer', 'exists:users,id'],
            'inspector_name' => ['required', 'string', 'max:191'],
            'template_id' => ['nullable', 'integer', 'exists:quality_medical_checklist_templates,id'],
            'overall_result' => ['required', 'string', 'in:pass,fail,conditional_pass,needs_repair'],
            'checklist_results' => ['nullable', 'array'],
            'action_battery_replaced' => ['nullable', 'boolean'],
            'action_gasket_replaced' => ['nullable', 'boolean'],
            'action_calibrated' => ['nullable', 'boolean'],
            'replaced_part_ids' => ['nullable', 'array'],
            'findings' => ['nullable', 'string', 'max:3000'],
            'recommendations' => ['nullable', 'string', 'max:3000'],
            'photo' => ['nullable', 'image', 'max:15360'],
            'photo_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $photo = $request->file('photo');
        $inspectorUser = !empty($validated['inspector_id']) 
            ? \App\Models\User::find($validated['inspector_id']) 
            : Auth::user();

        if ($inspectorUser && empty($validated['inspector_name'])) {
            $validated['inspector_name'] = $inspectorUser->name;
        }

        $this->service->recordInspection($profile->id, $validated, $photo, $inspectorUser);

        return redirect()->route('quality.medical-equipment.scan.show', ['token' => $token])
            ->with('success', 'บันทึกผลการตรวจสอบและอัปเดตวันครบกำหนดเรียบร้อยแล้ว');
    }

    /**
     * แบบฟอร์มเข้าเช็คลิสต์ตรวจสอบและบำรุงรักษา (Desktop/Admin)
     */
    public function inspectForm(int $id): Response
    {
        $profile = QualityMedicalEquipmentProfile::with([
            'asset',
            'defaultTemplate',
        ])->findOrFail($id);

        $templates = QualityMedicalChecklistTemplate::where('is_active', true)->get();
        $users = $this->getUsersList();
        $currentUser = Auth::user();

        return Inertia::render('Quality/MedicalEquipment/Inspect', [
            'profile' => $profile,
            'asset' => $profile->asset,
            'templates' => $templates,
            'defaultTemplateId' => $profile->default_template_id ?: ($templates->first()?->id),
            'users' => $users,
            'currentUserId' => $currentUser?->id,
            'currentUserName' => $currentUser?->name ?: 'เจ้าหน้าที่ศูนย์พัฒนาคุณภาพ',
        ]);
    }

    /**
     * บันทึกผลการตรวจสอบ เช็คลิสต์ และภาพถ่าย (Desktop/Admin)
     */
    public function storeInspection(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'inspection_type' => ['required', 'string', 'in:pm,routine,calibration,battery_gasket,emergency'],
            'inspection_date' => ['required', 'date'],
            'inspector_id' => ['nullable', 'integer', 'exists:users,id'],
            'inspector_name' => ['required', 'string', 'max:191'],
            'template_id' => ['nullable', 'integer', 'exists:quality_medical_checklist_templates,id'],
            'overall_result' => ['required', 'string', 'in:pass,fail,conditional_pass,needs_repair'],
            'checklist_results' => ['nullable', 'array'],
            'action_battery_replaced' => ['nullable', 'boolean'],
            'action_gasket_replaced' => ['nullable', 'boolean'],
            'action_calibrated' => ['nullable', 'boolean'],
            'replaced_part_ids' => ['nullable', 'array'],
            'findings' => ['nullable', 'string', 'max:3000'],
            'recommendations' => ['nullable', 'string', 'max:3000'],
            'photo' => ['nullable', 'image', 'max:15360'], // รองรับไฟล์ภาพมือถือสูงสุด 15MB
            'photo_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $photo = $request->file('photo');
        $inspectorUser = !empty($validated['inspector_id']) 
            ? \App\Models\User::find($validated['inspector_id']) 
            : Auth::user();

        if ($inspectorUser && empty($validated['inspector_name'])) {
            $validated['inspector_name'] = $inspectorUser->name;
        }

        $this->service->recordInspection($id, $validated, $photo, $inspectorUser);

        return redirect()->route('quality.medical-equipment.show', ['id' => $id])
            ->with('success', 'บันทึกผลการตรวจเช็คและบำรุงรักษาเรียบร้อยแล้ว');
    }

    /**
     * สร้างและพิมพ์ QR Code ป้ายติดอุปกรณ์
     */
    public function printQr(Request $request): Response
    {
        $ids = $request->input('ids');
        $query = QualityMedicalEquipmentProfile::with(['asset']);

        if (!empty($ids)) {
            $idArray = is_array($ids) ? $ids : explode(',', (string) $ids);
            $query->whereIn('id', $idArray);
        } else {
            // ดึง 60 รายการแรกตามเงื่อนไขค้นหา
            $q = trim((string) $request->query('q', ''));
            if ($q !== '') {
                $query->whereHas('asset', function ($b) use ($q) {
                    $b->where('name', 'like', "%{$q}%")
                        ->orWhere('stock_number', 'like', "%{$q}%")
                        ->orWhere('serial_number', 'like', "%{$q}%")
                        ->orWhere('issue_location', 'like', "%{$q}%");
                });
            }
            if ($cat = $request->query('device_category')) {
                $query->where('device_category', $cat);
            }
            if ($risk = $request->query('risk_level')) {
                $query->where('risk_level', $risk);
            }
            $query->limit(60);
        }

        $profiles = $query->orderBy('id')->get();

        $categories = QualityMedicalEquipmentProfile::query()
            ->whereNotNull('device_category')
            ->distinct()
            ->pluck('device_category');

        return Inertia::render('Quality/MedicalEquipment/PrintQr', [
            'profiles' => $profiles,
            'categories' => $categories,
            'filters' => [
                'q' => $request->query('q', ''),
                'device_category' => $request->query('device_category', ''),
                'risk_level' => $request->query('risk_level', ''),
            ],
        ]);
    }

    /**
     * หน้าตั้งค่าข้อมูลทั้งระบบ
     */
    public function settings(): Response
    {
        $templates = QualityMedicalChecklistTemplate::withCount(['profiles', 'inspections'])->get();
        $settings = QualityMedicalSetting::all()->pluck('value', 'key')->toArray();
        $masterPartsJson = $settings['master_maintenance_parts'] ?? '[]';
        $masterParts = json_decode($masterPartsJson, true) ?: [];

        return Inertia::render('Quality/MedicalEquipment/Settings', [
            'templates' => $templates,
            'settings' => $settings,
            'masterParts' => $masterParts,
            'totalProfiles' => QualityMedicalEquipmentProfile::count(),
        ]);
    }

    /**
     * บันทึกการตั้งค่าระบบ
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lead_days_upcoming' => ['required', 'numeric', 'min:1', 'max:180'],
            'lead_days_urgent' => ['required', 'numeric', 'min:1', 'max:60'],
            'default_pm_cycle_a' => ['required', 'numeric', 'min:1', 'max:60'],
            'default_pm_cycle_b' => ['required', 'numeric', 'min:1', 'max:60'],
            'default_pm_cycle_c' => ['required', 'numeric', 'min:1', 'max:60'],
            'default_cal_cycle' => ['required', 'numeric', 'min:1', 'max:60'],
            'default_battery_cycle' => ['nullable', 'numeric'],
            'default_gasket_cycle' => ['nullable', 'numeric'],
            'master_maintenance_parts' => ['nullable'],
        ]);

        foreach ($data as $key => $val) {
            if ($key === 'master_maintenance_parts' && is_array($val)) {
                $val = json_encode($val, JSON_UNESCAPED_UNICODE);
            }
            QualityMedicalSetting::set($key, $val);
        }

        return redirect()->back()->with('success', 'บันทึกการตั้งค่าระบบเรียบร้อยแล้ว');
    }

    /**
     * อัปเดตรายการชิ้นส่วนที่ต้องเปลี่ยนตามวงรอบของเครื่องมือแพทย์รายเครื่อง
     */
    public function updateParts(Request $request, int $id): RedirectResponse
    {
        $profile = QualityMedicalEquipmentProfile::findOrFail($id);

        $validated = $request->validate([
            'parts' => ['nullable', 'array'],
            'parts.*.id' => ['required', 'string'],
            'parts.*.name' => ['required', 'string', 'max:191'],
            'parts.*.cycle_months' => ['required', 'integer', 'min:1', 'max:120'],
            'parts.*.last_replaced_date' => ['nullable', 'string'],
            'parts.*.next_due_date' => ['nullable', 'string'],
        ]);

        $parts = $validated['parts'] ?? [];
        $today = Carbon::today();

        foreach ($parts as &$part) {
            $cycle = (int) ($part['cycle_months'] ?? 6);
            if (empty($part['next_due_date'])) {
                if (!empty($part['last_replaced_date'])) {
                    $part['next_due_date'] = Carbon::parse($part['last_replaced_date'])->addMonths($cycle)->format('Y-m-d');
                } else {
                    $part['next_due_date'] = $today->copy()->addMonths($cycle)->format('Y-m-d');
                }
            }
        }
        unset($part);

        $profile->update([
            'maintenance_parts' => $parts,
        ]);

        return redirect()->back()->with('success', 'บันทึกรายการชิ้นส่วนที่ต้องเปลี่ยนเรียบร้อยแล้ว');
    }

    /**
     * เพิ่มหรือแก้ไขเทมเพลตเช็คลิสต์
     */
    public function storeTemplate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'id' => ['nullable', 'integer', 'exists:quality_medical_checklist_templates,id'],
            'name' => ['required', 'string', 'max:191'],
            'category' => ['nullable', 'string', 'max:100'],
            'risk_level' => ['nullable', 'string', 'max:10'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.title' => ['required', 'string'],
            'items.*.type' => ['required', 'string', 'in:pass_fail,number,text'],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if (!empty($validated['is_default'])) {
            QualityMedicalChecklistTemplate::where('id', '!=', $validated['id'] ?? 0)->update(['is_default' => false]);
        }

        if (!empty($validated['id'])) {
            $template = QualityMedicalChecklistTemplate::findOrFail($validated['id']);
            $template->update($validated);
        } else {
            QualityMedicalChecklistTemplate::create($validated);
        }

        return redirect()->back()->with('success', 'บันทึกเทมเพลตเช็คลิสต์เรียบร้อยแล้ว');
    }

    /**
     * ลบเทมเพลตเช็คลิสต์
     */
    public function deleteTemplate(int $id): RedirectResponse
    {
        $template = QualityMedicalChecklistTemplate::findOrFail($id);
        if ($template->is_default) {
            return redirect()->back()->with('error', 'ไม่สามารถลบเทมเพลตเริ่มต้นของระบบได้');
        }

        $template->delete();

        return redirect()->back()->with('success', 'ลบเทมเพลตเช็คลิสต์เรียบร้อยแล้ว');
    }

    /**
     * ซิงค์ข้อมูลกับทะเบียนครุภัณฑ์ ENV (สายแพทย์)
     */
    public function syncEnvAssets(): RedirectResponse
    {
        $result = $this->service->syncFromEnvAssets();

        return redirect()->back()->with('success', "ซิงค์ข้อมูลครุภัณฑ์สำเร็จ เพิ่มใหม่ {$result['synced']} รายการ (รวมทั้งหมด {$result['total']} รายการ)");
    }
}
