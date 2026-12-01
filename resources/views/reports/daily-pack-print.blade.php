<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daily Executive Pack — {{ $date }} — {{ $hospital->hospital_name }}</title>
    <style>
        @page { size: A4; margin: 11mm; }
        * { box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            font-size: 10.5px;
            color: #0F172A;
            margin: 0;
            padding: 0;
            background: #FFFFFF;
            line-height: 1.4;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #0F172A;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .header h1 {
            margin: 0;
            font-size: 16px;
            font-weight: 800;
            letter-spacing: -0.02em;
        }
        .header p {
            margin: 2px 0 0 0;
            font-size: 10px;
            color: #475569;
        }
        .meta-box {
            text-align: right;
            font-size: 10px;
            font-family: ui-monospace, SFMono-Regular, monospace;
        }
        .pill {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 999px;
            font-size: 9px;
            font-weight: 700;
            border: 1px solid #CBD5E1;
            background: #F8FAFC;
        }
        .pill-ok { background: #ECFDF5; color: #065F46; border-color: #A7F3D0; }
        .pill-warn { background: #FFFBEB; color: #92400E; border-color: #FCD34D; }
        .pill-bad { background: #FEF2F2; color: #991B1B; border-color: #FECACA; }
        .kpi-grid {
            display: table;
            width: 100%;
            table-layout: fixed;
            border-collapse: separate;
            border-spacing: 6px;
            margin: 0 -6px 12px -6px;
        }
        .kpi-card {
            display: table-cell;
            border: 1px solid #CBD5E1;
            border-radius: 6px;
            padding: 8px 10px;
            background: #F8FAFC;
            vertical-align: top;
        }
        .kpi-label { font-size: 8.5px; text-transform: uppercase; color: #64748B; font-weight: 700; }
        .kpi-val { font-size: 15px; font-weight: 800; color: #0F172A; margin-top: 2px; font-family: ui-monospace, monospace; }
        .kpi-sub { font-size: 9px; color: #475569; margin-top: 2px; }
        h2 {
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            background: #F1F5F9;
            border-left: 3px solid #0F172A;
            padding: 5px 8px;
            margin: 12px 0 6px 0;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        th, td {
            border: 1px solid #CBD5E1;
            padding: 5px 7px;
            text-align: left;
            vertical-align: top;
            font-size: 10px;
        }
        th {
            background: #F8FAFC;
            font-size: 9px;
            text-transform: uppercase;
            color: #475569;
            font-weight: 700;
        }
        .mono { font-family: ui-monospace, SFMono-Regular, monospace; }
        .footer {
            margin-top: 14px;
            border-top: 1px solid #CBD5E1;
            padding-top: 6px;
            font-size: 9px;
            color: #64748B;
            display: flex;
            justify-content: space-between;
        }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <h1>{{ $hospital->hospital_name }}</h1>
            <p>Consolidated Daily Executive Operations &amp; Clinical Audit Pack &bull; Report Date: <strong>{{ $date }}</strong></p>
        </div>
        <div class="meta-box">
            <div>Cutoff: <strong>{{ $cutoffStatus['cutoff_time'] ?? '08:30' }} AM</strong></div>
            <div style="margin-top: 3px;">
                <span class="pill {{ ($cutoffStatus['overdue_count'] ?? 0) > 0 ? 'pill-bad' : 'pill-ok' }}">
                    {{ $cutoffStatus['submitted_count'] ?? 0 }}/{{ $cutoffStatus['total_departments'] ?? 0 }} Departments Submitted
                </span>
            </div>
        </div>
    </div>

    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">Reception Service Users</div>
            <div class="kpi-val">{{ number_format((int) ($metrics['reception']['total_footfall'] ?? 0)) }}</div>
            <div class="kpi-sub">New OPD: {{ number_format((int) ($metrics['reception']['new_opd'] ?? 0)) }} &bull; Outside: {{ number_format((int) ($metrics['reception']['outside_walkins'] ?? 0)) }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Emergency Volume</div>
            <div class="kpi-val">{{ number_format((int) ($metrics['emergency']['total_cases'] ?? 0)) }}</div>
            <div class="kpi-sub">To IPD: {{ number_format((int) ($metrics['emergency']['admitted_to_ipd'] ?? 0)) }} ({{ $metrics['emergency']['conversion_rate_percent'] ?? 0 }}%)</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">IPD Bed Occupancy</div>
            <div class="kpi-val">{{ $metrics['inpatient']['bed_occupancy_rate'] ?? 0 }}%</div>
            <div class="kpi-sub">Deliveries: {{ number_format((int) ($metrics['inpatient']['total_deliveries'] ?? 0)) }} &bull; OT: {{ number_format((int) ($metrics['inpatient']['total_ot_surgeries'] ?? 0)) }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Pharmacy Fill Rate</div>
            <div class="kpi-val">{{ $metrics['pharmacy']['fill_rate_percent'] ?? 0 }}%</div>
            <div class="kpi-sub">Served Rx: {{ number_format((int) ($metrics['pharmacy']['served_rx'] ?? 0)) }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Lab Diagnostics</div>
            <div class="kpi-val">{{ number_format((int) ($metrics['laboratory']['total_tests'] ?? 0)) }}</div>
            <div class="kpi-sub">Patients: {{ number_format((int) ($metrics['laboratory']['total_patients'] ?? 0)) }}</div>
        </div>
    </div>

    <h2>1. Departmental Submission Compliance &amp; Consolidated Summaries</h2>
    <table>
        <thead>
            <tr>
                <th>Department</th>
                <th>Form Code</th>
                <th>Status</th>
                <th>Shift</th>
                <th>Duty Lead</th>
                <th>Key Clinical Highlights</th>
                <th>Audit / Edits</th>
            </tr>
        </thead>
        <tbody>
            @foreach($departments as $dept)
                @php
                    $r = $reportsByDept->get($dept->slug);
                    $fd = $r?->form_data ?? [];
                    $editCount = $r ? ($editedCounts[$r->id] ?? 0) : 0;
                    $highlight = 'No submission recorded for this date.';
                    if ($r) {
                        $highlight = match ($dept->slug) {
                            'reception' => 'Footfall: '.((int) ($fd['section_a']['total_footfall'] ?? 0)).' (OPD '.((int) ($fd['section_a']['new_opd_registrations'] ?? 0)).' + Outside '.((int) ($fd['section_a']['outside_walkins'] ?? 0)).')',
                            'emergency' => 'Cases: '.((int) ($fd['section_a']['total_er_cases'] ?? 0)).' • ER->IPD: '.((int) ($fd['section_a']['disposition_admitted_ipd'] ?? 0)).' • Deaths: '.((int) ($fd['section_e_mortality']['died_in_er_count'] ?? 0)),
                            'inpatient' => '[A]='.((int) ($fd['section_a_census']['previous_admissions_a'] ?? 0)).' [+B]='.((int) ($fd['section_a_census']['newly_admitted_b'] ?? 0)).' [-C]='.((int) ($fd['section_a_census']['total_discharged_c'] ?? 0)).' [=F]='.((int) ($fd['section_a_census']['current_admissions_f'] ?? 0)),
                            'pharmacy' => 'Served Rx: '.((int) ($fd['section_a']['total_served_rx'] ?? 0)).' • Unserved: '.((int) ($fd['section_c_root_causes']['total_unserved_patients'] ?? 0)),
                            'laboratory' => 'Patients: '.((int) ($fd['section_a_volume']['total_lab_patients'] ?? 0)).' • Tests: '.((int) ($fd['section_a_volume']['total_tests'] ?? 0)).' • Outside Walk-Ins: '.((int) ($fd['section_a_volume']['outside_walkin_pts'] ?? 0)),
                            default => 'Report submitted',
                        };
                    }
                    $statusPill = match ($r?->status) {
                        'approved' => 'pill-ok',
                        'submitted' => 'pill-ok',
                        'returned' => 'pill-bad',
                        default => 'pill-warn',
                    };
                @endphp
                <tr>
                    <td><strong>{{ $dept->name_en }}</strong></td>
                    <td class="mono">{{ $r?->form_code ?? $dept->form_code }}</td>
                    <td>
                        <span class="pill {{ $r ? $statusPill : 'pill-bad' }}">
                            {{ $r ? ucfirst($r->status) : 'Missing' }}
                        </span>
                    </td>
                    <td>{{ $r?->shift ?? '—' }}</td>
                    <td>{{ $r?->lead_staff_name ?? '—' }}</td>
                    <td>{{ $highlight }}</td>
                    <td>
                        @if($editCount > 0)
                            <span class="pill pill-warn">Edited ({{ $editCount }})</span>
                        @elseif($r && $r->auditor_name)
                            {{ $r->auditor_name }}
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>2. Automated 4-Point Cross-Departmental Audit &amp; Conflict Matrix</h2>
    <table>
        <thead>
            <tr>
                <th>Audit Check</th>
                <th>Status</th>
                <th>Formula / Comparison</th>
                <th>Details</th>
            </tr>
        </thead>
        <tbody>
            @foreach(($auditResult['checks'] ?? []) as $check)
                @php
                    $chkClass = match ($check['status'] ?? 'pending') {
                        'passed' => 'pill-ok',
                        'failed' => 'pill-bad',
                        default => 'pill-warn',
                    };
                @endphp
                <tr>
                    <td><strong>{{ $check['title'] }}</strong></td>
                    <td><span class="pill {{ $chkClass }}">{{ $check['badge'] }}</span></td>
                    <td class="mono">{{ $check['formula'] ?? '' }}</td>
                    <td>{{ $check['message'] ?? '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if(!empty($auditResult['conflicts']))
        <h2>3. Active Cross-Departmental Variance Alerts ({{ count($auditResult['conflicts']) }})</h2>
        <table>
            <thead>
                <tr>
                    <th>Conflict</th>
                    <th>Severity</th>
                    <th>Details &amp; Action</th>
                </tr>
            </thead>
            <tbody>
                @foreach($auditResult['conflicts'] as $conflict)
                    <tr>
                        <td><strong>{{ $conflict['title'] ?? 'Variance Alert' }}</strong></td>
                        <td><span class="pill {{ ($conflict['severity'] ?? 'warning') === 'critical' ? 'pill-bad' : 'pill-warn' }}">{{ strtoupper((string) ($conflict['severity'] ?? 'warning')) }}</span></td>
                        <td>{{ $conflict['message'] ?? '' }}<br><em>Action: {{ $conflict['action'] ?? '' }}</em></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">
        <span>Generated by {{ $generatedBy }} &bull; {{ $generatedAt }}</span>
        <span>{{ $hospital->hospital_name }} Executive Pack &bull; Strictly Confidential</span>
    </div>
</body>
</html>
