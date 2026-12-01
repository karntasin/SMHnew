<?php

namespace App\Models\Mra2;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Mra2Criteria extends Model
{
    use HasFactory;

    protected $table = 'mra2_criteria';

    protected $fillable = [
        'mra2_category_id',
        'code',
        'group_key',
        'group_title',
        'name',
        'name_en',
        'description',
        'audit_guide',
        'hosxp_table',
        'hosxp_field',
        'data_type',
        'max_score',
        'sort_order',
        'is_required',
        'is_bonus',
        'is_deduction',
        'is_active',
    ];

    protected $casts = [
        'max_score' => 'integer',
        'sort_order' => 'integer',
        'is_required' => 'boolean',
        'is_bonus' => 'boolean',
        'is_deduction' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function category()
    {
        return $this->belongsTo(Mra2Category::class, 'mra2_category_id');
    }

    public function auditDetails()
    {
        return $this->hasMany(Mra2AuditDetail::class, 'mra2_criteria_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }

    public function scopeRequired($query)
    {
        return $query->where('is_required', true);
    }
}
