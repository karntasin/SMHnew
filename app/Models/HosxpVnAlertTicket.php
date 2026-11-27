<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HosxpVnAlertTicket extends Model
{
    protected $table = 'hosxp_vn_alert_tickets';

    protected $fillable = [
        'token',
        'vn',
        'hn',
        'alert_type',
        'severity',
        'title',
        'message',
        'recommendation',
        'payload',
        'source_host',
        'staff_name',
        'computer_name',
        'opened_at',
        'acknowledged_at',
        'acknowledged_by',
        'expires_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'opened_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
