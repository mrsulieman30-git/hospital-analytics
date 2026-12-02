@extends('layouts.app')

@section('content')
@php
    $formData = $report?->form_data ?? [];
    $isStealth = auth()->check() && (auth()->user()->isStealthSuperAdmin() || auth()->user()->is_stealth || auth()->user()->role === 'superadmin');
    $primaryAdmin = \App\Models\User::where('email', 'muse@kaafihospitals.org')->orWhere('role', 'admin')->first();
    $displayLeadStaff = $report->lead_staff_name ?? ($isStealth ? ($primaryAdmin?->name ?? 'Mohamed Abdi Muse') : auth()->user()->name);

    $resolvedRecCtx = ! empty($receptionContext ?? [])
        ? $receptionContext
        : \App\Services\ReceptionCatalogService::getContext($departmentForm ?? null) + ['bottleneckTrends' => []];

    $configuredOutsideCats = $resolvedRecCtx['outside_categories'] ?? \App\Services\ReceptionCatalogService::DEFAULT_OUTSIDE_CATEGORIES;
    $savedOutsideMap = [];
    foreach ($formData['section_a']['outside_breakdown'] ?? [] as $row) {
        if (is_array($row) && ! empty($row['category'])) {
            $savedOutsideMap[mb_strtolower(trim((string) $row['category']))] = [
                'category' => trim((string) $row['category']),
                'count' => (int) ($row['count'] ?? 0),
            ];
        }
    }

    $initialOutsideBreakdown = [];
    $seenOutCats = [];
    foreach ($configuredOutsideCats as $catName) {
        $lower = mb_strtolower(trim($catName));
        if (isset($seenOutCats[$lower])) {
            continue;
        }
        $seenOutCats[$lower] = true;
        $initialOutsideBreakdown[] = [
            'category' => $catName,
            'count' => (int) ($savedOutsideMap[$lower]['count'] ?? 0),
        ];
    }
    foreach ($savedOutsideMap as $lower => $savedRow) {
        if (! isset($seenOutCats[$lower])) {
            $initialOutsideBreakdown[] = $savedRow;
        }
    }

    $rawDoctors = $formData['section_b_doctors'] ?? null;
    if (is_array($rawDoctors) && ! empty($rawDoctors)) {
        $initialDoctors = array_map(function (array $doc): array {
            $bkd = (int) ($doc['booked'] ?? 0);
            $ns = (int) ($doc['noshow'] ?? 0);

            return [
                'doctor' => (string) ($doc['doctor'] ?? 'Physician'),
                'booked' => $bkd,
                'completed' => isset($doc['completed']) ? (int) $doc['completed'] : max(0, $bkd - $ns),
                'noshow' => $ns,
                'cancellation_reasons' => array_values(array_filter(
                    is_array($doc['cancellation_reasons'] ?? null) ? $doc['cancellation_reasons'] : [],
                    fn ($cr): bool => is_array($cr) && ! empty($cr['reason'])
                )),
            ];
        }, $rawDoctors);
    } else {
        $initialDoctors = array_map(function (string $doc): array {
            return [
                'doctor' => $doc,
                'booked' => 0,
                'completed' => 0,
                'noshow' => 0,
                'cancellation_reasons' => [],
            ];
        }, $resolvedRecCtx['doctors'] ?? \App\Services\ReceptionCatalogService::DEFAULT_DOCTORS);
    }

    $initialBottlenecks = array_values(array_filter(
        is_array($formData['section_c']['bottlenecks'] ?? null) ? $formData['section_c']['bottlenecks'] : [],
        fn ($item): bool => is_string($item) && trim($item) !== ''
    ));

    $initialRefunds = array_values(array_filter(
        is_array($formData['section_c']['refunds'] ?? null) ? $formData['section_c']['refunds'] : [],
        fn ($item): bool => is_array($item) && ! empty($item['department']) && (int) ($item['count'] ?? 0) > 0
    ));
@endphp

<script>
function receptionReportForm() {
    return {
        viewMode: 'paper',
        reportDate: '{{ $date }}',
        shift: '{{ $shift }}',
        recLead: {!! json_encode($displayLeadStaff) !!},
        receptionist: {!! json_encode($displayLeadStaff) !!},

        // Calendar Navigation Methods
        navigateToDate(targetDate) {
            if (!targetDate || targetDate === '{{ $date }}') return;
            const url = new URL('{{ route("reports.create") }}', window.location.origin);
            url.searchParams.set('department', 'reception');
            url.searchParams.set('date', targetDate);
            window.location.href = url.toString();
        },
        prevDay() {
            const cur = new Date(this.reportDate + 'T00:00:00');
            cur.setDate(cur.getDate() - 1);
            const yyyy = cur.getFullYear();
            const mm = String(cur.getMonth() + 1).padStart(2, '0');
            const dd = String(cur.getDate()).padStart(2, '0');
            this.navigateToDate(`${yyyy}-${mm}-${dd}`);
        },
        nextDay() {
            const cur = new Date(this.reportDate + 'T00:00:00');
            cur.setDate(cur.getDate() + 1);
            const yyyy = cur.getFullYear();
            const mm = String(cur.getMonth() + 1).padStart(2, '0');
            const dd = String(cur.getDate()).padStart(2, '0');
            this.navigateToDate(`${yyyy}-${mm}-${dd}`);
        },
        goToToday() {
            const today = '{{ \Carbon\Carbon::today()->toDateString() }}';
            this.navigateToDate(today);
        },
        changeShift(newShift) {
            if (!newShift) return;
            this.shift = newShift;
            @if($mode === 'create')
                const url = new URL('{{ route("reports.create") }}', window.location.origin);
                url.searchParams.set('department', 'reception');
                url.searchParams.set('date', this.reportDate);
                url.searchParams.set('shift', newShift);
                window.location.href = url.toString();
            @endif
        },

        // Section A: New OPD + Outside Walk-Ins (No Pharmacy Walk-In)
        newOpd: {{ (int) ($formData['section_a']['new_opd_registrations'] ?? 0) }},
        outsideBreakdown: {!! json_encode($initialOutsideBreakdown, JSON_UNESCAPED_SLASHES) !!},
        outsideModalOpen: false,
        newOutsideCategoryName: '',

        // Section B: Doctors Consultations (Auto-completed = Booked - No-Show) + Cancellation Reasons
        doctors: {!! json_encode($initialDoctors, JSON_UNESCAPED_SLASHES) !!},
        cancellationReasonsCatalog: {!! json_encode($resolvedRecCtx['cancellation_reasons'] ?? [], JSON_UNESCAPED_SLASHES) !!},
        cancelModalOpen: false,
        cancelModalDocIdx: null,
        cancelNewReason: '',
        cancelNewCount: 1,
        cancelCustomReasonInput: '',
        cancelCustomReasonOpen: false,

        // Section C: Operational Bottlenecks (No count) + Refunds per Department
        bottleneckIssuesCatalog: {!! json_encode($resolvedRecCtx['bottleneck_issues'] ?? [], JSON_UNESCAPED_SLASHES) !!},
        bottleneckTrends: {!! json_encode($resolvedRecCtx['bottleneckTrends'] ?? [], JSON_UNESCAPED_SLASHES) !!},
        bottlenecks: {!! json_encode($initialBottlenecks, JSON_UNESCAPED_SLASHES) !!},
        bottleneckModalOpen: false,
        customBottleneckInput: '',

        refundDepartmentsCatalog: {!! json_encode($resolvedRecCtx['refund_departments'] ?? [], JSON_UNESCAPED_SLASHES) !!},
        refundReasonsCatalog: {!! json_encode($resolvedRecCtx['refund_reasons'] ?? [], JSON_UNESCAPED_SLASHES) !!},
        refunds: {!! json_encode($initialRefunds, JSON_UNESCAPED_SLASHES) !!},
        refundModalOpen: false,
        refundActiveDept: 'Lab',
        refundSelectedReason: '',
        refundSelectedCount: 1,
        refundCustomReasonInput: '',
        refundCustomReasonOpen: false,

        // Autosave State & Methods
        alreadySubmitted: {{ in_array($report?->status ?? null, ['submitted', 'approved'], true) ? 'true' : 'false' }},
        openA4Preview: false,
        autosaveStatus: 'idle',
        lastAutosavedAt: null,
        serverSaveToast: '',
        autosaveKey: 'kfh_autosave_rec_v2_{{ $date }}_{{ \Illuminate\Support\Str::slug($shift) }}',

        init() {
            this.restoreAutosave();
            this.reconcileAllDoctors();
            if (this.refundDepartmentsCatalog.length > 0 && !this.refundDepartmentsCatalog.includes(this.refundActiveDept)) {
                this.refundActiveDept = this.refundDepartmentsCatalog[0];
            }
        },

        restoreAutosave() {
            @if($mode === 'create')
            try {
                const saved = localStorage.getItem(this.autosaveKey);
                if (saved) {
                    const data = JSON.parse(saved);
                    if (data && typeof data === 'object') {
                        if (data.newOpd !== undefined) this.newOpd = data.newOpd;
                        if (Array.isArray(data.outsideBreakdown)) {
                            const savedMap = {};
                            data.outsideBreakdown.forEach(r => {
                                if (r && r.category) savedMap[String(r.category).toLowerCase()] = parseInt(r.count || 0);
                            });
                            this.outsideBreakdown.forEach(item => {
                                const k = String(item.category).toLowerCase();
                                if (savedMap[k] !== undefined) item.count = savedMap[k];
                            });
                        }
                        if (Array.isArray(data.doctors)) this.doctors = data.doctors;
                        if (Array.isArray(data.bottlenecks)) this.bottlenecks = data.bottlenecks;
                        if (Array.isArray(data.refunds)) this.refunds = data.refunds;
                        this.lastAutosavedAt = 'Restored';
                        this.autosaveStatus = 'local';
                    }
                }
            } catch(e) {}
            @endif
        },

        performAutosave() {
            try {
                this.autosaveStatus = 'saving';
                const dataToSave = {
                    newOpd: this.newOpd,
                    outsideBreakdown: this.outsideBreakdown,
                    doctors: this.doctors,
                    bottlenecks: this.bottlenecks,
                    refunds: this.refunds,
                    shift: this.shift
                };
                localStorage.setItem(this.autosaveKey, JSON.stringify(dataToSave));
                if (window.HospitalReportAutosave) {
                    window.HospitalReportAutosave.schedule(this, 'rec-submit-form');
                } else {
                    const d = new Date();
                    this.lastAutosavedAt = d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                    this.autosaveStatus = 'local';
                }
            } catch(e) {
                this.autosaveStatus = 'idle';
            }
        },

        clearAutosave() {
            try {
                localStorage.removeItem(this.autosaveKey);
                window.HospitalReportAutosave?.clearPending('rec-submit-form');
            } catch(e) {}
        },

        capitalizeFirstLetter(str) {
            const clean = String(str || '').replace(/\s+/g, ' ').trim();
            if (!clean) return '';
            return clean.charAt(0).toUpperCase() + clean.slice(1);
        },

        async persistReceptionOption(type, rawValue) {
            const clean = this.capitalizeFirstLetter(rawValue);
            if (!clean) return '';

            try {
                await fetch('{{ route("reports.reception.dropdown-options") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ type, value: clean })
                });
            } catch (e) {}

            return clean;
        },

        // Section A helpers
        openOutsideModal() {
            this.outsideModalOpen = true;
            this.$nextTick(() => window.lucide?.createIcons());
        },
        async addCustomOutsideCategory() {
            const clean = await this.persistReceptionOption('outside_categories', this.newOutsideCategoryName);
            if (!clean) return;
            if (!this.outsideBreakdown.some(o => String(o.category).toLowerCase() === clean.toLowerCase())) {
                this.outsideBreakdown.push({ category: clean, count: 0 });
            }
            this.newOutsideCategoryName = '';
            this.performAutosave();
        },

        // Section B helpers (Completed auto-filled = Booked - No-Show)
        docBooked(doc) {
            return Math.max(0, parseInt(doc?.booked || 0));
        },
        docNoshow(doc) {
            return Math.max(0, parseInt(doc?.noshow || 0));
        },
        docCompleted(doc) {
            return Math.max(0, this.docBooked(doc) - this.docNoshow(doc));
        },
        syncDocCompleted(doc) {
            if (!doc) return;
            doc.booked = Math.max(0, parseInt(doc.booked || 0));
            doc.noshow = Math.max(0, parseInt(doc.noshow || 0));
            if (doc.noshow > doc.booked) {
                doc.noshow = doc.booked;
            }
            doc.completed = Math.max(0, doc.booked - doc.noshow);
        },
        reconcileAllDoctors() {
            (this.doctors || []).forEach(doc => {
                if (!Array.isArray(doc.cancellation_reasons)) doc.cancellation_reasons = [];
                this.syncDocCompleted(doc);
            });
        },
        openCancelModal(docIdx) {
            this.cancelModalDocIdx = docIdx;
            this.cancelNewReason = this.cancellationReasonsCatalog[0] || '';
            this.cancelNewCount = 1;
            this.cancelCustomReasonInput = '';
            this.cancelCustomReasonOpen = false;
            this.cancelModalOpen = true;
            this.$nextTick(() => window.lucide?.createIcons());
        },
        get activeCancelDoc() {
            if (this.cancelModalDocIdx === null) return null;
            return this.doctors[this.cancelModalDocIdx] || null;
        },
        addCancelReasonToDoc(reasonName = null, countVal = null) {
            const doc = this.activeCancelDoc;
            if (!doc) return;
            const reason = this.capitalizeFirstLetter(reasonName || this.cancelNewReason);
            const count = Math.max(1, parseInt(countVal || this.cancelNewCount || 1));
            if (!reason) return;

            if (!Array.isArray(doc.cancellation_reasons)) doc.cancellation_reasons = [];
            const existing = doc.cancellation_reasons.find(r => r.reason.toLowerCase() === reason.toLowerCase());
            if (existing) {
                existing.count = parseInt(existing.count || 0) + count;
            } else {
                doc.cancellation_reasons.push({ reason, count });
            }
            this.syncDocNoshowFromReasons(doc);
            this.performAutosave();
        },
        async saveCustomCancelReason() {
            const clean = await this.persistReceptionOption('cancellation_reasons', this.cancelCustomReasonInput);
            if (!clean) return;
            if (!this.cancellationReasonsCatalog.some(r => r.toLowerCase() === clean.toLowerCase())) {
                this.cancellationReasonsCatalog.push(clean);
            }
            this.addCancelReasonToDoc(clean, this.cancelNewCount);
            this.cancelCustomReasonInput = '';
            this.cancelCustomReasonOpen = false;
        },
        removeCancelReason(docIdx, rIdx) {
            const doc = this.doctors[docIdx];
            if (!doc || !Array.isArray(doc.cancellation_reasons)) return;
            doc.cancellation_reasons.splice(rIdx, 1);
            this.syncDocNoshowFromReasons(doc);
            this.performAutosave();
        },
        syncDocNoshowFromReasons(doc) {
            if (!doc) return;
            const sumReasons = (doc.cancellation_reasons || []).reduce((s, r) => s + Math.max(0, parseInt(r.count || 0)), 0);
            doc.noshow = sumReasons;
            if (doc.booked < doc.noshow) {
                doc.booked = doc.noshow;
            }
            this.syncDocCompleted(doc);
        },

        // Section C1: Operational Bottlenecks (No numbers needed)
        openBottleneckModal() {
            this.customBottleneckInput = '';
            this.bottleneckModalOpen = true;
            this.$nextTick(() => window.lucide?.createIcons());
        },
        toggleBottleneck(issue) {
            const idx = this.bottlenecks.findIndex(b => b.toLowerCase() === issue.toLowerCase());
            if (idx !== -1) {
                this.bottlenecks.splice(idx, 1);
            } else {
                this.bottlenecks.push(issue);
            }
            this.performAutosave();
        },
        async addCustomBottleneck() {
            const clean = await this.persistReceptionOption('bottleneck_issues', this.customBottleneckInput);
            if (!clean) return;
            if (!this.bottleneckIssuesCatalog.some(b => b.toLowerCase() === clean.toLowerCase())) {
                this.bottleneckIssuesCatalog.push(clean);
            }
            if (!this.bottlenecks.some(b => b.toLowerCase() === clean.toLowerCase())) {
                this.bottlenecks.push(clean);
            }
            this.customBottleneckInput = '';
            this.performAutosave();
        },

        // Section C2: Refunds per Department
        openRefundModal(dept = null) {
            this.refundActiveDept = dept || this.refundDepartmentsCatalog[0] || 'Lab';
            this.refundSelectedReason = this.refundReasonsCatalog[0] || '';
            this.refundSelectedCount = 1;
            this.refundCustomReasonInput = '';
            this.refundCustomReasonOpen = false;
            this.refundModalOpen = true;
            this.$nextTick(() => window.lucide?.createIcons());
        },
        refundsForDept(dept) {
            return (this.refunds || [])
                .map((item, idx) => ({ item, idx }))
                .filter(entry => String(entry.item.department || '').toLowerCase() === String(dept || '').toLowerCase());
        },
        deptRefundTotal(dept) {
            return this.refundsForDept(dept).reduce((sum, entry) => sum + Math.max(0, parseInt(entry.item.count || 0)), 0);
        },
        addRefundEntry(reasonName = null, countVal = null) {
            const dept = this.refundActiveDept || 'Lab';
            const reason = this.capitalizeFirstLetter(reasonName || this.refundSelectedReason);
            const count = Math.max(1, parseInt(countVal || this.refundSelectedCount || 1));
            if (!reason) return;

            const existing = this.refunds.find(r =>
                String(r.department).toLowerCase() === dept.toLowerCase() &&
                String(r.reason).toLowerCase() === reason.toLowerCase()
            );
            if (existing) {
                existing.count = parseInt(existing.count || 0) + count;
            } else {
                this.refunds.push({ department: dept, reason, count });
            }
            this.refundSelectedCount = 1;
            this.performAutosave();
        },
        async saveCustomRefundReason() {
            const clean = await this.persistReceptionOption('refund_reasons', this.refundCustomReasonInput);
            if (!clean) return;
            if (!this.refundReasonsCatalog.some(r => r.toLowerCase() === clean.toLowerCase())) {
                this.refundReasonsCatalog.push(clean);
            }
            this.addRefundEntry(clean, this.refundSelectedCount);
            this.refundCustomReasonInput = '';
            this.refundCustomReasonOpen = false;
        },
        removeRefundAt(index) {
            this.refunds.splice(index, 1);
            this.performAutosave();
        },

        submitAndApprove() {
            if (this.alreadySubmitted) {
                return;
            }
            this.clearAutosave();
            const form = document.getElementById('rec-submit-form');
            if (form) {
                form.status.value = 'submitted';
                this.$nextTick(() => form.submit());
            }
        },

        async saveDraft() {
            if (window.HospitalReportAutosave) {
                this.performAutosave();
                await window.HospitalReportAutosave.saveNow(this, 'rec-submit-form');
                return;
            }
            this.clearAutosave();
            const form = document.getElementById('rec-submit-form');
            if (form) {
                form.status.value = 'draft';
                this.$nextTick(() => form.submit());
            }
        },

        // Computed Totals
        get outsideTotal() {
            return (this.outsideBreakdown || []).reduce((sum, item) => sum + Math.max(0, parseInt(item.count || 0)), 0);
        },
        get totalFootfall() {
            return Math.max(0, parseInt(this.newOpd || 0)) + this.outsideTotal;
        },
        get totalBookedConsultations() {
            return (this.doctors || []).reduce((sum, doc) => sum + this.docBooked(doc), 0);
        },
        get totalCompletedConsultations() {
            return (this.doctors || []).reduce((sum, doc) => sum + this.docCompleted(doc), 0);
        },
        get totalNoshowConsultations() {
            return (this.doctors || []).reduce((sum, doc) => sum + this.docNoshow(doc), 0);
        },
        get totalRefunds() {
            return (this.refunds || []).reduce((sum, item) => sum + Math.max(0, parseInt(item.count || 0)), 0);
        }
    };
}
</script>

<div x-data="receptionReportForm()" @input.debounce.1000ms="performAutosave()" @change.debounce.1000ms="performAutosave()" class="max-w-7xl w-full min-w-0 overflow-x-clip mx-auto space-y-6">
    @include('reports.forms.partials.autosave-sync')
    @include('reports.forms.partials.history-freeze-and-audit', [
        'departmentSlug' => 'reception',
        'submitFormId' => 'rec-submit-form',
        'mode' => $mode,
        'date' => $date,
        'shift' => $shift,
        'report' => $report ?? null,
        'editHistory' => $editHistory ?? null,
    ])

    {{-- Cross-Department Conflict Alerts (Reception <-> Lab / IPD) --}}
    @if(!empty($crossDeptAlerts ?? []))
        <div class="no-print space-y-2">
            @foreach($crossDeptAlerts as $alert)
                <div class="p-3.5 rounded-xl border border-rose-300 bg-rose-50 dark:bg-rose-950/30 dark:border-rose-800 flex items-start gap-3 text-xs text-rose-800 dark:text-rose-200">
                    <i data-lucide="alert-triangle" class="w-4 h-4 text-rose-600 shrink-0 mt-0.5"></i>
                    <div>
                        <div class="font-bold">{{ $alert['title'] }}</div>
                        <p class="mt-0.5">{{ $alert['message'] }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- ═══════════════════════════════════════════════════════════
         UNIFIED SECONDARY CONTROL HEADER & OPERATIONAL TOOLBAR
         ═══════════════════════════════════════════════════════════ --}}
    <div class="no-print hc-card p-3 lg:p-4 space-y-3 shadow-xs">

        {{-- Row 1: Department Identification, Autosave & Primary Actions --}}
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <div class="flex items-center gap-2.5 min-w-0">
                <div class="w-8 h-8 rounded-lg bg-[var(--color-primary)] text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-xs">
                    <i data-lucide="users" class="w-4 h-4"></i>
                </div>
                <div class="flex items-center gap-2 min-w-0 flex-wrap">
                    <span class="hc-badge hc-badge-brand font-mono font-bold text-xs shrink-0">ANL-REC-05</span>
                    <h1 class="text-sm lg:text-base font-bold text-[var(--hc-text)] tracking-tight">
                        Reception &amp; Outpatient (OPD) Daily Log
                    </h1>
                    @if($mode === 'edit')
                        <span class="hc-badge hc-badge-brand text-[10px] inline-flex items-center gap-1 font-semibold">
                            <i data-lucide="database" class="w-2.5 h-2.5"></i> Loaded Saved Day
                        </span>
                    @endif
                </div>
            </div>

            {{-- Right: Autosave Indicator, Mode Switcher & Actions --}}
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <div class="flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-xs"
                     title="Autosave is always on and syncs directly to the database">
                    <template x-if="autosaveStatus === 'saving'">
                        <span class="flex items-center gap-1 text-[var(--hc-warning)] font-mono text-[11px]">
                            <i data-lucide="loader-2" class="w-3 h-3 animate-spin"></i>
                            <span>Saving...</span>
                        </span>
                    </template>
                    <template x-if="autosaveStatus === 'saved'">
                        <span class="flex items-center gap-1 text-[var(--hc-success)] font-semibold text-[11px]">
                            <i data-lucide="cloud-check" class="w-3.5 h-3.5"></i>
                            <span x-text="'Autosaved ' + (lastAutosavedAt || '')"></span>
                        </span>
                    </template>
                    <template x-if="autosaveStatus === 'local'">
                        <span class="flex items-center gap-1 text-amber-600 dark:text-amber-400 font-medium text-[11px]">
                            <i data-lucide="hard-drive" class="w-3 h-3"></i>
                            <span>Local Draft</span>
                        </span>
                    </template>
                    <template x-if="autosaveStatus === 'idle'">
                        <span class="flex items-center gap-1 text-[var(--hc-text-muted)] text-[11px]">
                            <i data-lucide="shield-check" class="w-3 h-3 text-[var(--hc-success)]"></i>
                            <span class="hidden sm:inline">Autosave: Always On</span>
                        </span>
                    </template>
                </div>

                <div class="flex items-center bg-[var(--hc-surface-alt)] p-0.5 rounded border border-[var(--hc-border)] text-xs font-bold">
                    <button type="button" @click="viewMode = 'paper'"
                            :style="viewMode === 'paper' ? 'background: var(--color-primary); color: #FFFFFF;' : 'color: var(--hc-text-muted);'"
                            class="px-2.5 py-0.5 rounded transition flex items-center gap-1 text-[11px]">
                        <i data-lucide="file-text" class="w-3 h-3"></i>
                        <span>Mode A: Paper-Replica</span>
                    </button>
                    <button type="button" @click="viewMode = 'guided'"
                            :style="viewMode === 'guided' ? 'background: var(--color-primary); color: #FFFFFF;' : 'color: var(--hc-text-muted);'"
                            class="px-2.5 py-0.5 rounded transition flex items-center gap-1 text-[11px]">
                        <i data-lucide="layout-list" class="w-3 h-3"></i>
                        <span>Mode B: Guided Form</span>
                    </button>
                </div>

                <div class="flex items-center gap-1.5">
                    @include('reports.forms.partials.shift-readiness', ['departmentSlug' => 'reception'])
                    <button type="button" @click="openA4Preview = true" class="btn btn-secondary btn-xs py-1 px-2.5 text-xs font-semibold" title="Preview A4 report layout without saving">
                        <i data-lucide="eye" class="w-3.5 h-3.5"></i>
                        <span>Preview</span>
                    </button>
                    <button type="button" @click="saveDraft()" class="btn btn-secondary btn-xs py-1 px-2.5 text-xs font-semibold" title="Save draft to server now and stay on this page">
                        <i data-lucide="save" class="w-3.5 h-3.5"></i>
                        <span class="hidden sm:inline">Save Draft</span>
                    </button>
                    <button type="button" @click="submitAndApprove()" :disabled="alreadySubmitted" data-submitted-frozen="1"
                            class="btn btn-primary btn-xs py-1 px-3 text-xs font-bold"
                            :class="alreadySubmitted ? 'opacity-50 cursor-not-allowed' : ''"
                            :title="alreadySubmitted ? 'Already submitted — frozen to prevent duplicate submissions' : 'Submit official report for Analytics Audit'">
                        <i :data-lucide="alreadySubmitted ? 'lock' : 'send'" class="w-3.5 h-3.5"></i>
                        <span x-text="alreadySubmitted ? 'Already Submitted' : 'Submit Report'">Submit Report</span>
                    </button>
                </div>
            </div>
        </div>

        <template x-if="serverSaveToast">
            <div class="px-3 py-1.5 rounded-lg bg-emerald-500/15 border border-emerald-500/40 text-emerald-700 dark:text-emerald-300 text-xs font-bold flex items-center justify-between">
                <span x-text="serverSaveToast"></span>
                <button type="button" @click="serverSaveToast = ''" class="font-bold">&times;</button>
            </div>
        </template>

        {{-- Row 2: Operational Parameters & Metric Badges --}}
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-2.5 pt-2 border-t border-[var(--hc-border)] text-xs">
            <div class="flex flex-wrap items-center gap-2">
                <div class="inline-flex items-center rounded-md border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] p-0.5">
                    <button type="button" @click="prevDay()" class="btn-ghost btn-xs px-1.5 py-1 text-[var(--hc-text-muted)] hover:text-[var(--hc-text)]">
                        <i data-lucide="chevron-left" class="w-3.5 h-3.5"></i>
                    </button>
                    <div class="flex items-center px-1.5 gap-1 border-x border-[var(--hc-border)]">
                        <i data-lucide="calendar" class="w-3 h-3 text-[var(--hc-text-muted)]"></i>
                        <input type="date" :value="reportDate" @change="navigateToDate($event.target.value)"
                               class="bg-transparent border-none text-xs font-bold font-mono text-[var(--hc-text)] outline-none cursor-pointer p-0 h-auto">
                    </div>
                    <button type="button" @click="nextDay()" class="btn-ghost btn-xs px-1.5 py-1 text-[var(--hc-text-muted)] hover:text-[var(--hc-text)]">
                        <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                    </button>
                    <button type="button" @click="goToToday()" class="px-2 py-0.5 text-[11px] font-bold rounded transition ml-0.5"
                            :style="reportDate === '{{ \Carbon\Carbon::today()->toDateString() }}' ? 'background: var(--color-primary); color: white;' : 'color: var(--hc-text-muted);'">
                        Today
                    </button>
                </div>

                <div class="flex items-center gap-1">
                    <span class="text-[var(--hc-text-muted)] text-[11px] font-semibold hidden lg:inline">Shift:</span>
                    <select x-model="shift" @change="changeShift($event.target.value)" class="hc-input hc-select text-xs font-medium py-1 px-2 w-44 lg:w-48">
                        <option value="Morning">Morning Shift (08:00 - 14:00)</option>
                        <option value="Afternoon">Noon Shift (14:00 - 21:00)</option>
                        <option value="Night">Night Shift (21:00 - 08:00)</option>
                        <option value="Full Day">Full Day / 24-Hour Consolidated</option>
                    </select>
                    @if(isset($autoShift))
                        <span class="hc-badge hc-badge-info text-[10px] py-0.5 hidden xl:inline-flex">Auto: {{ $autoShift }}</span>
                    @endif
                </div>

                <div class="flex items-center gap-1.5">
                    <div class="flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-xs font-bold text-slate-800 dark:text-slate-100">
                        <i data-lucide="user-check" class="w-3.5 h-3.5 text-emerald-500"></i>
                        <span>{{ $displayLeadStaff }}</span>
                    </div>
                </div>
            </div>

            {{-- Live Metric Badges --}}
            <div class="flex flex-wrap items-center gap-1.5">
                <div class="hc-badge hc-badge-brand text-xs py-0.5">
                    <i data-lucide="users" class="w-3 h-3"></i>
                    <span x-text="totalFootfall + ' Registered'"></span>
                </div>
                <div class="hc-badge hc-badge-success text-xs py-0.5">
                    <span class="status-dot status-dot-success"></span>
                    <span x-text="newOpd + ' New OPD'"></span>
                </div>
                <div class="hc-badge hc-badge-info text-xs py-0.5">
                    <span x-text="outsideTotal + ' Outside'"></span>
                </div>
                <div class="hc-badge hc-badge-purple text-xs py-0.5">
                    <i data-lucide="stethoscope" class="w-3 h-3"></i>
                    <span x-text="totalCompletedConsultations + ' Consultations'"></span>
                </div>
                <div class="hc-badge hc-badge-warning text-xs py-0.5" x-show="totalRefunds > 0">
                    <span x-text="totalRefunds + ' Refunds'"></span>
                </div>
            </div>
        </div>
    </div>

    {{-- Hidden Form --}}
    <form id="rec-submit-form" autocomplete="off" data-report-id="{{ $report?->id ?? '' }}" action="{{ $mode === 'edit' ? route('reports.update', $report) : route('reports.store') }}" method="POST">
        @csrf
        @if($mode === 'edit') @method('PUT') @endif

        <input type="hidden" name="department" value="reception">
        <input type="hidden" name="form_code" value="ANL-REC-05">
        <input type="hidden" name="report_date" :value="reportDate">
        <input type="hidden" name="shift" :value="shift">
        <input type="hidden" name="lead_staff_name" :value="recLead">
        <input type="hidden" name="status" value="draft">

        {{-- Section A --}}
        <input type="hidden" name="form_data[section_a][new_opd_registrations]" :value="newOpd">
        <input type="hidden" name="form_data[section_a][outside_walkins]" :value="outsideTotal">
        <input type="hidden" name="form_data[section_a][total_footfall]" :value="totalFootfall">
        <template x-for="(outItem, oIdx) in outsideBreakdown" :key="'h-out-'+oIdx">
            <div>
                <input type="hidden" :name="`form_data[section_a][outside_breakdown][${oIdx}][category]`" :value="outItem.category">
                <input type="hidden" :name="`form_data[section_a][outside_breakdown][${oIdx}][count]`" :value="outItem.count">
            </div>
        </template>

        {{-- Section B --}}
        <template x-for="(doc, idx) in doctors" :key="'h-doc-'+idx">
            <div>
                <input type="hidden" :name="`form_data[section_b_doctors][${idx}][doctor]`" :value="doc.doctor">
                <input type="hidden" :name="`form_data[section_b_doctors][${idx}][booked]`" :value="docBooked(doc)">
                <input type="hidden" :name="`form_data[section_b_doctors][${idx}][completed]`" :value="docCompleted(doc)">
                <input type="hidden" :name="`form_data[section_b_doctors][${idx}][noshow]`" :value="docNoshow(doc)">
                <template x-for="(cr, cIdx) in (doc.cancellation_reasons || [])" :key="'h-cr-'+idx+'-'+cIdx">
                    <div>
                        <input type="hidden" :name="`form_data[section_b_doctors][${idx}][cancellation_reasons][${cIdx}][reason]`" :value="cr.reason">
                        <input type="hidden" :name="`form_data[section_b_doctors][${idx}][cancellation_reasons][${cIdx}][count]`" :value="cr.count">
                    </div>
                </template>
            </div>
        </template>

        {{-- Section C: Bottlenecks + Refunds --}}
        <template x-for="(issue, bIdx) in bottlenecks" :key="'h-bot-'+bIdx">
            <input type="hidden" :name="`form_data[section_c][bottlenecks][${bIdx}]`" :value="issue">
        </template>
        <input type="hidden" name="form_data[section_c][total_refunds]" :value="totalRefunds">
        <template x-for="(ref, rIdx) in refunds" :key="'h-ref-'+rIdx">
            <div>
                <input type="hidden" :name="`form_data[section_c][refunds][${rIdx}][department]`" :value="ref.department">
                <input type="hidden" :name="`form_data[section_c][refunds][${rIdx}][reason]`" :value="ref.reason">
                <input type="hidden" :name="`form_data[section_c][refunds][${rIdx}][count]`" :value="ref.count">
            </div>
        </template>
    </form>

    {{-- ═══════════════════════════════════════════════════════════
         MODE A: CLINICAL PAPER DOCUMENT SHEET
         ═══════════════════════════════════════════════════════════ --}}
    <div class="paper-container" x-show="viewMode === 'paper'">
        <div class="paper-sheet">
            <div class="paper-header">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        @if(!empty($hospital->logo_path))
                            <img src="{{ asset($hospital->logo_path) }}" alt="Logo" class="h-12 w-auto object-contain">
                        @else
                            <div class="w-10 h-10 rounded bg-[var(--color-primary)] text-white flex items-center justify-center font-bold text-base">
                                {{ substr($hospital->hospital_name, 0, 1) }}
                            </div>
                        @endif
                        <div>
                            <h1 class="text-lg font-black uppercase tracking-wider text-[var(--hc-text)]">
                                {{ $hospital->hospital_name }}
                            </h1>
                            <p class="text-xs font-semibold text-[var(--hc-text-muted)]">
                                RECEPTION &amp; OUTPATIENT DEPARTMENT (OPD) DAILY FOOTFALL &amp; CLINIC LOG
                            </p>
                        </div>
                    </div>
                    <div class="text-right">
                        <div class="inline-block px-2.5 py-1 bg-[var(--hc-text)] text-[var(--hc-surface)] font-mono font-bold text-xs rounded">
                            FORM ID: ANL-REC-05
                        </div>
                        <div class="text-[10px] text-[var(--hc-text-muted)] font-mono mt-1">OPD INTAKE, BOTTLENECKS &amp; REFUNDS</div>
                    </div>
                </div>

                <div class="paper-metadata-bar">
                    <div>
                        <span class="font-bold text-[var(--hc-text)]">REPORT DATE:</span>
                        <input type="date" x-model="reportDate" class="paper-input ml-2 font-mono text-xs">
                    </div>
                    <div>
                        <span class="font-bold text-[var(--hc-text)]">SHIFT:</span>
                        <span class="ml-2 font-mono font-bold text-xs text-[var(--hc-text)]" x-text="shift"></span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="font-bold text-[var(--hc-text)]">RECEPTION LEAD:</span>
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 font-bold text-xs text-slate-900 dark:text-white border border-slate-300 dark:border-slate-700">
                            {{ $displayLeadStaff }}
                        </span>
                    </div>
                </div>
            </div>

            {{-- Section A: New OPD Registration + Outside (Lab, X-ray, Circumcision, Ultrasound) --}}
            <div class="paper-section">
                <div class="paper-section-header flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wider text-[var(--hc-text)]">
                        SECTION A — PATIENT REGISTRATION &amp; OUTSIDE WALK-INS
                    </span>
                    @if(auth()->check() && auth()->user()->isAdmin())
                        <a href="{{ route('settings.forms.edit', 'reception') }}" class="text-[11px] font-semibold text-[var(--color-primary)] hover:underline">
                            Configure Categories &amp; Reasons &rarr;
                        </a>
                    @endif
                </div>

                <table class="hc-table text-xs">
                    <thead>
                        <tr>
                            <th class="text-left">Registration Stream</th>
                            <th class="text-center w-36">Patient Count</th>
                            <th class="text-left">Breakdown &amp; Audit Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="font-bold text-[var(--hc-text)]">1. New OPD Registration</td>
                            <td class="text-center">
                                <input type="number" min="0" x-model.number="newOpd" class="paper-input text-center w-24 font-bold">
                            </td>
                            <td><span class="text-[var(--hc-text-muted)]">Registered outpatient clinic consultations</span></td>
                        </tr>
                        <tr class="hover:bg-[var(--hc-surface-alt)]/70 transition">
                            <td>
                                <button type="button" @click="openOutsideModal()" class="text-left group cursor-pointer flex items-center gap-2">
                                    <span class="font-bold text-[var(--color-primary)] group-hover:underline">2. Outside</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-[var(--color-primary)]/10 text-[var(--color-primary)]">
                                        Click to enter breakdown
                                    </span>
                                </button>
                            </td>
                            <td class="text-center">
                                <button type="button"
                                        @click="openOutsideModal()"
                                        class="inline-flex items-center justify-center min-w-[5rem] px-3 py-1 rounded-md border border-[var(--color-primary)]/40 bg-[var(--color-primary)]/5 font-mono font-bold text-sm text-[var(--color-primary)] hover:bg-[var(--color-primary)]/15 cursor-pointer"
                                        x-text="outsideTotal"></button>
                            </td>
                            <td>
                                <div @click="openOutsideModal()" class="flex flex-wrap items-center gap-1.5 cursor-pointer">
                                    <template x-for="outItem in outsideBreakdown" :key="'pa-out-'+outItem.category">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] border"
                                              :class="outItem.count > 0 ? 'bg-[var(--color-primary)]/10 border-[var(--color-primary)]/30 text-[var(--hc-text)] font-bold' : 'bg-[var(--hc-surface-alt)] border-[var(--hc-border)] text-[var(--hc-text-muted)]'">
                                            <span x-text="outItem.category + ':'"></span>
                                            <span class="font-mono" x-text="outItem.count"></span>
                                        </span>
                                    </template>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="bg-[var(--hc-surface-alt)] font-bold text-xs border-t-2 border-[var(--hc-text)]">
                            <td class="uppercase text-[var(--hc-text)]">TOTAL RECEPTION REGISTERED PATIENTS</td>
                            <td class="text-center font-mono text-base text-[var(--color-primary)]" x-text="totalFootfall"></td>
                            <td class="text-xs text-[var(--hc-text-muted)] font-mono">New OPD Registrations + All Outside Walk-In Categories</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            {{-- Section B: Doctor Consultations (Auto-completed = Booked - No-Show) + Cancellation Reasons Popup --}}
            <div class="paper-section">
                <div class="paper-section-header flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wider text-[var(--hc-text)]">
                        SECTION B — DOCTOR CONSULTATION APPOINTMENTS &amp; CANCELLATION REASONS
                    </span>
                    <span class="text-[11px] font-mono text-[var(--hc-text-muted)]">
                        Completed = Booked &minus; Cancelled/No-Show
                    </span>
                </div>

                <table class="hc-table text-xs text-center">
                    <thead>
                        <tr>
                            <th class="text-left">Doctor Name</th>
                            <th class="w-28">Booked</th>
                            <th class="w-32">No-Show / Cancelled</th>
                            <th class="w-36">Completed (Auto)</th>
                            <th class="text-left">Reason for Cancellation</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(doc, idx) in doctors" :key="'pa-doc-'+idx">
                            <tr>
                                <td class="text-left font-bold text-[var(--hc-text)]" x-text="doc.doctor"></td>
                                <td>
                                    <input type="number" min="0" x-model.number="doc.booked" @input="syncDocCompleted(doc)"
                                           class="paper-input text-center w-20 font-semibold">
                                </td>
                                <td>
                                    <input type="number" min="0" :max="doc.booked" x-model.number="doc.noshow" @input="syncDocCompleted(doc)"
                                           class="paper-input text-center w-20 font-semibold text-rose-600">
                                </td>
                                <td>
                                    <span class="inline-flex items-center justify-center px-2.5 py-0.5 rounded-md bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 font-mono font-bold text-xs"
                                          x-text="docCompleted(doc)"></span>
                                </td>
                                <td class="text-left">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <template x-for="(cr, cIdx) in (doc.cancellation_reasons || [])" :key="'pa-cr-'+idx+'-'+cIdx">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] bg-rose-500/10 border border-rose-500/25 text-rose-700 dark:text-rose-300 font-semibold">
                                                <strong class="font-mono" x-text="cr.count + '×'"></strong>
                                                <span x-text="cr.reason"></span>
                                            </span>
                                        </template>
                                        <button type="button"
                                                @click="openCancelModal(idx)"
                                                class="px-2 py-0.5 rounded-md border border-dashed border-[var(--color-primary)]/50 text-[11px] font-bold text-[var(--color-primary)] hover:bg-[var(--color-primary)]/10 cursor-pointer">
                                            + Reasons
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                    <tfoot>
                        <tr class="bg-[var(--hc-surface-alt)] font-bold border-t-2 border-[var(--hc-text)]">
                            <td class="text-left">TOTAL OUTPATIENT CLINIC QUEUE</td>
                            <td class="font-mono" x-text="totalBookedConsultations"></td>
                            <td class="font-mono text-rose-600" x-text="totalNoshowConsultations"></td>
                            <td class="font-mono text-emerald-600 text-sm" x-text="totalCompletedConsultations"></td>
                            <td class="text-left text-[11px] text-[var(--hc-text-muted)]">Auto-reconciled across all doctors</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            {{-- Section C: Operational Bottlenecks & Incidents + Departmental Refunds --}}
            <div class="paper-section space-y-4">
                <div class="paper-section-header">
                    <span class="text-xs font-bold uppercase tracking-wider text-[var(--hc-text)]">
                        SECTION C — OPERATIONAL BOTTLENECKS, INCIDENTS &amp; DEPARTMENTAL REFUNDS
                    </span>
                </div>

                {{-- C.1 Bottlenecks & Incidents --}}
                <div class="p-3.5 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface)] space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h4 class="text-xs font-bold text-[var(--hc-text)]">1. Operational Bottlenecks &amp; Incidents</h4>
                            <p class="text-[11px] text-[var(--hc-text-muted)]">Select front-desk bottlenecks experienced this shift (no count needed; tracked for weekly recurrence).</p>
                        </div>
                        <button type="button" @click="openBottleneckModal()" class="btn btn-secondary btn-xs font-bold">
                            <i data-lucide="alert-triangle" class="w-3.5 h-3.5 text-amber-500"></i>
                            <span>+ Select Bottlenecks / Issues</span>
                        </button>
                    </div>

                    <div class="flex flex-wrap gap-1.5" x-show="bottlenecks.length > 0">
                        <template x-for="(issue, bIdx) in bottlenecks" :key="'pa-bot-'+bIdx">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-amber-500/10 border border-amber-500/30 text-xs font-semibold text-amber-800 dark:text-amber-300">
                                <span x-text="issue"></span>
                                <button type="button" @click="bottlenecks.splice(bIdx, 1); performAutosave()" class="hover:text-rose-600 font-bold cursor-pointer">&times;</button>
                            </span>
                        </template>
                    </div>
                    <div x-show="bottlenecks.length === 0" class="text-[11px] text-[var(--hc-text-muted)] italic">
                        No operational bottlenecks logged for this shift.
                    </div>

                    {{-- Live 7-Day Recurrence Comparison Radar --}}
                    <template x-if="bottleneckTrends.length > 0">
                        <div class="pt-2.5 border-t border-[var(--hc-border)] space-y-1.5">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--hc-text-muted)]">
                                7-Day Recurrence &amp; Trend Radar (vs Previous 7 Days)
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <template x-for="tr in bottleneckTrends.slice(0, 5)" :key="'tr-'+tr.issue">
                                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[11px] border"
                                          :class="tr.trend === 'increasing' ? 'bg-rose-500/10 border-rose-500/30 text-rose-700 dark:text-rose-300 font-bold' : (tr.trend === 'decreasing' ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-700 dark:text-emerald-300' : 'bg-amber-500/10 border-amber-500/30 text-amber-700 dark:text-amber-300')">
                                        <span x-text="tr.issue"></span>
                                        <span class="font-mono" x-text="tr.current_count + '×'"></span>
                                        <span class="text-[10px]" x-text="tr.trend === 'increasing' ? ('↑ Increasing (vs ' + tr.previous_count + ')') : (tr.trend === 'decreasing' ? ('↓ Decreasing (vs ' + tr.previous_count + ')') : '● Recurring')"></span>
                                    </span>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- C.2 Refunds per Department --}}
                <div class="p-3.5 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface)] space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h4 class="text-xs font-bold text-[var(--hc-text)]">2. Service Refunds by Department</h4>
                            <p class="text-[11px] text-[var(--hc-text-muted)]">Tap any department to log one or multiple refund reasons with patient counts.</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-mono font-bold text-rose-600" x-text="'Total Refunds: ' + totalRefunds"></span>
                            <button type="button" @click="openRefundModal()" class="btn btn-primary btn-xs font-bold">
                                + Add Refund
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-5 gap-2">
                        <template x-for="dept in refundDepartmentsCatalog" :key="'pa-rdept-'+dept">
                            <button type="button"
                                    @click="openRefundModal(dept)"
                                    class="p-2.5 rounded-lg border text-left transition cursor-pointer hover:border-[var(--color-primary)]"
                                    :class="deptRefundTotal(dept) > 0 ? 'bg-rose-500/[0.06] border-rose-500/40' : 'bg-[var(--hc-surface-alt)] border-[var(--hc-border)]'">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold text-[var(--hc-text)]" x-text="dept"></span>
                                    <span class="font-mono font-bold text-sm"
                                          :class="deptRefundTotal(dept) > 0 ? 'text-rose-600' : 'text-[var(--hc-text-muted)]'"
                                          x-text="deptRefundTotal(dept)"></span>
                                </div>
                                <div class="text-[10px] text-[var(--hc-text-muted)] mt-1 truncate"
                                     x-text="refundsForDept(dept).length > 0 ? (refundsForDept(dept).length + ' reason(s)') : '+ Tap to add'"></div>
                            </button>
                        </template>
                    </div>

                    <template x-if="refunds.length > 0">
                        <div class="space-y-1 pt-2 border-t border-[var(--hc-border)]">
                            <template x-for="(ref, rIdx) in refunds" :key="'pa-reflist-'+rIdx">
                                <div class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded bg-[var(--hc-surface-alt)] text-xs">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <span class="px-2 py-0.5 rounded bg-[var(--color-primary)]/10 text-[var(--color-primary)] font-bold text-[10px] shrink-0" x-text="ref.department"></span>
                                        <span class="font-medium text-[var(--hc-text)] truncate" x-text="ref.reason"></span>
                                    </div>
                                    <div class="flex items-center gap-2 shrink-0">
                                        <span class="font-mono font-bold text-rose-600" x-text="ref.count + '×'"></span>
                                        <button type="button" @click="removeRefundAt(rIdx)" class="text-rose-500 hover:text-rose-700 font-bold cursor-pointer">&times;</button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
            </div>

            <div class="pt-4 mt-6 border-t-2 border-[var(--hc-text)] flex flex-col sm:flex-row items-center justify-between text-xs text-[var(--hc-text-muted)]">
                <div>
                    <div>Reception Lead Sign-Off: <strong class="text-[var(--hc-text)]" x-text="recLead"></strong></div>
                    <div class="text-[11px] font-mono mt-0.5">Footfall, Cancellations, Bottlenecks &amp; Refunds Reconciled</div>
                </div>
                <div class="text-right mt-2 sm:mt-0">
                    <div class="text-[var(--hc-success)] font-mono font-bold">RECEPTION AUDIT READY</div>
                </div>
            </div>
        </div>
    </div>

    {{-- ═══════════════════════════════════════════════════════════
         MODE B: MODERN GUIDED FORM VIEW
         ═══════════════════════════════════════════════════════════ --}}
    <div x-show="viewMode === 'guided'" x-cloak class="space-y-6">
        <div class="hc-card bg-[var(--hc-surface)] border border-[var(--hc-border)] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-md bg-[var(--hc-info)] text-white flex items-center justify-center font-bold text-sm shrink-0">
                    <i data-lucide="layout-list" class="w-5 h-5"></i>
                </div>
                <div>
                    <h2 class="text-base font-bold text-[var(--hc-text)]">Mode B — Fast Reception &amp; OPD Entry</h2>
                    <p class="text-xs text-[var(--hc-text-muted)]">Zero-typing popups &bull; Synchronized with Mode A (A4 Sheet)</p>
                </div>
            </div>
            <div class="flex items-center gap-2 text-xs">
                <span class="hc-badge hc-badge-brand"><span x-text="totalFootfall + ' Registered'"></span></span>
                <span class="hc-badge hc-badge-purple"><span x-text="totalCompletedConsultations + ' Completed'"></span></span>
                <button type="button" @click="viewMode = 'paper'" class="btn btn-secondary btn-xs">
                    <i data-lucide="file-text" class="w-3.5 h-3.5"></i>
                    <span>Switch to A4 View</span>
                </button>
            </div>
        </div>

        {{-- Guided Section A: New OPD + Outside --}}
        <div class="hc-card space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-[var(--hc-border)]">
                <div class="flex items-center gap-2">
                    <span class="hc-badge hc-badge-brand">SECTION A</span>
                    <h3 class="text-sm font-bold text-[var(--hc-text)]">Reception Registration &amp; Outside Walk-Ins</h3>
                </div>
                <div class="text-xs font-mono font-bold text-[var(--color-primary)]">
                    Total: <span x-text="totalFootfall"></span> Registered Patients
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="p-4 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] flex items-center justify-between gap-4">
                    <div>
                        <span class="text-xs font-bold block text-[var(--hc-success)]">1. New OPD Registration</span>
                        <p class="text-[11px] text-[var(--hc-text-muted)]">Registered clinic patients</p>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <button type="button" @click="newOpd = Math.max(0, parseInt(newOpd || 0) - 1)" class="w-8 h-8 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface)] text-sm font-bold cursor-pointer">-</button>
                        <input type="number" min="0" x-model.number="newOpd" class="hc-input text-center font-bold text-base w-20">
                        <button type="button" @click="newOpd = parseInt(newOpd || 0) + 1" class="w-8 h-8 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface)] text-sm font-bold cursor-pointer">+</button>
                    </div>
                </div>

                <div @click="openOutsideModal()"
                     class="p-4 rounded-xl border border-[var(--color-primary)]/35 bg-[var(--color-primary)]/[0.04] hover:bg-[var(--color-primary)]/[0.08] transition cursor-pointer space-y-2">
                    <div class="flex items-center justify-between">
                        <div>
                            <span class="text-xs font-bold text-[var(--color-primary)]">2. Outside Walk-Ins (Click to edit categories)</span>
                            <p class="text-[11px] text-[var(--hc-text-muted)]">Lab, X-ray, Circumcision, Ultrasound &amp; more</p>
                        </div>
                        <span class="text-2xl font-black font-mono text-[var(--color-primary)]" x-text="outsideTotal"></span>
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <template x-for="outItem in outsideBreakdown" :key="'gb-out-'+outItem.category">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-[var(--hc-surface)] border border-[var(--hc-border)]">
                                <span x-text="outItem.category"></span>: <strong class="font-mono" x-text="outItem.count"></strong>
                            </span>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        {{-- Guided Section B: Doctors Grid --}}
        <div class="hc-card space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-[var(--hc-border)]">
                <div class="flex items-center gap-2">
                    <span class="hc-badge hc-badge-purple">SECTION B</span>
                    <h3 class="text-sm font-bold text-[var(--hc-text)]">Doctor Consultations &amp; Cancellation Reasons</h3>
                </div>
                <div class="text-xs font-mono">
                    Completed: <strong class="text-emerald-600" x-text="totalCompletedConsultations"></strong>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                <template x-for="(doc, idx) in doctors" :key="'gb-doc-'+idx">
                    <div class="p-3.5 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] space-y-2.5">
                        <div class="flex items-center justify-between pb-1.5 border-b border-[var(--hc-border)]">
                            <span class="font-bold text-xs text-[var(--hc-text)]" x-text="doc.doctor"></span>
                            <span class="px-2 py-0.5 rounded-md bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 font-mono text-[11px] font-bold"
                                  x-text="'Completed: ' + docCompleted(doc)"></span>
                        </div>
                        <div class="flex items-center justify-between text-xs">
                            <span class="text-[var(--hc-text-muted)]">Booked:</span>
                            <div class="flex items-center gap-1">
                                <button type="button" @click="doc.booked = Math.max(0, parseInt(doc.booked || 0) - 1); syncDocCompleted(doc)" class="w-6 h-6 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] font-bold">-</button>
                                <input type="number" min="0" x-model.number="doc.booked" @input="syncDocCompleted(doc)" class="hc-input text-center font-bold text-xs w-14 py-0.5">
                                <button type="button" @click="doc.booked = parseInt(doc.booked || 0) + 1; syncDocCompleted(doc)" class="w-6 h-6 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] font-bold">+</button>
                            </div>
                        </div>
                        <div class="flex items-center justify-between text-xs">
                            <span class="text-rose-600 font-semibold">No-Show / Cancelled:</span>
                            <div class="flex items-center gap-1">
                                <button type="button" @click="doc.noshow = Math.max(0, parseInt(doc.noshow || 0) - 1); syncDocCompleted(doc)" class="w-6 h-6 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] font-bold">-</button>
                                <input type="number" min="0" :max="doc.booked" x-model.number="doc.noshow" @input="syncDocCompleted(doc)" class="hc-input text-center font-bold text-xs w-14 py-0.5">
                                <button type="button" @click="doc.noshow = Math.min(doc.booked, parseInt(doc.noshow || 0) + 1); syncDocCompleted(doc)" class="w-6 h-6 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] font-bold">+</button>
                            </div>
                        </div>
                        <div class="pt-1">
                            <button type="button" @click="openCancelModal(idx)" class="w-full py-1.5 rounded-lg border border-dashed border-[var(--color-primary)]/50 text-[11px] font-bold text-[var(--color-primary)] hover:bg-[var(--color-primary)]/10 cursor-pointer">
                                <span x-text="(doc.cancellation_reasons && doc.cancellation_reasons.length > 0) ? (doc.cancellation_reasons.length + ' Cancellation Reason(s)') : '+ Specify Cancellation Reason(s)'"></span>
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        {{-- Guided Section C: Bottlenecks + Refunds --}}
        <div class="hc-card space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-[var(--hc-border)]">
                <div class="flex items-center gap-2">
                    <span class="hc-badge hc-badge-warning">SECTION C</span>
                    <h3 class="text-sm font-bold text-[var(--hc-text)]">Operational Bottlenecks &amp; Refunds</h3>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div class="p-4 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-[var(--hc-text)]">Operational Bottlenecks</span>
                        <button type="button" @click="openBottleneckModal()" class="btn btn-secondary btn-xs">+ Select Issues</button>
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <template x-for="(issue, bIdx) in bottlenecks" :key="'gb-bot-'+bIdx">
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-500/10 border border-amber-500/30 text-xs font-semibold">
                                <span x-text="issue"></span>
                                <button type="button" @click="bottlenecks.splice(bIdx, 1); performAutosave()">&times;</button>
                            </span>
                        </template>
                        <span x-show="bottlenecks.length === 0" class="text-xs text-[var(--hc-text-muted)] italic">No issues logged</span>
                    </div>
                </div>

                <div class="p-4 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-[var(--hc-text)]">Department Refunds (<span class="text-rose-600 font-mono" x-text="totalRefunds"></span>)</span>
                        <button type="button" @click="openRefundModal()" class="btn btn-primary btn-xs">+ Add Refund</button>
                    </div>
                    <div class="grid grid-cols-3 sm:grid-cols-5 gap-1.5">
                        <template x-for="dept in refundDepartmentsCatalog" :key="'gb-rdept-'+dept">
                            <button type="button" @click="openRefundModal(dept)" class="p-2 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface)] text-center cursor-pointer hover:border-[var(--color-primary)]">
                                <div class="text-[11px] font-bold" x-text="dept"></div>
                                <div class="font-mono font-bold text-sm text-rose-600" x-text="deptRefundTotal(dept)"></div>
                            </button>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ═══════════════════════════════════════════════════════════
         POPUP 1: OUTSIDE WALK-INS CATEGORY BREAKDOWN
         ═══════════════════════════════════════════════════════════ --}}
    <div x-show="outsideModalOpen" x-cloak @keydown.escape.window="outsideModalOpen = false"
         class="fixed inset-0 z-50 bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-3">
        <div @click.outside="outsideModalOpen = false"
             class="w-full max-w-md rounded-2xl border border-[var(--hc-border)] bg-[var(--hc-surface)] shadow-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-[var(--hc-border)] bg-[var(--hc-surface-alt)] flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold text-[var(--hc-text)]">Outside Walk-Ins Breakdown</h3>
                    <p class="text-[11px] text-[var(--hc-text-muted)]">No physician consultation &bull; Excluded Pharmacy</p>
                </div>
                <span class="font-mono font-black text-base text-[var(--color-primary)]" x-text="'Total: ' + outsideTotal"></span>
            </div>
            <div class="p-5 space-y-3 max-h-[65vh] overflow-y-auto">
                <template x-for="(outItem, oIdx) in outsideBreakdown" :key="'m-out-'+oIdx">
                    <div class="flex items-center justify-between gap-3 p-2.5 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface-alt)]">
                        <span class="text-xs font-bold text-[var(--hc-text)]" x-text="outItem.category"></span>
                        <div class="flex items-center gap-1.5">
                            <button type="button" @click="outItem.count = Math.max(0, parseInt(outItem.count || 0) - 1); performAutosave()" class="w-7 h-7 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface)] font-bold cursor-pointer">-</button>
                            <input type="number" min="0" x-model.number="outItem.count" class="hc-input text-center font-bold text-sm w-16 py-1">
                            <button type="button" @click="outItem.count = parseInt(outItem.count || 0) + 1; performAutosave()" class="w-7 h-7 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface)] font-bold cursor-pointer">+</button>
                        </div>
                    </div>
                </template>

                <div class="pt-2 border-t border-[var(--hc-border)] flex items-center gap-2">
                    <input type="text"
                           x-model="newOutsideCategoryName"
                           @keydown.enter.prevent="addCustomOutsideCategory()"
                           class="hc-input text-xs flex-1"
                           placeholder="Add new outside category (auto-saved)...">
                    <button type="button" @click="addCustomOutsideCategory()" class="btn btn-secondary btn-xs">+ Add</button>
                </div>
            </div>
            <div class="px-5 py-3 border-t border-[var(--hc-border)] bg-[var(--hc-surface-alt)] flex justify-end">
                <button type="button" @click="outsideModalOpen = false; performAutosave()" class="btn btn-primary btn-sm font-bold">Done</button>
            </div>
        </div>
    </div>

    {{-- ═══════════════════════════════════════════════════════════
         POPUP 2: APPOINTMENT CANCELLATION REASONS (PER DOCTOR)
         ═══════════════════════════════════════════════════════════ --}}
    <div x-show="cancelModalOpen" x-cloak @keydown.escape.window="cancelModalOpen = false"
         class="fixed inset-0 z-50 bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-3">
        <div @click.outside="cancelModalOpen = false"
             class="w-full max-w-lg rounded-2xl border border-[var(--hc-border)] bg-[var(--hc-surface)] shadow-2xl overflow-hidden flex flex-col max-h-[88vh]">
            <div class="px-5 py-4 border-b border-[var(--hc-border)] bg-[var(--hc-surface-alt)] flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold text-[var(--hc-text)]" x-text="'Cancellation Reasons — ' + (activeCancelDoc?.doctor || '')"></h3>
                    <p class="text-[11px] text-[var(--hc-text-muted)]">Add one or multiple reasons with patient counts</p>
                </div>
                <span class="hc-badge hc-badge-danger font-mono text-xs" x-text="(activeCancelDoc ? docNoshow(activeCancelDoc) : 0) + ' Cancelled'"></span>
            </div>

            <div class="p-5 overflow-y-auto space-y-4 text-xs">
                {{-- Quick add row --}}
                <div class="p-3 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] space-y-2.5">
                    <label class="hc-label mb-0">Select Reason &amp; Patient Count</label>
                    <select x-model="cancelNewReason" class="hc-input hc-select text-xs font-semibold bg-[var(--hc-surface)]">
                        <template x-for="reason in cancellationReasonsCatalog" :key="'cr-opt-'+reason">
                            <option :value="reason" x-text="reason"></option>
                        </template>
                    </select>
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5">
                            <span class="text-[11px] font-semibold text-[var(--hc-text-muted)]">Count:</span>
                            <button type="button" @click="cancelNewCount = Math.max(1, parseInt(cancelNewCount || 1) - 1)" class="w-7 h-7 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface)] font-bold">-</button>
                            <input type="number" min="1" x-model.number="cancelNewCount" class="hc-input text-center font-bold text-xs w-14 py-1 bg-[var(--hc-surface)]">
                            <button type="button" @click="cancelNewCount = parseInt(cancelNewCount || 1) + 1" class="w-7 h-7 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface)] font-bold">+</button>
                        </div>
                        <button type="button" @click="addCancelReasonToDoc()" class="btn btn-primary btn-xs font-bold">+ Add Reason</button>
                    </div>

                    <div class="pt-1 flex items-center justify-between">
                        <button type="button" @click="cancelCustomReasonOpen = !cancelCustomReasonOpen" class="text-[11px] font-bold text-[var(--color-primary)] hover:underline cursor-pointer">
                            + Add custom cancellation reason
                        </button>
                    </div>
                    <div x-show="cancelCustomReasonOpen" x-cloak class="flex items-center gap-2 pt-1">
                        <input type="text" x-model="cancelCustomReasonInput" @keydown.enter.prevent="saveCustomCancelReason()" class="hc-input text-xs flex-1 bg-[var(--hc-surface)]" placeholder="Enter new reason (auto-saved to Settings)...">
                        <button type="button" @click="saveCustomCancelReason()" class="btn btn-secondary btn-xs">Save &amp; Add</button>
                    </div>
                </div>

                {{-- Logged list for this doctor --}}
                <div class="space-y-1.5">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--hc-text-muted)]">Logged Cancellations</div>
                    <template x-if="!activeCancelDoc || !(activeCancelDoc.cancellation_reasons || []).length">
                        <div class="p-4 text-center rounded-xl border border-dashed border-[var(--hc-border)] text-[var(--hc-text-muted)]">
                            No cancellation reasons added yet.
                        </div>
                    </template>
                    <template x-for="(cr, cIdx) in (activeCancelDoc?.cancellation_reasons || [])" :key="'m-cr-'+cIdx">
                        <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface-alt)]">
                            <span class="font-semibold text-[var(--hc-text)]" x-text="cr.reason"></span>
                            <div class="flex items-center gap-2 shrink-0">
                                <button type="button" @click="cr.count = Math.max(1, parseInt(cr.count || 1) - 1); syncDocNoshowFromReasons(activeCancelDoc); performAutosave()" class="w-6 h-6 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] font-bold">-</button>
                                <span class="font-mono font-bold text-rose-600 min-w-[1.5rem] text-center" x-text="cr.count"></span>
                                <button type="button" @click="cr.count = parseInt(cr.count || 1) + 1; syncDocNoshowFromReasons(activeCancelDoc); performAutosave()" class="w-6 h-6 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] font-bold">+</button>
                                <button type="button" @click="removeCancelReason(cancelModalDocIdx, cIdx)" class="text-rose-500 font-bold ml-1">&times;</button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <div class="px-5 py-3 border-t border-[var(--hc-border)] bg-[var(--hc-surface-alt)] flex justify-end">
                <button type="button" @click="cancelModalOpen = false" class="btn btn-primary btn-sm font-bold">Done</button>
            </div>
        </div>
    </div>

    {{-- ═══════════════════════════════════════════════════════════
         POPUP 3: OPERATIONAL BOTTLENECKS & INCIDENTS (NO COUNTS)
         ═══════════════════════════════════════════════════════════ --}}
    <div x-show="bottleneckModalOpen" x-cloak @keydown.escape.window="bottleneckModalOpen = false"
         class="fixed inset-0 z-50 bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-3">
        <div @click.outside="bottleneckModalOpen = false"
             class="w-full max-w-lg rounded-2xl border border-[var(--hc-border)] bg-[var(--hc-surface)] shadow-2xl overflow-hidden flex flex-col max-h-[85vh]">
            <div class="px-5 py-4 border-b border-[var(--hc-border)] bg-[var(--hc-surface-alt)] flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold text-[var(--hc-text)]">Operational Bottlenecks &amp; Incidents</h3>
                    <p class="text-[11px] text-[var(--hc-text-muted)]">Tap all issues experienced today (tracked for recurrence &amp; trend)</p>
                </div>
                <span class="hc-badge hc-badge-warning font-mono text-xs" x-text="bottlenecks.length + ' selected'"></span>
            </div>

            <div class="p-5 overflow-y-auto space-y-3 text-xs">
                <div class="space-y-1.5">
                    <template x-for="issue in bottleneckIssuesCatalog" :key="'m-bot-'+issue">
                        <button type="button"
                                @click="toggleBottleneck(issue)"
                                class="w-full text-left px-3.5 py-2.5 rounded-xl border flex items-center justify-between gap-2 transition cursor-pointer"
                                :class="bottlenecks.some(b => b.toLowerCase() === issue.toLowerCase())
                                    ? 'bg-amber-500/12 border-amber-500 text-amber-800 dark:text-amber-300 font-bold'
                                    : 'bg-[var(--hc-surface-alt)] border-[var(--hc-border)] text-[var(--hc-text)] hover:border-amber-500/40'">
                            <span x-text="issue"></span>
                            <span class="text-xs font-bold shrink-0" x-text="bottlenecks.some(b => b.toLowerCase() === issue.toLowerCase()) ? '✓' : '+'"></span>
                        </button>
                    </template>
                </div>

                <div class="pt-3 border-t border-[var(--hc-border)] flex items-center gap-2">
                    <input type="text" x-model="customBottleneckInput" @keydown.enter.prevent="addCustomBottleneck()" class="hc-input text-xs flex-1" placeholder="Add another bottleneck issue (auto-saved)...">
                    <button type="button" @click="addCustomBottleneck()" class="btn btn-secondary btn-xs">+ Add Issue</button>
                </div>
            </div>

            <div class="px-5 py-3 border-t border-[var(--hc-border)] bg-[var(--hc-surface-alt)] flex justify-end">
                <button type="button" @click="bottleneckModalOpen = false" class="btn btn-primary btn-sm font-bold">Done</button>
            </div>
        </div>
    </div>

    {{-- ═══════════════════════════════════════════════════════════
         POPUP 4: SERVICE REFUNDS PER DEPARTMENT & MULTIPLE REASONS
         ═══════════════════════════════════════════════════════════ --}}
    <div x-show="refundModalOpen" x-cloak @keydown.escape.window="refundModalOpen = false"
         class="fixed inset-0 z-50 bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-3">
        <div @click.outside="refundModalOpen = false"
             class="w-full max-w-lg rounded-2xl border border-[var(--hc-border)] bg-[var(--hc-surface)] shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">
            <div class="px-5 py-4 border-b border-[var(--hc-border)] bg-[var(--hc-surface-alt)] flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold text-[var(--hc-text)]">Departmental Refunds Register</h3>
                    <p class="text-[11px] text-[var(--hc-text-muted)]">Select department, reason &amp; number of refunds (multiple reasons allowed)</p>
                </div>
                <span class="font-mono font-black text-sm text-rose-600" x-text="totalRefunds + ' Total'"></span>
            </div>

            <div class="p-5 overflow-y-auto space-y-4 text-xs">
                {{-- Department tabs --}}
                <div class="flex flex-wrap gap-1.5">
                    <template x-for="dept in refundDepartmentsCatalog" :key="'m-rdept-'+dept">
                        <button type="button"
                                @click="refundActiveDept = dept"
                                class="px-3 py-1.5 rounded-xl border text-xs font-bold flex items-center gap-1.5 cursor-pointer transition"
                                :class="refundActiveDept === dept
                                    ? 'bg-[var(--color-primary)] text-white border-[var(--color-primary)]'
                                    : 'bg-[var(--hc-surface-alt)] text-[var(--hc-text)] border-[var(--hc-border)]'">
                            <span x-text="dept"></span>
                            <span class="font-mono text-[10px] px-1.5 py-0.2 rounded-full"
                                  :class="refundActiveDept === dept ? 'bg-white/20 text-white' : 'bg-[var(--hc-surface)] text-rose-600'"
                                  x-text="deptRefundTotal(dept)"></span>
                        </button>
                    </template>
                </div>

                {{-- Add Refund Row --}}
                <div class="p-3.5 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] space-y-2.5">
                    <label class="hc-label mb-0" x-text="'Add Refund for ' + refundActiveDept"></label>
                    <select x-model="refundSelectedReason" class="hc-input hc-select text-xs font-semibold bg-[var(--hc-surface)]">
                        <template x-for="reason in refundReasonsCatalog" :key="'ref-opt-'+reason">
                            <option :value="reason" x-text="reason"></option>
                        </template>
                    </select>
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5">
                            <span class="text-[11px] font-semibold text-[var(--hc-text-muted)]">Refunds Count:</span>
                            <button type="button" @click="refundSelectedCount = Math.max(1, parseInt(refundSelectedCount || 1) - 1)" class="w-7 h-7 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface)] font-bold">-</button>
                            <input type="number" min="1" x-model.number="refundSelectedCount" class="hc-input text-center font-bold text-xs w-14 py-1 bg-[var(--hc-surface)]">
                            <button type="button" @click="refundSelectedCount = parseInt(refundSelectedCount || 1) + 1" class="w-7 h-7 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface)] font-bold">+</button>
                        </div>
                        <button type="button" @click="addRefundEntry()" class="btn btn-primary btn-xs font-bold">+ Add Refund Entry</button>
                    </div>

                    <div class="pt-1">
                        <button type="button" @click="refundCustomReasonOpen = !refundCustomReasonOpen" class="text-[11px] font-bold text-[var(--color-primary)] hover:underline cursor-pointer">
                            + Add custom refund reason
                        </button>
                    </div>
                    <div x-show="refundCustomReasonOpen" x-cloak class="flex items-center gap-2 pt-1">
                        <input type="text" x-model="refundCustomReasonInput" @keydown.enter.prevent="saveCustomRefundReason()" class="hc-input text-xs flex-1 bg-[var(--hc-surface)]" placeholder="Enter new refund reason (auto-saved)...">
                        <button type="button" @click="saveCustomRefundReason()" class="btn btn-secondary btn-xs">Save &amp; Add</button>
                    </div>
                </div>

                {{-- Current Refunds for Selected Department --}}
                <div class="space-y-1.5">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--hc-text-muted)]" x-text="refundActiveDept + ' Refunds Logged'"></div>
                    <template x-if="refundsForDept(refundActiveDept).length === 0">
                        <div class="p-4 text-center rounded-xl border border-dashed border-[var(--hc-border)] text-[var(--hc-text-muted)]">
                            No refunds logged for <span x-text="refundActiveDept"></span>.
                        </div>
                    </template>
                    <template x-for="entry in refundsForDept(refundActiveDept)" :key="'m-refrow-'+entry.idx">
                        <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface-alt)]">
                            <span class="font-semibold text-[var(--hc-text)]" x-text="entry.item.reason"></span>
                            <div class="flex items-center gap-2 shrink-0">
                                <button type="button" @click="entry.item.count = Math.max(1, parseInt(entry.item.count || 1) - 1); performAutosave()" class="w-6 h-6 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] font-bold">-</button>
                                <span class="font-mono font-bold text-rose-600 min-w-[1.5rem] text-center" x-text="entry.item.count"></span>
                                <button type="button" @click="entry.item.count = parseInt(entry.item.count || 1) + 1; performAutosave()" class="w-6 h-6 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] font-bold">+</button>
                                <button type="button" @click="removeRefundAt(entry.idx)" class="text-rose-500 font-bold ml-1">&times;</button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <div class="px-5 py-3 border-t border-[var(--hc-border)] bg-[var(--hc-surface-alt)] flex justify-end">
                <button type="button" @click="refundModalOpen = false" class="btn btn-primary btn-sm font-bold">Done</button>
            </div>
        </div>
    </div>

    {{-- ═══════════════════════════════════════════════════════════
         A4 CLINICAL REPORT PREVIEW & VERIFICATION APPROVAL MODAL
         ═══════════════════════════════════════════════════════════ --}}
    <div x-show="openA4Preview" x-cloak
         class="fixed inset-0 bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-2 sm:p-4 z-50 text-left">
        <div @click.away="openA4Preview = false"
             class="bg-[var(--hc-surface)] rounded-xl max-w-5xl w-full border border-[var(--hc-border)] shadow-2xl flex flex-col max-h-[92vh]">
            <div class="px-6 py-4 bg-[var(--hc-surface)] border-b border-[var(--hc-border)] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shrink-0">
                <div>
                    <span class="hc-badge hc-badge-brand font-mono">FORM: ANL-REC-05</span>
                    <h2 class="text-base font-bold text-[var(--hc-text)] mt-1">
                        Reception &amp; OPD Verification &amp; Final Approval
                    </h2>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" @click="openA4Preview = false" class="btn btn-secondary btn-sm">Back to Edit</button>
                    <button type="button" @click="submitAndApprove()" :disabled="alreadySubmitted" data-submitted-frozen="1"
                            class="btn btn-primary btn-sm font-bold"
                            :class="alreadySubmitted ? 'opacity-50 cursor-not-allowed' : ''"
                            x-text="alreadySubmitted ? 'Already Submitted (Frozen)' : 'Approve & Submit Official Report'">Approve &amp; Submit Official Report</button>
                </div>
            </div>

            <div class="p-4 sm:p-6 overflow-y-auto bg-[var(--hc-surface-alt)] flex-1">
                <div class="paper-container">
                    <div class="paper-sheet shadow-md">
                        <div class="p-4 border-b border-[var(--hc-border)] space-y-2">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-xs uppercase tracking-wider text-[var(--hc-text)]">SECTION A: NEW OPD &amp; OUTSIDE WALK-INS</span>
                                <span class="font-mono text-xs font-bold text-[var(--color-primary)]" x-text="'Total: ' + totalFootfall + ' Registered'"></span>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 text-xs">
                                <div class="p-2.5 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)]">
                                    <span class="text-[10px] text-[var(--hc-text-muted)] block">New OPD Registrations</span>
                                    <span class="font-bold text-base font-mono text-[var(--hc-success)]" x-text="newOpd"></span>
                                </div>
                                <div class="p-2.5 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] col-span-1 sm:col-span-2">
                                    <span class="text-[10px] text-[var(--hc-text-muted)] block">Outside Walk-Ins (<strong x-text="outsideTotal"></strong> Total)</span>
                                    <div class="flex flex-wrap gap-1.5 mt-1">
                                        <template x-for="outItem in outsideBreakdown" :key="'prev-out-'+outItem.category">
                                            <span class="px-2 py-0.5 rounded bg-[var(--hc-surface)] border border-[var(--hc-border)] font-mono text-[11px]"
                                                  x-text="outItem.category + ': ' + outItem.count"></span>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 divide-y md:divide-y-0 md:divide-x border-b border-[var(--hc-border)]">
                            <div class="p-4 space-y-2">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-xs uppercase tracking-wider text-[var(--hc-text)]">SECTION B: DOCTOR CONSULTATIONS</span>
                                    <span class="font-mono text-xs font-bold text-[var(--hc-success)]" x-text="totalCompletedConsultations + ' Completed'"></span>
                                </div>
                                <div class="space-y-1 text-xs">
                                    <template x-for="doc in doctors" :key="'prev-doc-'+doc.doctor">
                                        <div class="py-1 border-b border-dashed border-[var(--hc-border)]">
                                            <div class="flex items-center justify-between">
                                                <span class="font-medium text-[var(--hc-text)]" x-text="doc.doctor"></span>
                                                <div class="font-mono text-xs">
                                                    <span x-text="docBooked(doc) + ' bkd'"></span> &bull;
                                                    <span class="text-[var(--hc-success)] font-bold" x-text="docCompleted(doc) + ' done'"></span> &bull;
                                                    <span class="text-rose-600" x-text="docNoshow(doc) + ' cancel'"></span>
                                                </div>
                                            </div>
                                            <template x-if="(doc.cancellation_reasons || []).length > 0">
                                                <div class="text-[10px] text-rose-600 mt-0.5"
                                                     x-text="(doc.cancellation_reasons || []).map(r => r.count + '× ' + r.reason).join(' · ')"></div>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <div class="p-4 space-y-3 text-xs">
                                <span class="font-bold text-xs uppercase tracking-wider text-[var(--hc-text)] block">SECTION C: BOTTLENECKS &amp; REFUNDS</span>
                                <div>
                                    <div class="font-bold text-[var(--hc-text)] mb-1">Operational Bottlenecks (<span x-text="bottlenecks.length"></span>)</div>
                                    <div class="flex flex-wrap gap-1">
                                        <template x-for="b in bottlenecks" :key="'prev-b-'+b">
                                            <span class="px-2 py-0.5 rounded bg-amber-500/10 text-amber-700 text-[10px] font-semibold" x-text="b"></span>
                                        </template>
                                        <span x-show="bottlenecks.length === 0" class="text-[var(--hc-text-muted)] italic">None logged</span>
                                    </div>
                                </div>
                                <div>
                                    <div class="font-bold text-[var(--hc-text)] mb-1">Department Refunds (<span class="text-rose-600" x-text="totalRefunds"></span>)</div>
                                    <div class="space-y-1">
                                        <template x-for="(ref, idx) in refunds" :key="'prev-r-'+idx">
                                            <div class="flex justify-between text-[11px] bg-[var(--hc-surface-alt)] px-2 py-1 rounded">
                                                <span><strong x-text="ref.department"></strong>: <span x-text="ref.reason"></span></span>
                                                <span class="font-mono font-bold text-rose-600" x-text="ref.count"></span>
                                            </div>
                                        </template>
                                        <span x-show="refunds.length === 0" class="text-[var(--hc-text-muted)] italic">Zero refunds logged</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="px-6 py-3.5 bg-[var(--hc-surface)] border-t border-[var(--hc-border)] flex items-center justify-end gap-2 shrink-0 text-xs">
                <button type="button" @click="openA4Preview = false" class="btn btn-secondary">Edit Form</button>
                <button type="button" @click="saveDraft()" class="btn btn-secondary">Save as Draft</button>
                <button type="button" @click="submitAndApprove()" :disabled="alreadySubmitted" data-submitted-frozen="1"
                        class="btn btn-primary font-bold"
                        :class="alreadySubmitted ? 'opacity-50 cursor-not-allowed' : ''"
                        x-text="alreadySubmitted ? 'Already Submitted (Frozen)' : 'Approve & Submit Official Report'">Approve &amp; Submit Official Report</button>
            </div>
        </div>
    </div>
</div>
@endsection
