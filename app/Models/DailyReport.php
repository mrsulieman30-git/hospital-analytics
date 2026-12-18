<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class DailyReport extends Model
{
    /**
     * Ensure pending-update approval columns exist on daily_reports before reading/writing on zero-downtime pulls.
     */
    public static function ensurePendingUpdateColumnsExist(): bool
    {
        try {
            if (! Schema::hasTable('daily_reports')) {
                return false;
            }

            $missingPendingFlag = ! Schema::hasColumn('daily_reports', 'has_pending_update');
            $missingPendingData = ! Schema::hasColumn('daily_reports', 'pending_update_data');
            $missingPendingMeta = ! Schema::hasColumn('daily_reports', 'pending_update_meta');

            if (! $missingPendingFlag && ! $missingPendingData && ! $missingPendingMeta) {
                return true;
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

            return Schema::hasColumn('daily_reports', 'has_pending_update')
                && Schema::hasColumn('daily_reports', 'pending_update_data')
                && Schema::hasColumn('daily_reports', 'pending_update_meta');
        } catch (\Throwable) {
            return false;
        }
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

    /**
     * Reports that count towards analytics, KPIs and cross-department audits.
     * Drafts and returned reports are work in progress and must never be summed or compared.
     */
    public function scopeCounted(Builder $query): Builder
    {
        return $query->whereIn('status', ['submitted', 'approved']);
    }

    /**
     * Pick one deterministic report per department from a collection (for dashboards and compliance grids).
     * Preference: approved, then submitted, then returned, then draft; newest id wins ties.
     *
     * @param  Collection<int, DailyReport>  $reports
     * @return Collection<string, DailyReport>
     */
    public static function representativeByDepartment($reports)
    {
        $rank = ['approved' => 4, 'submitted' => 3, 'returned' => 2, 'draft' => 1];

        return $reports
            ->groupBy('department')
            ->map(fn ($group) => $group
                ->sortByDesc(fn (self $r): array => [$rank[$r->status] ?? 0, (int) $r->id])
                ->first());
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
     * Automatically determine the operational shift based on department schedule:
     * - Emergency: Shift A (08:00 - 22:00), Shift B (22:00 - 08:00)
     * - Inpatient (IPD): Shift A (07:30 - 19:30), Shift B (19:30 - 07:30)
     * - Laboratory: Shift A (07:30 - 12:00 | On-Call 12:00 - 15:00), Shift B (16:00 - 20:30), Night (20:30 - 07:30)
     * - Reception: Morning (08:00 - 15:00), Afternoon (15:30 - 21:30), Night (21:30 - 07:30)
     * - Pharmacy / Default: Morning (08:00 - 14:00), Afternoon (14:00 - 21:00), Night (21:00 - 08:00)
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

        if ($department === 'laboratory') {
            if ($minutesOfDay >= (7 * 60 + 30) && $minutesOfDay < (15 * 60)) {
                return 'Shift A';
            }
            if ($minutesOfDay >= (15 * 60) && $minutesOfDay < (20 * 60 + 30)) {
                return 'Shift B';
            }

            return 'Night';
        }

        if ($department === 'reception') {
            if ($minutesOfDay >= (7 * 60 + 30) && $minutesOfDay < (15 * 60 + 15)) {
                return 'Morning';
            }
            if ($minutesOfDay >= (15 * 60 + 15) && $minutesOfDay < (21 * 60 + 30)) {
                return 'Afternoon';
            }

            return 'Night';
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
     * Get canonical shift options map [value => label] for any department (always includes 24-Hour shift).
     *
     * @return array<string, string>
     */
    public static function getShiftOptionsForDepartment(string $department, ?DepartmentForm $departmentForm = null): array
    {
        $options = match ($department) {
            'emergency' => [
                'Shift A' => 'Shift A (8:00 AM - 10:00 PM)',
                'Shift B' => 'Shift B (10:00 PM - 8:00 AM)',
                '24-Hour Daily Summary' => '24-Hour Daily Summary (24 Hours)',
            ],
            'inpatient' => [
                '24-Hour Daily Summary' => '24-Hour Daily Summary (7:30 AM - 7:30 AM)',
                'Shift A' => 'Shift A (7:30 AM - 7:30 PM)',
                'Shift B' => 'Shift B (7:30 PM - 7:30 AM)',
            ],
            'laboratory' => [
                '24-Hour Daily Summary' => '24-Hour Daily Summary (24 Hours)',
                'Shift A' => 'Shift A (7:30 AM - 12:00 PM | On-Call 12:00 PM - 3:00 PM)',
                'Shift B' => 'Shift B (4:00 PM - 8:30 PM)',
                'Night' => 'Night Shift (8:30 PM - 7:30 AM)',
            ],
            'reception' => [
                'Morning' => 'Morning Shift (8:00 AM - 3:00 PM)',
                'Afternoon' => 'Afternoon Shift (3:30 PM - 9:30 PM)',
                'Night' => 'Night Shift (9:30 PM - 7:30 AM)',
                '24-Hour Daily Summary' => '24-Hour Daily Summary (24 Hours)',
            ],
            default => [
                'Morning' => 'Morning Shift (8:00 AM - 2:00 PM)',
                'Afternoon' => 'Noon Shift (2:00 PM - 9:00 PM)',
                'Night' => 'Night Shift (9:00 PM - 8:00 AM)',
                '24-Hour Daily Summary' => '24-Hour Daily Summary (24 Hours)',
            ],
        };

        foreach ($departmentForm?->allowed_shifts ?? [] as $configuredShift) {
            if (is_string($configuredShift) && $configuredShift !== '' && $configuredShift !== 'Full Day' && ! array_key_exists($configuredShift, $options)) {
                $options[$configuredShift] = self::getShiftLabel($configuredShift, $department);
            }
        }

        return $options;
    }

    /**
     * Check whether a shift label represents a consolidated 24-hour daily report.
     */
    public static function isFullDayShift(string $shift): bool
    {
        $normalized = mb_strtolower(trim($shift));

        return in_array($normalized, [
            '24-hour daily summary',
            'full day',
            '24 hours',
            '24-hour shift',
        ], true);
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
                '24-Hour Daily Summary', 'Full Day' => '24-Hour Daily Summary (24 Hours)',
                default => $shift,
            };
        }

        if ($department === 'inpatient') {
            return match ($shift) {
                'Shift A' => 'Shift A (7:30 AM - 7:30 PM)',
                'Shift B' => 'Shift B (7:30 PM - 7:30 AM)',
                '24-Hour Daily Summary', 'Full Day' => '24-Hour Daily Summary (7:30 AM - 7:30 AM)',
                default => $shift,
            };
        }

        if ($department === 'laboratory') {
            return match ($shift) {
                'Shift A' => 'Shift A (7:30 AM - 12:00 PM | On-Call 12:00 PM - 3:00 PM)',
                'Shift B' => 'Shift B (4:00 PM - 8:30 PM)',
                'Night' => 'Night Shift (8:30 PM - 7:30 AM)',
                '24-Hour Daily Summary', 'Full Day' => '24-Hour Daily Summary (24 Hours)',
                default => $shift,
            };
        }

        if ($department === 'reception') {
            return match ($shift) {
                'Morning' => 'Morning Shift (8:00 AM - 3:00 PM)',
                'Afternoon', 'Noon' => 'Afternoon Shift (3:30 PM - 9:30 PM)',
                'Night' => 'Night Shift (9:30 PM - 7:30 AM)',
                '24-Hour Daily Summary', 'Full Day' => '24-Hour Daily Summary (24 Hours)',
                default => $shift,
            };
        }

        return match ($shift) {
            'Morning' => 'Morning Shift (8:00 AM - 2:00 PM)',
            'Afternoon', 'Noon' => 'Noon Shift (2:00 PM - 9:00 PM)',
            'Night' => 'Night Shift (9:00 PM - 8:00 AM)',
            '24-Hour Daily Summary', 'Full Day' => '24-Hour Daily Summary (24 Hours)',
            default => $shift,
        };
    }
}
