<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HosxpVnScriptRule extends Model
{
    protected $table = 'hosxp_vn_script_rules';

    protected $fillable = [
        'rule_code',
        'name',
        'category',
        'severity',
        'description',
        'is_active',
        'config',
        'order_num',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'config' => 'array',
        'order_num' => 'integer',
    ];
}
