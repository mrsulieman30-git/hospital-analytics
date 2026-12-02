@extends('layouts.app')

@section('content')
@php
    $summary = $master['summary'];
    $neverQcd = $master['never_qcd_tests'] ?? [];
    $testSummaries = $master['test_summaries'] ?? [];
    $reports = $master['reports'] ?? collect();
    $filters = $master['filters'] ?? [];
@endphp

<div class="max-w-7xl mx-auto space-y-6">

    {{-- Header --}}
    <div class="hc-card p-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="hc-badge hc-badge-purple font-mono font-bold text-xs">ANL-QC-MASTER</span>
                <span class="text-xs text-[var(--hc-text-muted)]">Generated: {{ $master['generated_at'] }}</span>
            </div>
            <h1 class="text-lg lg:text-xl font-black text-[var(--hc-text)] mt-1">
                Master Comprehensive Quality Control (QC) Report
            </h1>
            <p class="text-xs text-[var(--hc-text-muted)]">
                Full longitudinal summary of all standalone QC reports, 30-reading reagent statistical patterns, and reminder of tests never QC'd before.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="{{ route('lab.qc.index') }}" class="btn btn-secondary btn-xs py-2 px-3">
                <i data-lucide="plus-circle" class="w-3.5 h-3.5"></i>
                <span>QC Entry Register</span>
            </a>
            <a href="{{ route('lab.qc.master-print', request()->query()) }}" target="_blank" class="btn btn-secondary btn-xs py-2 px-3">
                <i data-lucide="printer" class="w-3.5 h-3.5"></i>
                <span>A4 Print Master Report</span>
            </a>
            <a href="{{ route('lab.qc.master-download', request()->query()) }}" class="btn btn-primary btn-xs py-2 px-3.5 font-bold">
                <i data-lucide="download" class="w-3.5 h-3.5"></i>
                <span>Download Master PDF</span>
            </a>
        </div>
    </div>

    {{-- Filters --}}
    <form method="GET" action="{{ route('lab.qc.master') }}" class="hc-card p-4 flex flex-wrap items-end gap-3 text-xs">
        <div>
            <label class="hc-label">From Date</label>
            <input type="date" name="start_date" value="{{ $filters['start_date'] ?? '' }}" class="hc-input font-mono text-xs">
        </div>
        <div>
            <label class="hc-label">To Date</label>
            <input type="date" name="end_date" value="{{ $filters['end_date'] ?? '' }}" class="hc-input font-mono text-xs">
        </div>
        <div>
            <label class="hc-label">Analyzer</label>
            <select name="analyzer" class="hc-input hc-select text-xs w-56">
                <option value="">All Analyzers</option>
                @foreach($analyzers as $an)
                    <option value="{{ $an }}" @selected(($filters['analyzer'] ?? '') === $an)>{{ $an }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-primary btn-xs py-2 px-4 font-bold">Filter Master Report</button>
        <a href="{{ route('lab.qc.master') }}" class="btn btn-secondary btn-xs py-2 px-3">Reset</a>
    </form>

    {{-- Executive KPIs --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 text-center">
        <div class="hc-card p-3">
            <span class="hc-label text-[10px]">QC Reports</span>
            <div class="text-2xl font-black font-mono text-[var(--hc-text)]">{{ $summary['total_reports'] }}</div>
        </div>
        <div class="hc-card p-3">
            <span class="hc-label text-[10px]">Total QC Runs</span>
            <div class="text-2xl font-black font-mono text-[var(--color-primary)]">{{ $summary['total_runs'] }}</div>
        </div>
        <div class="hc-card p-3">
            <span class="hc-label text-[10px] text-[var(--hc-success)]">Passed</span>
            <div class="text-2xl font-black font-mono text-[var(--hc-success)]">{{ $summary['passed_count'] }}</div>
        </div>
        <div class="hc-card p-3">
            <span class="hc-label text-[10px] text-[var(--hc-warning)]">Drift Warnings</span>
            <div class="text-2xl font-black font-mono text-[var(--hc-warning)]">{{ $summary['drift_count'] }}</div>
        </div>
        <div class="hc-card p-3">
            <span class="hc-label text-[10px] text-[var(--hc-danger)]">Failed Runs</span>
            <div class="text-2xl font-black font-mono text-[var(--hc-danger)]">{{ $summary['failed_count'] }}</div>
        </div>
        <div class="hc-card p-3">
            <span class="hc-label text-[10px] text-amber-600">Never QC'd</span>
            <div class="text-2xl font-black font-mono text-amber-600">{{ $summary['never_qcd_count'] }}</div>
        </div>
    </div>

    {{-- Explicit Never-QC'd Reminder Section --}}
    <div class="p-5 rounded-2xl border {{ count($neverQcd) > 0 ? 'border-amber-400 bg-amber-50 dark:bg-amber-950/35 dark:border-amber-700' : 'border-emerald-400 bg-emerald-50 dark:bg-emerald-950/30 dark:border-emerald-700' }} space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-black uppercase tracking-wider {{ count($neverQcd) > 0 ? 'text-amber-900 dark:text-amber-100' : 'text-emerald-900 dark:text-emerald-100' }} flex items-center gap-2">
                <i data-lucide="bell-ring" class="w-4 h-4"></i>
                <span>Compliance Reminder — Catalog Tests Never QC'd Before ({{ count($neverQcd) }} of {{ $summary['catalog_total'] }})</span>
            </h2>
            <span class="text-xs font-mono font-bold">Pass Rate: {{ $summary['pass_rate'] }}%</span>
        </div>

        @if(count($neverQcd) > 0)
            <p class="text-xs text-amber-900 dark:text-amber-200 font-medium">
                Reminder: The following configured laboratory tests have <strong>never had a QC calibration logged</strong> on record:
            </p>
            <div class="flex flex-wrap gap-1.5">
                @foreach($neverQcd as $missingName)
                    <a href="{{ route('lab.qc.index', ['test' => $missingName]) }}"
                       class="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-900 border border-amber-400 text-xs font-bold text-amber-900 dark:text-amber-200 hover:border-[var(--color-primary)]">
                        {{ $missingName }}
                    </a>
                @endforeach
            </div>
        @else
            <p class="text-xs text-emerald-800 dark:text-emerald-200 font-bold">
                All configured laboratory QC tests have at least one documented QC run on record.
            </p>
        @endif
    </div>

    {{-- Per-Test Status & Cumulative 30-Run Matrix --}}
    <div class="hc-card p-5 space-y-3">
        <h2 class="text-xs font-bold uppercase tracking-wider text-[var(--hc-text)]">
            Comprehensive Per-Test Status &amp; 30-Reading Cumulative Summary
        </h2>
        <div class="overflow-x-auto">
            <table class="hc-table text-xs">
                <thead>
                    <tr>
                        <th>Test Parameter</th>
                        <th>Analyzer</th>
                        <th class="text-center">Runs</th>
                        <th class="text-center">Last Date</th>
                        <th class="text-center">Latest / Std</th>
                        <th class="text-center">30-Run Mean</th>
                        <th class="text-center">Status</th>
                        <th>Pattern &amp; Auto-Analysis</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($testSummaries as $ts)
                        <tr>
                            <td class="font-bold">{{ $ts['test_name'] }}</td>
                            <td>{{ $ts['analyzer'] }}</td>
                            <td class="text-center font-mono font-bold">{{ $ts['total_runs_all_time'] }}</td>
                            <td class="text-center font-mono">{{ $ts['latest_run_date'] ?? 'Never' }}</td>
                            <td class="text-center font-mono">
                                @if($ts['never_qcd'])
                                    <span class="text-[var(--hc-text-muted)]">— / {{ $ts['standard_absorption'] }}</span>
                                @else
                                    <strong>{{ $ts['latest_measured'] }}</strong> / {{ $ts['standard_absorption'] }}
                                @endif
                            </td>
                            <td class="text-center font-mono">{{ $ts['mean_last_30'] ?? '—' }}</td>
                            <td class="text-center">
                                @if($ts['never_qcd'])
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/15 text-amber-700 dark:text-amber-300">NEVER QC'D</span>
                                @elseif($ts['latest_status'] === 'passed')
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-600 text-white">PASSED</span>
                                @elseif($ts['latest_status'] === 'drift')
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500 text-white">DRIFT</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-600 text-white">FAILED</span>
                                @endif
                            </td>
                            <td class="text-[11px] max-w-md">
                                @if($ts['never_qcd'])
                                    <span class="text-amber-700 dark:text-amber-300 italic">Pending first QC calibration run.</span>
                                @else
                                    <div class="font-bold text-[var(--color-primary)] uppercase text-[10px]">
                                        {{ str_replace('_', ' ', $ts['latest_pattern'] ?? '') }}
                                    </div>
                                    <div>{{ $ts['comparison_text'] }}</div>
                                    <div class="text-[var(--hc-text-muted)] mt-0.5">{{ $ts['trend_analysis_text'] }}</div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Full Chronological Ledger of Standalone QC Reports --}}
    <div class="hc-card p-5 space-y-4">
        <h2 class="text-xs font-bold uppercase tracking-wider text-[var(--hc-text)]">
            Full Chronological Archive of Standalone QC Reports ({{ $reports->count() }})
        </h2>

        @forelse($reports as $rep)
            <div class="p-4 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--hc-border)] pb-2">
                    <div class="text-xs">
                        <strong class="font-mono text-sm text-[var(--color-primary)]">{{ $rep->report_code }}</strong>
                        &bull; <span class="font-mono">{{ $rep->report_date->toDateString() }}</span>
                        &bull; {{ $rep->shift_label }}
                        &bull; By <strong>{{ $rep->lead_staff_name }}</strong>
                    </div>
                    <div class="flex items-center gap-2 text-xs">
                        <a href="{{ route('lab.qc.show', $rep) }}" class="font-bold text-[var(--color-primary)] hover:underline">Open Report</a>
                        <a href="{{ route('lab.qc.download', $rep) }}" class="font-bold text-emerald-600 hover:underline">PDF</a>
                    </div>
                </div>
                <div class="space-y-2 text-xs">
                    @foreach($rep->runs as $r)
                        <div class="p-2.5 rounded-lg bg-[var(--hc-surface)] border border-[var(--hc-border)]">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <strong>{{ $r->test_name }} ({{ $r->analyzer }})</strong>
                                <span class="font-mono">
                                    Std: {{ $r->standard_absorption }} &bull;
                                    Measured: <strong>{{ $r->measured_absorption }}</strong> &bull;
                                    Dev: {{ number_format($r->deviation_percent, 2) }}% &bull;
                                    <strong class="{{ $r->qc_status === 'passed' ? 'text-emerald-600' : 'text-rose-600' }}">{{ strtoupper($r->qc_status) }}</strong>
                                </span>
                            </div>
                            <p class="mt-1">{{ $r->comparison_text }}</p>
                            <p class="text-[11px] text-[var(--hc-text-muted)] mt-0.5">{{ $r->trend_analysis_text }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        @empty
            <p class="text-xs text-[var(--hc-text-muted)] italic">No standalone QC reports match this filter.</p>
        @endforelse
    </div>

</div>
@endsection
