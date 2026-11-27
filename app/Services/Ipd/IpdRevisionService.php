<?php

namespace App\Services\Ipd;

use App\Models\IpdAdmissionNote;
use App\Models\IpdChartAnnotation;
use App\Models\IpdDischargeSummary;
use App\Models\IpdFormRevision;
use App\Models\IpdInpatientSummary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class IpdRevisionService
{
    public const TYPE_ADMISSION_NOTE = 'admission_note';

    public const TYPE_DISCHARGE_SUMMARY = 'discharge_summary';

    public const TYPE_INPATIENT_SUMMARY = 'inpatient_summary';

    public const TYPE_CHART_ANNOTATION = 'chart_annotation';

    /** @var array<string, string> */
    private const FIELD_LABELS = [
        'hospital_name' => 'ชื่อโรงพยาบาล',
        'admit_date' => 'วันที่ Admit',
        'admit_time' => 'เวลา Admit',
        'dc_date' => 'วันที่จำหน่าย (D/C)',
        'dc_time' => 'เวลาจำหน่าย',
        'dc_status' => 'สถานะการจำหน่าย',
        'dc_type' => 'ประเภทการจำหน่าย',
        'patient_name' => 'ชื่อ-สกุลผู้ป่วย',
        'age' => 'อายุ',
        'gender' => 'เพศ',
        'affiliation' => 'สังกัด',
        'hn' => 'HN',
        'an' => 'AN',
        'ward' => 'หอผู้ป่วย',
        'ward_name' => 'ชื่อหอผู้ป่วย',
        'department' => 'แผนก',
        'pttype' => 'สิทธิการรักษา',
        'patient_address' => 'ที่อยู่ผู้ป่วย',
        'hometell' => 'เบอร์โทรผู้ป่วย',
        'person_name' => 'ชื่อผู้ติดต่อได้',
        'person_relation' => 'ความสัมพันธ์ผู้ติดต่อ',
        'person_tel' => 'เบอร์โทรผู้ติดต่อ',
        'person_address' => 'ที่อยู่ผู้ติดต่อ',
        'marry_status' => 'สถานภาพสมรส',
        'occupation' => 'อาชีพ',
        'ethnic_group' => 'เชื้อชาติ',
        'nationality' => 'สัญชาติ',
        'religion' => 'ศาสนา',
        'dob' => 'วันเกิด',
        'age_years' => 'อายุ (ปี)',
        'age_months' => 'อายุ (เดือน)',
        'age_days' => 'อายุ (วัน)',
        'gravidity' => 'ครรภ์ที่',
        'parity' => 'จำนวนการคลอด',
        'living_children' => 'บุตรมีชีวิต',
        'condition_of_child' => 'สภาพเด็กแรกเกิด',
        'birthweight' => 'น้ำหนักแรกเกิด',
        'length_of_stay' => 'จำนวนวันนอน',
        'principal_diagnosis' => 'Principal Diagnosis',
        'principal_icd' => 'Principal ICD-10',
        'comorbidity' => 'Comorbidity',
        'comorbidity_icd' => 'Comorbidity ICD-10',
        'complication' => 'Complication',
        'complication_icd' => 'Complication ICD-10',
        'other_diagnosis' => 'Other Diagnosis',
        'other_icd' => 'Other ICD-10',
        'external_cause' => 'External Cause',
        'external_cause_icd' => 'External Cause ICD-10',
        'coder_name' => 'ผู้ให้รหัสโรค (Coder)',
        'operations' => 'หัตถการในห้องผ่าตัด (OR)',
        'tracheostomy' => 'เจาะคอ (Tracheostomy)',
        'respiratory_support' => 'เครื่องช่วยหายใจ (Respiratory Support)',
        'other_non_or' => 'หัตถการนอกห้องผ่าตัดอื่นๆ',
        'refer_hospital' => 'สถานพยาบาลที่ส่งต่อ',
        'attending_physician' => 'แพทย์ผู้ดูแลรักษา',
        'approved_by' => 'ผู้อนุมัติ',
        'chief_complaint' => 'อาการสำคัญ (CC)',
        'present_illness' => 'ประวัติปัจจุบัน (HPI)',
        'prev_treatment_opt' => 'การรักษาที่ได้รับมาก่อน',
        'prev_treatment_detail' => 'รายละเอียดการรักษาก่อนมา รพ.',
        'allergy_opt' => 'ประวัติแพ้ยา',
        'allergy_detail' => 'รายละเอียดการแพ้ยา',
        'pmh_opt' => 'โรคประจำตัว',
        'pmh_detail' => 'รายละเอียดโรคประจำตัว',
        'surg_opt' => 'ประวัติการผ่าตัด',
        'surg_detail' => 'รายละเอียดการผ่าตัด',
        'med_opt' => 'ยาที่ใช้ประจำ',
        'med_detail' => 'รายละเอียดยาประจำ',
        'smoke_opt' => 'การสูบบุหรี่',
        'smoke_detail' => 'รายละเอียดการสูบบุหรี่',
        'alcohol_opt' => 'การดื่มสุรา',
        'alcohol_detail' => 'รายละเอียดการดื่มสุรา',
        'fh_opt' => 'ประวัติครอบครัว',
        'fh_detail' => 'รายละเอียดประวัติครอบครัว',
        'ros' => 'Review of Systems (ROS)',
        'vital_signs' => 'สัญญาณชีพ (Vital Signs)',
        'pe' => 'ตรวจร่างกาย (PE)',
        'lesion_na' => 'สถานะรอยโรค',
        'lesion_image' => 'รูปภาพรอยโรค',
        'labs_text' => 'ผลตรวจ Lab / Investigations',
        'problem_list' => 'Problem List',
        'provisional_diagnosis' => 'Provisional Diagnosis',
        'plan_of_management' => 'Plan of Management',
        'cause_of_admission' => 'Cause of Admission',
        'final_diag' => 'Final Diagnosis',
        'investigation' => 'Investigation',
        'treatment' => 'Treatment',
        'result' => 'Result',
        'rehabilitation_empowerment' => 'Rehabilitation & Empowerment',
        'home_medication' => 'Home Medication',
        'doctor_name' => 'ชื่อแพทย์',
        'doctor_license' => 'เลข ว. แพทย์',
        'sheet_label' => 'หน้าเอกสาร',
        'stroke_count' => 'จำนวนเส้นลายมือ',
    ];

    /**
     * Record a new version snapshot and compute field-level diff summary.
     *
     * @param  array<string, mixed>  $newFormData
     * @param  array<string, mixed>|null  $previousFormData
     */
    public function recordSnapshot(
        string $formType,
        Model $record,
        array $newFormData,
        ?array $previousFormData,
        ?int $userId,
        string $action = 'updated',
        ?string $customSummary = null
    ): IpdFormRevision {
        $lastVersion = (int) IpdFormRevision::where('form_type', $formType)
            ->where('form_id', $record->getKey())
            ->max('version_number');

        $nextVersion = $lastVersion + 1;
        $changedFields = $previousFormData !== null
            ? $this->computeDiff($previousFormData, $newFormData)
            : [];

        $summary = $customSummary;
        if (! $summary) {
            if ($action === 'created') {
                $summary = 'สร้างแบบบันทึกฉบับแรก';
            } elseif (count($changedFields) > 0) {
                $labels = array_slice(array_column($changedFields, 'label'), 0, 5);
                $extra = count($changedFields) > 5 ? ' และอีก '.(count($changedFields) - 5).' รายการ' : '';
                $summary = 'แก้ไข: '.implode(', ', $labels).$extra;
            } else {
                $summary = 'บันทึกข้อมูลเพิ่มเติม';
            }
        }

        return IpdFormRevision::create([
            'form_type' => $formType,
            'form_id' => $record->getKey(),
            'an' => $record->an ?? ($newFormData['an'] ?? null),
            'hn' => (string) ($record->hn ?? ($newFormData['hn'] ?? '')),
            'version_number' => $nextVersion,
            'action' => $action,
            'change_summary' => mb_substr($summary, 0, 500),
            'changed_fields' => $changedFields,
            'snapshot_data' => $newFormData,
            'edited_by' => $userId,
        ]);
    }

    /**
     * Ensure an initial v1 baseline snapshot exists for legacy records created before revision tracking.
     */
    public function ensureBaselineIfMissing(string $formType, Model $record): void
    {
        $exists = IpdFormRevision::where('form_type', $formType)
            ->where('form_id', $record->getKey())
            ->exists();

        if (! $exists && is_array($record->form_data ?? null)) {
            IpdFormRevision::create([
                'form_type' => $formType,
                'form_id' => $record->getKey(),
                'an' => $record->an ?? null,
                'hn' => (string) ($record->hn ?? ''),
                'version_number' => 1,
                'action' => 'created',
                'change_summary' => 'บันทึกตั้งต้นเดิมในระบบ',
                'changed_fields' => [],
                'snapshot_data' => $record->form_data,
                'edited_by' => $record->created_by ?? $record->updated_by ?? null,
                'created_at' => $record->created_at ?? now(),
                'updated_at' => $record->updated_at ?? now(),
            ]);
        }
    }

    /**
     * Fetch revision history for a specific Admission (AN) or Patient (HN).
     */
    public function listForPatient(?string $an, string $hn): Collection
    {
        $query = IpdFormRevision::with(['editor:id,name']);

        if (! empty($an)) {
            $query->where(function ($q) use ($an, $hn) {
                $q->where('an', $an);
                if ($hn !== '') {
                    $q->orWhere(function ($sub) use ($hn) {
                        $sub->whereNull('an')->where('hn', $hn);
                    });
                }
            });
        } else {
            $query->where('hn', $hn);
        }

        return $query->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();
    }

    /**
     * Restore a form record back to a chosen revision snapshot (creating a new revision).
     */
    public function restoreRevision(IpdFormRevision $revision, int $userId): ?Model
    {
        if ($revision->form_type === self::TYPE_CHART_ANNOTATION) {
            $annotation = IpdChartAnnotation::find($revision->form_id);
            if (! $annotation) {
                return null;
            }

            $snapshot = is_array($revision->snapshot_data) ? $revision->snapshot_data : [];
            $strokes = is_array($snapshot['strokes'] ?? null) ? $snapshot['strokes'] : [];
            $textBlocks = is_array($snapshot['text_blocks'] ?? null) ? $snapshot['text_blocks'] : [];
            $sheetLabel = (string) ($snapshot['sheet_label'] ?? $annotation->sheet_key);

            $previous = [
                'sheet_key' => $annotation->sheet_key,
                'sheet_label' => $sheetLabel,
                'strokes' => is_array($annotation->strokes_json) ? $annotation->strokes_json : [],
                'text_blocks' => is_array($annotation->text_blocks_json) ? $annotation->text_blocks_json : [],
            ];

            $annotation->update([
                'strokes_json' => $strokes,
                'text_blocks_json' => $textBlocks,
                'updated_by' => $userId,
            ]);

            $newData = [
                'sheet_key' => $annotation->sheet_key,
                'sheet_label' => $sheetLabel,
                'strokes' => $strokes,
                'text_blocks' => $textBlocks,
            ];

            $this->recordSnapshot(
                self::TYPE_CHART_ANNOTATION,
                $annotation,
                $newData,
                $previous,
                $userId,
                'restored',
                "กู้คืนโน้ตปากกา/ข้อความหน้า {$sheetLabel} กลับเป็นเวอร์ชัน v{$revision->version_number}"
            );

            return $annotation->fresh();
        }

        $model = match ($revision->form_type) {
            self::TYPE_INPATIENT_SUMMARY => IpdInpatientSummary::find($revision->form_id),
            self::TYPE_ADMISSION_NOTE => IpdAdmissionNote::find($revision->form_id),
            self::TYPE_DISCHARGE_SUMMARY => IpdDischargeSummary::find($revision->form_id),
            default => null,
        };

        if (! $model) {
            return null;
        }

        $previous = is_array($model->form_data) ? $model->form_data : [];
        $snapshot = is_array($revision->snapshot_data) ? $revision->snapshot_data : [];

        $updatePayload = [
            'hn' => $snapshot['hn'] ?? $model->hn,
            'an' => $snapshot['an'] ?? $model->an,
            'patient_name' => $snapshot['patient_name'] ?? $model->patient_name,
            'age' => $snapshot['age'] ?? $model->age,
            'gender' => $snapshot['gender'] ?? $model->gender,
            'ward' => $snapshot['ward'] ?? $model->ward,
            'pttype' => $snapshot['pttype'] ?? $model->pttype,
            'admit_date' => $snapshot['admit_date'] ?? $model->admit_date,
            'admit_time' => $snapshot['admit_time'] ?? $model->admit_time,
            'hospital_name' => $snapshot['hospital_name'] ?? $model->hospital_name,
            'form_data' => $snapshot,
            'doctor_name' => $snapshot['doctor_name'] ?? $model->doctor_name,
            'doctor_license' => $snapshot['doctor_license'] ?? $model->doctor_license,
            'updated_by' => $userId,
        ];

        if ($model instanceof IpdAdmissionNote) {
            $updatePayload['lesion_image'] = $snapshot['lesion_image'] ?? $model->lesion_image;
            $updatePayload['lesion_na'] = $snapshot['lesion_na'] ?? $model->lesion_na;
        } elseif ($model instanceof IpdDischargeSummary) {
            $updatePayload['affiliation'] = $snapshot['affiliation'] ?? $model->affiliation;
            $updatePayload['dc_date'] = $snapshot['dc_date'] ?? $model->dc_date;
            $updatePayload['dc_time'] = $snapshot['dc_time'] ?? $model->dc_time;
            $updatePayload['dc_status'] = $snapshot['dc_status'] ?? $model->dc_status;
            $updatePayload['dc_type'] = $snapshot['dc_type'] ?? $model->dc_type;
        } elseif ($model instanceof IpdInpatientSummary) {
            $updatePayload['dc_date'] = $snapshot['dc_date'] ?? $model->dc_date;
            $updatePayload['dc_time'] = $snapshot['dc_time'] ?? $model->dc_time;
            $updatePayload['dc_status'] = $snapshot['dc_status'] ?? $model->dc_status;
            $updatePayload['dc_type'] = $snapshot['dc_type'] ?? $model->dc_type;
            $updatePayload['department'] = $snapshot['department'] ?? $model->department;
            $updatePayload['attending_physician'] = $snapshot['attending_physician'] ?? $model->attending_physician;
            $updatePayload['approved_by'] = $snapshot['approved_by'] ?? $model->approved_by;
            $updatePayload['principal_diagnosis'] = $snapshot['principal_diagnosis'] ?? $model->principal_diagnosis;
            $updatePayload['principal_icd'] = $snapshot['principal_icd'] ?? $model->principal_icd;
        }

        $model->update($updatePayload);

        $this->recordSnapshot(
            $revision->form_type,
            $model,
            $snapshot,
            $previous,
            $userId,
            'restored',
            "กู้คืนข้อมูลกลับไปเป็นเวอร์ชัน v{$revision->version_number}"
        );

        return $model;
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return list<array{field: string, label: string, before: string, after: string}>
     */
    private function computeDiff(array $before, array $after): array
    {
        $diffs = [];
        $keys = array_unique(array_merge(array_keys($before), array_keys($after)));

        foreach ($keys as $key) {
            $oldVal = $before[$key] ?? null;
            $newVal = $after[$key] ?? null;

            if ($oldVal === $newVal) {
                continue;
            }

            if ($key === 'strokes') {
                $oldCount = is_array($oldVal) ? count($oldVal) : 0;
                $newCount = is_array($newVal) ? count($newVal) : 0;
                if ($oldCount !== $newCount) {
                    $diffs[] = [
                        'field' => 'strokes',
                        'label' => 'จำนวนเส้นลายมือ (Strokes)',
                        'before' => "{$oldCount} เส้น",
                        'after' => "{$newCount} เส้น",
                    ];
                }
                continue;
            }

            if ($key === 'text_blocks') {
                $oldCount = is_array($oldVal) ? count($oldVal) : 0;
                $newCount = is_array($newVal) ? count($newVal) : 0;
                if ($oldCount !== $newCount || json_encode($oldVal) !== json_encode($newVal)) {
                    $diffs[] = [
                        'field' => 'text_blocks',
                        'label' => 'ข้อความแปลงจากลายมือ (OCR)',
                        'before' => "{$oldCount} บล็อก",
                        'after' => "{$newCount} บล็อก",
                    ];
                }
                continue;
            }

            if ($key === 'lesion_image') {
                $diffs[] = [
                    'field' => $key,
                    'label' => self::FIELD_LABELS[$key] ?? $key,
                    'before' => $oldVal ? '(มีรูปภาพ)' : '(ไม่มี)',
                    'after' => $newVal ? '(มีรูปภาพ)' : '(ไม่มี)',
                ];
                continue;
            }

            $oldStr = $this->stringify($oldVal);
            $newStr = $this->stringify($newVal);
            if ($oldStr === $newStr) {
                continue;
            }

            $diffs[] = [
                'field' => (string) $key,
                'label' => self::FIELD_LABELS[$key] ?? (string) $key,
                'before' => mb_substr($oldStr, 0, 220),
                'after' => mb_substr($newStr, 0, 220),
            ];
        }

        return $diffs;
    }

    private function stringify(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }
        if (is_bool($value)) {
            return $value ? 'ใช่' : 'ไม่ใช่';
        }
        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE) ?: '-';
        }

        return trim((string) $value);
    }
}
