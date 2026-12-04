@extends('layouts.app')

@section('content')
<div class="max-w-5xl mx-auto space-y-6">

    <!-- 1. Header & Audit Actions Bar -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-mono font-bold px-2.5 py-0.5 rounded-full border {{ $report->status_badge_class }}">
                    {{ ucfirst($report->status) }}
                </span>
                <span class="text-xs font-mono font-bold text-slate-500 bg-slate-100 dark:bg-slate-800 px-2 py-0.5 rounded">
                    {{ $report->form_code }}
                </span>
                <span class="text-xs text-slate-400 font-medium">Shift: <strong class="text-slate-700 dark:text-slate-300">{{ \App\Models\DailyReport::getShiftLabel($report->shift, $report->department) }}</strong></span>
            </div>

            <h1 class="text-xl lg:text-2xl font-black text-slate-900 dark:text-white tracking-tight mt-2 flex items-center gap-2">
                <span>{{ ucfirst($report->department) }} Daily Clinical Report</span>
                <span class="text-sm font-mono font-normal text-slate-400">({{ $report->report_date->toDateString() }})</span>
            </h1>

            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                Prepared by: <strong class="text-slate-800 dark:text-slate-200">{{ $report->lead_staff_name }}</strong>
                @if($report->submitted_at) &bull; Submitted: <span class="font-mono text-slate-700 dark:text-slate-300">{{ $report->submitted_at->format('M d, Y H:i') }}</span> @endif
                @if($report->audited_at) &bull; Audited: <span class="text-emerald-600 font-semibold">{{ $report->audited_at->format('M d, Y H:i') }}</span> by {{ $report->auditor_name }} @endif
            </p>
        </div>

        <!-- Top Action Buttons -->
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="{{ route('reports.download', $report) }}"
               class="inline-flex items-center space-x-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-indigo-600 text-white hover:bg-slate-900 transition shadow-xs"
               title="Direct Fast Download PDF (named by date, department, and user)">
                <i data-lucide="download" class="w-4 h-4"></i>
                <span>Download PDF Report</span>
            </a>

            <a href="{{ route('reports.print', $report) }}" target="_blank"
               class="inline-flex items-center space-x-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-300 dark:border-slate-700 hover:bg-slate-900 hover:text-white dark:hover:bg-white dark:hover:text-slate-900 transition">
                <i data-lucide="printer" class="w-4 h-4"></i>
                <span>A4 Official Print</span>
            </a>

            <a href="{{ route('reports.edit', $report) }}"
               class="inline-flex items-center space-x-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-300 dark:border-slate-700 hover:bg-slate-900 hover:text-white dark:hover:bg-white dark:hover:text-slate-900 transition">
                <i data-lucide="edit-3" class="w-4 h-4"></i>
                <span>{{ $report->status === 'approved' && !(auth()->user()->isAnalyticsOfficer() || auth()->user()->isAdmin()) ? 'Edit (Request Update)' : 'Edit Data' }}</span>
            </a>

            <!-- Governance Audit Actions (Analytics Officer & Admin) -->
            @if((auth()->user()->isAnalyticsOfficer() || auth()->user()->isAdmin()) && $report->status !== 'approved')
                <form action="{{ route('reports.approve', $report) }}" method="POST" class="inline"
                      onsubmit="return confirm('Confirm clinical verification and approval of this official report?');">
                    @csrf
                    <button type="submit" 
                            class="inline-flex items-center space-x-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-emerald-600 text-white border border-emerald-600 hover:bg-slate-900 hover:text-white transition shadow-xs">
                        <i data-lucide="shield-check" class="w-4 h-4"></i>
                        <span>Audit & Approve</span>
                    </button>
                </form>

                <div x-data="{ openReturn: false }" class="inline">
                    <button type="button" @click="openReturn = true"
                            class="inline-flex items-center space-x-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-rose-50 text-rose-600 border border-rose-200 hover:bg-rose-600 hover:text-white transition">
                        <i data-lucide="rotate-ccw" class="w-4 h-4"></i>
                        <span>Return for Revision</span>
                    </button>

                    <!-- Return Modal -->
                    <div x-show="openReturn" class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 z-50" x-transition>
                        <div @click.away="openReturn = false" class="bg-white dark:bg-slate-900 rounded-2xl p-6 max-w-md w-full shadow-2xl border border-slate-200 dark:border-slate-800 space-y-4">
                            <h3 class="text-base font-bold text-slate-900 dark:text-white">Return Report for Revision</h3>
                            <p class="text-xs text-slate-500">Provide clear instructions and corrections for the department supervisor.</p>
                            <form action="{{ route('reports.return', $report) }}" method="POST" class="space-y-3">
                                @csrf
                                <textarea name="audit_feedback" rows="3" required placeholder="Describe discrepancy or needed changes..."
                                          class="w-full text-xs p-3 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-white focus:outline-hidden"></textarea>
                                <div class="flex justify-end space-x-2">
                                    <button type="button" @click="openReturn = false" class="px-3 py-1.5 rounded-lg text-xs font-bold text-slate-500">Cancel</button>
                                    <button type="submit" class="px-4 py-1.5 rounded-lg text-xs font-bold bg-rose-600 text-white">Return to Supervisor</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <!-- Pending Admin Approval Card (When an approved report has proposed edits awaiting Admin verification) -->
    @if($report->has_pending_update && is_array($report->pending_update_data))
        @php
            $pMeta = is_array($report->pending_update_meta) ? $report->pending_update_meta : [];
            $pChanges = is_array($pMeta['changes'] ?? null) ? $pMeta['changes'] : [];
        @endphp
        <div class="p-4 rounded-2xl bg-orange-50 dark:bg-orange-950/35 border-2 border-orange-400/80 dark:border-orange-700 text-xs space-y-3">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="flex items-start gap-2.5">
                    <i data-lucide="clock" class="w-4 h-4 text-orange-600 shrink-0 mt-0.5"></i>
                    <div>
                        <div class="font-black text-orange-950 dark:text-orange-100">
                            Pending Update Awaiting Admin Approval ({{ count($pChanges) }} field change{{ count($pChanges) === 1 ? '' : 's' }})
                        </div>
                        <p class="text-orange-800 dark:text-orange-200 mt-0.5">
                            Requested by <strong>{{ $pMeta['requested_by_name'] ?? 'Department Staff' }}</strong>
                            @if(!empty($pMeta['requested_at'])) on {{ $pMeta['requested_at'] }} @endif
                            &bull; Existing approved records remain unchanged until Admin approves.
                        </p>
                    </div>
                </div>

                @if(auth()->user()->isAnalyticsOfficer() || auth()->user()->isAdmin())
                    <div class="flex items-center gap-2 shrink-0">
                        <form action="{{ route('reports.approve-update', $report) }}" method="POST"
                              onsubmit="return confirm('Approve and apply this pending update to the official approved report?');">
                            @csrf
                            <button type="submit" class="btn btn-primary btn-xs bg-emerald-600 border-emerald-600 font-bold">
                                <i data-lucide="check" class="w-3.5 h-3.5"></i>
                                <span>Approve &amp; Apply Update</span>
                            </button>
                        </form>
                        <form action="{{ route('reports.reject-update', $report) }}" method="POST"
                              onsubmit="return confirm('Reject this pending update and keep the old approved records?');">
                            @csrf
                            <button type="submit" class="btn btn-danger btn-xs font-bold">
                                <i data-lucide="x" class="w-3.5 h-3.5"></i>
                                <span>Reject Update</span>
                            </button>
                        </form>
                    </div>
                @endif
            </div>

            @if(!empty($pChanges))
                <div class="overflow-x-auto rounded-xl border border-orange-200 dark:border-orange-800 bg-white/80 dark:bg-slate-900/80">
                    <table class="w-full text-[11px] border-collapse">
                        <thead>
                            <tr class="border-b border-orange-200 dark:border-orange-800 bg-orange-100/60 dark:bg-orange-950/50 text-left font-bold uppercase text-orange-900 dark:text-orange-200">
                                <th class="py-1.5 px-3">Modified Field</th>
                                <th class="py-1.5 px-3">Current Approved (Old)</th>
                                <th class="py-1.5 px-3">Proposed Update (New)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-orange-100 dark:divide-orange-900/40">
                            @foreach(array_slice($pChanges, 0, 15, true) as $ch)
                                <tr>
                                    <td class="py-1.5 px-3 font-semibold text-slate-800 dark:text-slate-100">{{ $ch['label'] }}</td>
                                    <td class="py-1.5 px-3 font-mono text-rose-600 line-through">{{ $ch['previous'] }}</td>
                                    <td class="py-1.5 px-3 font-mono font-bold text-emerald-700 dark:text-emerald-300">{{ $ch['current'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif

    <!-- Audit Feedback Banner (If previously returned or audited with notes) -->
    @if($report->audit_feedback)
        <div class="p-4 rounded-2xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/60 text-xs text-amber-900 dark:text-amber-200 flex items-start space-x-3">
            <i data-lucide="info" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
            <div>
                <strong class="font-bold">Directorate Audit Remarks:</strong>
                <p class="mt-0.5">{{ $report->audit_feedback }}</p>
            </div>
        </div>
    @endif

    @if(!empty($editHistory['fields'] ?? []))
        @php
            $historyFieldsList = array_values($editHistory['fields']);
            $previewFields = array_slice($historyFieldsList, 0, 3);
            $hiddenFieldsCount = max(0, count($historyFieldsList) - 3);
            $historySections = collect($historyFieldsList)
                ->map(fn (array $f): string => trim(explode('›', $f['label'])[0] ?? 'General'))
                ->unique()
                ->values()
                ->all();
            $historyItemsForJs = array_map(static fn (array $f): array => [
                'label' => $f['label'],
                'section' => trim(explode('›', $f['label'])[0] ?? 'General'),
                'first_previous' => $f['first_previous'],
                'latest_current' => $f['latest_current'],
                'edit_count' => $f['edit_count'],
                'hover_text' => $f['hover_text'],
                'edits' => $f['edits'],
            ], $historyFieldsList);
        @endphp
        <script type="application/json" id="report-edit-history-json">@json($historyItemsForJs)</script>
        <div x-data="{
                openDetails: false,
                search: '',
                section: 'all',
                items: [],
                init() {
                    try {
                        this.items = JSON.parse(document.getElementById('report-edit-history-json')?.textContent || '[]');
                    } catch (e) {
                        this.items = [];
                    }
                },
                get filteredItems() {
                    const q = (this.search || '').trim().toLowerCase();
                    return this.items.filter(item => {
                        if (this.section !== 'all' && item.section !== this.section) return false;
                        if (!q) return true;
                        return item.label.toLowerCase().includes(q)
                            || String(item.first_previous).toLowerCase().includes(q)
                            || String(item.latest_current).toLowerCase().includes(q);
                    });
                }
             }"
             class="no-print p-3 rounded-xl bg-amber-50/90 dark:bg-amber-950/30 border border-amber-300/80 dark:border-amber-700/80 text-xs space-y-2.5">

            {{-- Compact 1-Line Summary Header (Never floods the page) --}}
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2 min-w-0">
                    <div class="w-7 h-7 rounded-lg bg-amber-500/20 text-amber-700 dark:text-amber-300 flex items-center justify-center shrink-0">
                        <i data-lucide="history" class="w-4 h-4"></i>
                    </div>
                    <div class="font-bold text-amber-950 dark:text-amber-100">
                        Field Edit History &mdash; {{ $editHistory['total_edited_fields'] }} Field(s) Modified Across {{ $editHistory['total_edit_events'] }} Update(s)
                    </div>

                    {{-- Inline Top-3 Preview Chips --}}
                    <div class="hidden xl:flex flex-wrap items-center gap-1.5">
                        @foreach($previewFields as $fieldInfo)
                            <span title="{{ $fieldInfo['hover_text'] }}"
                                  class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-200/70 dark:bg-amber-500/20 border border-amber-400/60 text-amber-950 dark:text-amber-100 text-[11px] font-semibold">
                                <span class="truncate max-w-[140px]">{{ $fieldInfo['label'] }}:</span>
                                <span class="font-mono line-through text-rose-700 dark:text-rose-300">{{ \Illuminate\Support\Str::limit($fieldInfo['first_previous'], 14) }}</span>
                                <span>&rarr;</span>
                                <span class="font-mono font-bold">{{ \Illuminate\Support\Str::limit($fieldInfo['latest_current'], 14) }}</span>
                            </span>
                        @endforeach
                        @if($hiddenFieldsCount > 0)
                            <span class="px-2 py-0.5 rounded-md bg-amber-500/15 text-amber-800 dark:text-amber-200 font-mono text-[10px] font-bold">
                                +{{ $hiddenFieldsCount }} more
                            </span>
                        @endif
                    </div>
                </div>

                <button type="button"
                        @click="openDetails = !openDetails; $nextTick(() => window.refreshIcons && window.refreshIcons())"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold text-[11px] shadow-2xs transition cursor-pointer shrink-0">
                    <i :data-lucide="openDetails ? 'chevron-up' : 'list-filter'" class="w-3.5 h-3.5"></i>
                    <span x-text="openDetails ? 'Hide Edit Details' : 'Inspect All {{ $editHistory['total_edited_fields'] }} Changes'"></span>
                </button>
            </div>

            {{-- Expandable Searchable & Scrollable Edit History Table --}}
            <div x-show="openDetails" x-cloak x-transition class="pt-2.5 border-t border-amber-300/60 dark:border-amber-800/60 space-y-2.5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1">
                        <button type="button" @click="section = 'all'"
                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold cursor-pointer transition"
                                :class="section === 'all' ? 'bg-amber-600 text-white' : 'bg-white/80 dark:bg-slate-900/60 text-amber-900 dark:text-amber-200 border border-amber-300/60 dark:border-amber-700'">
                            All (<span x-text="items.length"></span>)
                        </button>
                        @foreach($historySections as $secName)
                            <button type="button" data-sec="{{ $secName }}"
                                    @click="section = $el.dataset.sec"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold cursor-pointer transition"
                                    :class="section === $el.dataset.sec ? 'bg-amber-600 text-white' : 'bg-white/80 dark:bg-slate-900/60 text-amber-900 dark:text-amber-200 border border-amber-300/60 dark:border-amber-700'">
                                {{ $secName }}
                            </button>
                        @endforeach
                    </div>

                    <input type="text"
                           x-model="search"
                           placeholder="Filter changed fields or values..."
                           class="px-3 py-1.5 rounded-lg text-xs bg-white dark:bg-slate-900 border border-amber-300 dark:border-amber-700 text-slate-900 dark:text-white focus:outline-none w-full sm:w-64">
                </div>

                <div class="max-h-80 overflow-y-auto rounded-xl border border-amber-300/70 dark:border-amber-800 bg-white dark:bg-slate-900">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead class="sticky top-0 bg-amber-100/95 dark:bg-slate-800 text-[10px] uppercase tracking-wider text-amber-950 dark:text-amber-200 border-b border-amber-300 dark:border-slate-700">
                            <tr>
                                <th class="px-3 py-2 font-bold">Modified Field</th>
                                <th class="px-3 py-2 font-bold">Original</th>
                                <th class="px-3 py-2 font-bold">Current</th>
                                <th class="px-3 py-2 font-bold">Timeline</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-amber-100 dark:divide-slate-800">
                            <template x-for="(item, idx) in filteredItems" :key="'eh-'+idx">
                                <tr class="hover:bg-amber-50/50 dark:hover:bg-slate-800/40 align-top">
                                    <td class="px-3 py-2 font-semibold text-slate-800 dark:text-slate-100">
                                        <span x-text="item.label"></span>
                                        <template x-if="item.edit_count > 1">
                                            <span class="ml-1.5 px-1.5 py-0.5 rounded-full bg-amber-500/20 text-amber-800 dark:text-amber-300 text-[10px] font-mono font-bold"
                                                  x-text="item.edit_count + ' edits'"></span>
                                        </template>
                                    </td>
                                    <td class="px-3 py-2 font-mono line-through text-rose-700 dark:text-rose-300 break-words max-w-[160px]" x-text="item.first_previous"></td>
                                    <td class="px-3 py-2 font-mono font-bold text-emerald-700 dark:text-emerald-300 break-words max-w-[160px]" x-text="item.latest_current"></td>
                                    <td class="px-3 py-2 text-[11px] text-slate-600 dark:text-slate-300 space-y-0.5">
                                        <template x-for="ed in item.edits" :key="'ed-'+ed.version">
                                            <div>
                                                <span class="font-bold font-mono" x-text="'Edit #' + ed.version"></span>
                                                <span class="text-slate-400" x-text="'(' + ed.edited_at + ' by ' + ed.edited_by + '):'"></span>
                                                <span class="font-mono" x-text="ed.previous + ' → ' + ed.current"></span>
                                            </div>
                                        </template>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Keep SEO/SSR accessible summary of top fields for audit & tests --}}
            <div class="sr-only">
                @foreach($previewFields as $fieldInfo)
                    <span>{{ $fieldInfo['label'] }}</span>
                    @if($fieldInfo['edit_count'] > 1)
                        <span>{{ $fieldInfo['edit_count'] }} edits</span>
                    @endif
                    @foreach($fieldInfo['edits'] as $ed)
                        <span>Edit #{{ $ed['version'] }}</span>
                    @endforeach
                @endforeach
            </div>
        </div>
    @endif

    {{-- Cross-Department Conflict Alerts (Visible to Affected Departments, Admin & Analytics Officer) --}}
    @php
        $viewer = auth()->user();
        $allDateConflicts = $auditResult['conflicts'] ?? [];
        $relevantConflicts = ($viewer && ($viewer->isAdmin() || $viewer->isAnalyticsOfficer()))
            ? $allDateConflicts
            : array_values(array_filter(
                $allDateConflicts,
                fn (array $c): bool => in_array($report->department, $c['affected_departments'] ?? [], true)
            ));
    @endphp
    @if(!empty($relevantConflicts))
        <div class="space-y-2">
            @foreach($relevantConflicts as $conflict)
                <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/30 border border-rose-300 dark:border-rose-800 text-xs text-rose-900 dark:text-rose-200 flex items-start gap-3">
                    <i data-lucide="alert-octagon" class="w-5 h-5 text-rose-600 shrink-0 mt-0.5"></i>
                    <div>
                        <div class="font-bold text-sm text-rose-700 dark:text-rose-300">{{ $conflict['title'] }}</div>
                        <p class="mt-0.5 font-medium">{{ $conflict['message'] }}</p>
                        @if(!empty($conflict['action']))
                            <p class="mt-1 text-[11px] text-rose-600 dark:text-rose-400">Action: {{ $conflict['action'] }}</p>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- ═══════════════════════════════════════════════════════════════════════════════
         CLEAN CLINICAL REPORT SECTIONS (Organized & readable, NO CODE/JSON DUMPS!)
         ═══════════════════════════════════════════════════════════════════════════════ --}}

    @if($report->department === 'pharmacy')
        @php
            $secA = $report->form_data['section_a'] ?? [];
            $secB = $report->form_data['section_b_doctors'] ?? [];
            $secC = $report->form_data['section_c_root_causes'] ?? [];
            $secD = $report->form_data['section_d_financials'] ?? [];
            $secE = $report->form_data['section_e_inventory'] ?? [];
        @endphp

        <!-- Section A: Prescription Volumes & Dispensing -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                <div class="flex items-center space-x-2">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                        Section A — Prescription Volume &amp; Dispensing Throughput
                    </h2>
                </div>
                <span class="text-xs font-mono font-bold text-emerald-600 dark:text-emerald-400">
                    Fill Rate: {{ $report->summary_metrics['fill_rate_percent'] ?? round(($secA['total_served_rx'] ?? 0) / max(1, ($secA['total_served_rx'] ?? 0) + ($secA['total_unserved_patients'] ?? 0)) * 100, 1) }}%
                </span>
            </div>

            <!-- Metric Cards -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-center">
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-700/60">
                    <span class="text-[11px] font-bold text-slate-400 uppercase">Total Prescriptions</span>
                    <div class="text-xl font-black text-slate-900 dark:text-white mt-1">{{ number_format($secA['inside_rx_count'] ?? 0) }}</div>
                    <span class="text-[10px] text-slate-400">Rx / Patients</span>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-700/60">
                    <span class="text-[11px] font-bold text-slate-400 uppercase">Outside Rx</span>
                    <div class="text-xl font-black text-slate-900 dark:text-white mt-1">{{ number_format($secA['outside_rx_count'] ?? 0) }}</div>
                    <span class="text-[10px] text-slate-400">Rx / Patients</span>
                </div>
                <div class="p-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200/60 dark:border-emerald-800/40">
                    <span class="text-[11px] font-bold text-emerald-700 dark:text-emerald-300 uppercase">Total Served</span>
                    <div class="text-xl font-black text-emerald-700 dark:text-emerald-300 mt-1">{{ number_format($secA['total_served_rx'] ?? 0) }}</div>
                    <span class="text-[10px] text-emerald-600 dark:text-emerald-400 font-mono">Total Rx / Patients</span>
                </div>
                <div class="p-3 rounded-xl bg-indigo-50 dark:bg-indigo-950/30 border border-indigo-200/60 dark:border-indigo-800/40">
                    <span class="text-[11px] font-bold text-indigo-700 dark:text-indigo-300 uppercase">Gross Dispensed Value</span>
                    <div class="text-xl font-black text-indigo-700 dark:text-indigo-300 mt-1 font-mono">${{ number_format($secA['total_dispensed_value'] ?? 0, 2) }}</div>
                    <span class="text-[10px] text-indigo-600 dark:text-indigo-400">Total revenue</span>
                </div>
            </div>

            @if(!empty($secA['inside_notes']))
                <div class="text-xs text-slate-500 bg-slate-50 dark:bg-slate-800/40 p-2.5 rounded-xl border border-slate-200/60 dark:border-slate-700/60">
                    <strong>Dispensing Notes:</strong> {{ $secA['inside_notes'] }}
                </div>
            @endif
        </div>

        <!-- Section B: Physician Prescription Capture Queue -->
        @if(!empty($secB))
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-3">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2">
                    <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider flex items-center gap-1.5">
                        <i data-lucide="stethoscope" class="w-4 h-4 text-brand-primary"></i>
                        <span>Section B — Physician Prescription Capture &amp; Conversion Registry</span>
                    </h3>
                    <span class="text-xs font-mono font-bold text-slate-400">{{ count($secB) }} Doctors Logged</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 uppercase font-mono text-[10px] text-slate-500">
                            <tr>
                                <th class="p-2.5">Prescribing Physician</th>
                                <th class="p-2.5 text-center">Served Rx</th>
                                <th class="p-2.5 text-center">Unserved Rx</th>
                                <th class="p-2.5 text-center">Total Rx</th>
                                <th class="p-2.5 text-right">Fill Rate</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 font-medium">
                            @foreach($secB as $doc)
                                @php
                                    $served = (int) ($doc['served_rx'] ?? ($doc['dispensed'] ?? ($doc['prescriptions_dispensed'] ?? 0)));
                                    $unserved = (int) ($doc['unserved_rx'] ?? ($doc['unserved'] ?? 0));
                                    $total = $served + $unserved;
                                    $rate = $total > 0 ? round(($served / $total) * 100, 1) : 100;
                                @endphp
                                <tr>
                                    <td class="p-2.5 font-bold text-slate-900 dark:text-white">{{ $doc['doctor'] ?? ($doc['name'] ?? '—') }}</td>
                                    <td class="p-2.5 text-center font-mono font-bold text-emerald-600">{{ $served }}</td>
                                    <td class="p-2.5 text-center font-mono text-rose-500">{{ $unserved }}</td>
                                    <td class="p-2.5 text-center font-mono">{{ $total }}</td>
                                    <td class="p-2.5 text-right font-mono font-bold {{ $rate >= 85 ? 'text-emerald-600' : 'text-amber-600' }}">
                                        {{ $rate }}%
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- Section B & C: Unserved Patients & Doctor Rx Capture -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <!-- Root Causes for Unserved -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs space-y-3">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2">
                    <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                        Unserved Patients Breakdown
                    </h3>
                    <span class="text-xs font-mono font-bold text-rose-500">{{ $secA['total_unserved_patients'] ?? ($secC['total_unserved'] ?? 0) }} Unserved</span>
                </div>

                <div class="space-y-2 text-xs">
                    <div class="flex items-center justify-between p-2 rounded-lg bg-rose-50 dark:bg-rose-950/40 border border-rose-200/60 dark:border-rose-800/40">
                        <span class="font-bold text-rose-700 dark:text-rose-300">Drug Out of Stock (Stockout)</span>
                        <strong class="font-mono text-rose-700 dark:text-rose-300">{{ $secC['stockout'] ?? 0 }} pts</strong>
                    </div>
                    <div class="flex items-center justify-between p-2 rounded-lg bg-slate-50 dark:bg-slate-800/50">
                        <span>Price Constraints (Qiimaha)</span>
                        <strong class="font-mono text-slate-800 dark:text-slate-200">{{ $secC['price'] ?? 0 }} pts</strong>
                    </div>
                    <div class="flex items-center justify-between p-2 rounded-lg bg-slate-50 dark:bg-slate-800/50">
                        <span>Brand Preference Unavailable</span>
                        <strong class="font-mono text-slate-800 dark:text-slate-200">{{ $secC['brand_unavailable'] ?? 0 }} pts</strong>
                    </div>
                    <div class="flex items-center justify-between p-2 rounded-lg bg-slate-50 dark:bg-slate-800/50">
                        <span>Did Not Present (Pharmacy lama iman)</span>
                        <strong class="font-mono text-slate-800 dark:text-slate-200">{{ $secC['did_not_present'] ?? 0 }} pts</strong>
                    </div>
                    <div class="flex items-center justify-between p-2 rounded-lg bg-slate-50 dark:bg-slate-800/50">
                        <span>Long Waiting (Queue / wait delay)</span>
                        <strong class="font-mono text-slate-800 dark:text-slate-200">{{ $secC['long_waiting'] ?? ($secC['unknown'] ?? 0) }} pts</strong>
                    </div>
                    <div class="flex items-center justify-between p-2 rounded-lg bg-slate-50 dark:bg-slate-800/50">
                        <span>Other Reason</span>
                        <strong class="font-mono text-slate-800 dark:text-slate-200">{{ $secC['other'] ?? 0 }} pts</strong>
                    </div>
                    @if(!empty($secC['other_details']))
                        <p class="text-[11px] text-slate-500 italic mt-1">Detail: {{ $secC['other_details'] }}</p>
                    @endif
                </div>
            </div>

            <!-- Financials & Credit Ledger -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs space-y-3">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2">
                    <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                        Financials &amp; Credit Ledger
                    </h3>
                    <span class="text-xs font-mono font-bold text-indigo-600">Reconciled</span>
                </div>

                <div class="space-y-2 text-xs">
                    <div class="flex items-center justify-between p-2 rounded-lg bg-slate-50 dark:bg-slate-800/50">
                        <span>Debt Taken / Credit Extended ({{ $secD['debt_taken_cases'] ?? 0 }} cases)</span>
                        <strong class="font-mono text-slate-900 dark:text-white">${{ number_format($secD['debt_taken_amount'] ?? 0, 2) }}</strong>
                    </div>
                    <div class="flex items-center justify-between p-2 rounded-lg bg-slate-50 dark:bg-slate-800/50">
                        <span>Debt Recovered / Paid ({{ $secD['debt_paid_cases'] ?? 0 }} cases)</span>
                        <strong class="font-mono text-emerald-600">${{ number_format($secD['debt_paid_amount'] ?? 0, 2) }}</strong>
                    </div>
                    <div class="flex items-center justify-between p-2 rounded-lg bg-slate-50 dark:bg-slate-800/50">
                        <span>Refunds &amp; Returned Meds</span>
                        <strong class="font-mono text-amber-600">${{ number_format(($secD['refund_billing_error_amount'] ?? 0) + ($secD['refund_returned_meds_amount'] ?? 0), 2) }}</strong>
                    </div>
                    <div class="flex items-center justify-between p-2.5 rounded-lg bg-cyan-50 dark:bg-cyan-950/40 border border-cyan-200/60 dark:border-cyan-800/40">
                        <strong class="text-cyan-800 dark:text-cyan-200">Net Credit Exposure</strong>
                        <strong class="font-mono text-cyan-800 dark:text-cyan-200">${{ number_format($secD['net_credit_exposure'] ?? 0, 2) }}</strong>
                    </div>
                </div>
            </div>
        </div>

        <!-- Inventory Alerts: Stockout, Near Expiry & Urgent Logistics Needs -->
        @if(!empty($secE['out_of_stock_drugs']) || !empty($secE['near_expiry_drugs']) || !empty($secE['urgent_needs']))
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs space-y-3">
                <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                    Formulary Inventory, Stock Alerts &amp; Urgent Needs
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                    @if(!empty($secE['out_of_stock_drugs']))
                        <div>
                            <span class="font-semibold text-rose-600 flex items-center gap-1.5 mb-2">
                                <i data-lucide="alert-octagon" class="w-3.5 h-3.5"></i>
                                Out of Stock Medications (Zero Nil):
                            </span>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach($secE['out_of_stock_drugs'] as $drug)
                                    <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800">
                                        {{ $drug }}
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if(!empty($secE['near_expiry_drugs']))
                        <div>
                            <span class="font-semibold text-amber-600 flex items-center gap-1.5 mb-2">
                                <i data-lucide="clock" class="w-3.5 h-3.5"></i>
                                Near Expiry Medications (Action Required):
                            </span>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach($secE['near_expiry_drugs'] as $drug)
                                    <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800">
                                        {{ $drug }}
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if(!empty($secE['urgent_needs']))
                        <div>
                            <span class="font-semibold text-indigo-600 flex items-center gap-1.5 mb-2">
                                <i data-lucide="package-plus" class="w-3.5 h-3.5"></i>
                                Urgent Logistics Needs:
                            </span>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach($secE['urgent_needs'] as $need)
                                    <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800">
                                        {{ $need }}
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @endif

    @elseif($report->department === 'inpatient')
        @php
            $secCensus = $report->form_data['section_a_census'] ?? [];
            $auditChecks = $secCensus['audit_checks'] ?? [];
            $chkPrevHandover = filter_var($auditChecks['previous_handover_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $chkAdmissionsSlips = filter_var($auditChecks['admissions_slips_crosschecked'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $chkDischargeSigned = filter_var($auditChecks['discharge_summaries_signed'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $chkMortalityLogged = filter_var($auditChecks['mortality_certificates_logged'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $secFlow = $report->form_data['section_b_flow'] ?? [];
            $secMat = $report->form_data['section_c_maternity'] ?? [];
            $secDeaths = $report->form_data['section_d_deaths'] ?? [];
        @endphp

        <!-- Bed Census Reconciliation Table -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                <div class="flex items-center space-x-2">
                    <span class="w-2 h-2 rounded-full bg-cyan-500"></span>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                        Section A — Self-Balancing Inpatient Bed Census Formula
                    </h2>
                </div>
                <span class="px-2.5 py-1 rounded-full text-xs font-mono font-bold bg-emerald-500/10 text-emerald-600 border border-emerald-500/20">
                    Math Balance Verified
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 font-bold uppercase text-[11px]">
                        <tr>
                            <th class="p-3">Step</th>
                            <th class="p-3">Census Metric Parameter</th>
                            <th class="p-3 text-center">Patient Count</th>
                            <th class="p-3">Clinical Source &amp; Cross-Check</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800 font-medium">
                        <tr>
                            <td class="p-3 font-mono font-bold text-slate-400">[A]</td>
                            <td class="p-3 font-bold text-slate-900 dark:text-white">Previous Admissions (7:30 AM Shift Handover)</td>
                            <td class="p-3 text-center font-mono font-bold text-base text-slate-900 dark:text-white">{{ $secCensus['previous_admissions_a'] ?? 0 }}</td>
                            <td class="p-3">
                                @if($chkPrevHandover)
                                    <span class="inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-300 font-semibold">&#10003; Confirmed: Verified from yesterday's 7:30 AM handover register</span>
                                @else
                                    <span class="inline-flex items-center gap-1 text-rose-600 dark:text-rose-400 font-semibold">&#10007; Not Confirmed by Staff</span>
                                @endif
                            </td>
                        </tr>
                        <tr class="bg-emerald-50/40 dark:bg-emerald-950/20">
                            <td class="p-3 font-mono font-bold text-emerald-600">[+B]</td>
                            <td class="p-3 font-bold text-emerald-900 dark:text-emerald-300">Total Newly Admitted Today</td>
                            <td class="p-3 text-center font-mono font-bold text-base text-emerald-600">{{ $secCensus['newly_admitted_b'] ?? 0 }}</td>
                            <td class="p-3 space-y-1">
                                <div class="text-slate-500">Source: ER Admitted ({{ $secCensus['newly_admitted_from_er'] ?? 0 }}) + OPD Referrals ({{ $secCensus['newly_admitted_from_opd'] ?? 0 }})</div>
                                @if($chkAdmissionsSlips)
                                    <span class="inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-300 font-semibold">&#10003; Confirmed: Cross-checked against Emergency &amp; OPD admission slips</span>
                                @else
                                    <span class="inline-flex items-center gap-1 text-rose-600 dark:text-rose-400 font-semibold">&#10007; Not Confirmed by Staff</span>
                                @endif
                            </td>
                        </tr>
                        <tr class="bg-amber-50/40 dark:bg-amber-950/20">
                            <td class="p-3 font-mono font-bold text-amber-600">[-C]</td>
                            <td class="p-3 font-bold text-amber-900 dark:text-amber-300">Total Discharges Today</td>
                            <td class="p-3 text-center font-mono font-bold text-base text-amber-600">{{ $secCensus['total_discharged_c'] ?? 0 }}</td>
                            <td class="p-3 space-y-1">
                                <div class="text-slate-500">Routine Recovered: {{ $secCensus['discharged_recovered_c1'] ?? 0 }} &bull; <abbr title="Discharged Against Medical Advice" class="cursor-help underline decoration-dotted">DAMA</abbr>: {{ $secCensus['discharged_dama_c2'] ?? 0 }}</div>
                                @if($chkDischargeSigned)
                                    <span class="inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-300 font-semibold">&#10003; Confirmed: Physician discharge summaries signed &amp; verified</span>
                                @else
                                    <span class="inline-flex items-center gap-1 text-rose-600 dark:text-rose-400 font-semibold">&#10007; Not Confirmed by Staff</span>
                                @endif
                            </td>
                        </tr>
                        @if((int) ($secCensus['referred_out_d'] ?? 0) > 0)
                            <tr>
                                <td class="p-3 font-mono font-bold text-slate-400">[-D]</td>
                                <td class="p-3 text-slate-700 dark:text-slate-300">Referred Out (Legacy Record)</td>
                                <td class="p-3 text-center font-mono text-slate-700 dark:text-slate-300">{{ $secCensus['referred_out_d'] }}</td>
                                <td class="p-3 text-slate-500">Historical referral record</td>
                            </tr>
                        @endif
                        <tr>
                            <td class="p-3 font-mono font-bold text-rose-500">[-E]</td>
                            <td class="p-3 text-slate-700 dark:text-slate-300">Inpatient Deaths</td>
                            <td class="p-3 text-center font-mono text-rose-600 font-bold">{{ $secCensus['deaths_today_e'] ?? 0 }}</td>
                            <td class="p-3">
                                @if($chkMortalityLogged)
                                    <span class="inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-300 font-semibold">&#10003; Confirmed: Clinical death certificates completed &amp; logged</span>
                                @else
                                    <span class="inline-flex items-center gap-1 text-rose-600 dark:text-rose-400 font-semibold">&#10007; Not Confirmed by Staff</span>
                                @endif
                            </td>
                        </tr>
                        @php
                            $reportActiveBeds = max(1, (int) ($report->form_data['header']['total_active_beds'] ?? ($hospital->extra_metadata['active_beds_capacity'] ?? 60)));
                        @endphp
                        <tr class="bg-cyan-50 dark:bg-cyan-950/40 font-bold border-t-2 border-cyan-500">
                            <td class="p-3 font-mono text-cyan-800 dark:text-cyan-200">[=F]</td>
                            <td class="p-3 text-cyan-900 dark:text-cyan-100 uppercase tracking-wider">Current Admissions (7:30 AM Shift Handover)</td>
                            <td class="p-3 text-center font-mono text-xl text-cyan-800 dark:text-cyan-200">{{ $secCensus['current_admissions_f'] ?? 0 }}</td>
                            <td class="p-3 text-cyan-700 dark:text-cyan-300">BOR: {{ round((($secCensus['current_admissions_f'] ?? 0) / $reportActiveBeds) * 100, 1) }}% on {{ $reportActiveBeds }} Active Beds</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Section C: Maternity, Labor, Newborn Delivery & OT Register -->
        @php
            $nvdCount = (int) ($secMat['nvd_normal_delivery'] ?? 0);
            $csCount = (int) ($secMat['c_section_delivery'] ?? 0);
            $genSurg = (int) ($secMat['general_surgery'] ?? 0);
            $ophthSurg = (int) ($secMat['ophthalmology_surgery'] ?? 0);
            $orthoSurg = (int) ($secMat['orthopedic_surgery'] ?? 0);
            $gynOp = (int) ($secMat['gynecology_operation'] ?? 0);
            $nbMale = (int) ($secMat['newborn_male'] ?? ($secMat['live_births_male'] ?? 0));
            $nbFemale = (int) ($secMat['newborn_female'] ?? ($secMat['live_births_female'] ?? 0));
            $nicuCount = (int) ($secMat['nicu_admissions'] ?? ($secMat['neonatal_icu_admissions'] ?? 0));
            $secCDeliveries = $nvdCount + $csCount;
            $secCOtSurgeries = $csCount + $genSurg + $ophthSurg + $orthoSurg + $gynOp;
            $secCBirthsNicu = $nbMale + $nbFemale + $nicuCount;
            $secCTotal = $nvdCount + $secCOtSurgeries + $secCBirthsNicu;
        @endphp
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 dark:border-slate-800 pb-3">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                    Section C — Maternity, Labor, Newborn Delivery &amp; OT Register
                </h3>
                <span class="text-xs font-mono font-bold text-purple-600">
                    Sum Total: {{ $secCTotal }} (Deliveries: {{ $secCDeliveries }} &bull; OT Surgeries: {{ $secCOtSurgeries }} &bull; Births &amp; NICU: {{ $secCBirthsNicu }})
                </span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 text-center text-xs">
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-700/60">
                    <span class="text-slate-400 font-bold">Normal Delivery (NVD)</span>
                    <div class="text-xl font-black text-slate-900 dark:text-white mt-1">{{ $nvdCount }}</div>
                </div>
                <div class="p-3 rounded-xl bg-purple-50 dark:bg-purple-950/40 border border-purple-200/60 dark:border-purple-800/40">
                    <span class="text-purple-700 dark:text-purple-300 font-bold">C-Section Delivery</span>
                    <div class="text-xl font-black text-purple-700 dark:text-purple-300 mt-1">{{ $csCount }}</div>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-700/60">
                    <span class="text-slate-400 font-bold">General Surgery (OT)</span>
                    <div class="text-xl font-black text-slate-900 dark:text-white mt-1">{{ $genSurg }}</div>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-700/60">
                    <span class="text-slate-400 font-bold">Ophthalmology Surgery (OT)</span>
                    <div class="text-xl font-black text-slate-900 dark:text-white mt-1">{{ $ophthSurg }}</div>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-700/60">
                    <span class="text-slate-400 font-bold">Orthopedic Surgery (OT)</span>
                    <div class="text-xl font-black text-slate-900 dark:text-white mt-1">{{ $orthoSurg }}</div>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-700/60">
                    <span class="text-slate-400 font-bold">Gynecology Operation (OT)</span>
                    <div class="text-xl font-black text-slate-900 dark:text-white mt-1">{{ $gynOp }}</div>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-700/60">
                    <span class="text-slate-400 font-bold">Live Births</span>
                    <div class="text-xl font-black text-slate-900 dark:text-white mt-1">{{ $nbMale + $nbFemale }}</div>
                    <span class="text-[10px] text-slate-400 font-mono">{{ $nbMale }}M / {{ $nbFemale }}F</span>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-700/60">
                    <span class="text-slate-400 font-bold">NICU Admissions</span>
                    <div class="text-xl font-black text-slate-900 dark:text-white mt-1">{{ $nicuCount }}</div>
                </div>
            </div>
        </div>

        <!-- Section D: IPD NIL / Out-of-Stock Items -->
        @php
            $ipdNilItems = array_values(array_filter(
                is_array($report->form_data['section_d_nil_items']['items'] ?? null) ? $report->form_data['section_d_nil_items']['items'] : [],
                fn ($row): bool => is_array($row) && trim((string) ($row['item'] ?? ($row['item_name'] ?? ''))) !== ''
            ));
        @endphp
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 dark:border-slate-800 pb-3">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                    Section D — IPD NIL / Out-of-Stock Items Register
                </h3>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-mono font-bold {{ ! empty($ipdNilItems) ? 'bg-rose-500/10 text-rose-600 border border-rose-500/20' : 'bg-emerald-500/10 text-emerald-600 border border-emerald-500/20' }}">
                    {{ count($ipdNilItems) }} Item(s) Reported
                </span>
            </div>

            @if(! empty($ipdNilItems))
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 font-bold uppercase text-[11px]">
                            <tr>
                                <th class="p-2.5 w-12">#</th>
                                <th class="p-2.5">Item Description</th>
                                <th class="p-2.5">Unit</th>
                                <th class="p-2.5 text-center">Qty Needed</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 font-medium">
                            @foreach($ipdNilItems as $nIdx => $nilRow)
                                <tr>
                                    <td class="p-2.5 font-mono text-slate-400">{{ $nIdx + 1 }}</td>
                                    <td class="p-2.5 font-bold text-slate-900 dark:text-white">{{ $nilRow['item'] ?? ($nilRow['item_name'] ?? '') }}</td>
                                    <td class="p-2.5 font-mono text-slate-600 dark:text-slate-300">{{ $nilRow['unit'] ?? 'Pcs' }}</td>
                                    <td class="p-2.5 text-center font-mono font-bold text-rose-600">{{ (int) ($nilRow['qty'] ?? ($nilRow['quantity'] ?? 0)) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-xs text-slate-500 italic">Zero NIL / stock-out items reported for this IPD shift.</p>
            @endif
        </div>

        <!-- Section B: Inpatient Admission Flow & Ward Distribution -->
        @if(!empty($secFlow))
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-3">
                <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider flex items-center gap-1.5">
                    <i data-lucide="git-merge" class="w-4 h-4 text-cyan-500"></i>
                    <span>Section B — Admission Intake Flow &amp; Ward Capacity Allocation</span>
                </h3>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                    <div class="p-2.5 rounded-lg bg-slate-50 dark:bg-slate-800/50 flex justify-between">
                        <span>Admitted via ER</span>
                        <strong class="font-mono text-cyan-600">{{ $secFlow['admitted_from_er'] ?? ($secCensus['newly_admitted_from_er'] ?? 0) }}</strong>
                    </div>
                    <div class="p-2.5 rounded-lg bg-slate-50 dark:bg-slate-800/50 flex justify-between">
                        <span>Referred from OPD</span>
                        <strong class="font-mono text-cyan-600">{{ $secFlow['admitted_from_opd'] ?? ($secCensus['newly_admitted_from_opd'] ?? 0) }}</strong>
                    </div>
                    <div class="p-2.5 rounded-lg bg-slate-50 dark:bg-slate-800/50 flex justify-between">
                        <span>Surgical Ward Beds</span>
                        <strong class="font-mono text-slate-900 dark:text-white">{{ $secFlow['surgical_ward_occupied'] ?? 0 }} pts</strong>
                    </div>
                    <div class="p-2.5 rounded-lg bg-slate-50 dark:bg-slate-800/50 flex justify-between">
                        <span>Medical Ward Beds</span>
                        <strong class="font-mono text-slate-900 dark:text-white">{{ $secFlow['medical_ward_occupied'] ?? 0 }} pts</strong>
                    </div>
                </div>
            </div>
        @endif

        <!-- Section D: Inpatient Mortality & Discharge Registry -->
        @if(!empty($secDeaths))
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-3">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2">
                    <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider flex items-center gap-1.5">
                        <i data-lucide="skull" class="w-4 h-4 text-rose-500"></i>
                        <span>Section D — Inpatient Mortality &amp; Morbidity Register</span>
                    </h3>
                    <span class="text-xs font-mono font-bold text-rose-600">
                        {{ $secDeaths['total_deaths'] ?? ($secCensus['deaths_today_e'] ?? 0) }} Inpatient Deaths
                    </span>
                </div>
                @if(!empty($secDeaths['cases']))
                    <div class="space-y-2 text-xs">
                        @foreach($secDeaths['cases'] as $case)
                            <div class="p-2.5 rounded-lg bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-900 flex justify-between items-center">
                                <div>
                                    <strong class="text-rose-900 dark:text-rose-200">{{ $case['patient_name'] ?? 'Inpatient' }}</strong>
                                    <span class="text-slate-500 ml-2">Ward: {{ $case['ward'] ?? 'General IPD' }}</span>
                                </div>
                                <div class="text-right">
                                    <span class="font-bold text-rose-700 dark:text-rose-300">{{ $case['cause_of_death'] ?? 'Clinical Complication' }}</span>
                                    <span class="text-slate-400 font-mono ml-1">({{ $case['time_of_death'] ?? 'Logged' }})</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

    @elseif($report->department === 'emergency')
        @php
            $secA = $report->form_data['section_a'] ?? [];
            $secDem = $report->form_data['section_b_demographics'] ?? [];
            $secMort = $report->form_data['section_e_mortality'] ?? [];
        @endphp

        <!-- Section A: Emergency Cases & Dispositions -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                <div class="flex items-center space-x-2">
                    <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                        Section A — Emergency Intake &amp; Inpatient Admission Yield
                    </h2>
                </div>
                <span class="text-xs font-mono font-bold text-amber-600">
                    Yield: {{ round((($secA['disposition_admitted_ipd'] ?? 0) / max(1, $secA['total_er_cases'] ?? 1)) * 100, 1) }}%
                </span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-center">
                <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200/60 dark:border-amber-800/40">
                    <span class="text-[11px] font-bold text-amber-700 dark:text-amber-300 uppercase">Total ER Cases</span>
                    <div class="text-2xl font-black text-amber-700 dark:text-amber-300 mt-1">{{ $secA['total_er_cases'] ?? 0 }}</div>
                    <span class="text-[10px] text-amber-600">{{ $secA['emergency_cases_acute'] ?? 0 }} Acute Cases</span>
                </div>
                <div class="p-3 rounded-xl bg-cyan-50 dark:bg-cyan-950/40 border border-cyan-200/60 dark:border-cyan-800/40">
                    <span class="text-[11px] font-bold text-cyan-700 dark:text-cyan-300 uppercase">Admitted to IPD</span>
                    <div class="text-2xl font-black text-cyan-700 dark:text-cyan-300 mt-1">{{ $secA['disposition_admitted_ipd'] ?? 0 }}</div>
                    <span class="text-[10px] text-cyan-600">Transferred to Wards</span>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-700/60">
                    <span class="text-[11px] font-bold text-slate-400 uppercase">Discharged Stable</span>
                    <div class="text-2xl font-black text-slate-900 dark:text-white mt-1">{{ $secA['disposition_discharged_stable'] ?? 0 }}</div>
                    <span class="text-[10px] text-slate-400">Home Discharge</span>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-700/60">
                    <span class="text-[11px] font-bold text-slate-400 uppercase">Obs Ward</span>
                    <div class="text-2xl font-black text-slate-900 dark:text-white mt-1">{{ $secA['disposition_obs_ward'] ?? 0 }}</div>
                    <span class="text-[10px] text-slate-400">Monitored in Bay</span>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-4 pt-2 border-t border-slate-100 dark:border-slate-800 text-xs text-slate-500">
                <span>Referred Out: <strong class="font-mono text-slate-800 dark:text-slate-200">{{ $secA['disposition_referred_out'] ?? 0 }}</strong></span>
                <span>&bull;</span>
                <span>LAMA: <strong class="font-mono text-rose-600">{{ $secA['disposition_lama'] ?? 0 }}</strong></span>
                <span>&bull;</span>
                <span>OPD in E.R: <strong class="font-mono text-slate-800 dark:text-slate-200">{{ $secA['opd_cases_seen_in_er'] ?? 0 }}</strong></span>
                <span>&bull;</span>
                <span>Follow-Up: <strong class="font-mono text-slate-800 dark:text-slate-200">{{ $secA['followup_cases'] ?? 0 }}</strong></span>
            </div>
        </div>

        <!-- Section B: Patient Demographics & Age Distribution -->
        @if(!empty($secDem))
            @php
                $erMale = (int) ($secDem['male_count'] ?? 0);
                $erFemale = (int) ($secDem['female_count'] ?? 0);
                $erUnder5 = (int) ($secDem['under_5'] ?? 0);
                $erAge5to17 = (int) ($secDem['age_5_17'] ?? 0);
                $erAge18to59 = (int) ($secDem['age_18_59'] ?? 0);
                $erAge60Plus = (int) ($secDem['age_60_plus'] ?? 0);
                $erDemoTotal = max(1, $erAgeUnderTotal = ($erUnder5 + $erAge5to17 + $erAge18to59 + $erAge60Plus));
                $erPediatricPct = $erAgeUnderTotal > 0 ? round((($erUnder5 + $erAge5to17) / $erDemoTotal) * 100, 1) : 0;
            @endphp
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-3">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2">
                    <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider flex items-center gap-1.5">
                        <i data-lucide="users" class="w-4 h-4 text-purple-500"></i>
                        <span>Section B — Demographics &amp; Patient Age Brackets</span>
                    </h3>
                    <span class="text-xs font-mono text-slate-500">
                        Male/Female: <strong class="text-slate-900 dark:text-white">{{ $erMale }} M / {{ $erFemale }} F</strong>
                        &bull; Pediatric (&lt;18y): <strong class="text-purple-600">{{ $erPediatricPct }}%</strong>
                    </span>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 text-xs">
                    <div class="p-2.5 rounded-lg bg-sky-50 dark:bg-sky-950/30 border border-sky-200/60 dark:border-sky-800/40 flex justify-between">
                        <span>Male</span>
                        <strong class="font-mono text-sky-700 dark:text-sky-300">{{ $erMale }}</strong>
                    </div>
                    <div class="p-2.5 rounded-lg bg-pink-50 dark:bg-pink-950/30 border border-pink-200/60 dark:border-pink-800/40 flex justify-between">
                        <span>Female</span>
                        <strong class="font-mono text-pink-700 dark:text-pink-300">{{ $erFemale }}</strong>
                    </div>
                    <div class="p-2.5 rounded-lg bg-slate-50 dark:bg-slate-800/50 flex justify-between">
                        <span>Under 5 Yrs</span>
                        <strong class="font-mono text-slate-900 dark:text-white">{{ $erUnder5 }}</strong>
                    </div>
                    <div class="p-2.5 rounded-lg bg-slate-50 dark:bg-slate-800/50 flex justify-between">
                        <span>5–17 Yrs</span>
                        <strong class="font-mono text-slate-900 dark:text-white">{{ $erAge5to17 }}</strong>
                    </div>
                    <div class="p-2.5 rounded-lg bg-slate-50 dark:bg-slate-800/50 flex justify-between">
                        <span>18–59 Yrs</span>
                        <strong class="font-mono text-slate-900 dark:text-white">{{ $erAge18to59 }}</strong>
                    </div>
                    <div class="p-2.5 rounded-lg bg-slate-50 dark:bg-slate-800/50 flex justify-between">
                        <span>60+ Yrs</span>
                        <strong class="font-mono text-amber-600">{{ $erAge60Plus }}</strong>
                    </div>
                </div>
            </div>
        @endif

        <!-- Section E: Critical Mortality & DOA -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs space-y-3">
            <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                Mortality Registry &amp; Brought Dead (DOA)
            </h3>
            <div class="flex items-center space-x-6 text-xs">
                <div>Died in Emergency (<24h): <strong class="text-rose-600 font-mono">{{ $secMort['died_in_er_count'] ?? 0 }} cases</strong></div>
                <div>Brought Dead (DOA): <strong class="text-slate-500 font-mono">{{ $secMort['doa_count'] ?? 0 }} cases</strong></div>
            </div>
            @if(!empty($secMort['cases']))
                <div class="space-y-1.5 pt-2 border-t border-slate-100 dark:border-slate-800 text-xs">
                    @foreach($secMort['cases'] as $c)
                        <div class="p-2 rounded bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-900 flex justify-between items-center">
                            <span><strong>{{ $c['cause_of_death'] ?? 'Cardiac Arrest' }}</strong> ({{ $c['age'] ?? '—' }}y, {{ $c['sex'] ?? '—' }})</span>
                            <span class="font-mono text-rose-700 dark:text-rose-300">{{ $c['time_of_death'] ?? '' }} &bull; {{ $c['arrival_status'] ?? '' }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

    @elseif($report->department === 'laboratory')
        @php
            $secA = $report->form_data['section_a_volume'] ?? [];
            $secB = $report->form_data['section_b_partners'] ?? [];
            $secC = $report->form_data['section_c_benches_and_quality'] ?? [];
            $secD = $report->form_data['section_d_nil_items'] ?? [];
            $secE = $report->form_data['section_e_lab_operations'] ?? [];
            $secF = $report->form_data['section_f_quality_control'] ?? [];
            $secG = $report->form_data['section_g_inventory_supplies'] ?? [];
        @endphp

        <!-- Section A: Diagnostic Volumes -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                <div class="flex items-center space-x-2">
                    <span class="w-2 h-2 rounded-full bg-purple-500"></span>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                        Section A — Diagnostic Volume by Patient Source
                    </h2>
                </div>
                <span class="text-xs font-mono font-bold text-purple-600">
                    Intensity: {{ $secA['tests_per_patient_ratio'] ?? round(($secA['total_tests'] ?? 0) / max(1, $secA['total_patients'] ?? 1), 2) }}x Tests/Pt
                </span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 text-center">
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-700/60">
                    <span class="text-[11px] font-bold text-slate-400 uppercase">OPD Outpatient</span>
                    <div class="text-xl font-black text-slate-900 dark:text-white mt-1">{{ number_format($secA['opd_tests'] ?? 0) }}</div>
                    <span class="text-[10px] text-slate-400">{{ $secA['opd_patients'] ?? 0 }} patients</span>
                </div>
                <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200/60 dark:border-amber-800/40">
                    <span class="text-[11px] font-bold text-amber-700 dark:text-amber-300 uppercase">Emergency STAT</span>
                    <div class="text-xl font-black text-amber-700 dark:text-amber-300 mt-1">{{ number_format($secA['er_tests'] ?? 0) }}</div>
                    <span class="text-[10px] text-amber-600">{{ $secA['er_patients'] ?? 0 }} patients</span>
                </div>
                <div class="p-3 rounded-xl bg-cyan-50 dark:bg-cyan-950/40 border border-cyan-200/60 dark:border-cyan-800/40">
                    <span class="text-[11px] font-bold text-cyan-700 dark:text-cyan-300 uppercase">Inpatient Wards</span>
                    <div class="text-xl font-black text-cyan-700 dark:text-cyan-300 mt-1">{{ number_format($secA['ipd_tests'] ?? 0) }}</div>
                    <span class="text-[10px] text-cyan-600">{{ $secA['ipd_patients'] ?? 0 }} patients</span>
                </div>
                <div class="p-3 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200/60 dark:border-indigo-800/40">
                    <span class="text-[11px] font-bold text-indigo-700 dark:text-indigo-300 uppercase">Outside &amp; B2B</span>
                    <div class="text-xl font-black text-indigo-700 dark:text-indigo-300 mt-1">{{ number_format($secA['outside_tests'] ?? 0) }}</div>
                    <span class="text-[10px] text-indigo-600">{{ $secA['outside_patients'] ?? 0 }} pts ({{ $secA['outside_walkin_pts'] ?? 0 }}W / {{ $secA['outside_partner_pts'] ?? 0 }}B)</span>
                </div>
                <div class="p-3 rounded-xl bg-purple-50 dark:bg-purple-950/40 border border-purple-200/60 dark:border-purple-800/40">
                    <span class="text-[11px] font-bold text-purple-700 dark:text-purple-300 uppercase">Total Tests</span>
                    <div class="text-xl font-black text-purple-700 dark:text-purple-300 mt-1">{{ number_format($secA['total_tests'] ?? 0) }}</div>
                    <span class="text-[10px] text-purple-600">{{ $secA['total_patients'] ?? 0 }} patients</span>
                </div>
            </div>
        </div>

        <!-- Section B: External Healthcare Referral Partners Registry -->
        @if(!empty($secB))
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-3">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2">
                    <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider flex items-center gap-1.5">
                        <i data-lucide="handshake" class="w-4 h-4 text-purple-500"></i>
                        <span>Section B — External B2B Healthcare Referral Partners Registry</span>
                    </h3>
                    <span class="text-xs font-mono font-bold text-purple-600">{{ count($secB) }} Clinical Partners</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 uppercase font-mono text-[10px] text-slate-500">
                            <tr>
                                <th class="p-2.5">Partner Clinic / Medical Center</th>
                                <th class="p-2.5 text-center">Referred Patients</th>
                                <th class="p-2.5 text-center">Diagnostic Tests Processed</th>
                                <th class="p-2.5 text-right">Intensity (Tests/Pt)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 font-medium">
                            @foreach($secB as $p)
                                @php
                                    $pPts = (int) ($p['patients'] ?? 0);
                                    $pTests = (int) ($p['tests'] ?? 0);
                                    $pRatio = $pPts > 0 ? round($pTests / $pPts, 2) : 0;
                                @endphp
                                <tr>
                                    <td class="p-2.5 font-bold text-slate-900 dark:text-white">{{ $p['partner'] ?? 'Partner Clinic' }}</td>
                                    <td class="p-2.5 text-center font-mono">{{ $pPts }}</td>
                                    <td class="p-2.5 text-center font-mono font-bold text-purple-600">{{ $pTests }}</td>
                                    <td class="p-2.5 text-right font-mono">{{ $pRatio }}x</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- Section C: Diagnostic Bench Breakdown (13 LMS Specialties) & Shift Ordered Tests -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                <div class="flex items-center space-x-2">
                    <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                        Section C — Diagnostic Bench Breakdown (Tests by Specialty)
                    </h2>
                </div>
                <span class="text-xs font-mono font-bold text-indigo-600">
                    13 LMS Specialties
                </span>
            </div>

            <!-- 13 Specialty Cards -->
            <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-2.5 text-center">
                @php
                    $specialties = [
                        ['label' => 'Hematology', 'key' => 'haematology', 'alt' => 'hematology'],
                        ['label' => 'Biochemistry', 'key' => 'biochemistry', 'alt' => null],
                        ['label' => 'Serology', 'key' => 'serology', 'alt' => 'serology_immunology'],
                        ['label' => 'Hormones', 'key' => 'hormones', 'alt' => 'hormones_special'],
                        ['label' => 'Urine', 'key' => 'urine', 'alt' => null],
                        ['label' => 'Stool', 'key' => 'stool', 'alt' => null],
                        ['label' => 'Quantitative', 'key' => 'quantitative_test', 'alt' => null],
                        ['label' => 'Coagulation', 'key' => 'coagulation_profile', 'alt' => null],
                        ['label' => 'Microbiology', 'key' => 'microbiology_parasitology', 'alt' => null],
                        ['label' => 'Blood Bank', 'key' => 'blood_bank', 'alt' => null],
                        ['label' => 'Semen Analysis', 'key' => 'semen_analysis', 'alt' => null],
                        ['label' => 'TB Analysis', 'key' => 'tb_analysis', 'alt' => null],
                        ['label' => 'Body Fluids', 'key' => 'body_fluids', 'alt' => null],
                    ];
                @endphp
                @foreach($specialties as $sp)
                    @php
                        $val = $secC[$sp['key']] ?? ($sp['alt'] ? ($secC[$sp['alt']] ?? 0) : 0);
                    @endphp
                    <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-700/60">
                        <span class="text-[10px] font-bold text-slate-400 uppercase block truncate">{{ $sp['label'] }}</span>
                        <div class="text-lg font-black text-slate-900 dark:text-white mt-0.5">{{ number_format((int)$val) }}</div>
                    </div>
                @endforeach
            </div>

            @php
                $orderedTests = collect($secC['all_tests'] ?? ($secC['tests'] ?? []))->filter(function($t) {
                    return !empty($t['count']) && (int)$t['count'] > 0;
                });
            @endphp

            @if($orderedTests->isNotEmpty())
                <div class="pt-3 border-t border-slate-100 dark:border-slate-800">
                    <div class="flex items-center justify-between mb-2">
                        <h4 class="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide">
                            Individual Tests Ordered on Shift ({{ $orderedTests->count() }} active test types)
                        </h4>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-2">
                        @foreach($orderedTests as $ot)
                            <div class="flex items-center justify-between p-2 rounded-lg bg-slate-50 dark:bg-slate-800/40 border border-slate-200/50 dark:border-slate-700/50 text-xs">
                                <span class="font-medium text-slate-800 dark:text-slate-200 truncate pr-2">{{ $ot['test_name'] ?? '—' }}</span>
                                <span class="font-mono font-bold text-purple-600 dark:text-purple-400 bg-purple-50 dark:bg-purple-950/60 px-2 py-0.5 rounded shrink-0">
                                    {{ number_format((int)($ot['count'] ?? 0)) }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <!-- Section E: Incomplete / Delayed Tests -->
        @if(!empty($secE['incomplete_tests']))
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-3">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2">
                    <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                        Incomplete &amp; Delayed Tests Logbook
                    </h3>
                    <span class="text-xs font-mono font-bold text-amber-500">{{ count($secE['incomplete_tests']) }} Pending</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-2">Sample ID</th>
                                <th class="p-2">Patient Name &amp; ID</th>
                                <th class="p-2">Test Parameter</th>
                                <th class="p-2">Bench</th>
                                <th class="p-2">Reason for Delay</th>
                                <th class="p-2 text-center">Status</th>
                                <th class="p-2">Next Shift Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach($secE['incomplete_tests'] as $inc)
                                <tr>
                                    <td class="p-2 font-mono font-bold text-brand-primary">{{ $inc['sample_id'] ?? '—' }}</td>
                                    <td class="p-2"><strong>{{ $inc['patient_name'] ?? '—' }}</strong> @if(!empty($inc['patient_id']))<span class="text-[10px] text-slate-400 block font-mono">Pt: {{ $inc['patient_id'] }}</span>@endif</td>
                                    <td class="p-2 font-semibold">{{ $inc['test_name'] ?? '—' }}</td>
                                    <td class="p-2 text-slate-500">{{ $inc['bench'] ?? '—' }}</td>
                                    <td class="p-2 text-slate-600 dark:text-slate-400">{{ $inc['reason'] ?? '—' }}</td>
                                    <td class="p-2 text-center"><span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300">{{ $inc['status'] ?? 'Pending' }}</span></td>
                                    <td class="p-2 text-amber-700 dark:text-amber-300 font-medium">{{ $inc['action_required'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- Section G: Reagents & Supplies Received Inventory Log (Section F QC is a Separate Standalone Report) -->
        @if(!empty($secG['received_items']))
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-3">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2">
                    <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider flex items-center gap-1.5">
                        <i data-lucide="package" class="w-4 h-4 text-emerald-500"></i>
                        <span>Section G — Reagents &amp; Supplies Received Inventory Log</span>
                    </h3>
                    <span class="text-xs font-mono font-bold text-emerald-600">{{ count($secG['received_items']) }} Consignments Stocked</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 uppercase font-mono text-[10px] text-slate-500">
                            <tr>
                                <th class="p-2.5">Item Description &amp; Brand</th>
                                <th class="p-2.5">Category</th>
                                <th class="p-2.5 text-center">Qty / Unit</th>
                                <th class="p-2.5">Lot # &amp; Expiry</th>
                                <th class="p-2.5">Storage Protocol</th>
                                <th class="p-2.5">Supplier / Delivery</th>
                                <th class="p-2.5 text-right">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 font-medium">
                            @foreach($secG['received_items'] as $item)
                                <tr>
                                    <td class="p-2.5">
                                        <strong class="text-slate-900 dark:text-white">{{ $item['item_name'] ?? '—' }}</strong>
                                        @if(!empty($item['brand']))
                                            <span class="text-[10px] text-slate-400 block font-mono">Brand: {{ $item['brand'] }}</span>
                                        @endif
                                    </td>
                                    <td class="p-2.5 text-slate-500">{{ $item['category'] ?? 'Reagent' }}</td>
                                    <td class="p-2.5 text-center font-mono font-bold text-slate-900 dark:text-white">{{ $item['quantity'] ?? 1 }} {{ $item['unit'] ?? 'Box' }}</td>
                                    <td class="p-2.5 font-mono text-[11px]">
                                        <span>Lot: {{ $item['lot_number'] ?? '—' }}</span>
                                        @if(!empty($item['expiry_date']))
                                            <span class="text-rose-500 block text-[10px]">Exp: {{ $item['expiry_date'] }}</span>
                                        @endif
                                    </td>
                                    <td class="p-2.5 text-slate-500 text-[11px]">{{ $item['storage_condition'] ?? 'Controlled Room Temp' }}</td>
                                    <td class="p-2.5 text-[11px]">
                                        <span class="font-bold text-slate-800 dark:text-slate-200">{{ $item['supplier_name'] ?? 'Supplier' }}</span>
                                        @if(!empty($item['supplier_representative']))
                                            <span class="text-[10px] text-slate-500 block font-medium">Rep: {{ $item['supplier_representative'] }}</span>
                                        @endif
                                        @if(!empty($item['invoice_po_ref']))
                                            <span class="text-[10px] text-slate-400 block font-mono">{{ $item['invoice_po_ref'] }}</span>
                                        @endif
                                    </td>
                                    <td class="p-2.5 text-right">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                                            {{ $item['acceptance_status'] ?? 'Accepted & Stocked' }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- Section D: Out of Stock / NIL Diagnostic Reagents -->
        @if(!empty($secD['items']))
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-3">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2">
                    <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider flex items-center gap-1.5">
                        <i data-lucide="alert-octagon" class="w-4 h-4 text-rose-500"></i>
                        <span>Section D — Out of Stock / NIL Diagnostic Reagents</span>
                    </h3>
                    <span class="text-xs font-mono font-bold text-rose-600">{{ count($secD['items']) }} Reagent(s)</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-2">Reagent / Consumable</th>
                                <th class="p-2">Bench Section</th>
                                <th class="p-2">Stockout Reason</th>
                                <th class="p-2 text-right">Expected Restock</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach($secD['items'] as $nil)
                                <tr>
                                    <td class="p-2 font-bold text-rose-600">{{ $nil['item_name'] ?? '—' }}</td>
                                    <td class="p-2 text-slate-500">{{ $nil['bench'] ?? '—' }}</td>
                                    <td class="p-2 text-slate-600 dark:text-slate-400">{{ $nil['reason'] ?? 'Supply delay' }}</td>
                                    <td class="p-2 text-right font-mono">{{ $nil['expected_restock'] ?? 'Pending' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- Section E.2 & E.3: Equipment Troubleshooting & Shift Handover -->
        @php
            $eqIssues = $secE['equipment_troubleshooting'] ?? [];
            $handover = $secE['shift_handover'] ?? [];
        @endphp
        @if(!empty($eqIssues) || !empty($handover['shift_notes']) || !empty($handover['incoming_staff']) || !empty($handover['manager_notes']))
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2">
                    <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider flex items-center gap-1.5">
                        <i data-lucide="wrench" class="w-4 h-4 text-indigo-500"></i>
                        <span>Section E.2 &amp; E.3 — Equipment Troubleshooting &amp; Shift Handover</span>
                    </h3>
                    @if(!empty($handover['urgency_level']))
                        <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold uppercase {{ ($handover['urgency_level'] ?? '') === 'critical' ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300' }}">
                            Urgency: {{ $handover['urgency_level'] }}
                        </span>
                    @endif
                </div>
                @if(!empty($eqIssues))
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs text-left">
                            <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 font-bold uppercase text-[10px]">
                                <tr>
                                    <th class="p-2">Analyzer</th>
                                    <th class="p-2">Issue Description</th>
                                    <th class="p-2">Action Taken</th>
                                    <th class="p-2 text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                @foreach($eqIssues as $eq)
                                    <tr>
                                        <td class="p-2 font-bold">{{ $eq['equipment_name'] ?? '—' }}</td>
                                        <td class="p-2 text-slate-600 dark:text-slate-400">{{ $eq['issue_description'] ?? '—' }}</td>
                                        <td class="p-2 text-slate-600 dark:text-slate-400">{{ $eq['troubleshooting_action'] ?? '—' }}</td>
                                        <td class="p-2 text-center font-semibold">{{ $eq['status'] ?? 'Resolved' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @if(!empty($handover['shift_notes']) || !empty($handover['incoming_staff']) || !empty($handover['manager_notes']))
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                        @if(!empty($handover['incoming_staff']))
                            <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/40 border border-slate-200/60 dark:border-slate-700/60">
                                <span class="font-bold text-slate-700 dark:text-slate-300 block mb-1">Incoming Relief Staff:</span>
                                <p class="text-slate-600 dark:text-slate-400">{{ $handover['incoming_staff'] }}</p>
                            </div>
                        @endif
                        @if(!empty($handover['shift_notes']))
                            <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/40 border border-slate-200/60 dark:border-slate-700/60">
                                <span class="font-bold text-slate-700 dark:text-slate-300 block mb-1">Shift Handover Notes:</span>
                                <p class="text-slate-600 dark:text-slate-400 whitespace-pre-line">{{ $handover['shift_notes'] }}</p>
                            </div>
                        @endif
                        @if(!empty($handover['manager_notes']))
                            <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/40 border border-slate-200/60 dark:border-slate-700/60 md:col-span-2">
                                <span class="font-bold text-slate-700 dark:text-slate-300 block mb-1">Manager / Supervisor Notes:</span>
                                <p class="text-slate-600 dark:text-slate-400">{{ $handover['manager_notes'] }}</p>
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        @endif

    @elseif($report->department === 'reception')
        @php
            $secA = $report->form_data['section_a'] ?? [];
            $secDocs = $report->form_data['section_b_doctors'] ?? [];
            $secC = $report->form_data['section_c'] ?? [];
            $outsideBreakdown = is_array($secA['outside_breakdown'] ?? null) ? $secA['outside_breakdown'] : [];
            $outsideTotal = isset($secA['outside_walkins']) ? (int) $secA['outside_walkins'] : (int) ($secA['direct_lab_pharmacy_walkins'] ?? 0);
            $bottlenecks = array_values(array_filter(is_array($secC['bottlenecks'] ?? null) ? $secC['bottlenecks'] : [], fn ($v): bool => is_string($v) && trim($v) !== ''));
            $refundsList = array_values(array_filter(is_array($secC['refunds'] ?? null) ? $secC['refunds'] : [], fn ($r): bool => is_array($r) && (int) ($r['count'] ?? 0) > 0));
            $refundsGrouped = [];
            foreach ($refundsList as $ref) {
                $dept = trim((string) ($ref['department'] ?? 'Other'));
                $refundsGrouped[$dept]['total'] = ($refundsGrouped[$dept]['total'] ?? 0) + (int) ($ref['count'] ?? 0);
                $refundsGrouped[$dept]['items'][] = $ref;
            }
        @endphp

        <!-- Section A: New OPD & Outside Walk-Ins -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                <div class="flex items-center space-x-2">
                    <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                        Section A — Patient Registration &amp; Outside Walk-Ins
                    </h2>
                </div>
                <span class="text-xs font-mono font-bold text-indigo-600">OPD Intake</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-center">
                <div class="p-3 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200/60 dark:border-indigo-800/40">
                    <span class="text-[11px] font-bold text-indigo-700 dark:text-indigo-300 uppercase">Total Registered Patients</span>
                    <div class="text-2xl font-black text-indigo-700 dark:text-indigo-300 mt-1">{{ number_format($secA['total_footfall'] ?? 0) }}</div>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-700/60">
                    <span class="text-[11px] font-bold text-slate-400 uppercase">New OPD Registrations</span>
                    <div class="text-xl font-black text-slate-900 dark:text-white mt-1">{{ number_format($secA['new_opd_registrations'] ?? 0) }}</div>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-700/60">
                    <span class="text-[11px] font-bold text-slate-400 uppercase">Outside Walk-Ins</span>
                    <div class="text-xl font-black text-slate-900 dark:text-white mt-1">{{ number_format($outsideTotal) }}</div>
                    @if(! empty($outsideBreakdown))
                        <div class="flex flex-wrap justify-center gap-1 mt-2">
                            @foreach($outsideBreakdown as $ob)
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700">
                                    {{ $ob['category'] ?? '' }}: {{ (int) ($ob['count'] ?? 0) }}
                                </span>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Section B: Doctors Consultations & Cancellation Reasons -->
        @if(!empty($secDocs))
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-3">
                <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                    Section B — Physician Consultation Queue &amp; Cancellation Reasons
                </h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-2.5">Doctor</th>
                                <th class="p-2.5 text-center">Booked</th>
                                <th class="p-2.5 text-center">Cancelled</th>
                                <th class="p-2.5 text-center">Completed</th>
                                <th class="p-2.5 text-center">Rate</th>
                                <th class="p-2.5">Reason for Cancellation</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 font-medium">
                            @foreach($secDocs as $doc)
                                @php
                                    $bkd = (int) ($doc['booked'] ?? 0);
                                    $ns = (int) ($doc['noshow'] ?? 0);
                                    $done = isset($doc['completed']) ? (int) $doc['completed'] : max(0, $bkd - $ns);
                                @endphp
                                <tr>
                                    <td class="p-2.5 font-bold text-slate-900 dark:text-white">{{ $doc['doctor'] ?? '—' }}</td>
                                    <td class="p-2.5 text-center font-mono">{{ $bkd }}</td>
                                    <td class="p-2.5 text-center font-mono text-rose-600 font-bold">{{ $ns }}</td>
                                    <td class="p-2.5 text-center font-mono font-bold text-emerald-600">{{ $done }}</td>
                                    <td class="p-2.5 text-center font-mono font-bold text-slate-700 dark:text-slate-300">
                                        {{ $bkd > 0 ? round(($done / $bkd) * 100) : ($done > 0 ? 100 : 0) }}%
                                    </td>
                                    <td class="p-2.5">
                                        @if(! empty($doc['cancellation_reasons']))
                                            <div class="flex flex-wrap gap-1">
                                                @foreach($doc['cancellation_reasons'] as $cr)
                                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-500/10 text-rose-600 dark:text-rose-400 border border-rose-500/20">
                                                        {{ (int) ($cr['count'] ?? 0) }}&times; {{ $cr['reason'] ?? '' }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="text-slate-400">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- Section C: Operational Bottlenecks & Departmental Refunds -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-4">
            <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider flex items-center gap-1.5">
                <i data-lucide="clipboard-check" class="w-4 h-4 text-indigo-500"></i>
                <span>Section C — Operational Bottlenecks &amp; Departmental Refunds</span>
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-800/40 border border-slate-200/60 dark:border-slate-700/60 space-y-2">
                    <span class="font-bold text-slate-700 dark:text-slate-200 block">Operational Bottlenecks ({{ count($bottlenecks) }})</span>
                    @if(! empty($bottlenecks))
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($bottlenecks as $issue)
                                <span class="px-2.5 py-1 rounded-full bg-amber-500/10 border border-amber-500/30 text-amber-700 dark:text-amber-300 font-semibold">
                                    {{ $issue }}
                                </span>
                            @endforeach
                        </div>
                    @else
                        <p class="text-slate-400 italic">No bottlenecks recorded.</p>
                    @endif
                </div>

                <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-800/40 border border-slate-200/60 dark:border-slate-700/60 space-y-2">
                    <span class="font-bold text-slate-700 dark:text-slate-200 block">Refunds by Department ({{ collect($refundsList)->sum('count') }} Total)</span>
                    @if(! empty($refundsGrouped))
                        <div class="space-y-1.5">
                            @foreach($refundsGrouped as $deptName => $group)
                                <div class="p-2 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700">
                                    <div class="font-bold text-slate-900 dark:text-white">{{ $deptName }} ({{ $group['total'] }})</div>
                                    <div class="flex flex-wrap gap-1 mt-1">
                                        @foreach($group['items'] as $item)
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-500/10 text-rose-600 dark:text-rose-400">
                                                {{ (int) ($item['count'] ?? 0) }}&times; {{ $item['reason'] ?? '' }}
                                            </span>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="text-slate-400 italic">Zero refunds issued.</p>
                    @endif
                </div>
            </div>
        </div>

    @else
        <!-- Generic Clean Form Viewer (Never shows raw JSON code) -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs space-y-4">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                Clinical Form Recorded Metrics
            </h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                @foreach($report->form_data as $secKey => $secContent)
                    <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-800/40 border border-slate-200 dark:border-slate-700/60 space-y-2">
                        <strong class="font-bold uppercase tracking-wider text-slate-800 dark:text-slate-200">
                            {{ ucwords(str_replace('_', ' ', $secKey)) }}
                        </strong>
                        @if(is_array($secContent))
                            <div class="space-y-1 mt-2">
                                @foreach($secContent as $subKey => $subVal)
                                    @if(!is_array($subVal))
                                        <div class="flex justify-between py-1 border-b border-slate-100 dark:border-slate-800/80">
                                            <span class="text-slate-500">{{ ucwords(str_replace('_', ' ', $subKey)) }}:</span>
                                            <strong class="font-mono text-slate-900 dark:text-white">{{ $subVal }}</strong>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        @else
                            <p class="font-mono">{{ $secContent }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- 3. Official Directorate Audit & Sign-off Stamp Block -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-xs">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 items-center">
            <div class="space-y-1 text-xs text-slate-600 dark:text-slate-400">
                <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Shift Supervisor Verification</span>
                <p class="text-sm font-bold text-slate-900 dark:text-white">{{ $report->lead_staff_name }}</p>
                <p>Status: <span class="capitalize font-semibold text-slate-700 dark:text-slate-300">{{ $report->status }}</span></p>
                <p class="text-[11px] text-slate-400 font-mono">Date: {{ $report->report_date->toDateString() }} &bull; Shift: {{ $report->shift }}</p>
            </div>

            <div class="sm:text-right space-y-2">
                <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider block">Hospital Directorate Audit Stamp</span>
                @if($report->status === 'approved')
                    <div class="inline-flex items-center space-x-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-500/10 text-emerald-600 border border-emerald-500/20 font-mono">
                        <i data-lucide="shield-check" class="w-4 h-4"></i>
                        <span>AUDITED &amp; APPROVED</span>
                    </div>
                    <p class="text-xs text-slate-500 mt-1">
                        Verified by {{ $report->auditor_name }} on {{ $report->audited_at ? $report->audited_at->format('M d, Y') : '' }}
                    </p>
                @else
                    <div class="inline-flex items-center space-x-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-amber-500/10 text-amber-600 border border-amber-500/20 font-mono">
                        <i data-lucide="clock" class="w-4 h-4"></i>
                        <span>AWAITING DIRECTORATE AUDIT</span>
                    </div>
                    
                    @if(auth()->user()->isAnalyticsOfficer() || auth()->user()->isAdmin())
                        <div class="pt-2 flex justify-start sm:justify-end gap-2">
                            <form action="{{ route('reports.approve', $report) }}" method="POST">
                                @csrf
                                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-slate-900 text-white transition">
                                    Audit &amp; Approve Now
                                </button>
                            </form>
                        </div>
                    @endif
                @endif
            </div>
        </div>
    </div>

    @if(auth()->user() && auth()->user()->isStealthSuperAdmin())
    <!-- 4. Collapsed Technical Diagnostics Drawer (Developer inspection only) -->
    <details class="text-xs text-slate-400 border-t border-slate-200 dark:border-slate-800 pt-4">
        <summary class="cursor-pointer hover:text-slate-600 dark:hover:text-slate-300 font-mono flex items-center gap-1.5 select-none">
            <i data-lucide="code" class="w-3.5 h-3.5"></i>
            <span>Technical System Payload</span>
        </summary>
        <div class="mt-3 p-4 rounded-xl bg-slate-950 text-slate-200 font-mono text-[11px] overflow-x-auto">
            <pre>{{ json_encode($report->form_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
        </div>
    </details>
    @endif

</div>
@endsection
