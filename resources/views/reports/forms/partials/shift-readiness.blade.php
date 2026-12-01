@php
    $readinessDept = $departmentSlug ?? 'inpatient';
@endphp

<div class="relative" data-freeze-exempt="true"
     x-data="{
        readinessOpen: false,
        readinessItems() {
            const dept = '{{ $readinessDept }}';
            if (dept === 'inpatient') {
                const formulaOk = Boolean(this.isCensusBalanced) && Number(this.calculatedEndingF || 0) >= 0;
                const newbornOk = Number(this.totalLiveBirths || 0) === Number(this.totalDeliveries || 0);
                const auditOk = Boolean(this.allAuditChecksConfirmed);
                const prevOk = !Boolean(this.isPreviousCensusConflict);
                const erOk = !Boolean(this.isErAdmittedConflict);
                return [
                    {
                        label: 'Census Formula [A+B-C-E=F]',
                        ok: formulaOk,
                        detail: formulaOk ? ('Balanced (= ' + this.currentCensusF + ')') : ('Expected ' + this.calculatedEndingF + ' vs ' + this.currentCensusF),
                    },
                    {
                        label: 'Newborn Split (M+F == Deliveries)',
                        ok: newbornOk,
                        detail: this.totalLiveBirths + ' of ' + this.totalDeliveries + ' deliveries',
                    },
                    {
                        label: 'Mandatory Audit Boxes (4/4)',
                        ok: auditOk,
                        detail: this.confirmedAuditCheckCount + '/4 confirmed',
                    },
                    {
                        label: 'Yesterday [=F] Handover Match',
                        ok: prevOk,
                        detail: this.hasYesterdayIpdReport ? (prevOk ? ('Synced (' + this.yesterdayIpdClosingF + ')') : ('[A]=' + this.censusA + ' vs Yesterday=' + this.yesterdayIpdClosingF)) : 'No prior day log',
                    },
                    {
                        label: 'E.R -> IPD Transfer Match',
                        ok: erOk,
                        detail: this.hasErReport ? (erOk ? ('Synced (' + this.erAdmittedIpd + ')') : ('IPD=' + this.admittedFromEr + ' vs ER=' + this.erAdmittedIpd)) : 'Awaiting E.R log',
                    },
                ];
            }
            if (dept === 'laboratory') {
                const outsideOk = !Boolean(this.isOutsideWalkinConflict);
                const incompleteCnt = (this.incompleteTests || []).length;
                const testsOk = Number(this.totalLabPatients || 0) === 0 || Number(this.totalLabTests || 0) >= Number(this.totalLabPatients || 0);
                const calLen = (this.calibrations || []).length;
                const qcOk = calLen === 0 || Number(this.qcPassedCount || 0) === calLen;
                return [
                    {
                        label: 'Reception Outside Walk-In Match',
                        ok: outsideOk,
                        detail: this.hasReceptionReport ? (outsideOk ? ('Synced (' + this.walkinPts + ')') : ('Lab=' + this.walkinPts + ' vs Rec=' + this.receptionOutsideLab)) : 'No Reception log',
                    },
                    {
                        label: 'Incomplete Tests Resolved',
                        ok: incompleteCnt === 0,
                        detail: incompleteCnt === 0 ? '0 pending tests' : (incompleteCnt + ' incomplete'),
                    },
                    {
                        label: 'Tests vs Patients Sanity',
                        ok: testsOk,
                        detail: this.totalLabTests + ' tests / ' + this.totalLabPatients + ' pts',
                    },
                    {
                        label: 'QC Calibrations Passed',
                        ok: qcOk,
                        detail: calLen > 0 ? (this.qcPassedCount + '/' + calLen + ' passed') : 'No logs added',
                    },
                ];
            }
            if (dept === 'pharmacy') {
                const docList = Array.isArray(this.doctors) ? this.doctors : [];
                const docServed = docList.reduce((s, d) => s + Math.max(0, parseInt(d?.served_rx || 0)), 0);
                const docUnserved = docList.reduce((s, d) => s + Math.max(0, parseInt(d?.unserved_rx || 0)), 0);
                const insideVal = Math.max(0, parseInt(this.insideRx || 0));
                const unservedVal = Math.max(0, parseInt(this.totalUnservedPatients || 0));
                const leadOk = Boolean(String(this.pharmacist || '').trim()) && Boolean(String(this.shift || '').trim());
                return [
                    {
                        label: 'Doctor Served Rx vs Hospital Inside Rx',
                        ok: docServed === insideVal,
                        detail: 'Doctors ' + docServed + ' vs Inside ' + insideVal,
                    },
                    {
                        label: 'Doctor Unserved vs Section C Root Causes',
                        ok: docUnserved === unservedVal,
                        detail: 'Doctors ' + docUnserved + ' vs Causes ' + unservedVal,
                    },
                    {
                        label: 'Shift & Duty Pharmacist Assigned',
                        ok: leadOk,
                        detail: (this.pharmacist || 'Unassigned') + ' • ' + (this.shift || 'No Shift'),
                    },
                ];
            }
            if (dept === 'reception') {
                const booked = Number(this.totalBookedConsultations || 0);
                const accounted = Number(this.totalCompletedConsultations || 0) + Number(this.totalNoshowConsultations || 0);
                const docsOk = booked === accounted;
                const leadOk = Boolean(String(this.recLead || '').trim()) && Boolean(String(this.shift || '').trim());
                return [
                    {
                        label: 'Consultations Reconciled (Booked = Done + No-Show)',
                        ok: docsOk,
                        detail: booked + ' booked vs ' + accounted + ' accounted',
                    },
                    {
                        label: 'Shift & Reception Lead Assigned',
                        ok: leadOk,
                        detail: (this.recLead || 'Unassigned') + ' • ' + (this.shift || 'No Shift'),
                    },
                ];
            }
            if (dept === 'emergency') {
                const arrivals = Number(this.totalErCases || 0);
                const dispSum = Math.max(0, parseInt(this.admittedToIpd || 0))
                    + Math.max(0, parseInt(this.obsWard || 0))
                    + Math.max(0, parseInt(this.dischargedStable || 0))
                    + Math.max(0, parseInt(this.referredOut || 0))
                    + Math.max(0, parseInt(this.lama || 0))
                    + Math.max(0, parseInt(this.diedInErCount || 0));
                const genderSum = Number(this.totalGender || 0);
                const ageSum = Math.max(0, parseInt(this.under5 || 0))
                    + Math.max(0, parseInt(this.age5to17 || 0))
                    + Math.max(0, parseInt(this.age18to59 || 0))
                    + Math.max(0, parseInt(this.age60plus || 0));
                const leadOk = Boolean(String(this.erLead || '').trim()) && Boolean(String(this.shift || '').trim());
                return [
                    {
                        label: 'Arrivals Match Dispositions',
                        ok: arrivals === dispSum,
                        detail: arrivals + ' arrivals vs ' + dispSum + ' dispositions',
                    },
                    {
                        label: 'Gender Split Equals Total Cases',
                        ok: genderSum === arrivals,
                        detail: genderSum + ' M/F vs ' + arrivals + ' cases',
                    },
                    {
                        label: 'Age Brackets Equal Total Cases',
                        ok: ageSum === arrivals,
                        detail: ageSum + ' ages vs ' + arrivals + ' cases',
                    },
                    {
                        label: 'Shift & E.R Lead Assigned',
                        ok: leadOk,
                        detail: (this.erLead || 'Unassigned') + ' • ' + (this.shift || 'No Shift'),
                    },
                ];
            }
            return [];
        },
        readinessPendingCount() {
            return this.readinessItems().filter(item => !item.ok).length;
        },
     }"
     @keydown.escape.window="readinessOpen = false">
    <button type="button"
            data-freeze-exempt="true"
            @click="readinessOpen = !readinessOpen; $nextTick(() => window.lucide?.createIcons())"
            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded border text-[11px] font-bold transition cursor-pointer"
            :class="readinessPendingCount() === 0
                ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border-emerald-500/30 hover:bg-emerald-500/20'
                : 'bg-amber-500/10 text-amber-700 dark:text-amber-300 border-amber-500/30 hover:bg-amber-500/20'"
            title="Live Shift Readiness Pre-Submit Checklist">
        <i :data-lucide="readinessPendingCount() === 0 ? 'shield-check' : 'clipboard-check'" class="w-3.5 h-3.5 shrink-0"></i>
        <span x-text="readinessPendingCount() === 0 ? 'Ready to Submit' : (readinessPendingCount() + ' Check' + (readinessPendingCount() === 1 ? '' : 's') + ' Pending')"></span>
    </button>

    <div x-show="readinessOpen"
         x-cloak
         @click.outside="readinessOpen = false"
         class="absolute right-0 mt-2 w-80 z-50 bg-white dark:bg-slate-900 rounded-xl shadow-xl border border-slate-200 dark:border-slate-700 p-3 space-y-2 text-xs">
        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2">
            <span class="font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                <i data-lucide="list-checks" class="w-3.5 h-3.5 text-brand-primary"></i>
                <span>Shift Readiness Checklist</span>
            </span>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                  :class="readinessPendingCount() === 0 ? 'bg-emerald-500/10 text-emerald-600' : 'bg-amber-500/10 text-amber-600'"
                  x-text="readinessPendingCount() === 0 ? 'All Passed' : (readinessPendingCount() + ' Pending')"></span>
        </div>

        <div class="space-y-1.5">
            <template x-for="(item, idx) in readinessItems()" :key="idx">
                <div class="flex items-start justify-between gap-2 p-2 rounded-lg border text-[11px]"
                     :class="item.ok
                        ? 'border-emerald-500/20 bg-emerald-500/5 text-emerald-800 dark:text-emerald-200'
                        : 'border-amber-500/30 bg-amber-500/10 text-amber-900 dark:text-amber-200'">
                    <div class="flex items-start gap-1.5 min-w-0">
                        <span class="font-bold shrink-0" x-text="item.ok ? '✓' : '!'"></span>
                        <div class="min-w-0">
                            <div class="font-semibold leading-snug" x-text="item.label"></div>
                            <div class="text-[10px] font-mono opacity-80 mt-0.5" x-text="item.detail"></div>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>
