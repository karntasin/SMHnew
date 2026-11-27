<?php

namespace App\Models\Mra2;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Mra2Category extends Model
{
    use HasFactory;

    protected $table = 'mra2_categories';

    protected $fillable = [
        'code',
        'audit_type',
        'section_key',
        'name',
        'name_en',
        'description',
        'hint',
        'sort_order',
        'weight',
        'is_conditional',
        'is_required_section',
        'is_active',
    ];

    protected $casts = [
        'weight' => 'decimal:2',
        'is_conditional' => 'boolean',
        'is_required_section' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function criteria()
    {
        return $this->hasMany(Mra2Criteria::class, 'mra2_category_id')->orderBy('sort_order');
    }

    public function getActiveCriteriaCountAttribute()
    {
        return $this->criteria()->where('is_active', true)->count();
    }

    public function getMaxScoreAttribute()
    {
        return $this->criteria()->where('is_active', true)->where('is_deduction', false)->sum('max_score');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }

    public function scopeForAuditType($query, ?string $auditType)
    {
        if ($auditType) {
            $query->where('audit_type', $auditType);
        }

        return $query;
    }
}
