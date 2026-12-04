@if(!empty($labInventoryCheckupSummary))
@php
    $invSum = $labInventoryCheckupSummary;
    $hasUrgentAlerts = ($invSum['expiry_alert_count'] ?? 0) > 0 || ($invSum['low_stock_count'] ?? 0) > 0;
@endphp
<div class="bg-white dark:bg-slate-900 rounded-2xl border {{ $hasUrgentAlerts ? 'border-amber-300/90 dark:border-amber-800/80' : 'border-slate-200/80 dark:border-slate-800' }} p-5 shadow-xs space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
            <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 {{ $hasUrgentAlerts ? 'bg-amber-500/15 text-amber-600 dark:text-amber-400' : 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400' }}">
                <i data-lucide="clipboard-check" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-sm font-black text-slate-900 dark:text-white"
                        x-text="$store.app.t('lab_inventory_checkup_widget', 'Lab Weekly Inventory Checkup & Expiry Control')">
                        Lab Weekly Inventory Checkup &amp; Expiry Control
                    </h2>
                    @if($invSum['checkup_due'])
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200 border border-amber-300 dark:border-amber-700">
                            Weekly Checkup Due
                        </span>
                    @elseif(!empty($invSum['latest_checkup']))
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
                            Last Checked: {{ $invSum['latest_checkup']['checkup_date'] }} ({{ $invSum['latest_checkup']['report_code'] }})
                        </span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    Eliminates nearly-expired reagents (&lt; 2 months) and flags &le; 20% stock for resupply ordering.
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @if(!empty($invSum['latest_checkup']))
                <a href="{{ route('lab.inventory-checkup.show', $invSum['latest_checkup']['id']) }}"
                   class="btn btn-secondary btn-xs">
                    <i data-lucide="file-text" class="w-3.5 h-3.5"></i>
                    <span>Latest Weekly Report</span>
                </a>
            @endif
            <a href="{{ route('lab.inventory-checkup.index') }}"
               class="btn btn-primary btn-xs font-bold">
                <i data-lucide="clipboard-list" class="w-3.5 h-3.5"></i>
                <span x-text="$store.app.t('open_inventory_checkup', 'Open Inventory Checkup')">Open Inventory Checkup</span>
            </a>
        </div>
    </div>

    {{-- 4 Summary Metric Tiles --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700">
            <span class="text-[11px] font-bold uppercase text-slate-500">Tracked Checklist Items</span>
            <div class="text-2xl font-black text-slate-900 dark:text-white mt-1">{{ $invSum['total_items'] }}</div>
            <div class="text-[11px] text-slate-500 mt-0.5">{{ $invSum['verified_items_count'] }} verified in checkups</div>
        </div>

        <div class="p-3 rounded-xl {{ $invSum['expired_count'] > 0 ? 'bg-rose-50 dark:bg-rose-950/30 border-rose-300 dark:border-rose-800' : 'bg-slate-50 dark:bg-slate-800/60 border-slate-200/80 dark:border-slate-700' }} border">
            <span class="text-[11px] font-bold uppercase {{ $invSum['expired_count'] > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-500' }}">Expired Reagents</span>
            <div class="text-2xl font-black {{ $invSum['expired_count'] > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-900 dark:text-white' }} mt-1">
                {{ $invSum['expired_count'] }}
            </div>
            <div class="text-[11px] text-slate-500 mt-0.5">Immediate discard / quarantine</div>
        </div>

        <div class="p-3 rounded-xl {{ $invSum['expiring_soon_count'] > 0 ? 'bg-amber-50 dark:bg-amber-950/30 border-amber-300 dark:border-amber-800' : 'bg-slate-50 dark:bg-slate-800/60 border-slate-200/80 dark:border-slate-700' }} border">
            <span class="text-[11px] font-bold uppercase {{ $invSum['expiring_soon_count'] > 0 ? 'text-amber-700 dark:text-amber-300' : 'text-slate-500' }}">Expiring &lt; 2 Months</span>
            <div class="text-2xl font-black {{ $invSum['expiring_soon_count'] > 0 ? 'text-amber-700 dark:text-amber-300' : 'text-slate-900 dark:text-white' }} mt-1">
                {{ $invSum['expiring_soon_count'] }}
            </div>
            <div class="text-[11px] text-slate-500 mt-0.5">Prioritize usage &amp; replacement</div>
        </div>

        <div class="p-3 rounded-xl {{ $invSum['low_stock_count'] > 0 ? 'bg-orange-50 dark:bg-orange-950/30 border-orange-300 dark:border-orange-800' : 'bg-emerald-50/60 dark:bg-emerald-950/20 border-emerald-200 dark:border-emerald-800' }} border">
            <span class="text-[11px] font-bold uppercase {{ $invSum['low_stock_count'] > 0 ? 'text-orange-700 dark:text-orange-300' : 'text-emerald-700 dark:text-emerald-300' }}">Restock Orders (&le; 20%)</span>
            <div class="text-2xl font-black {{ $invSum['low_stock_count'] > 0 ? 'text-orange-700 dark:text-orange-300' : 'text-emerald-700 dark:text-emerald-300' }} mt-1">
                {{ $invSum['low_stock_count'] }}
            </div>
            <div class="text-[11px] text-slate-500 mt-0.5">{{ $invSum['critical_restock_count'] }} critical &le;20% remaining</div>
        </div>
    </div>

    {{-- Urgent Item Lists when Alerts Exist --}}
    @if(!empty($invSum['expiry_alerts']) || !empty($invSum['restock_alerts']))
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
            @if(!empty($invSum['expiry_alerts']))
                <div class="p-3 rounded-xl bg-rose-50/70 dark:bg-rose-950/20 border border-rose-200 dark:border-rose-900 space-y-1.5">
                    <div class="font-extrabold text-[11px] uppercase tracking-wider text-rose-800 dark:text-rose-200">
                        Reagent Expiry Watch (&lt; 2 Months / Expired)
                    </div>
                    @foreach(array_slice($invSum['expiry_alerts'], 0, 4) as $ea)
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-slate-800 dark:text-slate-100 truncate">{{ $ea['item_name'] }}</span>
                            <span class="shrink-0 font-mono text-[11px] font-bold {{ $ea['expiry_status'] === 'expired' ? 'text-rose-600' : 'text-amber-600' }}">
                                {{ $ea['expiry_date'] }} ({{ $ea['expiry_status'] === 'expired' ? 'EXPIRED' : $ea['days_until_expiry'].'d' }})
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif

            @if(!empty($invSum['restock_alerts']))
                <div class="p-3 rounded-xl bg-amber-50/70 dark:bg-amber-950/20 border border-amber-200 dark:border-amber-900 space-y-1.5">
                    <div class="font-extrabold text-[11px] uppercase tracking-wider text-amber-800 dark:text-amber-200">
                        Resupply Order Queue (&le; 20% Remaining)
                    </div>
                    @foreach(array_slice($invSum['restock_alerts'], 0, 4) as $ra)
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-slate-800 dark:text-slate-100 truncate">{{ $ra['item_name'] }}</span>
                            <span class="shrink-0 font-mono text-[11px] font-bold text-rose-600">
                                {{ number_format($ra['remaining_percent'], 1) }}% left ({{ rtrim(rtrim(number_format($ra['current_quantity'], 2), '0'), '.') }} {{ $ra['unit'] }})
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endif
</div>
@endif
