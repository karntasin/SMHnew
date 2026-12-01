<?php

namespace App\Models\Pharmacy;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PharmacyStockMovementLog extends Model
{
    protected $fillable = [
        'movement_id',
        'item_id',
        'location_id',
        'action',
        'old_values',
        'new_values',
        'stock_synced',
        'stock_delta',
        'reason',
        'user_id',
        'restored_at',
        'restored_by',
        'restored_from_log_id',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'stock_synced' => 'boolean',
            'stock_delta' => 'decimal:2',
            'restored_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(PharmacyItem::class, 'item_id');
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(PharmacyStockMovement::class, 'movement_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(PharmacyLocation::class, 'location_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function restoredByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by');
    }
}
