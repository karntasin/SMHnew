<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FirewallSecurityAuditRun extends Model
{
    protected $fillable = [
        'mode',
        'profile',
        'status',
        'triggered_channel',
        'source_ref',
        'summary',
        'triggered_by',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'summary' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function findings(): HasMany
    {
        return $this->hasMany(FirewallSecurityAuditFinding::class, 'run_id');
    }

    public function triggeredByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }
}
