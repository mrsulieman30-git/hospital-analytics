<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>A4 Official Report - {{ $report->form_code }} ({{ $report->report_date->toDateString() }})</title>

    <style>
        :root {
            --color-primary: {{ $hospital->primary_color ?? '#124E78' }};
            --color-secondary: {{ $hospital->secondary_color ?? '#1E293B' }};
            --color-accent: {{ $hospital->accent_color ?? '#C81D25' }};
        }

        @page {
            size: A4 portrait;
            margin: 10mm 14mm;
        }

        body {
            font-family: 'Instrument Sans', system-ui, -apple-system, sans-serif;
            color: #0F172A;
            background: #FFFFFF;
            margin: 0;
            padding: 0;
            font-size: 8.5pt;
            line-height: 1.4;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* Modern KPI Summary Strip & Pills */
        .modern-kpi-strip {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 8px;
            margin: 10px 0 12px 0;
        }
        .modern-kpi-card {
            background: #F8FAFC;
            border: 1px solid #E2E8F0;
            border-top: 2.5px solid var(--color-primary);
            border-radius: 6px;
            padding: 7px 10px;
        }
        .modern-kpi-label {
            font-size: 6.8pt;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #64748B;
        }
        .modern-kpi-value {
            font-size: 13pt;
            font-weight: 900;
            color: #0F172A;
            font-family: monospace;
            margin-top: 2px;
        }
        .modern-kpi-sub {
            font-size: 6.8pt;
            color: #64748B;
            margin-top: 2px;
        }
        .pdf-pill {
            display: inline-block;
            padding: 1.5px 6px;
            border-radius: 999px;
            font-size: 7pt;
            font-weight: 700;
            border: 1px solid #CBD5E1;
            background: #F1F5F9;
            color: #1E293B;
            margin: 1px 3px 1px 0;
        }
        .pdf-pill-rose {
            background: #FEF2F2;
            border-color: #FECACA;
            color: #B91C1C;
        }
        .pdf-pill-amber {
            background: #FFFBEB;
            border-color: #FDE68A;
            color: #B45309;
        }
        .pdf-pill-emerald {
            background: #ECFDF5;
            border-color: #A7F3D0;
            color: #047857;
        }
        .pdf-pill-indigo {
            background: #EEF2FF;
            border-color: #C7D2FE;
            color: #3730A3;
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
            padding: 6px 16px;
            border-radius: 6px;
            font-weight: bold;
            cursor: pointer;
            font-size: 12px;
        }

        .a4-container {
            width: 100%;
            max-width: 210mm;
            margin: 0 auto;
            padding: 8px;
            box-sizing: border-box;
        }

        /* Hospital Header */
        .hospital-header {
            border-bottom: 2.5px solid var(--color-primary);
            padding-bottom: 10px;
            margin-bottom: 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .hospital-logo {
            height: 44px;
            width: auto;
            object-fit: contain;
        }

        .hospital-title {
            font-size: 15pt;
            font-weight: 900;
            color: var(--color-primary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin: 0;
        }

        .hospital-tagline {
            font-size: 7.5pt;
            color: #64748B;
            margin: 2px 0 0 0;
        }

        .form-badge {
            font-family: monospace;
            font-weight: bold;
            background: #F1F5F9;
            border: 1px solid #CBD5E1;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 8.5pt;
            color: #0F172A;
        }

        /* Metadata Grid */
        .meta-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 8px;
            background: #F8FAFC;
            border: 1px solid #E2E8F0;
            padding: 6px 10px;
            border-radius: 6px;
            font-size: 8pt;
            margin-bottom: 12px;
        }

        /* Section Banner */
        .section-banner {
            background: linear-gradient(90deg, var(--color-primary) 0%, #1E293B 100%);
            color: #FFFFFF;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-top: 12px;
            margin-bottom: 6px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            page-break-after: avoid;
        }

        /* Booktabs Style Table */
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
            font-weight: 700;
            background: #FAFAFA;
        }

        .booktabs-table td {
            border-bottom: 0.5px solid #E2E8F0;
            padding: 3.5px 6px;
            vertical-align: middle;
        }

        .booktabs-table tr:last-child td {
            border-bottom: 1.5px solid #0F172A;
        }

        .booktabs-table tr.total-row td {
            border-top: 1px solid #0F172A;
            border-bottom: 1.5px solid #0F172A;
            font-weight: bold;
            background: #F8FAFC;
        }

        /* Official Signature Stamps */
        .signature-block {
            margin-top: 20px;
            padding-top: 8px;
            border-top: 1px solid #CBD5E1;
            display: grid;
            grid-template-columns: 1fr 1fr;
            font-size: 8pt;
            page-break-inside: avoid;
        }

        .stamp-box {
            border: 2px dashed #94A3B8;
            padding: 4px 10px;
            display: inline-block;
            border-radius: 6px;
            font-family: monospace;
            font-weight: bold;
            color: #124E78;
        }

        tr {
            page-break-inside: avoid;
        }

        @media print {
            .no-print { display: none !important; }
            .a4-container { padding: 0 !important; width: 100% !important; max-width: 100% !important; }
        }
    </style>
</head>
<body>

    <div class="no-print">
        <div style="display: flex; align-items: center; gap: 8px;">
            <strong>{{ $hospital->hospital_name }}</strong> &bull; Official A4 Print &amp; Archival System
            @if(isset($downloadMeta))
                <span style="font-size: 8pt; background: #1E293B; padding: 2px 8px; border-radius: 4px; color: #94A3B8; font-family: monospace;">
                    Downloaded: {{ $downloadMeta['downloaded_by'] }} &bull; {{ $downloadMeta['downloaded_at'] }}
                </span>
            @endif
        </div>
        <div style="display: flex; gap: 8px;">
            <a href="{{ route('reports.download', $report) }}" class="print-btn" style="background: #10B981; text-decoration: none; display: inline-flex; align-items: center; gap: 4px;" title="Directly download official PDF">
                <span>Download PDF</span>
            </a>
            <button onclick="window.print()" class="print-btn">Print / Save as PDF</button>
        </div>
    </div>

    <div class="a4-container">
        
        @php
            $logoAbsPath = public_path(! empty($hospital->logo_path) ? ltrim($hospital->logo_path, '/') : 'images/kaafi_logo.png');
            $logoSrc = (isset($downloadMeta) && file_exists($logoAbsPath))
                ? ('data:image/'.(pathinfo($logoAbsPath, PATHINFO_EXTENSION) ?: 'png').';base64,'.base64_encode((string) file_get_contents($logoAbsPath)))
                : asset(! empty($hospital->logo_path) ? $hospital->logo_path : 'images/kaafi_logo.png');
        @endphp

        <!-- Header -->
        <div class="hospital-header">
            <div style="display: flex; align-items: center; gap: 12px;">
                <img src="{{ $logoSrc }}" alt="Logo" class="hospital-logo">
                <div>
                    <h1 class="hospital-title">{{ $hospital->hospital_name }}</h1>
                    <p class="hospital-tagline">{{ $hospital->tagline }} &bull; {{ $hospital->address }}</p>
                </div>
            </div>
            <div style="text-align: right;">
                <div class="form-badge">FORM: {{ $report->form_code }}</div>
                <div style="font-size: 7.5pt; color: #64748B; font-family: monospace; margin-top: 3px;">
                    STATUS: {{ strtoupper($report->status) }}
                </div>
            </div>
        </div>

        <!-- Metadata -->
        <div class="meta-grid">
            <div><strong>Report Date:</strong> {{ $report->report_date->toDateString() }}</div>
            <div><strong>Shift / Cadence:</strong> {{ \App\Models\DailyReport::getShiftLabel($report->shift, $report->department) }}</div>
            <div><strong>Duty Staff Lead:</strong> {{ $report->lead_staff_name }}</div>
            <div><strong>Submission Time:</strong> {{ $report->submitted_at ? $report->submitted_at->format('Y-m-d H:i') : 'Draft' }}</div>
            <div><strong>Audited By:</strong> {{ $report->auditor_name }}</div>
            <div><strong>Verified:</strong> {{ $report->audited_at ? $report->audited_at->format('Y-m-d H:i') : 'In Queue' }}</div>
        </div>

        {{-- ════════════════════════════════════════════════════════════════
             DEPARTMENT SPECIFIC FULL DETAILED CONTENT
             ════════════════════════════════════════════════════════════════ --}}

        @if($report->department === 'reception')
            @php
                $secA = $report->form_data['section_a'] ?? [];
                $newOpd = (int) ($secA['new_opd_registrations'] ?? 0);
                $outsideBreakdown = is_array($secA['outside_breakdown'] ?? null) ? $secA['outside_breakdown'] : [];
                $outsideTotal = isset($secA['outside_walkins'])
                    ? (int) $secA['outside_walkins']
                    : (int) ($secA['direct_lab_pharmacy_walkins'] ?? collect($outsideBreakdown)->sum('count'));
                $totalRecFootfall = (int) ($secA['total_footfall'] ?? ($newOpd + $outsideTotal));

                $secBDocs = $report->form_data['section_b_doctors'] ?? [];
                $totBooked = 0;
                $totCompleted = 0;
                $totNoshow = 0;
                foreach ($secBDocs as $d) {
                    $bkd = (int) ($d['booked'] ?? 0);
                    $ns = (int) ($d['noshow'] ?? 0);
                    $done = isset($d['completed']) ? (int) $d['completed'] : max(0, $bkd - $ns);
                    $totBooked += $bkd;
                    $totNoshow += $ns;
                    $totCompleted += $done;
                }
                $compRate = $totBooked > 0 ? round(($totCompleted / $totBooked) * 100, 1) : ($totCompleted > 0 ? 100 : 0);

                $secC = $report->form_data['section_c'] ?? [];
                $bottlenecks = array_values(array_filter(is_array($secC['bottlenecks'] ?? null) ? $secC['bottlenecks'] : [], fn ($v): bool => is_string($v) && trim($v) !== ''));
                $refundsList = array_values(array_filter(is_array($secC['refunds'] ?? null) ? $secC['refunds'] : [], fn ($r): bool => is_array($r) && (int) ($r['count'] ?? 0) > 0));
                $totRefunds = collect($refundsList)->sum(fn ($r): int => (int) ($r['count'] ?? 0));

                $refundsGrouped = [];
                foreach ($refundsList as $ref) {
                    $deptName = trim((string) ($ref['department'] ?? 'Other'));
                    $refundsGrouped[$deptName]['total'] = ($refundsGrouped[$deptName]['total'] ?? 0) + (int) ($ref['count'] ?? 0);
                    $refundsGrouped[$deptName]['items'][] = $ref;
                }
            @endphp

            <!-- Executive Reception KPI Strip -->
            <div class="modern-kpi-strip">
                <div class="modern-kpi-card">
                    <div class="modern-kpi-label">Registered Visitors</div>
                    <div class="modern-kpi-value" style="color: #124E78;">{{ number_format($totalRecFootfall) }}</div>
                    <div class="modern-kpi-sub">New OPD + Outside</div>
                </div>
                <div class="modern-kpi-card" style="border-top-color: #059669;">
                    <div class="modern-kpi-label">New OPD / Outside</div>
                    <div class="modern-kpi-value">{{ number_format($newOpd) }} / {{ number_format($outsideTotal) }}</div>
                    <div class="modern-kpi-sub">OPD Clinic vs Outside</div>
                </div>
                <div class="modern-kpi-card" style="border-top-color: #6366F1;">
                    <div class="modern-kpi-label">Consultations Done</div>
                    <div class="modern-kpi-value">{{ number_format($totCompleted) }} <span style="font-size: 8.5pt; color: #059669;">({{ $compRate }}%)</span></div>
                    <div class="modern-kpi-sub">{{ $totBooked }} booked &bull; {{ $totNoshow }} cancelled</div>
                </div>
                <div class="modern-kpi-card" style="border-top-color: #C81D25;">
                    <div class="modern-kpi-label">Bottlenecks / Refunds</div>
                    <div class="modern-kpi-value" style="color: {{ ($totRefunds + count($bottlenecks)) > 0 ? '#C81D25' : '#0F172A' }};">{{ count($bottlenecks) }} / {{ $totRefunds }}</div>
                    <div class="modern-kpi-sub">Incidents vs Total Refunds</div>
                </div>
            </div>

            <!-- Reception Section A: Patient Registration & Outside Walk-Ins -->
            <div class="section-banner">
                <span>Section A — Patient Registration &amp; Reception Footfall Throughput</span>
                <span>New OPD &amp; Outside Breakdown</span>
            </div>
            <table class="booktabs-table">
                <thead>
                    <tr>
                        <th>Registration Stream</th>
                        <th style="text-align: center; width: 90px;">Patient Count</th>
                        <th>Category Breakdown &amp; Routing</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong>1. New OPD Registrations</strong></td>
                        <td style="text-align: center; font-weight: bold;">{{ number_format($newOpd) }}</td>
                        <td>Outpatient physician consultation registrations</td>
                    </tr>
                    <tr>
                        <td><strong>2. Outside Walk-Ins</strong> <span style="font-size: 7pt; color: #64748B;">(No Physician Consultation)</span></td>
                        <td style="text-align: center; font-weight: bold; color: #124E78;">{{ number_format($outsideTotal) }}</td>
                        <td>
                            @if(! empty($outsideBreakdown))
                                @foreach($outsideBreakdown as $ob)
                                    <span class="pdf-pill {{ ((int) ($ob['count'] ?? 0)) > 0 ? 'pdf-pill-indigo' : '' }}">
                                        {{ $ob['category'] ?? 'Category' }}: {{ (int) ($ob['count'] ?? 0) }}
                                    </span>
                                @endforeach
                            @else
                                <span style="color: #64748B;">Lab, X-ray, Circumcision, Ultrasound</span>
                            @endif
                        </td>
                    </tr>
                    <tr class="total-row">
                        <td>TOTAL RECEPTION REGISTERED PATIENTS</td>
                        <td style="text-align: center; font-size: 9.5pt; color: #124E78;">{{ number_format($totalRecFootfall) }}</td>
                        <td style="font-size: 7.5pt; color: #64748B;">New OPD Registrations + Outside Walk-In Categories (Excludes Pharmacy)</td>
                    </tr>
                </tbody>
            </table>

            <!-- Reception Section B: Physician Outpatient Clinic Queue & Cancellation Reasons -->
            <div class="section-banner">
                <span>Section B — Physician Outpatient Clinic Queue &amp; Consultations</span>
                <span>Auto-Completed: {{ $totCompleted }} / {{ $totBooked }} ({{ $compRate }}%)</span>
            </div>
            <table class="booktabs-table">
                <thead>
                    <tr>
                        <th>Attending Physician</th>
                        <th style="text-align: center; width: 65px;">Booked</th>
                        <th style="text-align: center; width: 75px;">Cancelled</th>
                        <th style="text-align: center; width: 75px;">Completed</th>
                        <th style="text-align: center; width: 55px;">Rate</th>
                        <th>Cancellation Reasons Breakdown</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($secBDocs as $doc)
                        @php
                            $bkd = (int) ($doc['booked'] ?? 0);
                            $ns = (int) ($doc['noshow'] ?? 0);
                            $done = isset($doc['completed']) ? (int) $doc['completed'] : max(0, $bkd - $ns);
                            $rate = $bkd > 0 ? round(($done / $bkd) * 100, 1) : ($done > 0 ? 100 : 0);
                            $reasons = is_array($doc['cancellation_reasons'] ?? null) ? $doc['cancellation_reasons'] : [];
                        @endphp
                        <tr>
                            <td><strong>{{ $doc['doctor'] ?? 'Physician' }}</strong></td>
                            <td style="text-align: center;">{{ $bkd }}</td>
                            <td style="text-align: center; color: {{ $ns > 0 ? '#C81D25' : '#64748B' }}; font-weight: {{ $ns > 0 ? 'bold' : 'normal' }};">{{ $ns }}</td>
                            <td style="text-align: center; font-weight: bold; color: #047857;">{{ $done }}</td>
                            <td style="text-align: center; font-family: monospace;">{{ $rate }}%</td>
                            <td>
                                @if(! empty($reasons))
                                    @foreach($reasons as $cr)
                                        <span class="pdf-pill pdf-pill-rose">{{ (int) ($cr['count'] ?? 0) }}&times; {{ $cr['reason'] ?? '' }}</span>
                                    @endforeach
                                @else
                                    <span style="color: #94A3B8; font-size: 7pt;">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="text-align: center; color: #64748B;">No physician consultation records logged.</td>
                        </tr>
                    @endforelse
                    <tr class="total-row">
                        <td>TOTAL OUTPATIENT CONSULTATIONS</td>
                        <td style="text-align: center;">{{ $totBooked }}</td>
                        <td style="text-align: center; color: {{ $totNoshow > 0 ? '#C81D25' : '#64748B' }};">{{ $totNoshow }}</td>
                        <td style="text-align: center; color: #047857;">{{ $totCompleted }}</td>
                        <td style="text-align: center; font-family: monospace;">{{ $compRate }}%</td>
                        <td style="font-size: 7pt; color: #64748B;">Completed automatically computed as Booked &minus; No-Show/Cancelled</td>
                    </tr>
                </tbody>
            </table>

            <!-- Reception Section C: Operational Bottlenecks & Departmental Refunds -->
            <div class="section-banner">
                <span>Section C — Operational Bottlenecks, Incidents &amp; Departmental Refunds</span>
                <span>{{ count($bottlenecks) }} Bottlenecks &bull; {{ $totRefunds }} Refunds</span>
            </div>
            <table class="booktabs-table">
                <thead>
                    <tr>
                        <th style="width: 34%;">Section C Component</th>
                        <th>Recorded Bottlenecks &amp; Service Refunds Breakdown</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>
                            <strong>Operational Bottlenecks &amp; Incidents</strong>
                            <div style="font-size: 7pt; color: #64748B;">Tracked for weekly recurrence &amp; trend comparison</div>
                        </td>
                        <td>
                            @if(! empty($bottlenecks))
                                @foreach($bottlenecks as $issue)
                                    <span class="pdf-pill pdf-pill-amber">{{ $issue }}</span>
                                @endforeach
                            @elseif(! empty($secC['patients_left_due_delay']) || ! empty($secC['system_printer_issues']))
                                @if(! empty($secC['patients_left_due_delay']))
                                    <span class="pdf-pill pdf-pill-amber">Patients Left Due to Wait: {{ $secC['patients_left_due_delay'] }}</span>
                                @endif
                                @if(! empty($secC['system_printer_issues']))
                                    <span class="pdf-pill pdf-pill-amber">System/Printer Issues: {{ $secC['system_printer_issues'] }}</span>
                                @endif
                            @else
                                <span class="pdf-pill pdf-pill-emerald">Zero Operational Bottlenecks Reported</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <strong>Departmental Refunds ({{ $totRefunds }} Total)</strong>
                            <div style="font-size: 7pt; color: #64748B;">Categorized by service department &amp; reason</div>
                        </td>
                        <td>
                            @if(! empty($refundsGrouped))
                                <div style="display: grid; gap: 4px;">
                                    @foreach($refundsGrouped as $deptName => $group)
                                        <div style="padding: 3px 6px; border: 1px solid #E2E8F0; border-radius: 4px; background: #F8FAFC;">
                                            <strong style="color: #124E78;">{{ $deptName }} ({{ $group['total'] }}):</strong>
                                            @foreach($group['items'] as $item)
                                                <span class="pdf-pill pdf-pill-rose">{{ (int) ($item['count'] ?? 0) }}&times; {{ $item['reason'] ?? '' }}</span>
                                            @endforeach
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <span class="pdf-pill pdf-pill-emerald">Zero Refunds Issued</span>
                            @endif
                        </td>
                    </tr>
                </tbody>
            </table>

        @elseif($report->department === 'pharmacy')
            <!-- Pharmacy Section A: Prescription Volume & Dispensing -->
            @php
                $secA = $report->form_data['section_a'] ?? [];
                $insideRx = (int)($secA['inside_rx_count'] ?? 0);
                $outsideRx = (int)($secA['outside_rx_count'] ?? 0);
                $totalServedRx = (int)($secA['total_served_rx'] ?? ($insideRx + $outsideRx));
                $dispValue = (float)($secA['total_dispensed_value'] ?? 0);
                $unserved = (int)($secA['total_unserved_patients'] ?? 0);
                $fillRate = ($totalServedRx + $unserved) > 0 ? round(($totalServedRx / ($totalServedRx + $unserved)) * 100, 1) : 0;
            @endphp
            <div class="section-banner">
                <span>Section A — Prescription Volume &amp; Dispensing (Pharmacy Footfall)</span>
                <span>Wadarta Dawada La Bixiyay (Fill Rate: {{ $fillRate }}%)</span>
            </div>
            <table class="booktabs-table">
                <thead>
                    <tr>
                        <th>Category / Dispensing Stream</th>
                        <th style="text-align: center; width: 110px;">Rx / Patients</th>
                        <th style="text-align: right; width: 130px;">Dispensed Value ($)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>1. Total Prescriptions (OPD / ER / IPD Internal Flow)</td>
                        <td style="text-align: center; font-weight: bold;">{{ number_format($insideRx) }}</td>
                        <td style="text-align: right; color: #64748B;">Internal Charge</td>
                    </tr>
                    <tr>
                        <td>2. Outside Prescriptions (Walk-in POS Purchases &amp; External Clinics)</td>
                        <td style="text-align: center; font-weight: bold;">{{ number_format($outsideRx) }}</td>
                        <td style="text-align: right; color: #64748B;">Direct POS Retail</td>
                    </tr>
                    <tr class="total-row">
                        <td>TOTAL SERVED PATIENTS (PHARMACY FOOTFALL)</td>
                        <td style="text-align: center; font-size: 9.5pt; color: #124E78;">{{ number_format($totalServedRx) }}</td>
                        <td style="text-align: right; font-size: 9.5pt; font-family: monospace; color: #10B981;">${{ number_format($dispValue, 2) }}</td>
                    </tr>
                    <tr>
                        <td style="color: #C81D25;">Total Unserved Patients (Bukaan Aan Loo Adeegin)</td>
                        <td style="text-align: center; font-weight: bold; color: #C81D25;">{{ number_format($unserved) }}</td>
                        <td style="font-size: 7.5pt; color: #64748B;">
                            Prescription Fill Rate: <strong>{{ $fillRate }}%</strong> &bull; Total Demand: {{ number_format($totalServedRx + $unserved) }} Patients
                        </td>
                    </tr>
                    @if(!empty($secA['inside_notes']))
                        <tr>
                            <td><strong>Operational / Dispensing Notes:</strong></td>
                            <td colspan="2">{{ $secA['inside_notes'] }}</td>
                        </tr>
                    @endif
                </tbody>
            </table>

            <!-- Pharmacy Section B: Physician Prescription Queue -->
            @php
                $secBDocs = $report->form_data['section_b_doctors'] ?? [];
            @endphp
            @if(!empty($secBDocs))
                <div class="section-banner">
                    <span>Section B — Physician Prescription Capture Queue</span>
                    <span>Qaybta Dhakhaatiirta ee Qoray Dawada</span>
                </div>
                <table class="booktabs-table">
                    <thead>
                        <tr>
                            <th>Prescribing Physician</th>
                            <th style="text-align: center; width: 90px;">Served Rx</th>
                            <th style="text-align: center; width: 90px;">Unserved Rx</th>
                            <th style="text-align: center; width: 90px;">Total Prescriptions</th>
                            <th style="text-align: right; width: 90px;">Fill Rate (%)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($secBDocs as $doc)
                            @php
                                $s = (int)($doc['served_rx'] ?? 0);
                                $u = (int)($doc['unserved_rx'] ?? 0);
                                $t = $s + $u;
                                $r = $t > 0 ? round(($s / $t) * 100, 1) : 0;
                            @endphp
                            <tr>
                                <td><strong>{{ $doc['doctor'] ?? 'Doctor' }}</strong></td>
                                <td style="text-align: center; font-weight: bold; color: #124E78;">{{ $s }}</td>
                                <td style="text-align: center; color: {{ $u > 0 ? '#C81D25' : '#64748B' }};">{{ $u }}</td>
                                <td style="text-align: center;">{{ $t }}</td>
                                <td style="text-align: right; font-family: monospace;">{{ $r }}%</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <!-- Pharmacy Section C: Root Causes for Unserved Prescriptions -->
            @php
                $rc = $report->form_data['section_c_root_causes'] ?? [];
            @endphp
            <div class="section-banner">
                <span>Section C — Root Causes for Unserved Prescriptions</span>
                <span>Sababta Bukaanka Aan Loo Adeegin</span>
            </div>
            <table class="booktabs-table">
                <thead>
                    <tr>
                        <th>Root Cause Category</th>
                        <th style="text-align: center; width: 100px;">Unserved Patients</th>
                        <th>Clinical &amp; Operational Impact</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>1. Qiimaha (Financial / Price Constraint)</td>
                        <td style="text-align: center; font-weight: bold;">{{ $rc['price'] ?? 0 }}</td>
                        <td>Financial assistance / social worker referral</td>
                    </tr>
                    <tr>
                        <td>2. Qayb inaga waayay (Formulary Drug Out of Stock)</td>
                        <td style="text-align: center; font-weight: bold; color: #C81D25;">{{ $rc['stockout'] ?? 0 }}</td>
                        <td>Procurement reorder requisition submitted immediately</td>
                    </tr>
                    <tr>
                        <td>3. Nooceeda kuma qancin (Brand Preference / Unavailability)</td>
                        <td style="text-align: center;">{{ $rc['brand_unavailable'] ?? 0 }}</td>
                        <td>Alternative therapeutic brand counseling</td>
                    </tr>
                    <tr>
                        <td>4. Pharmacy lama iman (Drop-off / Did not present)</td>
                        <td style="text-align: center;">{{ $rc['did_not_present'] ?? 0 }}</td>
                        <td>OPD patient routing reminder; revenue leakage risk</td>
                    </tr>
                    <tr>
                        <td>5. Sugitaan Dheer (Long Waiting)</td>
                        <td style="text-align: center;">{{ (int)($rc['long_waiting'] ?? ($rc['unknown'] ?? 0)) }}</td>
                        <td>Queue congestion / dispensing turnaround delay</td>
                    </tr>
                    <tr>
                        <td>6. Sabab Kale (Other Operational Causes)</td>
                        <td style="text-align: center;">{{ (int)($rc['other'] ?? 0) }}</td>
                        <td>{{ $rc['other_details'] ?? 'Routine operational variances' }}</td>
                    </tr>
                </tbody>
            </table>

            <!-- Pharmacy Section D: Financial Adjustments & Credit Reconciliation -->
            @php
                $fin = $report->form_data['section_d_financials'] ?? [];
                $netExp = ((float)($fin['debt_taken_amount'] ?? 0)) - ((float)($fin['debt_paid_amount'] ?? 0));
            @endphp
            <div class="section-banner">
                <span>Section D — Financial Adjustments, Refunds &amp; Credit Reconciliation</span>
                <span>Dib-u-bixinta &amp; Deynta</span>
            </div>
            <table class="booktabs-table">
                <thead>
                    <tr>
                        <th>Financial Category</th>
                        <th style="text-align: center; width: 90px;">Cases</th>
                        <th style="text-align: right; width: 110px;">Amount ($)</th>
                        <th>Reconciliation Status</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Refunds: System / Billing Error Adjustments</td>
                        <td style="text-align: center;">{{ $fin['refund_billing_error_cases'] ?? 0 }}</td>
                        <td style="text-align: right; font-family: monospace;">${{ number_format($fin['refund_billing_error_amount'] ?? 0, 2) }}</td>
                        <td>Cashier receipt reversal verified</td>
                    </tr>
                    <tr>
                        <td>Refunds: Returned Medications Credited</td>
                        <td style="text-align: center;">{{ $fin['refund_returned_meds_cases'] ?? 0 }}</td>
                        <td style="text-align: right; font-family: monospace;">${{ number_format($fin['refund_returned_meds_amount'] ?? 0, 2) }}</td>
                        <td>Inspected unopened blister packs restocked</td>
                    </tr>
                    <tr>
                        <td>Emergency Credit / Debt Issued (Dayn La Bixiyay)</td>
                        <td style="text-align: center; font-weight: bold; color: #C81D25;">{{ $fin['debt_taken_cases'] ?? 0 }}</td>
                        <td style="text-align: right; font-family: monospace; font-weight: bold; color: #C81D25;">${{ number_format($fin['debt_taken_amount'] ?? 0, 2) }}</td>
                        <td>Authorized emergency dispensing liability</td>
                    </tr>
                    <tr>
                        <td>Historical Debt Recovered (Dayn La Bixiyay / Dib Loo Helay)</td>
                        <td style="text-align: center; font-weight: bold; color: #10B981;">{{ $fin['debt_paid_cases'] ?? 0 }}</td>
                        <td style="text-align: right; font-family: monospace; font-weight: bold; color: #10B981;">${{ number_format($fin['debt_paid_amount'] ?? 0, 2) }}</td>
                        <td>Cash collections reconciled with finance</td>
                    </tr>
                    <tr class="total-row">
                        <td>NET CREDIT / DEBT EXPOSURE FOR SHIFT</td>
                        <td colspan="2" style="text-align: right; font-size: 9.5pt; font-family: monospace; color: {{ $netExp > 0 ? '#C81D25' : '#10B981' }};">
                            ${{ number_format($netExp, 2) }}
                        </td>
                        <td style="font-size: 7.5pt; color: #64748B;">Net change in hospital accounts receivable</td>
                    </tr>
                </tbody>
            </table>

            <!-- Pharmacy Section E: Formulary Inventory Alerts & Urgent Needs -->
            @php
                $secEInv = $report->form_data['section_e_inventory'] ?? [];
                $outOfStock = $secEInv['out_of_stock_drugs'] ?? [];
                $nearExpiry = $secEInv['near_expiry_drugs'] ?? [];
                $urgentNeeds = $secEInv['urgent_needs'] ?? [];
            @endphp
            @if(!empty($outOfStock) || !empty($nearExpiry) || !empty($urgentNeeds))
                <div class="section-banner">
                    <span>Section E — Formulary Inventory Alerts, Near-Expiry &amp; Urgent Needs</span>
                    <span>Diiwaanka Dawooyinka Go'an &amp; Baahida Degdegga ah</span>
                </div>
                <table class="booktabs-table">
                    <thead>
                        <tr>
                            <th style="width: 30%;">Inventory Alert Category</th>
                            <th>Logged Medications / Supply Items</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><strong style="color: #C81D25;">Out of Stock / NIL Medications ({{ count($outOfStock) }})</strong></td>
                            <td>
                                @if(!empty($outOfStock))
                                    @foreach($outOfStock as $d)
                                        <span class="pdf-pill pdf-pill-rose">{{ $d }}</span>
                                    @endforeach
                                @else
                                    <span style="color: #64748B;">None reported</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <td><strong style="color: #D97706;">Near Expiry (&lt;90 Days) ({{ count($nearExpiry) }})</strong></td>
                            <td>
                                @if(!empty($nearExpiry))
                                    @foreach($nearExpiry as $d)
                                        <span class="pdf-pill pdf-pill-amber">{{ $d }}</span>
                                    @endforeach
                                @else
                                    <span style="color: #64748B;">None logged</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <td><strong style="color: #124E78;">Urgent Logistics Needs ({{ count($urgentNeeds) }})</strong></td>
                            <td>
                                @if(!empty($urgentNeeds))
                                    @foreach($urgentNeeds as $n)
                                        <span class="pdf-pill pdf-pill-indigo">{{ $n }}</span>
                                    @endforeach
                                @else
                                    <span style="color: #64748B;">None logged</span>
                                @endif
                            </td>
                        </tr>
                    </tbody>
                </table>
            @endif

        @elseif($report->department === 'emergency')
            <!-- Emergency Section A: Triage Volume & Dispositions -->
            @php
                $secA = $report->form_data['section_a'] ?? [];
                $acuteCases = (int)($secA['emergency_cases_acute'] ?? 0);
                $opdInEr = (int)($secA['opd_cases_seen_in_er'] ?? 0);
                $followUp = (int)($secA['followup_cases'] ?? 0);
                $totalEr = (int)($secA['total_er_cases'] ?? ($acuteCases + $opdInEr + $followUp));
                $admittedIpd = (int)($secA['disposition_admitted_ipd'] ?? 0);
                $obsWard = (int)($secA['disposition_obs_ward'] ?? 0);
                $dischargedStable = (int)($secA['disposition_discharged_stable'] ?? 0);
                $referredOut = (int)($secA['disposition_referred_out'] ?? 0);
                $lama = (int)($secA['disposition_lama'] ?? 0);
                $erYield = $totalEr > 0 ? round(($admittedIpd / $totalEr) * 100, 1) : 0;
            @endphp
            <div class="section-banner">
                <span>Section A — Emergency Department Triage &amp; Clinical Throughput</span>
                <span>Gurmadka Degdegga ah (Total Cases: {{ $totalEr }})</span>
            </div>
            <table class="booktabs-table">
                <thead>
                    <tr>
                        <th>Emergency Triage Presentation Stream</th>
                        <th style="text-align: center; width: 90px;">Cases</th>
                        <th>Clinical Severity &amp; Intake Pathway</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>1. Acute Emergencies (Xaaladaha Degdegga ah ee Khatarta ah)</td>
                        <td style="text-align: center; font-weight: bold; color: #C81D25;">{{ number_format($acuteCases) }}</td>
                        <td>Trauma, acute cardiorespiratory crises, and shock states</td>
                    </tr>
                    <tr>
                        <td>2. Out-of-Hours OPD Cases Seen in E.R (Bukaan Guud ee Gurmadka)</td>
                        <td style="text-align: center; font-weight: bold;">{{ number_format($opdInEr) }}</td>
                        <td>Urgent ambulatory presentations outside clinic operating hours</td>
                    </tr>
                    <tr>
                        <td>3. Follow-Up &amp; Wound Care Cases (Bukaankii Hore ee Soo Laabtay)</td>
                        <td style="text-align: center; font-weight: bold;">{{ number_format($followUp) }}</td>
                        <td>Post-injury wound dressings, suture removals, and injections</td>
                    </tr>
                    <tr class="total-row">
                        <td>TOTAL EMERGENCY DEPARTMENT THROUGHPUT</td>
                        <td style="text-align: center; font-size: 9.5pt; color: #124E78;">{{ number_format($totalEr) }}</td>
                        <td>Total patients triaged and stabilized in Emergency Unit</td>
                    </tr>
                </tbody>
            </table>

            <!-- Emergency Dispositions -->
            <div class="section-banner">
                <span>Emergency Disposition &amp; Inpatient Admission Yield</span>
                <span>Go'aannada Bukaanka Gurmadka</span>
            </div>
            <table class="booktabs-table">
                <thead>
                    <tr>
                        <th>Clinical Disposition Destination</th>
                        <th style="text-align: center; width: 90px;">Patients</th>
                        <th>Clinical Yield &amp; Continuity</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Direct Inpatient Ward Admissions (IPD Transfer)</td>
                        <td style="text-align: center; font-weight: bold; color: #124E78;">{{ number_format($admittedIpd) }}</td>
                        <td>Admission Yield: <strong>{{ $erYield }}%</strong> (Direct hospital bed conversions)</td>
                    </tr>
                    <tr>
                        <td>Observation Ward Monitoring (Obs Ward &lt; 24h)</td>
                        <td style="text-align: center;">{{ number_format($obsWard) }}</td>
                        <td>Short-stay stabilization and diagnostic observation</td>
                    </tr>
                    <tr>
                        <td>Discharged Home in Stable Condition</td>
                        <td style="text-align: center; font-weight: bold; color: #10B981;">{{ number_format($dischargedStable) }}</td>
                        <td>Treated and released with emergency discharge medications</td>
                    </tr>
                    <tr>
                        <td>Referred Out to Tertiary Centers</td>
                        <td style="text-align: center;">{{ number_format($referredOut) }}</td>
                        <td>Inter-hospital emergency transfers with ambulance transport</td>
                    </tr>
                    <tr>
                        <td>Left Against Medical Advice (LAMA)</td>
                        <td style="text-align: center; font-weight: bold; color: #C81D25;">{{ number_format($lama) }}</td>
                        <td>Documented refusal of care; signed legal waiver retained</td>
                    </tr>
                </tbody>
            </table>

            <!-- Emergency Section B & E: Demographics & Mortality -->
            @php
                $secB = $report->form_data['section_b_demographics'] ?? [];
                $secE = $report->form_data['section_e_mortality'] ?? [];
                $diedInEr = (int)($secE['died_in_er_count'] ?? 0);
                $doa = (int)($secE['doa_count'] ?? 0);
                $erMortalityRate = $totalEr > 0 ? round(($diedInEr / $totalEr) * 100, 2) : 0;
            @endphp
            <div class="section-banner">
                <span>Section B &amp; E — Demographics, Triage Classifications &amp; Mortality Audit</span>
                <span>Bukaanka &amp; Dhimashada</span>
            </div>
            <table class="booktabs-table">
                <thead>
                    <tr>
                        <th>Metric Classification</th>
                        <th style="text-align: center; width: 110px;">Recorded Value</th>
                        <th>Clinical Benchmark &amp; Registry Standard</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Patient Demographics (Gender)</td>
                        <td style="text-align: center; font-weight: bold;">{{ $secB['male_count'] ?? 0 }} M / {{ $secB['female_count'] ?? 0 }} F</td>
                        <td>Gender balance across acute presentations</td>
                    </tr>
                    <tr>
                        <td>Pediatric Patients (&lt; 5 Years Old)</td>
                        <td style="text-align: center; font-weight: bold;">{{ $secB['under_5'] ?? 0 }}</td>
                        <td>Pediatric emergency resuscitation protocol</td>
                    </tr>
                    <tr>
                        <td>Pediatric / Adolescent Patients (5 - 17 Years)</td>
                        <td style="text-align: center; font-weight: bold;">{{ $secB['age_5_17'] ?? 0 }}</td>
                        <td>School-age injury, trauma &amp; acute presentations</td>
                    </tr>
                    <tr>
                        <td>Adult Patients (18 - 59 Years)</td>
                        <td style="text-align: center;">{{ $secB['age_18_59'] ?? 0 }}</td>
                        <td>Productive age bracket medical &amp; trauma load</td>
                    </tr>
                    <tr>
                        <td>Geriatric Patients (60+ Years)</td>
                        <td style="text-align: center;">{{ $secB['age_60_plus'] ?? 0 }}</td>
                        <td>Chronic disease decompensations &amp; stroke presentations</td>
                    </tr>
                    <tr>
                        <td>Died in E.R (True In-ER Resuscitation Mortality)</td>
                        <td style="text-align: center; font-weight: bold; color: {{ $diedInEr > 0 ? '#C81D25' : '#0F172A' }};">
                            {{ $diedInEr }}
                        </td>
                        <td>True In-ER Mortality: <strong>{{ $erMortalityRate }}%</strong> (Clinical safety benchmark &lt; 2.5%)</td>
                    </tr>
                    <tr>
                        <td>Brought Dead / Dead on Arrival (DOA)</td>
                        <td style="text-align: center; font-weight: bold;">{{ $doa }}</td>
                        <td>Deceased prior to hospital arrival; forensic documentation completed</td>
                    </tr>
                </tbody>
            </table>

        @elseif($report->department === 'inpatient')
            <!-- Inpatient Section A: Daily Bed Census Reconciliation -->
            @php
                $secA = $report->form_data['section_a_census'] ?? [];
                $prevA = (int)($secA['previous_admissions_a'] ?? 0);
                $newFromEr = (int)($secA['newly_admitted_from_er'] ?? 0);
                $newFromOpd = (int)($secA['newly_admitted_from_opd'] ?? 0);
                $newB = (int)($secA['newly_admitted_b'] ?? ($newFromEr + $newFromOpd));
                $recC1 = (int)($secA['discharged_recovered_c1'] ?? 0);
                $damaC2 = (int)($secA['discharged_dama_c2'] ?? 0);
                $totC = (int)($secA['total_discharged_c'] ?? ($recC1 + $damaC2));
                $refD = (int)($secA['referred_out_d'] ?? 0);
                $deathE = (int)($secA['deaths_today_e'] ?? 0);
                $currF = (int)($secA['current_admissions_f'] ?? ($prevA + $newB - $totC - $refD - $deathE));
                $formulaPass = (($prevA + $newB - $totC - $refD - $deathE) === $currF);
                $activeBeds = max(1, (int) ($report->form_data['header']['total_active_beds'] ?? ($hospital->extra_metadata['active_beds_capacity'] ?? 60)));
                $bor = $activeBeds > 0 ? round(($currF / $activeBeds) * 100, 1) : 0;
                $auditChecks = $secA['audit_checks'] ?? [];
                $chkPrevHandover = filter_var($auditChecks['previous_handover_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $chkAdmissionsSlips = filter_var($auditChecks['admissions_slips_crosschecked'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $chkDischargeSigned = filter_var($auditChecks['discharge_summaries_signed'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $chkMortalityLogged = filter_var($auditChecks['mortality_certificates_logged'] ?? false, FILTER_VALIDATE_BOOLEAN);
            @endphp
            <div class="section-banner">
                <span>Section A — Self-Balancing Daily Bed Census Reconciliation</span>
                <span>7:30 AM Shift Handover &bull; [A] + [B] - [C] - [E] = [F] (BOR: {{ $bor }}%)</span>
            </div>
            <table class="booktabs-table">
                <thead>
                    <tr>
                        <th style="width: 45px;">Step</th>
                        <th>Census Reconciliation Metric Description</th>
                        <th style="text-align: center; width: 80px;">Count</th>
                        <th>Audit Source &amp; Cross-Check</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td style="font-weight: bold; font-family: monospace;">[A]</td>
                        <td>Previous Admissions (7:30 AM Handover Starting Census)</td>
                        <td style="text-align: center; font-weight: bold;">{{ $prevA }}</td>
                        <td>
                            @if($chkPrevHandover)
                                <strong style="color: #047857;">&check; Confirmed:</strong> Verified from yesterday's 7:30 AM handover register
                            @else
                                <span style="color: #C81D25; font-weight: bold;">&cross; Not Confirmed by Staff</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="font-weight: bold; font-family: monospace; color: #10B981;">[+B]</td>
                        <td>Newly Admitted Today (ER: {{ $newFromEr }} + OPD: {{ $newFromOpd }})</td>
                        <td style="text-align: center; font-weight: bold; color: #10B981;">{{ $newB }}</td>
                        <td>
                            @if($chkAdmissionsSlips)
                                <strong style="color: #047857;">&check; Confirmed:</strong> Cross-checked against Emergency &amp; OPD admission slips
                            @else
                                <span style="color: #C81D25; font-weight: bold;">&cross; Not Confirmed by Staff</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="font-weight: bold; font-family: monospace; color: #124E78;">[-C]</td>
                        <td>Total Discharged (Recovered: {{ $recC1 }} + DAMA [Discharged Against Medical Advice]: {{ $damaC2 }})</td>
                        <td style="text-align: center; font-weight: bold; color: #124E78;">{{ $totC }}</td>
                        <td>
                            @if($chkDischargeSigned)
                                <strong style="color: #047857;">&check; Confirmed:</strong> Physician discharge summaries signed &amp; verified
                            @else
                                <span style="color: #C81D25; font-weight: bold;">&cross; Not Confirmed by Staff</span>
                            @endif
                        </td>
                    </tr>
                    @if($refD > 0)
                        <tr>
                            <td style="font-weight: bold; font-family: monospace; color: #C81D25;">[-D]</td>
                            <td>Referred Out (Legacy Record)</td>
                            <td style="text-align: center;">{{ $refD }}</td>
                            <td>Historical transfer documentation filed</td>
                        </tr>
                    @endif
                    <tr>
                        <td style="font-weight: bold; font-family: monospace; color: #C81D25;">[-E]</td>
                        <td>Inpatient Mortality (Ward Deaths)</td>
                        <td style="text-align: center; font-weight: bold; color: {{ $deathE > 0 ? '#C81D25' : '#0F172A' }};">{{ $deathE }}</td>
                        <td>
                            @if($chkMortalityLogged)
                                <strong style="color: #047857;">&check; Confirmed:</strong> Clinical death certificates completed &amp; logged
                            @else
                                <span style="color: #C81D25; font-weight: bold;">&cross; Not Confirmed by Staff</span>
                            @endif
                        </td>
                    </tr>
                    <tr class="total-row">
                        <td style="font-weight: bold; font-family: monospace; font-size: 9pt;">[=F]</td>
                        <td>CURRENT ADMISSIONS (7:30 AM SHIFT HANDOVER CENSUS)</td>
                        <td style="text-align: center; font-size: 9.5pt; color: #124E78;">{{ $currF }}</td>
                        <td>
                            @if($formulaPass)
                                <strong style="color: #10B981;">&check; Strict Formula Balance: PASSED</strong>
                            @else
                                <strong style="color: #C81D25;">&cross; Balance Discrepancy Flagged</strong>
                            @endif
                            &bull; BOR: <strong>{{ $bor }}%</strong> across {{ $activeBeds }} active beds
                        </td>
                    </tr>
                </tbody>
            </table>

            <!-- Inpatient Section B & C: Maternity, Labor, Newborn & OT Register -->
            @php
                $secBFlow = $report->form_data['section_b_flow'] ?? [];
                $secMat = $report->form_data['section_c_maternity'] ?? ($report->form_data['section_c_deliveries'] ?? []);
                $normalDeliv = (int) ($secMat['nvd_normal_delivery'] ?? ($secMat['normal_deliveries'] ?? 0));
                $cSections = (int) ($secMat['c_section_delivery'] ?? ($secMat['c_section_deliveries'] ?? 0));
                $genSurg = (int) ($secMat['general_surgery'] ?? 0);
                $ophthSurg = (int) ($secMat['ophthalmology_surgery'] ?? 0);
                $orthoSurg = (int) ($secMat['orthopedic_surgery'] ?? 0);
                $gynOp = (int) ($secMat['gynecology_operation'] ?? 0);
                $nbMale = (int) ($secMat['newborn_male'] ?? ($secMat['live_births_male'] ?? 0));
                $nbFemale = (int) ($secMat['newborn_female'] ?? ($secMat['live_births_female'] ?? 0));
                $nicuAdm = (int) ($secMat['nicu_admissions'] ?? ($secMat['neonatal_icu_admissions'] ?? 0));
                $totDeliv = $normalDeliv + $cSections;
                $totOt = $cSections + $genSurg + $ophthSurg + $orthoSurg + $gynOp;
                $totBirthsNicu = $nbMale + $nbFemale + $nicuAdm;
                $totMatAndOt = $normalDeliv + $totOt + $totBirthsNicu;
                $csRate = $totDeliv > 0 ? round(($cSections / $totDeliv) * 100, 1) : 0;
            @endphp
            <div class="section-banner">
                <span>Section B &amp; C — Maternity, Surgical Deliveries &amp; Ward Distribution (&amp; OT Register)</span>
                <span>Sum Total: {{ $totMatAndOt }} (Deliveries: {{ $totDeliv }} &bull; OT: {{ $totOt }} &bull; Births &amp; NICU: {{ $totBirthsNicu }})</span>
            </div>
            <table class="booktabs-table">
                <thead>
                    <tr>
                        <th>Maternity / Newborn / Operating Theatre (OT) Parameter</th>
                        <th style="text-align: center; width: 100px;">Recorded Count</th>
                        <th>Clinical &amp; Cross-Department Notes</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Normal Delivery (NVD)</td>
                        <td style="text-align: center; font-weight: bold;">{{ $normalDeliv }}</td>
                        <td>Labor ward normal deliveries</td>
                    </tr>
                    <tr>
                        <td>Cesarean Section Delivery (C-Section)</td>
                        <td style="text-align: center; font-weight: bold; color: #124E78;">{{ $cSections }}</td>
                        <td>Obstetric OT surgical deliveries (C-Section Rate: {{ $csRate }}%)</td>
                    </tr>
                    <tr>
                        <td>General Surgery (OT)</td>
                        <td style="text-align: center; font-weight: bold;">{{ $genSurg }}</td>
                        <td>Operating theatre general surgical procedures</td>
                    </tr>
                    <tr>
                        <td>Ophthalmology Surgery (OT)</td>
                        <td style="text-align: center; font-weight: bold;">{{ $ophthSurg }}</td>
                        <td>Operating theatre ophthalmic surgical procedures</td>
                    </tr>
                    <tr>
                        <td>Orthopedic Surgery (OT)</td>
                        <td style="text-align: center; font-weight: bold;">{{ $orthoSurg }}</td>
                        <td>Operating theatre orthopedic surgical procedures</td>
                    </tr>
                    <tr>
                        <td>Gynecology Operation (OT)</td>
                        <td style="text-align: center; font-weight: bold;">{{ $gynOp }}</td>
                        <td>Operating theatre gynecological procedures</td>
                    </tr>
                    <tr>
                        <td>Newborn Live Births (Male / Female) &amp; NICU</td>
                        <td style="text-align: center; font-weight: bold;">{{ $nbMale + $nbFemale }} ({{ $nbMale }}M / {{ $nbFemale }}F)</td>
                        <td>NICU Admissions: <strong>{{ $nicuAdm }}</strong></td>
                    </tr>
                    <tr class="total-row">
                        <td>TOTAL MATERNITY DELIVERIES &amp; OT SURGERIES</td>
                        <td style="text-align: center; color: #124E78;">{{ $totMatAndOt }}</td>
                        <td>Always reported (0 when no procedures occurred) &bull; E.R Transfers: {{ $newFromEr }} &bull; OPD Admissions: {{ $newFromOpd }}</td>
                    </tr>
                </tbody>
            </table>

            <!-- Inpatient Section D: IPD NIL / Out-of-Stock Items -->
            @php
                $ipdNilItems = array_values(array_filter(
                    is_array($report->form_data['section_d_nil_items']['items'] ?? null) ? $report->form_data['section_d_nil_items']['items'] : [],
                    fn ($row): bool => is_array($row) && trim((string) ($row['item'] ?? ($row['item_name'] ?? ''))) !== ''
                ));
            @endphp
            <div class="section-banner">
                <span>Section D — IPD NIL / Out-of-Stock Items Register</span>
                <span>{{ count($ipdNilItems) }} Item(s) Reported</span>
            </div>
            <table class="booktabs-table">
                <thead>
                    <tr>
                        <th style="width: 35px;">#</th>
                        <th>Item Description</th>
                        <th style="width: 90px;">Unit</th>
                        <th style="text-align: center; width: 85px;">Qty Needed</th>
                        <th>Operational Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($ipdNilItems as $nIdx => $nilRow)
                        <tr>
                            <td style="font-family: monospace; font-weight: bold;">{{ $nIdx + 1 }}</td>
                            <td style="font-weight: bold; color: #0F172A;">{{ $nilRow['item'] ?? ($nilRow['item_name'] ?? '') }}</td>
                            <td style="font-family: monospace;">{{ $nilRow['unit'] ?? 'Pcs' }}</td>
                            <td style="text-align: center; font-family: monospace; font-weight: bold; color: #C81D25;">{{ (int) ($nilRow['qty'] ?? ($nilRow['quantity'] ?? 0)) }}</td>
                            <td>Pending store / procurement replenishment</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" style="text-align: center; color: #047857; font-weight: bold;">
                                &check; Zero NIL / Stock-Out Items Reported for IPD
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            <!-- Inpatient Section D: Mortality Registry -->
            @php
                $mortalityList = $report->form_data['section_d_mortality']['mortality_cases'] ?? [];
            @endphp
            @if(!empty($mortalityList))
                <div class="section-banner">
                    <span>Section D — Inpatient Mortality Registry</span>
                    <span>Diiwaanka Dhimashada Bukaan Jiifka</span>
                </div>
                <table class="booktabs-table">
                    <thead>
                        <tr>
                            <th>Patient MRN</th>
                            <th>Ward / Bed</th>
                            <th style="text-align: center;">Time of Death</th>
                            <th>Primary Cause of Death</th>
                            <th>Attending Physician</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($mortalityList as $m)
                            <tr>
                                <td style="font-family: monospace; font-weight: bold;">{{ $m['patient_mrn'] ?? '—' }}</td>
                                <td>{{ $m['ward'] ?? 'General Ward' }}</td>
                                <td style="text-align: center; font-family: monospace;">{{ $m['time_of_death'] ?? '—' }}</td>
                                <td style="color: #C81D25; font-weight: bold;">{{ $m['cause_of_death'] ?? '—' }}</td>
                                <td>{{ $m['attending_doctor'] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

        @elseif($report->department === 'laboratory')
            <!-- Laboratory Section A: Diagnostic Volume by Source -->
            @php
                $secA = $report->form_data['section_a_volume'] ?? [];
                $totLabPts = (int)($secA['total_patients'] ?? 0);
                $totLabTests = (int)($secA['total_tests'] ?? 0);
                $intensity = $totLabPts > 0 ? round($totLabTests / $totLabPts, 2) : 0;
            @endphp
            <div class="section-banner">
                <span>Section A — Laboratory Diagnostic Volume by Source</span>
                <span>Wadarta Baaritaannada (Intensity: {{ $intensity }}x tests/pt)</span>
            </div>
            <table class="booktabs-table">
                <thead>
                    <tr>
                        <th>Patient Stream / Referring Source</th>
                        <th style="text-align: center; width: 90px;">Patients</th>
                        <th style="text-align: center; width: 90px;">Tests Run</th>
                        <th>Clinical Ratio / Performance Notes</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>1. Internal OPD Outpatient Clinics</td>
                        <td style="text-align: center; font-weight: bold;">{{ $secA['opd_patients'] ?? 0 }}</td>
                        <td style="text-align: center; font-weight: bold;">{{ $secA['opd_tests'] ?? 0 }}</td>
                        <td>Routine outpatient diagnostic profiles</td>
                    </tr>
                    <tr>
                        <td>2. Internal Emergency (E.R) STAT Orders</td>
                        <td style="text-align: center; font-weight: bold; color: #C81D25;">{{ $secA['er_patients'] ?? 0 }}</td>
                        <td style="text-align: center; font-weight: bold; color: #C81D25;">{{ $secA['er_tests'] ?? 0 }}</td>
                        <td>STAT acute care resuscitation panels</td>
                    </tr>
                    <tr>
                        <td>3. Internal Inpatient Wards (IPD Monitoring)</td>
                        <td style="text-align: center; font-weight: bold;">{{ $secA['ipd_patients'] ?? 0 }}</td>
                        <td style="text-align: center; font-weight: bold;">{{ $secA['ipd_tests'] ?? 0 }}</td>
                        <td>Daily inpatient therapeutic monitoring &amp; rounds</td>
                    </tr>
                    <tr>
                        <td>4. Outside Walk-Ins &amp; B2B Partner Clinics</td>
                        <td style="text-align: center; font-weight: bold;">{{ $secA['outside_patients'] ?? 0 }}</td>
                        <td style="text-align: center; font-weight: bold;">{{ $secA['outside_tests'] ?? 0 }}</td>
                        <td>Walk-ins: {{ $secA['outside_walkin_pts'] ?? 0 }} &bull; B2B Partners: {{ $secA['outside_partner_pts'] ?? 0 }}</td>
                    </tr>
                    <tr class="total-row">
                        <td>TOTAL LABORATORY VOLUME</td>
                        <td style="text-align: center; font-size: 9.5pt; color: #124E78;">{{ number_format($totLabPts) }}</td>
                        <td style="text-align: center; font-size: 9.5pt; color: #124E78;">{{ number_format($totLabTests) }}</td>
                        <td>Diagnostic Intensity: <strong>{{ $intensity }}x</strong> tests per patient</td>
                    </tr>
                </tbody>
            </table>

            <!-- Laboratory Section B: B2B External Healthcare Referral Partners -->
            @php
                $secBPartners = $report->form_data['section_b_partners'] ?? [];
            @endphp
            @if(!empty($secBPartners))
                <div class="section-banner">
                    <span>Section B — External Healthcare B2B Referral Partners Registry</span>
                    <span>Xarumaha Caafimaadka ee Bukaanka Soo Diray</span>
                </div>
                <table class="booktabs-table">
                    <thead>
                        <tr>
                            <th>Partner Hospital / Clinic Facility</th>
                            <th style="text-align: center; width: 90px;">Patients Referred</th>
                            <th style="text-align: center; width: 90px;">Tests Performed</th>
                            <th>Contact / Operational Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($secBPartners as $bp)
                            <tr>
                                <td><strong>{{ $bp['partner'] ?? ($bp['partner_name'] ?? 'Partner Clinic') }}</strong></td>
                                <td style="text-align: center; font-weight: bold;">{{ $bp['patients'] ?? 0 }}</td>
                                <td style="text-align: center; font-weight: bold; color: #124E78;">{{ $bp['tests'] ?? 0 }}</td>
                                <td>{{ $bp['phone'] ?? 'External clinical outreach' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <!-- Laboratory Section C: 13 Clinical Benches, Quality & Ordered Tests -->
            @php
                $secC = $report->form_data['section_c_benches_and_quality'] ?? [];
                $benches = [
                    ['name' => '1. Hematology & CBC (Dhiigga)', 'count' => (int)($secC['hematology'] ?? ($secC['haematology'] ?? 0))],
                    ['name' => '2. Clinical Biochemistry (Kiimikada)', 'count' => (int)($secC['biochemistry'] ?? 0)],
                    ['name' => '3. Serology & Immunology (Difaaca Jirka)', 'count' => (int)($secC['serology_immunology'] ?? ($secC['serology'] ?? 0))],
                    ['name' => '4. Microbiology & Parasitology (Jeermiska)', 'count' => (int)($secC['microbiology_parasitology'] ?? 0)],
                    ['name' => '5. Hormones & Special Tests (Qanjirada)', 'count' => (int)($secC['hormones_special'] ?? ($secC['hormones'] ?? 0))],
                    ['name' => '6. Blood Bank & Transfusion (Keydka Dhiigga)', 'count' => (int)($secC['blood_bank'] ?? 0)],
                    ['name' => '7. Urinalysis & Microscopy (Kaadida)', 'count' => (int)($secC['urine'] ?? 0)],
                    ['name' => '8. Stool & Occult Blood (Saxarada)', 'count' => (int)($secC['stool'] ?? 0)],
                    ['name' => '9. Quantitative Chemistry', 'count' => (int)($secC['quantitative_test'] ?? 0)],
                    ['name' => '10. Coagulation Profile (Xinjirowga)', 'count' => (int)($secC['coagulation_profile'] ?? 0)],
                    ['name' => '11. Semen Analysis & Fertility', 'count' => (int)($secC['semen_analysis'] ?? 0)],
                    ['name' => '12. TB & Acid-Fast Bacilli (Qaaxada)', 'count' => (int)($secC['tb_analysis'] ?? 0)],
                    ['name' => '13. Body Fluids & Cytology (Dheecaannada)', 'count' => (int)($secC['body_fluids'] ?? 0)],
                ];
                $activeOrderedTests = array_filter($secC['all_tests'] ?? ($secC['tests'] ?? []), fn($t) => ((int)($t['count'] ?? 0)) > 0);
            @endphp
            <div class="section-banner">
                <span>Section C — Clinical Bench Breakdown &amp; Quality Indicators</span>
                <span>Qeybaha Shaybaarka (13 Benches)</span>
            </div>
            <table class="booktabs-table">
                <thead>
                    <tr>
                        <th>Diagnostic Bench Specialty</th>
                        <th style="text-align: center; width: 80px;">Tests Run</th>
                        <th>Diagnostic Bench Specialty</th>
                        <th style="text-align: center; width: 80px;">Tests Run</th>
                    </tr>
                </thead>
                <tbody>
                    @for($i = 0; $i < count($benches); $i += 2)
                        <tr>
                            <td>{{ $benches[$i]['name'] }}</td>
                            <td style="text-align: center; font-weight: bold; color: {{ $benches[$i]['count'] > 0 ? '#124E78' : '#64748B' }};">
                                {{ $benches[$i]['count'] }}
                            </td>
                            @if(isset($benches[$i+1]))
                                <td>{{ $benches[$i+1]['name'] }}</td>
                                <td style="text-align: center; font-weight: bold; color: {{ $benches[$i+1]['count'] > 0 ? '#124E78' : '#64748B' }};">
                                    {{ $benches[$i+1]['count'] }}
                                </td>
                            @else
                                <td>—</td>
                                <td style="text-align: center;">—</td>
                            @endif
                        </tr>
                    @endfor
                    <tr class="total-row">
                        <td>Sample Rejections (Muunadaha La Diiday):</td>
                        <td style="text-align: center; color: #C81D25;">{{ $secC['sample_rejections'] ?? 0 }}</td>
                        <td>Delayed Turnaround (TAT) &bull; Critical Values Reported:</td>
                        <td style="text-align: center; color: #124E78;">{{ $secC['delayed_tests_tat'] ?? 0 }} del &bull; {{ $secC['critical_values_reported'] ?? 0 }} crit</td>
                    </tr>
                </tbody>
            </table>

            @if(!empty($activeOrderedTests))
                <div class="section-banner">
                    <span>Section C.2 — Detailed Active Specific Tests Examined</span>
                    <span>Faahfaahinta Baaritaannada La Qabtay ({{ count($activeOrderedTests) }} Tests)</span>
                </div>
                <table class="booktabs-table">
                    <thead>
                        <tr>
                            <th>Specific Test Examination Name</th>
                            <th>Clinical Bench / Laboratory Specialty</th>
                            <th style="text-align: center; width: 100px;">Tests Performed</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($activeOrderedTests as $t)
                            <tr>
                                <td><strong>{{ $t['test_name'] ?? ($t['name'] ?? 'Test') }}</strong></td>
                                <td>{{ $t['lab_type_name'] ?? ($t['lab_type'] ?? 'General') }}</td>
                                <td style="text-align: center; font-weight: bold; color: #124E78;">{{ $t['count'] ?? 0 }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <!-- Laboratory Section D: NIL / Out of Stock Diagnostic Reagents -->
            @php
                $nilItems = $report->form_data['section_d_nil_items']['items'] ?? [];
            @endphp
            @if(!empty($nilItems))
                <div class="section-banner">
                    <span>Section D — Out of Stock / NIL Diagnostic Reagents</span>
                    <span>Diiwaanka Qalabka &amp; Reagents-ka Go'ay</span>
                </div>
                <table class="booktabs-table">
                    <thead>
                        <tr>
                            <th>Reagent / Consumable Name</th>
                            <th>Bench Section</th>
                            <th>Stockout Reason</th>
                            <th style="text-align: center;">Expected Restock Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($nilItems as $nil)
                            <tr>
                                <td style="font-weight: bold; color: #C81D25;">{{ $nil['item_name'] ?? '—' }}</td>
                                <td>{{ $nil['bench'] ?? '—' }}</td>
                                <td>{{ $nil['reason'] ?? 'Supply chain delay' }}</td>
                                <td style="text-align: center; font-family: monospace;">{{ $nil['expected_restock'] ?? 'Pending Order' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <!-- Laboratory Section E: Incomplete, Equipment & Shift Handover -->
            @php
                $secE = $report->form_data['section_e_lab_operations'] ?? [];
            @endphp
            @if(!empty($secE['incomplete_tests']))
                <div class="section-banner">
                    <span>Section E.1 — Incomplete &amp; Delayed Tests Logbook</span>
                    <span>Baaritaannada Qabyada ah</span>
                </div>
                <table class="booktabs-table">
                    <thead>
                        <tr>
                            <th>Sample ID</th>
                            <th>Patient Details</th>
                            <th>Test Parameter</th>
                            <th>Bench</th>
                            <th>Delay Reason</th>
                            <th style="text-align: center;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($secE['incomplete_tests'] as $inc)
                            <tr>
                                <td style="font-family: monospace; font-weight: bold;">{{ $inc['sample_id'] ?? '—' }}</td>
                                <td>{{ $inc['patient_name'] ?? '—' }} (MRN: {{ $inc['patient_id'] ?? '—' }})</td>
                                <td><strong>{{ $inc['test_name'] ?? '—' }}</strong></td>
                                <td>{{ $inc['bench'] ?? '—' }}</td>
                                <td>{{ $inc['reason'] ?? '—' }}</td>
                                <td style="text-align: center; font-weight: bold;">{{ $inc['status'] ?? 'Pending' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            @if(!empty($secE['equipment_troubleshooting']))
                <div class="section-banner">
                    <span>Section E.2 — Equipment Incidents &amp; Troubleshooting</span>
                    <span>Ciladaha Qalabka</span>
                </div>
                <table class="booktabs-table">
                    <thead>
                        <tr>
                            <th>Analyzer Instrument</th>
                            <th>Fault Description</th>
                            <th>Corrective Action Taken</th>
                            <th style="text-align: center;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($secE['equipment_troubleshooting'] as $eq)
                            <tr>
                                <td><strong>{{ $eq['equipment_name'] ?? '—' }}</strong></td>
                                <td>{{ $eq['issue_description'] ?? '—' }}</td>
                                <td>{{ $eq['troubleshooting_action'] ?? '—' }}</td>
                                <td style="text-align: center; font-weight: bold;">{{ $eq['status'] ?? 'Resolved' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            @php
                $handover = $secE['shift_handover'] ?? [];
            @endphp
            @if(!empty($handover['shift_notes']) || !empty($handover['incoming_staff']) || !empty($handover['manager_notes']))
                <div class="section-banner">
                    <span>Section E.3 — Laboratory Shift Handover &amp; Operational Notes</span>
                    <span>Wareejinta Qaybta Shaybaarka (Urgency: {{ strtoupper($handover['urgency_level'] ?? 'ROUTINE') }})</span>
                </div>
                <table class="booktabs-table">
                    <thead>
                        <tr>
                            <th style="width: 28%;">Handover Parameter</th>
                            <th>Operational Log Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        @if(!empty($handover['shift_notes']))
                            <tr>
                                <td><strong>Outgoing Shift Handover Notes:</strong></td>
                                <td>{{ $handover['shift_notes'] }}</td>
                            </tr>
                        @endif
                        @if(!empty($handover['incoming_staff']))
                            <tr>
                                <td><strong>Incoming Relief Staff:</strong></td>
                                <td>{{ $handover['incoming_staff'] }}</td>
                            </tr>
                        @endif
                        @if(!empty($handover['manager_notes']))
                            <tr>
                                <td><strong>Laboratory Manager / Supervisor Notes:</strong></td>
                                <td>{{ $handover['manager_notes'] }}</td>
                            </tr>
                        @endif
                        @if(!empty($handover['urgency_level']))
                            <tr>
                                <td><strong>Operational Alert Status:</strong></td>
                                <td>
                                    <span style="font-weight: bold; color: {{ ($handover['urgency_level'] ?? '') === 'critical' ? '#C81D25' : '#124E78' }};">
                                        {{ strtoupper($handover['urgency_level']) }}
                                    </span>
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            @endif

            <!-- Laboratory Section G: Supplies Received Log (Section F QC is a Separate Standalone Report) -->
            @php
                $secG = $report->form_data['section_g_inventory_supplies']['received_items'] ?? [];
            @endphp
            @if(!empty($secG))
                <div class="section-banner">
                    <span>Section G — Laboratory Inventory &amp; Supplies Received Log</span>
                    <span>Alaabta La Helay</span>
                </div>
                <table class="booktabs-table">
                    <thead>
                        <tr>
                            <th>Item Name &amp; Brand</th>
                            <th>Category</th>
                            <th style="text-align: center;">Quantity</th>
                            <th style="text-align: center;">Lot # &amp; Expiry</th>
                            <th>Supplier / Invoice</th>
                            <th style="text-align: center;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($secG as $inv)
                            <tr>
                                <td>
                                    <strong>{{ $inv['item_name'] ?? '—' }}</strong>
                                    @if(!empty($inv['brand']))
                                        <span style="display: block; font-size: 7pt; color: #64748B;">{{ $inv['brand'] }}</span>
                                    @endif
                                </td>
                                <td>{{ $inv['category'] ?? 'Reagent' }}</td>
                                <td style="text-align: center; font-weight: bold;">{{ $inv['quantity'] ?? 0 }} {{ $inv['unit'] ?? 'Unit' }}</td>
                                <td style="text-align: center; font-family: monospace; font-size: 7.5pt;">
                                    {{ $inv['lot_number'] ?? '—' }}
                                    @if(!empty($inv['expiry_date']))
                                        <span style="display: block; color: #C81D25;">Exp: {{ $inv['expiry_date'] }}</span>
                                    @endif
                                </td>
                                <td>
                                    {{ $inv['supplier_name'] ?? '—' }}
                                    @if(!empty($inv['supplier_representative']) || !empty($inv['invoice_po_ref']))
                                        <span style="display: block; font-size: 7pt; color: #64748B;">
                                            {{ $inv['supplier_representative'] ?? '' }}
                                            @if(!empty($inv['invoice_po_ref'])) ({{ $inv['invoice_po_ref'] }}) @endif
                                        </span>
                                    @endif
                                </td>
                                <td style="text-align: center; font-weight: bold;">{{ $inv['acceptance_status'] ?? 'Accepted & Stocked' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

        @else
            {{-- Default / Fallback Department --}}
            <div class="section-banner">
                <span>Summary Clinical Operations Data</span>
                <span>{{ $report->form_code }}</span>
            </div>
            <table class="booktabs-table">
                <thead>
                    <tr>
                        <th>Metric Parameter</th>
                        <th style="text-align: center;">Recorded Value</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($report->summary_metrics ?? [] as $mKey => $mVal)
                        <tr>
                            <td>{{ ucwords(str_replace('_', ' ', $mKey)) }}</td>
                            <td style="text-align: center; font-weight: bold;">{{ is_array($mVal) ? json_encode($mVal) : $mVal }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <!-- Signatures & Governance Stamps -->
        <div class="signature-block">
            <div>
                <p><strong>Department Supervisor / Shift Lead:</strong></p>
                <p style="margin-top: 14px; font-weight: bold; font-size: 9pt;">{{ $report->lead_staff_name }}</p>
                <p style="color: #64748B; margin-top: 4px;">Signature: __________________________</p>
            </div>
            <div style="text-align: right;">
                <p><strong>Hospital Analytics Directorate:</strong></p>
                <div style="margin-top: 6px;">
                    <span class="stamp-box">AUDITED &amp; APPROVED</span>
                </div>
                <p style="color: #64748B; margin-top: 6px;">Date: {{ $report->audited_at ? $report->audited_at->toDateString() : date('Y-m-d') }}</p>
            </div>
        </div>

    </div>

</body>
</html>
