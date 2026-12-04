{{-- =========================================================================
     TAB 4: LABORATORY INVENTORY & RECEIVED SUPPLIES (SECTION G - MINIMALIST)
     ========================================================================= --}}
<div class="space-y-4">

    {{-- 1. COMPACT HEADER + QUICK SETTINGS --}}
    <div class="hc-card border border-[var(--hc-border)] py-3.5 px-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <span class="hc-badge hc-badge-brand shrink-0">SECTION G — LABORATORY INVENTORY</span>
                <div class="min-w-0">
                    <h3 class="text-sm font-bold tracking-tight text-[var(--hc-text)] truncate">
                        Received Laboratory Reagents &amp; Supplies Register
                    </h3>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <span class="text-xs font-mono font-bold px-2.5 py-1 rounded-full bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-[var(--hc-text)]"
                      x-text="receivedSupplies.length + ' item' + (receivedSupplies.length === 1 ? '' : 's')"></span>

                <a href="{{ route('lab.inventory-checkup.index') }}"
                   class="btn btn-primary btn-xs"
                   title="Open Weekly Inventory Checkup & Expiry/Restock Alerts">
                    <i data-lucide="clipboard-check" class="w-3.5 h-3.5"></i>
                    <span x-text="$store.app.t('weekly_inventory_checkup', 'Weekly Checkup & Alerts')">Weekly Checkup &amp; Alerts</span>
                </a>

                @if(auth()->check() && auth()->user()->isAdmin())
                    <a href="{{ route('settings.forms.edit', 'laboratory') }}"
                       class="btn btn-secondary btn-xs"
                       title="Manage Brands, Categories & Suppliers">
                        <i data-lucide="settings" class="w-3.5 h-3.5"></i>
                        <span class="hidden sm:inline">Lab Settings</span>
                    </a>
                @endif
            </div>
        </div>
    </div>

    {{-- 2. MINIMALIST STAGE: EMPTY BIG "+" BUTTON OR COMPACT LIST + "+" BUTTON --}}
    <div class="hc-card border border-[var(--hc-border)]">

        {{-- Empty State: Prominent Centered Large + Button --}}
        <template x-if="receivedSupplies.length === 0">
            <div class="py-10 px-4 flex flex-col items-center justify-center text-center">
                <button type="button"
                        @click="openSupplyComposer()"
                        class="group flex flex-col items-center gap-3 p-6 rounded-2xl border-2 border-dashed border-[var(--color-primary)]/40 hover:border-[var(--color-primary)] bg-[var(--color-primary)]/[0.03] hover:bg-[var(--color-primary)]/[0.08] transition-all cursor-pointer max-w-sm w-full shadow-xs hover:shadow-md">
                    <span class="w-16 h-16 rounded-2xl bg-[var(--color-primary)] text-white flex items-center justify-center shadow-lg group-hover:scale-105 transition-transform">
                        <span class="text-4xl font-light leading-none select-none">+</span>
                    </span>
                    <div>
                        <div class="text-sm font-bold text-[var(--hc-text)]">Add Received Supply</div>
                        <div class="text-[11px] text-[var(--hc-text-muted)] mt-0.5"
                             x-text="invCatalog.length + ' catalog items · Auto-categorized · Smart autofill'"></div>
                    </div>
                </button>
            </div>
        </template>

        {{-- Populated State: Compact Supplies Table + Prominent Large + Trigger --}}
        <template x-if="receivedSupplies.length > 0">
            <div class="space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-xs font-bold uppercase tracking-wider text-[var(--hc-text-muted)]">
                        Logged Items
                    </span>
                    <button type="button"
                            @click="openSupplyComposer()"
                            class="btn btn-primary btn-sm font-bold shadow-xs px-4 py-2 rounded-xl flex items-center gap-2 cursor-pointer">
                        <span class="text-lg leading-none font-normal">+</span>
                        <span>Add Supply</span>
                    </button>
                </div>

                <div class="overflow-x-auto border border-[var(--hc-border)] rounded-xl">
                    <table class="w-full text-xs text-left border-collapse">
                        <thead class="bg-[var(--hc-surface-alt)] text-[10px] uppercase tracking-wider text-[var(--hc-text-muted)] border-b border-[var(--hc-border)]">
                            <tr>
                                <th class="px-3 py-2 font-bold">#</th>
                                <th class="px-3 py-2 font-bold">Item &amp; Brand</th>
                                <th class="px-3 py-2 font-bold">Category</th>
                                <th class="px-3 py-2 font-bold text-center">Qty</th>
                                <th class="px-3 py-2 font-bold">Lot &amp; Expiry</th>
                                <th class="px-3 py-2 font-bold">Supplier &amp; Invoice</th>
                                <th class="px-3 py-2 font-bold">Status</th>
                                <th class="px-3 py-2 font-bold text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--hc-border)] bg-[var(--hc-surface)]">
                            <template x-for="(inv, idx) in receivedSupplies" :key="'inv-row-'+idx">
                                <tr class="hover:bg-[var(--hc-surface-alt)]/50 transition">
                                    <td class="px-3 py-2.5 font-mono text-[11px] font-bold text-[var(--hc-text-muted)]" x-text="idx + 1"></td>
                                    <td class="px-3 py-2.5">
                                        <div class="font-bold text-[var(--hc-text)]" x-text="inv.item_name"></div>
                                        <div class="text-[11px] text-[var(--hc-text-muted)] flex flex-wrap items-center gap-1.5 mt-0.5">
                                            <span class="font-semibold text-[var(--color-primary)]" x-show="inv.brand" x-text="inv.brand"></span>
                                            <span x-show="inv.brand">&bull;</span>
                                            <span x-text="inv.storage_condition"></span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-[var(--hc-text)]"
                                              x-text="inv.category"></span>
                                    </td>
                                    <td class="px-3 py-2.5 text-center font-mono font-bold text-[var(--hc-text)] whitespace-nowrap">
                                        <span x-text="inv.quantity"></span>
                                        <span class="text-[10px] font-normal text-[var(--hc-text-muted)]" x-text="inv.unit"></span>
                                    </td>
                                    <td class="px-3 py-2.5 font-mono text-[11px]">
                                        <div class="font-bold text-[var(--hc-text)]" x-text="inv.lot_number || '—'"></div>
                                        <div class="text-[10px] text-[var(--hc-text-muted)]" x-text="inv.expiry_date || 'No expiry'"></div>
                                    </td>
                                    <td class="px-3 py-2.5 text-[11px]">
                                        <div class="font-semibold text-[var(--hc-text)]" x-text="inv.supplier_name || '—'"></div>
                                        <div class="text-[10px] text-[var(--hc-text-muted)] flex flex-wrap gap-1.5">
                                            <span x-show="inv.supplier_representative" x-text="inv.supplier_representative"></span>
                                            <span x-show="inv.invoice_po_ref" class="font-mono font-semibold text-[var(--hc-text)]" x-text="inv.invoice_po_ref"></span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold"
                                              :class="inv.acceptance_status === 'Accepted & Stocked'
                                                  ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'
                                                  : (inv.acceptance_status === 'Rejected & Returned'
                                                      ? 'bg-rose-500/10 text-rose-600 dark:text-rose-400'
                                                      : 'bg-amber-500/10 text-amber-600 dark:text-amber-400')"
                                              x-text="inv.acceptance_status"></span>
                                    </td>
                                    <td class="px-3 py-2.5 text-right whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1">
                                            <button type="button" @click="editSupplyFromList(idx)" class="btn btn-secondary btn-xs px-2 py-1">Edit</button>
                                            <button type="button" @click="duplicateSupply(idx)" class="btn btn-secondary btn-xs px-2 py-1">Clone</button>
                                            <button type="button" @click="removeReceivedSupply(idx)" class="btn btn-danger btn-xs px-2 py-1">&times;</button>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                {{-- Large Secondary + Button Below List for Rapid Multi-Item Add --}}
                <button type="button"
                        @click="openSupplyComposer()"
                        class="w-full py-3 rounded-xl border border-dashed border-[var(--color-primary)]/40 hover:border-[var(--color-primary)] bg-[var(--color-primary)]/[0.02] hover:bg-[var(--color-primary)]/[0.07] transition flex items-center justify-center gap-2 text-xs font-bold text-[var(--color-primary)] cursor-pointer">
                    <span class="w-6 h-6 rounded-lg bg-[var(--color-primary)] text-white flex items-center justify-center text-base leading-none">+</span>
                    <span>Add Another Item</span>
                </button>
            </div>
        </template>
    </div>

    {{-- 2.5. LIVE LAB SUPPLIES STATUS REGISTER (NIL & ORDERED ITEMS — WAITING vs SUPPLIED) --}}
    <div x-data="{
            supplyOrders: @json(array_values($labSupplyOrders ?? []), JSON_UNESCAPED_SLASHES),
            orderFilter: 'all',
            activeOrder: null,
            recvQty: 1,
            recvLot: '',
            recvExpiry: '',
            recvSaving: false,
            get filteredOrders() {
                return (this.supplyOrders || []).filter(o => {
                    if (this.orderFilter === 'waiting') return o.status === 'waiting';
                    if (this.orderFilter === 'supplied') return o.status === 'supplied';
                    return true;
                });
            },
            startReceive(ord) {
                this.activeOrder = ord;
                this.recvQty = ord.ordered_quantity || 1;
                this.recvLot = ord.lot_number || '';
                this.recvExpiry = ord.expiry_date || '';
            },
            async confirmReceive() {
                if (!this.activeOrder || this.recvSaving) return;
                this.recvSaving = true;
                try {
                    const res = await fetch('/laboratory/inventory-checkup/supply-orders/' + this.activeOrder.id + '/receive', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || @json(csrf_token()),
                        },
                        body: JSON.stringify({
                            received_quantity: this.recvQty,
                            lot_number: this.recvLot,
                            expiry_date: this.recvExpiry,
                        }),
                    });
                    const data = await res.json();
                    if (res.ok && data?.ok && data.order) {
                        const idx = this.supplyOrders.findIndex(x => x.id === data.order.id);
                        if (idx >= 0) {
                            this.supplyOrders[idx] = {
                                ...this.supplyOrders[idx],
                                status: 'supplied',
                                lot_number: data.order.lot_number,
                                expiry_date: data.order.expiry_date ? String(data.order.expiry_date).substring(0, 10) : '',
                                received_quantity: data.order.received_quantity,
                                supplied_by: data.order.supplied_by,
                                supplied_at: 'Just now',
                            };
                        }
                        this.activeOrder = null;
                    }
                } finally {
                    this.recvSaving = false;
                }
            }
         }"
         class="hc-card border border-[var(--hc-border)] space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h4 class="text-xs font-black uppercase tracking-wider text-[var(--hc-text)] flex items-center gap-2">
                    <i data-lucide="clipboard-list" class="w-4 h-4 text-[var(--color-primary)]"></i>
                    <span x-text="$store.app.t('lab_supply_waiting_list', 'NIL & Ordered Supplies Status (Waiting vs Supplied)')">
                        NIL &amp; Ordered Supplies Status (Waiting vs Supplied)
                    </span>
                </h4>
                <p class="text-[11px] text-[var(--hc-text-muted)] mt-0.5">
                    Verify from your bench whether NIL-reported or ordered supplies have been delivered.
                </p>
            </div>
            <div class="flex items-center gap-1.5 text-[11px] font-bold">
                <button type="button" @click="orderFilter = 'all'" class="px-2 py-0.5 rounded-md border cursor-pointer"
                        :class="orderFilter === 'all' ? 'bg-[var(--color-primary)] text-white border-[var(--color-primary)]' : 'bg-[var(--hc-surface-alt)] border-[var(--hc-border)] text-[var(--hc-text-muted)]'">All (<span x-text="supplyOrders.length"></span>)</button>
                <button type="button" @click="orderFilter = 'waiting'" class="px-2 py-0.5 rounded-md border cursor-pointer"
                        :class="orderFilter === 'waiting' ? 'bg-amber-500 text-slate-950 border-amber-500' : 'bg-[var(--hc-surface-alt)] border-[var(--hc-border)] text-[var(--hc-text-muted)]'">Waiting</button>
                <button type="button" @click="orderFilter = 'supplied'" class="px-2 py-0.5 rounded-md border cursor-pointer"
                        :class="orderFilter === 'supplied' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-[var(--hc-surface-alt)] border-[var(--hc-border)] text-[var(--hc-text-muted)]'">Supplied</button>
            </div>
        </div>

        <template x-if="filteredOrders.length === 0">
            <div class="py-4 text-center text-xs text-[var(--hc-text-muted)]">
                No NIL or ordered supply requests currently in this view.
            </div>
        </template>

        <template x-if="filteredOrders.length > 0">
            <div class="overflow-x-auto border border-[var(--hc-border)] rounded-xl">
                <table class="w-full text-xs text-left border-collapse">
                    <thead class="bg-[var(--hc-surface-alt)] text-[10px] uppercase tracking-wider text-[var(--hc-text-muted)] border-b border-[var(--hc-border)]">
                        <tr>
                            <th class="px-3 py-2 font-bold">Item &amp; Source</th>
                            <th class="px-3 py-2 font-bold">Status</th>
                            <th class="px-3 py-2 font-bold">Lot &amp; Expiry</th>
                            <th class="px-3 py-2 font-bold">Qty &amp; Received By</th>
                            <th class="px-3 py-2 font-bold text-right">Update</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--hc-border)]">
                        <template x-for="ord in filteredOrders" :key="'secg-ord-' + ord.id">
                            <tr>
                                <td class="px-3 py-2 font-semibold text-[var(--hc-text)]">
                                    <span x-text="ord.item_name"></span>
                                    <span class="ml-1.5 text-[10px] px-1.5 py-0.2 rounded bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300"
                                          x-text="ord.source === 'nil_report' ? 'NIL' : (ord.source === 'low_stock' ? 'Low Stock' : 'Ordered')"></span>
                                </td>
                                <td class="px-3 py-2">
                                    <span x-show="ord.status === 'waiting'" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500 text-slate-950">WAITING</span>
                                    <span x-show="ord.status === 'supplied'" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-600 text-white">SUPPLIED</span>
                                </td>
                                <td class="px-3 py-2 font-mono text-[11px]">
                                    <span x-text="ord.lot_number ? ('Lot: ' + ord.lot_number) : '—'"></span>
                                    <span x-show="ord.expiry_date" class="text-[var(--hc-text-muted)] ml-1" x-text="'Exp: ' + ord.expiry_date"></span>
                                </td>
                                <td class="px-3 py-2 text-[11px]">
                                    <span x-text="(ord.received_quantity || ord.ordered_quantity) + ' ' + ord.unit"></span>
                                    <span x-show="ord.supplied_by" class="text-emerald-600 ml-1" x-text="'(' + ord.supplied_by + ')'"></span>
                                </td>
                                <td class="px-3 py-2 text-right">
                                    <button type="button" x-show="ord.status === 'waiting'" @click="startReceive(ord)"
                                            class="btn btn-primary btn-xs">Mark Received</button>
                                    <span x-show="ord.status === 'supplied'" class="text-[10px] font-bold text-emerald-600">In Stock</span>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </template>

        <div x-show="activeOrder" x-cloak class="p-3 rounded-xl bg-amber-50/70 dark:bg-amber-950/25 border border-amber-300 dark:border-amber-800 space-y-2">
            <div class="text-xs font-bold text-slate-900 dark:text-white flex items-center justify-between">
                <span x-text="'Mark Received: ' + (activeOrder?.item_name || '')"></span>
                <button type="button" @click="activeOrder = null" class="text-slate-400 hover:text-slate-600">&times;</button>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-2">
                <input type="number" step="0.01" min="0.01" x-model="recvQty" placeholder="Qty Received" class="form-input text-xs font-mono">
                <input type="text" x-model="recvLot" placeholder="Lot #" class="form-input text-xs font-mono">
                <input type="date" x-model="recvExpiry" class="form-input text-xs font-mono">
                <button type="button" @click="confirmReceive()" :disabled="recvSaving" class="btn btn-primary btn-xs font-bold">
                    <span x-text="recvSaving ? 'Updating...' : 'Confirm Supplied'"></span>
                </button>
            </div>
        </div>
    </div>

    {{-- 3. COMPACT FOOTER WITH EXPANDABLE REPORTING HELP --}}
    <div class="hc-card bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] py-3 px-4 space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <button type="button"
                    @click="invReportingGuideOpen = !invReportingGuideOpen"
                    class="inline-flex items-center gap-1.5 text-xs font-semibold text-[var(--hc-text-muted)] hover:text-[var(--hc-text)] cursor-pointer">
                <i data-lucide="help-circle" class="w-3.5 h-3.5 text-[var(--color-primary)]"></i>
                <span>How inventory reporting works</span>
                <i data-lucide="chevron-down" class="w-3.5 h-3.5 transition-transform" :class="invReportingGuideOpen ? 'rotate-180' : ''"></i>
            </button>

            <div class="flex items-center gap-2">
                <button type="button" @click="openA4Preview = true" class="btn btn-secondary btn-xs py-1.5 px-3" title="Preview A4 report without saving">
                    <i data-lucide="eye" class="w-3.5 h-3.5"></i>
                    <span>Preview</span>
                </button>
                <button type="button" @click="saveDraft()" class="btn btn-secondary btn-xs py-1.5 px-3">
                    <i data-lucide="save" class="w-3.5 h-3.5"></i>
                    <span>Save Draft</span>
                </button>
                <button type="button" @click="submitAndApprove()" :disabled="!isEditMode && alreadySubmitted" :data-submitted-frozen="(!isEditMode && alreadySubmitted) ? '1' : null"
                        class="btn btn-primary btn-xs py-1.5 px-3 font-bold"
                        :class="(!isEditMode && alreadySubmitted) ? 'opacity-50 cursor-not-allowed' : ''"
                        :title="isEditMode ? ((isApprovedReport && !canDirectApprove) ? 'Submit proposed update for Admin approval' : 'Save and update this report') : (alreadySubmitted ? 'Already submitted — frozen to prevent duplicate submissions' : 'Submit official report for Analytics Audit')">
                    <i :data-lucide="(!isEditMode && alreadySubmitted) ? 'lock' : 'send'" class="w-3.5 h-3.5"></i>
                    <span x-text="isEditMode ? ((isApprovedReport && !canDirectApprove) ? 'Submit Update (Approval)' : 'Update') : (alreadySubmitted ? 'Already Submitted' : 'Submit Report')">Submit Report</span>
                </button>
            </div>
        </div>

        <div x-show="invReportingGuideOpen" x-cloak
             class="pt-2.5 border-t border-[var(--hc-border)] text-[11px] text-[var(--hc-text-muted)] leading-relaxed">
            Every item you add via <strong>+ Add Supply</strong> is saved to <strong>Section G</strong> of today's Daily Lab Report (<code>ANL-LAB-04</code>).
            Changes autosave automatically, or click <strong>Preview</strong> to inspect without saving, <strong>Save Draft</strong> to save now, or <strong>Submit Report</strong> to finalize for Analytics &amp; A4 PDF printing.
        </div>
    </div>

</div>
