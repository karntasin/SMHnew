<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QualityMedicalInspection extends Model
{
    protected $table = 'quality_medical_inspections';

    protected $fillable = [
        'profile_id',
        'env_asset_id',
        'inspection_type',
        'inspection_date',
        'inspector_id',
        'inspector_name',
        'template_id',
        'overall_result',
        'checklist_results',
        'action_battery_replaced',
        'action_gasket_replaced',
        'action_calibrated',
        'replaced_parts',
        'findings',
        'recommendations',
        'photo_path',
        'photo_notes',
    ];

    protected $casts = [
        'inspection_date' => 'date:Y-m-d',
        'checklist_results' => 'array',
        'action_battery_replaced' => 'boolean',
        'action_gasket_replaced' => 'boolean',
        'action_calibrated' => 'boolean',
        'replaced_parts' => 'array',
    ];

    protected $appends = [
        'photo_url',
        'result_label',
        'type_label',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(QualityMedicalEquipmentProfile::class, 'profile_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(EnvAsset::class, 'env_asset_id');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(QualityMedicalChecklistTemplate::class, 'template_id');
    }

    public function getPhotoUrlAttribute(): ?string
    {
        if (empty($this->photo_path)) {
            return null;
        }
        if (str_starts_with($this->photo_path, 'http://') || str_starts_with($this->photo_path, 'https://')) {
            return $this->photo_path;
        }
        return asset('storage/' . $this->photo_path);
    }

    public function getResultLabelAttribute(): string
    {
        return match ($this->overall_result) {
            'pass' => 'ผ่านการตรวจสอบ',
            'fail' => 'ไม่ผ่านการตรวจ',
            'conditional_pass' => 'ผ่านอย่างมีเงื่อนไข',
            'needs_repair' => 'ชำรุด/ส่งซ่อม',
            default => $this->overall_result,
        };
    }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->inspection_type) {
            'pm' => 'บำรุงรักษาเชิงป้องกัน (PM)',
            'routine' => 'ตรวจเช็คประจำวัน/ประจำงวด',
            'calibration' => 'สอบเทียบความเที่ยงตรง',
            'battery_gasket' => 'เปลี่ยนชิ้นส่วนสิ้นเปลือง/ถ่าน/ยางรอง',
            'emergency' => 'ตรวจเช็คหลังซ่อม/ฉุกเฉิน',
            default => $this->inspection_type,
        };
    }
}
