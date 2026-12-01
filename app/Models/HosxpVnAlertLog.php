<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HosxpVnAlertLog extends Model
{
    protected $table = 'hosxp_vn_alert_logs';

    protected $fillable = [
        'vn',
        'hn',
        'has_alert',
        'severity',
        'alert_title',
        'source_host',
        'computer_name',
        'staff_name',
        'execution_time_ms',
    ];

    protected $casts = [
        'has_alert' => 'boolean',
        'execution_time_ms' => 'float',
    ];
}
