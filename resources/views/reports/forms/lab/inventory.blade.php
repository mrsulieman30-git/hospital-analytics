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
                <button type="button" @click="submitAndApprove()" :disabled="alreadySubmitted" data-submitted-frozen="1"
                        class="btn btn-primary btn-xs py-1.5 px-3 font-bold"
                        :class="alreadySubmitted ? 'opacity-50 cursor-not-allowed' : ''"
                        :title="alreadySubmitted ? 'Already submitted — frozen to prevent duplicate submissions' : 'Submit official report for Analytics Audit'">
                    <i :data-lucide="alreadySubmitted ? 'lock' : 'send'" class="w-3.5 h-3.5"></i>
                    <span x-text="alreadySubmitted ? 'Already Submitted' : 'Submit Report'">Submit Report</span>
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
