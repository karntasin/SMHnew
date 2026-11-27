<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IpdFormRevision extends Model
{
    protected $table = 'ipd_form_revisions';

    protected $fillable = [
        'form_type',
        'form_id',
        'an',
        'hn',
        'version_number',
        'action',
        'change_summary',
        'changed_fields',
        'snapshot_data',
        'edited_by',
    ];

    protected $casts = [
        'version_number' => 'integer',
        'changed_fields' => 'array',
        'snapshot_data' => 'array',
    ];

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }
}
