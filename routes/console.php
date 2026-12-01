<?php

use App\Services\CutoffComplianceService;
use Carbon\Carbon;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('reports:check-cutoff {--date= : Target report date (Y-m-d)}', function (CutoffComplianceService $complianceService): int {
    $targetDate = Carbon::parse((string) ($this->option('date') ?: Carbon::today()->toDateString()))->toDateString();
    $status = $complianceService->evaluateForDate($targetDate);

    if ($status['overdue_count'] > 0) {
        $missingNames = array_map(fn (array $d): string => $d['name'].' (missing)', $status['missing_departments']);
        $draftNames = array_map(fn (array $d): string => $d['name'].' ('.$d['status'].')', $status['draft_departments']);
        $summary = implode(', ', array_merge($missingNames, $draftNames));
        $this->warn("Cutoff overdue for {$targetDate} (deadline {$status['cutoff_time']}): {$status['overdue_count']} department(s) pending — {$summary}");

        return self::SUCCESS;
    }

    $this->info("Cutoff check for {$targetDate}: {$status['submitted_count']}/{$status['total_departments']} departments compliant (deadline {$status['cutoff_time']}).");

    return self::SUCCESS;
})->purpose('Check hospital department reporting compliance against the configured cutoff deadline');

Schedule::command('reports:check-cutoff')->hourly();
