<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Model;

/**
 * ตารางอ้างอิงรหัสวินิจฉัยโรค ICD-10 (icd101s) ที่ดึงจากระบบ NHSO New e-Claim
 * เก็บบนฐานข้อมูล app_db (connection: mysql) เท่านั้น ไม่ยุ่งเกี่ยวกับ HOSxP
 */
class NhsoEclaimIcd101 extends Model
{
    protected $connection = 'mysql';

    protected $table = 'nhso_eclaim_icd101s';

    protected $fillable = [
        'remote_id',
        'code',
        'desc_r',
        'start_date',
        'end_date',
        'sex',
        'ptype',
        'valid',
        'raw_payload',
        'synced_at',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'valid' => 'boolean',
        'raw_payload' => 'array',
        'synced_at' => 'datetime',
    ];
}
