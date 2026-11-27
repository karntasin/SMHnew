<?php

namespace App\Http\Controllers\Ipd;

use App\Http\Controllers\Controller;
use App\Models\IpdDischargeSummary;
use App\Models\IpdFormRevision;
use App\Services\Hosxp\IpdHosxpService;
use App\Services\Ipd\IpdRevisionService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DischargeSummaryController extends Controller
{
    public function __construct(
        protected IpdHosxpService $hosxpService,
        protected IpdRevisionService $revisionService
    ) {}

    protected function checkRole(Request $request): void
    {
        $user = $request->user();
        if (! $user) {
            abort(401);
        }

        if (! $user->hasAnyRole(['admin', 'boss', 'doctor', 'superUser']) && ! $user->can('ipd.discharge-summary')) {
            abort(403, 'หน้านี้สงวนสิทธิ์เฉพาะบทบาท Admin, Boss และ Doctor เท่านั้น');
        }
    }

    /**
     * หน้ารายการประวัติแบบบันทึก Discharge Summary
     */
    public function index(Request $request)
    {
        $this->checkRole($request);

        $query = IpdDischargeSummary::with(['creator:id,name'])
            ->orderByDesc('id');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('hn', 'like', "%{$search}%")
                    ->orWhere('an', 'like', "%{$search}%")
                    ->orWhere('patient_name', 'like', "%{$search}%")
                    ->orWhere('affiliation', 'like', "%{$search}%")
                    ->orWhere('doctor_name', 'like', "%{$search}%");
            });
        }

        $summaries = $query->paginate(15)->withQueryString();

        $searchTerm = trim((string) $request->input('search', ''));
        $hosxpDischargesRaw = $this->hosxpService->searchAdmissions($searchTerm, 20, 'discharged');
        $hosxpAns = collect($hosxpDischargesRaw)->pluck('an')->filter()->values()->all();
        $existingByAn = IpdDischargeSummary::whereIn('an', $hosxpAns)
            ->get(['id', 'an'])
            ->keyBy('an');

        $hosxpDischarges = array_map(function (array $row) use ($existingByAn) {
            $an = (string) ($row['an'] ?? '');
            $existing = $an !== '' ? ($existingByAn->get($an) ?? null) : null;
            $row['summary_id'] = $existing?->id;

            return $row;
        }, $hosxpDischargesRaw);

        return Inertia::render('IPD/DischargeSummary/Index', [
            'summaries' => $summaries,
            'hosxpDischarges' => $hosxpDischarges,
            'filters' => [
                'search' => $request->input('search', ''),
            ],
        ]);
    }

    /**
     * หน้าสร้างแบบบันทึก Discharge Summary ใหม่
     */
    public function create(Request $request)
    {
        $this->checkRole($request);

        $initialData = null;
        if ($request->filled('an')) {
            $initialData = $this->hosxpService->getDischargeSummaryPrefill((string) $request->input('an'));
        } elseif ($request->filled('vn')) {
            $initialData = $this->hosxpService->getDischargeSummaryPrefill((string) $request->input('vn'));
        } elseif ($request->filled('hn')) {
            $initialData = $this->hosxpService->getDischargeSummaryPrefill((string) $request->input('hn'));
        }

        $recentAdmissions = $this->hosxpService->searchAdmissions('', 25, 'discharged');
        $doctors = $this->hosxpService->getDoctorsWithLicense();

        return Inertia::render('IPD/DischargeSummary/Form', [
            'initialData' => $initialData,
            'recentAdmissions' => $recentAdmissions,
            'doctors' => $doctors,
            'summary' => null,
            'isEdit' => false,
        ]);
    }

    /**
     * หน้าแก้ไขแบบบันทึก Discharge Summary
     */
    public function edit(Request $request, IpdDischargeSummary $discharge_summary)
    {
        $this->checkRole($request);

        $doctors = $this->hosxpService->getDoctorsWithLicense();

        $this->revisionService->ensureBaselineIfMissing(IpdRevisionService::TYPE_DISCHARGE_SUMMARY, $discharge_summary);
        $revisions = IpdFormRevision::with('editor:id,name')
            ->where('form_type', IpdRevisionService::TYPE_DISCHARGE_SUMMARY)
            ->where('form_id', $discharge_summary->id)
            ->orderByDesc('version_number')
            ->get();

        return Inertia::render('IPD/DischargeSummary/Form', [
            'initialData' => $discharge_summary->form_data,
            'summary' => $discharge_summary,
            'doctors' => $doctors,
            'revisions' => $revisions,
            'isEdit' => true,
            'recentAdmissions' => [],
        ]);
    }

    /**
     * บันทึกข้อมูล Discharge Summary ใหม่
     */
    public function store(Request $request)
    {
        $this->checkRole($request);

        $validated = $this->validatePayload($request);

        $record = IpdDischargeSummary::create([
            'hn' => $validated['hn'],
            'an' => $validated['an'] ?? null,
            'vn' => $validated['vn'] ?? null,
            'patient_name' => $validated['patient_name'],
            'age' => $validated['age'] ?? null,
            'gender' => $validated['gender'] ?? null,
            'affiliation' => $validated['affiliation'] ?? null,
            'ward' => $validated['ward'] ?? null,
            'pttype' => $validated['pttype'] ?? null,
            'admit_date' => $validated['admit_date'] ?? null,
            'admit_time' => $validated['admit_time'] ?? null,
            'dc_date' => $validated['dc_date'] ?? null,
            'dc_time' => $validated['dc_time'] ?? null,
            'dc_status' => $validated['dc_status'] ?? null,
            'dc_type' => $validated['dc_type'] ?? null,
            'hospital_name' => $validated['hospital_name'] ?? 'โรงพยาบาลค่ายสุรสิงหนาท',
            'form_data' => $validated['form_data'],
            'doctor_name' => $validated['doctor_name'] ?? null,
            'doctor_license' => $validated['doctor_license'] ?? null,
            'status' => $validated['status'] ?? 'completed',
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $this->revisionService->recordSnapshot(
            IpdRevisionService::TYPE_DISCHARGE_SUMMARY,
            $record,
            $validated['form_data'],
            null,
            $request->user()->id,
            'created'
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'บันทึก Discharge Summary สำเร็จ',
                'id' => $record->id,
                'summary' => $record->fresh(['creator:id,name']),
            ]);
        }

        return redirect()->route('ipd.discharge-summaries.index')
            ->with('success', 'บันทึก Discharge Summary เรียบร้อยแล้ว');
    }

    /**
     * อัปเดตข้อมูล Discharge Summary
     */
    public function update(Request $request, IpdDischargeSummary $discharge_summary)
    {
        $this->checkRole($request);

        $validated = $this->validatePayload($request);

        $previousFormData = is_array($discharge_summary->form_data) ? $discharge_summary->form_data : [];

        $discharge_summary->update([
            'hn' => $validated['hn'],
            'an' => $validated['an'] ?? null,
            'vn' => $validated['vn'] ?? null,
            'patient_name' => $validated['patient_name'],
            'age' => $validated['age'] ?? null,
            'gender' => $validated['gender'] ?? null,
            'affiliation' => $validated['affiliation'] ?? null,
            'ward' => $validated['ward'] ?? null,
            'pttype' => $validated['pttype'] ?? null,
            'admit_date' => $validated['admit_date'] ?? null,
            'admit_time' => $validated['admit_time'] ?? null,
            'dc_date' => $validated['dc_date'] ?? null,
            'dc_time' => $validated['dc_time'] ?? null,
            'dc_status' => $validated['dc_status'] ?? null,
            'dc_type' => $validated['dc_type'] ?? null,
            'hospital_name' => $validated['hospital_name'] ?? 'โรงพยาบาลค่ายสุรสิงหนาท',
            'form_data' => $validated['form_data'],
            'doctor_name' => $validated['doctor_name'] ?? null,
            'doctor_license' => $validated['doctor_license'] ?? null,
            'status' => $validated['status'] ?? $discharge_summary->status,
            'updated_by' => $request->user()->id,
        ]);

        $this->revisionService->ensureBaselineIfMissing(IpdRevisionService::TYPE_DISCHARGE_SUMMARY, $discharge_summary);
        $revision = $this->revisionService->recordSnapshot(
            IpdRevisionService::TYPE_DISCHARGE_SUMMARY,
            $discharge_summary,
            $validated['form_data'],
            $previousFormData,
            $request->user()->id,
            'updated',
            $request->input('change_summary')
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'อัปเดต Discharge Summary สำเร็จ',
                'id' => $discharge_summary->id,
                'summary' => $discharge_summary->fresh(['creator:id,name']),
                'revision' => $revision->load('editor:id,name'),
            ]);
        }

        return redirect()->route('ipd.discharge-summaries.index')
            ->with('success', 'อัปเดต Discharge Summary เรียบร้อยแล้ว');
    }

    /**
     * ลบแบบบันทึก Discharge Summary
     */
    public function destroy(Request $request, IpdDischargeSummary $discharge_summary)
    {
        $this->checkRole($request);

        $discharge_summary->delete();

        return redirect()->route('ipd.discharge-summaries.index')
            ->with('success', 'ลบ Discharge Summary เรียบร้อยแล้ว');
    }

    /**
     * หน้าแสดงผลสำหรับสั่งพิมพ์แยกเดี่ยว (Dedicated Print View)
     */
    public function print(Request $request, IpdDischargeSummary $discharge_summary)
    {
        $this->checkRole($request);

        return Inertia::render('IPD/DischargeSummary/PrintView', [
            'formData' => $discharge_summary->form_data,
            'summary' => $discharge_summary,
        ]);
    }

    /**
     * API: ดึงข้อมูลสรุปการจำหน่ายอัตโนมัติจาก HOSxP โดยใช้ AN, VN หรือ HN
     */
    public function apiGetPrefill(Request $request, string $identifier)
    {
        $this->checkRole($request);

        $data = $this->hosxpService->getDischargeSummaryPrefill($identifier);

        if (! $data) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบข้อมูลการรักษาในฐานข้อมูล HOSxP',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'hn' => 'required|string',
            'an' => 'nullable|string',
            'vn' => 'nullable|string',
            'patient_name' => 'required|string',
            'age' => 'nullable|string',
            'gender' => 'nullable|string',
            'affiliation' => 'nullable|string',
            'ward' => 'nullable|string',
            'pttype' => 'nullable|string',
            'admit_date' => 'nullable|string',
            'admit_time' => 'nullable|string',
            'dc_date' => 'nullable|string',
            'dc_time' => 'nullable|string',
            'dc_status' => 'nullable|string',
            'dc_type' => 'nullable|string',
            'hospital_name' => 'nullable|string',
            'form_data' => 'required|array',
            'doctor_name' => 'nullable|string',
            'doctor_license' => 'nullable|string',
            'status' => 'nullable|string',
        ]);
    }
}
