<?php

namespace App\Services;

use App\Models\DepartmentForm;
use App\Models\QcReport;
use App\Models\QcRun;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class LabQcAnalysisService
{
    private static bool $tablesVerified = false;

    /**
     * Guarantee `qc_reports` and `qc_runs` tables exist on fresh deployments before querying.
     */
    public static function ensureQcTablesExist(): void
    {
        if (self::$tablesVerified) {
            return;
        }

        if (! Schema::hasTable('qc_reports')) {
            Schema::create('qc_reports', function (Blueprint $table): void {
                $table->id();
                $table->string('report_code')->unique();
                $table->date('report_date')->index();
                $table->string('shift_label')->default('Routine QC Calibration');
                $table->string('lead_staff_name');
                $table->string('status')->default('submitted');
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('qc_runs')) {
            Schema::create('qc_runs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('qc_report_id')->constrained('qc_reports')->cascadeOnDelete();
                $table->string('test_name')->index();
                $table->string('analyzer');
                $table->decimal('standard_absorption', 10, 4);
                $table->decimal('measured_absorption', 10, 4);
                $table->decimal('deviation_percent', 8, 2)->default(0);
                $table->string('qc_status')->default('passed');
                $table->string('calibrator_lot')->nullable();
                $table->string('calibrated_by')->nullable();
                $table->timestamp('run_at')->index();
                $table->text('corrective_action')->nullable();
                $table->string('pattern_type')->default('insufficient_baseline');
                $table->text('comparison_text')->nullable();
                $table->text('trend_analysis_text')->nullable();
                $table->json('analysis_meta')->nullable();
                $table->timestamps();

                $table->index(['test_name', 'run_at']);
            });
        }

        self::$tablesVerified = true;
    }

    /**
     * Standard pre-configured clinical laboratory QC tests with analyzers & reference standard absorptions.
     *
     * @var array<int, array{test_name: string, analyzer: string, standard_absorption: float}>
     */
    public const DEFAULT_QC_CATALOG = [
        ['test_name' => 'Blood Glucose (Fasting / Random)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.385],
        ['test_name' => 'Serum Creatinine (Jaffe Kinetic)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.290],
        ['test_name' => 'Blood Urea Nitrogen (BUN) / Urea', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.415],
        ['test_name' => 'AST / SGOT (Transaminase)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.175],
        ['test_name' => 'ALT / SGPT (Transaminase)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.185],
        ['test_name' => 'Total Bilirubin (DSA Mod.)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.520],
        ['test_name' => 'Direct Bilirubin', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.470],
        ['test_name' => 'Total Cholesterol (CHOD-PAP)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.345],
        ['test_name' => 'Triglycerides (GPO-PAP)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.315],
        ['test_name' => 'Serum Uric Acid', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.265],
        ['test_name' => 'Total Protein (Biuret)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.440],
        ['test_name' => 'Serum Albumin (BCG)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.395],
        ['test_name' => 'Alkaline Phosphatase (ALP)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.210],
        ['test_name' => 'Electrolytes: Sodium (Na+ ISE)', 'analyzer' => 'ISE Electrolyte Pro', 'standard_absorption' => 140.000],
        ['test_name' => 'Electrolytes: Potassium (K+ ISE)', 'analyzer' => 'ISE Electrolyte Pro', 'standard_absorption' => 4.000],
        ['test_name' => 'Electrolytes: Chloride (Cl- ISE)', 'analyzer' => 'ISE Electrolyte Pro', 'standard_absorption' => 100.000],
        ['test_name' => 'CBC / 5-Part Control (Sysmex)', 'analyzer' => 'Mindray BC5000 CBC Analyzer', 'standard_absorption' => 1.000],
        ['test_name' => 'HbA1c Glycated Hemoglobin', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.145],
    ];

    /**
     * Build the full catalog merging defaults, configured form options, and historical custom QC tests,
     * enriched with live history status (total runs, last reading, last date, and never-QC'd flag).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCatalogWithStatus(?DepartmentForm $deptForm = null): array
    {
        self::ensureQcTablesExist();
        $deptForm ??= DepartmentForm::forSlug('laboratory');

        $catalogMap = [];
        foreach (self::DEFAULT_QC_CATALOG as $item) {
            $key = $this->normalizeTestKey($item['test_name']);
            $catalogMap[$key] = $item;
        }

        $configuredNames = $deptForm?->dropdown_options['qc_tests'] ?? [];
        if (is_array($configuredNames)) {
            foreach ($configuredNames as $name) {
                $clean = trim((string) $name);
                if ($clean === '') {
                    continue;
                }
                $key = $this->normalizeTestKey($clean);
                if (! isset($catalogMap[$key])) {
                    $catalogMap[$key] = [
                        'test_name' => $clean,
                        'analyzer' => 'Mindray BA 88A',
                        'standard_absorption' => 0.300,
                    ];
                }
            }
        }

        // Group existing QcRun entries by normalized test_name for single-query lookup
        $allRuns = QcRun::query()
            ->orderByDesc('run_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn (QcRun $r): string => $this->normalizeTestKey($r->test_name));

        // Include any custom test names from historical QcRun records not in base catalog
        foreach ($allRuns as $normKey => $runs) {
            if (! isset($catalogMap[$normKey]) && $runs->isNotEmpty()) {
                /** @var QcRun $latest */
                $latest = $runs->first();
                $catalogMap[$normKey] = [
                    'test_name' => $latest->test_name,
                    'analyzer' => $latest->analyzer,
                    'standard_absorption' => (float) $latest->standard_absorption,
                ];
            }
        }

        $result = [];
        foreach ($catalogMap as $normKey => $meta) {
            $runs = $allRuns->get($normKey, collect());
            /** @var QcRun|null $latest */
            $latest = $runs->first();

            $last30 = $runs->take(30)->reverse()->values()->map(fn (QcRun $r): array => [
                'id' => $r->id,
                'measured' => (float) $r->measured_absorption,
                'standard' => (float) $r->standard_absorption,
                'deviation_percent' => (float) $r->deviation_percent,
                'qc_status' => $r->qc_status,
                'run_at' => $r->run_at?->toDateTimeString(),
                'run_date_label' => $r->run_at?->format('d M Y'),
            ])->all();

            $result[] = [
                'test_name' => $meta['test_name'],
                'analyzer' => $latest?->analyzer ?: $meta['analyzer'],
                'standard_absorption' => $latest ? (float) $latest->standard_absorption : (float) $meta['standard_absorption'],
                'total_runs' => $runs->count(),
                'never_qcd' => $runs->isEmpty(),
                'last_measured' => $latest ? (float) $latest->measured_absorption : null,
                'last_status' => $latest?->qc_status,
                'last_pattern' => $latest?->pattern_type,
                'last_run_at' => $latest?->run_at?->toIso8601String(),
                'last_run_date_label' => $latest?->run_at?->format('d M Y'),
                'last_comparison_text' => $latest?->comparison_text,
                'last_trend_analysis' => $latest?->trend_analysis_text,
                'recent_readings' => $last30,
            ];
        }

        return $result;
    }

    /**
     * Evaluate a single QC run against the previous run and cumulative last 30 readings for the same test/reagent.
     *
     * @return array<string, mixed>
     */
    public function evaluateSingleRun(
        string $testName,
        float $standardAbs,
        float $measuredAbs,
        ?Carbon $runAt = null,
        ?int $excludeRunId = null
    ): array {
        self::ensureQcTablesExist();
        $runAt ??= now();
        $cleanName = trim($testName);
        $absDiff = abs($measuredAbs - $standardAbs);
        $deviationPct = $standardAbs > 0 ? round(($absDiff / $standardAbs) * 100, 2) : 0.0;
        $signedDevPct = $standardAbs > 0 ? round((($measuredAbs - $standardAbs) / $standardAbs) * 100, 2) : 0.0;

        if ($deviationPct <= 5.0) {
            $qcStatus = 'passed';
        } elseif ($deviationPct <= 10.0) {
            $qcStatus = 'drift';
        } else {
            $qcStatus = 'failed';
        }

        // Fetch up to 29 prior runs for this exact reagent/test so current run makes a cumulative window of <= 30
        $priorQuery = QcRun::query()
            ->whereRaw('LOWER(TRIM(test_name)) = ?', [mb_strtolower($cleanName)])
            ->where('run_at', '<=', $runAt)
            ->orderByDesc('run_at')
            ->orderByDesc('id');

        if ($excludeRunId !== null) {
            $priorQuery->where('id', '!=', $excludeRunId);
        }

        $priorRunsDesc = $priorQuery->limit(29)->get();
        /** @var QcRun|null $previousRun */
        $previousRun = $priorRunsDesc->first();

        $todayValStr = $this->formatReading($measuredAbs, $standardAbs);
        $stdValStr = $this->formatReading($standardAbs, $standardAbs);
        $signedStdPctStr = ($signedDevPct >= 0 ? '+' : '').number_format($signedDevPct, 1).'%';

        if ($previousRun !== null) {
            $prevMeasured = (float) $previousRun->measured_absorption;
            $prevValStr = $this->formatReading($prevMeasured, $standardAbs);
            $prevDateLabel = $previousRun->run_at ? $previousRun->run_at->format('d M Y') : 'prior date';
            $deltaVsPrev = $measuredAbs - $prevMeasured;
            $pctVsPrev = $prevMeasured > 0 ? (($deltaVsPrev / $prevMeasured) * 100) : 0.0;

            if (abs($deltaVsPrev) < 0.0005) {
                $directionText = 'identical to before';
            } elseif ($deltaVsPrev < 0) {
                $directionText = 'lower than before';
            } else {
                $directionText = 'higher than before';
            }

            $deltaStr = ($deltaVsPrev >= 0 ? '+' : '').number_format($deltaVsPrev, 3);
            $pctPrevStr = ($pctVsPrev >= 0 ? '+' : '').number_format($pctVsPrev, 1).'%';

            $comparisonText = "Previous QC run was {$prevValStr} on {$prevDateLabel} and today it is {$todayValStr}, which is {$directionText} ({$deltaStr} / {$pctPrevStr} vs previous; {$signedStdPctStr} from Std Abs {$stdValStr}).";
        } else {
            $comparisonText = "Baseline QC run: no prior reading logged for {$cleanName}; today's reading is {$todayValStr} ({$signedStdPctStr} vs Std Abs {$stdValStr}).";
        }

        // Build cumulative window in chronological order [oldest ... current]
        $windowReadings = $priorRunsDesc->reverse()->map(fn (QcRun $r): array => [
            'measured' => (float) $r->measured_absorption,
            'standard' => (float) $r->standard_absorption,
            'deviation_percent' => (float) $r->deviation_percent,
        ])->values()->all();

        $windowReadings[] = [
            'measured' => $measuredAbs,
            'standard' => $standardAbs,
            'deviation_percent' => $deviationPct,
        ];

        $windowCount = count($windowReadings);
        $measuredSeries = array_column($windowReadings, 'measured');
        $mean = array_sum($measuredSeries) / max(1, $windowCount);
        $variance = 0.0;
        if ($windowCount > 1) {
            foreach ($measuredSeries as $val) {
                $variance += ($val - $mean) ** 2;
            }
            $variance /= ($windowCount - 1);
        }
        $sd = sqrt($variance);
        $cvPercent = $mean > 0 ? round(($sd / $mean) * 100, 2) : 0.0;
        $minVal = min($measuredSeries);
        $maxVal = max($measuredSeries);

        // Linear regression slope across window index 0..(N-1)
        $slope = 0.0;
        if ($windowCount >= 3) {
            $xMean = ($windowCount - 1) / 2.0;
            $num = 0.0;
            $den = 0.0;
            foreach ($measuredSeries as $idx => $yVal) {
                $dx = $idx - $xMean;
                $num += $dx * ($yVal - $mean);
                $den += $dx * $dx;
            }
            $slope = $den > 0 ? ($num / $den) : 0.0;
        }
        $relativeSlope = $mean > 0 ? ($slope / $mean) : 0.0;

        // Detect consecutive same-side offset streak relative to standard_absorption
        $sameSideStreak = 0;
        $lastSide = 0;
        foreach (array_reverse($windowReadings) as $pt) {
            $diff = $pt['measured'] - $pt['standard'];
            $side = abs($diff) < 0.0001 ? 0 : ($diff > 0 ? 1 : -1);
            if ($side === 0) {
                break;
            }
            if ($lastSide === 0) {
                $lastSide = $side;
            }
            if ($side === $lastSide) {
                $sameSideStreak++;
            } else {
                break;
            }
        }

        // Detect monotonic upward or downward skew streak
        $monotonicUp = 1;
        $monotonicDown = 1;
        for ($i = $windowCount - 1; $i > 0; $i--) {
            if ($measuredSeries[$i] > $measuredSeries[$i - 1]) {
                $monotonicUp++;
            } else {
                break;
            }
        }
        for ($i = $windowCount - 1; $i > 0; $i--) {
            if ($measuredSeries[$i] < $measuredSeries[$i - 1]) {
                $monotonicDown++;
            } else {
                break;
            }
        }
        $monotonicStreak = max($monotonicUp, $monotonicDown);

        $meanStr = $this->formatReading($mean, $standardAbs);
        $sdStr = number_format($sd, 3);
        $cvStr = number_format($cvPercent, 1).'%';

        if ($qcStatus === 'failed' || ($qcStatus === 'drift' && $cvPercent > 6.0)) {
            $patternType = 'deviating';
            $trendText = "Deviating (Out-of-Control across {$windowCount}/30 runs): Reading deviates {$deviationPct}% from Std Abs {$stdValStr} (Cumulative Mean {$meanStr}, SD {$sdStr}, CV {$cvStr}). Recalibrate analyzer and inspect reagent/calibrator integrity.";
        } elseif ($windowCount >= 4 && ($monotonicStreak >= 4 || abs($relativeSlope) >= 0.015)) {
            $patternType = 'skewing';
            $skewDir = $relativeSlope >= 0 ? 'upward' : 'downward';
            $trendText = "Skewing ({$skewDir} progressive drift across {$windowCount}/30 cumulative runs): Mean {$meanStr}, SD {$sdStr}, CV {$cvStr}. Consecutive readings are trending {$skewDir} — check reagent stability or optical calibration.";
        } elseif ($windowCount >= 4 && $sameSideStreak >= 4 && $cvPercent <= 4.0) {
            $patternType = 'fixed_pattern';
            $sideLabel = $lastSide > 0 ? 'above' : 'below';
            $trendText = "Following Fixed Pattern (Systematic Offset): Last {$sameSideStreak} consecutive readings sit consistently {$sideLabel} Std Abs {$stdValStr} with tight precision (Mean {$meanStr}, CV {$cvStr}). Review calibration factor.";
        } elseif ($qcStatus === 'drift') {
            $patternType = 'deviating';
            $trendText = "Deviating (Drift Warning {$deviationPct}% across {$windowCount}/30 cumulative runs): Mean {$meanStr}, SD {$sdStr}, CV {$cvStr}. Monitor closely and repeat QC verification.";
        } elseif ($windowCount < 3) {
            $patternType = 'insufficient_baseline';
            $trendText = "Building Baseline ({$windowCount} of 30 cumulative runs): Reading is within acceptable control (<= 5% from Std Abs {$stdValStr}). Log at least 3 runs to unlock full pattern analytics.";
        } else {
            $patternType = 'stable';
            $trendText = "Stable / In Control across {$windowCount}/30 cumulative readings (Mean {$meanStr}, SD {$sdStr}, CV {$cvStr}): Values remain balanced around Std Abs {$stdValStr} with no skew or fixed offset.";
        }

        return [
            'deviation_percent' => $deviationPct,
            'signed_deviation_percent' => $signedDevPct,
            'qc_status' => $qcStatus,
            'pattern_type' => $patternType,
            'comparison_text' => $comparisonText,
            'trend_analysis_text' => $trendText,
            'analysis_meta' => [
                'prior_run_id' => $previousRun?->id,
                'prior_measured' => $previousRun ? (float) $previousRun->measured_absorption : null,
                'prior_date' => $previousRun?->run_at?->toDateString(),
                'window_count' => $windowCount,
                'window_mean' => round($mean, 4),
                'window_sd' => round($sd, 4),
                'window_cv' => $cvPercent,
                'min_val' => round($minVal, 4),
                'max_val' => round($maxVal, 4),
                'slope_per_run' => round($slope, 5),
                'same_side_streak' => $sameSideStreak,
                'monotonic_streak' => $monotonicStreak,
            ],
        ];
    }

    /**
     * Build the comprehensive Master QC Report summarizing all submitted reports, cumulative 30-run status per test,
     * and an explicit compliance reminder naming all tests that have never been QC'd before.
     *
     * @return array<string, mixed>
     */
    public function buildMasterReport(?string $startDate = null, ?string $endDate = null, ?string $analyzer = null): array
    {
        self::ensureQcTablesExist();
        $reportsQuery = QcReport::query()
            ->with(['runs' => function ($q) use ($analyzer): void {
                if (! empty($analyzer)) {
                    $q->where('analyzer', $analyzer);
                }
                $q->orderBy('id');
            }])
            ->orderByDesc('report_date')
            ->orderByDesc('id');

        if (! empty($startDate)) {
            $reportsQuery->whereDate('report_date', '>=', $startDate);
        }
        if (! empty($endDate)) {
            $reportsQuery->whereDate('report_date', '<=', $endDate);
        }
        if (! empty($analyzer)) {
            $reportsQuery->whereHas('runs', fn ($q) => $q->where('analyzer', $analyzer));
        }

        $reports = $reportsQuery->get();

        $allRunsInRange = $reports->flatMap->runs;
        $totalRuns = $allRunsInRange->count();
        $passedCount = $allRunsInRange->where('qc_status', 'passed')->count();
        $driftCount = $allRunsInRange->where('qc_status', 'drift')->count();
        $failedCount = $allRunsInRange->where('qc_status', 'failed')->count();
        $passRate = $totalRuns > 0 ? round(($passedCount / $totalRuns) * 100, 1) : 0.0;

        // Global catalog status checks EVER-logged runs for "never QC'd before" compliance reminder
        $catalogStatus = $this->getCatalogWithStatus();
        $neverQcdTests = array_values(array_map(
            fn (array $item): string => $item['test_name'],
            array_filter($catalogStatus, fn (array $item): bool => (bool) $item['never_qcd'])
        ));

        $testSummaries = [];
        foreach ($catalogStatus as $item) {
            if (! empty($analyzer) && strcasecmp((string) $item['analyzer'], $analyzer) !== 0 && $item['total_runs'] === 0) {
                continue;
            }
            $normKey = $this->normalizeTestKey($item['test_name']);
            $runsForTestInRange = $allRunsInRange
                ->filter(fn (QcRun $r): bool => $this->normalizeTestKey($r->test_name) === $normKey)
                ->values();

            /** @var QcRun|null $latestInRange */
            $latestInRange = $runsForTestInRange->sortByDesc(fn (QcRun $r) => ($r->run_at?->timestamp ?? 0).'-'.$r->id)->first();
            $recentReadings = $item['recent_readings'] ?? [];
            $values = array_column($recentReadings, 'measured');
            $mean30 = count($values) > 0 ? round(array_sum($values) / count($values), 3) : null;

            $testSummaries[] = [
                'test_name' => $item['test_name'],
                'analyzer' => $latestInRange?->analyzer ?? $item['analyzer'],
                'standard_absorption' => $latestInRange?->standard_absorption ?? $item['standard_absorption'],
                'never_qcd' => $item['never_qcd'],
                'total_runs_all_time' => $item['total_runs'],
                'runs_in_period' => $runsForTestInRange->count(),
                'latest_measured' => $latestInRange?->measured_absorption ?? $item['last_measured'],
                'latest_deviation' => $latestInRange?->deviation_percent,
                'latest_status' => $latestInRange?->qc_status ?? $item['last_status'],
                'latest_pattern' => $latestInRange?->pattern_type ?? $item['last_pattern'],
                'latest_run_date' => $latestInRange?->run_at?->format('d M Y') ?? $item['last_run_date_label'],
                'mean_last_30' => $mean30,
                'comparison_text' => $latestInRange?->comparison_text ?? $item['last_comparison_text'],
                'trend_analysis_text' => $latestInRange?->trend_analysis_text ?? $item['last_trend_analysis'],
            ];
        }

        return [
            'generated_at' => now()->format('Y-m-d H:i'),
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'analyzer' => $analyzer,
            ],
            'summary' => [
                'total_reports' => $reports->count(),
                'total_runs' => $totalRuns,
                'passed_count' => $passedCount,
                'drift_count' => $driftCount,
                'failed_count' => $failedCount,
                'pass_rate' => $passRate,
                'catalog_total' => count($catalogStatus),
                'covered_tests_count' => count($catalogStatus) - count($neverQcdTests),
                'never_qcd_count' => count($neverQcdTests),
            ],
            'never_qcd_tests' => $neverQcdTests,
            'test_summaries' => $testSummaries,
            'reports' => $reports,
        ];
    }

    public function normalizeTestKey(string $testName): string
    {
        return mb_strtolower(trim($testName));
    }

    private function formatReading(float $val, float $stdRef): string
    {
        return $stdRef >= 10.0 ? number_format($val, 1) : number_format($val, 3);
    }
}
