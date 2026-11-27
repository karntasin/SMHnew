<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FirewallSecurityAuditFinding extends Model
{
    protected $fillable = [
        'run_id',
        'fingerprint',
        'source',
        'verdict',
        'severity',
        'attack_class',
        'title',
        'description',
        'root_cause',
        'trust_boundary',
        'affected_surface',
        'trace',
        'evidence',
        'conditions',
        'fortigate_rules',
        'webapp_remediation',
        'ioc_candidates',
        'remediation_status',
        'resolved_by',
        'resolved_at',
        'resolution_note',
    ];

    protected $casts = [
        'trace' => 'array',
        'evidence' => 'array',
        'conditions' => 'array',
        'fortigate_rules' => 'array',
        'webapp_remediation' => 'array',
        'ioc_candidates' => 'array',
        'resolved_at' => 'datetime',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(FirewallSecurityAuditRun::class, 'run_id');
    }

    public function resolvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
