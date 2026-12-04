<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LabInventoryItem extends Model
{
    protected $fillable = [
        'item_key',
        'item_name',
        'category',
        'brand',
        'unit',
        'lot_number',
        'expiry_date',
        'baseline_quantity',
        'current_quantity',
        'source',
        'last_verified_at',
        'last_verified_by',
        'notes',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'baseline_quantity' => 'decimal:2',
            'current_quantity' => 'decimal:2',
            'last_verified_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function checkupEntries(): HasMany
    {
        return $this->hasMany(LabInventoryCheckupEntry::class, 'inventory_item_id')->orderByDesc('id');
    }
}
