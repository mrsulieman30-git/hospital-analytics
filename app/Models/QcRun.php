<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QcRun extends Model
{
    protected $fillable = [
        'qc_report_id',
        'test_name',
        'analyzer',
        'standard_absorption',
        'measured_absorption',
        'deviation_percent',
        'qc_status',
        'calibrator_lot',
        'calibrated_by',
        'run_at',
        'corrective_action',
        'pattern_type',
        'comparison_text',
        'trend_analysis_text',
        'analysis_meta',
    ];

    protected function casts(): array
    {
        return [
            'standard_absorption' => 'float',
            'measured_absorption' => 'float',
            'deviation_percent' => 'float',
            'run_at' => 'datetime',
            'analysis_meta' => 'array',
        ];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(QcReport::class, 'qc_report_id');
    }
}
