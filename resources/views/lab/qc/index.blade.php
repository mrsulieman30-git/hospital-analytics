@extends('layouts.app')

@section('content')
<script>
function standaloneQcForm() {
    return {
        reportDate: @json($todayDate),
        shiftLabel: 'Standalone QC Calibration',
        notes: '',
        leadStaff: @json($displayLeadStaff),
        catalog: @json($catalog, JSON_UNESCAPED_SLASHES),
        neverQcdTests: @json($neverQcdTests, JSON_UNESCAPED_SLASHES),
        analyzers: @json($analyzers, JSON_UNESCAPED_SLASHES),
        searchQuery: '',
        statusFilter: 'all', // all, never, tested
        selectedCatalogName: @json($preselectTest ?: ''),
        customTestInput: '',
        activeEntry: null, // Strictly frozen (null) until user explicitly selects a test
        analysisLoading: false,
        analysisPreview: null,
        analysisTimer: null,
        queuedRuns: [],
        openPreviewModal: false,
        submitting: false,

        init() {
            if (this.selectedCatalogName) {
                this.unlockTestByName(this.selectedCatalogName);
            }
        },

        get filteredCatalog() {
            const q = (this.searchQuery || '').trim().toLowerCase();
            return this.catalog.filter(item => {
                if (this.statusFilter === 'never' && !item.never_qcd) return false;
                if (this.statusFilter === 'tested' && item.never_qcd) return false;
                if (q && !item.test_name.toLowerCase().includes(q) && !(item.analyzer || '').toLowerCase().includes(q)) {
                    return false;
                }
                return true;
            });
        },

        unlockTestByName(testName) {
            const clean = String(testName || '').trim();
            if (!clean) return;
            const match = this.catalog.find(c => c.test_name.toLowerCase() === clean.toLowerCase());
            const now = new Date();
            const localDt = this.reportDate + 'T' + String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');

            this.activeEntry = {
                test_name: match ? match.test_name : clean,
                analyzer: (match && match.analyzer) ? match.analyzer : (this.analyzers[0] || 'Mindray BA 88A'),
                standard_absorption: match ? Number(match.standard_absorption) : 0.300,
                measured_absorption: '',
                calibrator_lot: 'CAL-' + this.reportDate.substring(2, 4) + '-01',
                run_at: localDt,
                corrective_action: '',
                history_info: match || null
            };
            this.selectedCatalogName = this.activeEntry.test_name;
            this.analysisPreview = null;
            this.$nextTick(() => {
                window.lucide?.createIcons();
                this.$refs.measuredInput?.focus();
            });
        },

        unlockCustomTest() {
            const clean = String(this.customTestInput || '').trim();
            if (!clean) return;
            this.unlockTestByName(clean);
            this.customTestInput = '';
        },

        lockEntry() {
            this.activeEntry = null;
            this.selectedCatalogName = '';
            this.analysisPreview = null;
        },

        onMeasurementChanged() {
            if (!this.activeEntry) return;
            const measured = parseFloat(this.activeEntry.measured_absorption);
            const stdAbs = parseFloat(this.activeEntry.standard_absorption);
            if (isNaN(measured) || this.activeEntry.measured_absorption === '' || isNaN(stdAbs) || stdAbs <= 0) {
                this.analysisPreview = null;
                return;
            }

            clearTimeout(this.analysisTimer);
            this.analysisTimer = setTimeout(() => {
                this.fetchLiveAnalysis();
            }, 220);
        },

        async fetchLiveAnalysis() {
            if (!this.activeEntry || this.activeEntry.measured_absorption === '') return;
            this.analysisLoading = true;
            try {
                const res = await fetch(@json(route('lab.qc.preview-analysis')), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token())
                    },
                    body: JSON.stringify({
                        test_name: this.activeEntry.test_name,
                        standard_absorption: this.activeEntry.standard_absorption,
                        measured_absorption: this.activeEntry.measured_absorption,
                        run_at: this.activeEntry.run_at
                    })
                });
                if (res.ok) {
                    const data = await res.json();
                    if (data && data.ok) {
                        this.analysisPreview = data.analysis;
                    }
                }
            } catch (e) {} finally {
                this.analysisLoading = false;
            }
        },

        async addActiveToReport() {
            if (!this.activeEntry) return;
            const measured = parseFloat(this.activeEntry.measured_absorption);
            const stdAbs = parseFloat(this.activeEntry.standard_absorption);
            if (isNaN(measured) || this.activeEntry.measured_absorption === '' || isNaN(stdAbs) || stdAbs <= 0) {
                alert('Please enter a valid Standard Absorption and Measured Absorption before adding this test to the QC report.');
                return;
            }

            if (!this.analysisPreview) {
                await this.fetchLiveAnalysis();
            }

            const existingIdx = this.queuedRuns.findIndex(r => r.test_name.toLowerCase() === this.activeEntry.test_name.toLowerCase());
            const entry = {
                test_name: this.activeEntry.test_name,
                analyzer: this.activeEntry.analyzer,
                standard_absorption: Number(stdAbs),
                measured_absorption: Number(measured),
                calibrator_lot: this.activeEntry.calibrator_lot,
                run_at: this.activeEntry.run_at,
                corrective_action: this.activeEntry.corrective_action,
                deviation_percent: this.analysisPreview ? this.analysisPreview.deviation_percent : Number((Math.abs(measured - stdAbs) / stdAbs * 100).toFixed(2)),
                qc_status: this.analysisPreview ? this.analysisPreview.qc_status : (Math.abs(measured - stdAbs) / stdAbs * 100 <= 5 ? 'passed' : (Math.abs(measured - stdAbs) / stdAbs * 100 <= 10 ? 'drift' : 'failed')),
                pattern_type: this.analysisPreview ? this.analysisPreview.pattern_type : 'insufficient_baseline',
                comparison_text: this.analysisPreview ? this.analysisPreview.comparison_text : 'Comparison will be finalized upon save.',
                trend_analysis_text: this.analysisPreview ? this.analysisPreview.trend_analysis_text : ''
            };

            if (existingIdx !== -1) {
                this.queuedRuns.splice(existingIdx, 1, entry);
            } else {
                this.queuedRuns.push(entry);
            }

            this.lockEntry();
            this.$nextTick(() => window.lucide?.createIcons());
        },

        removeQueuedRun(idx) {
            this.queuedRuns.splice(idx, 1);
        },

        patternLabel(pattern) {
            const map = {
                'stable': 'Stable / In Control',
                'fixed_pattern': 'Fixed Pattern (Offset)',
                'skewing': 'Skewing (Trend Drift)',
                'deviating': 'Deviating (Alert)',
                'insufficient_baseline': 'Early Baseline'
            };
            return map[pattern] || pattern;
        },

        submitQcReport() {
            if (this.queuedRuns.length === 0 || this.submitting) return;
            this.submitting = true;
            this.$nextTick(() => {
                document.getElementById('standalone-qc-submit-form')?.submit();
            });
        }
    };
}
</script>

<div x-data="standaloneQcForm()" class="max-w-7xl mx-auto space-y-6">

    {{-- Hidden Standalone QC Submission Form (ONLY serializes tests explicitly entered in queuedRuns) --}}
    <form id="standalone-qc-submit-form" action="{{ route('lab.qc.store') }}" method="POST" autocomplete="off">
        @csrf
        <input type="hidden" name="report_date" :value="reportDate">
        <input type="hidden" name="shift_label" :value="shiftLabel">
        <input type="hidden" name="notes" :value="notes">
        <template x-for="(run, idx) in queuedRuns" :key="'qc-sub-'+idx">
            <div>
                <input type="hidden" :name="`runs[${idx}][test_name]`" :value="run.test_name">
                <input type="hidden" :name="`runs[${idx}][analyzer]`" :value="run.analyzer">
                <input type="hidden" :name="`runs[${idx}][standard_absorption]`" :value="run.standard_absorption">
                <input type="hidden" :name="`runs[${idx}][measured_absorption]`" :value="run.measured_absorption">
                <input type="hidden" :name="`runs[${idx}][calibrator_lot]`" :value="run.calibrator_lot">
                <input type="hidden" :name="`runs[${idx}][run_at]`" :value="run.run_at">
                <input type="hidden" :name="`runs[${idx}][corrective_action]`" :value="run.corrective_action">
            </div>
        </template>
    </form>

    {{-- Top Standalone Header --}}
    <div class="hc-card p-4 lg:p-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-[var(--hc-purple)] text-white flex items-center justify-center shrink-0 shadow-xs">
                <i data-lucide="flask-conical" class="w-5 h-5"></i>
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="hc-badge hc-badge-purple font-mono font-bold text-xs">ANL-QC-01</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30">
                        Separate QC Report &bull; Excluded from Daily Lab Analytics
                    </span>
                </div>
                <h1 class="text-base lg:text-lg font-bold text-[var(--hc-text)] mt-1">
                    Laboratory Quality Control (QC) &amp; Analyzer Calibration Register
                </h1>
                <p class="text-xs text-[var(--hc-text-muted)]">
                    Tests remain <strong>frozen</strong> until you explicitly select a test and enter measured QC details. Only entered tests are saved to the QC report.
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="{{ route('reports.create', ['department' => 'laboratory']) }}" class="btn btn-secondary btn-xs py-1.5 px-3">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>
                <span>Daily Lab Report</span>
            </a>
            <a href="{{ route('lab.search.index') }}" class="btn btn-secondary btn-xs py-1.5 px-3">
                <i data-lucide="search" class="w-3.5 h-3.5 text-blue-500"></i>
                <span>Search Console</span>
            </a>
            <a href="{{ route('lab.qc.master') }}" class="btn btn-secondary btn-xs py-1.5 px-3 font-bold text-[var(--color-primary)]">
                <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i>
                <span>Master QC Report ({{ count($neverQcdTests) }} Never QC'd)</span>
            </a>
            <button type="button" @click="openPreviewModal = true" :disabled="queuedRuns.length === 0"
                    class="btn btn-secondary btn-xs py-1.5 px-3 disabled:opacity-50" title="Preview this QC report without saving">
                <i data-lucide="eye" class="w-3.5 h-3.5"></i>
                <span>Preview (<span x-text="queuedRuns.length"></span>)</span>
            </button>
            <button type="button" @click="submitQcReport()" :disabled="queuedRuns.length === 0 || submitting"
                    class="btn btn-primary btn-xs py-1.5 px-3.5 font-bold disabled:opacity-50">
                <i data-lucide="check-circle" class="w-3.5 h-3.5"></i>
                <span>Save QC Report (<span x-text="queuedRuns.length"></span>)</span>
            </button>
        </div>
    </div>

    {{-- Never QC'd Compliance Reminder Alert --}}
    @if(!empty($neverQcdTests))
        <div class="p-4 rounded-xl border border-amber-400/70 bg-amber-50 dark:bg-amber-950/30 dark:border-amber-700 text-xs space-y-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2 font-bold text-amber-950 dark:text-amber-100">
                    <i data-lucide="bell-ring" class="w-4 h-4 text-amber-600 shrink-0"></i>
                    <span>QC Compliance Reminder — {{ count($neverQcdTests) }} Test(s) Have Never Been QC'd Before</span>
                </div>
                <span class="text-[11px] text-amber-800 dark:text-amber-300">Click any test pill below to unlock &amp; run QC</span>
            </div>
            <div class="flex flex-wrap gap-1.5">
                @foreach($neverQcdTests as $nTest)
                    <button type="button"
                            @click="unlockTestByName(@js($nTest))"
                            class="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-900 border border-amber-400/60 hover:border-[var(--color-primary)] text-amber-900 dark:text-amber-200 font-semibold text-[11px] transition cursor-pointer">
                        + {{ $nTest }}
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    @if($errors->any())
        <div class="p-3.5 rounded-xl border border-rose-400 bg-rose-50 dark:bg-rose-950/40 text-xs text-rose-700 dark:text-rose-200 space-y-1">
            @foreach($errors->all() as $err)
                <p>{{ $err }}</p>
            @endforeach
        </div>
    @endif

    {{-- Report Metadata Strip --}}
    <div class="hc-card p-4 grid grid-cols-1 md:grid-cols-4 gap-3 text-xs">
        <div>
            <label class="hc-label">QC Report Date</label>
            <input type="date" x-model="reportDate" class="hc-input font-mono text-xs font-bold">
        </div>
        <div>
            <label class="hc-label">Calibration Session / Shift</label>
            <input type="text" x-model="shiftLabel" class="hc-input text-xs" placeholder="e.g. Morning Analyzer Calibration">
        </div>
        <div>
            <label class="hc-label">Technologist</label>
            <div class="hc-input bg-[var(--hc-surface-alt)] font-bold flex items-center gap-1.5">
                <i data-lucide="user-check" class="w-3.5 h-3.5 text-emerald-500"></i>
                <span x-text="leadStaff"></span>
            </div>
        </div>
        <div>
            <label class="hc-label">General QC Notes</label>
            <input type="text" x-model="notes" class="hc-input text-xs" placeholder="Optional lot change / calibration remarks">
        </div>
    </div>

    {{-- Main Two-Column Frozen Picker & Active QC Editor --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

        {{-- Left: Frozen Test Selector (5 cols) --}}
        <div class="lg:col-span-5 hc-card p-4 space-y-3">
            <div class="flex items-center justify-between border-b border-[var(--hc-border)] pb-2.5">
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-wider text-[var(--hc-text)] flex items-center gap-1.5">
                        <i data-lucide="lock" class="w-3.5 h-3.5 text-amber-500"></i>
                        <span>1. Frozen QC Catalog (Select to Unlock)</span>
                    </h2>
                    <p class="text-[11px] text-[var(--hc-text-muted)]">Select a test below; untouched tests will never auto-submit.</p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <input type="text" x-model="searchQuery" class="hc-input text-xs flex-1" placeholder="Search test or analyzer...">
                <select x-model="statusFilter" class="hc-input hc-select text-xs w-32">
                    <option value="all">All Tests</option>
                    <option value="never">Never QC'd</option>
                    <option value="tested">Previously QC'd</option>
                </select>
            </div>

            <div class="flex items-center gap-2">
                <input type="text" x-model="customTestInput" @keydown.enter.prevent="unlockCustomTest()"
                       class="hc-input text-xs flex-1" placeholder="Or type a custom test name...">
                <button type="button" @click="unlockCustomTest()" class="btn btn-secondary btn-xs whitespace-nowrap">
                    + Unlock Custom
                </button>
            </div>

            <div class="max-h-[420px] overflow-y-auto divide-y divide-[var(--hc-border)] border border-[var(--hc-border)] rounded-lg">
                <template x-for="item in filteredCatalog" :key="'cat-'+item.test_name">
                    <button type="button"
                            @click="unlockTestByName(item.test_name)"
                            class="w-full text-left px-3 py-2.5 text-xs flex items-center justify-between gap-2 transition cursor-pointer"
                            :class="activeEntry && activeEntry.test_name === item.test_name ? 'bg-[var(--color-primary)]/10 border-l-4 border-[var(--color-primary)]' : 'hover:bg-[var(--hc-surface-alt)]'">
                        <div class="min-w-0">
                            <div class="font-bold text-[var(--hc-text)] truncate" x-text="item.test_name"></div>
                            <div class="text-[10px] text-[var(--hc-text-muted)] font-mono mt-0.5">
                                <span x-text="item.analyzer"></span> &bull; Std: <strong x-text="item.standard_absorption"></strong>
                                <template x-if="!item.never_qcd">
                                    <span> &bull; Last: <strong x-text="item.last_measured"></strong> (<span x-text="item.last_run_date_label"></span>)</span>
                                </template>
                            </div>
                        </div>
                        <div class="shrink-0 flex items-center gap-1.5">
                            <template x-if="item.never_qcd">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/15 text-amber-700 dark:text-amber-300">Never QC'd</span>
                            </template>
                            <template x-if="!item.never_qcd && item.last_status === 'passed'">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-700 dark:text-emerald-300">Passed (<span x-text="item.total_runs"></span>)</span>
                            </template>
                            <template x-if="!item.never_qcd && item.last_status !== 'passed'">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-500/15 text-rose-700 dark:text-rose-300" x-text="(item.last_status || 'Alert').toUpperCase()"></span>
                            </template>
                        </div>
                    </button>
                </template>
            </div>
        </div>

        {{-- Right: Unlocked QC Entry + Auto-Analysis + Queued Tests (7 cols) --}}
        <div class="lg:col-span-7 space-y-5">

            {{-- Active Unlocked Entry Panel OR Frozen Placeholder --}}
            <template x-if="!activeEntry">
                <div class="hc-card p-6 border-2 border-dashed border-[var(--hc-border)] text-center space-y-2">
                    <div class="w-10 h-10 rounded-full bg-amber-500/15 text-amber-600 mx-auto flex items-center justify-center">
                        <i data-lucide="lock" class="w-5 h-5"></i>
                    </div>
                    <h3 class="text-sm font-bold text-[var(--hc-text)]">QC Entry Locked / Frozen</h3>
                    <p class="text-xs text-[var(--hc-text-muted)] max-w-md mx-auto">
                        Select any specific test from the catalog on the left (or click a <strong>Never QC'd</strong> reminder pill above) to unlock QC entry for that test only.
                    </p>
                </div>
            </template>

            <template x-if="activeEntry">
                <div class="hc-card p-5 border-2 border-[var(--color-primary)]/40 space-y-4">
                    <div class="flex items-center justify-between border-b border-[var(--hc-border)] pb-3">
                        <div>
                            <span class="hc-badge hc-badge-brand text-[10px] font-bold">UNLOCKED FOR QC ENTRY</span>
                            <h3 class="text-sm font-bold text-[var(--hc-text)] mt-1" x-text="activeEntry.test_name"></h3>
                        </div>
                        <button type="button" @click="lockEntry()" class="btn btn-secondary btn-xs">
                            <i data-lucide="lock" class="w-3 h-3"></i>
                            <span>Lock / Cancel</span>
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 text-xs">
                        <div>
                            <label class="hc-label">Analyzer Instrument</label>
                            <select x-model="activeEntry.analyzer" class="hc-input hc-select text-xs font-semibold">
                                <template x-for="an in analyzers" :key="'an-'+an">
                                    <option :value="an" x-text="an"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="hc-label">Standard Absorption (Std Abs)</label>
                            <input type="number" step="0.001" min="0.001" x-model.number="activeEntry.standard_absorption"
                                   @input="onMeasurementChanged()"
                                   class="hc-input font-mono font-bold text-xs text-center">
                        </div>
                        <div>
                            <label class="hc-label text-[var(--color-primary)]">Measured Absorption *</label>
                            <input type="number" step="0.001" min="0" x-ref="measuredInput"
                                   x-model="activeEntry.measured_absorption"
                                   @input="onMeasurementChanged()"
                                   class="hc-input font-mono font-bold text-sm text-center border-[var(--color-primary)]"
                                   placeholder="Enter measured reading">
                        </div>
                        <div>
                            <label class="hc-label">Calibrator Lot #</label>
                            <input type="text" x-model="activeEntry.calibrator_lot" class="hc-input font-mono text-xs uppercase" placeholder="CAL-LOT-01">
                        </div>
                        <div>
                            <label class="hc-label">Run Date &amp; Time</label>
                            <input type="datetime-local" x-model="activeEntry.run_at" @change="onMeasurementChanged()" class="hc-input font-mono text-xs">
                        </div>
                        <div>
                            <label class="hc-label">Corrective Action / Remarks</label>
                            <input type="text" list="qc-corrective-datalist" x-model="activeEntry.corrective_action" class="hc-input text-xs" placeholder="Optional or required if failed">
                        </div>
                    </div>

                    <datalist id="qc-corrective-datalist">
                        @foreach($correctiveActions as $ca)
                            <option value="{{ $ca }}"></option>
                        @endforeach
                    </datalist>

                    {{-- Live Historical Comparison & Cumulative 30-Reading Pattern Analysis --}}
                    <template x-if="analysisLoading">
                        <div class="p-3 rounded-lg bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-xs text-[var(--hc-text-muted)] flex items-center gap-2">
                            <i data-lucide="loader-2" class="w-3.5 h-3.5 animate-spin"></i>
                            <span>Computing previous run comparison &amp; last 30 readings statistical pattern...</span>
                        </div>
                    </template>

                    <template x-if="!analysisLoading && analysisPreview">
                        <div class="p-4 rounded-xl border space-y-2.5 text-xs"
                             :class="analysisPreview.qc_status === 'failed' ? 'bg-rose-500/5 border-rose-500/40' : (analysisPreview.qc_status === 'drift' ? 'bg-amber-500/5 border-amber-500/40' : 'bg-emerald-500/5 border-emerald-500/40')">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded font-bold uppercase text-[10px]"
                                          :class="analysisPreview.qc_status === 'failed' ? 'bg-rose-600 text-white' : (analysisPreview.qc_status === 'drift' ? 'bg-amber-500 text-white' : 'bg-emerald-600 text-white')"
                                          x-text="analysisPreview.qc_status + ' (' + analysisPreview.deviation_percent + '% Dev)'"></span>
                                    <span class="px-2 py-0.5 rounded bg-[var(--hc-surface)] border border-[var(--hc-border)] font-bold text-[10px]"
                                          x-text="'Pattern: ' + patternLabel(analysisPreview.pattern_type)"></span>
                                </div>
                                <span class="font-mono text-[11px] text-[var(--hc-text-muted)]"
                                      x-text="'30-Run Window: ' + (analysisPreview.analysis_meta?.window_count || 1) + ' pts · Mean ' + (analysisPreview.analysis_meta?.window_mean || '-') + ' · CV ' + (analysisPreview.analysis_meta?.window_cv || 0) + '%'"></span>
                            </div>

                            <div class="p-2.5 rounded-lg bg-[var(--hc-surface)] border border-[var(--hc-border)]">
                                <div class="text-[10px] font-bold uppercase text-[var(--hc-text-muted)] mb-0.5">Previous Run Comparison (Auto-Text)</div>
                                <p class="font-semibold text-[var(--hc-text)]" x-text="analysisPreview.comparison_text"></p>
                            </div>

                            <div class="p-2.5 rounded-lg bg-[var(--hc-surface)] border border-[var(--hc-border)]">
                                <div class="text-[10px] font-bold uppercase text-[var(--hc-text-muted)] mb-0.5">Cumulative Last 30 Readings Statistical Analysis</div>
                                <p class="text-[var(--hc-text)]" x-text="analysisPreview.trend_analysis_text"></p>
                            </div>
                        </div>
                    </template>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-[var(--hc-border)]">
                        <button type="button" @click="lockEntry()" class="btn btn-secondary btn-sm">Cancel</button>
                        <button type="button" @click="addActiveToReport()" class="btn btn-primary btn-sm font-bold">
                            <i data-lucide="plus-circle" class="w-4 h-4"></i>
                            <span>Add Test to QC Report</span>
                        </button>
                    </div>
                </div>
            </template>

            {{-- Queued Tests For This Standalone QC Report --}}
            <div class="hc-card p-4 space-y-3">
                <div class="flex items-center justify-between border-b border-[var(--hc-border)] pb-2.5">
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-[var(--hc-text)]">
                            2. Entered Tests Included in This QC Report (<span x-text="queuedRuns.length"></span>)
                        </h3>
                        <p class="text-[11px] text-[var(--hc-text-muted)]">
                            Only the tests listed below will be saved &amp; printed in the standalone QC report.
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" @click="openPreviewModal = true" :disabled="queuedRuns.length === 0"
                                class="btn btn-secondary btn-xs disabled:opacity-50">
                            <i data-lucide="eye" class="w-3.5 h-3.5"></i>
                            <span>Preview</span>
                        </button>
                        <button type="button" @click="submitQcReport()" :disabled="queuedRuns.length === 0 || submitting"
                                class="btn btn-primary btn-xs font-bold disabled:opacity-50">
                            <i data-lucide="send" class="w-3.5 h-3.5"></i>
                            <span>Save &amp; Submit QC Report</span>
                        </button>
                    </div>
                </div>

                <template x-if="queuedRuns.length === 0">
                    <div class="p-4 rounded-lg bg-[var(--hc-surface-alt)] text-center text-xs text-[var(--hc-text-muted)] italic">
                        No tests entered yet. Select a test from the catalog and click <strong>Add Test to QC Report</strong>.
                    </div>
                </template>

                <div class="space-y-2.5" x-show="queuedRuns.length > 0">
                    <template x-for="(run, rIdx) in queuedRuns" :key="'queued-'+rIdx">
                        <div class="p-3 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] text-xs space-y-1.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="font-bold text-[var(--hc-text)]" x-text="run.test_name"></span>
                                    <span class="text-[11px] text-[var(--hc-text-muted)]" x-text="run.analyzer"></span>
                                    <span class="px-2 py-0.5 rounded font-bold uppercase text-[10px]"
                                          :class="run.qc_status === 'failed' ? 'bg-rose-600 text-white' : (run.qc_status === 'drift' ? 'bg-amber-500 text-white' : 'bg-emerald-600 text-white')"
                                          x-text="run.qc_status + ' · ' + run.deviation_percent + '%'"></span>
                                    <span class="px-2 py-0.5 rounded bg-[var(--hc-surface)] border border-[var(--hc-border)] text-[10px] font-bold"
                                          x-text="patternLabel(run.pattern_type)"></span>
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="font-mono font-bold">
                                        Std: <span x-text="run.standard_absorption"></span> &bull;
                                        Measured: <span class="text-[var(--color-primary)]" x-text="run.measured_absorption"></span>
                                    </span>
                                    <button type="button" @click="removeQueuedRun(rIdx)" class="text-rose-600 hover:underline font-bold">Remove</button>
                                </div>
                            </div>
                            <p class="text-[11px] text-[var(--hc-text)]" x-text="run.comparison_text"></p>
                            <p class="text-[11px] text-[var(--hc-text-muted)]" x-text="run.trend_analysis_text"></p>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>

    {{-- Recent Submitted Standalone QC Reports --}}
    <div class="hc-card p-4 space-y-3">
        <div class="flex items-center justify-between border-b border-[var(--hc-border)] pb-2.5">
            <h2 class="text-xs font-bold uppercase tracking-wider text-[var(--hc-text)]">
                Recent Standalone QC Reports ({{ $recentReports->count() }})
            </h2>
            <a href="{{ route('lab.qc.master') }}" class="text-xs font-bold text-[var(--color-primary)] hover:underline">
                Generate Full Master QC Report &rarr;
            </a>
        </div>
        @if($recentReports->isEmpty())
            <p class="text-xs text-[var(--hc-text-muted)] italic py-2">No standalone QC reports have been submitted yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="hc-table text-xs">
                    <thead>
                        <tr>
                            <th>QC Code</th>
                            <th>Date</th>
                            <th>Session / Staff</th>
                            <th>Tests Entered</th>
                            <th class="text-center">Pass / Alert</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentReports as $rep)
                            @php
                                $passCnt = $rep->runs->where('qc_status', 'passed')->count();
                                $alertCnt = $rep->runs->whereIn('qc_status', ['drift', 'failed'])->count();
                            @endphp
                            <tr>
                                <td class="font-mono font-bold">{{ $rep->report_code }}</td>
                                <td class="font-mono">{{ $rep->report_date->toDateString() }}</td>
                                <td>
                                    <span class="font-semibold">{{ $rep->shift_label }}</span>
                                    <span class="block text-[10px] text-[var(--hc-text-muted)]">{{ $rep->lead_staff_name }}</span>
                                </td>
                                <td>
                                    <div class="flex flex-wrap gap-1">
                                        @foreach($rep->runs as $r)
                                            <span class="px-1.5 py-0.5 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-[10px] font-medium">
                                                {{ $r->test_name }} ({{ number_format($r->measured_absorption, 3) }})
                                            </span>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="text-center font-mono">
                                    <span class="text-emerald-600 font-bold">{{ $passCnt }} Pass</span>
                                    @if($alertCnt > 0)
                                        / <span class="text-rose-600 font-bold">{{ $alertCnt }} Alert</span>
                                    @endif
                                </td>
                                <td class="text-right space-x-2">
                                    <a href="{{ route('lab.qc.show', $rep) }}" class="text-[var(--color-primary)] font-bold hover:underline">View</a>
                                    <a href="{{ route('lab.qc.print', $rep) }}" target="_blank" class="text-[var(--hc-text-muted)] font-semibold hover:underline">Print</a>
                                    <a href="{{ route('lab.qc.download', $rep) }}" class="text-emerald-600 font-semibold hover:underline">PDF</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Live Preview Without Saving Modal --}}
    <div x-show="openPreviewModal" x-cloak class="fixed inset-0 bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4 z-50">
        <div @click.away="openPreviewModal = false" class="bg-[var(--hc-surface)] rounded-xl max-w-4xl w-full border border-[var(--hc-border)] shadow-2xl flex flex-col max-h-[90vh]">
            <div class="px-6 py-4 border-b border-[var(--hc-border)] flex items-center justify-between">
                <div>
                    <span class="hc-badge hc-badge-purple font-mono text-[10px]">PREVIEW ONLY &bull; NOT YET SAVED</span>
                    <h3 class="text-base font-bold text-[var(--hc-text)] mt-1">Standalone QC Report Preview (<span x-text="reportDate"></span>)</h3>
                </div>
                <button type="button" @click="openPreviewModal = false" class="btn btn-ghost btn-sm">&times;</button>
            </div>
            <div class="p-6 overflow-y-auto space-y-4 text-xs flex-1">
                <div class="grid grid-cols-3 gap-3 p-3 rounded-lg bg-[var(--hc-surface-alt)] border border-[var(--hc-border)]">
                    <div><strong>Date:</strong> <span class="font-mono" x-text="reportDate"></span></div>
                    <div><strong>Session:</strong> <span x-text="shiftLabel"></span></div>
                    <div><strong>Technologist:</strong> <span x-text="leadStaff"></span></div>
                </div>
                <template x-for="(run, idx) in queuedRuns" :key="'prev-run-'+idx">
                    <div class="p-3.5 rounded-xl border border-[var(--hc-border)] space-y-1.5">
                        <div class="flex items-center justify-between">
                            <strong class="text-sm" x-text="run.test_name + ' (' + run.analyzer + ')'"></strong>
                            <span class="font-mono font-bold" x-text="'Std: ' + run.standard_absorption + ' | Measured: ' + run.measured_absorption + ' | Dev: ' + run.deviation_percent + '%'"></span>
                        </div>
                        <p class="font-semibold text-[var(--hc-text)]" x-text="run.comparison_text"></p>
                        <p class="text-[var(--hc-text-muted)]" x-text="run.trend_analysis_text"></p>
                    </div>
                </template>
            </div>
            <div class="px-6 py-3.5 border-t border-[var(--hc-border)] flex justify-end gap-2">
                <button type="button" @click="openPreviewModal = false" class="btn btn-secondary btn-sm">Back to Edit</button>
                <button type="button" @click="submitQcReport()" class="btn btn-primary btn-sm font-bold">Save &amp; Submit QC Report</button>
            </div>
        </div>
    </div>

</div>
@endsection
