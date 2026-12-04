@props([
    'departmentSlug',
    'formCode',
    'icon' => 'file-text',
    'accentClass' => 'bg-[var(--color-primary)]',
    'title',
    'leadName',
    'teamNames' => '',
    'mode' => 'create',
    'enableModeB' => false,
    'shiftOptions' => [],
    'autoShift' => null,
    'report' => null,
])

<div class="no-print rounded-2xl border border-[var(--hc-border)] bg-[var(--hc-surface)] px-4 py-3 shadow-xs space-y-2.5">
    {{-- Row 1: Minimalist Identity + Quiet Autosave + Primary Actions --}}
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div class="flex items-center gap-2.5 min-w-0">
            <div class="w-7 h-7 rounded-lg {{ $accentClass }} text-white flex items-center justify-center shrink-0">
                <i data-lucide="{{ $icon }}" class="w-3.5 h-3.5"></i>
            </div>
            <div class="flex items-center gap-2 min-w-0 flex-wrap">
                <h1 class="text-sm font-bold text-[var(--hc-text)] tracking-tight truncate">{{ $title }}</h1>
                <span class="text-[11px] font-mono font-semibold text-[var(--hc-text-muted)] px-1.5 py-0.5 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] shrink-0">
                    {{ $formCode }}
                </span>
                @if($mode === 'edit')
                    @php
                        $statusBadgeText = match ($report?->status ?? 'draft') {
                            'approved' => 'Approved',
                            'submitted' => 'Submitted',
                            'returned' => 'Returned',
                            default => 'Saved Draft',
                        };
                    @endphp
                    <span class="text-[11px] font-semibold text-[var(--color-primary)] shrink-0">
                        &bull; {{ $statusBadgeText }}
                    </span>
                    @if(($report?->status ?? null) === 'approved' && !(auth()->check() && (auth()->user()->isAdmin() || auth()->user()->isAnalyticsOfficer())))
                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-400/40 shrink-0">
                            Admin Must Approve Update
                        </span>
                    @endif
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            {{-- Subtle Autosave Indicator --}}
            <div class="flex items-center gap-1.5 text-[11px] text-[var(--hc-text-muted)] pr-1"
                 title="Autosave is always on and syncs directly to the database">
                <template x-if="autosaveStatus === 'saving'">
                    <span class="flex items-center gap-1 text-[var(--hc-warning)] font-mono">
                        <i data-lucide="loader-2" class="w-3 h-3 animate-spin"></i>
                        <span>Saving...</span>
                    </span>
                </template>
                <template x-if="autosaveStatus === 'saved'">
                    <span class="flex items-center gap-1 text-[var(--hc-success)] font-medium">
                        <i data-lucide="cloud-check" class="w-3.5 h-3.5"></i>
                        <span x-text="'Autosaved ' + (lastAutosavedAt || '')"></span>
                    </span>
                </template>
                <template x-if="autosaveStatus === 'local'">
                    <span class="flex items-center gap-1 text-amber-600 dark:text-amber-400 font-medium">
                        <i data-lucide="hard-drive" class="w-3 h-3"></i>
                        <span>Local Draft</span>
                    </span>
                </template>
                <template x-if="autosaveStatus === 'idle'">
                    <span class="flex items-center gap-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-[var(--hc-success)]"></span>
                        <span class="hidden sm:inline">Autosave: Always On</span>
                    </span>
                </template>
            </div>

            {{-- Optional Mode B Switcher (Hidden unless enabled per department in Admin Settings) --}}
            @if($enableModeB)
                <div class="flex items-center bg-[var(--hc-surface-alt)] p-0.5 rounded-lg border border-[var(--hc-border)] text-[11px] font-semibold">
                    <button type="button" @click="viewMode = 'paper'"
                            :style="viewMode === 'paper' ? 'background: var(--color-primary); color: #FFFFFF;' : 'color: var(--hc-text-muted);'"
                            class="px-2 py-0.5 rounded-md transition flex items-center gap-1 cursor-pointer">
                        <i data-lucide="file-text" class="w-3 h-3"></i>
                        <span>Mode A: Paper-Replica</span>
                    </button>
                    <button type="button" @click="viewMode = 'guided'"
                            :style="viewMode === 'guided' ? 'background: var(--color-primary); color: #FFFFFF;' : 'color: var(--hc-text-muted);'"
                            class="px-2 py-0.5 rounded-md transition flex items-center gap-1 cursor-pointer">
                        <i data-lucide="layout-list" class="w-3 h-3"></i>
                        <span>Mode B: Guided Form</span>
                    </button>
                </div>
            @endif

            {{-- Primary Actions --}}
            <div class="flex items-center gap-1.5">
                @include('reports.forms.partials.shift-readiness', ['departmentSlug' => $departmentSlug])
                <button type="button" @click="openA4Preview = true"
                        class="btn btn-secondary btn-xs py-1 px-2.5 text-xs font-semibold"
                        title="Preview A4 report layout without saving">
                    <i data-lucide="eye" class="w-3.5 h-3.5"></i>
                    <span>Preview</span>
                </button>
                @if(($mode ?? 'create') !== 'edit' || ($report?->status ?? 'draft') === 'draft' || ($report?->status ?? 'draft') === 'returned')
                    <button type="button" @click="saveDraft()"
                            class="btn btn-secondary btn-xs py-1 px-2.5 text-xs font-semibold"
                            title="Save draft to server now and stay on this page">
                        <i data-lucide="save" class="w-3.5 h-3.5"></i>
                        <span class="hidden sm:inline">Save Draft</span>
                    </button>
                @endif
                @php
                    $isEditModeBar = ($mode ?? 'create') === 'edit';
                    $isApprovedBar = ($report?->status ?? null) === 'approved';
                    $isApproverBar = auth()->check() && (auth()->user()->isAdmin() || auth()->user()->isAnalyticsOfficer());
                    $primaryActionText = $isEditModeBar
                        ? ($isApprovedBar && ! $isApproverBar ? 'Submit Update (Approval)' : 'Update')
                        : 'Submit Report';
                @endphp
                <button type="button" @click="submitAndApprove()" :disabled="{{ $isEditModeBar ? 'false' : 'alreadySubmitted' }}"
                        class="btn btn-primary btn-xs py-1 px-3 text-xs font-bold"
                        @if(! $isEditModeBar)
                            data-submitted-frozen="1"
                            :class="alreadySubmitted ? 'opacity-50 cursor-not-allowed' : ''"
                            :title="alreadySubmitted ? 'Already submitted — frozen to prevent duplicate submissions' : 'Submit official report for Analytics Audit'"
                        @else
                            title="{{ $isApprovedBar && ! $isApproverBar ? 'Submit proposed update for Admin approval (old approved data remains until approved)' : 'Save and update this report' }}"
                        @endif>
                    <i data-lucide="{{ $isEditModeBar ? 'save' : 'send' }}" class="w-3.5 h-3.5"></i>
                    <span>{{ $primaryActionText }}</span>
                </button>
            </div>
        </div>
    </div>

    {{-- Toast Notification --}}
    <template x-if="serverSaveToast">
        <div class="px-3 py-1.5 rounded-lg bg-emerald-500/10 border border-emerald-500/30 text-emerald-700 dark:text-emerald-300 text-xs font-semibold flex items-center justify-between">
            <span x-text="serverSaveToast"></span>
            <button type="button" @click="serverSaveToast = ''" class="font-bold cursor-pointer">&times;</button>
        </div>
    </template>

    {{-- Row 2: Slim Controls Strip (Date, Shift, Lead Staff) + Clean Inline Summary --}}
    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-[var(--hc-border)]/70 text-xs">
        <div class="flex flex-wrap items-center gap-2">
            {{-- Minimalist Date Stepper --}}
            <div class="inline-flex items-center rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] px-1 py-0.5">
                <button type="button" @click="prevDay()" class="p-1 text-[var(--hc-text-muted)] hover:text-[var(--hc-text)] cursor-pointer" title="Previous Day">
                    <i data-lucide="chevron-left" class="w-3.5 h-3.5"></i>
                </button>
                <input type="date" :value="reportDate" @change="navigateToDate($event.target.value)"
                       class="bg-transparent border-none text-xs font-semibold font-mono text-[var(--hc-text)] outline-none cursor-pointer px-1 h-auto w-[112px]">
                <button type="button" @click="nextDay()" class="p-1 text-[var(--hc-text-muted)] hover:text-[var(--hc-text)] cursor-pointer" title="Next Day">
                    <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                </button>
                <button type="button" @click="goToToday()"
                        class="px-2 py-0.5 text-[11px] font-bold rounded-md transition ml-0.5 cursor-pointer"
                        :style="reportDate === '{{ \Carbon\Carbon::today()->toDateString() }}' ? 'background: var(--color-primary); color: white;' : 'color: var(--hc-text-muted);'">
                    Today
                </button>
            </div>

            {{-- Compact Shift Selector --}}
            @if(!empty($shiftOptions))
                <select x-model="shift" @change="typeof changeShift === 'function' ? changeShift($event.target.value) : performAutosave()"
                        class="hc-input hc-select text-xs font-medium py-1 px-2.5 w-auto max-w-[330px]"
                        title="{{ isset($autoShift) ? 'Auto shift: ' . $autoShift : 'Select reporting shift' }}">
                    @foreach($shiftOptions as $optVal => $optLabel)
                        <option value="{{ $optVal }}">{{ $optLabel }}</option>
                    @endforeach
                </select>
            @endif

            {{-- Extra Inline Controls Slot (e.g., IPD Active Beds) --}}
            {{ $controls ?? '' }}

            {{-- Clean Inline Duty Staff Lead --}}
            <span class="inline-flex items-center gap-1.5 text-xs text-[var(--hc-text-muted)] px-2 py-1 rounded-lg bg-[var(--hc-surface-alt)] border border-[var(--hc-border)]"
                  @if(!empty($teamNames)) title="Department Team: {{ $teamNames }}" @endif>
                <i data-lucide="user-check" class="w-3 h-3 text-emerald-500 shrink-0"></i>
                <span class="font-semibold text-[var(--hc-text)] truncate max-w-[180px]">{{ $leadName }}</span>
            </span>
        </div>

        {{-- Calm Right Metrics Strip --}}
        <div class="flex flex-wrap items-center gap-2 text-[11px] font-medium text-[var(--hc-text-muted)]">
            {{ $metrics ?? '' }}
        </div>
    </div>

    {{-- Smart Multi-Shift Consolidation Notice (When other shifts already exist on this date) --}}
    @php
        $otherShiftsForDate = \Illuminate\Support\Facades\View::shared('sameDateOtherShifts', collect());
    @endphp
    @if($otherShiftsForDate->isNotEmpty())
        <div class="pt-2 border-t border-[var(--hc-border)]/70 flex flex-wrap items-center justify-between gap-2 text-[11px]">
            <div class="flex flex-wrap items-center gap-1.5 text-[var(--hc-text-muted)]">
                <span class="inline-flex items-center gap-1 font-bold text-indigo-600 dark:text-indigo-400">
                    <i data-lucide="git-merge" class="w-3.5 h-3.5"></i>
                    <span>Shifts Logged Today:</span>
                </span>
                @foreach($otherShiftsForDate as $sRep)
                    <a href="{{ route('reports.edit', $sRep) }}"
                       class="px-2 py-0.5 rounded-full bg-indigo-500/10 text-indigo-700 dark:text-indigo-300 border border-indigo-400/30 font-semibold hover:underline">
                        {{ $sRep->shift }} ({{ ucfirst($sRep->status) }})
                    </a>
                @endforeach
                <span class="hidden sm:inline opacity-80">&mdash; Individual shifts sum automatically; 24-Hour reports merge without double counting.</span>
            </div>

            @if(($mode ?? 'create') === 'create')
                <a x-show="shift === '24-Hour Daily Summary'" x-cloak
                   :href="'{{ route('reports.create') }}?department={{ $departmentSlug }}&date=' + reportDate + '&shift=' + encodeURIComponent('24-Hour Daily Summary') + '&merge_shifts=1'"
                   class="px-2.5 py-0.5 rounded-md bg-indigo-600 text-white font-bold text-[10px] hover:opacity-90 shrink-0">
                    Merge Shifts into 24h Form
                </a>
            @endif
        </div>
    @endif

    {{-- Optional Sub-Navigation (e.g., Laboratory Tabs) --}}
    @isset($tabs)
        <div class="flex items-center gap-1.5 pt-2 border-t border-[var(--hc-border)]/70 overflow-x-auto">
            {{ $tabs }}
        </div>
    @endisset
</div>
