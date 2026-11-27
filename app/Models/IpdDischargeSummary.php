<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class IpdDischargeSummary extends Model
{
    use HasFactory;

    protected $table = 'ipd_discharge_summaries';

    protected $fillable = [
        'an',
        'hn',
        'vn',
        'patient_name',
        'age',
        'gender',
        'affiliation',
        'ward',
        'pttype',
        'admit_date',
        'admit_time',
        'dc_date',
        'dc_time',
        'dc_status',
        'dc_type',
        'hospital_name',
        'form_data',
        'doctor_name',
        'doctor_license',
        'status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'form_data' => 'array',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
