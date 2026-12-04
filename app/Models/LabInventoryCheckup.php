<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LabInventoryCheckup extends Model
{
    protected $fillable = [
        'report_code',
        'checkup_date',
        'week_start_date',
        'week_end_date',
        'week_label',
        'lead_staff_name',
        'status',
        'notes',
        'total_items_checked',
        'verified_items_count',
        'expired_count',
        'expiring_soon_count',
        'low_stock_count',
        'created_by',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'checkup_date' => 'date',
            'week_start_date' => 'date',
            'week_end_date' => 'date',
            'submitted_at' => 'datetime',
            'total_items_checked' => 'integer',
            'verified_items_count' => 'integer',
            'expired_count' => 'integer',
            'expiring_soon_count' => 'integer',
            'low_stock_count' => 'integer',
        ];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(LabInventoryCheckupEntry::class, 'checkup_id')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
