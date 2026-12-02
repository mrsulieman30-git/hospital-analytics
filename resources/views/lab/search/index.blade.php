@extends('layouts.app')

@section('content')
<script>
function labSearchConsole() {
    const initial = @json($initialPayload, JSON_UNESCAPED_SLASHES);
    return {
        query: initial.query || '',
        division: initial.division || 'qc', // Defaults strictly to QC & Std Readings
        qcFocus: initial.qc_focus || 'std_readings',
        dateFrom: initial.date_from || '',
        dateTo: initial.date_to || '',
        results: initial.results || [],
        counts: initial.counts || { all: 0, qc: 0, operations: 0, inventory: 0, daily_tests: 0 },
        totalMatches: initial.total_matches || 0,
        loading: false,
        debounceTimer: null,
        abortCtrl: null,

        quickExamples: [
            { label: 'Std ~ 0.38', q: '0.38', division: 'qc' },
            { label: 'Glucse (Typo)', q: 'glcose', division: 'qc' },
            { label: 'Creatinine', q: 'cretnin', division: 'qc' },
            { label: 'Mindray BA 88A', q: 'mindray', division: 'qc' },
            { label: 'Skewing Pattern', q: 'skew', division: 'qc' },
            { label: 'Incomplete Tests', q: 'pending', division: 'operations' },
            { label: 'Reagents & Lots', q: 'reag', division: 'inventory' }
        ],

        applyExample(ex) {
            this.division = ex.division;
            this.query = ex.q;
            this.fetchResults();
        },

        setDivision(div) {
            this.division = div;
            this.fetchResults();
        },

        onSearchInput() {
            clearTimeout(this.debounceTimer);
            this.debounceTimer = setTimeout(() => {
                this.fetchResults();
            }, 180);
        },

        clearFilters() {
            this.query = '';
            this.division = 'qc';
            this.qcFocus = 'std_readings';
            this.dateFrom = '';
            this.dateTo = '';
            this.fetchResults();
        },

        async fetchResults() {
            if (this.abortCtrl) {
                this.abortCtrl.abort();
            }
            this.abortCtrl = new AbortController();
            this.loading = true;

            const params = new URLSearchParams({
                q: this.query || '',
                division: this.division || 'qc',
                qc_focus: this.qcFocus || 'std_readings'
            });
            if (this.dateFrom) params.set('date_from', this.dateFrom);
            if (this.dateTo) params.set('date_to', this.dateTo);

            try {
                const res = await fetch(`{{ route('lab.search.query') }}?${params.toString()}`, {
                    signal: this.abortCtrl.signal,
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });
                if (res.ok) {
                    const data = await res.json();
                    this.results = data.results || [];
                    this.counts = data.counts || this.counts;
                    this.totalMatches = data.total_matches || 0;
                }
            } catch (e) {
                if (e.name !== 'AbortError') {
                    console.error('Lab search console error:', e);
                }
            } finally {
                this.loading = false;
                this.$nextTick(() => window.lucide?.createIcons());
            }
        },

        toneClasses(tone) {
            if (tone === 'emerald') return 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30';
            if (tone === 'amber') return 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30';
            if (tone === 'rose') return 'bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-500/30';
            return 'bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-500/30';
        },

        divisionPillClass(div) {
            if (div === 'qc') return 'bg-purple-500/15 text-purple-700 dark:text-purple-300';
            if (div === 'operations') return 'bg-amber-500/15 text-amber-700 dark:text-amber-300';
            if (div === 'inventory') return 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300';
            return 'bg-blue-500/15 text-blue-700 dark:text-blue-300';
        }
    };
}
</script>

<div x-data="labSearchConsole()" class="max-w-7xl mx-auto space-y-5">

    {{-- Top Navigation Header --}}
    <div class="hc-card p-4 lg:p-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-[var(--color-primary)] text-white flex items-center justify-center shrink-0 shadow-xs">
                <i data-lucide="search" class="w-5 h-5"></i>
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="hc-badge hc-badge-brand font-mono font-bold text-xs">LAB-SEARCH-01</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-500/15 text-purple-700 dark:text-purple-300 border border-purple-500/30">
                        Close-Match Engine &bull; Default: QC Standard Readings
                    </span>
                </div>
                <h1 class="text-base lg:text-lg font-bold text-[var(--hc-text)] mt-1">
                    Laboratory Department Search Console
                </h1>
                <p class="text-xs text-[var(--hc-text-muted)]">
                    Search across <strong>QC Std Readings</strong>, <strong>Operations</strong>, <strong>Inventory</strong>, and <strong>Daily Diagnostic Tests</strong> with fuzzy typo tolerance &amp; numeric proximity matching.
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="{{ route('reports.create', ['department' => 'laboratory']) }}" class="btn btn-secondary btn-xs py-1.5 px-3">
                <i data-lucide="clipboard-list" class="w-3.5 h-3.5"></i>
                <span>Daily Lab Form</span>
            </a>
            <a href="{{ route('lab.qc.index') }}" class="btn btn-secondary btn-xs py-1.5 px-3">
                <i data-lucide="shield-check" class="w-3.5 h-3.5 text-purple-500"></i>
                <span>Standalone QC Portal</span>
            </a>
            <a href="{{ route('lab.qc.master') }}" class="btn btn-primary btn-xs py-1.5 px-3">
                <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i>
                <span>Master QC Report</span>
            </a>
        </div>
    </div>

    {{-- Spotlight Close-Match Search Bar & Division Filters --}}
    <div class="hc-card p-4 lg:p-5 space-y-4 border border-[var(--hc-border)]">

        {{-- Search Input + Optional Dates + QC Focus --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-3 items-center">
            <div class="lg:col-span-6 relative">
                <i data-lucide="search" class="w-4 h-4 text-[var(--hc-text-muted)] absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                <input type="text"
                       x-model="query"
                       @input="onSearchInput()"
                       @keydown.enter.prevent="fetchResults()"
                       placeholder="Search QC Std reading (e.g. 0.38, glcose, mindry), reagent, patient ID, lot #..."
                       class="hc-input w-full pl-10 pr-20 py-2.5 text-sm font-medium">
                <div class="absolute right-2.5 top-1/2 -translate-y-1/2 flex items-center gap-1.5">
                    <span x-show="loading" x-cloak class="text-[11px] font-mono text-[var(--color-primary)]">Searching...</span>
                    <button type="button" x-show="query" x-cloak @click="query = ''; fetchResults();"
                            class="px-2 py-0.5 rounded bg-[var(--hc-surface-alt)] text-[11px] font-bold text-[var(--hc-text-muted)] hover:text-[var(--hc-text)] cursor-pointer">
                        Clear
                    </button>
                </div>
            </div>

            <div class="lg:col-span-2" x-show="division === 'qc' || division === 'all'">
                <select x-model="qcFocus" @change="fetchResults()" class="hc-input hc-select w-full text-xs font-semibold py-2.5">
                    <option value="std_readings">Focus: QC Std Readings</option>
                    <option value="all_qc">Focus: Full QC Notes &amp; Trends</option>
                </select>
            </div>

            <div class="lg:col-span-4 flex flex-wrap sm:flex-nowrap items-center gap-2">
                <input type="date" x-model="dateFrom" @change="fetchResults()" class="hc-input text-xs py-2 w-full" title="From Date">
                <span class="text-xs text-[var(--hc-text-muted)] font-bold">to</span>
                <input type="date" x-model="dateTo" @change="fetchResults()" class="hc-input text-xs py-2 w-full" title="To Date">
                <button type="button" @click="clearFilters()" class="btn btn-secondary btn-xs py-2 px-2.5 shrink-0" title="Reset to default QC Std search">
                    Reset
                </button>
            </div>
        </div>

        {{-- Division Filter Tabs --}}
        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-[var(--hc-border)]">
            <div class="flex flex-wrap items-center gap-1.5">
                <button type="button" @click="setDivision('qc')"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold flex items-center gap-1.5 transition cursor-pointer"
                        :style="division === 'qc' ? 'background: var(--color-primary); color: #FFFFFF;' : 'background: var(--hc-surface-alt); color: var(--hc-text-muted);'">
                    <i data-lucide="flask-conical" class="w-3.5 h-3.5"></i>
                    <span>QC &amp; Std Readings</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-mono"
                          :class="division === 'qc' ? 'bg-white/20 text-white' : 'bg-[var(--hc-surface)] text-[var(--hc-text)]'"
                          x-text="counts.qc || 0"></span>
                </button>

                <button type="button" @click="setDivision('operations')"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold flex items-center gap-1.5 transition cursor-pointer"
                        :style="division === 'operations' ? 'background: var(--color-primary); color: #FFFFFF;' : 'background: var(--hc-surface-alt); color: var(--hc-text-muted);'">
                    <i data-lucide="clipboard-list" class="w-3.5 h-3.5"></i>
                    <span>Operations</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-mono"
                          :class="division === 'operations' ? 'bg-white/20 text-white' : 'bg-[var(--hc-surface)] text-[var(--hc-text)]'"
                          x-text="counts.operations || 0"></span>
                </button>

                <button type="button" @click="setDivision('inventory')"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold flex items-center gap-1.5 transition cursor-pointer"
                        :style="division === 'inventory' ? 'background: var(--color-primary); color: #FFFFFF;' : 'background: var(--hc-surface-alt); color: var(--hc-text-muted);'">
                    <i data-lucide="package" class="w-3.5 h-3.5"></i>
                    <span>Inventory</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-mono"
                          :class="division === 'inventory' ? 'bg-white/20 text-white' : 'bg-[var(--hc-surface)] text-[var(--hc-text)]'"
                          x-text="counts.inventory || 0"></span>
                </button>

                <button type="button" @click="setDivision('daily_tests')"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold flex items-center gap-1.5 transition cursor-pointer"
                        :style="division === 'daily_tests' ? 'background: var(--color-primary); color: #FFFFFF;' : 'background: var(--hc-surface-alt); color: var(--hc-text-muted);'">
                    <i data-lucide="bar-chart-2" class="w-3.5 h-3.5"></i>
                    <span>Daily Tests</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-mono"
                          :class="division === 'daily_tests' ? 'bg-white/20 text-white' : 'bg-[var(--hc-surface)] text-[var(--hc-text)]'"
                          x-text="counts.daily_tests || 0"></span>
                </button>

                <button type="button" @click="setDivision('all')"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold flex items-center gap-1.5 transition cursor-pointer"
                        :style="division === 'all' ? 'background: var(--color-primary); color: #FFFFFF;' : 'background: var(--hc-surface-alt); color: var(--hc-text-muted);'">
                    <i data-lucide="layers" class="w-3.5 h-3.5"></i>
                    <span>All Divisions</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-mono"
                          :class="division === 'all' ? 'bg-white/20 text-white' : 'bg-[var(--hc-surface)] text-[var(--hc-text)]'"
                          x-text="counts.all || 0"></span>
                </button>
            </div>

            <div class="text-xs text-[var(--hc-text-muted)] font-mono">
                Showing <strong class="text-[var(--hc-text)]" x-text="results.length"></strong> of
                <strong class="text-[var(--hc-text)]" x-text="totalMatches"></strong> close matches
            </div>
        </div>

        {{-- Quick Close-Match Chips --}}
        <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
            <span class="text-[var(--hc-text-muted)] font-semibold mr-1">Try close match:</span>
            <template x-for="ex in quickExamples" :key="ex.label">
                <button type="button" @click="applyExample(ex)"
                        class="px-2.5 py-1 rounded-lg bg-[var(--hc-surface-alt)] hover:bg-[var(--color-primary)]/10 hover:text-[var(--color-primary)] border border-[var(--hc-border)] text-[var(--hc-text)] font-medium transition cursor-pointer"
                        x-text="ex.label"></button>
            </template>
        </div>
    </div>

    {{-- Close-Match Search Results --}}
    <div class="space-y-3">
        <template x-if="results.length === 0 && !loading">
            <div class="hc-card p-10 text-center space-y-2 border border-[var(--hc-border)]">
                <div class="w-12 h-12 rounded-2xl bg-[var(--hc-surface-alt)] mx-auto flex items-center justify-center text-[var(--hc-text-muted)]">
                    <i data-lucide="search-x" class="w-6 h-6"></i>
                </div>
                <h3 class="text-sm font-bold text-[var(--hc-text)]">No close matches found in this division</h3>
                <p class="text-xs text-[var(--hc-text-muted)]">
                    Try switching to <strong>All Divisions</strong>, clearing date filters, or entering a broader partial term / reading.
                </p>
                <div class="pt-2 flex justify-center gap-2">
                    <button type="button" @click="setDivision('all')" class="btn btn-primary btn-xs">Search All Divisions</button>
                    <button type="button" @click="clearFilters()" class="btn btn-secondary btn-xs">Reset Filters</button>
                </div>
            </div>
        </template>

        <template x-for="item in results" :key="item.id">
            <div class="hc-card p-4 border border-[var(--hc-border)] hover:border-[var(--color-primary)]/50 transition space-y-2.5">
                <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-2">
                    <div class="space-y-1 min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider"
                                  :class="divisionPillClass(item.division)"
                                  x-text="item.division_label"></span>
                            <span class="text-[11px] font-semibold text-[var(--hc-text-muted)]" x-text="item.record_type"></span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border"
                                  :class="toneClasses(item.status_tone)"
                                  x-text="item.status_label"></span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-[var(--hc-surface-alt)] text-[var(--color-primary)] border border-[var(--hc-border)]"
                                  x-text="item.match_score + '% match'"></span>
                        </div>
                        <h3 class="text-sm font-bold text-[var(--hc-text)] truncate" x-text="item.title"></h3>
                        <p class="text-xs text-[var(--hc-text-muted)]" x-text="item.subtitle"></p>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <span x-show="item.date" class="text-[11px] font-mono text-[var(--hc-text-muted)]" x-text="item.date"></span>
                        <a :href="item.action_url" class="btn btn-primary btn-xs py-1 px-2.5" x-text="item.action_label || 'Open'"></a>
                        <template x-if="item.secondary_url">
                            <a :href="item.secondary_url" class="btn btn-secondary btn-xs py-1 px-2.5" x-text="item.secondary_label"></a>
                        </template>
                    </div>
                </div>

                {{-- Structured Key Readings / Highlights --}}
                <template x-if="item.highlights && item.highlights.length > 0">
                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <template x-for="hl in item.highlights" :key="hl.label + hl.value">
                            <div class="px-2.5 py-1 rounded-lg bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-xs flex items-center gap-1.5">
                                <span class="text-[10px] uppercase tracking-wider text-[var(--hc-text-muted)] font-bold" x-text="hl.label + ':'"></span>
                                <span class="font-bold text-[var(--hc-text)]" :class="hl.mono ? 'font-mono' : ''" x-text="hl.value"></span>
                            </div>
                        </template>
                    </div>
                </template>

                {{-- Snippet + Close Match Explanation --}}
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1 text-xs pt-1 border-t border-[var(--hc-border)]/70">
                    <p class="text-[var(--hc-text)]" x-text="item.snippet"></p>
                    <span class="text-[11px] font-mono text-[var(--hc-text-muted)] shrink-0" x-text="item.match_reason"></span>
                </div>
            </div>
        </template>
    </div>

</div>
@endsection
