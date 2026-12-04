@extends('layouts.app')

@section('content')
<div class="max-w-6xl mx-auto space-y-6">

    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-mono font-bold px-2.5 py-0.5 rounded-full bg-indigo-100 text-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200 border border-indigo-300 dark:border-indigo-700">
                    ANL-INV-W &bull; Weekly Inventory Checkup Report
                </span>
                <span class="text-xs font-mono font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 px-2 py-0.5 rounded">
                    {{ $checkup->report_code }}
                </span>
            </div>
            <h1 class="text-xl font-black text-slate-900 dark:text-white mt-2">
                {{ $checkup->week_label }}
            </h1>
            <p class="text-xs text-slate-500 mt-1">
                Checkup Date: <strong class="text-slate-800 dark:text-slate-200">{{ $checkup->checkup_date->toDateString() }}</strong> &bull;
                Verified By: <strong class="text-slate-800 dark:text-slate-200">{{ $checkup->lead_staff_name }}</strong>
                @if($checkup->submitted_at)
                    &bull; Submitted: <span class="font-mono">{{ $checkup->submitted_at->format('M d, Y H:i') }}</span>
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="{{ route('lab.inventory-checkup.index') }}" class="btn btn-secondary btn-xs py-2 px-3">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>
                <span>Inventory Checklist</span>
            </a>
            <a href="{{ route('lab.inventory-checkup.print', $checkup) }}" target="_blank" class="btn btn-secondary btn-xs py-2 px-3">
                <i data-lucide="printer" class="w-3.5 h-3.5"></i>
                <span>A4 Print</span>
            </a>
            <a href="{{ route('lab.inventory-checkup.download', $checkup) }}" class="btn btn-primary btn-xs py-2 px-3 font-bold">
                <i data-lucide="download" class="w-3.5 h-3.5"></i>
                <span>Download PDF</span>
            </a>
        </div>
    </div>

    @if($checkup->notes)
        <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-xs">
            <strong>Weekly Remarks:</strong> {{ $checkup->notes }}
        </div>
    @endif

    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 text-center">
        <div class="p-3 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800">
            <span class="text-[11px] font-bold text-slate-400 uppercase">Items Checked</span>
            <div class="text-2xl font-black text-slate-900 dark:text-white mt-1">{{ $checkup->total_items_checked }}</div>
        </div>
        <div class="p-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800">
            <span class="text-[11px] font-bold text-emerald-700 dark:text-emerald-300 uppercase">Verified</span>
            <div class="text-2xl font-black text-emerald-700 dark:text-emerald-300 mt-1">{{ $checkup->verified_items_count }}</div>
        </div>
        <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800">
            <span class="text-[11px] font-bold text-rose-700 dark:text-rose-300 uppercase">Expired</span>
            <div class="text-2xl font-black text-rose-700 dark:text-rose-300 mt-1">{{ $checkup->expired_count }}</div>
        </div>
        <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800">
            <span class="text-[11px] font-bold text-amber-700 dark:text-amber-300 uppercase">Expiring &lt; 2 Mo</span>
            <div class="text-2xl font-black text-amber-700 dark:text-amber-300 mt-1">{{ $checkup->expiring_soon_count }}</div>
        </div>
        <div class="p-3 rounded-xl bg-orange-50 dark:bg-orange-950/30 border border-orange-200 dark:border-orange-800">
            <span class="text-[11px] font-bold text-orange-700 dark:text-orange-300 uppercase">Restock Order</span>
            <div class="text-2xl font-black text-orange-700 dark:text-orange-300 mt-1">{{ $checkup->low_stock_count }}</div>
        </div>
    </div>

    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs overflow-x-auto">
        <table class="w-full text-xs border-collapse">
            <thead>
                <tr class="border-y border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 text-left text-[11px] font-extrabold uppercase text-slate-500">
                    <th class="py-2 px-2">Verified</th>
                    <th class="py-2 px-2">Item &amp; Category</th>
                    <th class="py-2 px-2">Lot #</th>
                    <th class="py-2 px-2">Expiry Date</th>
                    <th class="py-2 px-2 text-right">Remaining / Par</th>
                    <th class="py-2 px-2 text-center">Stock %</th>
                    <th class="py-2 px-2">Status &amp; Action</th>
                    <th class="py-2 px-2">Remarks</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @foreach($checkup->entries as $entry)
                    <tr>
                        <td class="py-2.5 px-2">
                            @if($entry->is_verified)
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
                                    Verified
                                </span>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                    Unchecked
                                </span>
                            @endif
                        </td>
                        <td class="py-2.5 px-2">
                            <div class="font-bold text-slate-900 dark:text-white">{{ $entry->item_name }}</div>
                            <div class="text-[11px] text-slate-500">{{ collect([$entry->category, $entry->brand])->filter()->implode(' • ') ?: 'Laboratory Stock' }}</div>
                        </td>
                        <td class="py-2.5 px-2 font-mono text-slate-600 dark:text-slate-300">{{ $entry->lot_number ?: '—' }}</td>
                        <td class="py-2.5 px-2 font-mono text-slate-700 dark:text-slate-200">{{ $entry->expiry_date?->toDateString() ?: '—' }}</td>
                        <td class="py-2.5 px-2 text-right font-mono">
                            <strong>{{ rtrim(rtrim(number_format((float) $entry->current_quantity, 2), '0'), '.') }}</strong>
                            / {{ rtrim(rtrim(number_format((float) $entry->baseline_quantity, 2), '0'), '.') }} {{ $entry->unit }}
                        </td>
                        <td class="py-2.5 px-2 text-center font-mono font-bold">{{ number_format((float) $entry->remaining_percent, 1) }}%</td>
                        <td class="py-2.5 px-2 space-x-1">
                            @if($entry->expiry_status === 'expired')
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-600 text-white">EXPIRED</span>
                            @elseif($entry->expiry_status === 'expiring_soon')
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500 text-slate-950">&lt;2 MO EXPIRY</span>
                            @endif

                            @if($entry->needs_restock)
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $entry->stock_status === 'low_restock' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800' }}">
                                    RESUPPLY ORDER
                                </span>
                            @elseif($entry->expiry_status === 'healthy' || $entry->expiry_status === 'no_expiry')
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">OK</span>
                            @endif
                        </td>
                        <td class="py-2.5 px-2 text-slate-500">{{ $entry->remarks ?: '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
