<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LabInventoryCheckupEntry extends Model
{
    protected $fillable = [
        'checkup_id',
        'inventory_item_id',
        'item_name',
        'category',
        'brand',
        'unit',
        'lot_number',
        'expiry_date',
        'baseline_quantity',
        'current_quantity',
        'remaining_percent',
        'is_verified',
        'verified_by',
        'verified_at',
        'expiry_status',
        'stock_status',
        'needs_restock',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'baseline_quantity' => 'decimal:2',
            'current_quantity' => 'decimal:2',
            'remaining_percent' => 'decimal:2',
            'is_verified' => 'boolean',
            'verified_at' => 'datetime',
            'needs_restock' => 'boolean',
        ];
    }

    public function checkup(): BelongsTo
    {
        return $this->belongsTo(LabInventoryCheckup::class, 'checkup_id');
    }

    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(LabInventoryItem::class, 'inventory_item_id');
    }
}
