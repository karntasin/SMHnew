<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IpdChartAnnotation extends Model
{
    protected $connection = 'mysql';

    protected $table = 'ipd_chart_annotations';

    protected $fillable = [
        'an',
        'hn',
        'sheet_key',
        'strokes_json',
        'text_blocks_json',
        'updated_by',
    ];

    protected $casts = [
        'strokes_json' => 'array',
        'text_blocks_json' => 'array',
    ];

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
