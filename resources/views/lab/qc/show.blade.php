@extends('layouts.app')

@section('content')
<div class="max-w-5xl mx-auto space-y-6">

    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-mono font-bold px-2.5 py-0.5 rounded-full bg-purple-100 text-purple-800 dark:bg-purple-950/60 dark:text-purple-200 border border-purple-300 dark:border-purple-700">
                    ANL-QC-01 &bull; Standalone QC Report
                </span>
                <span class="text-xs font-mono font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 px-2 py-0.5 rounded">
                    {{ $qcReport->report_code }}
                </span>
                <span class="text-xs text-slate-500">Excluded from Daily Lab Analytics</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 dark:text-white mt-2">
                Laboratory Quality Control Report ({{ $qcReport->report_date->toDateString() }})
            </h1>
            <p class="text-xs text-slate-500 mt-1">
                Session: <strong class="text-slate-800 dark:text-slate-200">{{ $qcReport->shift_label }}</strong> &bull;
                Technologist: <strong class="text-slate-800 dark:text-slate-200">{{ $qcReport->lead_staff_name }}</strong>
                @if($qcReport->submitted_at)
                    &bull; Logged: <span class="font-mono">{{ $qcReport->submitted_at->format('M d, Y H:i') }}</span>
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="{{ route('lab.qc.index') }}" class="btn btn-secondary btn-xs py-2 px-3">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                <span>New QC Run</span>
            </a>
            <a href="{{ route('lab.qc.master') }}" class="btn btn-secondary btn-xs py-2 px-3">
                <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i>
                <span>Master QC Report</span>
            </a>
            <a href="{{ route('lab.qc.print', $qcReport) }}" target="_blank" class="btn btn-secondary btn-xs py-2 px-3">
                <i data-lucide="printer" class="w-3.5 h-3.5"></i>
                <span>A4 Print</span>
            </a>
            <a href="{{ route('lab.qc.download', $qcReport) }}" class="btn btn-primary btn-xs py-2 px-3 font-bold">
                <i data-lucide="download" class="w-3.5 h-3.5"></i>
                <span>Download PDF</span>
            </a>
        </div>
    </div>

    @if($qcReport->notes)
        <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-xs">
            <strong>QC Session Remarks:</strong> {{ $qcReport->notes }}
        </div>
    @endif

    @php
        $totalRuns = $qcReport->runs->count();
        $passedRuns = $qcReport->runs->where('qc_status', 'passed')->count();
        $driftRuns = $qcReport->runs->where('qc_status', 'drift')->count();
        $failedRuns = $qcReport->runs->where('qc_status', 'failed')->count();
    @endphp

    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-center">
        <div class="p-3 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800">
            <span class="text-[11px] font-bold text-slate-400 uppercase">Tests Entered</span>
            <div class="text-2xl font-black text-slate-900 dark:text-white mt-1">{{ $totalRuns }}</div>
        </div>
        <div class="p-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800">
            <span class="text-[11px] font-bold text-emerald-700 dark:text-emerald-300 uppercase">Passed</span>
            <div class="text-2xl font-black text-emerald-700 dark:text-emerald-300 mt-1">{{ $passedRuns }}</div>
        </div>
        <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800">
            <span class="text-[11px] font-bold text-amber-700 dark:text-amber-300 uppercase">Drift Warning</span>
            <div class="text-2xl font-black text-amber-700 dark:text-amber-300 mt-1">{{ $driftRuns }}</div>
        </div>
        <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800">
            <span class="text-[11px] font-bold text-rose-700 dark:text-rose-300 uppercase">Failed</span>
            <div class="text-2xl font-black text-rose-700 dark:text-rose-300 mt-1">{{ $failedRuns }}</div>
        </div>
    </div>

    <div class="space-y-4">
        @foreach($qcReport->runs as $run)
            @php
                $meta = $run->analysis_meta ?? [];
                $patternBadge = match ($run->pattern_type) {
                    'skewing' => ['label' => 'Skewing (Progressive Drift)', 'cls' => 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200'],
                    'deviating' => ['label' => 'Deviating (Alert)', 'cls' => 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200'],
                    'fixed_pattern' => ['label' => 'Fixed Pattern (Offset)', 'cls' => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200'],
                    'stable' => ['label' => 'Stable / In Control', 'cls' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200'],
                    default => ['label' => 'Building Baseline', 'cls' => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300'],
                };
            @endphp
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div>
                        <h2 class="text-sm font-black text-slate-900 dark:text-white">{{ $run->test_name }}</h2>
                        <p class="text-xs text-slate-500">
                            Analyzer: <strong>{{ $run->analyzer }}</strong>
                            @if($run->calibrator_lot) &bull; Lot: <span class="font-mono">{{ $run->calibrator_lot }}</span> @endif
                            &bull; Run: <span class="font-mono">{{ $run->run_at?->format('Y-m-d H:i') }}</span>
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span class="px-2.5 py-1 rounded-full font-bold uppercase {{ $run->qc_status === 'passed' ? 'bg-emerald-600 text-white' : ($run->qc_status === 'drift' ? 'bg-amber-500 text-white' : 'bg-rose-600 text-white') }}">
                            {{ strtoupper($run->qc_status) }} ({{ number_format($run->deviation_percent, 2) }}% Dev)
                        </span>
                        <span class="px-2.5 py-1 rounded-full font-bold {{ $patternBadge['cls'] }}">
                            {{ $patternBadge['label'] }}
                        </span>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-5 gap-2 text-xs text-center font-mono">
                    <div class="p-2 rounded-lg bg-slate-50 dark:bg-slate-800/60">
                        <span class="text-[10px] text-slate-400 block uppercase">Std Abs</span>
                        <strong class="text-sm">{{ $run->standard_absorption }}</strong>
                    </div>
                    <div class="p-2 rounded-lg bg-slate-50 dark:bg-slate-800/60">
                        <span class="text-[10px] text-slate-400 block uppercase">Measured Abs</span>
                        <strong class="text-sm text-indigo-600 dark:text-indigo-400">{{ $run->measured_absorption }}</strong>
                    </div>
                    <div class="p-2 rounded-lg bg-slate-50 dark:bg-slate-800/60">
                        <span class="text-[10px] text-slate-400 block uppercase">30-Run Window</span>
                        <strong class="text-sm">{{ $meta['window_count'] ?? 1 }} / 30</strong>
                    </div>
                    <div class="p-2 rounded-lg bg-slate-50 dark:bg-slate-800/60">
                        <span class="text-[10px] text-slate-400 block uppercase">30-Run Mean</span>
                        <strong class="text-sm">{{ $meta['window_mean'] ?? $run->measured_absorption }}</strong>
                    </div>
                    <div class="p-2 rounded-lg bg-slate-50 dark:bg-slate-800/60">
                        <span class="text-[10px] text-slate-400 block uppercase">CV % / SD</span>
                        <strong class="text-sm">{{ $meta['window_cv'] ?? 0 }}% / {{ $meta['window_sd'] ?? 0 }}</strong>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/40 border border-slate-200/70 dark:border-slate-700/70">
                        <div class="text-[10px] font-bold uppercase text-slate-400 mb-1">Previous QC Comparison (Auto-Text)</div>
                        <p class="font-semibold text-slate-800 dark:text-slate-200">{{ $run->comparison_text }}</p>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/40 border border-slate-200/70 dark:border-slate-700/70">
                        <div class="text-[10px] font-bold uppercase text-slate-400 mb-1">Cumulative 30-Reading Statistical Analysis</div>
                        <p class="text-slate-700 dark:text-slate-300">{{ $run->trend_analysis_text }}</p>
                    </div>
                </div>

                @if($run->corrective_action)
                    <div class="text-xs p-2.5 rounded-lg bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800">
                        <strong>Corrective Action:</strong> {{ $run->corrective_action }}
                    </div>
                @endif
            </div>
        @endforeach
    </div>

</div>
@endsection
