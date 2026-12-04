@extends('layouts.app')

@section('content')
@if($isRestricted)
{{-- ═══════════════════════════════════════════════════════════════════════════════
     DEPARTMENTAL OPERATIONAL WORKSPACE (Strictly scoped for supervisor / data entry)
     ═══════════════════════════════════════════════════════════════════════════════ --}}
<div class="space-y-6">

    <!-- 1. Department Operational Station Top Bar -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-4 lg:p-5 shadow-xs">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            
            <!-- Department Identity & Role Badges -->
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-brand-primary text-white">
                        <i data-lucide="building-2" class="w-3.5 h-3.5 mr-1.5"></i>
                        {{ $userDepartment->name_en ?? ucfirst($userDepartmentSlug) }} <span x-text="$store.app.t('department_workspace', 'Workspace')">Workspace</span>
                    </span>

                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse mr-1.5"></span>
                        <span x-text="$store.app.t('active_shift', 'Active Shift')">Active Shift</span>: <strong class="ml-1">Morning (07:00–15:00)</strong>
                    </span>

                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-500/10 text-amber-700 dark:text-amber-300 border border-amber-500/20">
                        <i data-lucide="clock" class="w-3 h-3 mr-1 text-amber-500"></i>
                        <span x-text="$store.app.t('governance_cutoff', 'Cutoff Deadline')">Cutoff</span>: <strong class="ml-1">{{ $hospital->submission_deadline ?? '08:30' }} AM</strong>
                    </span>
                </div>

                <div class="mt-2 flex flex-col sm:flex-row sm:items-baseline gap-2">
                    <h1 class="text-xl lg:text-2xl font-black text-slate-900 dark:text-white tracking-tight">
                        {{ $userDepartment->name_en ?? ucfirst($userDepartmentSlug) }} Operational Station
                    </h1>
                    @if(!empty($userDepartment->name_so))
                        <span class="text-xs font-semibold text-slate-400 dark:text-slate-500">({{ $userDepartment->name_so }})</span>
                    @endif
                </div>

                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    Logged in as: <strong class="text-slate-800 dark:text-slate-200">{{ auth()->user()->name }}</strong> 
                    <span class="text-slate-400">({{ ucwords(str_replace('_', ' ', auth()->user()->role)) }})</span>
                    &bull; Period: <strong class="text-slate-800 dark:text-slate-200">{{ $filterLabel }}</strong> ({{ $startDate }} &rarr; {{ $endDate }})
                </p>
            </div>

            <!-- Controls: Period Tabs + Target Date Picker + CTA -->
            <div class="flex flex-wrap items-center gap-2 self-start lg:self-center">
                <!-- Period Selector -->
                <div class="flex rounded-xl bg-slate-100 dark:bg-slate-800 p-1 text-xs font-semibold">
                    <a href="{{ route('dashboard', ['filter' => 'today', 'audit_date' => $targetAuditDate]) }}" 
                       class="px-2.5 py-1.5 rounded-lg transition {{ $filter === 'today' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}">
                        <span x-text="$store.app.t('period_today', 'Today')">Today</span>
                    </a>
                    <a href="{{ route('dashboard', ['filter' => 'yesterday', 'audit_date' => $targetAuditDate]) }}" 
                       class="px-2.5 py-1.5 rounded-lg transition {{ $filter === 'yesterday' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}">
                        <span x-text="$store.app.t('period_yesterday', 'Yesterday')">Yesterday</span>
                    </a>
                    <a href="{{ route('dashboard', ['filter' => '7_days', 'audit_date' => $targetAuditDate]) }}" 
                       class="px-2.5 py-1.5 rounded-lg transition {{ $filter === '7_days' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}">
                        <span x-text="$store.app.t('period_7_days', 'Past 7 Days')">7 Days</span>
                    </a>
                    <a href="{{ route('dashboard', ['filter' => 'this_month', 'audit_date' => $targetAuditDate]) }}" 
                       class="px-2.5 py-1.5 rounded-lg transition {{ $filter === 'this_month' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}">
                        <span x-text="$store.app.t('period_month', 'This Month')">Month</span>
                    </a>
                </div>

                <!-- Target Audit Date Picker -->
                <form action="{{ route('dashboard') }}" method="GET" class="flex items-center space-x-1.5">
                    <input type="hidden" name="filter" value="{{ $filter }}">
                    <input type="date" name="audit_date" value="{{ $targetAuditDate }}" 
                           onchange="this.form.submit()"
                           class="px-2.5 py-1.5 text-xs rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-slate-800 dark:text-slate-100 font-semibold focus:outline-hidden cursor-pointer"
                           title="Select Specific Date to Review Submission">
                </form>

                @if($todayDeptReport)
                    <a href="{{ route('reports.edit', $todayDeptReport) }}" 
                       class="inline-flex items-center space-x-1.5 px-3.5 py-1.5 rounded-xl text-xs font-bold bg-brand-primary text-white border border-brand-primary hover:bg-slate-900 hover:text-white dark:hover:bg-white dark:hover:text-slate-900 transition">
                        <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                        <span>Edit Today's Report</span>
                    </a>
                @else
                    <a href="{{ route('reports.create', ['department' => $userDepartmentSlug]) }}" 
                       class="inline-flex items-center space-x-1.5 px-3.5 py-1.5 rounded-xl text-xs font-bold bg-brand-primary text-white border border-brand-primary hover:bg-slate-900 hover:text-white dark:hover:bg-white dark:hover:text-slate-900 transition">
                        <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                        <span x-text="$store.app.t('submit_daily_report', 'Submit Daily Report')">Submit Daily Report</span>
                    </a>
                @endif
            </div>
        </div>
    </div>

    <!-- 2. Today's Shift Report Live Status Card (Full Width Banner) -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs">
        @if($todayDeptReport)
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div class="flex items-start space-x-3.5">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 {{ $todayDeptReport->status === 'approved' ? 'bg-emerald-500/10 text-emerald-600 border border-emerald-500/20' : ($todayDeptReport->status === 'submitted' ? 'bg-indigo-500/10 text-indigo-600 border border-indigo-500/20' : ($todayDeptReport->status === 'returned' ? 'bg-rose-500/10 text-rose-600 border border-rose-500/20' : 'bg-sky-500/10 text-sky-600 border border-sky-500/20')) }}">
                        @if($todayDeptReport->status === 'approved')
                            <i data-lucide="shield-check" class="w-5 h-5"></i>
                        @elseif($todayDeptReport->status === 'submitted')
                            <i data-lucide="clock" class="w-5 h-5"></i>
                        @elseif($todayDeptReport->status === 'returned')
                            <i data-lucide="alert-octagon" class="w-5 h-5"></i>
                        @else
                            <i data-lucide="file-edit" class="w-5 h-5"></i>
                        @endif
                    </div>

                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-sm font-bold text-slate-900 dark:text-white">
                                Today's {{ $userDepartment->name_en ?? ucfirst($userDepartmentSlug) }} Shift Report:
                            </h2>
                            <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full uppercase border {{ $todayDeptReport->status_badge_class }}">
                                {{ ucfirst($todayDeptReport->status) }}
                            </span>
                            <span class="text-xs text-slate-400 font-mono">Date: {{ $todayDeptReport->report_date->format('M d, Y') }}</span>
                        </div>

                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            Duty Lead: <strong class="text-slate-700 dark:text-slate-300">{{ $todayDeptReport->lead_staff_name ?? auth()->user()->name }}</strong>
                            &bull; Shift: <span class="capitalize">{{ $todayDeptReport->shift }}</span>
                            @if($todayDeptReport->status === 'approved')
                                &bull; <span class="text-emerald-600 font-medium">Audited & Verified by {{ $todayDeptReport->auditor->name ?? 'Medical Directorate' }}</span>
                            @elseif($todayDeptReport->status === 'submitted')
                                &bull; <span class="text-indigo-600 font-medium">Submitted at {{ $todayDeptReport->submitted_at ? $todayDeptReport->submitted_at->format('H:i') : 'today' }} (Awaiting Directorate Audit)</span>
                            @elseif($todayDeptReport->status === 'returned')
                                &bull; <span class="text-rose-600 font-medium">Returned for Revision: {{ $todayDeptReport->audit_notes }}</span>
                            @else
                                &bull; <span class="text-sky-600 font-medium">Draft auto-saved and ready for final clinical review</span>
                            @endif
                        </p>
                    </div>
                </div>

                <!-- Quick Action Buttons -->
                <div class="flex flex-wrap items-center gap-2 self-start md:self-center shrink-0">
                    <a href="{{ route('reports.show', $todayDeptReport) }}" 
                       class="inline-flex items-center space-x-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-300 dark:border-slate-700 hover:bg-slate-900 hover:text-white dark:hover:bg-white dark:hover:text-slate-900 transition">
                        <i data-lucide="file-text" class="w-3.5 h-3.5"></i>
                        <span>Inspect Sheet</span>
                    </a>

                    @if($todayDeptReport->status !== 'approved' || auth()->user()->isAdmin())
                        <a href="{{ route('reports.edit', $todayDeptReport) }}" 
                           class="inline-flex items-center space-x-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-brand-primary text-white border border-brand-primary hover:bg-slate-900 hover:text-white dark:hover:bg-white dark:hover:text-slate-900 transition">
                            <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                            <span>Edit / Complete Report</span>
                        </a>
                    @endif

                    <a href="{{ route('reports.print', $todayDeptReport) }}" target="_blank"
                       class="inline-flex items-center space-x-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-300 dark:border-slate-700 hover:bg-slate-200 dark:hover:bg-slate-700 transition"
                       title="A4 Print Preview">
                        <i data-lucide="printer" class="w-3.5 h-3.5"></i>
                        <span>A4 Print</span>
                    </a>
                </div>
            </div>
        @else
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div class="flex items-start space-x-3.5">
                    <div class="w-10 h-10 rounded-xl bg-amber-500/10 text-amber-600 border border-amber-500/20 flex items-center justify-center shrink-0">
                        <i data-lucide="alert-circle" class="w-5 h-5"></i>
                    </div>

                    <div class="space-y-1">
                        <div class="flex items-center space-x-2">
                            <h2 class="text-sm font-bold text-slate-900 dark:text-white">
                                Today's {{ $userDepartment->name_en ?? ucfirst($userDepartmentSlug) }} Shift Report has not been created yet
                            </h2>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full uppercase bg-amber-500/10 text-amber-700 dark:text-amber-400 border border-amber-500/20">
                                Pending Submission
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            Hospital governance cutoff deadline is <strong class="text-slate-700 dark:text-slate-300">{{ $hospital->submission_deadline ?? '08:30' }} AM</strong>. Please record your shift statistics to maintain hospital-wide operational tracking.
                        </p>
                    </div>
                </div>

                <a href="{{ route('reports.create', ['department' => $userDepartmentSlug]) }}" 
                   class="inline-flex items-center space-x-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-brand-primary text-white border border-brand-primary hover:bg-slate-900 hover:text-white dark:hover:bg-white dark:hover:text-slate-900 transition self-start md:self-center shrink-0">
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    <span>Start Shift Report Now</span>
                </a>
            </div>
        @endif
    </div>

    {{-- Cross-Department Conflict Banner for Affected Restricted Station (Reception / Lab / Inpatient) --}}
    @if(!empty($deptConflicts ?? []))
        <div class="space-y-2">
            @foreach($deptConflicts as $conflict)
                <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/30 border border-rose-300 dark:border-rose-800 flex items-start gap-3 text-xs text-rose-900 dark:text-rose-200">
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

    <!-- 3. Scoped Headline Operational KPI Cards (4 Cards Tailored to Department) -->
    <div class="dashboard-kpi-grid grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4" @click="window.dispatchEvent(new CustomEvent('dashboard-card-expand', { detail: { target: $event.target, container: $el } }))">

        @if($userDepartmentSlug === 'pharmacy')
            <!-- Pharmacy Card 1: Served Rx & Fill Rate -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <div>
                        <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                            Served Patients (Footfall)
                        </span>
                        <span class="block text-[10px] text-slate-400 font-medium">Dispensed &amp; Walk-in POS</span>
                    </div>
                    <div class="w-8 h-8 rounded-lg bg-emerald-50 dark:bg-emerald-950/50 text-emerald-500 flex items-center justify-center">
                        <i data-lucide="pill" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="flex items-baseline space-x-2">
                        <span class="text-3xl font-black text-slate-900 dark:text-white tracking-tight">
                            {{ number_format($metrics['pharmacy']['total_served_rx']) }}
                        </span>
                        <span class="text-xs font-bold px-2 py-0.5 rounded-full {{ $metrics['pharmacy']['prescription_fill_rate'] >= 85 ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' : 'bg-amber-500/10 text-amber-600' }}">
                            {{ $metrics['pharmacy']['prescription_fill_rate'] }}% Fill
                        </span>
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Total patients served at pharmacy counter (including walk-in POS)
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Unserved Patients</span>
                    <strong class="text-rose-500 font-bold font-mono">{{ number_format($metrics['pharmacy']['total_unserved_patients']) }} pts</strong>
                </div>
            </div>

            <!-- Pharmacy Card 2: Dispensed Value -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                        Total Dispensed Value
                    </span>
                    <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-950/50 text-indigo-500 flex items-center justify-center">
                        <i data-lucide="dollar-sign" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight font-mono">
                        ${{ number_format($metrics['pharmacy']['total_dispensed_value'], 2) }}
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Gross medication value dispensed in period
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Period Filter</span>
                    <strong class="text-slate-700 dark:text-slate-300 font-semibold">{{ $filterLabel }}</strong>
                </div>
            </div>

            <!-- Pharmacy Card 3: Stockout Lost Patients -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                        Stockout Incidents
                    </span>
                    <div class="w-8 h-8 rounded-lg bg-rose-50 dark:bg-rose-950/50 text-rose-500 flex items-center justify-center">
                        <i data-lucide="alert-triangle" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight">
                        {{ $metrics['pharmacy']['root_causes']['stockout'] ?? 0 }}
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Price barriers: {{ $metrics['pharmacy']['root_causes']['price'] ?? 0 }} &bull; Brand unavail: {{ $metrics['pharmacy']['root_causes']['brand_unavailable'] ?? 0 }}
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Loss Root Cause</span>
                    <strong class="text-rose-500 font-bold">Formulary Stockout</strong>
                </div>
            </div>

            <!-- Pharmacy Card 4: Net Debt Exposure -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                        Net Debt Exposure
                    </span>
                    <div class="w-8 h-8 rounded-lg bg-cyan-50 dark:bg-cyan-950/50 text-cyan-500 flex items-center justify-center">
                        <i data-lucide="wallet" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight font-mono">
                        ${{ number_format($metrics['pharmacy']['net_credit_exposure'], 2) }}
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Taken: ${{ number_format($metrics['pharmacy']['debt_taken'] ?? 0, 2) }} &bull; Paid: ${{ number_format($metrics['pharmacy']['debt_paid'] ?? 0, 2) }}
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Credit Reconciliation</span>
                    <strong class="text-slate-700 dark:text-slate-300 font-bold font-mono">Active Flow</strong>
                </div>
            </div>

        @elseif($userDepartmentSlug === 'emergency')
            <!-- ER Card 1: Total Cases -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                        Total Emergency Cases
                    </span>
                    <div class="w-8 h-8 rounded-lg bg-amber-50 dark:bg-amber-950/50 text-amber-500 flex items-center justify-center">
                        <i data-lucide="siren" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight">
                        {{ number_format($metrics['emergency']['total_er_cases']) }}
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Total emergency triage throughput in period
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Active Period</span>
                    <strong class="text-slate-700 dark:text-slate-300 font-semibold">{{ $filterLabel }}</strong>
                </div>
            </div>

            <!-- ER Card 2: IPD Transfer Yield -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                        Inpatient (IPD) Transfer Yield
                    </span>
                    <div class="w-8 h-8 rounded-lg bg-cyan-50 dark:bg-cyan-950/50 text-cyan-500 flex items-center justify-center">
                        <i data-lucide="bed" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="flex items-baseline space-x-2">
                        <span class="text-3xl font-black text-slate-900 dark:text-white tracking-tight">
                            {{ $metrics['emergency']['conversion_rate_percent'] }}%
                        </span>
                        <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-cyan-500/10 text-cyan-600 dark:text-cyan-400">
                            {{ number_format($metrics['emergency']['admitted_to_ipd']) }} pts
                        </span>
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Direct admissions from emergency to inpatient wards
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Cross-Dept Link</span>
                    <strong class="text-cyan-600 dark:text-cyan-400 font-bold">ER &rarr; IPD</strong>
                </div>
            </div>

            <!-- ER Card 3: Mortality Rate -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                        True In-ER Mortality
                    </span>
                    <div class="w-8 h-8 rounded-lg bg-rose-50 dark:bg-rose-950/50 text-rose-500 flex items-center justify-center">
                        <i data-lucide="heart-pulse" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight">
                        {{ $metrics['emergency']['true_in_er_mortality_rate'] }}%
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Acute resuscitation mortality in department
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Clinical Safety Target</span>
                    <strong class="text-emerald-600 font-bold">&lt; 2.5%</strong>
                </div>
            </div>

            <!-- ER Card 4: Brought Dead (DOA) -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                        Brought Dead (DOA)
                    </span>
                    <div class="w-8 h-8 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-500 flex items-center justify-center">
                        <i data-lucide="ambulance" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight">
                        {{ $metrics['emergency']['doa_count'] }}
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Dead-on-arrival ambulance arrivals
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Registry Status</span>
                    <strong class="text-slate-700 dark:text-slate-300 font-mono">Logged & Documented</strong>
                </div>
            </div>

        @elseif($userDepartmentSlug === 'inpatient')
            <!-- Inpatient Card 1: BOR -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                        Bed Occupancy (BOR)
                    </span>
                    <div class="w-8 h-8 rounded-lg bg-cyan-50 dark:bg-cyan-950/50 text-cyan-500 flex items-center justify-center">
                        <i data-lucide="bed" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="flex items-baseline space-x-2">
                        <span class="text-3xl font-black text-slate-900 dark:text-white tracking-tight">
                            {{ $metrics['inpatient']['bed_occupancy_rate'] }}%
                        </span>
                        <span class="text-xs text-slate-400 font-medium">Cap: {{ $metrics['inpatient']['active_beds'] ?? 60 }} Beds</span>
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Optimal clinical range: 75% – 85%
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Daily Census Formula</span>
                    <strong class="text-emerald-600 font-mono text-[10px]">Balanced</strong>
                </div>
            </div>

            <!-- Inpatient Card 2: ALOS -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                        Avg Length of Stay (ALOS)
                    </span>
                    <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-950/50 text-indigo-500 flex items-center justify-center">
                        <i data-lucide="calendar" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight font-mono">
                        {{ $metrics['inpatient']['average_length_of_stay'] }} <span class="text-base font-bold text-slate-400">Days</span>
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Average inpatient hospital bed stay per admission
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Target Efficiency</span>
                    <strong class="text-slate-700 dark:text-slate-300 font-semibold">3.0 - 5.0 Days</strong>
                </div>
            </div>

            <!-- Inpatient Card 3: Maternity & OT Summary -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                        Maternity &amp; OT Register
                    </span>
                    <div class="w-8 h-8 rounded-lg bg-purple-50 dark:bg-purple-950/50 text-purple-500 flex items-center justify-center">
                        <i data-lucide="baby" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="flex items-baseline gap-2">
                        <span class="text-3xl font-black text-slate-900 dark:text-white tracking-tight">
                            {{ $metrics['inpatient']['total_section_c_sum'] ?? ($metrics['inpatient']['total_deliveries'] ?? 0) }}
                        </span>
                        <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-purple-500/10 text-purple-600 dark:text-purple-400">
                            C-Sec {{ $metrics['inpatient']['c_section_rate_percent'] }}%
                        </span>
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Deliveries: {{ $metrics['inpatient']['total_deliveries'] ?? 0 }} &bull; OT Surgeries: {{ $metrics['inpatient']['total_ot_surgeries'] ?? 0 }} &bull; Births: {{ $metrics['inpatient']['total_live_births'] ?? 0 }} &bull; NICU: {{ $metrics['inpatient']['total_nicu_admissions'] ?? 0 }}
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Section C Sum Total</span>
                    <strong class="text-slate-700 dark:text-slate-300 font-semibold">WHO C-Sec &lt; 25%</strong>
                </div>
            </div>

            <!-- Inpatient Card 4: DAMA Discharges -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                        DAMA Discharges
                    </span>
                    <div class="w-8 h-8 rounded-lg bg-amber-50 dark:bg-amber-950/50 text-amber-500 flex items-center justify-center">
                        <i data-lucide="user-x" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight">
                        {{ $metrics['inpatient']['dama_discharges'] ?? 0 }}
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Discharged Against Medical Advice in period
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Quality Indicator</span>
                    <strong class="text-slate-700 dark:text-slate-300 font-semibold">Monitored</strong>
                </div>
            </div>

        @elseif($userDepartmentSlug === 'laboratory')
            <!-- Lab Card 1: Total Tests -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                        Total Laboratory Tests
                    </span>
                    <div class="w-8 h-8 rounded-lg bg-purple-50 dark:bg-purple-950/50 text-purple-500 flex items-center justify-center">
                        <i data-lucide="flask-conical" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight">
                        {{ number_format($metrics['laboratory']['total_tests']) }}
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Diagnostic throughput across all clinical benches
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>B2B Partner Share</span>
                    <strong class="text-purple-600 dark:text-purple-400 font-bold font-mono">{{ $metrics['laboratory']['b2b_partner_share_percent'] }}%</strong>
                </div>
            </div>

            <!-- Lab Card 2: Diagnostic Intensity -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                        Diagnostic Intensity
                    </span>
                    <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-950/50 text-indigo-500 flex items-center justify-center">
                        <i data-lucide="activity" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight font-mono">
                        {{ $metrics['laboratory']['tests_per_patient_ratio'] }}x
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Average tests requested per patient
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Clinical Benchmark</span>
                    <strong class="text-slate-700 dark:text-slate-300 font-semibold">2.0x - 3.5x</strong>
                </div>
            </div>

            <!-- Lab Card 3: Supplies & Outside Share (Standalone QC separated) -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                        Supplies &amp; External Referral
                    </span>
                    <div class="w-8 h-8 rounded-lg bg-emerald-50 dark:bg-emerald-950/50 text-emerald-500 flex items-center justify-center">
                        <i data-lucide="package-check" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight">
                        {{ $metrics['laboratory']['supplies_received'] }}
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Reagent consignments stocked &bull; B2B Share: {{ $metrics['laboratory']['b2b_partner_share_percent'] }}%
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Sample Rejections</span>
                    <strong class="text-rose-500 font-bold font-mono">{{ $metrics['laboratory']['sample_rejections'] }} samples</strong>
                </div>
            </div>

            <!-- Lab Card 4: Critical Values -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                        Critical Values & Delays
                    </span>
                    <div class="w-8 h-8 rounded-lg bg-amber-50 dark:bg-amber-950/50 text-amber-500 flex items-center justify-center">
                        <i data-lucide="alert-circle" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight">
                        {{ $metrics['laboratory']['critical_values'] }}
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Immediate physician notifications & TAT delays: {{ $metrics['laboratory']['delayed_tat'] }}
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Incomplete Tests</span>
                    <strong class="text-amber-600 font-bold font-mono">{{ $metrics['laboratory']['incomplete_tests'] }} items</strong>
                </div>
            </div>

        @else
            {{-- Default / Reception --}}
            <!-- Reception Card 1: Registered Patients Footfall -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <div>
                        <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                            Registered Patients (Footfall)
                        </span>
                        <span class="block text-[10px] text-slate-400 font-medium">Front Desk Intake</span>
                    </div>
                    <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-950/50 text-indigo-500 flex items-center justify-center">
                        <i data-lucide="users" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight">
                        {{ number_format($metrics['reception']['total_footfall']) }}
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Total patients registered at reception &amp; triage desk
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Outside Walk-ins</span>
                    <strong class="text-slate-700 dark:text-slate-300 font-semibold">{{ $metrics['reception']['outside_walkins'] ?? 0 }} pts</strong>
                </div>
            </div>

            <!-- Reception Card 2: Consultations -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                        Doctor Consultations
                    </span>
                    <div class="w-8 h-8 rounded-lg bg-emerald-50 dark:bg-emerald-950/50 text-emerald-500 flex items-center justify-center">
                        <i data-lucide="stethoscope" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight">
                        {{ number_format($metrics['reception']['total_consultations']) }}
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Completed physician consultations in clinic
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Cancelled / Refunds</span>
                    <strong class="text-rose-500 font-semibold">{{ $metrics['reception']['total_noshows'] ?? 0 }} cancel &bull; {{ $metrics['reception']['total_refunds'] ?? 0 }} ref</strong>
                </div>
            </div>

            <!-- Reception Card 3: Doctor Rx Capture -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                        Doctor Rx Capture Rate
                    </span>
                    <div class="w-8 h-8 rounded-lg bg-cyan-50 dark:bg-cyan-950/50 text-cyan-500 flex items-center justify-center">
                        <i data-lucide="pill" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="text-3xl font-black text-slate-900 dark:text-white tracking-tight">
                        {{ $metrics['reception']['doctor_capture_rate'] }}%
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Physician prescriptions captured in hospital pharmacy
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Target Capture</span>
                    <strong class="text-emerald-600 font-bold">&gt; 75%</strong>
                </div>
            </div>

            <!-- Reception Card 4: Daily Shift Status -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                        Shift Operational Lead
                    </span>
                    <div class="w-8 h-8 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-500 flex items-center justify-center">
                        <i data-lucide="user-check" class="w-4 h-4"></i>
                    </div>
                </div>
                <div class="my-2">
                    <div class="text-lg font-bold text-slate-900 dark:text-white truncate">
                        {{ auth()->user()->name }}
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-1">
                        Role: {{ ucwords(str_replace('_', ' ', auth()->user()->role)) }}
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px] text-slate-400 flex items-center justify-between">
                    <span>Reporting Station</span>
                    <strong class="text-brand-primary font-bold">Reception (OPD)</strong>
                </div>
            </div>
        @endif

    </div>

    @if($userDepartmentSlug === 'reception')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs space-y-2.5 text-xs">
                <div class="flex items-center justify-between">
                    <h3 class="font-bold text-slate-900 dark:text-white uppercase tracking-wider">Operational Bottlenecks — Recurrence &amp; Trend</h3>
                    <span class="text-[11px] font-mono text-slate-400">vs prior period</span>
                </div>
                @forelse($metrics['reception']['bottlenecks'] ?? [] as $bot)
                    <div class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl border {{ $bot['is_recurring'] ? 'bg-amber-50/70 dark:bg-amber-950/20 border-amber-300/60' : 'bg-slate-50 dark:bg-slate-800/50 border-slate-200 dark:border-slate-700' }}">
                        <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $bot['issue'] }}</span>
                        <div class="flex items-center gap-1.5 font-mono text-[11px] shrink-0">
                            <span class="font-bold">{{ $bot['current_count'] }}&times;</span>
                            @if($bot['trend'] === 'increasing')
                                <span class="px-2 py-0.5 rounded-full bg-rose-500/15 text-rose-600 font-bold text-[10px]">↑ Increasing (prev {{ $bot['previous_count'] }})</span>
                            @elseif($bot['trend'] === 'decreasing')
                                <span class="px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-600 font-bold text-[10px]">↓ Decreasing (prev {{ $bot['previous_count'] }})</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-600 font-bold text-[10px]">● {{ $bot['is_recurring'] ? 'Recurring' : 'Stable' }}</span>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="p-3 rounded-xl bg-emerald-50/60 dark:bg-emerald-950/20 text-emerald-700 dark:text-emerald-300 font-semibold">
                        Zero operational bottlenecks reported in this period.
                    </div>
                @endforelse
            </div>

            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs space-y-2.5 text-xs">
                <div class="flex items-center justify-between">
                    <h3 class="font-bold text-slate-900 dark:text-white uppercase tracking-wider">Outside Breakdown &amp; Departmental Refunds</h3>
                    <span class="font-mono font-bold text-rose-600">{{ $metrics['reception']['total_refunds'] ?? 0 }} refunds</span>
                </div>
                <div class="flex flex-wrap gap-1.5">
                    @foreach($metrics['reception']['outside_breakdown'] ?? [] as $catName => $catTotal)
                        <span class="px-2.5 py-1 rounded-full bg-indigo-500/10 text-indigo-700 dark:text-indigo-300 font-bold">
                            {{ $catName }}: {{ number_format($catTotal) }}
                        </span>
                    @endforeach
                </div>
                @if(!empty($metrics['reception']['refunds_by_department']))
                    <div class="space-y-1.5 pt-1">
                        @foreach($metrics['reception']['refunds_by_department'] as $rDept => $rInfo)
                            <div class="px-3 py-2 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 flex items-center justify-between">
                                <span class="font-bold text-slate-800 dark:text-slate-100">{{ $rDept }}</span>
                                <span class="font-mono font-bold text-rose-600">{{ $rInfo['count'] }} refunds</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    @endif

    @if($userDepartmentSlug === 'laboratory')
        @include('dashboard.partials.lab-inventory-widget')
    @endif

    <!-- 4. Department 7-Day Performance Trend Chart & Operational Quick Hub -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        
        <!-- Chart: 7-Day Department Activity -->
        <div class="lg:col-span-2 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs space-y-3">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <i data-lucide="trending-up" class="w-4 h-4 text-brand-primary"></i>
                        <span>7-Day {{ $userDepartment->name_en ?? ucfirst($userDepartmentSlug) }} Activity Trend</span>
                    </h3>
                    <p class="text-xs text-slate-400 mt-0.5">
                        Historical 7-day throughput and performance for your operational station
                    </p>
                </div>
                <div class="p-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500">
                    <i data-lucide="activity" class="w-4 h-4"></i>
                </div>
            </div>
            
            <div class="relative h-64 w-full">
                <canvas id="departmentWeeklyChart"></canvas>
            </div>
        </div>

        <!-- Operational Quick Hub & Shift Protocol -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between space-y-4">
            <div>
                <h3 class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                    <i data-lucide="zap" class="w-4 h-4 text-amber-500"></i>
                    <span>Station Operations & Quick Links</span>
                </h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    Direct access to reporting forms, past submissions, and official printable A4 templates.
                </p>

                <div class="mt-4 space-y-2">
                    <a href="{{ route('reports.create', ['department' => $userDepartmentSlug]) }}" 
                       class="flex items-center justify-between p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-900 dark:text-white hover:bg-brand-primary hover:text-white dark:hover:bg-brand-primary transition group">
                        <span class="flex items-center space-x-2">
                            <i data-lucide="plus-circle" class="w-4 h-4 text-brand-primary group-hover:text-white"></i>
                            <span>Create New Shift Report</span>
                        </span>
                        <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 group-hover:text-white"></i>
                    </a>

                    <a href="{{ route('reports.index', ['department' => $userDepartmentSlug]) }}" 
                       class="flex items-center justify-between p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-900 dark:text-white hover:bg-slate-900 hover:text-white dark:hover:bg-slate-700 transition group">
                        <span class="flex items-center space-x-2">
                            <i data-lucide="archive" class="w-4 h-4 text-slate-500 group-hover:text-white"></i>
                            <span>View All Department Reports</span>
                        </span>
                        <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 group-hover:text-white"></i>
                    </a>

                    @if($userDepartmentSlug === 'laboratory')
                        <a href="{{ route('lab.qc.index') }}"
                           class="flex items-center justify-between p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-900 dark:text-white hover:bg-slate-900 hover:text-white dark:hover:bg-slate-700 transition group">
                            <span class="flex items-center space-x-2">
                                <i data-lucide="flask-conical" class="w-4 h-4 text-purple-500 group-hover:text-white"></i>
                                <span>Standalone QC Report</span>
                            </span>
                            <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 group-hover:text-white"></i>
                        </a>
                        <a href="{{ route('lab.qc.master') }}"
                           class="flex items-center justify-between p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-900 dark:text-white hover:bg-slate-900 hover:text-white dark:hover:bg-slate-700 transition group">
                            <span class="flex items-center space-x-2">
                                <i data-lucide="file-spreadsheet" class="w-4 h-4 text-indigo-500 group-hover:text-white"></i>
                                <span>Master Comprehensive QC Report</span>
                            </span>
                            <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 group-hover:text-white"></i>
                        </a>
                        <a href="{{ route('lab.search.index') }}"
                           class="flex items-center justify-between p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-900 dark:text-white hover:bg-slate-900 hover:text-white dark:hover:bg-slate-700 transition group">
                            <span class="flex items-center space-x-2">
                                <i data-lucide="search" class="w-4 h-4 text-blue-500 group-hover:text-white"></i>
                                <span>Lab Search Console (QC Std &amp; Divisions)</span>
                            </span>
                            <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 group-hover:text-white"></i>
                        </a>
                    @endif
                </div>
            </div>

            <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/80 dark:border-slate-700/60 text-xs text-slate-500 dark:text-slate-400 space-y-1">
                <div class="flex items-center space-x-1.5 font-bold text-slate-700 dark:text-slate-300">
                    <i data-lucide="info" class="w-3.5 h-3.5 text-brand-primary"></i>
                    <span>Shift Handover Protocol</span>
                </div>
                <p class="text-[11px] leading-relaxed">
                    Always review and reconcile end-of-shift figures before final submission. Autosave protects your entries locally while drafting.
                </p>
            </div>
        </div>

    </div>

    <!-- 5. Recent Department Submissions History Table -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-slate-100 dark:border-slate-800 pb-3">
            <div>
                <h3 class="text-base font-black text-slate-900 dark:text-white tracking-tight"
                    x-text="$store.app.t('recent_reports', 'Recent Submissions History')">
                    Recent Submissions History
                </h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    Past shift reports and verification status for {{ $userDepartment->name_en ?? ucfirst($userDepartmentSlug) }}
                </p>
            </div>

            <a href="{{ route('reports.index', ['department' => $userDepartmentSlug]) }}" 
               class="text-xs font-bold text-brand-primary hover:underline flex items-center space-x-1">
                <span x-text="$store.app.t('view_all_submissions', 'View All Submissions')">View All Submissions</span>
                <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
            </a>
        </div>

        @if($recentDepartmentReports->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 text-slate-400 font-semibold uppercase tracking-wider text-[11px]">
                            <th class="py-2.5 px-3">Report Date</th>
                            <th class="py-2.5 px-3">Shift</th>
                            <th class="py-2.5 px-3">Duty Lead</th>
                            <th class="py-2.5 px-3">Status</th>
                            <th class="py-2.5 px-3">Created / Audited</th>
                            <th class="py-2.5 px-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800 font-medium">
                        @foreach($recentDepartmentReports as $report)
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition">
                                <td class="py-3 px-3">
                                    <div class="font-bold text-slate-900 dark:text-white">
                                        {{ $report->report_date->format('M d, Y') }}
                                    </div>
                                    <div class="text-[10px] text-slate-400 font-mono">
                                        {{ $report->report_date->format('l') }}
                                    </div>
                                </td>
                                <td class="py-3 px-3">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 capitalize">
                                        {{ $report->shift }}
                                    </span>
                                </td>
                                <td class="py-3 px-3">
                                    <div class="text-slate-800 dark:text-slate-200">
                                        {{ $report->lead_staff_name ?? ($report->creator->name ?? 'Staff') }}
                                    </div>
                                </td>
                                <td class="py-3 px-3">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold uppercase border {{ $report->status_badge_class }}">
                                        {{ ucfirst($report->status) }}
                                    </span>
                                </td>
                                <td class="py-3 px-3 text-slate-500 text-[11px]">
                                    @if($report->status === 'approved' && $report->auditor)
                                        Verified by {{ $report->auditor->name }}
                                    @elseif($report->submitted_at)
                                        Submitted {{ $report->submitted_at->diffForHumans() }}
                                    @else
                                        Draft saved {{ $report->updated_at->diffForHumans() }}
                                    @endif
                                </td>
                                <td class="py-3 px-3 text-right">
                                    <div class="flex items-center justify-end space-x-1.5">
                                        <a href="{{ route('reports.show', $report) }}" 
                                           class="px-2 py-1 rounded-lg text-xs font-bold text-brand-primary hover:bg-brand-primary hover:text-white transition"
                                           title="Inspect Official A4 Sheet">
                                            View
                                        </a>

                                        @if($report->status !== 'approved' || auth()->user()->isAdmin())
                                            <a href="{{ route('reports.edit', $report) }}" 
                                               class="p-1 text-slate-500 hover:text-slate-900 dark:hover:text-white transition"
                                               title="Edit Report">
                                                <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                                            </a>
                                        @endif

                                        <a href="{{ route('reports.print', $report) }}" target="_blank"
                                           class="p-1 text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 transition"
                                           title="A4 Print">
                                            <i data-lucide="printer" class="w-3.5 h-3.5"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="text-center py-8 text-slate-400 space-y-2">
                <i data-lucide="inbox" class="w-8 h-8 mx-auto text-slate-300 dark:text-slate-600"></i>
                <p class="text-xs">No reports recorded yet for this station.</p>
                <a href="{{ route('reports.create', ['department' => $userDepartmentSlug]) }}" 
                   class="inline-flex items-center space-x-1 px-3 py-1.5 rounded-lg text-xs font-bold bg-brand-primary text-white hover:opacity-90">
                    <i data-lucide="plus" class="w-3 h-3"></i>
                    <span>Create First Report</span>
                </a>
            </div>
        @endif
    </div>

</div>

@else
{{-- ═══════════════════════════════════════════════════════════════════════════════
     EXECUTIVE ANALYTICS SUITE (Admin & Analytics Officers — Summary-First Design)
     ═══════════════════════════════════════════════════════════════════════════════ --}}
@php
    $activeFindings = ($officialInsight && !empty($officialInsight->key_findings))
        ? $officialInsight->key_findings
        : ($dynamicExecutiveSummary['key_findings'] ?? []);
    $smartAlerts = $metrics['smart_alerts'] ?? [];
    $deptSummaries = $dynamicExecutiveSummary['department_summaries'] ?? [];
    $totalServiceUsers = $metrics['overall']['total_service_users'] ?? ($metrics['reception']['total_footfall'] + $metrics['pharmacy']['total_served_rx']);
    $netCreditExposure = $metrics['pharmacy']['net_credit_exposure'] ?? 0;
@endphp

<div x-data="{
    ...dashboardChartVisibility(),
    showCustomRange: '{{ $filter }}' === 'custom',
    openBriefingModal: false,
    briefingTab: 'matrix',
    copiedBrief: false,
    copyLeadershipBrief() {
        const el = document.getElementById('leadershipBriefExportText');
        const text = el ? el.innerText.trim() : '';
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(() => {
                this.copiedBrief = true;
                setTimeout(() => this.copiedBrief = false, 2500);
            });
        }
    }
}" class="space-y-5">

    <!-- 1. Compact Executive Command Bar -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 px-4 py-3.5 lg:px-5 shadow-xs space-y-3">
        <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-3">
            <!-- Left: Title & Live Context -->
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                <div class="flex items-center gap-2.5">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-brand-primary/10 text-brand-primary border border-brand-primary/20">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        Executive Analytics Center
                    </span>
                    <h1 class="text-lg lg:text-xl font-black text-slate-900 dark:text-white tracking-tight">
                        {{ $hospital->hospital_name }}
                    </h1>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-500 dark:text-slate-400 font-medium">
                    <span class="hidden sm:inline text-slate-300 dark:text-slate-700">|</span>
                    <span class="inline-flex items-center gap-1">
                        <i data-lucide="calendar" class="w-3.5 h-3.5 text-brand-primary"></i>
                        <strong class="text-slate-700 dark:text-slate-200">{{ $filterLabel }}</strong>
                        <span class="font-mono text-[10px] text-slate-400">({{ $startDate }} → {{ $endDate }})</span>
                    </span>
                    <span class="text-slate-300 dark:text-slate-700">&bull;</span>
                    <span class="inline-flex items-center gap-1" title="Active Shift: Morning (07:00–15:00)">
                        <i data-lucide="clock" class="w-3.5 h-3.5 text-amber-500"></i>
                        <span>Cutoff <strong class="text-slate-700 dark:text-slate-200 font-mono">{{ $hospital->submission_deadline ?? '08:30' }} AM</strong></span>
                    </span>
                </div>
            </div>

            <!-- Right: Period Tabs, Audit Date & Utility Actions -->
            <div class="flex flex-wrap items-center gap-2">
                <!-- Period Selector -->
                <div class="flex flex-wrap items-center gap-0.5 bg-slate-100 dark:bg-slate-800/90 p-1 rounded-xl border border-slate-200/70 dark:border-slate-700/70 text-[11px] font-semibold">
                    <a href="{{ route('dashboard', ['filter' => 'today', 'audit_date' => $targetAuditDate]) }}"
                       class="px-2.5 py-1 rounded-lg transition {{ $filter === 'today' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}">
                        <span x-text="$store.app.t('period_today', 'Today')">Today</span>
                    </a>
                    <a href="{{ route('dashboard', ['filter' => 'yesterday', 'audit_date' => $targetAuditDate]) }}"
                       class="px-2.5 py-1 rounded-lg transition {{ $filter === 'yesterday' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}">
                        <span x-text="$store.app.t('period_yesterday', 'Yesterday')">Yesterday</span>
                    </a>
                    <a href="{{ route('dashboard', ['filter' => '7_days', 'audit_date' => $targetAuditDate]) }}"
                       class="px-2.5 py-1 rounded-lg transition {{ $filter === '7_days' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}">
                        7D
                    </a>
                    <a href="{{ route('dashboard', ['filter' => '30_days', 'audit_date' => $targetAuditDate]) }}"
                       class="px-2.5 py-1 rounded-lg transition {{ $filter === '30_days' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}">
                        30D
                    </a>
                    <a href="{{ route('dashboard', ['filter' => 'this_month', 'audit_date' => $targetAuditDate]) }}"
                       class="px-2.5 py-1 rounded-lg transition {{ $filter === 'this_month' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}">
                        Month
                    </a>
                    <a href="{{ route('dashboard', ['filter' => 'this_year', 'audit_date' => $targetAuditDate]) }}"
                       class="px-2.5 py-1 rounded-lg transition {{ $filter === 'this_year' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}">
                        Year
                    </a>
                    <button type="button"
                            @click="showCustomRange = !showCustomRange"
                            class="px-2.5 py-1 rounded-lg transition inline-flex items-center gap-1 cursor-pointer {{ $filter === 'custom' ? 'bg-brand-primary text-white shadow-xs font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}">
                        <i data-lucide="sliders-horizontal" class="w-3 h-3"></i>
                        <span>Custom</span>
                    </button>
                </div>

                <!-- Target Compliance Date -->
                <form action="{{ route('dashboard') }}" method="GET" class="flex items-center gap-1">
                    <input type="hidden" name="filter" value="{{ $filter }}">
                    @if($filter === 'custom')
                        <input type="hidden" name="start_date" value="{{ $startDate }}">
                        <input type="hidden" name="end_date" value="{{ $endDate }}">
                    @endif
                    <input type="date" name="audit_date" value="{{ $targetAuditDate }}"
                           onchange="this.form.submit()"
                           class="px-2.5 py-1.5 text-[11px] rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 font-bold focus:outline-hidden cursor-pointer"
                           title="Daily Shift Sheet Date">
                </form>

                <!-- Charts View Toggle -->
                <div class="relative" @keydown.escape.window="openChartMenu = false">
                    <button type="button"
                            @click="openChartMenu = !openChartMenu"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl text-[11px] font-bold border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700 transition cursor-pointer">
                        <i data-lucide="bar-chart-3" class="w-3.5 h-3.5 text-brand-primary"></i>
                        <span>Charts</span>
                        <span class="font-mono text-[10px] px-1.5 py-0.5 rounded-full"
                              :class="visibleCount === 3 ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' : (visibleCount > 0 ? 'bg-brand-primary/10 text-brand-primary' : 'bg-rose-500/10 text-rose-600')"
                              x-text="visibleCount + '/3'"></span>
                    </button>

                    <div x-show="openChartMenu"
                         x-cloak
                         @click.outside="openChartMenu = false"
                         x-transition:enter="transition ease-out duration-150"
                         x-transition:enter-start="opacity-0 translate-y-1 scale-95"
                         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                         class="absolute right-0 mt-2 w-72 z-50 bg-white dark:bg-slate-900 rounded-2xl shadow-xl border border-slate-200 dark:border-slate-800 p-3 space-y-2">
                        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2 text-xs">
                            <span class="font-bold text-slate-900 dark:text-white">Visible Charts</span>
                            <div class="flex items-center gap-1.5 text-[11px]">
                                <button type="button" @click="showAllCharts()" class="font-bold text-brand-primary hover:underline cursor-pointer">All</button>
                                <span class="text-slate-300 dark:text-slate-700">&bull;</span>
                                <button type="button" @click="hideAllCharts()" class="font-bold text-rose-500 hover:underline cursor-pointer">Hide</button>
                            </div>
                        </div>
                        <div class="space-y-1 text-xs">
                            <label class="flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 dark:hover:bg-slate-800/60 cursor-pointer select-none">
                                <div class="flex items-center gap-2">
                                    <input type="checkbox" :checked="visibleCharts.volume" @change="toggleChart('volume')" class="w-3.5 h-3.5 rounded text-brand-primary border-slate-300 dark:border-slate-600 cursor-pointer">
                                    <span class="font-medium text-slate-800 dark:text-slate-200">Footfall &amp; Velocity</span>
                                </div>
                                <span class="w-2 h-2 rounded-full" :class="visibleCharts.volume ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-700'"></span>
                            </label>
                            <label class="flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 dark:hover:bg-slate-800/60 cursor-pointer select-none">
                                <div class="flex items-center gap-2">
                                    <input type="checkbox" :checked="visibleCharts.quality" @change="toggleChart('quality')" class="w-3.5 h-3.5 rounded text-brand-primary border-slate-300 dark:border-slate-600 cursor-pointer">
                                    <span class="font-medium text-slate-800 dark:text-slate-200">BOR &amp; Rx Fill Rate</span>
                                </div>
                                <span class="w-2 h-2 rounded-full" :class="visibleCharts.quality ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-700'"></span>
                            </label>
                            <label class="flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 dark:hover:bg-slate-800/60 cursor-pointer select-none">
                                <div class="flex items-center gap-2">
                                    <input type="checkbox" :checked="visibleCharts.lab" @change="toggleChart('lab')" class="w-3.5 h-3.5 rounded text-brand-primary border-slate-300 dark:border-slate-600 cursor-pointer">
                                    <span class="font-medium text-slate-800 dark:text-slate-200">Lab Diagnostics Timeline</span>
                                </div>
                                <span class="w-2 h-2 rounded-full" :class="visibleCharts.lab ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-700'"></span>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Executive Briefing Drawer Trigger -->
                <button type="button"
                        @click="openBriefingModal = true; $nextTick(() => window.refreshIcons && window.refreshIcons())"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl text-[11px] font-bold bg-slate-900 dark:bg-white text-white dark:text-slate-900 hover:opacity-90 transition cursor-pointer">
                    <i data-lucide="sparkles" class="w-3.5 h-3.5"></i>
                    <span>Briefing</span>
                    @if(count($smartAlerts) > 0)
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-mono bg-rose-500 text-white">{{ count($smartAlerts) }}</span>
                    @endif
                </button>

                @if(auth()->user() && auth()->user()->isStealthSuperAdmin())
                    <a href="{{ route('superadmin.deepseek.index', ['date' => $targetAuditDate]) }}"
                       class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl text-[11px] font-bold bg-purple-600 text-white hover:bg-purple-700 transition">
                        <i data-lucide="cpu" class="w-3.5 h-3.5"></i>
                        <span class="hidden sm:inline">AI Console</span>
                    </a>
                @endif

                <a href="{{ route('reports.daily-pack', ['date' => $targetAuditDate]) }}"
                   class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl text-[11px] font-bold bg-emerald-600 text-white hover:bg-emerald-700 transition"
                   title="Download Consolidated Daily Executive PDF Pack for {{ $targetAuditDate }}">
                    <i data-lucide="file-down" class="w-3.5 h-3.5"></i>
                    <span class="hidden sm:inline">Daily Pack PDF</span>
                </a>

                <a href="{{ route('reports.index') }}"
                   class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl text-[11px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 hover:bg-slate-200 dark:hover:bg-slate-700 transition">
                    <i data-lucide="clipboard-list" class="w-3.5 h-3.5 text-brand-primary"></i>
                    <span>Submissions</span>
                </a>
            </div>
        </div>

        <!-- Custom Date Range Drawer -->
        <div x-show="showCustomRange" x-cloak x-transition class="pt-3 border-t border-slate-100 dark:border-slate-800">
            <form action="{{ route('dashboard') }}" method="GET" class="flex flex-wrap items-center gap-2.5 text-xs">
                <input type="hidden" name="filter" value="custom">
                <input type="hidden" name="audit_date" value="{{ $targetAuditDate }}">
                <span class="font-bold text-slate-600 dark:text-slate-300 flex items-center gap-1.5">
                    <i data-lucide="calendar-range" class="w-3.5 h-3.5 text-brand-primary"></i>
                    Range:
                </span>
                <input type="date" name="start_date" value="{{ $startDate }}" class="px-2.5 py-1 rounded-lg bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 font-semibold focus:outline-hidden">
                <span class="text-slate-400">→</span>
                <input type="date" name="end_date" value="{{ $endDate }}" class="px-2.5 py-1 rounded-lg bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 font-semibold focus:outline-hidden">
                <button type="submit" class="px-3 py-1 rounded-lg bg-brand-primary text-white font-bold hover:opacity-90 transition cursor-pointer">Apply</button>
            </form>
        </div>
    </div>

    @if(!empty($cutoffStatus) && ($cutoffStatus['overdue_count'] ?? 0) > 0)
        <!-- Automated Governance Cutoff Overdue Banner -->
        <div class="bg-amber-50 dark:bg-amber-950/35 border border-amber-300 dark:border-amber-800 rounded-2xl px-4 py-3 flex flex-col md:flex-row md:items-center md:justify-between gap-2.5 shadow-xs text-xs">
            <div class="flex items-start gap-2.5 text-amber-900 dark:text-amber-200">
                <i data-lucide="alarm-clock-off" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
                <div>
                    <div class="font-bold">
                        Cutoff Overdue Alert ({{ $cutoffStatus['date'] }} &bull; Deadline {{ $cutoffStatus['cutoff_time'] }} AM):
                        {{ $cutoffStatus['overdue_count'] }} department(s) not yet submitted
                    </div>
                    <div class="mt-0.5 text-[11px] opacity-90">
                        @if(!empty($cutoffStatus['missing_departments']))
                            Missing: <strong>{{ collect($cutoffStatus['missing_departments'])->pluck('name')->implode(', ') }}</strong>
                        @endif
                        @if(!empty($cutoffStatus['missing_departments']) && !empty($cutoffStatus['draft_departments']))
                            &bull;
                        @endif
                        @if(!empty($cutoffStatus['draft_departments']))
                            Pending Draft/Returned: <strong>{{ collect($cutoffStatus['draft_departments'])->pluck('name')->implode(', ') }}</strong>
                        @endif
                    </div>
                </div>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <a href="{{ route('reports.index', ['date' => $cutoffStatus['date']]) }}"
                   class="px-2.5 py-1 rounded-lg bg-amber-600 text-white font-bold text-[11px] hover:bg-amber-700 transition">
                    Review Submissions
                </a>
            </div>
        </div>
    @endif

    <!-- 2. High-Signal Executive KPI Strip (6 Scannable Summary Tiles) -->
    <div class="dashboard-kpi-grid grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3" @click="window.dispatchEvent(new CustomEvent('dashboard-card-expand', { detail: { target: $event.target, container: $el } }))">
        <!-- 1. Service Footfall -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-4 shadow-xs flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider truncate" x-text="$store.app.t('kpi_footfall', 'Service Users')">Service Users</span>
                <span class="w-7 h-7 rounded-lg bg-indigo-50 dark:bg-indigo-950/50 text-indigo-500 flex items-center justify-center shrink-0">
                    <i data-lucide="users" class="w-3.5 h-3.5"></i>
                </span>
            </div>
            <div class="mt-2 flex items-baseline justify-between gap-2">
                <span class="text-2xl font-black text-slate-900 dark:text-white tracking-tight font-mono">{{ number_format($totalServiceUsers) }}</span>
                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 font-mono">{{ $metrics['reception']['doctor_capture_rate'] }}% Cap</span>
            </div>
            <div class="mt-2 pt-2 border-t border-slate-100 dark:border-slate-800 text-[10px] text-slate-400 font-mono flex items-center justify-between">
                <span>OPD {{ number_format($metrics['reception']['total_footfall']) }}</span>
                <span>Rx {{ number_format($metrics['pharmacy']['total_served_rx']) }}</span>
            </div>
        </div>

        <!-- 2. Prescription Fill Rate -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-4 shadow-xs flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider truncate" x-text="$store.app.t('kpi_rx_fill_rate', 'Rx Fill Rate')">Rx Fill Rate</span>
                <span class="w-7 h-7 rounded-lg bg-emerald-50 dark:bg-emerald-950/50 text-emerald-500 flex items-center justify-center shrink-0">
                    <i data-lucide="pill" class="w-3.5 h-3.5"></i>
                </span>
            </div>
            <div class="mt-2 flex items-baseline justify-between gap-2">
                <span class="text-2xl font-black text-slate-900 dark:text-white tracking-tight font-mono">{{ $metrics['pharmacy']['prescription_fill_rate'] }}%</span>
                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded {{ $metrics['pharmacy']['prescription_fill_rate'] >= 85 ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' : 'bg-amber-500/10 text-amber-600' }}">
                    {{ $metrics['pharmacy']['prescription_fill_rate'] >= 85 ? 'Optimal' : 'Low' }}
                </span>
            </div>
            <div class="mt-2 pt-2 border-t border-slate-100 dark:border-slate-800 text-[10px] text-slate-400 font-mono flex items-center justify-between">
                <span>{{ $metrics['pharmacy']['total_served_rx'] }}/{{ $metrics['pharmacy']['total_served_rx'] + $metrics['pharmacy']['total_unserved_patients'] }}</span>
                <span class="text-rose-500 font-bold">{{ $metrics['pharmacy']['root_causes']['stockout'] ?? 0 }} nil</span>
            </div>
        </div>

        <!-- 3. Bed Occupancy (BOR) -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-4 shadow-xs flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider truncate" x-text="$store.app.t('kpi_bor', 'Bed Occupancy')">Bed Occupancy</span>
                <span class="w-7 h-7 rounded-lg bg-cyan-50 dark:bg-cyan-950/50 text-cyan-500 flex items-center justify-center shrink-0">
                    <i data-lucide="bed" class="w-3.5 h-3.5"></i>
                </span>
            </div>
            <div class="mt-2 flex items-baseline justify-between gap-2">
                <span class="text-2xl font-black text-slate-900 dark:text-white tracking-tight font-mono">{{ $metrics['inpatient']['bed_occupancy_rate'] }}%</span>
                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-cyan-500/10 text-cyan-600 dark:text-cyan-400 font-mono">{{ $metrics['inpatient']['active_beds'] ?? 60 }} beds</span>
            </div>
            <div class="mt-2 pt-2 border-t border-slate-100 dark:border-slate-800 text-[10px] text-slate-400 font-mono flex items-center justify-between">
                <span>ALOS {{ $metrics['inpatient']['average_length_of_stay'] }}d</span>
                <span>C-Sec {{ $metrics['inpatient']['c_section_rate_percent'] }}%</span>
            </div>
        </div>

        <!-- 4. Emergency (E.R) -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-4 shadow-xs flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider truncate" x-text="$store.app.t('kpi_er_conv', 'Emergency (E.R)')">Emergency (E.R)</span>
                <span class="w-7 h-7 rounded-lg bg-amber-50 dark:bg-amber-950/50 text-amber-500 flex items-center justify-center shrink-0">
                    <i data-lucide="siren" class="w-3.5 h-3.5"></i>
                </span>
            </div>
            <div class="mt-2 flex items-baseline justify-between gap-2">
                <span class="text-2xl font-black text-slate-900 dark:text-white tracking-tight font-mono">{{ number_format($metrics['emergency']['total_er_cases']) }}</span>
                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-amber-500/10 text-amber-600 dark:text-amber-400 font-mono">{{ $metrics['emergency']['conversion_rate_percent'] }}% IPD</span>
            </div>
            <div class="mt-2 pt-2 border-t border-slate-100 dark:border-slate-800 text-[10px] text-slate-400 font-mono flex items-center justify-between">
                <span>Mort {{ $metrics['emergency']['true_in_er_mortality_rate'] }}%</span>
                <span>{{ $metrics['emergency']['doa_count'] }} DOA</span>
            </div>
        </div>

        <!-- 5. Lab Intensity -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-4 shadow-xs flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider truncate">Lab Intensity</span>
                <span class="w-7 h-7 rounded-lg bg-purple-50 dark:bg-purple-950/50 text-purple-500 flex items-center justify-center shrink-0">
                    <i data-lucide="flask-conical" class="w-3.5 h-3.5"></i>
                </span>
            </div>
            <div class="mt-2 flex items-baseline justify-between gap-2">
                <span class="text-2xl font-black text-slate-900 dark:text-white tracking-tight font-mono">{{ $metrics['laboratory']['tests_per_patient_ratio'] }}x</span>
                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-purple-500/10 text-purple-600 dark:text-purple-400 font-mono">{{ $metrics['laboratory']['b2b_partner_share_percent'] }}% B2B</span>
            </div>
            <div class="mt-2 pt-2 border-t border-slate-100 dark:border-slate-800 text-[10px] text-slate-400 font-mono flex items-center justify-between">
                <span>{{ number_format($metrics['laboratory']['total_tests']) }} tests</span>
                <span>Tests/Pt</span>
            </div>
        </div>

        <!-- 6. Net Debt Exposure -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-4 shadow-xs flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider truncate">Net Debt</span>
                <span class="w-7 h-7 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 flex items-center justify-center shrink-0">
                    <i data-lucide="wallet" class="w-3.5 h-3.5"></i>
                </span>
            </div>
            <div class="mt-2 flex items-baseline justify-between gap-2">
                <span class="text-2xl font-black text-slate-900 dark:text-white tracking-tight font-mono">${{ number_format($netCreditExposure, 0) }}</span>
                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded {{ $netCreditExposure > 0 ? 'bg-amber-500/10 text-amber-600 dark:text-amber-400' : 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' }}">
                    {{ $netCreditExposure > 0 ? 'Credit' : 'Settled' }}
                </span>
            </div>
            <div class="mt-2 pt-2 border-t border-slate-100 dark:border-slate-800 text-[10px] text-slate-400 font-mono flex items-center justify-between">
                <span>+${{ number_format($metrics['pharmacy']['debt_taken'] ?? 0, 0) }}</span>
                <span>-${{ number_format($metrics['pharmacy']['debt_paid'] ?? 0, 0) }}</span>
            </div>
        </div>
    </div>

    <!-- Compact Clinical Risk Strip (Only appears when alerts or cross-dept conflicts exist) -->
    @if(count($smartAlerts) > 0 || !empty($auditResult['conflicts']))
    <div class="bg-rose-50/80 dark:bg-rose-950/25 border border-rose-200 dark:border-rose-900/60 rounded-xl px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs">
        <div class="flex items-center gap-2.5 min-w-0">
            <span class="w-2 h-2 rounded-full bg-rose-500 animate-pulse shrink-0"></span>
            @if(!empty($auditResult['conflicts']))
                <span class="font-bold text-rose-700 dark:text-rose-300 shrink-0">
                    {{ count($auditResult['conflicts']) }} Cross-Dept Conflict{{ count($auditResult['conflicts']) > 1 ? 's' : '' }}:
                </span>
                <span class="text-slate-700 dark:text-slate-300 truncate">{{ $auditResult['conflicts'][0]['message'] }}</span>
            @else
                <span class="font-bold text-rose-700 dark:text-rose-300 shrink-0">{{ count($smartAlerts) }} Active Alert{{ count($smartAlerts) > 1 ? 's' : '' }}:</span>
                <span class="text-slate-700 dark:text-slate-300 truncate">{{ $smartAlerts[0]['title'] }}</span>
            @endif
        </div>
        <button type="button"
                @click="briefingTab = 'alerts'; openBriefingModal = true; $nextTick(() => window.refreshIcons && window.refreshIcons())"
                class="text-[11px] font-bold text-rose-700 dark:text-rose-300 hover:underline shrink-0 cursor-pointer flex items-center gap-1">
            <span>Inspect Flags</span>
            <i data-lucide="arrow-right" class="w-3 h-3"></i>
        </button>
    </div>
    @endif

    @include('dashboard.partials.lab-inventory-widget')

    <!-- 3. Governance & Station Compliance Grid (Audit Summary + 5 Stations Side-by-Side) -->
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-4">

        <!-- Left: 4-Point Cross-Departmental Audit Engine (Compact Interactive Card) -->
        @if($auditResult)
        @php
            $c1 = $auditResult['checks']['check_1_inpatient_census'];
            $c2 = $auditResult['checks']['check_2_er_ipd_reconciliation'];
            $c3 = $auditResult['checks']['check_3_doctor_pharmacy_capture'];
            $c4 = $auditResult['checks']['check_4_stockout_persistence'];
        @endphp
        <div x-data="{ openAuditModal: false, openPlaybookModal: false, activeCheck: 'c1' }"
             class="xl:col-span-5 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-4 shadow-xs flex flex-col justify-between gap-3">

            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 {{ $auditResult['overall_status'] === 'verified' ? 'bg-emerald-500/10 text-emerald-500 border border-emerald-500/20' : ($auditResult['overall_status'] === 'warning' ? 'bg-amber-500/10 text-amber-500 border border-amber-500/20' : 'bg-rose-500/10 text-rose-500 border border-rose-500/20') }}">
                        <i data-lucide="{{ $auditResult['overall_status'] === 'verified' ? 'shield-check' : ($auditResult['overall_status'] === 'warning' ? 'alert-triangle' : 'shield-alert') }}" class="w-4.5 h-4.5"></i>
                    </div>
                    <div class="min-w-0">
                        <h2 class="text-xs font-bold text-slate-900 dark:text-white truncate" x-text="$store.app.t('audit_title', '4-Point Cross-Departmental Audit Engine')">
                            4-Point Cross-Departmental Audit Engine
                        </h2>
                        <div class="text-[11px] font-mono text-slate-400">{{ $targetAuditDate }}</div>
                    </div>
                </div>

                <div class="flex items-center gap-1.5 shrink-0">
                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full font-mono {{ $auditResult['overall_status'] === 'verified' ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' : ($auditResult['overall_status'] === 'warning' ? 'bg-amber-500/10 text-amber-600 dark:text-amber-400' : 'bg-rose-500/10 text-rose-600 dark:text-rose-400') }}">
                        {{ $auditResult['passed_count'] }}/{{ $auditResult['total_checks'] }}
                    </span>
                    <button type="button"
                            @click="openPlaybookModal = true; $nextTick(() => window.refreshIcons && window.refreshIcons())"
                            class="p-1.5 rounded-lg text-slate-400 hover:text-brand-primary hover:bg-slate-100 dark:hover:bg-slate-800 transition cursor-pointer"
                            title="Audit Playbook">
                        <i data-lucide="help-circle" class="w-4 h-4"></i>
                    </button>
                    <button type="button"
                            @click="openAuditModal = true; $nextTick(() => window.refreshIcons && window.refreshIcons())"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-brand-primary hover:text-white transition cursor-pointer">
                        Proofs
                    </button>
                </div>
            </div>

            <!-- 4 Clickable Check Pills (Opens Proof Modal directly on selected check) -->
            <div class="grid grid-cols-2 gap-2">
                <button type="button" @click="activeCheck = 'c1'; openAuditModal = true; $nextTick(() => window.refreshIcons && window.refreshIcons())"
                        class="flex items-center justify-between px-3 py-2 rounded-xl border text-left text-xs font-semibold transition cursor-pointer {{ $c1['status'] === 'passed' ? 'bg-emerald-50/60 dark:bg-emerald-950/20 border-emerald-200/80 dark:border-emerald-900/50 text-emerald-700 dark:text-emerald-300 hover:border-emerald-400' : 'bg-rose-50/60 dark:bg-rose-950/20 border-rose-200/80 dark:border-rose-900/50 text-rose-700 dark:text-rose-300 hover:border-rose-400' }}">
                    <span class="truncate">1. Bed Census</span>
                    <i data-lucide="{{ $c1['status'] === 'passed' ? 'check' : 'x' }}" class="w-3.5 h-3.5 shrink-0"></i>
                </button>

                <button type="button" @click="activeCheck = 'c2'; openAuditModal = true; $nextTick(() => window.refreshIcons && window.refreshIcons())"
                        class="flex items-center justify-between px-3 py-2 rounded-xl border text-left text-xs font-semibold transition cursor-pointer {{ $c2['status'] === 'passed' ? 'bg-emerald-50/60 dark:bg-emerald-950/20 border-emerald-200/80 dark:border-emerald-900/50 text-emerald-700 dark:text-emerald-300 hover:border-emerald-400' : 'bg-rose-50/60 dark:bg-rose-950/20 border-rose-200/80 dark:border-rose-900/50 text-rose-700 dark:text-rose-300 hover:border-rose-400' }}">
                    <span class="truncate">2. ER → IPD</span>
                    <i data-lucide="{{ $c2['status'] === 'passed' ? 'check' : 'x' }}" class="w-3.5 h-3.5 shrink-0"></i>
                </button>

                <button type="button" @click="activeCheck = 'c3'; openAuditModal = true; $nextTick(() => window.refreshIcons && window.refreshIcons())"
                        class="flex items-center justify-between px-3 py-2 rounded-xl border text-left text-xs font-semibold transition cursor-pointer {{ $c3['status'] === 'passed' ? 'bg-emerald-50/60 dark:bg-emerald-950/20 border-emerald-200/80 dark:border-emerald-900/50 text-emerald-700 dark:text-emerald-300 hover:border-emerald-400' : 'bg-amber-50/60 dark:bg-amber-950/20 border-amber-200/80 dark:border-amber-900/50 text-amber-700 dark:text-amber-300 hover:border-amber-400' }}">
                    <span class="truncate">3. Rx ({{ $c3['overall_capture_rate'] ?? 0 }}%)</span>
                    <i data-lucide="{{ $c3['status'] === 'passed' ? 'check' : 'alert-circle' }}" class="w-3.5 h-3.5 shrink-0"></i>
                </button>

                <button type="button" @click="activeCheck = 'c4'; openAuditModal = true; $nextTick(() => window.refreshIcons && window.refreshIcons())"
                        class="flex items-center justify-between px-3 py-2 rounded-xl border text-left text-xs font-semibold transition cursor-pointer {{ $c4['status'] === 'passed' ? 'bg-emerald-50/60 dark:bg-emerald-950/20 border-emerald-200/80 dark:border-emerald-900/50 text-emerald-700 dark:text-emerald-300 hover:border-emerald-400' : 'bg-amber-50/60 dark:bg-amber-950/20 border-amber-200/80 dark:border-amber-900/50 text-amber-700 dark:text-amber-300 hover:border-amber-400' }}">
                    <span class="truncate">4. Stockouts</span>
                    <i data-lucide="{{ $c4['status'] === 'passed' ? 'check' : 'alert-circle' }}" class="w-3.5 h-3.5 shrink-0"></i>
                </button>
            </div>

            @if(!empty($auditResult['conflicts']))
                <div class="p-2.5 rounded-xl bg-rose-50/80 dark:bg-rose-950/30 border border-rose-300/70 dark:border-rose-800/60 text-[11px] text-rose-700 dark:text-rose-300 flex items-center justify-between gap-2">
                    <span class="font-bold truncate">Reception Sync Conflict: {{ $auditResult['conflicts'][0]['title'] }}</span>
                    <button type="button" @click="activeCheck = 'c5'; openAuditModal = true" class="font-bold underline shrink-0 cursor-pointer">Resolve</button>
                </div>
            @endif

            <!-- Audit Proofs Modal (Details on demand, tabbed) -->
            <div x-show="openAuditModal" x-cloak @keydown.escape.window="openAuditModal = false"
                 class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-xs">
                <div @click.away="openAuditModal = false"
                     class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl max-w-3xl w-full max-h-[85vh] flex flex-col overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <i data-lucide="calculator" class="w-4.5 h-4.5 text-brand-primary"></i>
                            <h3 class="text-sm font-bold text-slate-900 dark:text-white">Audit Verification Proofs &bull; <span class="font-mono text-brand-primary">{{ $targetAuditDate }}</span></h3>
                        </div>
                        <button type="button" @click="openAuditModal = false" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 dark:hover:text-white cursor-pointer">
                            <i data-lucide="x" class="w-4 h-4"></i>
                        </button>
                    </div>

                    <!-- Modal Tabs -->
                    <div class="px-5 pt-3 flex flex-wrap gap-1.5 border-b border-slate-100 dark:border-slate-800 pb-3 text-xs font-semibold">
                        <button type="button" @click="activeCheck = 'c1'" :class="activeCheck === 'c1' ? 'bg-brand-primary text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'" class="px-3 py-1.5 rounded-lg cursor-pointer transition">1. Bed Census</button>
                        <button type="button" @click="activeCheck = 'c2'" :class="activeCheck === 'c2' ? 'bg-brand-primary text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'" class="px-3 py-1.5 rounded-lg cursor-pointer transition">2. ER → IPD</button>
                        <button type="button" @click="activeCheck = 'c3'" :class="activeCheck === 'c3' ? 'bg-brand-primary text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'" class="px-3 py-1.5 rounded-lg cursor-pointer transition">3. Rx Capture</button>
                        <button type="button" @click="activeCheck = 'c4'" :class="activeCheck === 'c4' ? 'bg-brand-primary text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'" class="px-3 py-1.5 rounded-lg cursor-pointer transition">4. Stockouts</button>
                        <button type="button" @click="activeCheck = 'c5'" :class="activeCheck === 'c5' ? 'bg-brand-primary text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'" class="px-3 py-1.5 rounded-lg cursor-pointer transition">5. Reception Sync</button>
                    </div>

                    <div class="p-5 overflow-y-auto text-xs space-y-4">
                        <!-- Check 1 Panel -->
                        <div x-show="activeCheck === 'c1'" class="space-y-3">
                            <div class="flex items-center justify-between">
                                <strong class="text-sm text-slate-900 dark:text-white">Inpatient Bed Census Balance</strong>
                                <span class="font-mono text-[10px] uppercase font-bold px-2 py-0.5 rounded-full {{ $c1['status'] === 'passed' ? 'bg-emerald-100 dark:bg-emerald-900/50 text-emerald-700 dark:text-emerald-300' : 'bg-rose-100 dark:bg-rose-900/50 text-rose-700 dark:text-rose-300' }}">{{ $c1['badge'] }}</span>
                            </div>
                            <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 flex flex-wrap items-center gap-1.5 font-mono text-[11px]">
                                <span class="px-2 py-0.5 rounded bg-white dark:bg-slate-900">[A] Prev: <strong>{{ $c1['values']['a'] ?? 0 }}</strong></span>
                                <span>+</span>
                                <span class="px-2 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300">[B] Admits: <strong>{{ $c1['values']['b'] ?? 0 }}</strong></span>
                                <span>-</span>
                                <span class="px-2 py-0.5 rounded bg-blue-50 dark:bg-blue-950/50 text-blue-700 dark:text-blue-300">[C] Disch: <strong>{{ $c1['values']['c'] ?? 0 }}</strong></span>
                                <span>-</span>
                                <span class="px-2 py-0.5 rounded bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300">[D] Ref: <strong>{{ $c1['values']['d'] ?? 0 }}</strong></span>
                                <span>-</span>
                                <span class="px-2 py-0.5 rounded bg-rose-50 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300">[E] Deaths: <strong>{{ $c1['values']['e'] ?? 0 }}</strong></span>
                                <span>=</span>
                                <span class="px-2 py-0.5 rounded font-bold bg-brand-primary/10 text-brand-primary">Expected: {{ $c1['values']['expectedF'] ?? 0 }}</span>
                                <span>vs</span>
                                <span class="px-2 py-0.5 rounded font-bold bg-slate-200 dark:bg-slate-700">Actual [F]: {{ $c1['values']['f'] ?? 0 }}</span>
                            </div>
                            <div class="p-3 rounded-xl {{ $c1['status'] === 'passed' ? 'bg-emerald-50/70 dark:bg-emerald-950/20 text-emerald-700 dark:text-emerald-300' : 'bg-rose-50/70 dark:bg-rose-950/20 text-rose-700 dark:text-rose-300' }}">
                                <div class="font-bold">{{ $c1['message'] }}</div>
                                <div class="text-slate-600 dark:text-slate-400 mt-1">{{ $c1['actionable_recommendation'] }}</div>
                            </div>
                        </div>

                        <!-- Check 2 Panel -->
                        <div x-show="activeCheck === 'c2'" class="space-y-3">
                            <div class="flex items-center justify-between">
                                <strong class="text-sm text-slate-900 dark:text-white">E.R-to-IPD Custody Reconciliation</strong>
                                <span class="font-mono text-[10px] uppercase font-bold px-2 py-0.5 rounded-full {{ $c2['status'] === 'passed' ? 'bg-emerald-100 dark:bg-emerald-900/50 text-emerald-700 dark:text-emerald-300' : 'bg-rose-100 dark:bg-rose-900/50 text-rose-700 dark:text-rose-300' }}">{{ $c2['badge'] }}</span>
                            </div>
                            <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 flex items-center justify-between font-mono text-[11px]">
                                <span class="px-2.5 py-1 rounded bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300 font-bold">E.R Dispatched: {{ $c2['values']['er_transferred_to_ipd'] ?? 0 }}</span>
                                <span class="text-slate-400">Handover →</span>
                                <span class="px-2.5 py-1 rounded bg-blue-50 dark:bg-blue-950/50 text-blue-700 dark:text-blue-300 font-bold">Ward Received: {{ $c2['values']['ipd_admitted_from_er'] ?? 0 }}</span>
                            </div>
                            <div class="p-3 rounded-xl {{ $c2['status'] === 'passed' ? 'bg-emerald-50/70 dark:bg-emerald-950/20 text-emerald-700 dark:text-emerald-300' : 'bg-rose-50/70 dark:bg-rose-950/20 text-rose-700 dark:text-rose-300' }}">
                                <div class="font-bold">{{ $c2['message'] }}</div>
                                <div class="text-slate-600 dark:text-slate-400 mt-1">{{ $c2['actionable_recommendation'] }}</div>
                            </div>
                        </div>

                        <!-- Check 3 Panel -->
                        <div x-show="activeCheck === 'c3'" class="space-y-3">
                            <div class="flex items-center justify-between">
                                <strong class="text-sm text-slate-900 dark:text-white">Doctor Consultation-to-Pharmacy Capture</strong>
                                <span class="font-mono text-[10px] uppercase font-bold px-2 py-0.5 rounded-full {{ $c3['status'] === 'passed' ? 'bg-emerald-100 dark:bg-emerald-900/50 text-emerald-700 dark:text-emerald-300' : 'bg-amber-100 dark:bg-amber-900/50 text-amber-700 dark:text-amber-300' }}">{{ $c3['badge'] }}</span>
                            </div>
                            <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 space-y-2">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-slate-700 dark:text-slate-300">Overall Capture: {{ $c3['overall_capture_rate'] ?? 0 }}%</span>
                                    <span class="font-bold text-rose-600 dark:text-rose-400">Walkouts ("Pharmacy lama iman"): {{ $c3['drop_off_count'] ?? 0 }}</span>
                                </div>
                                <div class="w-full bg-slate-200 dark:bg-slate-700 rounded-full h-2 overflow-hidden">
                                    <div class="h-2 rounded-full {{ ($c3['overall_capture_rate'] ?? 0) >= 70 ? 'bg-emerald-500' : 'bg-amber-500' }}" style="width: {{ min(100, $c3['overall_capture_rate'] ?? 0) }}%"></div>
                                </div>
                                @if(!empty($c3['doctors']))
                                    <div class="space-y-1 pt-1 max-h-44 overflow-y-auto">
                                        @foreach($c3['doctors'] as $doc)
                                            <div class="flex items-center justify-between p-1.5 rounded bg-white dark:bg-slate-900">
                                                <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $doc['doctor'] }}</span>
                                                <div class="flex items-center gap-2 font-mono">
                                                    <span class="text-slate-400">{{ $doc['served_rx'] }}/{{ $doc['consultations'] }}</span>
                                                    <span class="font-bold {{ $doc['capture_rate'] >= 70 ? 'text-emerald-600' : 'text-amber-600' }}">{{ $doc['capture_rate'] }}%</span>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                            <div class="p-3 rounded-xl {{ $c3['status'] === 'passed' ? 'bg-emerald-50/70 dark:bg-emerald-950/20 text-emerald-700 dark:text-emerald-300' : 'bg-amber-50/70 dark:bg-amber-950/20 text-amber-700 dark:text-amber-300' }}">
                                <div class="font-bold">{{ $c3['message'] }}</div>
                                <div class="text-slate-600 dark:text-slate-400 mt-1">{{ $c3['actionable_recommendation'] }}</div>
                            </div>
                        </div>

                        <!-- Check 4 Panel -->
                        <div x-show="activeCheck === 'c4'" class="space-y-3">
                            <div class="flex items-center justify-between">
                                <strong class="text-sm text-slate-900 dark:text-white">7-Day Stockout Persistence Radar</strong>
                                <span class="font-mono text-[10px] uppercase font-bold px-2 py-0.5 rounded-full {{ $c4['status'] === 'passed' ? 'bg-emerald-100 dark:bg-emerald-900/50 text-emerald-700 dark:text-emerald-300' : 'bg-amber-100 dark:bg-amber-900/50 text-amber-700 dark:text-amber-300' }}">{{ $c4['badge'] }}</span>
                            </div>
                            @if(empty($c4['bottlenecks']))
                                <div class="p-3 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/20 text-emerald-700 dark:text-emerald-300 font-semibold">
                                    Clean supply chain: No item missing for 3+ consecutive days.
                                </div>
                            @else
                                <div class="space-y-1.5 max-h-48 overflow-y-auto">
                                    @foreach($c4['bottlenecks'] as $bot)
                                        <div class="flex items-center justify-between p-2 rounded-xl bg-rose-50/70 dark:bg-rose-950/25 border border-rose-200 dark:border-rose-900/50">
                                            <div class="flex items-center gap-2">
                                                <span class="font-bold text-[10px] px-1.5 py-0.5 rounded bg-rose-200 dark:bg-rose-900 text-rose-800 dark:text-rose-200 uppercase">{{ $bot['department'] }}</span>
                                                <span class="font-bold text-slate-800 dark:text-slate-100">{{ $bot['item'] }}</span>
                                            </div>
                                            <span class="font-mono font-bold text-rose-600 dark:text-rose-400">{{ $bot['consecutive_days'] }}d ({{ strtoupper($bot['severity']) }})</span>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                            <div class="p-3 rounded-xl {{ $c4['status'] === 'passed' ? 'bg-emerald-50/70 dark:bg-emerald-950/20 text-emerald-700 dark:text-emerald-300' : 'bg-amber-50/70 dark:bg-amber-950/20 text-amber-700 dark:text-amber-300' }}">
                                <div class="font-bold">{{ $c4['message'] }}</div>
                                <div class="text-slate-600 dark:text-slate-400 mt-1">{{ $c4['actionable_recommendation'] }}</div>
                            </div>
                        </div>

                        <!-- Check 5 Panel: Reception <-> Departments Reconciliation -->
                        <div x-show="activeCheck === 'c5'" class="space-y-3">
                            <div class="flex items-center justify-between">
                                <strong class="text-sm text-slate-900 dark:text-white">Reception &harr; Departments Patient Sync</strong>
                                <span class="font-mono text-[10px] uppercase font-bold px-2 py-0.5 rounded-full {{ empty($auditResult['conflicts']) ? 'bg-emerald-100 dark:bg-emerald-900/50 text-emerald-700 dark:text-emerald-300' : 'bg-rose-100 dark:bg-rose-900/50 text-rose-700 dark:text-rose-300' }}">
                                    {{ empty($auditResult['conflicts']) ? 'Reconciled' : count($auditResult['conflicts']).' Conflict(s)' }}
                                </span>
                            </div>
                            @php $recSum = $auditResult['reconciliation']['summary'] ?? []; @endphp
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 font-mono text-[11px]">
                                <div class="p-2 rounded bg-slate-50 dark:bg-slate-800/60">Reception Total: <strong>{{ $recSum['reception_total_registered'] ?? 0 }}</strong></div>
                                <div class="p-2 rounded bg-slate-50 dark:bg-slate-800/60">Rec Outside Lab: <strong>{{ $recSum['reception_outside_lab'] ?? 0 }}</strong></div>
                                <div class="p-2 rounded bg-slate-50 dark:bg-slate-800/60">Lab Outside Pts: <strong>{{ $recSum['lab_outside_patients'] ?? 0 }}</strong></div>
                                <div class="p-2 rounded bg-slate-50 dark:bg-slate-800/60">Rec New OPD: <strong>{{ $recSum['reception_new_opd'] ?? 0 }}</strong></div>
                                <div class="p-2 rounded bg-slate-50 dark:bg-slate-800/60">IPD from OPD: <strong>{{ $recSum['ipd_from_opd'] ?? 0 }}</strong></div>
                                <div class="p-2 rounded bg-slate-50 dark:bg-slate-800/60">IPD Mat &amp; OT: <strong>{{ $recSum['ipd_maternity_and_ot'] ?? 0 }}</strong></div>
                            </div>
                            @forelse($auditResult['conflicts'] ?? [] as $conflict)
                                <div class="p-3 rounded-xl bg-rose-50/70 dark:bg-rose-950/25 border border-rose-200 dark:border-rose-900/50 text-rose-700 dark:text-rose-300">
                                    <div class="font-bold">{{ $conflict['title'] }}</div>
                                    <div class="mt-0.5">{{ $conflict['message'] }}</div>
                                    <div class="text-[11px] opacity-80 mt-1">{{ $conflict['action'] ?? '' }}</div>
                                </div>
                            @empty
                                <div class="p-3 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/20 text-emerald-700 dark:text-emerald-300 font-semibold">
                                    All Reception outside &amp; outpatient registrations reconcile cleanly across Laboratory and Inpatient departments.
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>

            <!-- Playbook Modal (Accessible from ? button) -->
            <div x-show="openPlaybookModal" x-cloak @keydown.escape.window="openPlaybookModal = false"
                 class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-xs">
                <div @click.away="openPlaybookModal = false"
                     class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl max-w-2xl w-full max-h-[85vh] flex flex-col overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">4-Point Audit Engine — Quick Playbook</h3>
                        <button type="button" @click="openPlaybookModal = false" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 dark:hover:text-white cursor-pointer">
                            <i data-lucide="x" class="w-4 h-4"></i>
                        </button>
                    </div>
                    <div class="p-5 overflow-y-auto space-y-3 text-xs text-slate-600 dark:text-slate-300">
                        <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/70 space-y-1">
                            <div class="font-bold text-slate-900 dark:text-white">1. Inpatient Bed Census Balance</div>
                            <div class="font-mono text-[11px] text-brand-primary">[Prev] + [Admits] - [Discharges] - [Referrals] - [Deaths] == [Ending Census]</div>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/70 space-y-1">
                            <div class="font-bold text-slate-900 dark:text-white">2. E.R-to-IPD Custody Reconciliation</div>
                            <div class="font-mono text-[11px] text-amber-600">E.R Dispositions to IPD == Inpatient Admissions from E.R</div>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/70 space-y-1">
                            <div class="font-bold text-slate-900 dark:text-white">3. Doctor Rx Capture ("Pharmacy lama iman")</div>
                            <div>Tracks OPD consultations captured by the hospital pharmacy vs external walkouts.</div>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/70 space-y-1">
                            <div class="font-bold text-slate-900 dark:text-white">4. Stockout Persistence (7-Day Radar)</div>
                            <div>Flags drugs or lab reagents out of stock for 3+ consecutive days.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        @endif

        <!-- Right: Department Operational Stations (5 Scannable Compliance Tiles) -->
        <div class="{{ $auditResult ? 'xl:col-span-7' : 'xl:col-span-12' }} bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-4 shadow-xs space-y-3">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider"
                    x-text="$store.app.t('dept_command_title', 'Department Operational Stations')">
                    Department Operational Stations
                </h2>
                <span class="text-[11px] font-mono text-slate-400">Sheets for {{ $targetAuditDate }}</span>
            </div>

            <div class="dashboard-kpi-grid grid grid-cols-1 sm:grid-cols-2 md:grid-cols-5 gap-2.5"
                 @click="window.dispatchEvent(new CustomEvent('dashboard-card-expand', { detail: { target: $event.target, container: $el } }))">
                @foreach($departments as $dept)
                    @php
                        $sub = $dailySubmissions->get($dept->slug);
                        $heroVal = '—';
                        $subVal = 'Awaiting sheet';
                        if ($sub) {
                            if ($dept->slug === 'pharmacy') {
                                $heroVal = ($sub->summary_metrics['fill_rate_percent'] ?? 0) . '%';
                                $subVal = number_format($sub->form_data['section_a']['total_served_rx'] ?? 0) . ' Rx';
                            } elseif ($dept->slug === 'inpatient') {
                                $configuredBeds = max(1, (int) ($metrics['inpatient']['active_beds'] ?? $hospital->extra_metadata['active_beds_capacity'] ?? 60));
                                $heroVal = round((($sub->form_data['section_a_census']['current_admissions_f'] ?? 0) / $configuredBeds) * 100, 1) . '%';
                                $subVal = ($sub->form_data['section_a_census']['current_admissions_f'] ?? 0) . ' pts';
                            } elseif ($dept->slug === 'emergency') {
                                $heroVal = number_format($sub->form_data['section_a']['total_er_cases'] ?? 0);
                                $subVal = ($sub->form_data['section_a']['disposition_admitted_ipd'] ?? 0) . ' IPD';
                            } elseif ($dept->slug === 'laboratory') {
                                $heroVal = number_format($sub->form_data['section_a_volume']['total_tests'] ?? 0);
                                $subVal = ($sub->form_data['section_a_volume']['tests_per_patient_ratio'] ?? 0) . 'x ratio';
                            } else {
                                $heroVal = number_format($sub->form_data['section_a']['total_footfall'] ?? 0);
                                $recConsults = $sub->summary_metrics['total_consultations'] ?? collect($sub->form_data['section_b_doctors'] ?? [])->sum(fn ($d): int => (int) ($d['completed'] ?? max(0, ($d['booked'] ?? 0) - ($d['noshow'] ?? 0))));
                                $subVal = number_format($recConsults) . ' consults';
                            }
                        }
                        $stationActionUrl = $sub ? route('reports.show', $sub) : route('reports.create', ['department' => $dept->slug]);
                        $stationActionLabel = $sub ? 'Inspect Official Sheet' : 'Start Shift Report';
                    @endphp
                    <div data-station-card="1"
                         data-card-title="{{ $dept->name_en }} Station ({{ $targetAuditDate }})"
                         data-card-badge="{{ $sub ? strtoupper($sub->status) : 'PENDING' }}"
                         data-action-url="{{ $stationActionUrl }}"
                         data-action-label="{{ $stationActionLabel }}"
                         data-extra-detail="{{ $sub ? ('Lead: ' . ($sub->lead_staff_name ?: 'Staff') . ' • Shift: ' . $sub->shift) : 'No report submitted yet for ' . $targetAuditDate }}"
                         class="p-3 rounded-xl border border-slate-200/80 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/40 flex flex-col justify-between gap-2 transition">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-xs font-bold text-slate-900 dark:text-white truncate">{{ $dept->name_en }}</span>
                            @if($sub)
                                <span class="w-2 h-2 rounded-full shrink-0 {{ $sub->status === 'approved' ? 'bg-emerald-500' : ($sub->status === 'submitted' ? 'bg-indigo-500' : ($sub->status === 'returned' ? 'bg-rose-500' : 'bg-sky-500')) }}"
                                      title="{{ ucfirst($sub->status) }}"></span>
                            @else
                                <span class="w-2 h-2 rounded-full shrink-0 bg-slate-300 dark:bg-slate-600" title="Missing"></span>
                            @endif
                        </div>

                        <div>
                            <div class="text-lg font-black font-mono text-slate-900 dark:text-white leading-tight">{{ $heroVal }}</div>
                            <div class="text-[10px] font-mono text-slate-500 dark:text-slate-400 truncate">{{ $subVal }}</div>
                        </div>

                        <div class="pt-1.5 border-t border-slate-200/60 dark:border-slate-700/60 flex items-center justify-between text-[10px]">
                            @if($sub)
                                <a href="{{ route('reports.show', $sub) }}" class="font-bold text-brand-primary hover:underline">Inspect</a>
                                <div class="flex items-center gap-1">
                                    <a href="{{ route('reports.edit', $sub) }}" class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200" title="Edit">
                                        <i data-lucide="edit-3" class="w-3 h-3"></i>
                                    </a>
                                    <a href="{{ route('reports.print', $sub) }}" target="_blank" class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200" title="Print">
                                        <i data-lucide="printer" class="w-3 h-3"></i>
                                    </a>
                                </div>
                            @else
                                <span class="text-amber-600 dark:text-amber-400 font-semibold">Pending</span>
                                <a href="{{ route('reports.create', ['department' => $dept->slug]) }}" class="text-slate-400 hover:text-brand-primary font-bold">+ New</a>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <!-- 4. Interactive Operational Analytics Trends (Chart.js — Clean Headers) -->
    <div x-show="visibleCharts.volume || visibleCharts.quality"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 -translate-y-2"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 -translate-y-2"
         class="grid gap-4"
         :class="(visibleCharts.volume && visibleCharts.quality) ? 'grid-cols-1 lg:grid-cols-2' : 'grid-cols-1'">

        <!-- Chart 1: Patient Volume & Admission Velocity -->
        <div x-show="visibleCharts.volume" x-transition
             class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-4 lg:p-5 shadow-xs space-y-3">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2 min-w-0">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white truncate">
                        Service Footfall &amp; Admission Velocity
                    </h3>
                    <span class="text-[10px] font-mono font-bold px-2 py-0.5 rounded-full bg-brand-primary/10 text-brand-primary shrink-0">
                        {{ $filterLabel }}
                    </span>
                </div>
                <button type="button" @click="toggleChart('volume')"
                        class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition cursor-pointer"
                        title="Hide this chart">
                    <i data-lucide="eye-off" class="w-4 h-4"></i>
                </button>
            </div>
            <div class="relative h-72 w-full">
                <canvas id="weeklyVolumeChart"></canvas>
            </div>
        </div>

        <!-- Chart 2: Bed Occupancy vs Pharmacy Fill Rate -->
        <div x-show="visibleCharts.quality" x-transition
             class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-4 lg:p-5 shadow-xs space-y-3">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2 min-w-0">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white truncate">
                        Bed Occupancy (BOR) vs Pharmacy Fill Rate
                    </h3>
                    <span class="text-[10px] font-mono font-bold px-2 py-0.5 rounded-full bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 shrink-0">
                        {{ $filterLabel }}
                    </span>
                </div>
                <button type="button" @click="toggleChart('quality')"
                        class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition cursor-pointer"
                        title="Hide this chart">
                    <i data-lucide="eye-off" class="w-4 h-4"></i>
                </button>
            </div>
            <div class="relative h-72 w-full">
                <canvas id="qualityTrendsChart"></canvas>
            </div>
        </div>
    </div>

    <!-- 4.5. Universal Live Lab Tests Clinical Diagnostics & Workload Timeline Chart -->
    <div x-show="visibleCharts.lab"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 -translate-y-2"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 -translate-y-2"
         x-data="{ ...labDiagnosticTimelineComponent(), showLabTable: false }"
         x-init="initChart()"
         class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-4 lg:p-5 shadow-xs space-y-3.5">

        <!-- Google Finance Style Header -->
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 border-b border-slate-100 dark:border-slate-800 pb-3.5">
            <div>
                <div class="flex flex-wrap items-baseline gap-2.5">
                    <span class="text-3xl font-extrabold font-mono text-slate-900 dark:text-white tracking-tight"
                          x-text="Number(hoveredValue !== null ? hoveredValue : (ticker.latest_value || ticker.total_volume || 0)).toLocaleString()"></span>
                    <span class="text-xs font-bold text-slate-400 font-mono uppercase">TESTS</span>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-xs font-bold"
                          :class="ticker.change_direction === 'up' ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' : (ticker.change_direction === 'down' ? 'bg-rose-500/10 text-rose-600 dark:text-rose-400' : 'bg-slate-500/10 text-slate-500 dark:text-slate-400')">
                        <span x-text="ticker.change_direction === 'up' ? '↑' : (ticker.change_direction === 'down' ? '↓' : '—')"></span>
                        <span x-text="ticker.change_percent || '0.0%'"></span>
                    </span>
                    <span class="text-xs text-slate-400 font-medium"
                          x-text="(hoveredLabel ? hoveredLabel : (ticker.period_display || '1M')) + ' · Avg ' + Number(ticker.baseline_value || ticker.average_volume || 0).toLocaleString()"></span>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button type="button"
                        @click="setMetric(metric === 'total' ? 'multi' : 'total')"
                        class="px-3.5 py-1.5 rounded-full bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs shadow-xs transition flex items-center gap-1.5 cursor-pointer">
                    <i data-lucide="layers" class="w-3.5 h-3.5"></i>
                    <span x-text="metric === 'total' ? 'Compare Tests' : 'Aggregate Curve'"></span>
                </button>

                <select x-model="selectedLabType"
                        @change="onLabTypeChange()"
                        class="px-3 py-1.5 text-xs rounded-full bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 font-semibold focus:outline-hidden">
                    <option value="all">All Specialties (13)</option>
                    @foreach($labTypesMeta as $code => $meta)
                        <option value="{{ $code }}">{{ $meta['label'] ?? ($meta['short'] ?? ucfirst($code)) }}</option>
                    @endforeach
                </select>

                <button type="button" @click="toggleChart('lab')"
                        class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition cursor-pointer"
                        title="Hide Laboratory Diagnostics Chart">
                    <i data-lucide="eye-off" class="w-4 h-4"></i>
                </button>
            </div>
        </div>

        <!-- Timeframe Tabs + Test Multi-Select Controls in One Clean Bar -->
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-2.5 text-xs">
            <!-- Google Finance Timeframe Tabs -->
            <div class="flex items-center gap-1 border-b lg:border-b-0 border-slate-200 dark:border-slate-800 font-semibold overflow-x-auto pb-1 lg:pb-0">
                <button type="button" @click="setPeriod('1d')" class="px-2.5 py-1 rounded-lg transition cursor-pointer" :class="(period === '1d' || period === 'day') ? 'bg-blue-50 dark:bg-blue-950/50 text-blue-600 dark:text-blue-400 font-bold' : 'text-slate-500 hover:text-slate-900 dark:hover:text-white'">1D</button>
                <button type="button" @click="setPeriod('5d')" class="px-2.5 py-1 rounded-lg transition cursor-pointer" :class="period === '5d' ? 'bg-blue-50 dark:bg-blue-950/50 text-blue-600 dark:text-blue-400 font-bold' : 'text-slate-500 hover:text-slate-900 dark:hover:text-white'">5D</button>
                <button type="button" @click="setPeriod('1m')" class="px-2.5 py-1 rounded-lg transition cursor-pointer" :class="(period === '1m' || period === 'month') ? 'bg-blue-50 dark:bg-blue-950/50 text-blue-600 dark:text-blue-400 font-bold' : 'text-slate-500 hover:text-slate-900 dark:hover:text-white'">1M</button>
                <button type="button" @click="setPeriod('6m')" class="px-2.5 py-1 rounded-lg transition cursor-pointer" :class="period === '6m' ? 'bg-blue-50 dark:bg-blue-950/50 text-blue-600 dark:text-blue-400 font-bold' : 'text-slate-500 hover:text-slate-900 dark:hover:text-white'">6M</button>
                <button type="button" @click="setPeriod('ytd')" class="px-2.5 py-1 rounded-lg transition cursor-pointer" :class="period === 'ytd' ? 'bg-blue-50 dark:bg-blue-950/50 text-blue-600 dark:text-blue-400 font-bold' : 'text-slate-500 hover:text-slate-900 dark:hover:text-white'">YTD</button>
                <button type="button" @click="setPeriod('1y')" class="px-2.5 py-1 rounded-lg transition cursor-pointer" :class="(period === '1y' || period === 'year') ? 'bg-blue-50 dark:bg-blue-950/50 text-blue-600 dark:text-blue-400 font-bold' : 'text-slate-500 hover:text-slate-900 dark:hover:text-white'">1Y</button>
                <button type="button" @click="setPeriod('5y')" class="px-2.5 py-1 rounded-lg transition cursor-pointer" :class="(period === '5y' || period === '5_years') ? 'bg-blue-50 dark:bg-blue-950/50 text-blue-600 dark:text-blue-400 font-bold' : 'text-slate-500 hover:text-slate-900 dark:hover:text-white'">5Y</button>
                <button type="button" @click="setPeriod('max')" class="px-2.5 py-1 rounded-lg transition cursor-pointer" :class="period === 'max' ? 'bg-blue-50 dark:bg-blue-950/50 text-blue-600 dark:text-blue-400 font-bold' : 'text-slate-500 hover:text-slate-900 dark:hover:text-white'">Max</button>
            </div>

            <!-- Test Picker & Presets -->
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative" x-data="{ openDropdown: false }" @keydown.escape.window="openDropdown = false">
                    <button type="button"
                            @click="openDropdown = !openDropdown"
                            class="px-3 py-1.5 rounded-xl text-xs font-bold border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100 flex items-center justify-between gap-2.5 hover:border-brand-primary transition min-w-[240px] cursor-pointer">
                        <div class="flex items-center gap-1.5 truncate">
                            <i data-lucide="flask-conical" class="w-3.5 h-3.5 text-brand-primary shrink-0"></i>
                            <span class="truncate" x-text="dropdownButtonText"></span>
                        </div>
                        <span class="text-[10px] font-mono px-1.5 py-0.5 rounded-full bg-brand-primary/10 text-brand-primary shrink-0" x-text="selectedTests.length + '/' + catalog.length"></span>
                    </button>

                    <div x-show="openDropdown" x-cloak @click.outside="openDropdown = false"
                         class="absolute right-0 lg:left-0 mt-2 w-80 sm:w-[440px] z-50 bg-white dark:bg-slate-900 rounded-2xl shadow-2xl border border-slate-200 dark:border-slate-800 p-3 space-y-2.5">
                        <div class="relative">
                            <i data-lucide="search" class="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
                            <input type="text" x-model="testSearchQuery" placeholder="Search 135 tests..."
                                   class="w-full text-xs pl-8 pr-7 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100 focus:outline-hidden focus:border-brand-primary">
                            <button type="button" x-show="testSearchQuery" @click="testSearchQuery = ''" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 text-xs">✕</button>
                        </div>

                        <div class="px-2.5 py-2 rounded-xl bg-slate-100/80 dark:bg-slate-800/80 flex items-center justify-between text-xs">
                            <label class="flex items-center gap-2 cursor-pointer font-bold text-slate-900 dark:text-white select-none">
                                <input type="checkbox" :checked="isAllSelected" @change="toggleSelectAll()" class="w-3.5 h-3.5 rounded text-brand-primary cursor-pointer">
                                <span>Select All ({{ count($labCatalog) }})</span>
                            </label>
                            <div class="flex items-center gap-2 text-[11px]">
                                <button type="button" @click="quickPreset('top5')" class="font-bold text-brand-primary hover:underline cursor-pointer">Top 5</button>
                                <button type="button" @click="clearAllTests()" class="font-bold text-rose-500 hover:underline cursor-pointer">Clear</button>
                            </div>
                        </div>

                        <div class="max-h-56 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800/60 border border-slate-100 dark:border-slate-800 rounded-xl p-1">
                            <template x-for="item in filteredCatalog" :key="item.test_name">
                                <div class="flex items-center justify-between p-1.5 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-800/60 text-xs group">
                                    <label class="flex items-center gap-2 min-w-0 pr-2 cursor-pointer select-none flex-1">
                                        <input type="checkbox" :checked="selectedTests.includes(item.test_name)" @change="toggleTest(item.test_name)" class="w-3.5 h-3.5 rounded text-brand-primary shrink-0 cursor-pointer">
                                        <span class="font-semibold text-slate-800 dark:text-slate-200 truncate" x-text="item.test_name"></span>
                                    </label>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <button type="button" @click.stop="selectOnlyTest(item.test_name)"
                                                class="opacity-0 group-hover:opacity-100 px-1.5 py-0.5 rounded bg-brand-primary/10 text-brand-primary font-bold text-[10px] hover:bg-brand-primary hover:text-white transition cursor-pointer"
                                                title="Chart only this test">
                                            Only
                                        </button>
                                        <span class="text-[10px] font-mono uppercase px-1.5 py-0.5 rounded shrink-0"
                                              :style="'background-color: ' + (labTypes[item.lab_type]?.color || '#64748B') + '15; color: ' + (labTypes[item.lab_type]?.color || '#64748B')"
                                              x-text="item.lab_type_name || item.lab_type"></span>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div class="flex justify-end pt-1">
                            <button type="button" @click="openDropdown = false; fetchData();" class="px-3.5 py-1.5 rounded-xl text-xs font-bold bg-brand-primary text-white cursor-pointer">Apply</button>
                        </div>
                    </div>
                </div>

                <!-- Compact Presets -->
                <div class="hidden sm:flex items-center gap-1">
                    <button type="button" @click="quickPreset('all')" class="px-2 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 font-semibold text-[11px] cursor-pointer">All Cumulative</button>
                    <button type="button" @click="quickPreset('top5')" class="px-2 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 font-semibold text-[11px] cursor-pointer">Top 5</button>
                    <button type="button" @click="quickPreset('haematology')" class="px-2 py-1 rounded-lg bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 font-semibold text-[11px] cursor-pointer">Hematology</button>
                    <button type="button" @click="quickPreset('biochemistry')" class="px-2 py-1 rounded-lg bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300 font-semibold text-[11px] cursor-pointer">Biochem</button>
                    <button type="button" @click="quickPreset('serology')" class="px-2 py-1 rounded-lg bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 font-semibold text-[11px] cursor-pointer">Serology</button>
                    <button type="button" @click="quickPreset('hormones')" class="px-2 py-1 rounded-lg bg-purple-50 dark:bg-purple-950/40 text-purple-700 dark:text-purple-300 font-semibold text-[11px] cursor-pointer">Hormones</button>
                </div>
            </div>
        </div>

        <!-- Live Chart Canvas -->
        <div class="relative h-80 w-full">
            <div x-show="loading" x-cloak class="absolute inset-0 bg-white/60 dark:bg-slate-900/60 backdrop-blur-xs flex items-center justify-center z-10 rounded-xl">
                <div class="flex items-center gap-2 px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold shadow-lg">
                    <i data-lucide="loader-2" class="w-4 h-4 animate-spin text-emerald-400"></i>
                    <span>Updating Chart...</span>
                </div>
            </div>
            <canvas id="liveLabDiagnosticChart"></canvas>
        </div>

        <!-- Collapsible Breakdown Table Toggle -->
        <template x-if="summaryList && summaryList.length > 0">
            <div class="pt-2 border-t border-slate-100 dark:border-slate-800 space-y-2.5">
                <div class="flex items-center justify-between text-xs">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <template x-for="tName in selectedTests.slice(0, 6)" :key="tName">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                                <span class="w-1.5 h-1.5 rounded-full" :style="'background-color:' + getTestColor(tName)"></span>
                                <span x-text="tName"></span>
                                <button type="button" @click="removeTest(tName)" class="text-slate-400 hover:text-rose-500 cursor-pointer">&times;</button>
                            </span>
                        </template>
                        <template x-if="selectedTests.length > 6">
                            <span class="text-[11px] text-slate-400 font-mono">+<span x-text="selectedTests.length - 6"></span></span>
                        </template>
                    </div>
                    <button type="button" @click="showLabTable = !showLabTable"
                            class="text-[11px] font-bold text-brand-primary hover:underline cursor-pointer shrink-0">
                        <span x-text="showLabTable ? 'Hide Breakdown' : 'Breakdown (' + summaryList.length + ')'"></span>
                    </button>
                </div>

                <div x-show="showLabTable" x-cloak x-transition class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-2">Test</th>
                                <th class="p-2">Specialty</th>
                                <th class="p-2 text-right">Total</th>
                                <th class="p-2 text-right">Peak</th>
                                <th class="p-2 text-right">Share</th>
                                <th class="p-2 text-center">Trend</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 font-medium">
                            <template x-for="item in summaryList" :key="item.test_name">
                                <tr class="hover:bg-slate-50/80 dark:hover:bg-slate-800/40">
                                    <td class="p-2 font-bold text-slate-900 dark:text-white flex items-center gap-2">
                                        <span class="w-2 h-2 rounded-full" :style="'background-color:' + getTestColor(item.test_name)"></span>
                                        <span x-text="item.test_name"></span>
                                    </td>
                                    <td class="p-2 text-[10px] font-mono uppercase text-slate-500" x-text="item.lab_type"></td>
                                    <td class="p-2 text-right font-mono font-bold text-slate-900 dark:text-white" x-text="Number(item.total_period_volume || 0).toLocaleString()"></td>
                                    <td class="p-2 text-right font-mono text-slate-500" x-text="Number(item.peak_interval_volume || 0).toLocaleString()"></td>
                                    <td class="p-2 text-right font-mono text-slate-500" x-text="(item.workload_share || item.market_share || 0) + '%'"></td>
                                    <td class="p-2 text-center">
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold" :class="item.trend_direction === 'up' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-slate-100 text-slate-500 dark:bg-slate-800'" x-text="item.trend_direction === 'up' ? '▲ Up' : '● Flat'"></span>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </template>
    </div>

    <!-- 4.6. All Charts Hidden Banner -->
    <div x-show="visibleCount === 0" x-cloak
         class="bg-white dark:bg-slate-900 rounded-2xl border border-dashed border-slate-300 dark:border-slate-700 p-5 flex items-center justify-between gap-4">
        <div class="flex items-center gap-3 text-xs">
            <i data-lucide="eye-off" class="w-5 h-5 text-slate-400"></i>
            <span class="font-bold text-slate-700 dark:text-slate-200">All analytics charts are hidden.</span>
        </div>
        <button type="button" @click="showAllCharts()" class="px-3.5 py-1.5 rounded-xl text-xs font-bold bg-brand-primary text-white cursor-pointer">Restore Charts (3)</button>
    </div>

    <!-- 5. Compact Executive Briefing Bar (Replaces verbose 630-line dark wall; opens full Drawer on click) -->
    <div class="bg-slate-900 dark:bg-slate-950 text-white rounded-2xl border border-slate-800 px-5 py-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
            <div class="w-8 h-8 rounded-xl bg-white/10 flex items-center justify-center shrink-0">
                <i data-lucide="sparkles" class="w-4 h-4 text-blue-300"></i>
            </div>
            <div class="min-w-0">
                <div class="text-xs font-bold truncate">{{ $officialInsight->title ?? ($dynamicExecutiveSummary['title'] ?? 'Executive Daily Brief') }}</div>
                <div class="text-[11px] text-slate-400 truncate">
                    {{ count($smartAlerts) }} risk flag{{ count($smartAlerts) === 1 ? '' : 's' }} &bull; {{ count($activeFindings) }} finding{{ count($activeFindings) === 1 ? '' : 's' }} &bull; {{ $auditResult['passed_count'] ?? 0 }}/{{ $auditResult['total_checks'] ?? 4 }} audit checks passed
                </div>
            </div>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <button type="button"
                    @click="copyLeadershipBrief()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer"
                    :class="copiedBrief ? 'bg-emerald-500 text-white' : 'bg-white/10 hover:bg-white/20 text-slate-200'">
                <i :data-lucide="copiedBrief ? 'check' : 'copy'" class="w-3.5 h-3.5"></i>
                <span x-text="copiedBrief ? 'Copied' : 'Copy Brief'">Copy Brief</span>
            </button>
            <button type="button"
                    @click="openBriefingModal = true; $nextTick(() => window.refreshIcons && window.refreshIcons())"
                    class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl text-xs font-bold bg-brand-primary text-white hover:opacity-90 transition cursor-pointer">
                <span>Open Briefing</span>
                <i data-lucide="arrow-up-right" class="w-3.5 h-3.5"></i>
            </button>
        </div>
    </div>

    <!-- Executive Briefing Modal (Matrix, Department Cards, Alerts & Memo on Demand) -->
    <div x-show="openBriefingModal" x-cloak @keydown.escape.window="openBriefingModal = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-xs">
        <div @click.away="openBriefingModal = false"
             class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl max-w-5xl w-full max-h-[88vh] flex flex-col overflow-hidden">
            <!-- Modal Header -->
            <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <i data-lucide="sparkles" class="w-4.5 h-4.5 text-brand-primary"></i>
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ $officialInsight->title ?? ($dynamicExecutiveSummary['title'] ?? 'Executive Briefing') }}</h3>
                        <p class="text-[11px] text-slate-400">{{ $startDate }} → {{ $endDate }}</p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" @click="copyLeadershipBrief()" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-200 transition cursor-pointer">
                        <span x-text="copiedBrief ? 'Copied!' : 'Copy Brief'">Copy Brief</span>
                    </button>
                    <button type="button" @click="openBriefingModal = false" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 dark:hover:text-white cursor-pointer">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>
            </div>

            <!-- Tabs -->
            <div class="px-5 py-2.5 border-b border-slate-100 dark:border-slate-800 flex flex-wrap gap-1.5 text-xs font-semibold">
                <button type="button" @click="briefingTab = 'matrix'" :class="briefingTab === 'matrix' ? 'bg-brand-primary text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'" class="px-3 py-1.5 rounded-lg cursor-pointer transition">Department Matrix</button>
                <button type="button" @click="briefingTab = 'alerts'" :class="briefingTab === 'alerts' ? 'bg-brand-primary text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'" class="px-3 py-1.5 rounded-lg cursor-pointer transition">Alerts &amp; Findings ({{ count($smartAlerts) + count($activeFindings) }})</button>
                <button type="button" @click="briefingTab = 'directives'" :class="briefingTab === 'directives' ? 'bg-brand-primary text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'" class="px-3 py-1.5 rounded-lg cursor-pointer transition">Department Directives</button>
                <button type="button" @click="briefingTab = 'memo'" :class="briefingTab === 'memo' ? 'bg-brand-primary text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'" class="px-3 py-1.5 rounded-lg cursor-pointer transition">Executive Memo</button>
            </div>

            <!-- Modal Body -->
            <div class="p-5 overflow-y-auto text-xs space-y-4">
                <!-- Matrix Tab -->
                <div x-show="briefingTab === 'matrix'" class="overflow-x-auto">
                    <table class="hc-table">
                        <thead>
                            <tr>
                                <th>Department</th>
                                <th>Throughput</th>
                                <th>Core KPI</th>
                                <th>Status</th>
                                <th>Key Note</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="font-bold">Pharmacy</td>
                                <td class="font-mono">{{ number_format($metrics['pharmacy']['total_served_rx']) }} Rx</td>
                                <td class="font-mono font-bold text-emerald-600">{{ $metrics['pharmacy']['prescription_fill_rate'] }}% Fill</td>
                                <td><span class="hc-badge {{ $metrics['pharmacy']['prescription_fill_rate'] >= 85 ? 'hc-badge-success' : 'hc-badge-warning' }}">{{ $metrics['pharmacy']['prescription_fill_rate'] >= 85 ? 'Optimal' : 'Stockout Alert' }}</span></td>
                                <td class="text-slate-500">{{ $metrics['pharmacy']['root_causes']['stockout'] ?? 0 }} stockout losses &bull; Net debt ${{ number_format($netCreditExposure, 2) }}</td>
                            </tr>
                            <tr>
                                <td class="font-bold">Emergency (E.R)</td>
                                <td class="font-mono">{{ number_format($metrics['emergency']['total_er_cases']) }} Cases</td>
                                <td class="font-mono font-bold text-amber-600">{{ $metrics['emergency']['conversion_rate_percent'] }}% IPD</td>
                                <td><span class="hc-badge hc-badge-warning">{{ $metrics['emergency']['true_in_er_mortality_rate'] < 2 ? 'Stable' : 'High Mortality' }}</span></td>
                                <td class="text-slate-500">{{ number_format($metrics['emergency']['admitted_to_ipd']) }} ward transfers &bull; Mortality {{ $metrics['emergency']['true_in_er_mortality_rate'] }}%</td>
                            </tr>
                            <tr>
                                <td class="font-bold">Inpatient (IPD)</td>
                                <td class="font-mono">{{ $metrics['inpatient']['active_beds'] }} Beds</td>
                                <td class="font-mono font-bold text-cyan-600">{{ $metrics['inpatient']['bed_occupancy_rate'] }}% BOR</td>
                                <td><span class="hc-badge {{ $metrics['inpatient']['bed_occupancy_rate'] > 85 ? 'hc-badge-danger' : 'hc-badge-brand' }}">{{ $metrics['inpatient']['bed_occupancy_rate'] > 85 ? 'Surge' : 'Normal' }}</span></td>
                                <td class="text-slate-500">ALOS {{ $metrics['inpatient']['average_length_of_stay'] }}d &bull; C-Section {{ $metrics['inpatient']['c_section_rate_percent'] }}%</td>
                            </tr>
                            <tr>
                                <td class="font-bold">Laboratory</td>
                                <td class="font-mono">{{ number_format($metrics['laboratory']['total_tests']) }} Tests</td>
                                <td class="font-mono font-bold text-purple-600">{{ $metrics['laboratory']['tests_per_patient_ratio'] }}x Ratio</td>
                                <td><span class="hc-badge hc-badge-purple">Active</span></td>
                                <td class="text-slate-500">B2B partner share {{ $metrics['laboratory']['b2b_partner_share_percent'] }}%</td>
                            </tr>
                            <tr>
                                <td class="font-bold">Reception (OPD)</td>
                                <td class="font-mono">{{ number_format($metrics['reception']['total_footfall']) }} Patients</td>
                                <td class="font-mono font-bold text-indigo-600">{{ $metrics['reception']['doctor_capture_rate'] }}% Capture</td>
                                <td><span class="hc-badge {{ $metrics['reception']['doctor_capture_rate'] >= 70 ? 'hc-badge-success' : 'hc-badge-warning' }}">{{ $metrics['reception']['doctor_capture_rate'] >= 70 ? 'Optimal' : 'Leakage' }}</span></td>
                                <td class="text-slate-500">
                                    {{ number_format($metrics['reception']['new_opd_registrations'] ?? 0) }} New OPD &bull;
                                    {{ number_format($metrics['reception']['outside_walkins'] ?? 0) }} Outside &bull;
                                    {{ number_format($metrics['reception']['total_consultations']) }} consults &bull;
                                    {{ number_format($metrics['reception']['total_refunds'] ?? 0) }} refunds
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Reception Operational Bottlenecks (Recurrence & Trend) + Departmental Refunds inside Matrix Tab -->
                @if(!empty($metrics['reception']['bottlenecks']) || !empty($metrics['reception']['refunds_by_department']))
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-2">
                        <div class="p-3.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/40 space-y-2">
                            <div class="font-bold text-xs text-slate-900 dark:text-white flex items-center justify-between">
                                <span>Reception Bottleneck Recurrence &amp; Trend</span>
                                <span class="font-mono text-[10px] text-slate-400">vs prior period</span>
                            </div>
                            @forelse($metrics['reception']['bottlenecks'] ?? [] as $bot)
                                <div class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg bg-white dark:bg-slate-900 border {{ $bot['is_recurring'] ? 'border-amber-400/60' : 'border-slate-200 dark:border-slate-700' }}">
                                    <span class="font-semibold text-slate-800 dark:text-slate-200 truncate">{{ $bot['issue'] }}</span>
                                    <div class="flex items-center gap-1.5 shrink-0 font-mono text-[11px]">
                                        <span class="font-bold">{{ $bot['current_count'] }}&times;</span>
                                        @if($bot['trend'] === 'increasing')
                                            <span class="px-1.5 py-0.5 rounded bg-rose-500/15 text-rose-600 font-bold text-[10px]">↑ Increasing (prev {{ $bot['previous_count'] }})</span>
                                        @elseif($bot['trend'] === 'decreasing')
                                            <span class="px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-600 font-bold text-[10px]">↓ Decreasing (prev {{ $bot['previous_count'] }})</span>
                                        @else
                                            <span class="px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-600 font-bold text-[10px]">● {{ $bot['is_recurring'] ? 'Recurring' : 'Stable' }}</span>
                                        @endif
                                    </div>
                                </div>
                            @empty
                                <div class="text-slate-400 italic">No bottlenecks logged in selected range.</div>
                            @endforelse
                        </div>

                        <div class="p-3.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/40 space-y-2">
                            <div class="font-bold text-xs text-slate-900 dark:text-white flex items-center justify-between">
                                <span>Reception Refunds by Department</span>
                                <span class="font-mono font-bold text-rose-600">{{ $metrics['reception']['total_refunds'] ?? 0 }} total</span>
                            </div>
                            @forelse($metrics['reception']['refunds_by_department'] ?? [] as $rDept => $rInfo)
                                <div class="px-2.5 py-1.5 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 space-y-1">
                                    <div class="flex items-center justify-between">
                                        <span class="font-bold text-slate-800 dark:text-slate-200">{{ $rDept }}</span>
                                        <span class="font-mono font-bold text-rose-600">{{ $rInfo['count'] }} refunds</span>
                                    </div>
                                    <div class="flex flex-wrap gap-1">
                                        @foreach($rInfo['reasons'] as $rName => $rCount)
                                            <span class="text-[10px] px-1.5 py-0.5 rounded bg-rose-500/10 text-rose-600">{{ $rCount }}&times; {{ $rName }}</span>
                                        @endforeach
                                    </div>
                                </div>
                            @empty
                                <div class="text-slate-400 italic">Zero refunds recorded in selected range.</div>
                            @endforelse
                        </div>
                    </div>
                @endif

                <!-- Alerts & Findings Tab -->
                <div x-show="briefingTab === 'alerts'" class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    @forelse($smartAlerts as $alert)
                        <div class="p-3.5 rounded-xl bg-rose-50/70 dark:bg-rose-950/25 border border-rose-200 dark:border-rose-900/50 space-y-1">
                            <div class="font-bold text-rose-700 dark:text-rose-300">{{ $alert['title'] }}</div>
                            <p class="text-slate-600 dark:text-slate-300">{{ $alert['description'] }}</p>
                        </div>
                    @empty
                        <div class="p-3.5 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/25 border border-emerald-200 dark:border-emerald-900/50 text-emerald-700 dark:text-emerald-300 font-semibold">
                            No critical smart alerts active for this period.
                        </div>
                    @endforelse

                    @foreach($activeFindings as $find)
                        <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 space-y-1">
                            <div class="font-bold text-brand-primary">Clinical Finding</div>
                            <p class="text-slate-600 dark:text-slate-300">{{ $find }}</p>
                        </div>
                    @endforeach
                </div>

                <!-- Directives Tab -->
                <div x-show="briefingTab === 'directives'" class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    @foreach($deptSummaries as $summary)
                        <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 space-y-2">
                            <div class="flex items-center justify-between">
                                <strong class="text-slate-900 dark:text-white">{{ $summary['name'] }}</strong>
                                <span class="hc-badge hc-badge-brand">{{ $summary['status_badge'] }}</span>
                            </div>
                            <ul class="space-y-1 text-slate-600 dark:text-slate-300">
                                @foreach($summary['bullet_points'] ?? [] as $bullet)
                                    <li>&bull; {{ $bullet }}</li>
                                @endforeach
                            </ul>
                            <div class="pt-1.5 border-t border-slate-200 dark:border-slate-700 text-[11px] text-brand-primary font-semibold">
                                {{ $summary['action_recommendation'] ?? '' }}
                            </div>
                        </div>
                    @endforeach
                </div>

                <!-- Memo Tab -->
                <div x-show="briefingTab === 'memo'" class="p-4 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 space-y-3">
                    <p class="text-sm text-slate-700 dark:text-slate-200 leading-relaxed">
                        {{ $officialInsight->executive_summary ?? ($dynamicExecutiveSummary['executive_summary'] ?? 'Clinical operations across the departments showed steady throughput.') }}
                    </p>
                    @if(!empty($activeFindings))
                        <ul class="list-disc list-inside space-y-1 text-slate-600 dark:text-slate-300">
                            @foreach($activeFindings as $f)
                                <li>{{ $f }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Hidden Plain Text Source for Clipboard Copy -->
    <div id="leadershipBriefExportText" class="hidden">
*{{ $officialInsight->title ?? ($dynamicExecutiveSummary['title'] ?? 'Hospital Performance & Clinical Operations Summary') }}*
Period: {{ $startDate }} to {{ $endDate }}

{{ $officialInsight->executive_summary ?? ($dynamicExecutiveSummary['executive_summary'] ?? '') }}

KEY OPERATIONAL KPIS:
- Pharmacy Fill Rate: {{ $metrics['pharmacy']['prescription_fill_rate'] }}% ({{ number_format($metrics['pharmacy']['total_served_rx']) }} prescriptions served)
- Inpatient Bed Occupancy: {{ $metrics['inpatient']['bed_occupancy_rate'] }}% across {{ $metrics['inpatient']['active_beds'] }} beds (ALOS: {{ $metrics['inpatient']['average_length_of_stay'] }}d)
- Emergency Admission Yield: {{ $metrics['emergency']['conversion_rate_percent'] }}% ({{ number_format($metrics['emergency']['admitted_to_ipd']) }} IPD transfers / {{ number_format($metrics['emergency']['total_er_cases']) }} cases)
- Laboratory Diagnostic Intensity: {{ $metrics['laboratory']['tests_per_patient_ratio'] }}x ({{ number_format($metrics['laboratory']['total_tests']) }} tests conducted)
- Outpatient Doctor Capture: {{ $metrics['reception']['doctor_capture_rate'] }}%

KEY CLINICAL FINDINGS:
@foreach($activeFindings as $f)
- {{ $f }}
@endforeach

AUDIT CHECKS:
- 4-Point Cross-Departmental Audit: {{ $auditResult['passed_count'] ?? 0 }}/{{ $auditResult['total_checks'] ?? 4 }} Checks Verified
    </div>

</div>
@endif

<!-- Interactive Chart.js Initializer -->
@push('scripts')
<script>
// Chart visibility state controller (with localStorage persistence)
window.dashboardChartVisibility = function() {
    let saved = null;
    try {
        const stored = localStorage.getItem('kaafi_dashboard_charts');
        if (stored) {
            saved = JSON.parse(stored);
        }
    } catch (e) {
        console.warn('Error reading chart preferences', e);
    }
    const defaultState = { volume: true, quality: true, lab: true };
    const initial = Object.assign({}, defaultState, saved || {});

    return {
        visibleCharts: initial,
        openChartMenu: false,
        toggleChart(chartKey) {
            this.visibleCharts[chartKey] = !this.visibleCharts[chartKey];
            this.save();
            this.$nextTick(() => {
                window.dispatchEvent(new Event('resize'));
                if (window.lucide && typeof window.lucide.createIcons === 'function') {
                    window.lucide.createIcons();
                }
            });
        },
        showAllCharts() {
            this.visibleCharts = { volume: true, quality: true, lab: true };
            this.save();
            this.$nextTick(() => {
                window.dispatchEvent(new Event('resize'));
                if (window.lucide && typeof window.lucide.createIcons === 'function') {
                    window.lucide.createIcons();
                }
            });
        },
        hideAllCharts() {
            this.visibleCharts = { volume: false, quality: false, lab: false };
            this.save();
        },
        save() {
            try {
                localStorage.setItem('kaafi_dashboard_charts', JSON.stringify(this.visibleCharts));
            } catch (e) {
                console.warn('Error saving chart preferences', e);
            }
        },
        get visibleCount() {
            return Object.values(this.visibleCharts).filter(Boolean).length;
        }
    };
};

document.addEventListener('DOMContentLoaded', () => {
    if (typeof Chart === 'undefined') return;

    const isDarkMode = document.documentElement.classList.contains('dark');
    const textColor = isDarkMode ? '#94A3B8' : '#64748B';
    const gridColor = isDarkMode ? 'rgba(51, 65, 85, 0.4)' : 'rgba(226, 232, 240, 0.8)';

    const weeklyTrendData = @json($weeklyTrend);

    // ─── A. Department-Specific Weekly Chart (For Restricted Staff) ───
    const ctxDept = document.getElementById('departmentWeeklyChart');
    if (ctxDept) {
        const dept = '{{ $userDepartmentSlug ?? "pharmacy" }}';
        let datasets = [];

        if (dept === 'pharmacy') {
            datasets = [
                {
                    label: 'Prescriptions Served',
                    data: weeklyTrendData.served_rx || [],
                    borderColor: '#10B981',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    fill: true,
                    tension: 0.35,
                    borderWidth: 2.5,
                    pointRadius: 4,
                    pointBackgroundColor: '#10B981',
                    yAxisID: 'y'
                },
                {
                    label: 'Fill Rate (%)',
                    data: weeklyTrendData.rx_fill_rate,
                    borderColor: '#124E78',
                    backgroundColor: 'transparent',
                    borderDash: [4, 4],
                    tension: 0.35,
                    borderWidth: 2,
                    pointRadius: 3,
                    pointBackgroundColor: '#124E78',
                    yAxisID: 'y1'
                }
            ];
        } else if (dept === 'emergency') {
            datasets = [
                {
                    label: 'Emergency Cases',
                    data: weeklyTrendData.er_cases,
                    borderColor: '#F59E0B',
                    backgroundColor: 'rgba(245, 158, 11, 0.1)',
                    fill: true,
                    tension: 0.35,
                    borderWidth: 2.5,
                    pointRadius: 4,
                    pointBackgroundColor: '#F59E0B',
                    yAxisID: 'y'
                },
                {
                    label: 'Admissions to IPD',
                    data: weeklyTrendData.ipd_admissions,
                    borderColor: '#06B6D4',
                    backgroundColor: 'transparent',
                    tension: 0.35,
                    borderWidth: 2,
                    pointRadius: 3,
                    pointBackgroundColor: '#06B6D4',
                    yAxisID: 'y'
                }
            ];
        } else if (dept === 'inpatient') {
            datasets = [
                {
                    label: 'Bed Occupancy (BOR %)',
                    data: weeklyTrendData.bor,
                    borderColor: '#06B6D4',
                    backgroundColor: 'rgba(6, 182, 212, 0.1)',
                    fill: true,
                    tension: 0.35,
                    borderWidth: 2.5,
                    pointRadius: 4,
                    pointBackgroundColor: '#06B6D4',
                    yAxisID: 'y'
                },
                {
                    label: 'Admissions Today',
                    data: weeklyTrendData.ipd_admissions,
                    borderColor: '#124E78',
                    backgroundColor: 'transparent',
                    tension: 0.35,
                    borderWidth: 2,
                    pointRadius: 3,
                    pointBackgroundColor: '#124E78',
                    yAxisID: 'y1'
                }
            ];
        } else if (dept === 'laboratory') {
            datasets = [
                {
                    label: 'Total Tests Conducted',
                    data: weeklyTrendData.lab_tests || [],
                    borderColor: '#A855F7',
                    backgroundColor: 'rgba(168, 85, 247, 0.1)',
                    fill: true,
                    tension: 0.35,
                    borderWidth: 2.5,
                    pointRadius: 4,
                    pointBackgroundColor: '#A855F7',
                    yAxisID: 'y'
                }
            ];
        } else {
            // Reception
            datasets = [
                {
                    label: 'Reception Registered Patients',
                    data: weeklyTrendData.reception_footfall || weeklyTrendData.footfall,
                    borderColor: '#124E78',
                    backgroundColor: 'rgba(18, 78, 120, 0.1)',
                    fill: true,
                    tension: 0.35,
                    borderWidth: 2.5,
                    pointRadius: 4,
                    pointBackgroundColor: '#124E78',
                    yAxisID: 'y'
                },
                {
                    label: 'Doctor Consultations',
                    data: weeklyTrendData.consultations || [],
                    borderColor: '#10B981',
                    backgroundColor: 'transparent',
                    tension: 0.35,
                    borderWidth: 2,
                    pointRadius: 3,
                    pointBackgroundColor: '#10B981',
                    yAxisID: 'y'
                }
            ];
        }

        const scalesConfig = {
            x: {
                grid: { color: gridColor },
                ticks: { color: textColor, font: { size: 10 } }
            },
            y: {
                grid: { color: gridColor },
                ticks: { color: textColor, font: { size: 10 } },
                position: 'left'
            }
        };

        if (datasets.some(d => d.yAxisID === 'y1')) {
            scalesConfig.y1 = {
                grid: { drawOnChartArea: false },
                ticks: { color: textColor, font: { size: 10 } },
                position: 'right'
            };
        }

        new Chart(ctxDept, {
            type: 'line',
            data: {
                labels: weeklyTrendData.labels,
                datasets: datasets
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                        labels: { color: textColor, font: { size: 11, weight: 'bold' } }
                    }
                },
                scales: scalesConfig
            }
        });
    }

    // ─── B. Executive Charts (For Admin & Analytics Officers) ───
    const ctxVolume = document.getElementById('weeklyVolumeChart');
    if (ctxVolume) {
        new Chart(ctxVolume, {
            type: 'line',
            data: {
                labels: weeklyTrendData.labels,
                datasets: [
                    {
                        label: 'Total Service Footfall (Reception + Pharmacy POS)',
                        data: weeklyTrendData.footfall,
                        borderColor: '#124E78',
                        backgroundColor: 'rgba(18, 78, 120, 0.1)',
                        fill: true,
                        tension: 0.35,
                        borderWidth: 2.5,
                        pointRadius: 4,
                        pointBackgroundColor: '#124E78',
                        yAxisID: 'y'
                    },
                    {
                        label: 'Emergency Cases',
                        data: weeklyTrendData.er_cases,
                        borderColor: '#F59E0B',
                        backgroundColor: 'transparent',
                        borderDash: [4, 4],
                        tension: 0.35,
                        borderWidth: 2,
                        pointRadius: 3,
                        pointBackgroundColor: '#F59E0B',
                        yAxisID: 'y'
                    },
                    {
                        label: 'IPD Admissions',
                        data: weeklyTrendData.ipd_admissions,
                        borderColor: '#06B6D4',
                        backgroundColor: 'rgba(6, 182, 212, 0.08)',
                        tension: 0.35,
                        borderWidth: 2.5,
                        pointRadius: 4,
                        pointBackgroundColor: '#06B6D4',
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                        labels: { color: textColor, font: { size: 11, weight: 'bold' } }
                    }
                },
                scales: {
                    x: {
                        grid: { color: gridColor },
                        ticks: { color: textColor, font: { size: 10 } }
                    },
                    y: {
                        position: 'left',
                        min: 0,
                        suggestedMax: 20,
                        grid: { color: gridColor },
                        ticks: { color: textColor, font: { size: 10 }, precision: 0 },
                        title: { display: true, text: 'Footfall / ER Cases', color: textColor, font: { size: 10, weight: 'bold' } }
                    },
                    y1: {
                        position: 'right',
                        min: 0,
                        suggestedMax: 10,
                        grid: { drawOnChartArea: false },
                        ticks: { color: textColor, font: { size: 10 }, precision: 0 },
                        title: { display: true, text: 'IPD Admissions', color: textColor, font: { size: 10, weight: 'bold' } }
                    }
                }
            }
        });
    }

    const ctxQuality = document.getElementById('qualityTrendsChart');
    if (ctxQuality) {
        new Chart(ctxQuality, {
            type: 'line',
            data: {
                labels: weeklyTrendData.labels,
                datasets: [
                    {
                        label: 'Rx Fill Rate (%)',
                        data: weeklyTrendData.rx_fill_rate,
                        borderColor: '#10B981',
                        backgroundColor: 'rgba(16, 185, 129, 0.08)',
                        fill: true,
                        tension: 0.35,
                        borderWidth: 2.5,
                        pointRadius: 4,
                        pointBackgroundColor: '#10B981',
                    },
                    {
                        label: 'Bed Occupancy (BOR %)',
                        data: weeklyTrendData.bor,
                        borderColor: '#06B6D4',
                        backgroundColor: 'transparent',
                        tension: 0.35,
                        borderWidth: 2.5,
                        pointRadius: 4,
                        pointBackgroundColor: '#06B6D4',
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                        labels: { color: textColor, font: { size: 11, weight: 'bold' } }
                    }
                },
                scales: {
                    x: {
                        grid: { color: gridColor },
                        ticks: { color: textColor, font: { size: 10 } }
                    },
                    y: {
                        min: 0,
                        max: 100,
                        grid: { color: gridColor },
                        ticks: {
                            color: textColor,
                            font: { size: 10 },
                            stepSize: 20,
                            callback: (val) => val + '%'
                        }
                    }
                }
            }
        });
    }

    // ─── C. Universal Live Lab Tests Clinical Diagnostic Chart Script ───
    const initialLabTimeline = @json($labTestTimeline ?? []);
    const initialCatalog = @json($labCatalog ?? []);
    const initialLabTypes = @json($labTypesMeta ?? []);

    // Keep the Chart.js instance outside Alpine's reactivity to avoid proxy recursion
    let liveLabChartInstance = null;

    window.labDiagnosticTimelineComponent = function() {
        return {
            period: initialLabTimeline.period || '1m',
            metric: initialLabTimeline.metric || 'total',
            selectedTests: (Array.isArray(initialLabTimeline.tests) && initialLabTimeline.tests.length > 0)
                ? initialLabTimeline.tests
                : (Array.isArray(initialCatalog) ? initialCatalog.map(t => t.test_name) : []),
            selectedLabType: 'all',
            catalog: initialCatalog,
            labTypes: initialLabTypes,
            testSearchQuery: '',
            showTestPicker: false,
            loading: false,
            hoveredValue: null,
            hoveredLabel: null,
            currentAbortController: null,
            ticker: initialLabTimeline.ticker || {},
            summaryList: (initialLabTimeline.timeline && initialLabTimeline.timeline.summary) ? initialLabTimeline.timeline.summary : [],
            colorPalette: [
                '#16A34A', '#2563EB', '#8B5CF6', '#F59E0B', '#DC2626',
                '#06B6D4', '#EC4899', '#14B8A6', '#F97316', '#6366F1'
            ],

            get isAllSelected() {
                return this.catalog.length > 0 && this.selectedTests.length >= this.catalog.length;
            },

            get dropdownButtonText() {
                if (this.selectedTests.length === 0) return 'Select Clinical Tests...';
                if (this.isAllSelected) return 'All Tests (' + this.catalog.length + ' Selected)';
                if (this.selectedTests.length === 1) return this.selectedTests[0] + ' (1 Test)';
                if (this.selectedTests.length <= 2) return this.selectedTests.join(', ');
                return this.selectedTests[0] + ', ' + this.selectedTests[1] + ' (+' + (this.selectedTests.length - 2) + ' more)';
            },

            toggleSelectAll() {
                if (this.isAllSelected) {
                    this.selectedTests = [];
                    this.metric = 'total';
                } else {
                    this.selectedTests = this.catalog.map(t => t.test_name);
                    this.metric = 'total';
                }
                this.fetchData();
            },

            get filteredCatalog() {
                let list = Array.isArray(this.catalog) ? this.catalog : Object.values(this.catalog || {});
                if (this.selectedLabType !== 'all') {
                    list = list.filter(t => t.lab_type === this.selectedLabType);
                }
                if (this.testSearchQuery && this.testSearchQuery.trim()) {
                    const q = this.testSearchQuery.toLowerCase();
                    list = list.filter(t => 
                        (t.test_name && t.test_name.toLowerCase().includes(q)) || 
                        (t.lab_type_name && t.lab_type_name.toLowerCase().includes(q))
                    );
                }
                return list;
            },

            getTestColor(testName) {
                const idx = this.selectedTests.indexOf(testName);
                if (idx >= 0) {
                    return this.colorPalette[idx % this.colorPalette.length];
                }
                let hash = 0;
                for (let i = 0; i < testName.length; i++) {
                    hash = testName.charCodeAt(i) + ((hash << 5) - hash);
                }
                const c = Math.abs(hash) % this.colorPalette.length;
                return this.colorPalette[c];
            },

            renderChart(labels, rawDatasets) {
                const canvas = document.getElementById('liveLabDiagnosticChart');
                if (!canvas) return;

                if (liveLabChartInstance) {
                    try {
                        liveLabChartInstance.destroy();
                    } catch (e) {
                        console.warn('Error destroying old chart instance:', e);
                    }
                    liveLabChartInstance = null;
                }

                const isDark = document.documentElement.classList.contains('dark');
                const gridColor = isDark ? 'rgba(255, 255, 255, 0.05)' : 'rgba(0, 0, 0, 0.04)';
                const textColor = isDark ? '#94A3B8' : '#64748B';

                const ctx = canvas.getContext('2d');
                const datasets = this.formatDatasets(rawDatasets, ctx);
                const self = this;
                const baselineVal = this.ticker.baseline_value || this.ticker.average_volume || 0;

                // Google Finance style baseline dotted line plugin
                const baselinePlugin = {
                    id: 'googleFinanceBaselinePlugin',
                    afterDraw(chart) {
                        if (!baselineVal || self.metric !== 'total') return;
                        const yScale = chart.scales.y;
                        const xScale = chart.scales.x;
                        if (!yScale || !xScale) return;

                        const yPos = yScale.getPixelForValue(baselineVal);
                        if (yPos < yScale.top || yPos > yScale.bottom) return;

                        const c = chart.ctx;
                        c.save();
                        c.beginPath();
                        c.setLineDash([3, 4]);
                        c.strokeStyle = isDark ? '#475569' : '#94A3B8';
                        c.lineWidth = 1.2;
                        c.moveTo(xScale.left, yPos);
                        c.lineTo(xScale.right, yPos);
                        c.stroke();

                        // Right-aligned Google Finance baseline label e.g. "Previous close 281.74"
                        c.setLineDash([]);
                        c.fillStyle = isDark ? '#94A3B8' : '#64748B';
                        c.font = '10px JetBrains Mono, monospace';
                        c.textAlign = 'right';
                        c.fillText(`Baseline ${Number(baselineVal).toLocaleString()}`, xScale.right - 6, yPos - 5);
                        c.restore();
                    }
                };

                liveLabChartInstance = new Chart(canvas, {
                    type: 'line',
                    data: {
                        labels: labels || [],
                        datasets: datasets
                    },
                    plugins: [baselinePlugin],
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: {
                            duration: 250,
                            easing: 'easeOutQuart'
                        },
                        interaction: {
                            mode: 'index',
                            intersect: false
                        },
                        onHover: (event, activeElements) => {
                            if (activeElements && activeElements.length > 0) {
                                const el = activeElements[0];
                                const ds = liveLabChartInstance.data.datasets[el.datasetIndex];
                                self.hoveredValue = ds.data[el.index];
                                self.hoveredLabel = liveLabChartInstance.data.labels[el.index];
                            } else {
                                self.hoveredValue = null;
                                self.hoveredLabel = null;
                            }
                        },
                        plugins: {
                            legend: {
                                display: this.metric === 'multi',
                                position: 'top',
                                labels: {
                                    color: textColor,
                                    font: { size: 11, weight: 'bold' },
                                    usePointStyle: true,
                                    boxWidth: 8
                                }
                            },
                            tooltip: {
                                backgroundColor: isDark ? 'rgba(15, 23, 42, 0.95)' : 'rgba(255, 255, 255, 0.98)',
                                titleColor: isDark ? '#F8FAFC' : '#0F172A',
                                bodyColor: isDark ? '#CBD5E1' : '#1E293B',
                                borderColor: isDark ? 'rgba(255, 255, 255, 0.15)' : 'rgba(0, 0, 0, 0.12)',
                                borderWidth: 1,
                                padding: { top: 6, bottom: 6, left: 10, right: 10 },
                                cornerRadius: 8,
                                displayColors: this.metric === 'multi',
                                callbacks: {
                                    title: (items) => items[0]?.label || '',
                                    label: (context) => `${context.dataset.label}: ${Number(context.raw || 0).toLocaleString()} tests`
                                }
                            }
                        },
                        scales: {
                            x: {
                                grid: { color: gridColor },
                                ticks: { color: textColor, font: { size: 10 } }
                            },
                            y: {
                                position: 'left',
                                min: 0,
                                suggestedMax: 10,
                                grid: { color: gridColor },
                                ticks: {
                                    color: textColor,
                                    font: { size: 10 },
                                    precision: 0,
                                    callback: (v) => Number(v).toLocaleString()
                                }
                            }
                        }
                    }
                });
            },

            initChart() {
                this.$nextTick(() => {
                    this.renderChart(
                        (initialLabTimeline.timeline && initialLabTimeline.timeline.labels) ? initialLabTimeline.timeline.labels : [],
                        (initialLabTimeline.timeline && initialLabTimeline.timeline.datasets) ? initialLabTimeline.timeline.datasets : []
                    );
                });
            },

            formatDatasets(rawDatasets, ctx) {
                return (rawDatasets || []).map((ds, idx) => {
                    const isUp = this.ticker.change_direction !== 'down';
                    const defaultColor = isUp ? '#16A34A' : '#DC2626';
                    const color = ds.borderColor || ds.color || (this.metric === 'total' ? defaultColor : this.colorPalette[idx % this.colorPalette.length]);
                    let bg = 'transparent';

                    if (this.metric === 'total' && ctx && ctx.canvas && ctx.canvas.height > 0) {
                        try {
                            const gradient = ctx.createLinearGradient(0, 0, 0, ctx.canvas.height || 320);
                            gradient.addColorStop(0, isUp ? 'rgba(22, 163, 74, 0.18)' : 'rgba(220, 38, 38, 0.18)');
                            gradient.addColorStop(1, isUp ? 'rgba(22, 163, 74, 0.00)' : 'rgba(220, 38, 38, 0.00)');
                            bg = gradient;
                        } catch (e) {
                            bg = 'rgba(22, 163, 74, 0.05)';
                        }
                    }

                    return {
                        label: ds.label,
                        data: ds.data,
                        borderColor: color,
                        backgroundColor: bg,
                        fill: this.metric === 'total',
                        tension: 0.18,
                        borderWidth: 2,
                        pointRadius: this.metric === 'total' ? 0 : 2,
                        pointHoverRadius: 6,
                        pointHoverBackgroundColor: color,
                        pointHoverBorderColor: '#FFFFFF',
                        pointHoverBorderWidth: 2
                    };
                });
            },

            setPeriod(p) {
                this.period = p;
                this.fetchData();
            },

            setMetric(m) {
                this.metric = m;
                if (m === 'multi' && this.selectedTests.length === 0) {
                    this.selectedTests = ['CBC', 'GLUCOSE (RBS)', 'URINE ANALYSIS'];
                }
                this.fetchData();
            },

            onLabTypeChange() {
                if (this.selectedLabType === 'all') {
                    this.selectedTests = this.catalog.map(t => t.test_name);
                } else {
                    this.selectedTests = this.catalog
                        .filter(t => t.lab_type === this.selectedLabType)
                        .map(t => t.test_name);
                }
                this.fetchData();
            },

            selectOnlyTest(tName) {
                this.selectedTests = [tName];
                this.metric = 'multi';
                this.fetchData();
            },

            toggleTest(tName) {
                if (this.isAllSelected) {
                    // When all tests are auto-selected in cumulative mode, clicking one test selects it specifically
                    this.selectedTests = [tName];
                    this.metric = 'multi';
                    this.fetchData();
                    return;
                }
                const idx = this.selectedTests.indexOf(tName);
                if (idx >= 0) {
                    this.selectedTests.splice(idx, 1);
                } else {
                    this.selectedTests.push(tName);
                }
                if (this.selectedTests.length === 0) {
                    this.metric = 'total';
                } else if (this.metric !== 'multi') {
                    this.metric = 'multi';
                }
                this.fetchData();
            },

            removeTest(tName) {
                const idx = this.selectedTests.indexOf(tName);
                if (idx >= 0) {
                    this.selectedTests.splice(idx, 1);
                    if (this.selectedTests.length === 0) {
                        this.selectedTests = this.catalog.map(t => t.test_name);
                        this.metric = 'total';
                    }
                    this.fetchData();
                }
            },

            clearAllTests() {
                this.selectedTests = [];
                this.metric = 'total';
                this.fetchData();
            },

            quickPreset(preset) {
                if (preset === 'all') {
                    this.selectedLabType = 'all';
                    this.selectedTests = this.catalog.map(t => t.test_name);
                    this.metric = 'total';
                    this.fetchData();
                    return;
                }
                if (preset === 'top5') {
                    this.selectedTests = ['CBC', 'GLUCOSE (RBS)', 'URINE ANALYSIS', 'TYPHOID IGM/IGG', 'TSH'];
                } else if (preset === 'haematology') {
                    this.selectedTests = ['CBC', 'ESR', 'HB', 'BLOOD FILM FOR MALARIA', 'BLOOD GROUPING'];
                } else if (preset === 'biochemistry') {
                    this.selectedTests = ['GLUCOSE (RBS)', 'CREATININE', 'GPT', 'GOT', 'UREA'];
                } else if (preset === 'serology') {
                    this.selectedTests = ['TYPHOID IGM/IGG', 'BRUCELLA ABORTUS', 'HBSAG', 'HCV', 'HIV'];
                } else if (preset === 'hormones') {
                    this.selectedTests = ['TSH', 'T4', 'T3', 'PROLACTIN', 'FSH'];
                }
                this.metric = 'multi';
                this.fetchData();
            },

            async fetchData() {
                if (this.currentAbortController) {
                    this.currentAbortController.abort();
                }
                this.currentAbortController = new AbortController();

                this.loading = true;
                const testParam = this.isAllSelected 
                    ? 'ALL' 
                    : (this.selectedTests.length > 0 ? this.selectedTests.join(',') : 'ALL');

                const params = new URLSearchParams({
                    period: this.period,
                    metric: this.metric,
                    tests: testParam
                });
                if (this.selectedLabType !== 'all') {
                    params.append('lab_type', this.selectedLabType);
                }

                try {
                    const res = await fetch(`{{ route('analytics.lab-tests.chart') }}?${params.toString()}`, {
                        signal: this.currentAbortController.signal,
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const data = await res.json();

                    this.ticker = data.ticker || {};
                    this.summaryList = (data.timeline && data.timeline.summary) ? data.timeline.summary : [];

                    this.$nextTick(() => {
                        this.renderChart(data.timeline?.labels || [], data.timeline?.datasets || []);
                    });
                } catch (err) {
                    if (err.name !== 'AbortError') {
                        console.error('Error fetching live lab chart data:', err);
                    }
                } finally {
                    this.loading = false;
                    this.$nextTick(() => {
                        if (window.lucide && typeof window.lucide.createIcons === 'function') {
                            window.lucide.createIcons();
                        }
                    });
                }
            }
        };
    };
    // Also provide alias for backwards compatibility
    window.labStockMarketChartComponent = window.labDiagnosticTimelineComponent;
});
</script>

<!-- Fast Water-Blurred Card Expansion Modal (No Page Reload) -->
<div x-data="{
        expandedOpen: false,
        cardTitle: '',
        cardValue: '',
        cardBadge: '',
        cardLines: [],
        cardActionUrl: '',
        cardActionLabel: '',
        init() {
            window.addEventListener('dashboard-card-expand', (ev) => {
                const rawTarget = ev.detail?.target;
                const container = ev.detail?.container;
                if (!rawTarget || !container) return;
                if (rawTarget.closest('a, button, input, select')) return;

                const card = rawTarget.closest('.dashboard-kpi-grid > div, .water-card');
                if (!card || !container.contains(card)) return;

                const customTitle = card.dataset.cardTitle || '';
                const customBadge = card.dataset.cardBadge || '';
                const extraDetail = card.dataset.extraDetail || '';
                this.cardActionUrl = card.dataset.actionUrl || '';
                this.cardActionLabel = card.dataset.actionLabel || 'Open';

                const titleEl = card.querySelector('span.uppercase, h3, h4, .text-xs.font-bold');
                const valEl = card.querySelector('.text-2xl, .text-3xl, .text-lg');
                const badgeEl = card.querySelector('.rounded-full, .hc-badge');

                this.cardTitle = customTitle || (titleEl ? titleEl.innerText.trim() : 'KPI Details');
                this.cardValue = valEl ? valEl.innerText.trim() : '';
                this.cardBadge = customBadge || ((badgeEl && !badgeEl.contains(titleEl)) ? badgeEl.innerText.trim() : '');

                const seen = new Set([this.cardTitle, this.cardValue, this.cardBadge].filter(Boolean));
                const extracted = [];
                if (extraDetail) {
                    extracted.push(extraDetail);
                    seen.add(extraDetail);
                }
                card.querySelectorAll('div, p, span, strong, td').forEach((el) => {
                    if (el.children.length > 1) return;
                    const txt = (el.innerText || '').trim().replace(/\s+/g, ' ');
                    if (txt && txt.length > 1 && !seen.has(txt)) {
                        seen.add(txt);
                        extracted.push(txt);
                    }
                });
                this.cardLines = extracted;
                this.expandedOpen = true;
                this.$nextTick(() => window.lucide?.createIcons());
            });
        }
     }"
     @keydown.escape.window="expandedOpen = false"
     x-show="expandedOpen"
     x-cloak
     x-transition:enter="transition ease-out duration-150"
     x-transition:enter-start="opacity-0"
     x-transition:enter-end="opacity-100"
     x-transition:leave="transition ease-in duration-100"
     x-transition:leave-start="opacity-100"
     x-transition:leave-end="opacity-0"
     @click.self="expandedOpen = false"
     class="fixed inset-0 z-50 flex items-center justify-center p-4 water-modal-backdrop">

    <div x-show="expandedOpen"
         x-transition:enter="transition ease-out duration-150"
         x-transition:enter-start="opacity-0 scale-95 translate-y-2"
         x-transition:enter-end="opacity-100 scale-100 translate-y-0"
         x-transition:leave="transition ease-in duration-100"
         x-transition:leave-start="opacity-100 scale-100"
         x-transition:leave-end="opacity-0 scale-95"
         class="relative w-full max-w-lg rounded-3xl border border-sky-300/40 dark:border-sky-500/30 bg-white/95 dark:bg-slate-900/95 shadow-2xl p-6 space-y-4 overflow-hidden">

        <div class="flex items-start justify-between gap-3 border-b border-slate-200/80 dark:border-slate-800 pb-3">
            <div class="space-y-1">
                <span class="inline-flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider px-2.5 py-0.5 rounded-full bg-sky-500/15 text-sky-700 dark:text-sky-300">
                    <i data-lucide="waves" class="w-3 h-3"></i>
                    <span>Expanded Metric Card</span>
                </span>
                <h3 class="text-base font-black text-slate-900 dark:text-white leading-snug" x-text="cardTitle"></h3>
            </div>
            <button type="button" @click="expandedOpen = false"
                    class="p-1.5 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500 hover:text-slate-900 dark:hover:text-white cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <div class="flex flex-wrap items-baseline justify-between gap-3 py-1">
            <div class="text-4xl font-black font-mono text-slate-900 dark:text-white tracking-tight" x-text="cardValue"></div>
            <span x-show="cardBadge" class="px-3 py-1 rounded-full text-xs font-bold bg-sky-500/15 text-sky-700 dark:text-sky-300 font-mono" x-text="cardBadge"></span>
        </div>

        <div class="space-y-2 pt-2 border-t border-slate-100 dark:border-slate-800 max-h-64 overflow-y-auto">
            <template x-for="(line, idx) in cardLines" :key="'cl-'+idx">
                <div class="px-3 py-2 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200/60 dark:border-slate-700/60 text-xs text-slate-700 dark:text-slate-200 leading-relaxed" x-text="line"></div>
            </template>
        </div>

        <div class="flex justify-end gap-2 pt-1">
            <template x-if="cardActionUrl">
                <a :href="cardActionUrl"
                   class="px-4 py-1.5 rounded-xl text-xs font-bold bg-brand-primary text-white hover:opacity-90 transition cursor-pointer"
                   x-text="cardActionLabel || 'Open'"></a>
            </template>
            <button type="button" @click="expandedOpen = false"
                    class="px-4 py-1.5 rounded-xl text-xs font-bold bg-slate-900 text-white dark:bg-white dark:text-slate-900 cursor-pointer">
                Close
            </button>
        </div>
    </div>
</div>
@endpush
@endsection
