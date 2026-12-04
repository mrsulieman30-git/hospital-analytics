<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LabInventorySupplyOrder extends Model
{
    protected $fillable = [
        'inventory_item_id',
        'daily_report_id',
        'item_name',
        'item_key',
        'category',
        'brand',
        'unit',
        'ordered_quantity',
        'status',
        'source',
        'lot_number',
        'expiry_date',
        'received_quantity',
        'requested_by',
        'requested_at',
        'supplied_by',
        'supplied_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'ordered_quantity' => 'decimal:2',
            'received_quantity' => 'decimal:2',
            'expiry_date' => 'date',
            'requested_at' => 'datetime',
            'supplied_at' => 'datetime',
        ];
    }

    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(LabInventoryItem::class, 'inventory_item_id');
    }

    public function dailyReport(): BelongsTo
    {
        return $this->belongsTo(DailyReport::class, 'daily_report_id');
    }
}
