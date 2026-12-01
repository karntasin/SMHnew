<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class IpdInpatientSummary extends Model
{
    use HasFactory;

    protected $table = 'ipd_inpatient_summaries';

    protected $fillable = [
        'an',
        'hn',
        'vn',
        'patient_name',
        'age',
        'gender',
        'ward',
        'department',
        'pttype',
        'admit_date',
        'admit_time',
        'dc_date',
        'dc_time',
        'length_of_stay',
        'dc_status',
        'dc_type',
        'hospital_name',
        'form_data',
        'doctor_name',
        'doctor_license',
        'approved_by',
        'coder_name',
        'status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'form_data' => 'array',
        'length_of_stay' => 'integer',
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
