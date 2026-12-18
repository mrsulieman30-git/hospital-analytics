<?php

namespace App\Console\Commands;

use App\Models\DailyReport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Removes the blank draft reports that the old autosave created by accident.
 *
 * A draft is removed only when ALL of these are true:
 *  - its status is "draft" (never submitted, returned or approved reports);
 *  - it contains no real entry (no non-zero number, no ticked flag);
 *  - another report for the same department and date exists that does hold data or is submitted/approved.
 *
 * Dry run by default. Use --apply to delete. Deleted rows are first written to a JSON backup.
 */
class CleanupBlankDraftReports extends Command
{
    protected $signature = 'reports:cleanup-blank-drafts {--apply : Actually delete (default is a dry run)}';

    protected $description = 'Find (and optionally delete) blank draft reports that duplicate another report for the same department and date';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $candidates = collect();
        $review = collect();

        DailyReport::orderBy('report_date')->orderBy('id')->get()
            ->groupBy(fn (DailyReport $r): string => $r->department.'|'.$r->report_date->toDateString())
            ->each(function ($group) use ($candidates, $review): void {
                if ($group->count() < 2) {
                    return;
                }

                foreach ($group as $report) {
                    $others = $group->where('id', '!=', $report->id);
                    $keeper = $others->first(
                        fn (DailyReport $o): bool => in_array($o->status, ['submitted', 'approved'], true) || ! self::isBlank($o->form_data)
                    );

                    if ($report->status === 'draft' && self::isBlank($report->form_data) && $keeper) {
                        $candidates->push($report);
                    }
                }

                $remaining = $group->reject(fn (DailyReport $r): bool => $candidates->contains('id', $r->id));
                if ($remaining->count() > 1) {
                    $review->push($remaining);
                }
            });

        $this->info(($apply ? 'Deleting' : 'Would delete').' '.$candidates->count().' blank duplicate draft(s).');
        foreach ($candidates as $r) {
            $this->line(sprintf('  #%d %s %s [%s] %s', $r->id, $r->department, $r->report_date->toDateString(), $r->shift, $r->status));
        }

        if ($review->isNotEmpty()) {
            $this->newLine();
            $this->warn('Departments/dates that still have several reports (multiple shifts can be legitimate, review manually):');
            foreach ($review as $group) {
                $first = $group->first();
                $this->line(sprintf(
                    '  %s %s: %s',
                    $first->department,
                    $first->report_date->toDateString(),
                    $group->map(fn (DailyReport $r): string => "#{$r->id} {$r->shift} ({$r->status})")->implode(', ')
                ));
            }
        }

        if ($apply && $candidates->isNotEmpty()) {
            $dir = storage_path('app/backups');
            File::ensureDirectoryExists($dir);
            $file = $dir.'/blank-drafts-'.now()->format('Ymd-His').'.json';
            File::put($file, $candidates->toJson(JSON_PRETTY_PRINT));

            DB::transaction(fn () => DailyReport::whereIn('id', $candidates->pluck('id'))->delete());
            $this->info("Deleted. Backup written to {$file}");
        } elseif (! $apply && $candidates->isNotEmpty()) {
            $this->comment('Dry run only. Re-run with --apply to delete.');
        }

        return self::SUCCESS;
    }

    /**
     * A form is blank when it holds no non-zero number and no ticked flag. Free-text defaults are ignored on purpose,
     * because the forms pre-fill names and labels.
     */
    public static function isBlank(mixed $data): bool
    {
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                if (is_string($key) && str_starts_with($key, '_')) {
                    continue;
                }
                if (! self::isBlank($value)) {
                    return false;
                }
            }

            return true;
        }

        if (is_bool($data)) {
            return $data === false;
        }

        if (is_int($data) || is_float($data)) {
            return $data == 0;
        }

        if (is_string($data) && is_numeric($data)) {
            return (float) $data == 0.0;
        }

        return true;
    }
}
