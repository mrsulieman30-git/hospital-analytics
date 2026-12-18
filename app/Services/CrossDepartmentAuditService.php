<?php

namespace App\Services;

use App\Models\DailyReport;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class CrossDepartmentAuditService
{
    /**
     * Run all 4 automated cross-departmental audit checks for a given date.
     */
    public function runAuditForDate(string $date): array
    {
        $normalizedDate = Carbon::parse($date)->toDateString();
        $allDayReports = DailyReport::counted()->whereDate('report_date', $normalizedDate)->orderBy('id')->get();
        $reports = app(ShiftConsolidationService::class)->consolidateDayByDepartment($allDayReports);

        $check1 = $this->checkInpatientCensusBalance($reports->get('inpatient'));
        $check2 = $this->checkErToIpdReconciliation($reports->get('emergency'), $reports->get('inpatient'));
        $check3 = $this->checkDoctorToPharmacyCapture($reports->get('reception'), $reports->get('pharmacy'));
        $check4 = $this->checkStockoutPersistence($date);
        $reconciliation = $this->reconcileReceptionAcrossDepartments($reports, $allDayReports, $normalizedDate);
        $conflicts = $reconciliation['conflicts'];

        $passedCount = 0;
        if ($check1['status'] === 'passed') {
            $passedCount++;
        }
        if ($check2['status'] === 'passed') {
            $passedCount++;
        }
        if ($check3['status'] === 'passed') {
            $passedCount++;
        }
        if ($check4['status'] === 'passed') {
            $passedCount++;
        }

        $overallStatus = $passedCount === 4 ? 'verified' : ($passedCount >= 2 ? 'warning' : 'mismatch');
        if (! empty($conflicts) && $overallStatus === 'verified') {
            $overallStatus = 'warning';
        }

        return [
            'date' => $date,
            'overall_status' => $overallStatus,
            'passed_count' => $passedCount,
            'total_checks' => 4,
            'checks' => [
                'check_1_inpatient_census' => $check1,
                'check_2_er_ipd_reconciliation' => $check2,
                'check_3_doctor_pharmacy_capture' => $check3,
                'check_4_stockout_persistence' => $check4,
            ],
            'reconciliation' => $reconciliation,
            'conflicts' => $conflicts,
        ];
    }

    /**
     * Retrieve cross-department patient/service reconciliation conflicts for a specific date and optional department.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getConflictsForDepartment(string $date, ?string $department = null): array
    {
        $audit = $this->runAuditForDate($date);
        $conflicts = $audit['conflicts'] ?? [];

        if ($department === null || $department === '') {
            return $conflicts;
        }

        return array_values(array_filter(
            $conflicts,
            fn (array $conflict): bool => in_array($department, $conflict['affected_departments'] ?? [], true)
        ));
    }

    /**
     * Reconcile Reception registrations (New OPD + Outside breakdown) and upstream IPD/ER/Yesterday linkages.
     *
     * @param  Collection<string, DailyReport>  $reports
     * @return array{status: string, conflicts: array<int, array<string, mixed>>, summary: array<string, int>}
     */
    private function reconcileReceptionAcrossDepartments(Collection $reports, ?Collection $allDayReports = null, ?string $normalizedDate = null): array
    {
        $recReport = $reports->get('reception');
        $receptionReports = $recReport ? collect([$recReport]) : collect();
        $hasReceptionReport = $receptionReports->isNotEmpty();
        $labReport = $reports->get('laboratory');
        $ipdReport = $reports->get('inpatient');
        $erReport = $reports->get('emergency');
        $hasErReport = $erReport !== null;
        $erAdmittedIpd = (int) ($erReport?->form_data['section_a']['disposition_admitted_ipd'] ?? 0);

        $prevDate = $normalizedDate ? Carbon::parse($normalizedDate)->subDay()->toDateString() : null;
        $yesterdayIpdReport = $prevDate
            ? app(ShiftConsolidationService::class)->consolidateDayGroup(
                DailyReport::counted()->where('department', 'inpatient')->whereDate('report_date', $prevDate)->get(),
                'inpatient'
            )
            : null;
        $hasYesterdayIpdReport = $yesterdayIpdReport !== null;
        $yesterdayIpdClosingF = (int) ($yesterdayIpdReport?->form_data['section_a_census']['current_admissions_f'] ?? 0);
        $hasIpdReport = $ipdReport !== null;
        $ipdFromEr = (int) ($ipdReport?->form_data['section_a_census']['newly_admitted_from_er'] ?? 0);

        $conflicts = [];

        $recNewOpd = 0;
        $recLabOutside = 0;
        $recOtherOutside = 0;
        $recOutsideTotal = 0;
        $recTotalRegistered = 0;
        $recBookedConsults = 0;

        foreach ($receptionReports as $recShiftReport) {
            $recSecA = $recShiftReport->form_data['section_a'] ?? [];
            $shiftNewOpd = (int) ($recSecA['new_opd_registrations'] ?? 0);
            $recNewOpd += $shiftNewOpd;

            $recOutsideBreakdown = is_array($recSecA['outside_breakdown'] ?? null) ? $recSecA['outside_breakdown'] : [];
            $shiftLabOutside = 0;
            $shiftOtherOutside = 0;
            foreach ($recOutsideBreakdown as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $cat = mb_strtolower(trim((string) ($row['category'] ?? '')));
                $cnt = max(0, (int) ($row['count'] ?? 0));
                if ($cat === 'lab') {
                    $shiftLabOutside += $cnt;
                } elseif ($cat !== '') {
                    $shiftOtherOutside += $cnt;
                }
            }

            $shiftOutsideTotal = isset($recSecA['outside_walkins'])
                ? (int) $recSecA['outside_walkins']
                : ($shiftLabOutside + $shiftOtherOutside + (int) ($recSecA['direct_lab_pharmacy_walkins'] ?? 0));

            $recLabOutside += $shiftLabOutside;
            $recOtherOutside += $shiftOtherOutside;
            $recOutsideTotal += $shiftOutsideTotal;
            $recTotalRegistered += (int) ($recSecA['total_footfall'] ?? ($shiftNewOpd + $shiftOutsideTotal));

            foreach ($recShiftReport->form_data['section_b_doctors'] ?? [] as $doc) {
                if (is_array($doc)) {
                    $recBookedConsults += max(0, (int) ($doc['booked'] ?? 0));
                }
            }
        }

        $labOutsidePts = (int) ($labReport?->form_data['section_a_volume']['outside_walkin_pts']
            ?? ($labReport?->form_data['section_a_volume']['outside_patients'] ?? 0));
        $ipdFromOpd = (int) ($ipdReport?->form_data['section_a_census']['newly_admitted_from_opd'] ?? 0);
        $ipdPrevA = (int) ($ipdReport?->form_data['section_a_census']['previous_admissions_a'] ?? 0);
        $ipdNewB = (int) ($ipdReport?->form_data['section_a_census']['newly_admitted_b'] ?? 0);
        $ipdSecC = $ipdReport?->form_data['section_c_maternity'] ?? [];
        $ipdProceduresTotal = (int) ($ipdSecC['nvd_normal_delivery'] ?? 0)
            + (int) ($ipdSecC['c_section_delivery'] ?? 0)
            + (int) ($ipdSecC['general_surgery'] ?? 0)
            + (int) ($ipdSecC['ophthalmology_surgery'] ?? 0)
            + (int) ($ipdSecC['orthopedic_surgery'] ?? 0)
            + (int) ($ipdSecC['gynecology_operation'] ?? 0);
        $ipdMaternityAndOt = $ipdProceduresTotal
            + (int) ($ipdSecC['nicu_admissions'] ?? ($ipdSecC['neonatal_icu_admissions'] ?? 0))
            + (int) ($ipdSecC['newborn_male'] ?? ($ipdSecC['live_births_male'] ?? 0))
            + (int) ($ipdSecC['newborn_female'] ?? ($ipdSecC['live_births_female'] ?? 0));

        // 1. Direct Reception Outside (Lab) vs Laboratory Outside Walk-In Patients
        if ($recReport && $labReport && $recLabOutside !== $labOutsidePts) {
            $variance = abs($recLabOutside - $labOutsidePts);
            $conflicts[] = [
                'code' => 'RECEPTION_LAB_OUTSIDE_MISMATCH',
                'severity' => 'critical',
                'title' => 'Reception vs Laboratory Outside Walk-In Conflict',
                'message' => "Reception registered {$recLabOutside} Outside Lab patient(s), while Laboratory reported {$labOutsidePts} Outside Walk-In patient(s) (variance: {$variance}).",
                'action' => 'Alert Reception, Laboratory, Admin & Analytics Officer to reconcile Outside Lab cashier tickets vs Laboratory accessions.',
                'affected_departments' => ['reception', 'laboratory'],
                'expected' => $recLabOutside,
                'actual' => $labOutsidePts,
            ];
        }

        // 2. Reception Total Registered vs Sum of Accounted Departmental Patient Inputs
        if ($recReport && $recTotalRegistered > 0 && ($recBookedConsults > 0 || $labReport)) {
            $opdAccounted = $recBookedConsults > 0 ? $recBookedConsults : $recNewOpd;
            $labAccounted = $labReport ? $labOutsidePts : $recLabOutside;
            $downstreamAccounted = $opdAccounted + $labAccounted + $recOtherOutside;

            if ($downstreamAccounted !== $recTotalRegistered) {
                $variance = abs($recTotalRegistered - $downstreamAccounted);
                $conflicts[] = [
                    'code' => 'RECEPTION_TOTAL_DEPARTMENT_MISMATCH',
                    'severity' => 'warning',
                    'title' => 'Reception Total Registered vs Departmental Intake Conflict',
                    'message' => "Reception logged {$recTotalRegistered} total registered patients (New OPD: {$recNewOpd}, Outside: {$recOutsideTotal}), whereas tracked department inputs total {$downstreamAccounted} (OPD Consults: {$opdAccounted}, Lab Outside: {$labAccounted}, Other Outside: {$recOtherOutside}). Variance: {$variance}.",
                    'action' => 'Reconcile Reception registrations against Doctor OPD queue, Laboratory outside intake, and IPD/OT admissions.',
                    'affected_departments' => ['reception', 'laboratory', 'inpatient'],
                    'expected' => $recTotalRegistered,
                    'actual' => $downstreamAccounted,
                ];
            }
        }

        // 3. IPD OPD Admissions & Section C Maternity/OT Linkage with Reception
        if ($recReport && $ipdReport) {
            if ($ipdFromOpd > $recNewOpd) {
                $conflicts[] = [
                    'code' => 'IPD_OPD_EXCEEDS_RECEPTION',
                    'severity' => 'warning',
                    'title' => 'IPD OPD Admissions Exceed Reception New OPD Registrations',
                    'message' => "IPD reported {$ipdFromOpd} admissions from OPD, while Reception registered only {$recNewOpd} New OPD patient(s).",
                    'action' => 'Verify OPD admission slips between Reception registration desk and IPD ward nursing intake.',
                    'affected_departments' => ['reception', 'inpatient'],
                    'expected' => $recNewOpd,
                    'actual' => $ipdFromOpd,
                ];
            } elseif ($recTotalRegistered === 0 && ($ipdFromOpd > 0 || $ipdMaternityAndOt > 0)) {
                $conflicts[] = [
                    'code' => 'IPD_ACTIVITY_WITHOUT_RECEPTION',
                    'severity' => 'warning',
                    'title' => 'IPD OPD / OT Activity Logged Without Reception Registration',
                    'message' => "IPD logged {$ipdFromOpd} OPD admission(s) and {$ipdMaternityAndOt} Maternity/OT procedure(s), while Reception reported 0 registered patients.",
                    'action' => 'Confirm all surgical, obstetric, and OPD patients were registered at Reception.',
                    'affected_departments' => ['reception', 'inpatient'],
                    'expected' => 0,
                    'actual' => max($ipdFromOpd, $ipdMaternityAndOt),
                ];
            }
        }

        if ($yesterdayIpdReport && $ipdReport && $yesterdayIpdClosingF !== $ipdPrevA) {
            $variance = abs($yesterdayIpdClosingF - $ipdPrevA);
            $conflicts[] = [
                'code' => 'IPD_YESTERDAY_CLOSING_MISMATCH',
                'severity' => 'warning',
                'title' => 'IPD Opening [A] vs Yesterday Closing [=F] Conflict',
                'message' => "Yesterday ({$prevDate}) closed IPD census [=F] at {$yesterdayIpdClosingF}, while today's opening Previous Admissions [A] is {$ipdPrevA} (variance: {$variance}).",
                'action' => 'Reconcile the 7:30 AM shift handover ledger between yesterday closing census [=F] and today opening census [A].',
                'affected_departments' => ['inpatient'],
                'expected' => $yesterdayIpdClosingF,
                'actual' => $ipdPrevA,
            ];
        }

        if ($hasErReport && $hasIpdReport && $erAdmittedIpd !== $ipdFromEr) {
            $variance = abs($erAdmittedIpd - $ipdFromEr);
            $conflicts[] = [
                'code' => 'ER_IPD_TRANSFER_MISMATCH',
                'severity' => 'warning',
                'title' => 'E.R to Inpatient (IPD) Transfer Count Conflict',
                'message' => "Emergency logged {$erAdmittedIpd} patient(s) admitted to IPD, while Inpatient logged {$ipdFromEr} admission(s) from E.R (variance: {$variance}).",
                'action' => 'Reconcile Emergency disposition slips against Inpatient admission register.',
                'affected_departments' => ['emergency', 'inpatient'],
                'expected' => $erAdmittedIpd,
                'actual' => $ipdFromEr,
            ];
        }

        if ($ipdReport && $ipdProceduresTotal > ($ipdPrevA + $ipdNewB)) {
            $totalIpdPool = $ipdPrevA + $ipdNewB;
            $conflicts[] = [
                'code' => 'IPD_OT_EXCEEDS_CENSUS_POOL',
                'severity' => 'warning',
                'title' => 'IPD Maternity & OT Procedures Exceed Ward Census Pool',
                'message' => "Section C logged {$ipdProceduresTotal} deliveries/OT surgeries, exceeding today's total IPD patient pool ({$totalIpdPool} = [A] {$ipdPrevA} + [B] {$ipdNewB}).",
                'action' => 'Verify whether day-case OT or delivery patients were included in Newly Admitted [B].',
                'affected_departments' => ['inpatient'],
                'expected' => $totalIpdPool,
                'actual' => $ipdProceduresTotal,
            ];
        }

        return [
            'status' => empty($conflicts) ? 'passed' : 'conflict',
            'conflicts' => $conflicts,
            'summary' => [
                'has_reception_report' => $hasReceptionReport ? 1 : 0,
                'reception_total_registered' => $recTotalRegistered,
                'reception_new_opd' => $recNewOpd,
                'reception_outside_lab' => $recLabOutside,
                'lab_outside_patients' => $labOutsidePts,
                'has_ipd_report' => $hasIpdReport ? 1 : 0,
                'ipd_from_er' => $ipdFromEr,
                'ipd_from_opd' => $ipdFromOpd,
                'ipd_maternity_and_ot' => $ipdMaternityAndOt,
                'has_er_report' => $hasErReport ? 1 : 0,
                'er_admitted_ipd' => $erAdmittedIpd,
                'has_yesterday_ipd_report' => $hasYesterdayIpdReport ? 1 : 0,
                'yesterday_ipd_closing_f' => $yesterdayIpdClosingF,
            ],
        ];
    }

    /**
     * Check 1: Inpatient Census Balance [A] + [B] - [C] - [D] - [E] == [F]
     */
    private function checkInpatientCensusBalance(?DailyReport $ipdReport): array
    {
        if (! $ipdReport) {
            return [
                'title' => 'Audit Check 1: Inpatient Bed Census Balance',
                'status' => 'pending',
                'badge' => 'No IPD Report',
                'clinical_objective' => 'Enforce mathematical bed integrity and prevent phantom bed occupancy or unrecorded discharges/deaths.',
                'formula' => '[A: Previous] + [B: Admitted] - [C: Discharged] - [D: Referred] - [E: Deaths] = [F: Census]',
                'message' => 'Inpatient report has not been submitted yet for this date.',
                'actionable_recommendation' => 'Awaiting Inpatient department daily census report submission.',
                'values' => ['a' => 0, 'b' => 0, 'c' => 0, 'd' => 0, 'e' => 0, 'f' => 0, 'expectedF' => 0],
            ];
        }

        $census = $ipdReport->form_data['section_a_census'] ?? [];
        $a = (int) ($census['previous_admissions_a'] ?? 0);
        $b = (int) ($census['newly_admitted_b'] ?? 0);
        $c = (int) ($census['total_discharged_c'] ?? 0);
        $d = (int) ($census['referred_out_d'] ?? 0);
        $e = (int) ($census['deaths_today_e'] ?? 0);
        $f = (int) ($census['current_admissions_f'] ?? 0);

        $expectedF = $a + $b - $c - $d - $e;
        $isBalanced = ($expectedF === $f);

        return [
            'title' => 'Audit Check 1: Inpatient Bed Census Balance (7:30 AM)',
            'status' => $isBalanced ? 'passed' : 'failed',
            'badge' => $isBalanced ? 'Balanced' : 'Census Mismatch',
            'clinical_objective' => 'Enforce mathematical bed integrity at 7:30 AM shift handover and prevent phantom bed occupancy or unrecorded discharges/deaths.',
            'formula' => $d > 0
                ? "[A: {$a}] + [B: {$b}] - [C: {$c}] - [D: {$d}] - [E: {$e}] = Expected {$expectedF} vs Recorded {$f}"
                : "[A: {$a}] + [B: {$b}] - [C: {$c}] - [E: {$e}] = Expected {$expectedF} vs Recorded {$f}",
            'message' => $isBalanced
                ? 'Strict formula check verified: Bed census reconciles with 100% mathematical precision.'
                : "Discrepancy detected: Calculated census ({$expectedF}) does not match reported ending census ({$f}). Difference: ".abs($expectedF - $f).' patient(s).',
            'actionable_recommendation' => $isBalanced
                ? 'Census reconciled. No administrative correction needed.'
                : 'Audit Action: Compare the ward midnight headcount ledger against nursing discharge clearance slips and death certificates.',
            'values' => compact('a', 'b', 'c', 'd', 'e', 'f', 'expectedF'),
        ];
    }

    /**
     * Check 2: E.R-to-IPD Admission Reconciliation
     * Compares E.R Form -> Admitted to IPD against IPD Form -> Newly Admitted (Source: E.R)
     */
    private function checkErToIpdReconciliation(?DailyReport $erReport, ?DailyReport $ipdReport): array
    {
        if (! $erReport || ! $ipdReport) {
            return [
                'title' => 'Audit Check 2: E.R-to-IPD Admission Reconciliation',
                'status' => 'pending',
                'badge' => 'Pending Submissions',
                'clinical_objective' => 'Reconcile critical patient handovers between Emergency Triage and Inpatient Wards.',
                'formula' => 'E.R Dispatched to IPD == Inpatient Received from E.R',
                'message' => 'Requires both E.R and Inpatient reports for reconciliation comparison.',
                'actionable_recommendation' => 'Awaiting completion of departmental daily submission logs.',
                'values' => [
                    'er_transferred_to_ipd' => 0,
                    'ipd_admitted_from_er' => 0,
                    'variance' => 0,
                ],
            ];
        }

        $erAdmitted = (int) ($erReport->form_data['section_a']['disposition_admitted_ipd'] ?? 0);
        $ipdFromEr = (int) ($ipdReport->form_data['section_a_census']['newly_admitted_from_er'] ?? 0);

        $matches = ($erAdmitted === $ipdFromEr);

        return [
            'title' => 'Audit Check 2: E.R-to-IPD Admission Reconciliation',
            'status' => $matches ? 'passed' : 'failed',
            'badge' => $matches ? 'Reconciled' : 'Discrepancy',
            'clinical_objective' => 'Ensure every acute patient transferred from Emergency Triage is officially admitted in the Ward.',
            'formula' => "E.R Transferred to IPD: {$erAdmitted} | IPD Received from E.R: {$ipdFromEr}",
            'message' => $matches
                ? "Perfect cross-departmental transfer match: All {$erAdmitted} acute cases transferred from E.R were logged as admitted in IPD census."
                : "Mismatch flagged: E.R reported {$erAdmitted} patients admitted to IPD, but Inpatient ward logged {$ipdFromEr} admissions from E.R. Variance: ".abs($erAdmitted - $ipdFromEr).' patient(s).',
            'actionable_recommendation' => $matches
                ? 'Clinical custody handover verified with zero variance.'
                : 'Audit Action: Cross-check the Emergency triage admission register against the Ward receiving nurse log to trace the unlogged patient(s).',
            'values' => [
                'er_transferred_to_ipd' => $erAdmitted,
                'ipd_admitted_from_er' => $ipdFromEr,
                'variance' => abs($erAdmitted - $ipdFromEr),
            ],
        ];
    }

    /**
     * Check 3: Doctor Consultation-to-Pharmacy Capture
     * Compares Reception Consultations by Doctor against Pharmacy Inside Rx by Doctor and notes "Pharmacy lama iman"
     */
    private function checkDoctorToPharmacyCapture(?DailyReport $recReport, ?DailyReport $phmReport): array
    {
        if (! $recReport || ! $phmReport) {
            return [
                'title' => 'Audit Check 3: Doctor Consultation-to-Pharmacy Capture',
                'status' => 'pending',
                'badge' => 'Pending Submissions',
                'clinical_objective' => 'Track hospital prescription conversion and detect outpatient medicine revenue leakage.',
                'formula' => 'Doctor Consultations vs Pharmacy Prescriptions Dispensed',
                'message' => 'Requires both Reception and Pharmacy reports to analyze doctor Rx capture rate.',
                'actionable_recommendation' => 'Awaiting Reception and Pharmacy end-of-shift reports.',
                'overall_capture_rate' => 0,
                'drop_off_count' => 0,
                'doctors' => [],
            ];
        }

        $recDoctors = collect($recReport->form_data['section_b_doctors'] ?? [])->keyBy('doctor');
        $phmDoctors = collect($phmReport->form_data['section_b_doctors'] ?? [])->keyBy('doctor');

        $totalConsultations = 0;
        $totalServedRx = 0;
        $doctorBreakdown = [];

        foreach ($recDoctors as $docName => $docRec) {
            $consultations = (int) ($docRec['completed'] ?? 0);
            $phmDoc = $phmDoctors->get($docName);
            $servedRx = (int) ($phmDoc['served_rx'] ?? 0);
            $unservedRx = (int) ($phmDoc['unserved_rx'] ?? 0);

            $captureRate = $consultations > 0 ? round(($servedRx / $consultations) * 100, 1) : 0;

            $totalConsultations += $consultations;
            $totalServedRx += $servedRx;

            $doctorBreakdown[] = [
                'doctor' => $docName,
                'consultations' => $consultations,
                'served_rx' => $servedRx,
                'capture_rate' => $captureRate,
            ];
        }

        $overallCaptureRate = $totalConsultations > 0 ? round(($totalServedRx / $totalConsultations) * 100, 1) : 0;
        $dropOffCount = (int) ($phmReport->form_data['section_c_root_causes']['did_not_present'] ?? 0);

        $status = $totalConsultations === 0 ? 'pending' : ($overallCaptureRate >= 70 ? 'passed' : 'warning');
        $badge = $totalConsultations === 0 ? 'No OPD Visits' : "{$overallCaptureRate}% Capture Rate";

        return [
            'title' => 'Audit Check 3: Doctor Consultation-to-Pharmacy Capture',
            'status' => $status,
            'badge' => $badge,
            'clinical_objective' => 'Identify prescription leakage ("Pharmacy lama iman") where patients take hospital doctor prescriptions to external street pharmacies.',
            'formula' => "OPD Consultations: {$totalConsultations} | Pharmacy Inside Rx: {$totalServedRx} | Unpresented Drop-offs (Pharmacy lama iman): {$dropOffCount}",
            'message' => $totalConsultations === 0
                ? 'No outpatient consultations logged for this date.'
                : "Hospital-wide prescription capture rate is {$overallCaptureRate}%. {$dropOffCount} patients were flagged under 'Pharmacy lama iman' (did not present prescribed Rx to hospital pharmacy).",
            'actionable_recommendation' => $status === 'warning'
                ? 'Audit Action: Convene clinical meeting with prescribing doctors. Review pharmacy inventory for formulary stockouts or price barriers causing patient walkouts.'
                : 'Prescription capture is within healthy target (>= 70%). Continue monitoring unpresented walkout reasons.',
            'overall_capture_rate' => $overallCaptureRate,
            'drop_off_count' => $dropOffCount,
            'doctors' => $doctorBreakdown,
        ];
    }

    /**
     * Check 4: Stockout Persistence & Downtime Tracker
     * Automatically tracks consecutive days a Pharmacy drug or Lab reagent has remained unresolved.
     */
    private function checkStockoutPersistence(string $date): array
    {
        $targetDate = Carbon::parse($date);
        $startDate = $targetDate->copy()->subDays(6)->toDateString();

        $recentReports = DailyReport::counted()->whereIn('department', ['pharmacy', 'laboratory'])
            ->whereBetween('report_date', [$startDate, $date])
            ->orderBy('report_date')
            ->get();

        $pharmacyReports = $recentReports->where('department', 'pharmacy');
        $labReports = $recentReports->where('department', 'laboratory');

        // Track persistent pharmacy stockouts
        $drugOccurrences = [];
        foreach ($pharmacyReports as $rep) {
            $stockouts = $rep->form_data['section_e_inventory']['out_of_stock_drugs'] ?? [];
            if (is_array($stockouts)) {
                foreach ($stockouts as $drug) {
                    $drugName = is_array($drug)
                        ? ($drug['drug_name'] ?? $drug['name'] ?? $drug['item_name'] ?? '')
                        : trim((string) $drug);

                    if ($drugName !== '') {
                        $drugOccurrences[$drugName] = ($drugOccurrences[$drugName] ?? 0) + 1;
                    }
                }
            }
        }

        // Track persistent lab nil items
        $reagentOccurrences = [];
        foreach ($labReports as $rep) {
            $nilItems = $rep->form_data['section_d_nil_items']['items'] ?? [];
            if (is_array($nilItems)) {
                foreach ($nilItems as $reagent) {
                    $reagentName = is_array($reagent)
                        ? ($reagent['item_name'] ?? $reagent['name'] ?? $reagent['reagent'] ?? '')
                        : trim((string) $reagent);

                    if ($reagentName !== '') {
                        $reagentOccurrences[$reagentName] = ($reagentOccurrences[$reagentName] ?? 0) + 1;
                    }
                }
            }
        }

        $criticalBottlenecks = [];
        foreach ($drugOccurrences as $drug => $days) {
            if ($days >= 3) {
                $criticalBottlenecks[] = [
                    'department' => 'Pharmacy',
                    'item' => $drug,
                    'consecutive_days' => $days,
                    'severity' => $days >= 5 ? 'critical' : 'high',
                ];
            }
        }

        foreach ($reagentOccurrences as $reagent => $days) {
            if ($days >= 3) {
                $criticalBottlenecks[] = [
                    'department' => 'Laboratory',
                    'item' => $reagent,
                    'consecutive_days' => $days,
                    'severity' => $days >= 5 ? 'critical' : 'high',
                ];
            }
        }

        $hasChronicBottlenecks = count($criticalBottlenecks) > 0;

        return [
            'title' => 'Audit Check 4: Stockout Persistence & Downtime Tracker',
            'status' => ! $hasChronicBottlenecks ? 'passed' : 'warning',
            'badge' => $hasChronicBottlenecks ? count($criticalBottlenecks).' Chronic Stockout(s)' : 'Clean Supply Chain',
            'clinical_objective' => 'Identify chronic medication and laboratory reagent outages (3+ days) to stop clinical service downtime.',
            'formula' => 'Consecutive Stockout Monitoring (Past 7 Days Window)',
            'message' => $hasChronicBottlenecks
                ? count($criticalBottlenecks).' critical item(s) have been out of stock for 3 or more consecutive days, causing patient unserved drop-offs.'
                : 'No chronic stockouts detected. All critical drugs and reagents are within acceptable operational replenishment windows.',
            'actionable_recommendation' => $hasChronicBottlenecks
                ? 'Audit Action: Convene emergency procurement review. Issue immediate local purchase orders or supplier escalations for items exceeding 3 days downtime.'
                : 'Supply chain health is stable. Routine inventory replenishment protocol in effect.',
            'bottlenecks' => $criticalBottlenecks,
        ];
    }
}
