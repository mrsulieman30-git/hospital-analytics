@extends('layouts.app')

@section('content')
<script>
function labInventoryCheckupWorkspace() {
    return {
        checkupDate: @json($defaultDate),
        weekLabel: @json($defaultWeekLabel),
        leadStaff: @json($displayLeadStaff),
        notes: '',
        searchQuery: '',
        alertFilter: 'all', // all, alerts, expiry, restock, unverified
        showAddForm: {{ count($items) === 0 ? 'true' : 'false' }},
        entries: @json(array_values($items), JSON_UNESCAPED_SLASHES),
        supplyOrders: @json(array_values($supplyOrders ?? []), JSON_UNESCAPED_SLASHES),
        orderFilter: 'all', // all, waiting, supplied
        showAddOrderForm: false,
        receiveModalOrder: null,
        receiveForm: {
            lot_number: '',
            expiry_date: '',
            received_quantity: 1,
            supplied_by: @json($displayLeadStaff),
            notes: '',
        },

        get filteredSupplyOrders() {
            return (this.supplyOrders || []).filter(o => {
                if (this.orderFilter === 'waiting') return o.status === 'waiting';
                if (this.orderFilter === 'supplied') return o.status === 'supplied';
                return true;
            });
        },

        openReceiveModal(order) {
            this.receiveModalOrder = order;
            this.receiveForm = {
                lot_number: order.lot_number || '',
                expiry_date: order.expiry_date || '',
                received_quantity: order.ordered_quantity || 1,
                supplied_by: @json($displayLeadStaff),
                notes: order.notes || '',
            };
        },

        init() {
            this.entries = (this.entries || []).map(row => ({
                ...row,
                is_verified: false,
                remarks: '',
            }));
            this.$nextTick(() => window.lucide?.createIcons());
        },

        evalExpiry(expiryStr) {
            if (!expiryStr) {
                return { status: 'no_expiry', days: null, label: 'No Expiry' };
            }
            const ref = new Date((this.checkupDate || @json($defaultDate)) + 'T00:00:00');
            const exp = new Date(expiryStr + 'T00:00:00');
            if (isNaN(ref.getTime()) || isNaN(exp.getTime())) {
                return { status: 'no_expiry', days: null, label: 'No Expiry' };
            }
            const diffDays = Math.round((exp.getTime() - ref.getTime()) / 86400000);
            if (diffDays < 0) {
                return { status: 'expired', days: diffDays, label: 'Expired (' + Math.abs(diffDays) + 'd ago)' };
            }
            const cutoff = new Date(ref.getTime());
            cutoff.setMonth(cutoff.getMonth() + 2);
            if (exp.getTime() <= cutoff.getTime()) {
                return { status: 'expiring_soon', days: diffDays, label: '< 2 Mo (' + diffDays + 'd left)' };
            }
            return { status: 'healthy', days: diffDays, label: 'Valid (' + diffDays + 'd)' };
        },

        evalStock(row) {
            const current = Math.max(0, parseFloat(row.current_quantity) || 0);
            const baseline = parseFloat(row.baseline_quantity) > 0 ? parseFloat(row.baseline_quantity) : (current > 0 ? current : 1);
            const pct = Math.min(999.9, Math.round((current / baseline) * 1000) / 10);
            if (pct <= 20.0) {
                return { pct, status: 'low_restock', needsRestock: true, label: 'Resupply Order (<=20%)' };
            }
            if (pct <= 25.0) {
                return { pct, status: 'approaching_low', needsRestock: true, label: 'Near 20% — Order Soon' };
            }
            return { pct, status: 'adequate', needsRestock: false, label: 'Stock OK' };
        },

        matchesFilter(row) {
            const q = (this.searchQuery || '').trim().toLowerCase();
            if (q) {
                const hay = [row.item_name, row.category, row.brand, row.lot_number].filter(Boolean).join(' ').toLowerCase();
                if (!hay.includes(q)) return false;
            }
            const exp = this.evalExpiry(row.expiry_date);
            const stk = this.evalStock(row);
            if (this.alertFilter === 'expiry') {
                return exp.status === 'expired' || exp.status === 'expiring_soon';
            }
            if (this.alertFilter === 'restock') {
                return stk.needsRestock;
            }
            if (this.alertFilter === 'alerts') {
                return exp.status === 'expired' || exp.status === 'expiring_soon' || stk.needsRestock;
            }
            if (this.alertFilter === 'unverified') {
                return !row.is_verified;
            }
            return true;
        },

        get verifiedCount() {
            return this.entries.filter(r => r.is_verified).length;
        },

        get liveExpiredCount() {
            return this.entries.filter(r => this.evalExpiry(r.expiry_date).status === 'expired').length;
        },

        get liveExpiringSoonCount() {
            return this.entries.filter(r => this.evalExpiry(r.expiry_date).status === 'expiring_soon').length;
        },

        get liveRestockCount() {
            return this.entries.filter(r => this.evalStock(r).needsRestock).length;
        },

        toggleAllVerified(state) {
            this.entries.forEach(r => {
                r.is_verified = state;
            });
        }
    };
}
</script>

<div x-data="labInventoryCheckupWorkspace()" class="max-w-7xl mx-auto space-y-6">

    {{-- Top Workspace Header --}}
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-mono font-bold px-2.5 py-0.5 rounded-full bg-indigo-100 text-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200 border border-indigo-300 dark:border-indigo-700">
                        ANL-INV-W &bull; Weekly Inventory Control
                    </span>
                    @if($summary['checkup_due'])
                        <span class="text-xs font-bold px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200 border border-amber-300 dark:border-amber-700">
                            Weekly Checkup Due
                        </span>
                    @else
                        <span class="text-xs font-bold px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200 border border-emerald-300 dark:border-emerald-700">
                            Checked This Week ({{ $summary['days_since_last_checkup'] }}d ago)
                        </span>
                    @endif
                </div>
                <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white mt-2"
                    x-text="$store.app.t('lab_weekly_inventory_checkup', 'Laboratory Weekly Inventory Checkup & Expiry Control')">
                    Laboratory Weekly Inventory Checkup &amp; Expiry Control
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    Items logged in Lab Section G automatically sync into this checklist. Verify remaining stock (alerts at &le;20%) and expiry dates (&lt;2 months reminder), then submit weekly checkup reports.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <button type="button" @click="showAddForm = !showAddForm" class="btn btn-primary btn-xs py-2 px-3">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                    <span x-text="$store.app.t('add_checklist_item', 'Add Checklist Item')">Add Checklist Item</span>
                </button>
                <a href="{{ route('reports.create', ['department' => 'laboratory', 'section' => 'inventory']) }}" class="btn btn-secondary btn-xs py-2 px-3">
                    <i data-lucide="package-plus" class="w-3.5 h-3.5"></i>
                    <span>Daily Section G Intake</span>
                </a>
                <a href="{{ route('dashboard') }}" class="btn btn-secondary btn-xs py-2 px-3">
                    <i data-lucide="layout-dashboard" class="w-3.5 h-3.5"></i>
                    <span>Dashboard</span>
                </a>
            </div>
        </div>

        {{-- Live KPI Strip --}}
        <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 mt-5 pt-4 border-t border-slate-100 dark:border-slate-800">
            <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/80 dark:border-slate-700">
                <span class="text-[11px] font-bold uppercase text-slate-500">Checklist Items</span>
                <div class="text-2xl font-black text-slate-900 dark:text-white mt-1" x-text="entries.length">{{ $summary['total_items'] }}</div>
            </div>
            <div class="p-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800">
                <span class="text-[11px] font-bold uppercase text-emerald-700 dark:text-emerald-300">Checked / Verified</span>
                <div class="text-2xl font-black text-emerald-700 dark:text-emerald-300 mt-1">
                    <span x-text="verifiedCount">0</span><span class="text-xs font-semibold opacity-75" x-text="'/' + entries.length"></span>
                </div>
            </div>
            <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800">
                <span class="text-[11px] font-bold uppercase text-rose-700 dark:text-rose-300">Expired Reagents</span>
                <div class="text-2xl font-black text-rose-700 dark:text-rose-300 mt-1" x-text="liveExpiredCount">{{ $summary['expired_count'] }}</div>
            </div>
            <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800">
                <span class="text-[11px] font-bold uppercase text-amber-700 dark:text-amber-300">Expiring &lt; 2 Months</span>
                <div class="text-2xl font-black text-amber-700 dark:text-amber-300 mt-1" x-text="liveExpiringSoonCount">{{ $summary['expiring_soon_count'] }}</div>
            </div>
            <div class="p-3 rounded-xl bg-orange-50 dark:bg-orange-950/30 border border-orange-200 dark:border-orange-800">
                <span class="text-[11px] font-bold uppercase text-orange-700 dark:text-orange-300">Restock Needed (&le;20%)</span>
                <div class="text-2xl font-black text-orange-700 dark:text-orange-300 mt-1" x-text="liveRestockCount">{{ $summary['low_stock_count'] }}</div>
            </div>
        </div>
    </div>

    {{-- Priority Reminders Strip (Expired / <2 Months + <=20% Restock Order Alerts) --}}
    @if(!empty($summary['expiry_alerts']) || !empty($summary['restock_alerts']))
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            @if(!empty($summary['expiry_alerts']))
                <div class="bg-rose-50/80 dark:bg-rose-950/25 border border-rose-300 dark:border-rose-800 rounded-2xl p-4">
                    <div class="flex items-center justify-between gap-2 mb-2.5">
                        <div class="flex items-center gap-2">
                            <i data-lucide="alert-triangle" class="w-4 h-4 text-rose-600 dark:text-rose-400"></i>
                            <h2 class="text-xs font-extrabold uppercase tracking-wider text-rose-900 dark:text-rose-200">
                                Expiry Reminder (&lt; 2 Months &amp; Expired Reagents)
                            </h2>
                        </div>
                        <button type="button" @click="alertFilter = 'expiry'" class="text-[11px] font-bold text-rose-700 dark:text-rose-300 underline cursor-pointer">
                            Filter Checklist
                        </button>
                    </div>
                    <div class="space-y-1.5">
                        @foreach($summary['expiry_alerts'] as $alert)
                            <div class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-lg bg-white/80 dark:bg-slate-900/80 border border-rose-200/80 dark:border-rose-900 text-xs">
                                <div class="min-w-0">
                                    <span class="font-bold text-slate-900 dark:text-white">{{ $alert['item_name'] }}</span>
                                    @if(!empty($alert['lot_number']))
                                        <span class="font-mono text-[10px] text-slate-500 ml-1">Lot: {{ $alert['lot_number'] }}</span>
                                    @endif
                                </div>
                                <div class="shrink-0 flex items-center gap-2">
                                    <span class="font-mono text-[11px] text-slate-600 dark:text-slate-300">{{ $alert['expiry_date'] }}</span>
                                    @if($alert['expiry_status'] === 'expired')
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-600 text-white">EXPIRED</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-amber-500 text-slate-950">{{ $alert['days_until_expiry'] }}d left</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if(!empty($summary['restock_alerts']))
                <div class="bg-amber-50/80 dark:bg-amber-950/25 border border-amber-300 dark:border-amber-800 rounded-2xl p-4">
                    <div class="flex items-center justify-between gap-2 mb-2.5">
                        <div class="flex items-center gap-2">
                            <i data-lucide="shopping-cart" class="w-4 h-4 text-amber-600 dark:text-amber-400"></i>
                            <h2 class="text-xs font-extrabold uppercase tracking-wider text-amber-900 dark:text-amber-200">
                                Resupply &amp; Order Alert (&le; 20% Remaining Stock)
                            </h2>
                        </div>
                        <button type="button" @click="alertFilter = 'restock'" class="text-[11px] font-bold text-amber-700 dark:text-amber-300 underline cursor-pointer">
                            Filter Restock
                        </button>
                    </div>
                    <div class="space-y-1.5">
                        @foreach($summary['restock_alerts'] as $alert)
                            <div class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-lg bg-white/80 dark:bg-slate-900/80 border border-amber-200/80 dark:border-amber-900 text-xs">
                                <div class="min-w-0">
                                    <span class="font-bold text-slate-900 dark:text-white">{{ $alert['item_name'] }}</span>
                                    <span class="text-[11px] text-slate-500 ml-1">
                                        ({{ rtrim(rtrim(number_format($alert['current_quantity'], 2), '0'), '.') }} / {{ rtrim(rtrim(number_format($alert['baseline_quantity'], 2), '0'), '.') }} {{ $alert['unit'] }})
                                    </span>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $alert['stock_status'] === 'low_restock' ? 'bg-rose-600 text-white' : 'bg-amber-500 text-slate-950' }}">
                                        {{ number_format($alert['remaining_percent'], 1) }}% &bull; ORDER
                                    </span>
                                    <form action="{{ route('lab.inventory-checkup.supply-orders.store') }}" method="POST" class="inline">
                                        @csrf
                                        <input type="hidden" name="inventory_item_id" value="{{ $alert['id'] }}">
                                        <input type="hidden" name="item_name" value="{{ $alert['item_name'] }}">
                                        <input type="hidden" name="category" value="{{ $alert['category'] ?? '' }}">
                                        <input type="hidden" name="brand" value="{{ $alert['brand'] ?? '' }}">
                                        <input type="hidden" name="unit" value="{{ $alert['unit'] ?? 'Kit' }}">
                                        <input type="hidden" name="ordered_quantity" value="{{ max(1, (float) ($alert['baseline_quantity'] ?? 1) - (float) ($alert['current_quantity'] ?? 0)) }}">
                                        <input type="hidden" name="source" value="low_stock">
                                        <button type="submit" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-600 text-white hover:opacity-90 cursor-pointer">
                                            + Waiting List
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @endif

    {{-- NIL & Ordered Supplies Waiting List (So Lab staff can verify whether items have been supplied without walking to storage) --}}
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-black text-slate-900 dark:text-white flex items-center gap-2">
                    <i data-lucide="package-check" class="w-4 h-4 text-[var(--color-primary)]"></i>
                    <span x-text="$store.app.t('lab_supply_waiting_list', 'NIL & Ordered Supplies Status (Waiting vs Supplied)')">
                        NIL &amp; Ordered Supplies Status (Waiting vs Supplied)
                    </span>
                </h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    Simple live register for Lab staff to verify whether NIL-reported or ordered items are supplied without leaving their bench. Mark waiting deliveries as received with Lot # &amp; Expiry to update Inventory automatically.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <div class="flex items-center bg-slate-100 dark:bg-slate-800 p-0.5 rounded-lg text-[11px] font-bold">
                    <button type="button" @click="orderFilter = 'all'" class="px-2.5 py-1 rounded-md cursor-pointer"
                            :class="orderFilter === 'all' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-2xs' : 'text-slate-500'">All</button>
                    <button type="button" @click="orderFilter = 'waiting'" class="px-2.5 py-1 rounded-md cursor-pointer"
                            :class="orderFilter === 'waiting' ? 'bg-amber-500 text-slate-950 shadow-2xs' : 'text-slate-500'">Waiting</button>
                    <button type="button" @click="orderFilter = 'supplied'" class="px-2.5 py-1 rounded-md cursor-pointer"
                            :class="orderFilter === 'supplied' ? 'bg-emerald-600 text-white shadow-2xs' : 'text-slate-500'">Supplied</button>
                </div>
                <button type="button" @click="showAddOrderForm = !showAddOrderForm" class="btn btn-primary btn-xs py-1.5 px-3">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                    <span>Add Ordered / Waiting Item</span>
                </button>
            </div>
        </div>

        <form x-show="showAddOrderForm" x-cloak x-transition
              action="{{ route('lab.inventory-checkup.supply-orders.store') }}" method="POST"
              class="p-4 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            @csrf
            <input type="hidden" name="source" value="manual">
            <div>
                <label class="form-label text-[11px]">Ordered Item Name *</label>
                <input type="text" name="item_name" required placeholder="e.g., EDTA Vacuum Tubes" class="form-input text-xs">
            </div>
            <div>
                <label class="form-label text-[11px]">Category / Bench</label>
                <input type="text" name="category" list="lab-inv-categories" placeholder="Hematology..." class="form-input text-xs">
            </div>
            <div>
                <label class="form-label text-[11px]">Ordered Qty *</label>
                <input type="number" step="0.01" min="0.01" name="ordered_quantity" value="5" required class="form-input text-xs font-mono">
            </div>
            <div>
                <label class="form-label text-[11px]">Unit</label>
                <input type="text" name="unit" list="lab-inv-units" value="Pack" class="form-input text-xs">
            </div>
            <div class="flex items-end gap-2">
                <input type="text" name="notes" placeholder="Order / PO note..." class="form-input text-xs flex-1">
                <button type="submit" class="btn btn-primary btn-xs py-2 px-3 shrink-0">Add to Waiting</button>
            </div>
        </form>

        <template x-if="filteredSupplyOrders.length === 0">
            <div class="py-6 text-center text-xs text-slate-500">No supply orders match this filter.</div>
        </template>

        <template x-if="filteredSupplyOrders.length > 0">
            <div class="overflow-x-auto">
                <table class="w-full text-xs border-collapse">
                    <thead>
                        <tr class="border-y border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 text-left text-[11px] font-extrabold uppercase text-slate-500">
                            <th class="py-2 px-2">Item &amp; Source</th>
                            <th class="py-2 px-2">Ordered Qty</th>
                            <th class="py-2 px-2">Supply Status</th>
                            <th class="py-2 px-2">Supplied Lot &amp; Expiry</th>
                            <th class="py-2 px-2">Requested / Supplied Info</th>
                            <th class="py-2 px-2 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template x-for="ord in filteredSupplyOrders" :key="'ord-' + ord.id">
                            <tr :class="ord.status === 'waiting' ? 'bg-amber-50/40 dark:bg-amber-950/10' : 'bg-emerald-50/25 dark:bg-emerald-950/10'">
                                <td class="py-2.5 px-2">
                                    <div class="font-bold text-slate-900 dark:text-white" x-text="ord.item_name"></div>
                                    <div class="flex flex-wrap items-center gap-1.5 mt-0.5 text-[10px]">
                                        <span class="px-1.5 py-0.2 rounded font-bold"
                                              :class="ord.source === 'nil_report' ? 'bg-rose-100 text-rose-800' : (ord.source === 'low_stock' ? 'bg-orange-100 text-orange-800' : 'bg-slate-100 text-slate-700')"
                                              x-text="ord.source === 'nil_report' ? 'NIL Reported' : (ord.source === 'low_stock' ? 'Low Stock Order' : 'Manual Order')"></span>
                                        <span x-show="ord.category" class="text-slate-500" x-text="ord.category"></span>
                                    </div>
                                </td>
                                <td class="py-2.5 px-2 font-mono font-bold">
                                    <span x-text="ord.ordered_quantity + ' ' + ord.unit"></span>
                                    <div x-show="ord.received_quantity" class="text-[10px] text-emerald-600" x-text="'Supplied: ' + ord.received_quantity + ' ' + ord.unit"></div>
                                </td>
                                <td class="py-2.5 px-2">
                                    <span x-show="ord.status === 'waiting'" class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-black bg-amber-500 text-slate-950">
                                        WAITING (Not Supplied)
                                    </span>
                                    <span x-show="ord.status === 'supplied'" class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-600 text-white">
                                        SUPPLIED / RECEIVED
                                    </span>
                                </td>
                                <td class="py-2.5 px-2 font-mono text-[11px]">
                                    <div x-text="ord.lot_number ? ('Lot: ' + ord.lot_number) : '—'"></div>
                                    <div class="text-slate-500" x-text="ord.expiry_date ? ('Exp: ' + ord.expiry_date) : ''"></div>
                                </td>
                                <td class="py-2.5 px-2 text-[11px] text-slate-500">
                                    <div x-show="ord.requested_by" x-text="'Req: ' + ord.requested_by + (ord.requested_at ? ' (' + ord.requested_at + ')' : '')"></div>
                                    <div x-show="ord.supplied_by" class="text-emerald-700 dark:text-emerald-300 font-semibold"
                                         x-text="'Supplied by: ' + ord.supplied_by + (ord.supplied_at ? ' (' + ord.supplied_at + ')' : '')"></div>
                                </td>
                                <td class="py-2.5 px-2 text-right">
                                    <button type="button" x-show="ord.status === 'waiting'" @click="openReceiveModal(ord)"
                                            class="btn btn-primary btn-xs font-bold cursor-pointer">
                                        Mark Received
                                    </button>
                                    <span x-show="ord.status === 'supplied'" class="text-[11px] font-bold text-emerald-600">Updated in Stock</span>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </template>
    </div>

    {{-- Receive & Mark Supplied Modal (Lot # + Expiry -> Updates Live Inventory) --}}
    <div x-show="receiveModalOrder" x-cloak @keydown.escape.window="receiveModalOrder = null"
         class="fixed inset-0 z-50 bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-4">
        <div @click.outside="receiveModalOrder = null"
             class="w-full max-w-md bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-black text-slate-900 dark:text-white">Mark Supply as Received &amp; Update Inventory</h3>
                    <p class="text-xs text-slate-500 mt-0.5" x-text="receiveModalOrder?.item_name"></p>
                </div>
                <button type="button" @click="receiveModalOrder = null" class="text-slate-400 hover:text-slate-600">&times;</button>
            </div>
            <form :action="'/laboratory/inventory-checkup/supply-orders/' + (receiveModalOrder?.id || '') + '/receive'" method="POST" class="p-5 space-y-3">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="form-label text-[11px]">Received Qty *</label>
                        <input type="number" step="0.01" min="0.01" name="received_quantity" x-model="receiveForm.received_quantity" required class="form-input text-xs font-mono">
                    </div>
                    <div>
                        <label class="form-label text-[11px]">Lot / Batch No. *</label>
                        <input type="text" name="lot_number" x-model="receiveForm.lot_number" required placeholder="LOT-2026-X" class="form-input text-xs font-mono">
                    </div>
                    <div>
                        <label class="form-label text-[11px]">Expiry Date *</label>
                        <input type="date" name="expiry_date" x-model="receiveForm.expiry_date" required class="form-input text-xs font-mono">
                    </div>
                    <div>
                        <label class="form-label text-[11px]">Received / Supplied By *</label>
                        <input type="text" name="supplied_by" x-model="receiveForm.supplied_by" required class="form-input text-xs">
                    </div>
                </div>
                <div>
                    <label class="form-label text-[11px]">Receipt Notes</label>
                    <input type="text" name="notes" x-model="receiveForm.notes" placeholder="Invoice #, condition..." class="form-input text-xs">
                </div>
                <div class="pt-2 flex items-center justify-end gap-2">
                    <button type="button" @click="receiveModalOrder = null" class="btn btn-secondary btn-xs">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-xs font-bold py-2 px-4">Confirm Supplied &amp; Update Stock</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Add New Item Directly to Inventory Checklist --}}
    <div x-show="showAddForm" x-transition x-cloak
         class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs">
        <div class="flex items-center justify-between mb-3">
            <h2 class="text-sm font-black text-slate-900 dark:text-white flex items-center gap-2">
                <i data-lucide="plus-circle" class="w-4 h-4 text-[var(--color-primary)]"></i>
                <span>Add Reagent / Consumable to Weekly Inventory Checklist</span>
            </h2>
            <button type="button" @click="showAddForm = false" class="text-xs text-slate-400 hover:text-slate-600">Close</button>
        </div>
        <form action="{{ route('lab.inventory-checkup.items.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            @csrf
            <div>
                <label class="form-label text-[11px]">Item / Reagent Name *</label>
                <input type="text" name="item_name" required placeholder="e.g., Mindray Diluent 20L" class="form-input text-xs">
            </div>
            <div>
                <label class="form-label text-[11px]">Category</label>
                <input type="text" name="category" list="lab-inv-categories" placeholder="Hematology / Chemistry..." class="form-input text-xs">
                <datalist id="lab-inv-categories">
                    @foreach($categories as $cat)
                        <option value="{{ $cat }}"></option>
                    @endforeach
                </datalist>
            </div>
            <div>
                <label class="form-label text-[11px]">Brand / Manufacturer</label>
                <input type="text" name="brand" list="lab-inv-brands" placeholder="Mindray / Human..." class="form-input text-xs">
                <datalist id="lab-inv-brands">
                    @foreach($brands as $br)
                        <option value="{{ $br }}"></option>
                    @endforeach
                </datalist>
            </div>
            <div>
                <label class="form-label text-[11px]">Unit</label>
                <input type="text" name="unit" list="lab-inv-units" value="Kit" class="form-input text-xs">
                <datalist id="lab-inv-units">
                    @foreach($units as $u)
                        <option value="{{ $u }}"></option>
                    @endforeach
                </datalist>
            </div>
            <div>
                <label class="form-label text-[11px]">Lot / Batch No.</label>
                <input type="text" name="lot_number" placeholder="LOT-2026-01" class="form-input text-xs font-mono">
            </div>
            <div>
                <label class="form-label text-[11px]">Expiry Date</label>
                <input type="date" name="expiry_date" class="form-input text-xs font-mono">
            </div>
            <div>
                <label class="form-label text-[11px]">Full / Par Stock Qty (100%) *</label>
                <input type="number" step="0.01" min="0.01" name="baseline_quantity" value="10" required class="form-input text-xs font-mono">
            </div>
            <div>
                <label class="form-label text-[11px]">Current Remaining Qty *</label>
                <input type="number" step="0.01" min="0" name="current_quantity" value="10" required class="form-input text-xs font-mono">
            </div>
            <div class="sm:col-span-2 lg:col-span-4 flex items-center justify-end gap-2 pt-1">
                <button type="submit" class="btn btn-primary btn-xs py-2 px-4">
                    <i data-lucide="save" class="w-3.5 h-3.5"></i>
                    <span>Save to Inventory Checklist</span>
                </button>
            </div>
        </form>
    </div>

    {{-- Hidden single-item archive forms so we never nest HTML forms --}}
    @foreach($items as $rawItem)
        <form id="archive-item-{{ $rawItem['id'] }}"
              action="{{ route('lab.inventory-checkup.items.destroy', $rawItem['id']) }}"
              method="POST" class="hidden">
            @csrf
            @method('DELETE')
        </form>
    @endforeach

    {{-- Weekly Checkup Verification & Submission Form --}}
    <form action="{{ route('lab.inventory-checkup.store') }}" method="POST"
          class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs space-y-4">
        @csrf

        <div class="flex flex-col md:flex-row md:items-end justify-between gap-3 border-b border-slate-100 dark:border-slate-800 pb-4">
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 flex-1">
                <div>
                    <label class="form-label text-[11px]">Checkup Date *</label>
                    <input type="date" name="checkup_date" x-model="checkupDate" required class="form-input text-xs font-mono">
                </div>
                <div>
                    <label class="form-label text-[11px]">Weekly Period Label</label>
                    <input type="text" name="week_label" x-model="weekLabel" class="form-input text-xs">
                </div>
                <div>
                    <label class="form-label text-[11px]">Verified / Lead Staff *</label>
                    <input type="text" name="lead_staff_name" x-model="leadStaff" required class="form-input text-xs">
                </div>
                <div>
                    <label class="form-label text-[11px]">Weekly Checkup Notes</label>
                    <input type="text" name="notes" x-model="notes" placeholder="Storage temp, discard/restock notes..." class="form-input text-xs">
                </div>
            </div>
        </div>

        {{-- Filter & Quick Verification Controls --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <input type="text" x-model="searchQuery" placeholder="Search reagent, category, lot..."
                       class="form-input text-xs w-56">
                <select x-model="alertFilter" class="form-select text-xs w-44">
                    <option value="all">All Items</option>
                    <option value="alerts">All Alerts (Expiry + Restock)</option>
                    <option value="expiry">Expired / &lt; 2 Months</option>
                    <option value="restock">Restock Needed (&le; 20%)</option>
                    <option value="unverified">Unchecked Only</option>
                </select>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" @click="toggleAllVerified(true)" class="btn btn-secondary btn-xs">Check All Verified</button>
                <button type="button" @click="toggleAllVerified(false)" class="btn btn-secondary btn-xs">Clear Checks</button>
                <button type="submit" :disabled="entries.length === 0" class="btn btn-primary btn-xs py-2 px-4 font-bold">
                    <i data-lucide="clipboard-check" class="w-3.5 h-3.5"></i>
                    <span x-text="$store.app.t('submit_weekly_checkup', 'Submit Weekly Checkup Report')">Submit Weekly Checkup Report</span>
                </button>
            </div>
        </div>

        @if(count($items) === 0)
            <div class="py-10 text-center text-xs text-slate-500">
                No items in the inventory checklist yet. Add items using the form above or log supplies in Lab Section G.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-xs border-collapse">
                    <thead>
                        <tr class="border-y border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 text-left text-[11px] font-extrabold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                            <th class="py-2.5 px-2 text-center">Verified</th>
                            <th class="py-2.5 px-2">Item &amp; Source</th>
                            <th class="py-2.5 px-2">Lot # &amp; Expiry</th>
                            <th class="py-2.5 px-2">Qty Remaining / Par</th>
                            <th class="py-2.5 px-2">Expiry &amp; Stock Alerts</th>
                            <th class="py-2.5 px-2">Remarks</th>
                            <th class="py-2.5 px-2 text-right">Remove</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template x-for="(row, idx) in entries" :key="row.id">
                            <tr x-show="matchesFilter(row)"
                                :class="evalExpiry(row.expiry_date).status === 'expired' ? 'bg-rose-50/50 dark:bg-rose-950/20' : (evalStock(row).needsRestock ? 'bg-amber-50/40 dark:bg-amber-950/15' : '')">
                                <td class="py-2.5 px-2 text-center align-top">
                                    <input type="hidden" :name="'entries[' + idx + '][inventory_item_id]'" :value="row.id">
                                    <input type="hidden" :name="'entries[' + idx + '][item_name]'" :value="row.item_name">
                                    <input type="hidden" :name="'entries[' + idx + '][category]'" :value="row.category || ''">
                                    <input type="hidden" :name="'entries[' + idx + '][brand]'" :value="row.brand || ''">
                                    <input type="hidden" :name="'entries[' + idx + '][unit]'" :value="row.unit || 'Kit'">

                                    <input type="checkbox"
                                           :name="'entries[' + idx + '][is_verified]'"
                                           value="1"
                                           x-model="row.is_verified"
                                           class="w-4 h-4 rounded border-slate-300 text-[var(--color-primary)] cursor-pointer mt-1">
                                    <div x-show="row.last_verified_at" class="text-[9px] text-slate-400 mt-0.5" x-text="'Last: ' + (row.last_verified_at || '')"></div>
                                </td>
                                <td class="py-2.5 px-2 align-top min-w-[180px]">
                                    <div class="font-bold text-slate-900 dark:text-white" x-text="row.item_name"></div>
                                    <div class="text-[11px] text-slate-500 mt-0.5">
                                        <span x-text="[row.category, row.brand, row.unit].filter(Boolean).join(' • ')"></span>
                                    </div>
                                    <span x-show="row.source === 'section_g'"
                                          class="inline-block mt-1 px-1.5 py-0.5 text-[9px] font-bold rounded bg-indigo-100 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300">
                                        Synced from Section G
                                    </span>
                                </td>
                                <td class="py-2.5 px-2 align-top space-y-1 min-w-[155px]">
                                    <input type="text" :name="'entries[' + idx + '][lot_number]'" x-model="row.lot_number"
                                           placeholder="Lot #" class="form-input text-[11px] py-1 font-mono">
                                    <input type="date" :name="'entries[' + idx + '][expiry_date]'" x-model="row.expiry_date"
                                           class="form-input text-[11px] py-1 font-mono">
                                </td>
                                <td class="py-2.5 px-2 align-top min-w-[165px]">
                                    <div class="flex items-center gap-1.5">
                                        <input type="number" step="0.01" min="0"
                                               :name="'entries[' + idx + '][current_quantity]'"
                                               x-model.number="row.current_quantity"
                                               title="Current Remaining Qty"
                                               class="form-input text-xs py-1 w-20 font-mono font-bold">
                                        <span class="text-slate-400">/</span>
                                        <input type="number" step="0.01" min="0.01"
                                               :name="'entries[' + idx + '][baseline_quantity]'"
                                               x-model.number="row.baseline_quantity"
                                               title="Full/Baseline Par Qty (100%)"
                                               class="form-input text-xs py-1 w-20 font-mono">
                                        <span class="text-[11px] text-slate-500" x-text="row.unit"></span>
                                    </div>
                                    <div class="mt-1.5 flex items-center gap-2">
                                        <div class="flex-1 h-1.5 rounded-full bg-slate-200 dark:bg-slate-700 overflow-hidden">
                                            <div class="h-full rounded-full transition-all"
                                                 :class="evalStock(row).status === 'low_restock' ? 'bg-rose-600' : (evalStock(row).status === 'approaching_low' ? 'bg-amber-500' : 'bg-emerald-500')"
                                                 :style="'width: ' + Math.min(100, evalStock(row).pct) + '%'"></div>
                                        </div>
                                        <span class="font-mono text-[10px] font-bold" x-text="evalStock(row).pct + '%'"></span>
                                    </div>
                                </td>
                                <td class="py-2.5 px-2 align-top space-y-1 min-w-[165px]">
                                    <div>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold"
                                              :class="evalExpiry(row.expiry_date).status === 'expired'
                                                  ? 'bg-rose-600 text-white'
                                                  : (evalExpiry(row.expiry_date).status === 'expiring_soon'
                                                      ? 'bg-amber-500 text-slate-950'
                                                      : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300')"
                                              x-text="evalExpiry(row.expiry_date).label"></span>
                                    </div>
                                    <div>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold"
                                              :class="evalStock(row).status === 'low_restock'
                                                  ? 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200 border border-rose-300'
                                                  : (evalStock(row).status === 'approaching_low'
                                                      ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200 border border-amber-300'
                                                      : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300')"
                                              x-text="evalStock(row).label"></span>
                                    </div>
                                </td>
                                <td class="py-2.5 px-2 align-top min-w-[140px]">
                                    <input type="text" :name="'entries[' + idx + '][remarks]'" x-model="row.remarks"
                                           placeholder="Action / order note..." class="form-input text-[11px] py-1">
                                </td>
                                <td class="py-2.5 px-2 text-right align-top">
                                    <button type="submit"
                                            :form="'archive-item-' + row.id"
                                            onclick="return confirm('Remove this item from the active weekly checklist?')"
                                            class="text-rose-500 hover:text-rose-700 p-1 rounded cursor-pointer"
                                            title="Remove from active checklist">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        @endif
    </form>

    {{-- Weekly Inventory Checkup Reports History --}}
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="text-sm font-black text-slate-900 dark:text-white flex items-center gap-2">
                <i data-lucide="history" class="w-4 h-4 text-[var(--color-primary)]"></i>
                <span x-text="$store.app.t('weekly_inventory_reports', 'Weekly Inventory Checkup Reports')">Weekly Inventory Checkup Reports</span>
            </h2>
            <span class="text-xs font-mono text-slate-500">{{ $recentCheckups->count() }} report(s)</span>
        </div>

        @if($recentCheckups->isEmpty())
            <p class="text-xs text-slate-500 py-4 text-center">No weekly inventory checkup reports submitted yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-xs border-collapse">
                    <thead>
                        <tr class="border-y border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 text-left text-[11px] font-extrabold uppercase text-slate-500">
                            <th class="py-2 px-3">Report Code</th>
                            <th class="py-2 px-3">Week Period</th>
                            <th class="py-2 px-3">Date &amp; Lead Staff</th>
                            <th class="py-2 px-3 text-center">Verified</th>
                            <th class="py-2 px-3 text-center">Expired / &lt;2 Mo</th>
                            <th class="py-2 px-3 text-center">Restock Needed</th>
                            <th class="py-2 px-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach($recentCheckups as $rep)
                            <tr>
                                <td class="py-2.5 px-3 font-mono font-bold text-slate-900 dark:text-white">{{ $rep->report_code }}</td>
                                <td class="py-2.5 px-3 font-semibold text-slate-700 dark:text-slate-200">{{ $rep->week_label }}</td>
                                <td class="py-2.5 px-3 text-slate-500">
                                    {{ $rep->checkup_date->toDateString() }} &bull; {{ $rep->lead_staff_name }}
                                </td>
                                <td class="py-2.5 px-3 text-center font-mono font-bold text-emerald-700 dark:text-emerald-300">
                                    {{ $rep->verified_items_count }}/{{ $rep->total_items_checked }}
                                </td>
                                <td class="py-2.5 px-3 text-center">
                                    @if(($rep->expired_count + $rep->expiring_soon_count) > 0)
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200">
                                            {{ $rep->expired_count }} exp / {{ $rep->expiring_soon_count }} &lt;2mo
                                        </span>
                                    @else
                                        <span class="text-emerald-600 font-semibold">0</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-center">
                                    @if($rep->low_stock_count > 0)
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200">
                                            {{ $rep->low_stock_count }} Order
                                        </span>
                                    @else
                                        <span class="text-emerald-600 font-semibold">OK</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-right space-x-1 whitespace-nowrap">
                                    <a href="{{ route('lab.inventory-checkup.show', $rep) }}" class="btn btn-secondary btn-xs">View</a>
                                    <a href="{{ route('lab.inventory-checkup.print', $rep) }}" target="_blank" class="btn btn-secondary btn-xs">Print</a>
                                    <a href="{{ route('lab.inventory-checkup.download', $rep) }}" class="btn btn-primary btn-xs">PDF</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
