<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QcReport extends Model
{
    protected $fillable = [
        'report_code',
        'report_date',
        'shift_label',
        'lead_staff_name',
        'status',
        'notes',
        'created_by',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'report_date' => 'date',
            'submitted_at' => 'datetime',
        ];
    }

    public function runs(): HasMany
    {
        return $this->hasMany(QcRun::class)->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
