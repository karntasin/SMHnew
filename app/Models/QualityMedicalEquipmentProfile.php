<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class QualityMedicalEquipmentProfile extends Model
{
    protected $table = 'quality_medical_equipment_profiles';

    protected $fillable = [
        'env_asset_id',
        'device_category',
        'risk_level',
        'pm_cycle_months',
        'last_pm_date',
        'next_pm_date',
        'maintenance_parts',
        'battery_replace_cycle_months',
        'last_battery_replace_date',
        'next_battery_replace_date',
        'gasket_replace_cycle_months',
        'last_gasket_replace_date',
        'next_gasket_replace_date',
        'calibration_cycle_months',
        'last_calibration_date',
        'next_calibration_date',
        'default_template_id',
        'qr_token',
        'notes',
        'is_active',
    ];

    protected $casts = [
        'pm_cycle_months' => 'integer',
        'last_pm_date' => 'date:Y-m-d',
        'next_pm_date' => 'date:Y-m-d',
        'maintenance_parts' => 'array',
        'battery_replace_cycle_months' => 'integer',
        'last_battery_replace_date' => 'date:Y-m-d',
        'next_battery_replace_date' => 'date:Y-m-d',
        'gasket_replace_cycle_months' => 'integer',
        'last_gasket_replace_date' => 'date:Y-m-d',
        'next_gasket_replace_date' => 'date:Y-m-d',
        'calibration_cycle_months' => 'integer',
        'last_calibration_date' => 'date:Y-m-d',
        'next_calibration_date' => 'date:Y-m-d',
        'is_active' => 'boolean',
    ];

    protected $appends = [
        'pm_status',
        'parts_status',
        'maintenance_parts_with_status',
        'battery_status',
        'gasket_status',
        'calibration_status',
        'qr_url',
    ];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(EnvAsset::class, 'env_asset_id');
    }

    public function defaultTemplate(): BelongsTo
    {
        return $this->belongsTo(QualityMedicalChecklistTemplate::class, 'default_template_id');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(QualityMedicalInspection::class, 'profile_id')->latest('inspection_date')->latest('id');
    }

    public static function generateUniqueToken(): string
    {
        do {
            $token = 'MED-' . strtoupper(Str::random(10));
        } while (static::where('qr_token', $token)->exists());

        return $token;
    }

    public function getQrUrlAttribute(): string
    {
        return url('/quality/medical-equipment/scan/' . $this->qr_token);
    }

    public function getPmStatusAttribute(): string
    {
        if (!$this->next_pm_date) {
            return 'pending_schedule';
        }
        $today = Carbon::today();
        $next = Carbon::parse($this->next_pm_date);

        if ($next->isPast()) {
            return 'overdue';
        }
        if ($next->diffInDays($today) <= 30) {
            return 'due_soon';
        }

        return 'normal';
    }

    public function getMaintenancePartsWithStatusAttribute(): array
    {
        $parts = $this->maintenance_parts;
        if (!is_array($parts) || empty($parts)) {
            return [];
        }

        $today = Carbon::today();
        $results = [];

        foreach ($parts as $part) {
            $status = 'normal';
            $daysRemaining = null;

            if (!empty($part['next_due_date'])) {
                $next = Carbon::parse($part['next_due_date']);
                if ($next->isPast()) {
                    $status = 'overdue';
                    $daysRemaining = -1 * (int) $next->diffInDays($today);
                } elseif ($next->diffInDays($today) <= 30) {
                    $status = 'due_soon';
                    $daysRemaining = (int) $next->diffInDays($today);
                } else {
                    $status = 'normal';
                    $daysRemaining = (int) $next->diffInDays($today);
                }
            } else {
                $status = 'not_set';
            }

            $part['status'] = $status;
            $part['days_remaining'] = $daysRemaining;
            $results[] = $part;
        }

        return $results;
    }

    public function getPartsStatusAttribute(): string
    {
        $parts = $this->maintenance_parts_with_status;
        if (empty($parts)) {
            return 'not_applicable';
        }

        $hasOverdue = false;
        $hasDueSoon = false;

        foreach ($parts as $part) {
            if (($part['status'] ?? '') === 'overdue') {
                $hasOverdue = true;
                break;
            }
            if (($part['status'] ?? '') === 'due_soon') {
                $hasDueSoon = true;
            }
        }

        if ($hasOverdue) return 'overdue';
        if ($hasDueSoon) return 'due_soon';
        return 'normal';
    }

    public function getBatteryStatusAttribute(): string
    {
        if (!$this->next_battery_replace_date) {
            return 'not_applicable';
        }
        $today = Carbon::today();
        $next = Carbon::parse($this->next_battery_replace_date);

        if ($next->isPast()) {
            return 'overdue';
        }
        if ($next->diffInDays($today) <= 30) {
            return 'due_soon';
        }

        return 'normal';
    }

    public function getGasketStatusAttribute(): string
    {
        if (!$this->next_gasket_replace_date) {
            return 'not_applicable';
        }
        $today = Carbon::today();
        $next = Carbon::parse($this->next_gasket_replace_date);

        if ($next->isPast()) {
            return 'overdue';
        }
        if ($next->diffInDays($today) <= 30) {
            return 'due_soon';
        }

        return 'normal';
    }

    public function getCalibrationStatusAttribute(): string
    {
        if (!$this->next_calibration_date) {
            return 'not_applicable';
        }
        $today = Carbon::today();
        $next = Carbon::parse($this->next_calibration_date);

        if ($next->isPast()) {
            return 'overdue';
        }
        if ($next->diffInDays($today) <= 30) {
            return 'due_soon';
        }

        return 'normal';
    }

    public function scopeDuePm(Builder $query, int $days = 30): Builder
    {
        $target = Carbon::today()->addDays($days)->toDateString();
        return $query->whereNotNull('next_pm_date')->where('next_pm_date', '<=', $target);
    }

    public function scopeOverduePm(Builder $query): Builder
    {
        return $query->whereNotNull('next_pm_date')->where('next_pm_date', '<', Carbon::today()->toDateString());
    }

    public function scopeDueBattery(Builder $query, int $days = 30): Builder
    {
        $target = Carbon::today()->addDays($days)->toDateString();
        return $query->whereNotNull('next_battery_replace_date')->where('next_battery_replace_date', '<=', $target);
    }

    public function scopeDueGasket(Builder $query, int $days = 30): Builder
    {
        $target = Carbon::today()->addDays($days)->toDateString();
        return $query->whereNotNull('next_gasket_replace_date')->where('next_gasket_replace_date', '<=', $target);
    }

    public function scopeDueCalibration(Builder $query, int $days = 30): Builder
    {
        $target = Carbon::today()->addDays($days)->toDateString();
        return $query->whereNotNull('next_calibration_date')->where('next_calibration_date', '<=', $target);
    }
}
