<?php

namespace App\Models\Mra2;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Mra2Audit extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'mra2_audits';

    protected $fillable = [
        'uuid',
        'vn',
        'an',
        'hn',
        'cid',
        'patient_name',
        'birthdate',
        'pttype',
        'pttype_name',
        'visit_date',
        'visit_time',
        'discharge_date',
        'doctor_name',
        'doctor_code',
        'department',
        'department_code',
        'ward_name',
        'ward_code',
        'chief_complaint',
        'pdx',
        'pdx_icd10',
        'bp_systolic',
        'bp_diastolic',
        'pulse',
        'temperature',
        'respiratory_rate',
        'auditor_id',
        'status',
        'audit_type',
        'audit_target',
        'total_score',
        'total_max_score',
        'total_obtained_score',
        'total_items',
        'correct_items',
        'accuracy_percentage',
        'final_diagnosis_accuracy',
        'coding_accuracy',
        'summary_notes',
        'audited_at',
        'deleted_by',
        'deleted_by_name',
        'delete_reason',
    ];

    protected $casts = [
        'visit_date' => 'date',
        'birthdate' => 'date',
        'discharge_date' => 'date',
        'audited_at' => 'datetime',
        'final_diagnosis_accuracy' => 'boolean',
        'coding_accuracy' => 'boolean',
        'accuracy_percentage' => 'decimal:2',
        'total_score' => 'decimal:2',
        'total_max_score' => 'decimal:2',
        'total_obtained_score' => 'decimal:2',
        'pulse' => 'decimal:1',
        'temperature' => 'decimal:1',
        'hn' => 'string',
        'vn' => 'string',
        'an' => 'string',
        'deleted_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function setHnAttribute(mixed $value): void
    {
        $hn = trim((string) ($value ?? ''));
        if ($hn !== '' && preg_match('/^\d+$/', $hn) && strlen($hn) < 9) {
            $hn = str_pad($hn, 9, '0', STR_PAD_LEFT);
        }
        $this->attributes['hn'] = $hn;
    }

    public function details()
    {
        return $this->hasMany(Mra2AuditDetail::class, 'mra2_audit_id');
    }

    public function auditor()
    {
        return $this->belongsTo(User::class, 'auditor_id');
    }

    public function deleter()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Get QR Code target URL
     */
    public function getQrCodeUrlAttribute(): string
    {
        return url('/mra2/chart/' . $this->uuid);
    }

    /**
     * คำนวณคะแนนจากการตรวจประเมิน
     */
    public function calculateScores(): void
    {
        $details = $this->details()->with('criteria')->get();

        $totalMax = 0;
        $totalObtained = 0;
        $totalItems = 0;
        $correctItems = 0;

        foreach ($details as $detail) {
            $criteria = $detail->criteria;
            if (!$criteria) {
                continue;
            }

            // ถ้าเลือก 'na' จะไม่นำมาคิดคะแนนและไม่เป็นตัวหาร
            if ($detail->result === 'na') {
                continue;
            }

            if ($criteria->is_bonus) {
                // โบนัส: ไม่นำข้อนี้ไปเป็นตัวหาร (ไม่เพิ่ม totalMax และไม่นับใน totalItems ของเกณฑ์หลัก)
                if ($detail->result === 'pass') {
                    $totalObtained += ($detail->obtained_score ?: ($criteria->max_score ?: 1));
                }
            } elseif ($criteria->is_deduction) {
                // เกณฑ์หักคะแนน: ไม่เป็นตัวหาร หักเมื่อ fail
                if ($detail->result === 'fail') {
                    $deduct = ($detail->obtained_score ?: ($criteria->max_score ?: 1));
                    $totalObtained = max(0, $totalObtained - $deduct);
                }
            } else {
                // เกณฑ์ปกติ: คิดเป็นตัวหาร
                $totalItems++;
                $maxPts = ($detail->max_score ?: ($criteria->max_score ?: 1));
                $totalMax += $maxPts;
                if ($detail->result === 'pass') {
                    $totalObtained += ($detail->obtained_score ?: $maxPts);
                    $correctItems++;
                }
            }
        }

        $percentage = $totalMax > 0 ? round(($totalObtained / $totalMax) * 100, 2) : 0;
        // คะแนนรวมไม่เกิน 100%
        $percentage = min(100.0, max(0.0, $percentage));

        $this->total_items = $totalItems;
        $this->correct_items = $correctItems;
        $this->total_max_score = $totalMax;
        $this->total_obtained_score = $totalObtained;
        $this->total_score = $totalObtained;
        $this->accuracy_percentage = $percentage;

        $this->saveQuietly();
    }

    /**
     * ระดับคุณภาพ (Grade / Quality Status)
     */
    public function getQualityGradeAttribute(): array
    {
        $pct = (float) $this->accuracy_percentage;

        if ($this->status === 'pending') {
            return ['grade' => '-', 'label' => 'รอตรวจ', 'color' => 'gray'];
        }

        if ($pct >= 90) {
            return ['grade' => 'A', 'label' => 'ดีเยี่ยม', 'color' => 'emerald'];
        } elseif ($pct >= 80) {
            return ['grade' => 'B', 'label' => 'ดี', 'color' => 'blue'];
        } elseif ($pct >= 70) {
            return ['grade' => 'C', 'label' => 'ผ่านเกณฑ์', 'color' => 'amber'];
        } else {
            return ['grade' => 'D', 'label' => 'ต้องปรับปรุง', 'color' => 'rose'];
        }
    }
}
