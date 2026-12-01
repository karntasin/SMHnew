<?php

namespace App\Services\Quality;

use App\Models\EnvAsset;
use App\Models\QualityMedicalChecklistTemplate;
use App\Models\QualityMedicalEquipmentProfile;
use App\Models\QualityMedicalInspection;
use App\Models\QualityMedicalSetting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class QualityMedicalEquipmentService
{
    /**
     * ตั้งค่าเริ่มต้นระบบ (เทมเพลต และ config)
     */
    public function seedInitialTemplatesAndSettings(): void
    {
        // 1. ตั้งค่า Settings พื้นฐาน
        $defaults = [
            'lead_days_upcoming' => ['value' => '30', 'desc' => 'จำนวนวันแจ้งเตือนล่วงหน้า (ปกติ)'],
            'lead_days_urgent' => ['value' => '7', 'desc' => 'จำนวนวันแจ้งเตือนวิกฤต/เร่งด่วน'],
            'default_pm_cycle_a' => ['value' => '3', 'desc' => 'วงรอบ PM ความเสี่ยง A (เดือน)'],
            'default_pm_cycle_b' => ['value' => '6', 'desc' => 'วงรอบ PM ความเสี่ยง B (เดือน)'],
            'default_pm_cycle_c' => ['value' => '12', 'desc' => 'วงรอบ PM ความเสี่ยง C (เดือน)'],
            'default_cal_cycle' => ['value' => '12', 'desc' => 'วงรอบการสอบเทียบ (เดือน)'],
        ];

        foreach ($defaults as $key => $row) {
            if (!QualityMedicalSetting::where('key', $key)->exists()) {
                QualityMedicalSetting::create([
                    'key' => $key,
                    'value' => $row['value'],
                    'description' => $row['desc'],
                ]);
            }
        }

        // รายการชิ้นส่วนสิ้นเปลืองมาตรฐานเริ่มต้น (Master Maintenance Parts Preset)
        if (!QualityMedicalSetting::where('key', 'master_maintenance_parts')->exists()) {
            $defaultMasterParts = [
                ['id' => 'm1', 'name' => 'แบตเตอรี่ / ถ่านสำรอง', 'default_cycle_months' => 12],
                ['id' => 'm2', 'name' => 'ปะเก็น / ยางรอง / ซีลกันรั่ว', 'default_cycle_months' => 6],
                ['id' => 'm3', 'name' => 'ไส้กรองอากาศ / HEPA Filter', 'default_cycle_months' => 6],
                ['id' => 'm4', 'name' => 'เซ็นเซอร์ออกซิเจน (O2 Sensor)', 'default_cycle_months' => 12],
                ['id' => 'm5', 'name' => 'ท่อยางซิลิโคน / สายดูดเสมหะ', 'default_cycle_months' => 3],
                ['id' => 'm6', 'name' => 'หลอดไฟส่องตรวจ / หลอดผ่าตัด', 'default_cycle_months' => 12],
                ['id' => 'm7', 'name' => 'แผ่นแปะขั้วหัวใจ (Defib Pads)', 'default_cycle_months' => 24],
            ];
            QualityMedicalSetting::create([
                'key' => 'master_maintenance_parts',
                'value' => json_encode($defaultMasterParts, JSON_UNESCAPED_UNICODE),
                'description' => 'รายการชิ้นส่วนหรืออุปกรณ์สิ้นเปลืองมาตรฐานที่ต้องเปลี่ยนตามวงรอบ',
            ]);
        }

        // 2. เทมเพลตเช็คลิสต์มาตรฐาน
        if (QualityMedicalChecklistTemplate::count() === 0) {
            QualityMedicalChecklistTemplate::create([
                'name' => 'แบบตรวจเช็คมาตรฐานเครื่องมือแพทย์ทั่วไป (General Medical Equipment PM)',
                'category' => 'ทั่วไป',
                'risk_level' => 'B',
                'is_default' => true,
                'is_active' => true,
                'items' => [
                    [
                        'id' => 'c1',
                        'title' => 'สภาพภายนอกตัวเครื่อง (Physical & Chassis)',
                        'description' => 'โครงสร้างภายนอกไม่มีรอยแตกหัก ตัวเครื่องสะอาด น็อตและข้อต่อแน่นหนา',
                        'type' => 'pass_fail',
                        'is_required' => true,
                    ],
                    [
                        'id' => 'c2',
                        'title' => 'สายไฟ ปลั๊กไฟ และระบบสายดิน (Power Cord & Grounding)',
                        'description' => 'ฉนวนหุ้มสายไฟไม่ฉีกขาด ขาปลั๊กไม่โยกคลอน สายดินต่อสมบูรณ์',
                        'type' => 'pass_fail',
                        'is_required' => true,
                    ],
                    [
                        'id' => 'c3',
                        'title' => 'สวิตช์เปิด-ปิด ปุ่มกด และหน้าจอแสดงผล (Controls & Display)',
                        'description' => 'ปุ่มกดตอบสนองปกติ ไฟแสดงสถานะและหน้าจอ LCD แสดงผลคมชัด',
                        'type' => 'pass_fail',
                        'is_required' => true,
                    ],
                    [
                        'id' => 'c4',
                        'title' => 'แบตเตอรี่สำรองและระบบประจุไฟ (Battery & Charging)',
                        'description' => 'ทดสอบถอดปลั๊ก เครื่องยังทำงานต่อเนื่องได้ ระดับแรงดันไฟปกติ',
                        'type' => 'pass_fail',
                        'is_required' => true,
                    ],
                    [
                        'id' => 'c5',
                        'title' => 'ยางรอง ปะเก็น ท่อยาง และข้อต่อซีล (Gaskets, Seals & Tubing)',
                        'description' => 'ตรวจยางรองแท่น ปะเก็นกันซึม และท่อยาง ไม่แข็งกรอบ ไม่ฉีกขาด ไม่รั่วซึม',
                        'type' => 'pass_fail',
                        'is_required' => true,
                    ],
                    [
                        'id' => 'c6',
                        'title' => 'การทดสอบฟังก์ชันการทำงานหลัก (Functional Operational Test)',
                        'description' => 'เครื่องทำงานได้ตามสเปกและขั้นตอนมาตรฐานของเครื่อง',
                        'type' => 'pass_fail',
                        'is_required' => true,
                    ],
                    [
                        'id' => 'c7',
                        'title' => 'การสอบเทียบความเที่ยงตรง (Calibration / Performance Verification)',
                        'description' => 'ค่าที่วัดได้อยู่ในเกณฑ์มาตรฐานความคลาดเคลื่อนที่ยอมรับได้',
                        'type' => 'pass_fail',
                        'is_required' => false,
                    ],
                ],
            ]);

            QualityMedicalChecklistTemplate::create([
                'name' => 'แบบตรวจเช็คเครื่องกระตุกหัวใจและติดตามสัญญาณชีพ (Defibrillator & Monitor PM)',
                'category' => 'ช่วยชีวิต/ติดตามสัญญาณชีพ',
                'risk_level' => 'A',
                'is_default' => false,
                'is_active' => true,
                'items' => [
                    [
                        'id' => 'd1',
                        'title' => 'การทดสอบ Self-Test อัตโนมัติและไฟแจ้งสถานะความพร้อมใช้ (Readiness Indicator)',
                        'description' => 'สัญลักษณ์ OK หรือไฟกระพริบเขียวพร้อมใช้',
                        'type' => 'pass_fail',
                        'is_required' => true,
                    ],
                    [
                        'id' => 'd2',
                        'title' => 'สภาพแผ่นแปะขั้วหัวใจ Defib Pads / สาย Leads ECG / เซนเซอร์ SpO2',
                        'description' => 'ไม่หมดอายุ เจลไม่แห้ง ข้อต่อสายไม่หักงอหรือแตกหัก',
                        'type' => 'pass_fail',
                        'is_required' => true,
                    ],
                    [
                        'id' => 'd3',
                        'title' => 'การประจุและปล่อยพลังงานจำลอง (Energy Discharge Test / 30-200 Joules)',
                        'description' => 'ชาร์จและดิสชาร์จลง Test Load ได้ค่าพลังงานตามเกณฑ์',
                        'type' => 'pass_fail',
                        'is_required' => true,
                    ],
                    [
                        'id' => 'd4',
                        'title' => 'แบตเตอรี่หลักและแบตเตอรี่ก้อนสำรอง',
                        'description' => 'แรงดันไฟเต็ม ไม่บวม ไม่หมดอายุตามวงรอบ',
                        'type' => 'pass_fail',
                        'is_required' => true,
                    ],
                    [
                        'id' => 'd5',
                        'title' => 'เสียงเตือนลำโพงและสัญญาณ Alarm (Audible & Visual Alarms)',
                        'description' => 'เสียงเตือนดังชัดเจน แถบไฟ Alarm ติดครบทุกสี',
                        'type' => 'pass_fail',
                        'is_required' => true,
                    ],
                ],
            ]);

            QualityMedicalChecklistTemplate::create([
                'name' => 'แบบตรวจเช็คเครื่องดูดเสมหะและเครื่องช่วยหายใจ (Suction & Ventilator PM)',
                'category' => 'ระบบทางเดินหายใจ',
                'risk_level' => 'A',
                'is_default' => false,
                'is_active' => true,
                'items' => [
                    [
                        'id' => 's1',
                        'title' => 'ขวดดักเสมหะ ยางรองฝาขวด และระบบกันล้น (Overflow Valve & Gasket)',
                        'description' => 'ลูกลอยกันล้นทำงาน ยางรองฝาขวดแนบสนิทไม่รั่วลม',
                        'type' => 'pass_fail',
                        'is_required' => true,
                    ],
                    [
                        'id' => 's2',
                        'title' => 'แรงดูดสุญญากาศสูงสุด (Max Vacuum Pressure)',
                        'description' => 'ตรวจวัดแรงดูดปิดรูดูด (mmHg / kPa)',
                        'type' => 'number',
                        'unit' => 'mmHg',
                        'min_value' => 400,
                        'max_value' => 650,
                        'is_required' => true,
                    ],
                    [
                        'id' => 's3',
                        'title' => 'แผ่นกรองอากาศป้องกันเชื้อแบคทีเรีย (Bacterial / HEPA Filter)',
                        'description' => 'เปลี่ยนตามวงรอบ ไม่มีคราบสกปรกอุดตัน',
                        'type' => 'pass_fail',
                        'is_required' => true,
                    ],
                    [
                        'id' => 's4',
                        'title' => 'ท่อยางซิลิโคนและข้อต่อ (Silicone Tubing & Connectors)',
                        'description' => 'ท่อยางสะอาด ไม่เหลืองแข็ง ไม่รั่วหรือแฟบขณะดูด',
                        'type' => 'pass_fail',
                        'is_required' => true,
                    ],
                ],
            ]);
        }
    }

    /**
     * ดึงหรือซิงค์ข้อมูลครุภัณฑ์สายแพทย์ (line_id = 5) เข้าสู่ระบบเครื่องมือแพทย์
     */
    public function syncFromEnvAssets(): array
    {
        $this->seedInitialTemplatesAndSettings();

        // ดึงครุภัณฑ์สายแพทย์ที่ยังไม่มี Profile
        $medicalAssets = EnvAsset::query()
            ->where('line_id', 5)
            ->whereDoesntHave('qualityMedicalProfile')
            ->get();

        $defaultTemplate = QualityMedicalChecklistTemplate::where('is_default', true)->first();
        $defaultTemplateId = $defaultTemplate?->id;

        $created = 0;
        $today = Carbon::today();

        DB::transaction(function () use ($medicalAssets, $defaultTemplateId, $today, &$created) {
            foreach ($medicalAssets as $asset) {
                // วิเคราะห์ระดับความเสี่ยง
                $risk = in_array($asset->risk_level, ['A', 'B', 'C'], true) ? $asset->risk_level : 'B';
                $pmMonths = match ($risk) {
                    'A' => 3,
                    'B' => 6,
                    'C' => 12,
                    default => 6,
                };

                // วิเคราะห์หมวดหมู่เครื่องมือจากชื่อ
                $category = $this->inferCategory($asset->name);

                // คำนวณวันครบกำหนดเบื้องต้น
                $baseDate = $asset->purchase_date ? Carbon::parse($asset->purchase_date) : $today->copy()->subMonths(1);
                $nextPm = $baseDate->copy()->addMonths($pmMonths);
                // ถ้าคำนวณแล้วเลยมานาน ให้ตั้งเป็นรอบปัจจุบัน
                if ($nextPm->lt($today->copy()->subDays(60))) {
                    $nextPm = $today->copy()->addDays(rand(5, 60));
                }

                QualityMedicalEquipmentProfile::create([
                    'env_asset_id' => $asset->id,
                    'device_category' => $category,
                    'risk_level' => $risk,
                    'pm_cycle_months' => $pmMonths,
                    'last_pm_date' => null,
                    'next_pm_date' => $nextPm,
                    'battery_replace_cycle_months' => 12,
                    'last_battery_replace_date' => null,
                    'next_battery_replace_date' => $today->copy()->addMonths(rand(1, 10)),
                    'gasket_replace_cycle_months' => 6,
                    'last_gasket_replace_date' => null,
                    'next_gasket_replace_date' => $today->copy()->addMonths(rand(1, 5)),
                    'calibration_cycle_months' => 12,
                    'last_calibration_date' => null,
                    'next_calibration_date' => $today->copy()->addMonths(rand(2, 11)),
                    'default_template_id' => $defaultTemplateId,
                    'qr_token' => QualityMedicalEquipmentProfile::generateUniqueToken(),
                    'notes' => $asset->status_note,
                    'is_active' => true,
                ]);

                $created++;
            }
        });

        $totalProfiles = QualityMedicalEquipmentProfile::count();

        return [
            'synced' => $created,
            'total' => $totalProfiles,
        ];
    }

    /**
     * สรุปตัวเลข Dashboard สำหรับศูนย์พัฒนาคุณภาพ
     */
    public function getDashboardMetrics(): array
    {
        $today = Carbon::today();
        $dueSoonDate = $today->copy()->addDays(30);

        $total = QualityMedicalEquipmentProfile::where('is_active', true)->count();
        if ($total === 0) {
            $this->syncFromEnvAssets();
            $total = QualityMedicalEquipmentProfile::where('is_active', true)->count();
        }

        // สถานะการบำรุงรักษา
        $overduePm = QualityMedicalEquipmentProfile::where('is_active', true)
            ->whereNotNull('next_pm_date')
            ->where('next_pm_date', '<', $today)
            ->count();

        $dueSoonPm = QualityMedicalEquipmentProfile::where('is_active', true)
            ->whereNotNull('next_pm_date')
            ->whereBetween('next_pm_date', [$today, $dueSoonDate])
            ->count();

        $normalPm = QualityMedicalEquipmentProfile::where('is_active', true)
            ->where(function ($q) use ($dueSoonDate) {
                $q->whereNull('next_pm_date')
                    ->orWhere('next_pm_date', '>', $dueSoonDate);
            })
            ->count();

        // แจ้งเตือนการปฏิบัติการเฉพาะ: คำนวณชิ้นส่วนและอุปกรณ์ที่ถึงกำหนดเปลี่ยน (Custom Maintenance Parts)
        $allActiveProfiles = QualityMedicalEquipmentProfile::where('is_active', true)->get(['id', 'maintenance_parts', 'next_pm_date']);
        $partsDueCount = 0;
        $partsOverdueCount = 0;
        $duePartNames = [];
        $overdueProfileIds = [];

        foreach ($allActiveProfiles as $p) {
            $parts = $p->maintenance_parts_with_status;
            $hasDue = false;
            $hasOverdue = false;

            foreach ($parts as $part) {
                $status = $part['status'] ?? 'normal';
                $partName = $part['name'] ?? 'ชิ้นส่วน';

                if ($status === 'overdue') {
                    $hasOverdue = true;
                    $duePartNames[$partName] = ($duePartNames[$partName] ?? 0) + 1;
                } elseif ($status === 'due_soon') {
                    $hasDue = true;
                    $duePartNames[$partName] = ($duePartNames[$partName] ?? 0) + 1;
                }
            }

            if ($hasOverdue) {
                $partsOverdueCount++;
                $partsDueCount++;
                $overdueProfileIds[] = $p->id;
            } elseif ($hasDue) {
                $partsDueCount++;
            }
        }

        $dueCalibration = QualityMedicalEquipmentProfile::where('is_active', true)
            ->whereNotNull('next_calibration_date')
            ->where('next_calibration_date', '<=', $dueSoonDate)
            ->count();

        // ตรวจในเดือนนี้
        $startOfMonth = $today->copy()->startOfMonth();
        $endOfMonth = $today->copy()->endOfMonth();
        $inspectedThisMonth = QualityMedicalInspection::whereBetween('inspection_date', [$startOfMonth, $endOfMonth])->count();

        // สัดส่วนระดับความเสี่ยง
        $byRisk = QualityMedicalEquipmentProfile::where('is_active', true)
            ->selectRaw('risk_level, count(*) as count')
            ->groupBy('risk_level')
            ->pluck('count', 'risk_level')
            ->toArray();

        // รายการเร่งด่วนที่ต้องดำเนินการ (Top 10 Action Items: PM เกินกำหนด หรือมีชิ้นส่วนเกินกำหนด)
        $urgentActions = QualityMedicalEquipmentProfile::where('is_active', true)
            ->with(['asset:id,name,stock_number,serial_number,location,issue_location,brand,model,risk_level'])
            ->where(function ($q) use ($today, $overdueProfileIds) {
                $q->where('next_pm_date', '<', $today);
                if (!empty($overdueProfileIds)) {
                    $q->orWhereIn('id', $overdueProfileIds);
                }
            })
            ->orderBy('next_pm_date')
            ->limit(10)
            ->get();

        // การตรวจสอบล่าสุด (Recent 8 inspections)
        $recentInspections = QualityMedicalInspection::with(['asset:id,name,stock_number,issue_location'])
            ->latest('inspection_date')
            ->latest('id')
            ->limit(8)
            ->get();

        return [
            'summary' => [
                'total' => $total,
                'normal' => $normalPm,
                'due_soon' => $dueSoonPm,
                'overdue' => $overduePm,
                'inspected_this_month' => $inspectedThisMonth,
            ],
            'action_alerts' => [
                'parts_due' => $partsDueCount,
                'parts_overdue' => $partsOverdueCount,
                'due_part_names' => $duePartNames,
                'cal_due' => $dueCalibration,
                'battery_due' => $partsDueCount,
                'battery_overdue' => $partsOverdueCount,
                'gasket_due' => 0,
                'gasket_overdue' => 0,
            ],
            'by_risk' => [
                'A' => $byRisk['A'] ?? 0,
                'B' => $byRisk['B'] ?? 0,
                'C' => $byRisk['C'] ?? 0,
                'N' => $byRisk['N'] ?? 0,
            ],
            'urgent_actions' => $urgentActions,
            'recent_inspections' => $recentInspections,
        ];
    }

    /**
     * ดึงรายการทะเบียนเครื่องมือแพทย์พร้อมการค้นหาและฟิลเตอร์
     */
    public function getPaginatedProfiles(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        $today = Carbon::today();
        $dueSoon = $today->copy()->addDays(30);

        $query = QualityMedicalEquipmentProfile::query()
            ->with(['asset:id,name,stock_number,serial_number,brand,model,location,issue_location,registry_status,price,risk_level', 'defaultTemplate:id,name'])
            ->where('is_active', true);

        // ค้นหาตามคำสำคัญ
        if (!empty($filters['q'])) {
            $q = trim($filters['q']);
            $query->whereHas('asset', function ($b) use ($q) {
                $b->where('name', 'like', "%{$q}%")
                    ->orWhere('stock_number', 'like', "%{$q}%")
                    ->orWhere('serial_number', 'like', "%{$q}%")
                    ->orWhere('brand', 'like', "%{$q}%")
                    ->orWhere('model', 'like', "%{$q}%")
                    ->orWhere('issue_location', 'like', "%{$q}%")
                    ->orWhere('location', 'like', "%{$q}%");
            });
        }

        // กรองตามระดับความเสี่ยง
        if (!empty($filters['risk_level']) && in_array($filters['risk_level'], ['A', 'B', 'C', 'N'])) {
            $query->where('risk_level', $filters['risk_level']);
        }

        // กรองตามหมวดหมู่เครื่องมือ
        if (!empty($filters['device_category'])) {
            $query->where('device_category', $filters['device_category']);
        }

        // กรองตามสถานะวงรอบ
        if (!empty($filters['status'])) {
            if ($filters['status'] === 'overdue') {
                $query->where('next_pm_date', '<', $today);
            } elseif ($filters['status'] === 'due_soon') {
                $query->whereBetween('next_pm_date', [$today, $dueSoon]);
            } elseif ($filters['status'] === 'parts_due' || $filters['status'] === 'battery_due' || $filters['status'] === 'gasket_due') {
                $profileIds = QualityMedicalEquipmentProfile::where('is_active', true)
                    ->get(['id', 'maintenance_parts'])
                    ->filter(fn ($p) => in_array($p->parts_status, ['due_soon', 'overdue']))
                    ->pluck('id');
                $query->whereIn('id', $profileIds);
            } elseif ($filters['status'] === 'parts_overdue') {
                $profileIds = QualityMedicalEquipmentProfile::where('is_active', true)
                    ->get(['id', 'maintenance_parts'])
                    ->filter(fn ($p) => $p->parts_status === 'overdue')
                    ->pluck('id');
                $query->whereIn('id', $profileIds);
            } elseif ($filters['status'] === 'normal') {
                $query->where('next_pm_date', '>', $dueSoon);
            }
        }

        // เรียงลำดับ
        return $query->orderBy('next_pm_date')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * บันทึกการตรวจสอบและเช็คลิสต์ พร้อมรูปถ่าย
     */
    public function recordInspection(int $profileId, array $data, ?UploadedFile $photo, ?User $user = null): QualityMedicalInspection
    {
        $profile = QualityMedicalEquipmentProfile::findOrFail($profileId);
        $asset = $profile->asset;

        $photoPath = null;
        if ($photo) {
            $photoPath = $photo->store('quality/medical-equipment/inspections', 'public');
        }

        $inspectionDate = !empty($data['inspection_date']) ? Carbon::parse($data['inspection_date']) : Carbon::today();
        $inspectorName = $data['inspector_name'] ?? ($user ? $user->name : 'เจ้าหน้าที่ศูนย์พัฒนาคุณภาพ');

        $actionBattery = !empty($data['action_battery_replaced']);
        $actionGasket = !empty($data['action_gasket_replaced']);
        $actionCalibrated = !empty($data['action_calibrated']);
        $replacedPartIds = $data['replaced_part_ids'] ?? [];
        if (!is_array($replacedPartIds)) {
            $replacedPartIds = [];
        }

        $inspection = DB::transaction(function () use (
            $profile,
            $asset,
            $data,
            $photoPath,
            $inspectionDate,
            $inspectorName,
            $user,
            $actionBattery,
            $actionGasket,
            $actionCalibrated,
            $replacedPartIds
        ) {
            // บันทึกชิ้นส่วนที่ถูกเปลี่ยน
            $existingParts = $profile->maintenance_parts ?? [];
            $replacedSummary = [];

            if (is_array($existingParts) && !empty($existingParts)) {
                foreach ($existingParts as &$part) {
                    $partId = $part['id'] ?? '';
                    $partName = $part['name'] ?? '';
                    
                    $isReplaced = in_array($partId, $replacedPartIds)
                        || ($actionBattery && (str_contains($partName, 'ถ่าน') || str_contains($partName, 'แบต')))
                        || ($actionGasket && (str_contains($partName, 'ยาง') || str_contains($partName, 'ปะเก็น') || str_contains($partName, 'ซีล')));

                    if ($isReplaced) {
                        $part['last_replaced_date'] = $inspectionDate->format('Y-m-d');
                        $cycle = (int) ($part['cycle_months'] ?? 6);
                        $part['next_due_date'] = $inspectionDate->copy()->addMonths($cycle)->format('Y-m-d');
                        $replacedSummary[] = [
                            'id' => $partId,
                            'name' => $partName,
                            'cycle_months' => $cycle,
                            'next_due_date' => $part['next_due_date'],
                        ];
                    }
                }
                unset($part);
            }

            // 1. บันทึกผลการตรวจ
            $record = QualityMedicalInspection::create([
                'profile_id' => $profile->id,
                'env_asset_id' => $asset->id,
                'inspection_type' => $data['inspection_type'] ?? 'pm',
                'inspection_date' => $inspectionDate,
                'inspector_id' => $user?->id,
                'inspector_name' => $inspectorName,
                'template_id' => $data['template_id'] ?? $profile->default_template_id,
                'overall_result' => $data['overall_result'] ?? 'pass',
                'checklist_results' => $data['checklist_results'] ?? [],
                'action_battery_replaced' => $actionBattery,
                'action_gasket_replaced' => $actionGasket,
                'action_calibrated' => $actionCalibrated,
                'replaced_parts' => $replacedSummary,
                'findings' => $data['findings'] ?? null,
                'recommendations' => $data['recommendations'] ?? null,
                'photo_path' => $photoPath,
                'photo_notes' => $data['photo_notes'] ?? null,
            ]);

            // 2. อัปเดตวงรอบใน Profile
            $updates = [
                'last_pm_date' => $inspectionDate,
                'next_pm_date' => $inspectionDate->copy()->addMonths($profile->pm_cycle_months ?: 6),
                'maintenance_parts' => $existingParts,
            ];

            if ($actionBattery) {
                $batteryMonths = $profile->battery_replace_cycle_months ?: 12;
                $updates['last_battery_replace_date'] = $inspectionDate;
                $updates['next_battery_replace_date'] = $inspectionDate->copy()->addMonths($batteryMonths);
            }

            if ($actionGasket) {
                $gasketMonths = $profile->gasket_replace_cycle_months ?: 6;
                $updates['last_gasket_replace_date'] = $inspectionDate;
                $updates['next_gasket_replace_date'] = $inspectionDate->copy()->addMonths($gasketMonths);
            }

            if ($actionCalibrated) {
                $calMonths = $profile->calibration_cycle_months ?: 12;
                $updates['last_calibration_date'] = $inspectionDate;
                $updates['next_calibration_date'] = $inspectionDate->copy()->addMonths($calMonths);
            }

            $profile->update($updates);

            return $record;
        });

        return $inspection;
    }

    /**
     * อนุมานหมวดหมู่เครื่องมือจากชื่อภาษาไทย
     */
    private function inferCategory(string $name): string
    {
        $name = mb_strtolower($name);

        if (str_contains($name, 'ช่วยหายใจ') || str_contains($name, 'ventilator') || str_contains($name, 'bipap') || str_contains($name, 'cpap')) {
            return 'เครื่องช่วยหายใจ';
        }
        if (str_contains($name, 'กระตุกหัวใจ') || str_contains($name, 'defib') || str_contains($name, 'aed')) {
            return 'เครื่องกระตุกหัวใจ';
        }
        if (str_contains($name, 'วัดความดัน') || str_contains($name, 'bp') || str_contains($name, 'blood pressure')) {
            return 'เครื่องวัดความดันโลหิต';
        }
        if (str_contains($name, 'สัญญาณชีพ') || str_contains($name, 'monitor') || str_contains($name, 'ติดตาม')) {
            return 'เครื่องติดตามสัญญาณชีพ';
        }
        if (str_contains($name, 'ออกซิเจน') || str_contains($name, 'pulse oximeter') || str_contains($name, 'spo2')) {
            return 'เครื่องวัดออกซิเจน';
        }
        if (str_contains($name, 'ดูดเสมหะ') || str_contains($name, 'suction')) {
            return 'เครื่องดูดเสมหะ';
        }
        if (str_contains($name, 'ให้สารละลาย') || str_contains($name, 'infusion') || str_contains($name, 'syringe pump')) {
            return 'เครื่องให้สารละลายทางหลอดเลือด';
        }
        if (str_contains($name, 'อบ') || str_contains($name, 'นึ่ง') || str_contains($name, 'autoclave') || str_contains($name, 'ฆ่าเชื้อ')) {
            return 'เครื่องอบฆ่าเชื้อ';
        }
        if (str_contains($name, 'ปั่น') || str_contains($name, 'centrifuge')) {
            return 'เครื่องปั่นเหวี่ยง';
        }
        if (str_contains($name, 'เอกซเรย์') || str_contains($name, 'x-ray')) {
            return 'เครื่องเอกซเรย์';
        }
        if (str_contains($name, 'เตียง') || str_contains($name, 'รถเข็น')) {
            return 'เตียงและพาหนะผู้ป่วย';
        }

        return 'เครื่องมือแพทย์ทั่วไป';
    }
}
