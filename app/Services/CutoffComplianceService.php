<?php

namespace App\Services;

use App\Models\DailyReport;
use App\Models\DepartmentForm;
use App\Models\HospitalSetting;
use Carbon\Carbon;

class CutoffComplianceService
{
    /**
     * Evaluate departmental report submission compliance against the configured cutoff deadline.
     *
     * @return array{
     *     date: string,
     *     cutoff_time: string,
     *     is_past_cutoff: bool,
     *     total_departments: int,
     *     submitted_count: int,
     *     missing_departments: array<int, array{slug: string, name: string, status: string}>,
     *     draft_departments: array<int, array{slug: string, name: string, status: string}>,
     *     overdue_count: int
     * }
     */
    public function evaluateForDate(string $date, ?Carbon $now = null): array
    {
        $targetDate = Carbon::parse($date)->toDateString();
        $current = $now ?? Carbon::now();
        $hospital = HospitalSetting::current();
        $rawCutoff = trim((string) ($hospital->submission_deadline ?: '08:30'));
        $cutoffTime = preg_match('/^\d{1,2}:\d{2}/', $rawCutoff, $m) ? $m[0] : '08:30';

        $todayStr = $current->toDateString();
        if ($targetDate < $todayStr) {
            $isPastCutoff = true;
        } elseif ($targetDate > $todayStr) {
            $isPastCutoff = false;
        } else {
            $cutoffMoment = Carbon::parse("{$targetDate} {$cutoffTime}");
            $isPastCutoff = $current->greaterThan($cutoffMoment);
        }

        $departments = DepartmentForm::where('is_active', true)->orderBy('sort_order')->get();
        $submissions = DailyReport::whereDate('report_date', $targetDate)
            ->orderByDesc('id')
            ->get()
            ->keyBy('department');

        $missingDepartments = [];
        $draftDepartments = [];
        $submittedCount = 0;

        foreach ($departments as $department) {
            $report = $submissions->get($department->slug);
            if (! $report) {
                $missingDepartments[] = [
                    'slug' => $department->slug,
                    'name' => $department->name_en,
                    'status' => 'missing',
                ];
            } elseif (! in_array($report->status, ['submitted', 'approved'], true)) {
                $draftDepartments[] = [
                    'slug' => $department->slug,
                    'name' => $department->name_en,
                    'status' => (string) $report->status,
                ];
            } else {
                $submittedCount++;
            }
        }

        $overdueCount = $isPastCutoff ? (count($missingDepartments) + count($draftDepartments)) : 0;

        return [
            'date' => $targetDate,
            'cutoff_time' => $cutoffTime,
            'is_past_cutoff' => $isPastCutoff,
            'total_departments' => $departments->count(),
            'submitted_count' => $submittedCount,
            'missing_departments' => $missingDepartments,
            'draft_departments' => $draftDepartments,
            'overdue_count' => $overdueCount,
        ];
    }
}
