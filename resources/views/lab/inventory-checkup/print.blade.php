<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $checkup->report_code }} — Weekly Lab Inventory Checkup ({{ $checkup->checkup_date->toDateString() }})</title>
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
        }
        .hospital-header {
            width: 100%;
            border-bottom: 2px solid #0F172A;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            background: #F8FAFC;
            border: 1px solid #CBD5E1;
            font-size: 8pt;
            margin-bottom: 12px;
        }
        .meta-table td {
            padding: 5px 8px;
            border: 1px solid #E2E8F0;
        }
        .section-banner {
            background: #124E78;
            color: #FFFFFF;
            padding: 5px 10px;
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            margin: 10px 0 6px 0;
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
        .badge-danger { background: #FEE2E2; color: #991B1B; padding: 1px 5px; border-radius: 3px; font-weight: bold; font-size: 7pt; }
        .badge-warn { background: #FEF3C7; color: #92400E; padding: 1px 5px; border-radius: 3px; font-weight: bold; font-size: 7pt; }
        .badge-ok { background: #DCFCE7; color: #166534; padding: 1px 5px; border-radius: 3px; font-weight: bold; font-size: 7pt; }
        @media print {
            body { background: #FFFFFF; }
            .no-print { display: none !important; }
            .a4-container { margin: 0; padding: 8mm; width: auto; }
        }
    </style>
</head>
<body>
@if(empty($isPdfExport))
    <div class="no-print">
        <table style="width:100%; border-collapse:collapse;">
            <tr>
                <td><strong>{{ $checkup->report_code }}</strong> &bull; Weekly Laboratory Inventory Checkup Report</td>
                <td style="text-align:right;">
                    <a href="{{ route('lab.inventory-checkup.download', $checkup) }}" class="print-btn" style="margin-right:8px;">Download PDF</a>
                    <button onclick="window.print()" class="print-btn">Print A4</button>
                </td>
            </tr>
        </table>
    </div>
@endif

<div class="a4-container">
    <table class="hospital-header">
        <tr>
            <td style="vertical-align: middle;">
                <div style="font-size: 13pt; font-weight: bold; color: #0F172A;">{{ $hospital->hospital_name ?? 'Kaafi Hospitals' }}</div>
                <div style="font-size: 8pt; color: #475569;">Clinical Laboratory — Weekly Inventory Checkup, Expiry &amp; Restock Report</div>
            </td>
            <td style="text-align: right; vertical-align: middle;">
                <div style="font-size: 10pt; font-weight: bold; color: #124E78;">{{ $checkup->report_code }}</div>
                <div style="font-size: 8pt; color: #475569;">FORM ID: ANL-INV-W</div>
            </td>
        </tr>
    </table>

    <table class="meta-table">
        <tr>
            <td><strong>Week Period:</strong> {{ $checkup->week_label }}</td>
            <td><strong>Checkup Date:</strong> {{ $checkup->checkup_date->toDateString() }}</td>
            <td><strong>Lead / Verifier:</strong> {{ $checkup->lead_staff_name }}</td>
        </tr>
        <tr>
            <td><strong>Verified / Checked:</strong> {{ $checkup->verified_items_count }} / {{ $checkup->total_items_checked }}</td>
            <td><strong>Expiry Alerts (&lt;2 Mo / Exp):</strong> {{ $checkup->expiring_soon_count + $checkup->expired_count }} ({{ $checkup->expired_count }} Expired)</td>
            <td><strong>Resupply Orders (&le;20%):</strong> {{ $checkup->low_stock_count }} Items</td>
        </tr>
    </table>

    @if($checkup->notes)
        <div style="margin-bottom: 10px; padding: 6px 8px; background: #F8FAFC; border: 1px solid #CBD5E1; font-size: 8pt;">
            <strong>Weekly Notes:</strong> {{ $checkup->notes }}
        </div>
    @endif

    @php
        $actionItems = $checkup->entries->filter(fn ($e) => in_array($e->expiry_status, ['expired', 'expiring_soon'], true) || $e->needs_restock);
    @endphp

    @if($actionItems->isNotEmpty())
        <div class="section-banner" style="background: #991B1B;">PRIORITY ACTION QUEUE — EXPIRING REAGENTS (&lt; 2 MONTHS) &amp; RESUPPLY ORDERS (&le; 20%)</div>
        <table class="booktabs-table">
            <thead>
                <tr>
                    <th>Reagent / Item</th>
                    <th>Lot #</th>
                    <th>Expiry Date</th>
                    <th>Qty / Par</th>
                    <th>Remaining %</th>
                    <th>Required Action</th>
                </tr>
            </thead>
            <tbody>
                @foreach($actionItems as $e)
                    <tr>
                        <td><strong>{{ $e->item_name }}</strong></td>
                        <td>{{ $e->lot_number ?: '—' }}</td>
                        <td>{{ $e->expiry_date?->toDateString() ?: '—' }}</td>
                        <td>{{ rtrim(rtrim(number_format((float) $e->current_quantity, 2), '0'), '.') }} / {{ rtrim(rtrim(number_format((float) $e->baseline_quantity, 2), '0'), '.') }} {{ $e->unit }}</td>
                        <td>{{ number_format((float) $e->remaining_percent, 1) }}%</td>
                        <td>
                            @if($e->expiry_status === 'expired')
                                <span class="badge-danger">REMOVE EXPIRED</span>
                            @elseif($e->expiry_status === 'expiring_soon')
                                <span class="badge-warn">EXPIRES &lt; 2 MO</span>
                            @endif
                            @if($e->needs_restock)
                                <span class="badge-danger">ORDER RESUPPLY</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="section-banner">COMPLETE WEEKLY INVENTORY CHECKLIST ({{ $checkup->entries->count() }} ITEMS)</div>
    <table class="booktabs-table">
        <thead>
            <tr>
                <th>Verified</th>
                <th>Item Name</th>
                <th>Lot #</th>
                <th>Expiry Date</th>
                <th>Remaining / Par</th>
                <th>Stock %</th>
                <th>Expiry Status</th>
                <th>Remarks</th>
            </tr>
        </thead>
        <tbody>
            @foreach($checkup->entries as $entry)
                <tr>
                    <td>
                        @if($entry->is_verified)
                            <span class="badge-ok">YES</span>
                        @else
                            <span class="badge-warn">NO</span>
                        @endif
                    </td>
                    <td>
                        <strong>{{ $entry->item_name }}</strong>
                        @if($entry->category)
                            <div style="font-size: 7pt; color: #64748B;">{{ $entry->category }}</div>
                        @endif
                    </td>
                    <td>{{ $entry->lot_number ?: '—' }}</td>
                    <td>{{ $entry->expiry_date?->toDateString() ?: '—' }}</td>
                    <td>{{ rtrim(rtrim(number_format((float) $entry->current_quantity, 2), '0'), '.') }} / {{ rtrim(rtrim(number_format((float) $entry->baseline_quantity, 2), '0'), '.') }} {{ $entry->unit }}</td>
                    <td>{{ number_format((float) $entry->remaining_percent, 1) }}%</td>
                    <td>
                        @if($entry->expiry_status === 'expired')
                            <span class="badge-danger">Expired</span>
                        @elseif($entry->expiry_status === 'expiring_soon')
                            <span class="badge-warn">&lt; 2 Months</span>
                        @elseif($entry->expiry_status === 'healthy')
                            <span class="badge-ok">Valid</span>
                        @else
                            <span>—</span>
                        @endif
                    </td>
                    <td>{{ $entry->remarks ?: '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table style="width:100%; margin-top: 24px; font-size: 8pt;">
        <tr>
            <td style="width: 50%; border-top: 1px solid #94A3B8; padding-top: 6px;">
                <strong>Verified By (Lab Staff):</strong> {{ $checkup->lead_staff_name }}
            </td>
            <td style="width: 50%; border-top: 1px solid #94A3B8; padding-top: 6px; text-align: right;">
                <strong>Hospital Management Review:</strong> ________________________
            </td>
        </tr>
    </table>
</div>
</body>
</html>
