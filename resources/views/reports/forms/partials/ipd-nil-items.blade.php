{{-- Reusable Inpatient (IPD) Section D: NIL / Out-of-Stock Items (Item, Unit, Qty + Reusable Saved Catalog) --}}
<div class="paper-section space-y-3" data-nil-section="ipd">
    <div class="paper-section-header flex flex-wrap items-center justify-between gap-2">
        <span class="text-xs font-bold uppercase tracking-wider text-[var(--hc-text)]">
            SECTION D — IPD NIL / OUT-OF-STOCK ITEMS REGISTER (ITEM, UNIT &amp; QTY)
        </span>
        <div class="flex items-center gap-2 text-[11px] font-mono">
            <span class="px-2 py-0.5 rounded-full bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] font-semibold text-[var(--hc-text)]"
                  x-text="nilItems.length + ' NIL Item' + (nilItems.length === 1 ? '' : 's')"></span>
            <span class="text-[var(--hc-text-muted)] hidden sm:inline"
                  x-text="nilCatalog.length + ' saved preset(s)'"></span>
        </div>
    </div>

    {{-- Feedback / Validation --}}
    <template x-if="nilError">
        <div class="px-3 py-2 rounded-lg border border-rose-400 bg-rose-50 dark:bg-rose-950/40 text-xs font-semibold text-rose-700 dark:text-rose-300 flex items-center justify-between">
            <span x-text="nilError"></span>
            <button type="button" @click="nilError = ''" class="font-bold cursor-pointer">&times;</button>
        </div>
    </template>
    <template x-if="nilSavedNotice">
        <div class="px-3 py-1.5 rounded-lg border border-emerald-400/50 bg-emerald-500/10 text-xs font-semibold text-emerald-700 dark:text-emerald-300 flex items-center justify-between">
            <span class="flex items-center gap-1.5">
                <i data-lucide="check-circle-2" class="w-3.5 h-3.5 shrink-0"></i>
                <span x-text="nilSavedNotice"></span>
            </span>
            <button type="button" @click="nilSavedNotice = ''" class="font-bold cursor-pointer">&times;</button>
        </div>
    </template>

    {{-- Clean Entry Composer (Saved Selector + Custom Input + Auto-Filled Unit + Qty) --}}
    <div class="p-3 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] space-y-2.5">
        <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-end text-xs">
            {{-- Select Saved Item (Auto-sets Item & Saved Unit) --}}
            <div class="md:col-span-4" x-show="nilCatalog.length > 0">
                <label class="block text-[10px] font-bold uppercase tracking-wider text-[var(--hc-text-muted)] mb-1">
                    Select Saved Item
                </label>
                <select x-model="nilSelectedCatalogItem"
                        @change="onSelectSavedNilItem($event.target.value)"
                        class="hc-input hc-select text-xs py-1.5 px-2.5 w-full bg-[var(--hc-surface)]">
                    <option value="">— Choose saved item (auto-fills unit) —</option>
                    <template x-for="entry in nilCatalog" :key="'cat-opt-'+entry.item">
                        <option :value="entry.item" x-text="entry.item + ' (' + entry.unit + ')'"></option>
                    </template>
                </select>
            </div>

            {{-- Or Type / Edit Item Name --}}
            <div :class="nilCatalog.length > 0 ? 'md:col-span-4' : 'md:col-span-6'">
                <label class="block text-[10px] font-bold uppercase tracking-wider text-[var(--hc-text-muted)] mb-1">
                    Item Name *
                </label>
                <input type="text"
                       x-ref="ipdNilItemInput"
                       :value="nilDraft.item"
                       @input="onNilItemInput($event.target.value)"
                       @keydown.enter.prevent="addNilItem()"
                       list="ipd-nil-catalog-datalist"
                       placeholder="e.g. Cannula 20G, Normal Saline 0.9%..."
                       class="hc-input text-xs py-1.5 px-2.5 w-full bg-[var(--hc-surface)]">
                <datalist id="ipd-nil-catalog-datalist">
                    <template x-for="entry in nilCatalog" :key="'dl-'+entry.item">
                        <option :value="entry.item"></option>
                    </template>
                </datalist>
            </div>

            {{-- Unit (Auto-filled on selection, saved for next time) --}}
            <div :class="nilCatalog.length > 0 ? 'md:col-span-2' : 'md:col-span-3'">
                <label class="block text-[10px] font-bold uppercase tracking-wider text-[var(--hc-text-muted)] mb-1">
                    Unit *
                </label>
                <input type="text"
                       x-model="nilDraft.unit"
                       @keydown.enter.prevent="addNilItem()"
                       list="ipd-nil-unit-datalist"
                       placeholder="Box / Pcs"
                       class="hc-input text-xs py-1.5 px-2.5 w-full bg-[var(--hc-surface)] font-semibold">
                <datalist id="ipd-nil-unit-datalist">
                    <template x-for="u in nilUnitOptions" :key="'u-opt-'+u">
                        <option :value="u"></option>
                    </template>
                </datalist>
            </div>

            {{-- Qty --}}
            <div class="md:col-span-1">
                <label class="block text-[10px] font-bold uppercase tracking-wider text-[var(--hc-text-muted)] mb-1 text-center">
                    Qty
                </label>
                <input type="number"
                       x-ref="ipdNilQtyInput"
                       min="0"
                       x-model.number="nilDraft.qty"
                       @keydown.enter.prevent="addNilItem()"
                       class="hc-input text-xs py-1.5 px-2 w-full text-center font-mono font-bold bg-[var(--hc-surface)]">
            </div>

            {{-- Add + Auto-Save Button --}}
            <div class="md:col-span-1 flex justify-end">
                <button type="button"
                        @click="addNilItem()"
                        class="btn btn-primary btn-xs w-full py-2 px-3 text-xs font-bold cursor-pointer justify-center">
                    <span>+ Add</span>
                </button>
            </div>
        </div>
        <p class="text-[10px] text-[var(--hc-text-muted)]">
            Added items and units are automatically saved for one-click selection on future IPD reports and included in A4 Print &amp; PDF exports.
        </p>
    </div>

    {{-- Logged NIL Items Table --}}
    <template x-if="nilItems.length > 0">
        <div class="overflow-x-auto border border-[var(--hc-border)] rounded-xl">
            <table class="w-full text-xs text-left border-collapse">
                <thead class="bg-[var(--hc-surface-alt)] text-[10px] uppercase tracking-wider text-[var(--hc-text-muted)] border-b border-[var(--hc-border)]">
                    <tr>
                        <th class="px-3 py-2 w-10">#</th>
                        <th class="px-3 py-2">Item Description</th>
                        <th class="px-3 py-2 w-36">Unit</th>
                        <th class="px-3 py-2 w-28 text-center">Qty Needed</th>
                        <th class="px-3 py-2 w-16 text-right">Remove</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[var(--hc-border)] bg-[var(--hc-surface)]">
                    <template x-for="(row, idx) in nilItems" :key="'nil-row-'+idx">
                        <tr class="hover:bg-[var(--hc-surface-alt)]/50 transition">
                            <td class="px-3 py-2 font-mono text-[var(--hc-text-muted)] font-bold" x-text="idx + 1"></td>
                            <td class="px-3 py-2">
                                <input type="text"
                                       x-model="row.item"
                                       @change="updateNilItemRow(row)"
                                       class="w-full bg-transparent border-0 text-xs font-semibold text-[var(--hc-text)] focus:outline-none">
                            </td>
                            <td class="px-3 py-2">
                                <input type="text"
                                       x-model="row.unit"
                                       list="ipd-nil-unit-datalist"
                                       @change="updateNilItemRow(row)"
                                       class="hc-input text-xs py-1 px-2 w-full font-medium">
                            </td>
                            <td class="px-3 py-2 text-center">
                                <input type="number"
                                       min="0"
                                       x-model.number="row.qty"
                                       @input="updateNilItemRow(row)"
                                       class="hc-input text-xs py-1 px-2 w-20 text-center font-mono font-bold">
                            </td>
                            <td class="px-3 py-2 text-right">
                                <button type="button"
                                        @click="removeNilItem(idx)"
                                        class="px-2 py-1 rounded text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40 font-bold cursor-pointer"
                                        title="Remove item">
                                    &times;
                                </button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </template>

    <template x-if="nilItems.length === 0">
        <div class="text-[11px] text-[var(--hc-text-muted)] italic px-1">
            No NIL / stock-out items logged yet for this report.
        </div>
    </template>
</div>
