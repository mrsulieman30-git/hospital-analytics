<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Master Comprehensive QC Report</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; color: #0F172A; font-size: 8.5pt; margin: 0; padding: 0; background: #F1F5F9; }
        .no-print { background: #0F172A; color: #FFF; padding: 10px 20px; display: flex; justify-content: space-between; align-items: center; }
        .print-btn { background: #124E78; color: #FFF; border: none; padding: 6px 14px; border-radius: 6px; font-weight: bold; cursor: pointer; text-decoration: none; font-size: 8.5pt; }
        .a4-container { width: 210mm; margin: 12px auto; padding: 12mm; background: #FFF; }
        .section-banner { background: #124E78; color: #FFF; padding: 5px 10px; border-radius: 4px; font-weight: bold; text-transform: uppercase; margin: 12px 0 6px 0; display: flex; justify-content: space-between; font-size: 8pt; }
        table { width: 100%; border-collapse: collapse; font-size: 7.5pt; margin-bottom: 10px; }
        th { border-top: 1.5px solid #0F172A; border-bottom: 1.5px solid #0F172A; padding: 4px 5px; background: #F8FAFC; text-align: left; }
        td { border-bottom: 0.5px solid #CBD5E1; padding: 4px 5px; vertical-align: top; }
        .reminder-box { background: #FFFBEB; border: 1.5px solid #F59E0B; border-radius: 6px; padding: 8px 10px; margin-bottom: 10px; page-break-inside: avoid; }
        @media print {
            body { background: #FFF; }
            .no-print { display: none !important; }
            .a4-container { margin: 0; padding: 0; width: 100%; }
        }
    </style>
</head>
<body>
    @php
        $summary = $master['summary'];
        $neverQcd = $master['never_qcd_tests'] ?? [];
        $testSummaries = $master['test_summaries'] ?? [];
        $reports = $master['reports'] ?? collect();
    @endphp

    @if(empty($isPdfExport))
        <div class="no-print">
            <div><strong>{{ $hospital->hospital_name ?? 'Kaafi Hospital' }}</strong> &bull; Master Comprehensive QC Report</div>
            <div style="display: flex; gap: 8px;">
                <a href="{{ route('lab.qc.master-download', request()->query()) }}" class="print-btn" style="background: #10B981;">Download PDF</a>
                <button type="button" onclick="window.print()" class="print-btn">Print / Save PDF</button>
            </div>
        </div>
    @endif

    <div class="a4-container">
        <div style="border-bottom: 2px solid #0F172A; padding-bottom: 8px; margin-bottom: 10px; display: flex; justify-content: space-between;">
            <div>
                <h1 style="margin: 0; font-size: 13pt; color: #124E78;">{{ $hospital->hospital_name ?? 'Kaafi Hospital' }} — MASTER COMPREHENSIVE QC REPORT</h1>
                <div style="font-size: 8pt; color: #64748B;">Standalone Laboratory Quality Control Longitudinal Audit &amp; Statistical Summary</div>
            </div>
            <div style="text-align: right; font-family: monospace; font-size: 8pt;">
                <div><strong>Generated:</strong> {{ $master['generated_at'] }}</div>
                <div><strong>Reports:</strong> {{ $summary['total_reports'] }} &bull; <strong>Runs:</strong> {{ $summary['total_runs'] }} &bull; <strong>Pass Rate:</strong> {{ $summary['pass_rate'] }}%</div>
            </div>
        </div>

        <div class="reminder-box">
            <strong>COMPLIANCE REMINDER — TESTS NEVER QC'D BEFORE ({{ count($neverQcd) }}):</strong>
            @if(count($neverQcd) > 0)
                <div style="margin-top: 4px; color: #92400E;">
                    The following catalog tests have never had any QC run recorded: <strong>{{ implode(', ', $neverQcd) }}</strong>.
                </div>
            @else
                <div style="margin-top: 4px; color: #065F46;">All configured laboratory QC tests have been QC'd on record.</div>
            @endif
        </div>

        <div class="section-banner">
            <span>Per-Test Cumulative 30-Reading Status Summary</span>
            <span>Covered: {{ $summary['covered_tests_count'] }} / {{ $summary['catalog_total'] }}</span>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Test Name</th>
                    <th>Analyzer</th>
                    <th style="text-align: center;">Runs</th>
                    <th style="text-align: center;">Latest / Std</th>
                    <th style="text-align: center;">30-Run Mean</th>
                    <th style="text-align: center;">Status</th>
                    <th>Comparison &amp; Pattern Auto-Analysis</th>
                </tr>
            </thead>
            <tbody>
                @foreach($testSummaries as $ts)
                    <tr>
                        <td><strong>{{ $ts['test_name'] }}</strong></td>
                        <td>{{ $ts['analyzer'] }}</td>
                        <td style="text-align: center;">{{ $ts['total_runs_all_time'] }}</td>
                        <td style="text-align: center; font-family: monospace;">{{ $ts['never_qcd'] ? '—' : $ts['latest_measured'] }} / {{ $ts['standard_absorption'] }}</td>
                        <td style="text-align: center; font-family: monospace;">{{ $ts['mean_last_30'] ?? '—' }}</td>
                        <td style="text-align: center; font-weight: bold; color: {{ $ts['never_qcd'] ? '#B45309' : ($ts['latest_status'] === 'passed' ? '#047857' : '#C81D25') }};">
                            {{ $ts['never_qcd'] ? 'NEVER QC\'D' : strtoupper($ts['latest_status'] ?? '') }}
                        </td>
                        <td>
                            @if($ts['never_qcd'])
                                Pending initial QC run.
                            @else
                                <div><strong>{{ strtoupper(str_replace('_', ' ', $ts['latest_pattern'] ?? '')) }}:</strong> {{ $ts['comparison_text'] }}</div>
                                <div style="color: #475569;">{{ $ts['trend_analysis_text'] }}</div>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="section-banner">
            <span>All Submitted Standalone QC Reports ({{ $reports->count() }})</span>
            <span>Passed: {{ $summary['passed_count'] }} &bull; Drift: {{ $summary['drift_count'] }} &bull; Failed: {{ $summary['failed_count'] }}</span>
        </div>

        @foreach($reports as $rep)
            <div style="border: 1px solid #CBD5E1; border-radius: 4px; padding: 6px 8px; margin-bottom: 8px; page-break-inside: avoid;">
                <div style="font-weight: bold; border-bottom: 1px solid #E2E8F0; padding-bottom: 3px; margin-bottom: 4px;">
                    {{ $rep->report_code }} &bull; {{ $rep->report_date->toDateString() }} &bull; {{ $rep->shift_label }} &bull; {{ $rep->lead_staff_name }}
                </div>
                @foreach($rep->runs as $r)
                    <div style="margin-bottom: 3px;">
                        <strong>{{ $r->test_name }}</strong> ({{ $r->analyzer }}) — Std: {{ $r->standard_absorption }}, Measured: {{ $r->measured_absorption }} ({{ number_format($r->deviation_percent, 2) }}% {{ strtoupper($r->qc_status) }})<br>
                        <span>{{ $r->comparison_text }}</span> <span style="color: #475569;">{{ $r->trend_analysis_text }}</span>
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>
</body>
</html>
