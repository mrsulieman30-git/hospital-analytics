<?php

namespace App\Services;

use App\Models\DailyReport;
use App\Models\DepartmentForm;
use App\Models\QcReport;
use App\Models\QcRun;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

class LabSearchConsoleService
{
    public const DIVISION_QC = 'qc';

    public const DIVISION_OPERATIONS = 'operations';

    public const DIVISION_INVENTORY = 'inventory';

    public const DIVISION_DAILY_TESTS = 'daily_tests';

    public const DIVISION_ALL = 'all';

    /**
     * Synonym / shorthand expansions to guarantee close matching even with abbreviations or alternative spellings.
     *
     * @var array<string, string>
     */
    private const LAB_SYNONYMS = [
        'rbs' => 'glucose',
        'fbs' => 'glucose',
        'sugar' => 'glucose',
        'glc' => 'glucose',
        'crea' => 'creatinine',
        'cr' => 'creatinine',
        'bun' => 'urea',
        'ast' => 'sgot',
        'alt' => 'sgpt',
        'bili' => 'bilirubin',
        'chol' => 'cholesterol',
        'tg' => 'triglycerides',
        'trig' => 'triglycerides',
        'alb' => 'albumin',
        'alp' => 'phosphatase',
        'na' => 'sodium',
        'k' => 'potassium',
        'cl' => 'chloride',
        'cbc' => 'hematology',
        'hba1c' => 'glycated',
        'a1c' => 'glycated',
        'std' => 'standard',
        'abs' => 'absorption',
        'cal' => 'calibrator',
        'reag' => 'reagent',
        'inv' => 'inventory',
        'nil' => 'stockout',
        'handover' => 'shift',
        'delay' => 'incomplete',
        'pending' => 'incomplete',
        'equip' => 'equipment',
        'machine' => 'analyzer',
    ];

    public function __construct(
        protected LabQcAnalysisService $qcService
    ) {}

    /**
     * Execute a close-match search across all Laboratory Department divisions.
     * Defaults to division='qc' and qcFocus='std_readings'.
     *
     * @return array{
     *     query: string,
     *     division: string,
     *     qc_focus: string,
     *     date_from: ?string,
     *     date_to: ?string,
     *     total_matches: int,
     *     counts: array<string, int>,
     *     results: array<int, array<string, mixed>>
     * }
     */
    public function search(
        string $query = '',
        string $division = self::DIVISION_QC,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        string $qcFocus = 'std_readings',
        int $limit = 80
    ): array {
        $cleanQuery = trim($query);
        $validDivisions = [
            self::DIVISION_ALL,
            self::DIVISION_QC,
            self::DIVISION_OPERATIONS,
            self::DIVISION_INVENTORY,
            self::DIVISION_DAILY_TESTS,
        ];
        if (! in_array($division, $validDivisions, true)) {
            $division = self::DIVISION_QC;
        }

        $qcFocus = in_array($qcFocus, ['std_readings', 'all_qc'], true) ? $qcFocus : 'std_readings';

        $qcItems = $this->gatherQcRecords($cleanQuery, $dateFrom, $dateTo, $qcFocus);
        $opsItems = $this->gatherOperationsRecords($cleanQuery, $dateFrom, $dateTo);
        $invItems = $this->gatherInventoryRecords($cleanQuery, $dateFrom, $dateTo);
        $dailyItems = $this->gatherDailyTestsRecords($cleanQuery, $dateFrom, $dateTo);

        $counts = [
            self::DIVISION_QC => count($qcItems),
            self::DIVISION_OPERATIONS => count($opsItems),
            self::DIVISION_INVENTORY => count($invItems),
            self::DIVISION_DAILY_TESTS => count($dailyItems),
        ];
        $counts[self::DIVISION_ALL] = array_sum($counts);

        $selected = match ($division) {
            self::DIVISION_QC => $qcItems,
            self::DIVISION_OPERATIONS => $opsItems,
            self::DIVISION_INVENTORY => $invItems,
            self::DIVISION_DAILY_TESTS => $dailyItems,
            default => array_merge($qcItems, $opsItems, $invItems, $dailyItems),
        };

        usort($selected, function (array $a, array $b): int {
            $scoreCmp = ($b['match_score'] ?? 0) <=> ($a['match_score'] ?? 0);
            if ($scoreCmp !== 0) {
                return $scoreCmp;
            }

            $dateCmp = strcmp((string) ($b['date'] ?? ''), (string) ($a['date'] ?? ''));
            if ($dateCmp !== 0) {
                return $dateCmp;
            }

            return (int) ($b['sort_priority'] ?? 0) <=> (int) ($a['sort_priority'] ?? 0);
        });

        $results = array_slice($selected, 0, $limit);

        return [
            'query' => $cleanQuery,
            'division' => $division,
            'qc_focus' => $qcFocus,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'total_matches' => count($selected),
            'counts' => $counts,
            'results' => $results,
        ];
    }

    /**
     * Collect and score QC Standard Readings (logged runs + reference catalog standard readings).
     *
     * @return array<int, array<string, mixed>>
     */
    private function gatherQcRecords(string $query, ?string $dateFrom, ?string $dateTo, string $qcFocus): array
    {
        LabQcAnalysisService::ensureQcTablesExist();
        $items = [];
        $runsQuery = QcRun::with('report')->orderByDesc('run_at')->orderByDesc('id');

        if ($dateFrom) {
            $runsQuery->whereDate('run_at', '>=', Carbon::parse($dateFrom)->toDateString());
        }
        if ($dateTo) {
            $runsQuery->whereDate('run_at', '<=', Carbon::parse($dateTo)->toDateString());
        }

        $runs = $runsQuery->limit(400)->get();

        foreach ($runs as $run) {
            /** @var QcReport|null $report */
            $report = $run->report;
            $stdAbs = (float) $run->standard_absorption;
            $measuredAbs = (float) $run->measured_absorption;
            $devPct = round((float) $run->deviation_percent, 2);

            $textFields = [
                'Test Name' => (string) $run->test_name,
                'Analyzer' => (string) $run->analyzer,
                'Calibrator Lot' => (string) ($run->calibrator_lot ?? ''),
                'QC Status' => (string) $run->qc_status,
                'Pattern' => (string) $run->pattern_type,
                'QC Report Code' => (string) ($report?->report_code ?? ''),
                'Lead Staff' => (string) ($report?->lead_staff_name ?? ''),
                'Std Absorption' => number_format($stdAbs, 3),
                'Measured Absorption' => number_format($measuredAbs, 3),
            ];

            if ($qcFocus === 'all_qc') {
                $textFields['Comparison Note'] = (string) ($run->comparison_text ?? '');
                $textFields['Pattern Analysis'] = (string) ($run->trend_analysis_text ?? '');
                $textFields['Corrective Action'] = (string) ($run->corrective_action ?? '');
            }

            $numericFields = [
                'Std Abs' => $stdAbs,
                'Measured Abs' => $measuredAbs,
            ];

            $eval = $this->scoreEntry($query, $textFields, $numericFields, 'Std Abs');
            if ($eval === null) {
                continue;
            }

            $runDate = $run->run_at ? $run->run_at->toDateString() : ($report?->report_date?->toDateString() ?? '');

            $items[] = [
                'id' => 'qc-run-'.$run->id,
                'division' => self::DIVISION_QC,
                'division_label' => 'QC & Std Readings',
                'record_type' => 'QC Logged Reading',
                'title' => $run->test_name,
                'subtitle' => sprintf(
                    '%s • Report %s • Lot %s',
                    $run->analyzer,
                    $report?->report_code ?? ('QC #'.$run->qc_report_id),
                    $run->calibrator_lot ?: 'N/A'
                ),
                'date' => $runDate,
                'status_label' => strtoupper($run->qc_status),
                'status_tone' => $run->qc_status === 'passed' ? 'emerald' : ($run->qc_status === 'drift' ? 'amber' : 'rose'),
                'highlights' => [
                    ['label' => 'Std Abs', 'value' => number_format($stdAbs, 3), 'mono' => true],
                    ['label' => 'Measured', 'value' => number_format($measuredAbs, 3), 'mono' => true],
                    ['label' => 'Dev', 'value' => $devPct.'%', 'mono' => true],
                    ['label' => 'Pattern', 'value' => ucwords(str_replace('_', ' ', (string) $run->pattern_type)), 'mono' => false],
                ],
                'snippet' => $run->comparison_text ?: $run->trend_analysis_text ?: ('Standard absorption '.$stdAbs.' vs measured '.$measuredAbs),
                'match_score' => $eval['score'],
                'match_reason' => $eval['reason'],
                'sort_priority' => 30,
                'action_url' => $report ? route('lab.qc.show', $report) : route('lab.qc.index', ['test' => $run->test_name]),
                'action_label' => $report ? 'Open QC Report' : 'Log QC Run',
                'secondary_url' => route('lab.qc.index', ['test' => $run->test_name]),
                'secondary_label' => 'New QC Run',
            ];
        }

        // Also include Catalog Standard Readings (skip date restriction only when searching reference standards without dates)
        if (! $dateFrom && ! $dateTo) {
            $catalog = $this->qcService->getCatalogWithStatus(DepartmentForm::forSlug('laboratory'));
            foreach ($catalog as $cat) {
                $stdAbs = (float) ($cat['standard_absorption'] ?? 0);
                $textFields = [
                    'Catalog Test' => (string) $cat['test_name'],
                    'Analyzer' => (string) $cat['analyzer'],
                    'Std Absorption' => number_format($stdAbs, 3),
                    'QC History' => ! empty($cat['never_qcd']) ? "Never QC'd Reference" : 'QC Active Catalog',
                ];
                $numericFields = ['Std Abs' => $stdAbs];

                $eval = $this->scoreEntry($query, $textFields, $numericFields, 'Std Abs');
                if ($eval === null) {
                    continue;
                }

                // Slightly prefer actual logged runs over static catalog references on identical score ties
                $adjustedScore = max(1, $eval['score'] - 4);
                $neverQcd = (bool) ($cat['never_qcd'] ?? false);
                $lastRunDate = (string) ($cat['last_run_date_label'] ?? '');
                $lastStatus = $cat['last_status'] ?? null;
                $lastMeasured = $cat['last_measured'] ?? null;

                $items[] = [
                    'id' => 'qc-cat-'.md5((string) $cat['test_name']),
                    'division' => self::DIVISION_QC,
                    'division_label' => 'QC & Std Readings',
                    'record_type' => 'Catalog Std Reference',
                    'title' => $cat['test_name'],
                    'subtitle' => sprintf('%s • Standard Reference Baseline', $cat['analyzer']),
                    'date' => $lastRunDate,
                    'status_label' => $neverQcd ? "NEVER QC'D" : strtoupper((string) ($lastStatus ?? 'CATALOG')),
                    'status_tone' => $neverQcd ? 'amber' : ($lastStatus === 'passed' ? 'emerald' : 'indigo'),
                    'highlights' => [
                        ['label' => 'Std Abs', 'value' => number_format($stdAbs, 3), 'mono' => true],
                        ['label' => 'Last Measured', 'value' => $lastMeasured !== null ? number_format((float) $lastMeasured, 3) : 'None yet', 'mono' => true],
                        ['label' => 'Total Runs', 'value' => (string) ($cat['total_runs'] ?? 0), 'mono' => true],
                    ],
                    'snippet' => $neverQcd
                        ? "Configured reference Std Abs {$stdAbs} on {$cat['analyzer']}. No QC calibration logged yet."
                        : "Reference Std Abs {$stdAbs} • Latest run {$lastMeasured} on {$lastRunDate}.",
                    'match_score' => $adjustedScore,
                    'match_reason' => $eval['reason'],
                    'sort_priority' => 15,
                    'action_url' => route('lab.qc.index', ['test' => $cat['test_name']]),
                    'action_label' => 'Select & Run QC',
                    'secondary_url' => route('lab.qc.master'),
                    'secondary_label' => 'Master QC',
                ];
            }
        }

        return $items;
    }

    /**
     * Collect and score Laboratory Operations records (Handover, Incomplete Tests, Equipment Logs, Partner Referrals).
     *
     * @return array<int, array<string, mixed>>
     */
    private function gatherOperationsRecords(string $query, ?string $dateFrom, ?string $dateTo): array
    {
        $items = [];
        $reports = $this->fetchLabDailyReports($dateFrom, $dateTo);

        foreach ($reports as $report) {
            $secE = is_array($report->form_data['section_e_lab_operations'] ?? null)
                ? $report->form_data['section_e_lab_operations']
                : [];
            $reportDate = Carbon::parse($report->report_date)->toDateString();

            // 1. Shift Handover Notes
            $handover = is_array($secE['shift_handover'] ?? null) ? $secE['shift_handover'] : [];
            $tags = is_array($handover['operational_tags'] ?? null) ? implode(', ', $handover['operational_tags']) : '';
            if (! empty(array_filter([
                $handover['incoming_staff'] ?? '',
                $handover['shift_notes'] ?? '',
                $handover['manager_notes'] ?? '',
                $tags,
            ]))) {
                $eval = $this->scoreEntry($query, [
                    'Incoming Staff' => (string) ($handover['incoming_staff'] ?? ''),
                    'Shift Notes' => (string) ($handover['shift_notes'] ?? ''),
                    'Manager Notes' => (string) ($handover['manager_notes'] ?? ''),
                    'Operational Tags' => $tags,
                    'Urgency' => (string) ($handover['urgency_level'] ?? 'routine'),
                    'Shift' => (string) $report->shift,
                ]);
                if ($eval !== null) {
                    $urgency = strtolower((string) ($handover['urgency_level'] ?? 'routine'));
                    $items[] = [
                        'id' => 'ops-handover-'.$report->id,
                        'division' => self::DIVISION_OPERATIONS,
                        'division_label' => 'Operations',
                        'record_type' => 'Shift Handover',
                        'title' => 'Handover to '.(($handover['incoming_staff'] ?? '') ?: ($report->lead_staff_name ?: 'Incoming Staff')),
                        'subtitle' => $reportDate.' • '.$report->shift,
                        'date' => $reportDate,
                        'status_label' => strtoupper($urgency),
                        'status_tone' => $urgency === 'critical' ? 'rose' : ($urgency === 'attention' ? 'amber' : 'emerald'),
                        'highlights' => [
                            ['label' => 'Lead', 'value' => (string) ($report->lead_staff_name ?: 'N/A'), 'mono' => false],
                            ['label' => 'Incoming', 'value' => (string) (($handover['incoming_staff'] ?? '') ?: '—'), 'mono' => false],
                        ],
                        'snippet' => trim((string) ($handover['shift_notes'] ?? '').' '.($handover['manager_notes'] ?? '')) ?: ($tags ?: 'Operational handover logged'),
                        'match_score' => $eval['score'],
                        'match_reason' => $eval['reason'],
                        'sort_priority' => 22,
                        'action_url' => route('reports.show', $report),
                        'action_label' => 'View Report',
                    ];
                }
            }

            // 2. Incomplete / Delayed Tests
            foreach (($secE['incomplete_tests'] ?? []) as $idx => $inc) {
                $eval = $this->scoreEntry($query, [
                    'Test Name' => (string) ($inc['test_name'] ?? ''),
                    'Patient Name' => (string) ($inc['patient_name'] ?? ''),
                    'Patient ID' => (string) ($inc['patient_id'] ?? ''),
                    'Sample ID' => (string) ($inc['sample_id'] ?? ''),
                    'Analyzer' => (string) ($inc['analyzer'] ?? ''),
                    'Bench' => (string) ($inc['bench'] ?? ''),
                    'Delay Reason' => (string) ($inc['reason'] ?? ''),
                    'Action Taken' => (string) ($inc['action_taken'] ?? ''),
                ]);
                if ($eval === null) {
                    continue;
                }

                $items[] = [
                    'id' => 'ops-inc-'.$report->id.'-'.$idx,
                    'division' => self::DIVISION_OPERATIONS,
                    'division_label' => 'Operations',
                    'record_type' => 'Incomplete Test',
                    'title' => (($inc['test_name'] ?? '') ?: 'Pending Test').' — '.(($inc['patient_name'] ?? '') ?: (($inc['patient_id'] ?? '') ?: 'Patient')),
                    'subtitle' => sprintf('%s • Sample %s • %s', $reportDate, ($inc['sample_id'] ?? '') ?: 'N/A', ($inc['analyzer'] ?? '') ?: (($inc['bench'] ?? '') ?: 'Lab')),
                    'date' => $reportDate,
                    'status_label' => strtoupper((string) ($inc['urgency'] ?? 'PENDING')),
                    'status_tone' => strtolower((string) ($inc['urgency'] ?? '')) === 'stat' ? 'rose' : 'amber',
                    'highlights' => [
                        ['label' => 'Patient ID', 'value' => (string) (($inc['patient_id'] ?? '') ?: '—'), 'mono' => true],
                        ['label' => 'Sample ID', 'value' => (string) (($inc['sample_id'] ?? '') ?: '—'), 'mono' => true],
                    ],
                    'snippet' => trim(($inc['reason'] ?? '').' → '.($inc['action_taken'] ?? ''), ' →') ?: 'Pending completion',
                    'match_score' => $eval['score'],
                    'match_reason' => $eval['reason'],
                    'sort_priority' => 25,
                    'action_url' => route('reports.show', $report),
                    'action_label' => 'View Report',
                ];
            }

            // 3. Equipment Maintenance / Breakdown Logs
            foreach (($secE['equipment_logs'] ?? []) as $idx => $eq) {
                $eval = $this->scoreEntry($query, [
                    'Analyzer' => (string) ($eq['analyzer'] ?? ''),
                    'Issue' => (string) ($eq['issue'] ?? ''),
                    'Action Taken' => (string) ($eq['action_taken'] ?? ''),
                    'Status' => (string) ($eq['status'] ?? ''),
                ]);
                if ($eval === null) {
                    continue;
                }

                $status = strtoupper((string) ($eq['status'] ?? 'LOGGED'));
                $items[] = [
                    'id' => 'ops-eq-'.$report->id.'-'.$idx,
                    'division' => self::DIVISION_OPERATIONS,
                    'division_label' => 'Operations',
                    'record_type' => 'Equipment Log',
                    'title' => (string) (($eq['analyzer'] ?? '') ?: 'Laboratory Analyzer'),
                    'subtitle' => $reportDate.' • Equipment Maintenance / Fault',
                    'date' => $reportDate,
                    'status_label' => $status,
                    'status_tone' => str_contains($status, 'RESOLV') ? 'emerald' : 'amber',
                    'highlights' => [],
                    'snippet' => trim(($eq['issue'] ?? '').' — '.($eq['action_taken'] ?? ''), ' —') ?: 'Equipment log entry',
                    'match_score' => $eval['score'],
                    'match_reason' => $eval['reason'],
                    'sort_priority' => 20,
                    'action_url' => route('reports.show', $report),
                    'action_label' => 'View Report',
                ];
            }

            // 4. Outside Referral Partner Runs
            foreach (($secE['partners'] ?? []) as $idx => $part) {
                $eval = $this->scoreEntry($query, [
                    'Partner Lab' => (string) ($part['partner_name'] ?? ''),
                    'Test Name' => (string) ($part['test_name'] ?? ''),
                    'Patient Name' => (string) ($part['patient_name'] ?? ''),
                    'Sample ID' => (string) ($part['sample_id'] ?? ''),
                    'Referral Status' => (string) ($part['status'] ?? ''),
                ]);
                if ($eval === null) {
                    continue;
                }

                $items[] = [
                    'id' => 'ops-ref-'.$report->id.'-'.$idx,
                    'division' => self::DIVISION_OPERATIONS,
                    'division_label' => 'Operations',
                    'record_type' => 'Partner Referral',
                    'title' => (($part['partner_name'] ?? '') ?: 'External Partner').' — '.(($part['test_name'] ?? '') ?: 'Referred Test'),
                    'subtitle' => $reportDate.' • Patient '.(($part['patient_name'] ?? '') ?: (($part['sample_id'] ?? '') ?: 'N/A')),
                    'date' => $reportDate,
                    'status_label' => strtoupper((string) ($part['status'] ?? 'REFERRED')),
                    'status_tone' => 'indigo',
                    'highlights' => [],
                    'snippet' => 'External laboratory referral logged on '.$reportDate,
                    'match_score' => $eval['score'],
                    'match_reason' => $eval['reason'],
                    'sort_priority' => 18,
                    'action_url' => route('reports.show', $report),
                    'action_label' => 'View Report',
                ];
            }
        }

        return $items;
    }

    /**
     * Collect and score Laboratory Inventory & Reagents (Section G Received Supplies + Section D Nil/Stockout Items).
     *
     * @return array<int, array<string, mixed>>
     */
    private function gatherInventoryRecords(string $query, ?string $dateFrom, ?string $dateTo): array
    {
        $items = [];
        $reports = $this->fetchLabDailyReports($dateFrom, $dateTo);

        foreach ($reports as $report) {
            $reportDate = Carbon::parse($report->report_date)->toDateString();
            $secG = is_array($report->form_data['section_g_inventory'] ?? null) ? $report->form_data['section_g_inventory'] : [];
            $secD = is_array($report->form_data['section_d_nil_items'] ?? null) ? $report->form_data['section_d_nil_items'] : [];

            // 1. Received Supplies & Reagents
            foreach (($secG['received_items'] ?? []) as $idx => $inv) {
                $eval = $this->scoreEntry($query, [
                    'Item Name' => (string) ($inv['item_name'] ?? ''),
                    'Category' => (string) ($inv['category'] ?? ''),
                    'Brand' => (string) ($inv['brand'] ?? ''),
                    'Lot Number' => (string) ($inv['lot_number'] ?? ''),
                    'Supplier' => (string) ($inv['supplier'] ?? ''),
                    'Invoice' => (string) ($inv['invoice_number'] ?? ''),
                    'Storage' => (string) ($inv['storage_condition'] ?? ''),
                    'Inspection Status' => (string) ($inv['inspection_status'] ?? ''),
                ], [
                    'Qty' => (float) ($inv['quantity'] ?? 0),
                ]);
                if ($eval === null) {
                    continue;
                }

                $qtyLabel = trim(((string) ($inv['quantity'] ?? '0')).' '.((string) ($inv['unit'] ?? '')));
                $items[] = [
                    'id' => 'inv-rec-'.$report->id.'-'.$idx,
                    'division' => self::DIVISION_INVENTORY,
                    'division_label' => 'Inventory',
                    'record_type' => 'Received Supply',
                    'title' => (string) (($inv['item_name'] ?? '') ?: 'Reagent / Supply'),
                    'subtitle' => sprintf(
                        '%s • %s • Supplier: %s',
                        $reportDate,
                        ($inv['brand'] ?? '') ?: (($inv['category'] ?? '') ?: 'Supply'),
                        ($inv['supplier'] ?? '') ?: 'N/A'
                    ),
                    'date' => $reportDate,
                    'status_label' => strtoupper((string) ($inv['inspection_status'] ?? 'RECEIVED')),
                    'status_tone' => 'emerald',
                    'highlights' => [
                        ['label' => 'Qty', 'value' => $qtyLabel, 'mono' => true],
                        ['label' => 'Lot #', 'value' => (string) (($inv['lot_number'] ?? '') ?: '—'), 'mono' => true],
                        ['label' => 'Expiry', 'value' => (string) (($inv['expiry_date'] ?? '') ?: '—'), 'mono' => true],
                    ],
                    'snippet' => trim(sprintf(
                        'Category: %s | Storage: %s | Invoice: %s',
                        $inv['category'] ?? 'General',
                        $inv['storage_condition'] ?? 'Standard',
                        $inv['invoice_number'] ?? '—'
                    )),
                    'match_score' => $eval['score'],
                    'match_reason' => $eval['reason'],
                    'sort_priority' => 24,
                    'action_url' => route('reports.show', $report),
                    'action_label' => 'View Report',
                ];
            }

            // 2. Nil / Out-of-Stock Reagent Alerts (Section D)
            foreach (($secD['items'] ?? []) as $idx => $nil) {
                $eval = $this->scoreEntry($query, [
                    'Nil Item' => (string) ($nil['item_name'] ?? ''),
                    'Bench' => (string) ($nil['bench'] ?? ''),
                    'Stockout Reason' => (string) ($nil['reason'] ?? ''),
                    'Expected Restock' => (string) ($nil['expected_restock'] ?? ''),
                ]);
                if ($eval === null) {
                    continue;
                }

                $nilNotes = (string) ($nil['notes'] ?? '');
                $items[] = [
                    'id' => 'inv-nil-'.$report->id.'-'.$idx,
                    'division' => self::DIVISION_INVENTORY,
                    'division_label' => 'Inventory',
                    'record_type' => 'Nil / Stockout Alert',
                    'title' => (string) (($nil['item_name'] ?? '') ?: 'Out-of-Stock Reagent'),
                    'subtitle' => $reportDate.' • Bench: '.(($nil['bench'] ?? '') ?: 'General'),
                    'date' => $reportDate,
                    'status_label' => 'NIL / OUT OF STOCK',
                    'status_tone' => 'rose',
                    'highlights' => [
                        ['label' => 'Restock ETA', 'value' => (string) (($nil['expected_restock'] ?? '') ?: 'TBD'), 'mono' => true],
                    ],
                    'snippet' => 'Reason: '.(($nil['reason'] ?? '') ?: 'Depleted / Stockout').($nilNotes !== '' ? ' — '.$nilNotes : ''),
                    'match_score' => $eval['score'],
                    'match_reason' => $eval['reason'],
                    'sort_priority' => 26,
                    'action_url' => route('reports.show', $report),
                    'action_label' => 'View Report',
                ];
            }
        }

        return $items;
    }

    /**
     * Collect and score Daily Volume & Diagnostic Test Counts (Sections A & C).
     *
     * @return array<int, array<string, mixed>>
     */
    private function gatherDailyTestsRecords(string $query, ?string $dateFrom, ?string $dateTo): array
    {
        $items = [];
        $reports = $this->fetchLabDailyReports($dateFrom, $dateTo);

        foreach ($reports as $report) {
            $reportDate = Carbon::parse($report->report_date)->toDateString();
            $secA = is_array($report->form_data['section_a_volume'] ?? null) ? $report->form_data['section_a_volume'] : [];
            $secC = is_array($report->form_data['section_c_benches_and_quality'] ?? null) ? $report->form_data['section_c_benches_and_quality'] : [];

            $totalTests = (int) ($secA['total_tests'] ?? 0);
            $totalPts = (int) ($secA['total_patients'] ?? 0);

            foreach (($secC['tests'] ?? []) as $idx => $testRow) {
                $count = (int) ($testRow['count'] ?? 0);
                if ($count <= 0 && trim((string) ($testRow['test_name'] ?? '')) === '') {
                    continue;
                }

                $eval = $this->scoreEntry($query, [
                    'Diagnostic Test' => (string) ($testRow['test_name'] ?? ''),
                    'Bench Specialty' => (string) ($testRow['lab_type'] ?? ''),
                    'Lead Staff' => (string) ($report->lead_staff_name ?? ''),
                    'Date' => $reportDate,
                ], [
                    'Count' => (float) $count,
                ]);
                if ($eval === null) {
                    continue;
                }

                $items[] = [
                    'id' => 'daily-test-'.$report->id.'-'.$idx,
                    'division' => self::DIVISION_DAILY_TESTS,
                    'division_label' => 'Daily Tests',
                    'record_type' => 'Daily Diagnostic Volume',
                    'title' => (string) ($testRow['test_name'] ?: 'Diagnostic Test'),
                    'subtitle' => sprintf('%s • %s • Bench: %s', $reportDate, $report->shift, ucfirst((string) ($testRow['lab_type'] ?? 'lab'))),
                    'date' => $reportDate,
                    'status_label' => $count.' TESTS',
                    'status_tone' => 'indigo',
                    'highlights' => [
                        ['label' => 'Count', 'value' => (string) $count, 'mono' => true],
                        ['label' => 'Day Total Tests', 'value' => (string) $totalTests, 'mono' => true],
                        ['label' => 'Day Patients', 'value' => (string) $totalPts, 'mono' => true],
                    ],
                    'snippet' => "Logged {$count} tests in {$report->shift} on {$reportDate} (Lab Lead: ".($report->lead_staff_name ?: 'Staff').').',
                    'match_score' => $eval['score'],
                    'match_reason' => $eval['reason'],
                    'sort_priority' => 14,
                    'action_url' => route('reports.show', $report),
                    'action_label' => 'View Report',
                ];
            }
        }

        return $items;
    }

    /**
     * Load recent laboratory DailyReport rows respecting optional date bounds.
     *
     * @return Collection<int, DailyReport>
     */
    private function fetchLabDailyReports(?string $dateFrom, ?string $dateTo)
    {
        $q = DailyReport::where('department', 'laboratory')
            ->orderByDesc('report_date')
            ->orderByDesc('id');

        if ($dateFrom) {
            $q->whereDate('report_date', '>=', Carbon::parse($dateFrom)->toDateString());
        }
        if ($dateTo) {
            $q->whereDate('report_date', '<=', Carbon::parse($dateTo)->toDateString());
        }

        return $q->limit(120)->get();
    }

    /**
     * Score an entry against the user's query using close-match fuzzy text + close numeric distance.
     * Never requires strict exact match. Returns null only when no reasonable close match exists.
     *
     * @param  array<string, string>  $textFields
     * @param  array<string, float>  $numericFields
     * @return array{score: int, reason: string}|null
     */
    private function scoreEntry(
        string $query,
        array $textFields,
        array $numericFields = [],
        ?string $preferredNumericLabel = null
    ): ?array {
        if ($query === '') {
            return [
                'score' => 75,
                'reason' => $preferredNumericLabel && isset($numericFields[$preferredNumericLabel])
                    ? "Default {$preferredNumericLabel} view (".number_format($numericFields[$preferredNumericLabel], 3).')'
                    : 'Recent department entry',
            ];
        }

        $qLower = mb_strtolower($query);
        $rawTokens = preg_split('/[\s,;\/]+/', $qLower, -1, PREG_SPLIT_NO_EMPTY) ?: [$qLower];
        $tokenScores = [];
        $bestReasons = [];

        foreach ($rawTokens as $token) {
            $expandedTerms = [$token];
            if (isset(self::LAB_SYNONYMS[$token])) {
                $expandedTerms[] = self::LAB_SYNONYMS[$token];
            }

            $tokenBestScore = 0;
            $tokenReason = '';

            // 1. Numeric close match (especially crucial for QC Standard Absorption readings like 0.38 -> 0.385)
            $cleanNumeric = ltrim($token, '~≈><=');
            if (is_numeric($cleanNumeric) && ! empty($numericFields)) {
                $qNum = (float) $cleanNumeric;
                foreach ($numericFields as $numLabel => $val) {
                    $absDiff = abs($val - $qNum);
                    $tolerance = max(0.06, abs($qNum) * 0.25);
                    $formattedVal = rtrim(rtrim(number_format($val, 4, '.', ''), '0'), '.');

                    if ($absDiff <= 0.0005) {
                        $cand = 100;
                        $reason = "Exact {$numLabel} ({$formattedVal})";
                    } elseif ($cleanNumeric !== '' && str_starts_with(number_format($val, 3, '.', ''), $cleanNumeric)) {
                        $cand = 94 - (int) min(12, round($absDiff * 100));
                        $reason = "Prefix close match on {$numLabel} ({$formattedVal})";
                    } elseif ($absDiff <= $tolerance) {
                        $ratio = 1 - ($absDiff / $tolerance);
                        $cand = (int) round(62 + ($ratio * 34));
                        $diffFormatted = rtrim(rtrim(number_format($absDiff, 4, '.', ''), '0'), '.');
                        $reason = "Close {$numLabel}: {$formattedVal} (Δ {$diffFormatted})";
                    } else {
                        $cand = 0;
                        $reason = '';
                    }

                    if ($preferredNumericLabel && $numLabel === $preferredNumericLabel && $cand > 0) {
                        $cand = min(100, $cand + 3);
                    }

                    if ($cand > $tokenBestScore) {
                        $tokenBestScore = $cand;
                        $tokenReason = $reason;
                    }
                }
            }

            // 2. Fuzzy / Close Text Matching across every searchable field
            foreach ($textFields as $fieldLabel => $fieldValue) {
                $valClean = trim((string) $fieldValue);
                if ($valClean === '') {
                    continue;
                }
                $valLower = mb_strtolower($valClean);

                foreach ($expandedTerms as $idx => $term) {
                    $synonymPenalty = $idx > 0 ? 4 : 0;
                    $cand = 0;
                    $reason = '';

                    if ($valLower === $term) {
                        $cand = 100 - $synonymPenalty;
                        $reason = "Exact match in {$fieldLabel}";
                    } elseif (str_starts_with($valLower, $term)) {
                        $cand = 94 - $synonymPenalty;
                        $reason = "Starts with \"{$query}\" in {$fieldLabel}";
                    } elseif (str_contains($valLower, $term)) {
                        $cand = 88 - $synonymPenalty;
                        $reason = "Contains close term in {$fieldLabel}";
                    } else {
                        // Word-level Levenshtein + similar_text + ordered character subsequence
                        $words = preg_split('/[\s\-\/(),:+]+/', $valLower, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                        foreach ($words as $word) {
                            if (str_contains($word, $term) || (strlen($word) >= 3 && str_contains($term, $word))) {
                                $cand = max($cand, 83 - $synonymPenalty);
                                $reason = "Close word match in {$fieldLabel} ({$word})";

                                continue;
                            }

                            $maxLen = max(strlen($word), strlen($term));
                            if ($maxLen >= 3) {
                                $lev = levenshtein($term, $word);
                                $allowedDist = $maxLen <= 4 ? 1 : ($maxLen <= 7 ? 2 : 3);
                                similar_text($term, $word, $pct);

                                if ($lev <= $allowedDist || $pct >= 62.0) {
                                    $fuzzyScore = (int) round(max(60, min(84, $pct - ($lev * 4)))) - $synonymPenalty;
                                    if ($fuzzyScore > $cand) {
                                        $cand = $fuzzyScore;
                                        $reason = "Fuzzy close match in {$fieldLabel} (\"{$valClean}\")";
                                    }
                                }
                            }
                        }

                        // Whole-string similarity or ordered subsequence fallback
                        if ($cand === 0 && strlen($term) >= 4) {
                            similar_text($term, substr($valLower, 0, max(strlen($term) + 6, 12)), $wholePct);
                            if ($wholePct >= 60.0) {
                                $cand = (int) round(min(78, $wholePct)) - $synonymPenalty;
                                $reason = "Close match in {$fieldLabel} (\"{$valClean}\")";
                            } elseif ($this->isSubsequence($term, $valLower)) {
                                $cand = 65 - $synonymPenalty;
                                $reason = "Character match in {$fieldLabel}";
                            }
                        }
                    }

                    if ($cand > $tokenBestScore) {
                        $tokenBestScore = $cand;
                        $tokenReason = $reason;
                    }
                }
            }

            if ($tokenBestScore < 58) {
                return null;
            }

            $tokenScores[] = $tokenBestScore;
            if ($tokenReason !== '') {
                $bestReasons[] = $tokenReason;
            }
        }

        if (empty($tokenScores)) {
            return null;
        }

        $avgScore = (int) round(array_sum($tokenScores) / count($tokenScores));

        return [
            'score' => min(100, max(58, $avgScore)),
            'reason' => implode(' • ', array_slice(array_unique($bestReasons), 0, 2)),
        ];
    }

    private function isSubsequence(string $needle, string $haystack): bool
    {
        $nLen = strlen($needle);
        $hLen = strlen($haystack);
        if ($nLen === 0 || $nLen > $hLen) {
            return false;
        }

        $j = 0;
        for ($i = 0; $i < $hLen && $j < $nLen; $i++) {
            if ($haystack[$i] === $needle[$j]) {
                $j++;
            }
        }

        return $j === $nLen;
    }
}
