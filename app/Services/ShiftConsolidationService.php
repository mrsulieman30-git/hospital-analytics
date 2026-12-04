<?php

namespace App\Services;

use App\Models\DailyReport;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class ShiftConsolidationService
{
    /**
     * Consolidate a collection of DailyReports across multiple dates/departments so:
     * - Multiple partial shifts on the same date sum automatically without dropping any shift.
     * - If a 24-Hour Daily Summary (or Full Day) report exists alongside partial shift(s) on the same date,
     *   metrics are merged (using max / authoritative 24h + partial-only additions) instead of double-counting.
     *
     * @param  Collection<int, DailyReport>  $reports
     * @return Collection<int, DailyReport>
     */
    public function consolidateCollection(Collection $reports): Collection
    {
        if ($reports->isEmpty()) {
            return collect();
        }

        $grouped = $reports->groupBy(function (DailyReport $report): string {
            $dateStr = $report->report_date instanceof CarbonInterface
                ? $report->report_date->toDateString()
                : (string) $report->report_date;

            return $report->department.'|'.$dateStr;
        });

        $consolidated = collect();
        foreach ($grouped as $dayGroup) {
            $dept = (string) ($dayGroup->first()?->department ?? '');
            $merged = $this->consolidateDayGroup($dayGroup->values(), $dept);
            if ($merged) {
                $consolidated->push($merged);
            }
        }

        return $consolidated;
    }

    /**
     * Consolidate all reports for a single date into a collection keyed by department slug.
     *
     * @param  Collection<int, DailyReport>  $dayReports
     * @return Collection<string, DailyReport>
     */
    public function consolidateDayByDepartment(Collection $dayReports): Collection
    {
        $result = collect();
        foreach ($dayReports->groupBy('department') as $department => $group) {
            $merged = $this->consolidateDayGroup($group->values(), (string) $department);
            if ($merged) {
                $result->put((string) $department, $merged);
            }
        }

        return $result;
    }

    /**
     * Consolidate multiple reports from the SAME department and SAME date.
     *
     * @param  Collection<int, DailyReport>  $dayReports
     */
    public function consolidateDayGroup(Collection $dayReports, string $department): ?DailyReport
    {
        $sorted = $dayReports->sortBy('id')->values();
        if ($sorted->isEmpty()) {
            return null;
        }
        if ($sorted->count() === 1) {
            return $sorted->first();
        }

        $fullDayReports = $sorted->filter(fn (DailyReport $r): bool => DailyReport::isFullDayShift((string) $r->shift))->values();
        $partialReports = $sorted->reject(fn (DailyReport $r): bool => DailyReport::isFullDayShift((string) $r->shift))->values();

        // Case 1: Only individual partial shifts exist -> automatically SUM them
        if ($fullDayReports->isEmpty()) {
            $mergedData = $this->sumPartialForms($partialReports, $department);

            return $this->makeVirtualMergedReport($partialReports->last(), $mergedData, 'Merged Shifts Sum');
        }

        // Case 2: Only 24-Hour report(s) exist (e.g. legacy Full Day + 24-Hour Daily Summary) -> latest authoritative
        $authoritative24h = $fullDayReports->last();
        if ($partialReports->isEmpty()) {
            return $authoritative24h;
        }

        // Case 3: Both 24-Hour report AND partial shift report(s) exist on same date ->
        // smart merge (no double-counting!) taking max(24h, partialSum) per component & merging list entries.
        $partialSumData = $this->sumPartialForms($partialReports, $department);
        $fullDayData = is_array($authoritative24h->form_data) ? $authoritative24h->form_data : [];
        $mergedData = $this->merge24hWithPartials($fullDayData, $partialSumData, $department);

        return $this->makeVirtualMergedReport($authoritative24h, $mergedData, (string) $authoritative24h->shift);
    }

    /**
     * Sum multiple individual partial-shift form_data payloads for a department.
     *
     * @param  Collection<int, DailyReport>  $partialReports
     * @return array<string, mixed>
     */
    public function sumPartialForms(Collection $partialReports, string $department): array
    {
        return $this->combineFormPayloads(
            $partialReports->map(fn (DailyReport $r): array => is_array($r->form_data) ? $r->form_data : [])->all(),
            $department,
            'sum'
        );
    }

    /**
     * Merge an authoritative 24-hour payload with summed partial shifts without double-counting.
     *
     * @param  array<string, mixed>  $fullDayData
     * @param  array<string, mixed>  $partialSumData
     * @return array<string, mixed>
     */
    public function merge24hWithPartials(array $fullDayData, array $partialSumData, string $department): array
    {
        return $this->combineFormPayloads([$partialSumData, $fullDayData], $department, 'max');
    }

    /**
     * Combine multiple form payloads either by summing individual shifts ('sum') or taking non-doubled max ('max').
     *
     * @param  array<int, array<string, mixed>>  $payloads
     * @return array<string, mixed>
     */
    private function combineFormPayloads(array $payloads, string $department, string $mode): array
    {
        if (empty($payloads)) {
            return [];
        }
        if (count($payloads) === 1) {
            return $payloads[0];
        }

        $result = [];
        foreach ($payloads as $idx => $data) {
            foreach ($data as $sectionKey => $sectionVal) {
                if ($sectionKey === '_field_edit_history') {
                    continue;
                }
                if (! isset($result[$sectionKey])) {
                    $result[$sectionKey] = $sectionVal;

                    continue;
                }

                $result[$sectionKey] = $this->mergeSection(
                    (string) $sectionKey,
                    $result[$sectionKey],
                    $sectionVal,
                    $department,
                    $mode,
                    $idx === 0
                );
            }
        }

        return $this->recalculateDerivedTotals($result, $department);
    }

    /**
     * Recursively merge two sections/arrays according to shift combination rules ('sum' vs 'max').
     */
    private function mergeSection(string $sectionKey, mixed $acc, mixed $inc, string $department, string $mode, bool $isFirst): mixed
    {
        if (! is_array($acc) || ! is_array($inc)) {
            if (is_numeric($acc) && is_numeric($inc)) {
                return $mode === 'sum' ? ($acc + $inc) : max($acc, $inc);
            }

            return $inc !== null && $inc !== '' ? $inc : $acc;
        }

        // Special keyed object lists that should be merged by name/key rather than appended verbatim
        if ($department === 'laboratory' && $sectionKey === 'tests') {
            return $this->mergeNamedNumericRows($acc, $inc, 'test_name', ['count'], $mode);
        }
        if ($department === 'laboratory' && $sectionKey === 'section_b_partners') {
            return $this->mergeNamedNumericRows($acc, $inc, 'partner_name', ['patients', 'tests'], $mode);
        }
        if ($department === 'reception' && $sectionKey === 'outside_breakdown') {
            return $this->mergeNamedNumericRows($acc, $inc, 'category', ['count'], $mode);
        }
        if ($department === 'reception' && $sectionKey === 'section_b_doctors') {
            return $this->mergeNamedNumericRows($acc, $inc, 'doctor', ['booked', 'completed', 'noshow'], $mode);
        }
        if ($department === 'pharmacy' && $sectionKey === 'section_b_doctors') {
            return $this->mergeNamedNumericRows($acc, $inc, 'doctor', ['served', 'unserved'], $mode);
        }
        if ($department === 'reception' && $sectionKey === 'refunds') {
            return $this->mergeCompositeNumericRows($acc, $inc, ['department', 'reason'], ['count'], $mode);
        }

        // Flat list arrays (NIL items, bottlenecks, incomplete tests, supplies, equipment logs) -> unique merge
        if (array_is_list($acc) && array_is_list($inc)) {
            $merged = $acc;
            $seen = array_map(fn ($x): string => md5(json_encode($x)), $merged);
            foreach ($inc as $item) {
                $sig = md5(json_encode($item));
                if (! in_array($sig, $seen, true)) {
                    $merged[] = $item;
                    $seen[] = $sig;
                }
            }

            return $merged;
        }

        // Associative map merging
        $merged = $acc;
        foreach ($inc as $k => $v) {
            $kStr = (string) $k;

            // Non-additive snapshot fields across shifts (capacity / closing / opening / booleans)
            if ($department === 'inpatient' && in_array($kStr, ['active_beds', 'total_beds'], true)) {
                $merged[$kStr] = max((int) ($merged[$kStr] ?? 0), (int) $v);

                continue;
            }
            if ($department === 'inpatient' && in_array($kStr, ['current_admissions_f', 'closing_census'], true)) {
                // Take latest shift's closing census (or 24h in max mode) rather than summing ward beds across shifts
                $merged[$kStr] = (int) $v;

                continue;
            }
            if ($department === 'inpatient' && $kStr === 'previous_admissions_a') {
                // In 'sum' mode keep earliest opening census [A]; in 'max' mode (24h merge) prefer 24h's [A] if non-zero
                if ($mode === 'max' && (int) $v > 0) {
                    $merged[$kStr] = (int) $v;
                } elseif (! isset($merged[$kStr])) {
                    $merged[$kStr] = (int) $v;
                }

                continue;
            }
            if (is_bool($v) || is_bool($merged[$kStr] ?? null)) {
                $merged[$kStr] = (bool) ($merged[$kStr] ?? false) || (bool) $v;

                continue;
            }
            if (str_contains($kStr, '_ratio') || str_contains($kStr, '_percent') || str_contains($kStr, '_rate')) {
                $merged[$kStr] = $v;

                continue;
            }

            if (! array_key_exists($kStr, $merged)) {
                $merged[$kStr] = $v;

                continue;
            }

            if (is_array($v) && is_array($merged[$kStr])) {
                $merged[$kStr] = $this->mergeSection($kStr, $merged[$kStr], $v, $department, $mode, $isFirst);
            } elseif (is_numeric($merged[$kStr]) && is_numeric($v)) {
                $merged[$kStr] = $mode === 'sum'
                    ? ((float) $merged[$kStr] + (float) $v)
                    : max((float) $merged[$kStr], (float) $v);
            } elseif ($v !== null && $v !== '') {
                $merged[$kStr] = $v;
            }
        }

        return $merged;
    }

    /**
     * Merge array of associative rows keyed by a string identifier, applying sum/max to numeric keys.
     *
     * @param  array<int, mixed>  $baseRows
     * @param  array<int, mixed>  $extraRows
     * @param  array<int, string>  $numericFields
     * @return array<int, array<string, mixed>>
     */
    private function mergeNamedNumericRows(array $baseRows, array $extraRows, string $keyField, array $numericFields, string $mode): array
    {
        return $this->mergeCompositeNumericRows($baseRows, $extraRows, [$keyField], $numericFields, $mode);
    }

    /**
     * @param  array<int, mixed>  $baseRows
     * @param  array<int, mixed>  $extraRows
     * @param  array<int, string>  $keyFields
     * @param  array<int, string>  $numericFields
     * @return array<int, array<string, mixed>>
     */
    private function mergeCompositeNumericRows(array $baseRows, array $extraRows, array $keyFields, array $numericFields, string $mode): array
    {
        $indexed = [];
        foreach ([$baseRows, $extraRows] as $list) {
            foreach ($list as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $parts = array_map(fn (string $kf): string => mb_strtolower(trim((string) ($row[$kf] ?? ''))), $keyFields);
                $sig = implode('|', $parts);
                if (trim($sig, '|') === '') {
                    continue;
                }

                if (! isset($indexed[$sig])) {
                    $indexed[$sig] = $row;

                    continue;
                }

                foreach ($numericFields as $nf) {
                    $cur = (float) ($indexed[$sig][$nf] ?? 0);
                    $inc = (float) ($row[$nf] ?? 0);
                    $indexed[$sig][$nf] = $mode === 'sum' ? ($cur + $inc) : max($cur, $inc);
                }

                // Preserve nested cancellation_reasons if present (Reception doctors)
                if (isset($row['cancellation_reasons']) && is_array($row['cancellation_reasons'])) {
                    $existingReasons = is_array($indexed[$sig]['cancellation_reasons'] ?? null)
                        ? $indexed[$sig]['cancellation_reasons']
                        : [];
                    $indexed[$sig]['cancellation_reasons'] = $this->mergeNamedNumericRows(
                        $existingReasons,
                        $row['cancellation_reasons'],
                        'reason',
                        ['count'],
                        $mode
                    );
                }
            }
        }

        return array_values($indexed);
    }

    /**
     * Recompute department-level derived totals & ratios after merging fields across shifts.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function recalculateDerivedTotals(array $data, string $department): array
    {
        if ($department === 'pharmacy' && isset($data['section_a']) && is_array($data['section_a'])) {
            $inside = (int) ($data['section_a']['inside_rx_count'] ?? 0);
            $outside = (int) ($data['section_a']['outside_rx_count'] ?? 0);
            $data['section_a']['total_served_rx'] = max((int) ($data['section_a']['total_served_rx'] ?? 0), $inside + $outside);
        } elseif ($department === 'laboratory' && isset($data['section_a_volume']) && is_array($data['section_a_volume'])) {
            $opdPts = (int) ($data['section_a_volume']['opd_patients'] ?? 0);
            $erPts = (int) ($data['section_a_volume']['er_patients'] ?? 0);
            $ipdPts = (int) ($data['section_a_volume']['ipd_patients'] ?? 0);
            $walkinPts = (int) ($data['section_a_volume']['outside_walkin_pts'] ?? 0);
            $partnerPts = (int) ($data['section_a_volume']['outside_partner_pts'] ?? 0);
            $outsidePts = max((int) ($data['section_a_volume']['outside_patients'] ?? 0), $walkinPts + $partnerPts);
            $data['section_a_volume']['outside_patients'] = $outsidePts;

            $totalPts = max((int) ($data['section_a_volume']['total_patients'] ?? 0), $opdPts + $erPts + $ipdPts + $outsidePts);
            $opdT = (int) ($data['section_a_volume']['opd_tests'] ?? 0);
            $erT = (int) ($data['section_a_volume']['er_tests'] ?? 0);
            $ipdT = (int) ($data['section_a_volume']['ipd_tests'] ?? 0);
            $outT = (int) ($data['section_a_volume']['outside_tests'] ?? 0);
            $totalTests = max((int) ($data['section_a_volume']['total_tests'] ?? 0), $opdT + $erT + $ipdT + $outT);

            $data['section_a_volume']['total_patients'] = $totalPts;
            $data['section_a_volume']['total_tests'] = $totalTests;
            $data['section_a_volume']['tests_per_patient_ratio'] = $totalPts > 0 ? round($totalTests / $totalPts, 2) : 0;
        } elseif ($department === 'emergency' && isset($data['section_a']) && is_array($data['section_a'])) {
            $casesSum = (int) ($data['section_a']['acute_cases'] ?? 0)
                + (int) ($data['section_a']['opd_in_er'] ?? 0)
                + (int) ($data['section_a']['follow_up'] ?? 0);
            $data['section_a']['total_er_cases'] = max((int) ($data['section_a']['total_er_cases'] ?? 0), $casesSum);
        } elseif ($department === 'reception' && isset($data['section_a']) && is_array($data['section_a'])) {
            $newOpd = (int) ($data['section_a']['new_opd_registrations'] ?? 0);
            $outside = (int) ($data['section_a']['outside_walkins'] ?? ($data['section_a']['direct_lab_pharmacy_walkins'] ?? 0));
            $data['section_a']['total_footfall'] = max((int) ($data['section_a']['total_footfall'] ?? 0), $newOpd + $outside);
        }

        return $data;
    }

    /**
     * Build a non-persisted virtual DailyReport carrying the consolidated daily form_data.
     *
     * @param  array<string, mixed>  $mergedFormData
     */
    private function makeVirtualMergedReport(DailyReport $base, array $mergedFormData, string $shiftLabel): DailyReport
    {
        $virtual = $base->replicate();
        $virtual->id = $base->id;
        $virtual->shift = $shiftLabel;
        $virtual->form_data = $mergedFormData;
        $virtual->exists = true;

        return $virtual;
    }
}
