<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DailyReport;
use App\Models\User;

class ReportEditHistoryService
{
    /**
     * Build chronological per-field edit history from AuditLog UPDATE/SUBMIT diffs for a DailyReport.
     *
     * @return array{
     *     total_edited_fields: int,
     *     total_edit_events: int,
     *     fields: array<string, array{
     *         field_key: string,
     *         label: string,
     *         edit_count: int,
     *         first_previous: string,
     *         latest_current: string,
     *         hover_text: string,
     *         edits: array<int, array{
     *             version: int,
     *             edited_at: string,
     *             edited_by: string,
     *             previous: string,
     *             current: string
     *         }>
     *     }>
     * }
     */
    public function buildFieldEditHistory(DailyReport $report, ?User $viewer = null): array
    {
        $logs = AuditLog::with('user')
            ->visibleTo($viewer)
            ->where('entity_type', 'DailyReport')
            ->where('entity_id', $report->id)
            ->whereNotNull('diff')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        /** @var array<string, array<int, array{version: int, edited_at: string, edited_by: string, previous: string, current: string}>> $perFieldEdits */
        $perFieldEdits = [];
        $totalEditEvents = 0;

        $storedHistory = is_array($report->form_data['_field_edit_history'] ?? null)
            ? $report->form_data['_field_edit_history']
            : [];

        if ($storedHistory !== []) {
            foreach ($storedHistory as $event) {
                if (! is_array($event) || empty($event['changes']) || ! is_array($event['changes'])) {
                    continue;
                }
                $editedAt = (string) ($event['edited_at'] ?? 'Recorded');
                $editedBy = (string) ($event['edited_by'] ?? 'Hospital Staff');
                $eventHadMeaningfulChange = false;
                foreach ($event['changes'] as $dotKey => $change) {
                    if (! is_array($change)) {
                        continue;
                    }
                    $prev = (string) ($change['previous'] ?? '(empty)');
                    $curr = (string) ($change['current'] ?? '(empty)');
                    if ($this->isNoisyLegacyKey((string) $dotKey, $prev, $curr)) {
                        continue;
                    }
                    $eventHadMeaningfulChange = true;
                    $fullKey = str_starts_with((string) $dotKey, 'form_data.') ? (string) $dotKey : "form_data.{$dotKey}";
                    $existingCount = count($perFieldEdits[$fullKey] ?? []);
                    $perFieldEdits[$fullKey][] = [
                        'version' => $existingCount + 1,
                        'edited_at' => $editedAt,
                        'edited_by' => $editedBy,
                        'previous' => $prev,
                        'current' => $curr,
                    ];
                }
                if ($eventHadMeaningfulChange) {
                    $totalEditEvents++;
                }
            }
        } else {
            foreach ($logs as $log) {
                if (! is_array($log->diff) || ! isset($log->diff['before'], $log->diff['after'])) {
                    continue;
                }
                if (! is_array($log->diff['before']) || ! is_array($log->diff['after'])) {
                    continue;
                }

                $before = $this->flattenFormArray($log->diff['before']);
                $after = $this->flattenFormArray($log->diff['after']);
                $allKeys = array_unique(array_merge(array_keys($before), array_keys($after)));
                $logHadChange = false;

                foreach ($allKeys as $dotKey) {
                    $oldRaw = $before[$dotKey] ?? null;
                    $newRaw = $after[$dotKey] ?? null;

                    if ($this->valuesAreEquivalent($oldRaw, $newRaw, $dotKey)) {
                        continue;
                    }

                    $logHadChange = true;
                    $fullKey = "form_data.{$dotKey}";
                    $existingCount = count($perFieldEdits[$fullKey] ?? []);

                    $perFieldEdits[$fullKey][] = [
                        'version' => $existingCount + 1,
                        'edited_at' => $log->created_at ? $log->created_at->format('M d, Y H:i') : 'Recorded',
                        'edited_by' => $log->user?->name ?? 'Hospital Staff',
                        'previous' => $this->formatDisplayValue($oldRaw, $dotKey),
                        'current' => $this->formatDisplayValue($newRaw, $dotKey),
                    ];
                }

                if ($logHadChange) {
                    $totalEditEvents++;
                }
            }
        }

        $fields = [];
        foreach ($perFieldEdits as $fullKey => $edits) {
            $first = $edits[0];
            $latest = $edits[count($edits) - 1];
            $label = $this->humanizeFieldKey($fullKey);

            $lines = [
                "{$label} — Edited ".count($edits).' time(s)',
                "Original: {$first['previous']} → Current: {$latest['current']}",
            ];
            foreach ($edits as $edit) {
                $lines[] = "Edit #{$edit['version']} ({$edit['edited_at']} by {$edit['edited_by']}): {$edit['previous']} → {$edit['current']}";
            }

            $fields[$fullKey] = [
                'field_key' => $fullKey,
                'label' => $label,
                'edit_count' => count($edits),
                'first_previous' => $first['previous'],
                'latest_current' => $latest['current'],
                'hover_text' => implode("\n", $lines),
                'edits' => $edits,
            ];
        }

        return [
            'total_edited_fields' => count($fields),
            'total_edit_events' => $totalEditEvents,
            'fields' => $fields,
        ];
    }

    /**
     * Compute formatted per-field diff between two form_data arrays.
     *
     * @param  array<string, mixed>  $oldFormData
     * @param  array<string, mixed>  $newFormData
     * @return array<string, array{label: string, previous: string, current: string}>
     */
    public function computeDiffList(array $oldFormData, array $newFormData): array
    {
        $before = $this->flattenFormArray($oldFormData);
        $after = $this->flattenFormArray($newFormData);
        $allKeys = array_unique(array_merge(array_keys($before), array_keys($after)));

        $changes = [];
        foreach ($allKeys as $dotKey) {
            $oldRaw = $before[$dotKey] ?? null;
            $newRaw = $after[$dotKey] ?? null;

            if ($this->valuesAreEquivalent($oldRaw, $newRaw, $dotKey)) {
                continue;
            }

            $changes[$dotKey] = [
                'label' => $this->humanizeFieldKey($dotKey),
                'previous' => $this->formatDisplayValue($oldRaw, $dotKey),
                'current' => $this->formatDisplayValue($newRaw, $dotKey),
            ];
        }

        return $changes;
    }

    /**
     * Record any changed field diffs directly inside form_data['_field_edit_history'] so edits persist reliably across all accounts.
     *
     * @param  array<string, mixed>  $oldFormData
     * @param  array<string, mixed>  $newFormData
     * @return array<string, mixed>
     */
    public function appendFieldHistorySnapshot(array $oldFormData, array $newFormData, string $editorName): array
    {
        $existingHistory = is_array($oldFormData['_field_edit_history'] ?? null)
            ? $oldFormData['_field_edit_history']
            : [];

        $diffList = $this->computeDiffList($oldFormData, $newFormData);
        $changes = [];
        foreach ($diffList as $dotKey => $item) {
            $changes[$dotKey] = [
                'previous' => $item['previous'],
                'current' => $item['current'],
            ];
        }

        if ($changes !== []) {
            $existingHistory[] = [
                'edited_at' => now()->format('M d, Y H:i'),
                'edited_by' => $editorName,
                'changes' => $changes,
            ];
        }

        if ($existingHistory !== []) {
            $newFormData['_field_edit_history'] = $existingHistory;
        } else {
            unset($newFormData['_field_edit_history']);
        }

        return $newFormData;
    }

    /**
     * Flatten nested form_data arrays using dot notation.
     *
     * @param  array<string, mixed>  $array
     * @return array<string, mixed>
     */
    private function flattenFormArray(array $array, string $prefix = ''): array
    {
        $result = [];
        foreach ($array as $key => $value) {
            if ($prefix === '' && in_array($key, ['_field_edit_history', 'section_f_quality_control'], true)) {
                continue;
            }
            // Summarize Lab catalog test counts cleanly by actual test name rather than 405 indexed test_name/lab_type/count keys
            if ($prefix === 'section_c_benches_and_quality' && $key === 'tests' && is_array($value)) {
                foreach ($value as $idx => $testRow) {
                    if (! is_array($testRow)) {
                        continue;
                    }
                    $tName = trim((string) ($testRow['test_name'] ?? ''));
                    $cnt = (int) ($testRow['count'] ?? 0);
                    if ($tName !== '') {
                        $result["section_c_benches_and_quality.test_{$tName}"] = $cnt;
                    } elseif ($cnt > 0) {
                        $result["section_c_benches_and_quality.tests.{$idx}.count"] = $cnt;
                    }
                }

                continue;
            }
            $newKey = $prefix === '' ? (string) $key : "{$prefix}.{$key}";
            if (is_array($value)) {
                if ($value === []) {
                    $result[$newKey] = '';
                } else {
                    $result = array_merge($result, $this->flattenFormArray($value, $newKey));
                }
            } else {
                $result[$newKey] = $value;
            }
        }

        return $result;
    }

    private function valuesAreEquivalent(mixed $old, mixed $new, string $dotKey): bool
    {
        if (str_contains($dotKey, 'audit_checks.')) {
            return filter_var($old ?? false, FILTER_VALIDATE_BOOLEAN) === filter_var($new ?? false, FILTER_VALIDATE_BOOLEAN);
        }

        // Treat missing catalog test vs explicit 0 count as equivalent so untouched Lab tests never trigger hundreds of false diffs
        if (str_starts_with($dotKey, 'section_c_benches_and_quality.test_') && ($old === null || $old === '' || (int) $old === 0) && ($new === null || $new === '' || (int) $new === 0)) {
            return true;
        }

        $oldStr = trim((string) ($old ?? ''));
        $newStr = trim((string) ($new ?? ''));

        if ($oldStr === $newStr) {
            return true;
        }

        if ($oldStr === '' && $newStr === '') {
            return true;
        }

        if (is_numeric($oldStr) && is_numeric($newStr) && (float) $oldStr === (float) $newStr) {
            return true;
        }

        return false;
    }

    private function formatDisplayValue(mixed $value, string $dotKey): string
    {
        if (str_contains($dotKey, 'audit_checks.')) {
            return filter_var($value ?? false, FILTER_VALIDATE_BOOLEAN) ? 'Checked' : 'Unchecked';
        }

        if ($value === null || $value === '') {
            return '(empty)';
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        return (string) $value;
    }

    private function isNoisyLegacyKey(string $dotKey, string $prev, string $curr): bool
    {
        $cleanKey = preg_replace('/^form_data\./', '', $dotKey) ?? $dotKey;

        if (str_starts_with($cleanKey, 'section_f_quality_control')) {
            return true;
        }

        if (preg_match('/^section_c_benches_and_quality\.tests\.\d+\.(test_name|lab_type)$/', $cleanKey)) {
            return true;
        }

        if (preg_match('/^section_c_benches_and_quality\.(tests\.\d+\.count|test_.+)$/', $cleanKey)) {
            $isPrevZero = in_array(trim($prev), ['', '(empty)', '0'], true);
            $isCurrZero = in_array(trim($curr), ['', '(empty)', '0'], true);
            if ($isPrevZero && $isCurrZero) {
                return true;
            }
        }

        return false;
    }

    private function humanizeFieldKey(string $fullKey): string
    {
        $stripped = preg_replace('/^form_data\./', '', $fullKey) ?? $fullKey;
        $parts = array_map(
            static fn (string $part): string => ucwords(str_replace('_', ' ', $part)),
            explode('.', $stripped)
        );

        return implode(' › ', $parts);
    }
}
