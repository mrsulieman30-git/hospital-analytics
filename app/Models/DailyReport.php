<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class DailyReport extends Model
{
    /**
     * Ensure pending-update approval columns exist on daily_reports before reading/writing on zero-downtime pulls.
     */
    public static function ensurePendingUpdateColumnsExist(): void
    {
        if (! Schema::hasTable('daily_reports')) {
            return;
        }

        $missingPendingFlag = ! Schema::hasColumn('daily_reports', 'has_pending_update');
        $missingPendingData = ! Schema::hasColumn('daily_reports', 'pending_update_data');
        $missingPendingMeta = ! Schema::hasColumn('daily_reports', 'pending_update_meta');

        if (! $missingPendingFlag && ! $missingPendingData && ! $missingPendingMeta) {
            return;
        }

        Schema::table('daily_reports', function (Blueprint $table) use ($missingPendingFlag, $missingPendingData, $missingPendingMeta): void {
            if ($missingPendingFlag) {
                $table->boolean('has_pending_update')->default(false)->after('status')->index();
            }
            if ($missingPendingData) {
                $table->json('pending_update_data')->nullable()->after('form_data');
            }
            if ($missingPendingMeta) {
                $table->json('pending_update_meta')->nullable()->after('pending_update_data');
            }
        });
    }

    /**
     * Ensure pending-update approval columns exist on daily_reports before reading/writing on zero-downtime pulls.
     */
    public static function ensurePendingUpdateColumnsExist(): void
    {
        if (! Schema::hasTable('daily_reports')) {
            return;
        }

        $missingPendingFlag = ! Schema::hasColumn('daily_reports', 'has_pending_update');
        $missingPendingData = ! Schema::hasColumn('daily_reports', 'pending_update_data');
        $missingPendingMeta = ! Schema::hasColumn('daily_reports', 'pending_update_meta');

        if (! $missingPendingFlag && ! $missingPendingData && ! $missingPendingMeta) {
            return;
        }

        Schema::table('daily_reports', function (Blueprint $table) use ($missingPendingFlag, $missingPendingData, $missingPendingMeta): void {
            if ($missingPendingFlag) {
                $table->boolean('has_pending_update')->default(false)->after('status')->index();
            }
            if ($missingPendingData) {
                $table->json('pending_update_data')->nullable()->after('form_data');
            }
            if ($missingPendingMeta) {
                $table->json('pending_update_meta')->nullable()->after('pending_update_data');
            }
        });
    }
    protected $fillable = [
        'department',
        'report_date',
        'shift',
        'form_code',
        'lead_staff_name',
        'status',
        'has_pending_update',
        'created_by',
        'submitted_by',
        'audited_by',
        'submitted_at',
        'audited_at',
        'audit_feedback',
        'form_data',
        'pending_update_data',
        'pending_update_meta',
        'summary_metrics',
    ];

    protected $casts = [
        'report_date' => 'date',
        'submitted_at' => 'datetime',
        'audited_at' => 'datetime',
        'has_pending_update' => 'boolean',
        'form_data' => 'array',
        'pending_update_data' => 'array',
        'pending_update_meta' => 'array',
        'summary_metrics' => 'array',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function auditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'audited_by');
    }

    public function getSubmitterNameAttribute(): string
    {
        if ($this->submitter && $this->submitter->isStealthSuperAdmin()) {
            return $this->submitter->resolvePublicActorName('Mohammad Sulieman');
        }

        return $this->submitter?->name ?? 'Department Supervisor';
    }

    public function getAuditorNameAttribute(): string
    {
        if ($this->auditor && $this->auditor->isStealthSuperAdmin()) {
            return $this->auditor->resolvePublicActorName('Mohammad Sulieman');
        }

        return $this->auditor?->name ?? 'Medical Directorate';
    }

    public function scopeForDepartment(Builder $query, string $department): Builder
    {
        return $query->where('department', $department);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', 'approved');
    }

    public function scopeForDateRange(Builder $query, string $startDate, string $endDate): Builder
    {
        return $query->whereBetween('report_date', [$startDate, $endDate]);
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isSubmitted(): bool
    {
        return $this->status === 'submitted';
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status) {
            'approved' => 'bg-emerald-500/10 text-emerald-500 border-emerald-500/20',
            'submitted' => 'bg-amber-500/10 text-amber-500 border-amber-500/20',
            'returned' => 'bg-rose-500/10 text-rose-500 border-rose-500/20',
            default => 'bg-slate-500/10 text-slate-400 border-slate-500/20',
        };
    }

    /**
     * Automatically determine the operational shift based on the department and hospital schedule:
     * - Emergency: Shift A (08:00 - 22:00), Shift B (22:00 - 08:00)
     * - Inpatient (IPD): Shift A (07:30 - 19:30), Shift B (19:30 - 07:30)
     * - Pharmacy / Reception / Default: Morning (08:00 - 14:00), Afternoon (14:00 - 21:00), Night (21:00 - 08:00)
     */
    public static function determineCurrentShift(?CarbonInterface $time = null, ?string $department = null): string
    {
        $time = $time ?? now();
        $hour = (int) $time->format('G');
        $minute = (int) $time->format('i');
        $minutesOfDay = ($hour * 60) + $minute;

        if ($department === 'emergency') {
            return ($hour >= 8 && $hour < 22) ? 'Shift A' : 'Shift B';
        }

        if ($department === 'inpatient') {
            return ($minutesOfDay >= (7 * 60 + 30) && $minutesOfDay < (19 * 60 + 30))
                ? 'Shift A'
                : 'Shift B';
        }

        if ($hour >= 8 && $hour < 14) {
            return 'Morning';
        }

        if ($hour >= 14 && $hour < 21) {
            return 'Afternoon';
        }

        return 'Night';
    }

    /**
     * Get shift display label with operational hours.
     */
    public static function getShiftLabel(string $shift, ?string $department = null): string
    {
        if ($department === 'emergency') {
            return match ($shift) {
                'Shift A' => 'Shift A (8:00 AM - 10:00 PM)',
                'Shift B' => 'Shift B (10:00 PM - 8:00 AM)',
                default => $shift,
            };
        }

        if ($department === 'inpatient') {
            return match ($shift) {
                'Shift A' => 'Shift A (7:30 AM - 7:30 PM)',
                'Shift B' => 'Shift B (7:30 PM - 7:30 AM)',
                '24-Hour Daily Summary' => '24-Hour Daily Summary (7:30 AM - 7:30 AM)',
                default => $shift,
            };
        }

        return match ($shift) {
            'Morning' => 'Morning Shift (08:00 - 14:00)',
            'Afternoon', 'Noon' => 'Noon Shift (14:00 - 21:00)',
            'Night' => 'Night Shift (21:00 - 08:00)',
            default => $shift,
        };
    }
}
