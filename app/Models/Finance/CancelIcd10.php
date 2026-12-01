<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Model;

/**
 * ตาราง cancel_icd10 บน app_db (mysql)
 * เก็บรหัสโรค ICD-10 จาก HOSxP (ตาราง icd101) ที่ไม่ตรงกับตาราง nhso_eclaim_icd101s
 */
class CancelIcd10 extends Model
{
    protected $connection = 'mysql';

    protected $table = 'cancel_icd10';

    protected $fillable = [
        'code',
        'normalized_code',
        'name',
        'spclty',
        'tname',
        'code3',
        'code4',
        'code5',
        'sex',
        'ipd_valid',
        'icd10compat',
        'icd10tmcompat',
        'active_status',
        'hos_guid',
        'hos_guid_ext',
        'codeset',
        'synced_at',
    ];

    protected $casts = [
        'sex' => 'integer',
        'synced_at' => 'datetime',
    ];
}
