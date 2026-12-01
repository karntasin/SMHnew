<?php

namespace App\Models\Mra2;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Mra2AuditDetail extends Model
{
    use HasFactory;

    protected $table = 'mra2_audit_details';

    protected $fillable = [
        'mra2_audit_id',
        'mra2_criteria_id',
        'category',
        'item_code',
        'item_description',
        'hosxp_value',
        'max_score',
        'obtained_score',
        'is_correct',
        'result',
        'correct_value',
        'error_type',
        'auditor_comment',
    ];

    protected $casts = [
        'is_correct' => 'boolean',
        'max_score' => 'integer',
        'obtained_score' => 'integer',
    ];

    public function audit()
    {
        return $this->belongsTo(Mra2Audit::class, 'mra2_audit_id');
    }

    public function criteria()
    {
        return $this->belongsTo(Mra2Criteria::class, 'mra2_criteria_id');
    }

    public function setResult(string $result): void
    {
        $this->result = $result;
        $this->is_correct = ($result === 'pass');

        if ($result === 'pass') {
            $this->obtained_score = $this->max_score;
        } else {
            $this->obtained_score = 0;
        }

        $this->save();
        $this->audit?->calculateScores();
    }
}
