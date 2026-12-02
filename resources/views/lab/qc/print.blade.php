<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $qcReport->report_code }} — Standalone QC Report ({{ $qcReport->report_date->toDateString() }})</title>
    <style>
        :root { --color-primary: {{ $hospital->theme_primary_color ?? '#124E78' }}; }
        * { box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
            color: #0F172A;
            margin: 0;
            padding: 0;
            background: #F1F5F9;
            font-size: 9pt;
            line-height: 1.4;
        }
        .no-print {
            background: #0F172A;
            color: #FFFFFF;
            padding: 10px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .print-btn {
            background: #124E78;
            color: #FFFFFF;
            border: none;
            padding: 6px 14px;
            border-radius: 6px;
            font-weight: bold;
            cursor: pointer;
            font-size: 9pt;
            text-decoration: none;
        }
        .a4-container {
            width: 210mm;
            min-height: 297mm;
            margin: 12px auto;
            padding: 12mm;
            background: #FFFFFF;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.08);
        }
        .hospital-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #0F172A;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }
        .meta-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 6px;
            background: #F8FAFC;
            border: 1px solid #CBD5E1;
            padding: 6px 10px;
            border-radius: 5px;
            font-size: 8pt;
            margin-bottom: 12px;
        }
        .section-banner {
            background: #124E78;
            color: #FFFFFF;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            margin: 10px 0 6px 0;
            display: flex;
            justify-content: space-between;
        }
        .booktabs-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8pt;
            margin-bottom: 10px;
        }
        .booktabs-table th {
            border-top: 1.5px solid #0F172A;
            border-bottom: 1.5px solid #0F172A;
            padding: 4px 6px;
            text-align: left;
            background: #F8FAFC;
        }
        .booktabs-table td {
            border-bottom: 0.5px solid #CBD5E1;
            padding: 4px 6px;
            vertical-align: top;
        }
        .run-analysis-box {
            border: 1px solid #CBD5E1;
            border-radius: 5px;
            padding: 7px 10px;
            margin-bottom: 8px;
            background: #F8FAFC;
            page-break-inside: avoid;
            font-size: 8pt;
        }
        .signature-block {
            margin-top: 22px;
            padding-top: 8px;
            border-top: 1px solid #CBD5E1;
            display: grid;
            grid-template-columns: 1fr 1fr;
            font-size: 8pt;
        }
        @media print {
            body { background: #FFFFFF; }
            .no-print { display: none !important; }
            .a4-container { margin: 0; padding: 0; box-shadow: none; width: 100%; }
        }
    </style>
</head>
<body>
    @if(empty($isPdfExport))
        <div class="no-print">
            <div><strong>{{ $hospital->hospital_name ?? 'Kaafi Hospital' }}</strong> &bull; Standalone QC A4 Print ({{ $qcReport->report_code }})</div>
            <div style="display: flex; gap: 8px;">
                <a href="{{ route('lab.qc.download', $qcReport) }}" class="print-btn" style="background: #10B981;">Download PDF</a>
                <button type="button" onclick="window.print()" class="print-btn">Print / Save PDF</button>
            </div>
        </div>
    @endif

    <div class="a4-container">
        <div class="hospital-header">
            <div>
                <h1 style="margin: 0; font-size: 13pt; color: #124E78;">{{ $hospital->hospital_name ?? 'Kaafi Hospital' }}</h1>
                <p style="margin: 2px 0 0 0; font-size: 8pt; color: #64748B;">STANDALONE LABORATORY QUALITY CONTROL &amp; CALIBRATION REPORT (EXCLUDED FROM DAILY ANALYTICS)</p>
            </div>
            <div style="text-align: right;">
                <div style="font-family: monospace; font-weight: bold; background: #F1F5F9; border: 1px solid #CBD5E1; padding: 3px 8px; border-radius: 4px;">
                    {{ $qcReport->report_code }}
                </div>
                <div style="font-size: 7.5pt; color: #64748B; margin-top: 2px;">FORM: ANL-QC-01</div>
            </div>
        </div>

        <div class="meta-grid">
            <div><strong>Report Date:</strong> {{ $qcReport->report_date->toDateString() }}</div>
            <div><strong>Session:</strong> {{ $qcReport->shift_label }}</div>
            <div><strong>Technologist:</strong> {{ $qcReport->lead_staff_name }}</div>
            <div><strong>Tests Entered:</strong> {{ $qcReport->runs->count() }}</div>
            <div><strong>Passed / Alert:</strong> {{ $qcReport->runs->where('qc_status', 'passed')->count() }} / {{ $qcReport->runs->whereIn('qc_status', ['drift', 'failed'])->count() }}</div>
            <div><strong>Submitted:</strong> {{ $qcReport->submitted_at?->format('Y-m-d H:i') }}</div>
        </div>

        @if($qcReport->notes)
            <div style="margin-bottom: 10px; font-size: 8pt; background: #FFFBEB; border: 1px solid #FDE68A; padding: 6px 8px; border-radius: 4px;">
                <strong>Session Remarks:</strong> {{ $qcReport->notes }}
            </div>
        @endif

        <div class="section-banner">
            <span>Entered Quality Control Runs</span>
            <span>Includes Only Explicitly Entered Tests ({{ $qcReport->runs->count() }})</span>
        </div>

        <table class="booktabs-table">
            <thead>
                <tr>
                    <th>Test Name</th>
                    <th>Analyzer</th>
                    <th style="text-align: center;">Std Abs</th>
                    <th style="text-align: center;">Measured Abs</th>
                    <th style="text-align: center;">Dev %</th>
                    <th style="text-align: center;">Status</th>
                    <th>Pattern</th>
                    <th>Lot #</th>
                </tr>
            </thead>
            <tbody>
                @foreach($qcReport->runs as $run)
                    <tr>
                        <td><strong>{{ $run->test_name }}</strong></td>
                        <td>{{ $run->analyzer }}</td>
                        <td style="text-align: center; font-family: monospace;">{{ $run->standard_absorption }}</td>
                        <td style="text-align: center; font-family: monospace; font-weight: bold;">{{ $run->measured_absorption }}</td>
                        <td style="text-align: center; font-family: monospace;">{{ number_format($run->deviation_percent, 2) }}%</td>
                        <td style="text-align: center; font-weight: bold; color: {{ $run->qc_status === 'passed' ? '#047857' : '#C81D25' }};">
                            {{ strtoupper($run->qc_status) }}
                        </td>
                        <td style="font-size: 7.5pt;">{{ ucwords(str_replace('_', ' ', $run->pattern_type)) }}</td>
                        <td style="font-family: monospace; font-size: 7.5pt;">{{ $run->calibrator_lot ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="section-banner">
            <span>Historical Comparison &amp; Cumulative 30-Reading Statistical Auto-Analysis</span>
            <span>Reagent Trend Engine</span>
        </div>

        @foreach($qcReport->runs as $run)
            @php $meta = $run->analysis_meta ?? []; @endphp
            <div class="run-analysis-box">
                <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                    <strong>{{ $run->test_name }} &bull; {{ $run->analyzer }}</strong>
                    <span style="font-family: monospace; color: #475569;">
                        30-Run Window: {{ $meta['window_count'] ?? 1 }}/30 &bull; Mean: {{ $meta['window_mean'] ?? $run->measured_absorption }} &bull; CV: {{ $meta['window_cv'] ?? 0 }}%
                    </span>
                </div>
                <div><strong>Previous Comparison:</strong> {{ $run->comparison_text }}</div>
                <div style="margin-top: 2px;"><strong>30-Reading Pattern Analysis:</strong> {{ $run->trend_analysis_text }}</div>
                @if($run->corrective_action)
                    <div style="margin-top: 2px; color: #92400E;"><strong>Corrective Action:</strong> {{ $run->corrective_action }}</div>
                @endif
            </div>
        @endforeach

        <div class="signature-block">
            <div>
                <strong>Laboratory QC Technologist:</strong><br><br>
                {{ $qcReport->lead_staff_name }}
            </div>
            <div style="text-align: right;">
                <strong>Laboratory Director / QA Review:</strong><br><br>
                Signature: _______________________
            </div>
        </div>
    </div>
</body>
</html>
