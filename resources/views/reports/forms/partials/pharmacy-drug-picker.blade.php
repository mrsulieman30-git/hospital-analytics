<div x-data="{
        open: false,
        query: '',
        activeIdx: 0,
        get matches() {
            return smartFilterDrugs({{ $catalogVar }}, this.query);
        },
        get hasExactMatch() {
            const q = (this.query || '').trim().toLowerCase();
            if (!q) return true;
            return {{ $catalogVar }}.some(item => String(item).trim().toLowerCase() === q);
        },
        openPicker() {
            this.open = true;
            this.query = '';
            this.activeIdx = 0;
            this.$nextTick(() => {
                if (this.$refs.searchInput) this.$refs.searchInput.focus();
                requestAnimationFrame(() => {
                    if (this.$refs.searchInput) this.$refs.searchInput.focus();
                });
                if (window.refreshIcons) window.refreshIcons();
            });
        },
        closePicker() {
            this.open = false;
            this.query = '';
            this.activeIdx = 0;
        },
        choose(drug) {
            if (!drug) return;
            addDrugToReportAndCatalog('{{ $optionType }}', drug, false);
            this.closePicker();
        },
        createFromQuery() {
            const val = (this.query || '').trim();
            if (!val) return;
            addDrugToReportAndCatalog('{{ $optionType }}', val, true);
            this.closePicker();
        },
        moveDown() {
            if (this.matches.length === 0) return;
            this.activeIdx = (this.activeIdx + 1) % this.matches.length;
        },
        moveUp() {
            if (this.matches.length === 0) return;
            this.activeIdx = (this.activeIdx - 1 + this.matches.length) % this.matches.length;
        },
        selectOnEnter() {
            if (this.matches.length > 0) {
                const chosen = this.matches[this.activeIdx] || this.matches[0];
                this.choose(chosen);
            } else if ((this.query || '').trim()) {
                this.createFromQuery();
            }
        }
     }"
     @keydown.escape.window="if (open) closePicker()"
     @click.outside="closePicker()"
     class="relative">

    <button type="button"
            @click="open ? closePicker() : openPicker()"
            class="hc-input hc-select text-[11px] w-full py-1.5 text-left flex items-center justify-between gap-2 cursor-pointer">
        <span class="truncate text-[var(--hc-text-muted)]">{{ $placeholder }}</span>
    </button>

    <div x-show="open"
         x-cloak
         x-transition:enter="transition ease-out duration-100"
         x-transition:enter-start="opacity-0 -translate-y-1 scale-95"
         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
         class="absolute left-0 right-0 mt-1 z-40 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface)] shadow-xl overflow-hidden">

        <div class="p-1.5 border-b border-[var(--hc-border)] bg-[var(--hc-surface-alt)]">
            <div class="relative">
                <i data-lucide="search" class="w-3.5 h-3.5 absolute left-2.5 top-1/2 -translate-y-1/2 text-[var(--hc-text-muted)]"></i>
                <input x-ref="searchInput"
                       type="text"
                       x-model="query"
                       @input="activeIdx = 0"
                       @keydown.arrow-down.prevent="moveDown()"
                       @keydown.arrow-up.prevent="moveUp()"
                       @keydown.enter.prevent="selectOnEnter()"
                       placeholder="Type name, initials (e.g. aat)..."
                       autocomplete="off"
                       class="hc-input text-[11px] pl-8 pr-6 py-1.5">
                <button type="button"
                        x-show="query"
                        @click="query = ''; $refs.searchInput.focus()"
                        class="absolute right-2 top-1/2 -translate-y-1/2 text-[var(--hc-text-muted)] hover:text-[var(--hc-text)] text-xs cursor-pointer">&times;</button>
            </div>
        </div>

        <div class="max-h-48 overflow-y-auto divide-y divide-[var(--hc-border)]/50">
            <template x-for="(drug, idx) in matches" :key="'opt-' + drug">
                <button type="button"
                        @click="choose(drug)"
                        @mouseenter="activeIdx = idx"
                        :class="activeIdx === idx ? 'bg-[var(--color-primary)] text-white' : 'text-[var(--hc-text)] hover:bg-[var(--hc-surface-alt)]'"
                        class="w-full px-2.5 py-1.5 text-left text-[11px] font-medium flex items-center justify-between gap-2 transition cursor-pointer">
                    <span class="truncate" x-text="drug"></span>
                    <span x-show="{{ $selectedVar }}.includes(drug)"
                          :class="activeIdx === idx ? 'text-white/80' : 'text-[var(--hc-success)]'"
                          class="text-[10px] font-bold shrink-0">Added</span>
                </button>
            </template>

            <div x-show="matches.length === 0" class="px-3 py-2.5 text-[11px] text-[var(--hc-text-muted)] italic">
                No close match found.
            </div>
        </div>

        <template x-if="(query || '').trim() && !hasExactMatch">
            <button type="button"
                    @click="createFromQuery()"
                    class="w-full px-2.5 py-2 text-left text-[11px] font-bold border-t border-[var(--hc-border)] bg-[var(--hc-surface-alt)] text-[var(--color-primary)] hover:bg-[var(--color-primary)] hover:text-white transition flex items-center gap-1.5 cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0"></i>
                <span class="truncate" x-text="'Add & save \"' + query.trim() + '\" to list'"></span>
            </button>
        </template>
    </div>
</div>
