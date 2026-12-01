<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QualityMedicalChecklistTemplate extends Model
{
    protected $table = 'quality_medical_checklist_templates';

    protected $fillable = [
        'name',
        'category',
        'risk_level',
        'items',
        'is_default',
        'is_active',
    ];

    protected $casts = [
        'items' => 'array',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function profiles(): HasMany
    {
        return $this->hasMany(QualityMedicalEquipmentProfile::class, 'default_template_id');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(QualityMedicalInspection::class, 'template_id');
    }
}
