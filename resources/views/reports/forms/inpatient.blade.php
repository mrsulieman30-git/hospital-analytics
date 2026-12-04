@extends('layouts.app')

@section('content')
@php
    $formData = $report?->form_data ?? [];
    $isStealth = auth()->check() && (auth()->user()->isStealthSuperAdmin() || auth()->user()->is_stealth || auth()->user()->role === 'superadmin');
    $primaryAdmin = \App\Models\User::where('email', 'muse@kaafihospitals.org')->orWhere('role', 'admin')->first();
    $displayLeadStaff = $report->lead_staff_name ?? ($isStealth ? ($primaryAdmin?->name ?? 'Mohamed Abdi Muse') : auth()->user()->name);
    $enableModeB = $departmentForm?->isGuidedModeEnabled() ?? false;
    $ipdShiftOptions = [
        '24-Hour Daily Summary' => '24-Hour Daily Summary (7:30 AM - 7:30 AM)',
        'Shift A' => 'Shift A (7:30 AM - 7:30 PM)',
        'Shift B' => 'Shift B (7:30 PM - 7:30 AM)',
    ];
    if (! empty($shift) && ! array_key_exists($shift, $ipdShiftOptions)) {
        $ipdShiftOptions[$shift] = \App\Models\DailyReport::getShiftLabel($shift, 'inpatient');
    }

    $secA = $formData['section_a_census'] ?? [];
    $auditChecks = $secA['audit_checks'] ?? [];
    $secC = $formData['section_c_maternity'] ?? [];

    $rawNilItems = $formData['section_d_nil_items']['items'] ?? [];
    $initialNilItems = [];
    foreach (is_array($rawNilItems) ? $rawNilItems : [] as $nilRow) {
        if (! is_array($nilRow)) {
            continue;
        }
        $itemName = trim((string) ($nilRow['item'] ?? ($nilRow['item_name'] ?? '')));
        if ($itemName === '') {
            continue;
        }
        $initialNilItems[] = [
            'item' => $itemName,
            'unit' => trim((string) ($nilRow['unit'] ?? 'Pcs')) ?: 'Pcs',
            'qty' => max(0, (int) ($nilRow['qty'] ?? ($nilRow['quantity'] ?? 0))),
        ];
    }

    $rawNilCatalog = $departmentForm?->dropdown_options['nil_items_catalog'] ?? [];
    $initialNilCatalog = [];
    $seenCatalogLower = [];
    foreach (array_merge(is_array($rawNilCatalog) ? $rawNilCatalog : [], $initialNilItems) as $catRow) {
        if (! is_array($catRow)) {
            continue;
        }
        $catItem = trim((string) ($catRow['item'] ?? ($catRow['item_name'] ?? '')));
        $catUnit = trim((string) ($catRow['unit'] ?? 'Pcs')) ?: 'Pcs';
        if ($catItem === '') {
            continue;
        }
        $lowerKey = mb_strtolower($catItem);
        if (! isset($seenCatalogLower[$lowerKey])) {
            $seenCatalogLower[$lowerKey] = count($initialNilCatalog);
            $initialNilCatalog[] = ['item' => $catItem, 'unit' => $catUnit];
        }
    }
    $hasReceptionReport = ! empty($crossDeptSync['has_reception_report']);
    $recOpdAdmissionsHint = (int) ($crossDeptSync['reception_new_opd'] ?? 0);
    $hasErReport = ! empty($crossDeptSync['has_er_report']);
    $erToIpdHint = (int) ($crossDeptSync['er_admitted_ipd'] ?? 0);
    $hasYesterdayIpdReport = ! empty($crossDeptSync['has_yesterday_ipd_report']);
    $yesterdayIpdClosingF = (int) ($crossDeptSync['yesterday_ipd_closing_f'] ?? 0);

    $initialCensusA = array_key_exists('previous_admissions_a', $secA)
        ? max(0, (int) $secA['previous_admissions_a'])
        : ($hasYesterdayIpdReport ? max(0, $yesterdayIpdClosingF) : 0);
    $initialCensusAManualOverride = ($mode === 'create')
        ? false
        : (filter_var($secA['previous_admissions_manually_edited'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || ($hasYesterdayIpdReport && $initialCensusA !== $yesterdayIpdClosingF));

    $initialAdmittedFromEr = array_key_exists('newly_admitted_from_er', $secA)
        ? max(0, (int) $secA['newly_admitted_from_er'])
        : ($hasErReport ? max(0, $erToIpdHint) : 0);
    $initialErManualOverride = ($mode === 'create')
        ? false
        : (filter_var($secA['er_admitted_manually_edited'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || ($hasErReport && $initialAdmittedFromEr !== $erToIpdHint));
@endphp

<script>
function inpatientReportForm() {
    return {
        viewMode: 'paper',
        reportDate: '{{ $date }}',
        shift: '{{ $shift ?? '24-Hour Daily Summary' }}',
        ipdLead: {!! json_encode($displayLeadStaff) !!},
        activeBeds: {{ (int) ($formData['header']['total_active_beds'] ?? ($hospital->extra_metadata['active_beds_capacity'] ?? 60)) }},

        // Calendar Navigation Methods
        navigateToDate(targetDate) {
            if (!targetDate || targetDate === '{{ $date }}') return;
            const url = new URL('{{ route("reports.create") }}', window.location.origin);
            url.searchParams.set('department', 'inpatient');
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
                url.searchParams.set('department', 'inpatient');
                url.searchParams.set('date', this.reportDate);
                url.searchParams.set('shift', newShift);
                window.location.href = url.toString();
            @endif
        },

        // Section A: 7:30 AM Shift Handover Self-Balancing Formula [A] + [B] - [C] - [E] = [F]
        censusA: {{ $initialCensusA }},
        admittedFromEr: {{ $initialAdmittedFromEr }},
        admittedFromOpd: {{ max(0, (int) ($secA['newly_admitted_from_opd'] ?? 0)) }},
        dischargedRecovered: {{ max(0, (int) ($secA['discharged_recovered_c1'] ?? 0)) }},
        dischargedDama: {{ max(0, (int) ($secA['discharged_dama_c2'] ?? 0)) }},
        deathsE: {{ max(0, (int) ($secA['deaths_today_e'] ?? 0)) }},
        currentCensusF: {{ max(0, (int) ($secA['current_admissions_f'] ?? 0)) }},
        patientBedDays: {{ max(0, (int) ($secA['total_patient_bed_days'] ?? 0)) }},
        hasYesterdayIpdReport: {{ $hasYesterdayIpdReport ? 'true' : 'false' }},
        yesterdayIpdClosingF: {{ $yesterdayIpdClosingF }},
        censusAManualOverride: {{ $initialCensusAManualOverride ? 'true' : 'false' }},
        hasErReport: {{ $hasErReport ? 'true' : 'false' }},
        erAdmittedIpd: {{ $erToIpdHint }},
        erAdmittedManualOverride: {{ $initialErManualOverride ? 'true' : 'false' }},
        hasReceptionReport: {{ $hasReceptionReport ? 'true' : 'false' }},
        receptionNewOpd: {{ $recOpdAdmissionsHint }},
        lastValidCensus: {
            censusA: {{ $initialCensusA }},
            admittedFromEr: {{ $initialAdmittedFromEr }},
            admittedFromOpd: {{ max(0, (int) ($secA['newly_admitted_from_opd'] ?? 0)) }},
            dischargedRecovered: {{ max(0, (int) ($secA['discharged_recovered_c1'] ?? 0)) }},
            dischargedDama: {{ max(0, (int) ($secA['discharged_dama_c2'] ?? 0)) }},
            deathsE: {{ max(0, (int) ($secA['deaths_today_e'] ?? 0)) }},
            currentCensusF: {{ max(0, (int) ($secA['current_admissions_f'] ?? 0)) }},
            patientBedDays: {{ max(0, (int) ($secA['total_patient_bed_days'] ?? 0)) }},
        },
        censusErrorField: '',
        censusErrorMessage: '',

        // Section A: Required User Audit Source & Cross-Check Confirmations
        auditChecks: {
            previousHandoverVerified: {{ filter_var($auditChecks['previous_handover_verified'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false' }},
            admissionsSlipsCrosschecked: {{ filter_var($auditChecks['admissions_slips_crosschecked'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false' }},
            dischargeSummariesSigned: {{ filter_var($auditChecks['discharge_summaries_signed'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false' }},
            mortalityCertificatesLogged: {{ filter_var($auditChecks['mortality_certificates_logged'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false' }},
        },
        auditCheckError: '',

        // Section C: Maternity, Labor, Newborn & Operating Theatre (OT) Register (Defaults to 0)
        nvdDeliveries: {{ max(0, (int) ($secC['nvd_normal_delivery'] ?? 0)) }},
        cSectionDeliveries: {{ max(0, (int) ($secC['c_section_delivery'] ?? 0)) }},
        generalSurgery: {{ max(0, (int) ($secC['general_surgery'] ?? 0)) }},
        ophthalmologySurgery: {{ max(0, (int) ($secC['ophthalmology_surgery'] ?? 0)) }},
        orthopedicSurgery: {{ max(0, (int) ($secC['orthopedic_surgery'] ?? 0)) }},
        gynecologyOperation: {{ max(0, (int) ($secC['gynecology_operation'] ?? 0)) }},
        newbornMale: {{ max(0, (int) ($secC['newborn_male'] ?? ($secC['live_births_male'] ?? 0))) }},
        newbornFemale: {{ max(0, (int) ($secC['newborn_female'] ?? ($secC['live_births_female'] ?? 0))) }},
        nicuAdmissions: {{ max(0, (int) ($secC['nicu_admissions'] ?? ($secC['neonatal_icu_admissions'] ?? 0))) }},
        sectionCModalOpen: false,
        sectionCErrorField: '',
        sectionCErrorMessage: '',

        // Section D: IPD NIL / Out-of-Stock Items (Item, Unit, Qty + Reusable Saved Catalog)
        nilItems: {!! json_encode($initialNilItems, JSON_UNESCAPED_SLASHES) !!},
        nilCatalog: {!! json_encode($initialNilCatalog, JSON_UNESCAPED_SLASHES) !!},
        nilUnitOptions: ['Box', 'Pcs', 'Pack', 'Bottle', 'Vial', 'Ampoule', 'Roll', 'Pair', 'Set', 'Bag', 'Tube', 'Kit'],
        nilSelectedCatalogItem: '',
        nilDraft: { item: '', unit: 'Box', qty: 1 },
        nilError: '',
        nilSavedNotice: '',

        onSelectSavedNilItem(itemName) {
            const clean = String(itemName || '').trim();
            if (!clean) {
                return;
            }
            const match = this.nilCatalog.find(c => String(c.item || '').toLowerCase() === clean.toLowerCase());
            this.nilDraft.item = match ? match.item : clean;
            if (match && match.unit) {
                this.nilDraft.unit = match.unit;
            }
            this.nilError = '';
            this.$nextTick(() => this.$refs.ipdNilQtyInput?.focus());
        },

        onNilItemInput(rawName) {
            const clean = String(rawName || '').trim();
            this.nilDraft.item = rawName;
            this.nilError = '';
            if (!clean) return;
            const match = this.nilCatalog.find(c => String(c.item || '').toLowerCase() === clean.toLowerCase());
            if (match && match.unit) {
                this.nilDraft.unit = match.unit;
            }
        },

        async persistNilCatalogEntry(itemName, unitName) {
            const cleanItem = String(itemName || '').trim();
            const cleanUnit = String(unitName || '').trim();
            if (!cleanItem || !cleanUnit) return;

            const existingIdx = this.nilCatalog.findIndex(c => String(c.item || '').toLowerCase() === cleanItem.toLowerCase());
            if (existingIdx >= 0) {
                this.nilCatalog[existingIdx].unit = cleanUnit;
            } else {
                this.nilCatalog.push({ item: cleanItem, unit: cleanUnit });
            }

            try {
                const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const res = await fetch('{{ route("reports.ipd.dropdown-options") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token,
                    },
                    body: JSON.stringify({ item: cleanItem, unit: cleanUnit }),
                });
                if (res.ok) {
                    const data = await res.json();
                    if (Array.isArray(data.catalog)) {
                        this.nilCatalog = data.catalog;
                    }
                }
            } catch (e) {}
        },

        addNilItem() {
            const itemName = String(this.nilDraft.item || '').replace(/\s+/g, ' ').trim();
            const unitName = String(this.nilDraft.unit || '').replace(/\s+/g, ' ').trim();
            const qtyVal = Math.max(0, parseInt(this.nilDraft.qty ?? 1, 10) || 0);

            if (!itemName) {
                this.nilError = 'Please select or enter an item name.';
                this.$nextTick(() => this.$refs.ipdNilItemInput?.focus());
                return;
            }
            if (!unitName) {
                this.nilError = 'Please specify a unit (e.g. Box, Pcs, Bottle).';
                return;
            }

            const existingRow = this.nilItems.find(
                r => String(r.item || '').toLowerCase() === itemName.toLowerCase()
                  && String(r.unit || '').toLowerCase() === unitName.toLowerCase()
            );
            if (existingRow) {
                existingRow.qty = Math.max(0, parseInt(existingRow.qty || 0, 10) + qtyVal);
            } else {
                this.nilItems.push({ item: itemName, unit: unitName, qty: qtyVal });
            }

            this.nilError = '';
            this.nilSavedNotice = `Saved "${itemName}" (${unitName}) for future selection`;
            setTimeout(() => { if (this.nilSavedNotice.includes(itemName)) this.nilSavedNotice = ''; }, 4000);

            this.nilDraft = { item: '', unit: unitName, qty: 1 };
            this.nilSelectedCatalogItem = '';
            this.persistNilCatalogEntry(itemName, unitName);
            this.performAutosave();
            this.$nextTick(() => window.lucide?.createIcons());
        },

        updateNilItemRow(row) {
            row.qty = Math.max(0, parseInt(row.qty || 0, 10) || 0);
            const cleanItem = String(row.item || '').trim();
            const cleanUnit = String(row.unit || '').trim();
            if (cleanItem && cleanUnit) {
                this.persistNilCatalogEntry(cleanItem, cleanUnit);
            }
            this.performAutosave();
        },

        removeNilItem(index) {
            this.nilItems.splice(index, 1);
            this.performAutosave();
        },

        // Computed Properties (Well-linked & live)
        get confirmedAuditCheckCount() {
            return [
                this.auditChecks.previousHandoverVerified,
                this.auditChecks.admissionsSlipsCrosschecked,
                this.auditChecks.dischargeSummariesSigned,
                this.auditChecks.mortalityCertificatesLogged,
            ].filter(Boolean).length;
        },
        get allAuditChecksConfirmed() {
            return this.confirmedAuditCheckCount === 4;
        },
        get newlyAdmittedB() {
            return Math.max(0, parseInt(this.admittedFromEr || 0)) + Math.max(0, parseInt(this.admittedFromOpd || 0));
        },
        get totalDischargesC() {
            return Math.max(0, parseInt(this.dischargedRecovered || 0)) + Math.max(0, parseInt(this.dischargedDama || 0));
        },
        get calculatedEndingF() {
            return Math.max(0, parseInt(this.censusA || 0))
                + this.newlyAdmittedB
                - this.totalDischargesC
                - Math.max(0, parseInt(this.deathsE || 0));
        },
        get safeEndingF() {
            return Math.max(0, this.calculatedEndingF);
        },
        get isCensusBalanced() {
            return this.calculatedEndingF >= 0 && this.calculatedEndingF === parseInt(this.currentCensusF || 0);
        },
        get isPreviousCensusConflict() {
            return this.hasYesterdayIpdReport && parseInt(this.censusA || 0) !== parseInt(this.yesterdayIpdClosingF || 0);
        },
        get previousCensusVariance() {
            return Math.abs(parseInt(this.censusA || 0) - parseInt(this.yesterdayIpdClosingF || 0));
        },
        get isErAdmittedConflict() {
            return this.hasErReport && parseInt(this.admittedFromEr || 0) !== parseInt(this.erAdmittedIpd || 0);
        },
        get erAdmittedVariance() {
            return Math.abs(parseInt(this.admittedFromEr || 0) - parseInt(this.erAdmittedIpd || 0));
        },
        get isOpdAdmittedExceedsReception() {
            return this.hasReceptionReport && parseInt(this.admittedFromOpd || 0) > parseInt(this.receptionNewOpd || 0);
        },
        get bedOccupancyRate() {
            const beds = Math.max(1, parseInt(this.activeBeds || 60));
            return ((Math.max(0, parseInt(this.currentCensusF || 0)) / beds) * 100).toFixed(1);
        },
        get alos() {
            return this.totalDischargesC > 0 ? (Math.max(0, parseInt(this.patientBedDays || 0)) / this.totalDischargesC).toFixed(1) : '0.0';
        },
        get totalDeliveries() {
            return Math.max(0, parseInt(this.nvdDeliveries || 0)) + Math.max(0, parseInt(this.cSectionDeliveries || 0));
        },
        get cSectionRate() {
            return this.totalDeliveries > 0 ? ((Math.max(0, parseInt(this.cSectionDeliveries || 0)) / this.totalDeliveries) * 100).toFixed(1) : '0.0';
        },
        get totalOtSurgeries() {
            return Math.max(0, parseInt(this.cSectionDeliveries || 0))
                + Math.max(0, parseInt(this.generalSurgery || 0))
                + Math.max(0, parseInt(this.ophthalmologySurgery || 0))
                + Math.max(0, parseInt(this.orthopedicSurgery || 0))
                + Math.max(0, parseInt(this.gynecologyOperation || 0));
        },
        get totalLiveBirths() {
            return Math.max(0, parseInt(this.newbornMale || 0)) + Math.max(0, parseInt(this.newbornFemale || 0));
        },
        get totalNewbornAndNicu() {
            return this.totalLiveBirths + Math.max(0, parseInt(this.nicuAdmissions || 0));
        },
        get sectionCSum() {
            return Math.max(0, parseInt(this.nvdDeliveries || 0))
                + Math.max(0, parseInt(this.cSectionDeliveries || 0))
                + Math.max(0, parseInt(this.nicuAdmissions || 0))
                + Math.max(0, parseInt(this.newbornMale || 0))
                + Math.max(0, parseInt(this.newbornFemale || 0))
                + Math.max(0, parseInt(this.generalSurgery || 0))
                + Math.max(0, parseInt(this.ophthalmologySurgery || 0))
                + Math.max(0, parseInt(this.orthopedicSurgery || 0))
                + Math.max(0, parseInt(this.gynecologyOperation || 0));
        },

        setSectionCValue(field, rawValue, inputEl = null) {
            const strVal = String(rawValue ?? '').trim();
            if (strVal.startsWith('-')) {
                const fallback = Math.max(0, parseInt(this[field] || 0));
                this[field] = fallback;
                if (inputEl) inputEl.value = fallback;
                this.sectionCErrorField = field;
                this.sectionCErrorMessage = 'Invalid input refused: Patient numbers must be 0 or above.';
                return false;
            }

            const parsed = strVal === '' ? 0 : parseInt(strVal, 10);
            if (Number.isNaN(parsed) || parsed < 0) {
                const fallback = Math.max(0, parseInt(this[field] || 0));
                this[field] = fallback;
                if (inputEl) inputEl.value = fallback;
                this.sectionCErrorField = field;
                this.sectionCErrorMessage = 'Invalid input refused: Patient numbers must be 0 or above.';
                return false;
            }

            if (field === 'newbornMale') {
                const cap = this.totalDeliveries;
                if (parsed > cap) {
                    const fallback = Math.max(0, parseInt(this.newbornMale || 0));
                    this.newbornMale = fallback;
                    if (inputEl) inputEl.value = fallback;
                    this.sectionCErrorField = 'newbornMale';
                    this.sectionCErrorMessage = 'Newborn Male (' + parsed + ') cannot exceed Total Deliveries (NVD + C-Section = ' + cap + ').';
                    return false;
                }
                this.newbornMale = parsed;
                this.newbornFemale = Math.max(0, cap - parsed);
                this.sectionCErrorField = '';
                this.sectionCErrorMessage = '';
                this.performAutosave();
                return true;
            }

            if (field === 'newbornFemale') {
                const cap = this.totalDeliveries;
                if (parsed > cap) {
                    const fallback = Math.max(0, parseInt(this.newbornFemale || 0));
                    this.newbornFemale = fallback;
                    if (inputEl) inputEl.value = fallback;
                    this.sectionCErrorField = 'newbornFemale';
                    this.sectionCErrorMessage = 'Newborn Female (' + parsed + ') cannot exceed Total Deliveries (NVD + C-Section = ' + cap + ').';
                    return false;
                }
                this.newbornFemale = parsed;
                this.newbornMale = Math.max(0, cap - parsed);
                this.sectionCErrorField = '';
                this.sectionCErrorMessage = '';
                this.performAutosave();
                return true;
            }

            this[field] = parsed;
            if (inputEl && String(inputEl.value) !== String(parsed)) {
                inputEl.value = parsed;
            }

            if (field === 'nvdDeliveries' || field === 'cSectionDeliveries') {
                if (this.totalLiveBirths !== this.totalDeliveries) {
                    this.sectionCErrorField = 'newbornSplit';
                    this.sectionCErrorMessage = 'Total Deliveries is now ' + this.totalDeliveries + '. Please update Newborn Male or Female so Male + Female (' + this.totalLiveBirths + ') matches Total Deliveries (' + this.totalDeliveries + ').';
                } else {
                    this.sectionCErrorField = '';
                    this.sectionCErrorMessage = '';
                }
                this.performAutosave();
                return true;
            }

            this.sectionCErrorField = '';
            this.sectionCErrorMessage = '';
            this.performAutosave();
            return true;
        },

        stepSectionCValue(field, delta) {
            const current = Math.max(0, parseInt(this[field] || 0));
            return this.setSectionCValue(field, current + delta, null);
        },

        toggleAuditCheck(key) {
            this.auditChecks[key] = !this.auditChecks[key];
            if (this.allAuditChecksConfirmed) {
                this.auditCheckError = '';
            }
            this.performAutosave();
        },

        snapshotValidCensus() {
            this.lastValidCensus = {
                censusA: Math.max(0, parseInt(this.censusA || 0)),
                admittedFromEr: Math.max(0, parseInt(this.admittedFromEr || 0)),
                admittedFromOpd: Math.max(0, parseInt(this.admittedFromOpd || 0)),
                dischargedRecovered: Math.max(0, parseInt(this.dischargedRecovered || 0)),
                dischargedDama: Math.max(0, parseInt(this.dischargedDama || 0)),
                deathsE: Math.max(0, parseInt(this.deathsE || 0)),
                currentCensusF: Math.max(0, parseInt(this.currentCensusF || 0)),
                patientBedDays: Math.max(0, parseInt(this.patientBedDays || 0)),
            };
        },

        setCensusValue(field, rawValue, inputEl = null) {
            const strVal = String(rawValue ?? '').trim();
            if (strVal.startsWith('-')) {
                const fallback = this.lastValidCensus[field] ?? 0;
                this[field] = fallback;
                if (inputEl) inputEl.value = fallback;
                this.censusErrorField = field;
                this.censusErrorMessage = 'Invalid input refused: Patient numbers must be 0 or above (negative numbers are not allowed).';
                return false;
            }

            const parsed = strVal === '' ? 0 : parseInt(strVal, 10);
            if (Number.isNaN(parsed) || parsed < 0) {
                const fallback = this.lastValidCensus[field] ?? 0;
                this[field] = fallback;
                if (inputEl) inputEl.value = fallback;
                this.censusErrorField = field;
                this.censusErrorMessage = 'Invalid input refused: Patient numbers must be 0 or above.';
                return false;
            }

            if (field === 'currentCensusF') {
                this.currentCensusF = parsed;
                this.censusErrorField = '';
                this.censusErrorMessage = '';
                this.snapshotValidCensus();
                this.performAutosave();
                return true;
            }

            if (field === 'patientBedDays') {
                this.patientBedDays = parsed;
                this.censusErrorField = '';
                this.censusErrorMessage = '';
                this.snapshotValidCensus();
                this.performAutosave();
                return true;
            }

            const prevVal = this.lastValidCensus[field] ?? 0;
            this[field] = parsed;

            if (this.calculatedEndingF < 0) {
                const attemptedTotal = this.calculatedEndingF;
                this[field] = prevVal;
                if (inputEl) inputEl.value = prevVal;
                this.censusErrorField = field;
                this.censusErrorMessage = 'Input refused: Reducing admissions or increasing outflows to ' + parsed + ' would drop Current Admissions (7:30 AM Shift Handover) below 0 (' + attemptedTotal + '). Must stay 0 or above.';
                return false;
            }

            this.censusErrorField = '';
            this.censusErrorMessage = '';
            if (field === 'censusA') {
                this.censusAManualOverride = this.hasYesterdayIpdReport
                    ? (parsed !== parseInt(this.yesterdayIpdClosingF || 0))
                    : (parsed > 0);
            } else if (field === 'admittedFromEr') {
                this.erAdmittedManualOverride = this.hasErReport
                    ? (parsed !== parseInt(this.erAdmittedIpd || 0))
                    : (parsed > 0);
            }
            this.currentCensusF = Math.max(0, this.calculatedEndingF);
            this.snapshotValidCensus();
            this.performAutosave();
            return true;
        },

        syncCensusAFromYesterday(forceReset = true) {
            if (!this.hasYesterdayIpdReport) return;
            const target = Math.max(0, parseInt(this.yesterdayIpdClosingF || 0));
            const ok = this.setCensusValue('censusA', target, null);
            if (ok && forceReset) {
                this.censusAManualOverride = false;
            }
        },

        syncAdmittedFromEr(forceReset = true) {
            if (!this.hasErReport) return;
            const target = Math.max(0, parseInt(this.erAdmittedIpd || 0));
            const ok = this.setCensusValue('admittedFromEr', target, null);
            if (ok && forceReset) {
                this.erAdmittedManualOverride = false;
            }
        },

        async refreshCrossDeptSync() {
            try {
                const url = '{{ route("reports.ipd.cross-dept-sync") }}?date=' + encodeURIComponent(this.reportDate);
                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return;
                const payload = await res.json();
                this.hasYesterdayIpdReport = Boolean(payload.has_yesterday_ipd_report);
                this.yesterdayIpdClosingF = Math.max(0, parseInt(payload.yesterday_ipd_closing_f || 0));
                this.hasErReport = Boolean(payload.has_er_report);
                this.erAdmittedIpd = Math.max(0, parseInt(payload.er_admitted_ipd || 0));
                this.hasReceptionReport = Boolean(payload.has_reception_report);
                this.receptionNewOpd = Math.max(0, parseInt(payload.reception_new_opd || 0));

                if ({{ $mode === 'create' ? 'true' : 'false' }}) {
                    if (this.hasYesterdayIpdReport && !this.censusAManualOverride) {
                        this.syncCensusAFromYesterday(false);
                    }
                    if (this.hasErReport && !this.erAdmittedManualOverride) {
                        this.syncAdmittedFromEr(false);
                    }
                }
            } catch (e) {}
        },

        stepCensusValue(field, delta) {
            const current = Math.max(0, parseInt(this[field] || 0));
            this.setCensusValue(field, current + delta, null);
        },

        // Keeps [F] auto-calculated whenever A, B, C, or E changes
        recalcCensus() {
            if (this.calculatedEndingF < 0) {
                this.censusErrorField = 'currentCensusF';
                this.censusErrorMessage = 'Warning: Current Admissions (7:30 AM Shift Handover) cannot be less than 0.';
                this.currentCensusF = 0;
                return;
            }
            this.currentCensusF = this.calculatedEndingF;
            this.snapshotValidCensus();
            this.performAutosave();
        },

        openSectionCModal() {
            this.sectionCModalOpen = true;
            this.$nextTick(() => window.lucide?.createIcons());
        },

        // Autosave State & Methods
        isEditMode: {{ ($mode ?? 'create') === 'edit' ? 'true' : 'false' }},
        isApprovedReport: {{ ($report?->status ?? null) === 'approved' ? 'true' : 'false' }},
        canDirectApprove: {{ auth()->check() && (auth()->user()->isAdmin() || auth()->user()->isAnalyticsOfficer()) ? 'true' : 'false' }},
        alreadySubmitted: {{ ($mode ?? 'create') !== 'edit' && in_array($report?->status ?? null, ['submitted', 'approved'], true) ? 'true' : 'false' }},
        openA4Preview: false,
        autosaveStatus: 'idle',
        lastAutosavedAt: null,
        serverSaveToast: '',
        autosaveKey: 'kfh_autosave_ipd_v2_{{ $date }}_{{ \Illuminate\Support\Str::slug($shift) }}',

        init() {
            this.restoreAutosave();
            if ({{ $mode === 'create' ? 'true' : 'false' }}) {
                if (this.hasYesterdayIpdReport && !this.censusAManualOverride) {
                    this.censusA = Math.max(0, parseInt(this.yesterdayIpdClosingF || 0));
                }
                if (this.hasErReport && !this.erAdmittedManualOverride) {
                    this.admittedFromEr = Math.max(0, parseInt(this.erAdmittedIpd || 0));
                }
                this.currentCensusF = Math.max(0, this.calculatedEndingF);
            }
            if (this.totalLiveBirths !== this.totalDeliveries) {
                this.sectionCErrorField = 'newbornSplit';
                this.sectionCErrorMessage = 'Total Deliveries (' + this.totalDeliveries + ') does not match Newborn Male + Female (' + this.totalLiveBirths + '). Please update Newborn Male or Female.';
            }
            this.snapshotValidCensus();
            this.refreshCrossDeptSync();
        },

        restoreAutosave() {
            @if($mode === 'create')
            try {
                const saved = localStorage.getItem(this.autosaveKey);
                if (saved) {
                    const data = JSON.parse(saved);
                    if (data && typeof data === 'object') {
                        const keys = [
                            'activeBeds', 'censusA', 'admittedFromEr', 'admittedFromOpd',
                            'dischargedRecovered', 'dischargedDama', 'deathsE', 'currentCensusF',
                            'patientBedDays', 'nvdDeliveries', 'cSectionDeliveries', 'generalSurgery',
                            'ophthalmologySurgery', 'orthopedicSurgery', 'gynecologyOperation',
                            'newbornMale', 'newbornFemale', 'nicuAdmissions'
                        ];
                        keys.forEach(k => {
                            if (data[k] !== undefined) this[k] = Number(data[k]) || 0;
                        });
                        if (data.censusAManualOverride !== undefined) {
                            this.censusAManualOverride = Boolean(data.censusAManualOverride);
                        }
                        if (data.erAdmittedManualOverride !== undefined) {
                            this.erAdmittedManualOverride = Boolean(data.erAdmittedManualOverride);
                        }
                        if (data.auditChecks && typeof data.auditChecks === 'object') {
                            this.auditChecks = {
                                previousHandoverVerified: Boolean(data.auditChecks.previousHandoverVerified),
                                admissionsSlipsCrosschecked: Boolean(data.auditChecks.admissionsSlipsCrosschecked),
                                dischargeSummariesSigned: Boolean(data.auditChecks.dischargeSummariesSigned),
                                mortalityCertificatesLogged: Boolean(data.auditChecks.mortalityCertificatesLogged),
                            };
                        }
                        if (Array.isArray(data.nilItems)) {
                            this.nilItems = data.nilItems;
                        }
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
                    activeBeds: this.activeBeds,
                    censusA: this.censusA,
                    admittedFromEr: this.admittedFromEr,
                    admittedFromOpd: this.admittedFromOpd,
                    dischargedRecovered: this.dischargedRecovered,
                    dischargedDama: this.dischargedDama,
                    deathsE: this.deathsE,
                    currentCensusF: this.currentCensusF,
                    patientBedDays: this.patientBedDays,
                    nvdDeliveries: this.nvdDeliveries,
                    cSectionDeliveries: this.cSectionDeliveries,
                    generalSurgery: this.generalSurgery,
                    ophthalmologySurgery: this.ophthalmologySurgery,
                    orthopedicSurgery: this.orthopedicSurgery,
                    gynecologyOperation: this.gynecologyOperation,
                    newbornMale: this.newbornMale,
                    newbornFemale: this.newbornFemale,
                    nicuAdmissions: this.nicuAdmissions,
                    censusAManualOverride: this.censusAManualOverride,
                    erAdmittedManualOverride: this.erAdmittedManualOverride,
                    auditChecks: this.auditChecks,
                    nilItems: this.nilItems
                };
                localStorage.setItem(this.autosaveKey, JSON.stringify(dataToSave));
                if (window.HospitalReportAutosave) {
                    window.HospitalReportAutosave.schedule(this, 'ipd-submit-form');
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
                window.HospitalReportAutosave?.clearPending('ipd-submit-form');
            } catch(e) {}
        },

        submitAndApprove() {
            if (this.alreadySubmitted && !this.isEditMode) {
                return;
            }
            if (this.calculatedEndingF < 0 || this.currentCensusF < 0) {
                this.censusErrorField = 'currentCensusF';
                this.censusErrorMessage = 'Cannot submit: Current Admissions (7:30 AM Shift Handover) must be 0 or above.';
                return;
            }
            if (this.totalLiveBirths !== this.totalDeliveries) {
                this.sectionCErrorField = 'newbornMale';
                this.sectionCErrorMessage = 'Newborn Male + Newborn Female (' + this.totalLiveBirths + ') must strictly equal Total Deliveries (NVD + C-Section = ' + this.totalDeliveries + ').';
                this.openA4Preview = false;
                this.sectionCModalOpen = true;
                return;
            }
            if (!this.allAuditChecksConfirmed) {
                this.auditCheckError = 'Submission blocked: Please check all 4 Audit Source & Cross-Check confirmation boxes (' + this.confirmedAuditCheckCount + '/4 confirmed) before reporting.';
                return;
            }
            this.auditCheckError = '';
            this.clearAutosave();
            const form = document.getElementById('ipd-submit-form');
            if (form) {
                form.status.value = 'submitted';
                this.$nextTick(() => form.submit());
            }
        },

        async saveDraft() {
            if (this.isEditMode && {{ in_array($report?->status ?? null, ['submitted', 'approved'], true) ? 'true' : 'false' }}) {
                this.submitAndApprove();
                return;
            }
            if (this.calculatedEndingF < 0 || this.currentCensusF < 0) {
                this.censusErrorField = 'currentCensusF';
                this.censusErrorMessage = 'Cannot save: Current Admissions (7:30 AM Shift Handover) must be 0 or above.';
                return;
            }
            if (window.HospitalReportAutosave) {
                this.performAutosave();
                await window.HospitalReportAutosave.saveNow(this, 'ipd-submit-form');
                return;
            }
            this.clearAutosave();
            const form = document.getElementById('ipd-submit-form');
            if (form) {
                form.status.value = 'draft';
                this.$nextTick(() => form.submit());
            }
        }
    };
}
</script>

<div x-data="inpatientReportForm()" @input.debounce.1000ms="performAutosave()" @change.debounce.1000ms="performAutosave()" @focus.window="refreshCrossDeptSync()" class="max-w-7xl w-full min-w-0 overflow-x-clip mx-auto space-y-6">
    @include('reports.forms.partials.autosave-sync')
    @include('reports.forms.partials.history-freeze-and-audit', [
        'departmentSlug' => 'inpatient',
        'submitFormId' => 'ipd-submit-form',
        'mode' => $mode,
        'date' => $date,
        'shift' => $shift,
        'report' => $report ?? null,
        'editHistory' => $editHistory ?? null,
    ])

    {{-- Validation Errors from Server --}}
    @if($errors->any())
        <div class="no-print p-3.5 rounded-xl border border-rose-400 bg-rose-50 dark:bg-rose-950/40 dark:border-rose-700 text-xs text-rose-800 dark:text-rose-200 space-y-1">
            <div class="font-bold flex items-center gap-2">
                <i data-lucide="alert-octagon" class="w-4 h-4 text-rose-600"></i>
                <span>Inpatient Census Validation Error</span>
            </div>
            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    {{-- Cross-Department Conflict Alerts (Reception <-> IPD / Lab) --}}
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
         MINIMALIST DEPARTMENT CONTROL HEADER
         ═══════════════════════════════════════════════════════════ --}}
    <x-reports.minimal-top-bar
        department-slug="inpatient"
        form-code="ANL-IPD-03"
        icon="bed"
        accent-class="bg-[var(--hc-info)]"
        title="Inpatient (IPD) &amp; OT"
        :lead-name="$displayLeadStaff"
        :mode="$mode"
        :enable-mode-b="$enableModeB"
        :shift-options="$ipdShiftOptions"
        :auto-shift="$autoShift ?? null"
        :report="$report ?? null">
        <x-slot:controls>
            <label class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] text-xs">
                <span class="text-[11px] font-semibold text-[var(--hc-text-muted)]">Beds</span>
                <input type="number" min="1" x-model.number="activeBeds"
                       class="bg-transparent border-0 w-12 text-center font-bold font-mono text-xs text-[var(--hc-text)] outline-none p-0">
            </label>
        </x-slot:controls>

        <x-slot:metrics>
            <span class="font-mono font-semibold text-[var(--hc-text)]" x-text="currentCensusF + ' Inpatients [F]'"></span>
            <span>&middot;</span>
            <span class="font-mono" x-text="bedOccupancyRate + '% BOR'"></span>
            <span>&middot;</span>
            <span class="font-mono font-semibold"
                  :class="isCensusBalanced ? 'text-[var(--hc-success)]' : 'text-[var(--hc-danger)]'"
                  x-text="isCensusBalanced ? 'Balanced' : 'Mismatch'"></span>
            <span>&middot;</span>
            <span class="font-mono" x-text="nilItems.length + ' NIL'"></span>
        </x-slot:metrics>
    </x-reports.minimal-top-bar>

    {{-- Hidden Submit Form (All Section C fields explicitly default to 0) --}}
    <form id="ipd-submit-form" autocomplete="off" data-report-id="{{ $report?->id ?? '' }}" action="{{ $mode === 'edit' ? route('reports.update', $report) : route('reports.store') }}" method="POST">
        @csrf
        @if($mode === 'edit') @method('PUT') @endif

        <input type="hidden" name="department" value="inpatient">
        <input type="hidden" name="form_code" value="ANL-IPD-03">
        <input type="hidden" name="report_date" :value="reportDate">
        <input type="hidden" name="shift" :value="shift">
        <input type="hidden" name="lead_staff_name" :value="ipdLead">
        <input type="hidden" name="status" value="draft">

        <input type="hidden" name="form_data[header][total_active_beds]" :value="activeBeds">
        <input type="hidden" name="form_data[section_a_census][previous_admissions_a]" :value="censusA">
        <input type="hidden" name="form_data[section_a_census][previous_admissions_manually_edited]" :value="censusAManualOverride ? 1 : 0">
        <input type="hidden" name="form_data[section_a_census][newly_admitted_b]" :value="newlyAdmittedB">
        <input type="hidden" name="form_data[section_a_census][newly_admitted_from_er]" :value="admittedFromEr">
        <input type="hidden" name="form_data[section_a_census][er_admitted_manually_edited]" :value="erAdmittedManualOverride ? 1 : 0">
        <input type="hidden" name="form_data[section_a_census][newly_admitted_from_opd]" :value="admittedFromOpd">
        <input type="hidden" name="form_data[section_a_census][discharged_recovered_c1]" :value="dischargedRecovered">
        <input type="hidden" name="form_data[section_a_census][discharged_dama_c2]" :value="dischargedDama">
        <input type="hidden" name="form_data[section_a_census][total_discharged_c]" :value="totalDischargesC">
        <input type="hidden" name="form_data[section_a_census][deaths_today_e]" :value="deathsE">
        <input type="hidden" name="form_data[section_a_census][current_admissions_f]" :value="currentCensusF">
        <input type="hidden" name="form_data[section_a_census][total_patient_bed_days]" :value="patientBedDays">
        <input type="hidden" name="form_data[section_a_census][audit_checks][previous_handover_verified]" :value="auditChecks.previousHandoverVerified ? 1 : 0">
        <input type="hidden" name="form_data[section_a_census][audit_checks][admissions_slips_crosschecked]" :value="auditChecks.admissionsSlipsCrosschecked ? 1 : 0">
        <input type="hidden" name="form_data[section_a_census][audit_checks][discharge_summaries_signed]" :value="auditChecks.dischargeSummariesSigned ? 1 : 0">
        <input type="hidden" name="form_data[section_a_census][audit_checks][mortality_certificates_logged]" :value="auditChecks.mortalityCertificatesLogged ? 1 : 0">

        {{-- Section C: Always reported even when 0 --}}
        <input type="hidden" name="form_data[section_c_maternity][nvd_normal_delivery]" :value="nvdDeliveries">
        <input type="hidden" name="form_data[section_c_maternity][c_section_delivery]" :value="cSectionDeliveries">
        <input type="hidden" name="form_data[section_c_maternity][general_surgery]" :value="generalSurgery">
        <input type="hidden" name="form_data[section_c_maternity][ophthalmology_surgery]" :value="ophthalmologySurgery">
        <input type="hidden" name="form_data[section_c_maternity][orthopedic_surgery]" :value="orthopedicSurgery">
        <input type="hidden" name="form_data[section_c_maternity][gynecology_operation]" :value="gynecologyOperation">
        <input type="hidden" name="form_data[section_c_maternity][newborn_male]" :value="newbornMale">
        <input type="hidden" name="form_data[section_c_maternity][newborn_female]" :value="newbornFemale">
        <input type="hidden" name="form_data[section_c_maternity][nicu_admissions]" :value="nicuAdmissions">
        <input type="hidden" name="form_data[section_c_maternity][total_deliveries]" :value="totalDeliveries">
        <input type="hidden" name="form_data[section_c_maternity][total_ot_surgeries]" :value="totalOtSurgeries">
        <input type="hidden" name="form_data[section_c_maternity][total_live_births]" :value="totalLiveBirths">
        <input type="hidden" name="form_data[section_c_maternity][total_maternity_and_ot]" :value="sectionCSum">

        {{-- Section D: IPD NIL / Out-of-Stock Items --}}
        <template x-for="(nilRow, nIdx) in nilItems" :key="'h-nil-'+nIdx">
            <div>
                <input type="hidden" :name="`form_data[section_d_nil_items][items][${nIdx}][item]`" :value="nilRow.item">
                <input type="hidden" :name="`form_data[section_d_nil_items][items][${nIdx}][unit]`" :value="nilRow.unit">
                <input type="hidden" :name="`form_data[section_d_nil_items][items][${nIdx}][qty]`" :value="nilRow.qty">
            </div>
        </template>
    </form>

    {{-- ═══════════════════════════════════════════════════════════
         MODE A: CLINICAL PAPER SHEET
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
                                INPATIENT DEPARTMENT (IPD) 7:30 AM SHIFT HANDOVER BED CENSUS &amp; OT REGISTER
                            </p>
                        </div>
                    </div>
                    <div class="text-right">
                        <div class="inline-block px-2.5 py-1 bg-[var(--hc-text)] text-[var(--hc-surface)] font-mono font-bold text-xs rounded">
                            FORM ID: ANL-IPD-03
                        </div>
                        <div class="text-[10px] text-[var(--hc-text-muted)] font-mono mt-1">SHIFT A: 7:30 AM - 7:30 PM &bull; SHIFT B: 7:30 PM - 7:30 AM</div>
                    </div>
                </div>

                <div class="paper-metadata-bar">
                    <div>
                        <span class="font-bold text-[var(--hc-text)]">REPORT DATE:</span>
                        <input type="date" x-model="reportDate" class="paper-input ml-2 font-mono text-xs">
                    </div>
                    <div>
                        <span class="font-bold text-[var(--hc-text)]">ACTIVE BED CAPACITY:</span>
                        <input type="number" x-model.number="activeBeds" class="paper-input ml-2 w-16 font-bold text-center">
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="font-bold text-[var(--hc-text)]">CHARGE NURSE / LEAD:</span>
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 font-bold text-xs text-slate-900 dark:text-white border border-slate-300 dark:border-slate-700">
                            {{ $displayLeadStaff }}
                        </span>
                    </div>
                </div>
            </div>

            {{-- Section A: Self-Balancing Bed Census Reconciliation ([A] + [B] - [C] - [E] = [F], no [D]) --}}
            <div class="paper-section">
                <div class="paper-section-header flex items-center justify-between flex-wrap gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[var(--hc-text)]">
                        SECTION A — STRICT SELF-BALANCING DAILY BED CENSUS RECONCILIATION (7:30 AM HANDOVER)
                    </span>
                    <div class="flex flex-wrap items-center gap-2 text-[11px] font-mono">
                        <template x-if="hasYesterdayIpdReport">
                            <span class="px-2 py-0.5 rounded bg-indigo-500/10 text-indigo-700 dark:text-indigo-300 border border-indigo-500/20"
                                  x-text="'Yesterday [=F]: ' + yesterdayIpdClosingF"></span>
                        </template>
                        <template x-if="hasErReport">
                            <span class="px-2 py-0.5 rounded bg-amber-500/10 text-amber-700 dark:text-amber-300 border border-amber-500/20"
                                  x-text="'ER -> IPD: ' + erAdmittedIpd"></span>
                        </template>
                        <template x-if="hasReceptionReport">
                            <span class="px-2 py-0.5 rounded bg-sky-500/10 text-sky-700 dark:text-sky-300 border border-sky-500/20"
                                  x-text="'Reception OPD: ' + receptionNewOpd"></span>
                        </template>
                    </div>
                </div>

                {{-- Cross-Department & Yesterday Closing Sync Conflict Banners --}}
                <template x-if="isPreviousCensusConflict">
                    <div class="mb-3 p-3 rounded-lg border border-amber-400 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-700 text-xs text-amber-800 dark:text-amber-200 flex flex-wrap items-center justify-between gap-2 font-semibold">
                        <span class="flex items-center gap-2">
                            <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 shrink-0"></i>
                            <span x-text="'Handover Variance: Yesterday closed [=F] at ' + yesterdayIpdClosingF + ', while today opening [A] is ' + censusA + ' (variance: ' + previousCensusVariance + ').'"></span>
                        </span>
                        <button type="button" @click="syncCensusAFromYesterday(true)" class="px-2.5 py-1 rounded-md bg-amber-600 text-white font-bold text-[11px] hover:bg-amber-700 transition cursor-pointer">
                            <span x-text="'Sync [A] to ' + yesterdayIpdClosingF"></span>
                        </button>
                    </div>
                </template>
                <template x-if="isErAdmittedConflict">
                    <div class="mb-3 p-3 rounded-lg border border-amber-400 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-700 text-xs text-amber-800 dark:text-amber-200 flex flex-wrap items-center justify-between gap-2 font-semibold">
                        <span class="flex items-center gap-2">
                            <i data-lucide="git-compare" class="w-4 h-4 text-amber-600 shrink-0"></i>
                            <span x-text="'ER -> IPD Conflict: Emergency transferred ' + erAdmittedIpd + ' patient(s) to IPD, while IPD logged ' + admittedFromEr + ' (variance: ' + erAdmittedVariance + ').'"></span>
                        </span>
                        <button type="button" @click="syncAdmittedFromEr(true)" class="px-2.5 py-1 rounded-md bg-amber-600 text-white font-bold text-[11px] hover:bg-amber-700 transition cursor-pointer">
                            <span x-text="'Match ER (' + erAdmittedIpd + ')'"></span>
                        </button>
                    </div>
                </template>
                <template x-if="isOpdAdmittedExceedsReception">
                    <div class="mb-3 p-3 rounded-lg border border-amber-400 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-700 text-xs text-amber-800 dark:text-amber-200 flex items-center gap-2 font-semibold">
                        <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 shrink-0"></i>
                        <span x-text="'Reception -> IPD Warning: IPD logged ' + admittedFromOpd + ' OPD admissions, exceeding Reception New OPD registrations (' + receptionNewOpd + ').'"></span>
                    </div>
                </template>

                {{-- Live Refusal & Error Highlight Banner --}}
                <template x-if="censusErrorMessage">
                    <div class="mb-3 p-3 rounded-lg border border-rose-400 bg-rose-50 dark:bg-rose-950/40 dark:border-rose-700 text-xs text-rose-700 dark:text-rose-300 flex items-center justify-between gap-2 font-semibold animate-pulse">
                        <span class="flex items-center gap-2">
                            <i data-lucide="alert-octagon" class="w-4 h-4 text-rose-600 shrink-0"></i>
                            <span x-text="censusErrorMessage"></span>
                        </span>
                        <button type="button" @click="censusErrorMessage = ''; censusErrorField = ''" class="text-rose-600 font-bold hover:opacity-75">&times;</button>
                    </div>
                </template>
                <template x-if="auditCheckError">
                    <div class="mb-3 p-3 rounded-lg border border-amber-400 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-700 text-xs text-amber-800 dark:text-amber-200 flex items-center justify-between gap-2 font-semibold">
                        <span class="flex items-center gap-2">
                            <i data-lucide="shield-alert" class="w-4 h-4 text-amber-600 shrink-0"></i>
                            <span x-text="auditCheckError"></span>
                        </span>
                        <button type="button" @click="auditCheckError = ''" class="text-amber-700 font-bold hover:opacity-75">&times;</button>
                    </div>
                </template>

                <table class="hc-table text-xs">
                    <thead>
                        <tr>
                            <th class="w-16 text-center">Step</th>
                            <th>Census Variable Description</th>
                            <th class="text-center w-32">Daily Patient Count</th>
                            <th>
                                <div class="flex items-center justify-between gap-2">
                                    <span>Audit Source &amp; Cross-Check (Required)</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-mono"
                                          :class="allAuditChecksConfirmed ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-amber-500/15 text-amber-700 dark:text-amber-300'"
                                          x-text="confirmedAuditCheckCount + '/4 Confirmed'"></span>
                                </div>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="font-bold font-mono text-center text-[var(--hc-text-muted)]">[A]</td>
                            <td class="font-semibold text-[var(--hc-text)]">Previous Admissions (7:30 AM Opening Census)</td>
                            <td class="text-center">
                                <input type="number" min="0" :value="censusA" @input="setCensusValue('censusA', $event.target.value, $event.target)"
                                       :class="censusErrorField === 'censusA' ? 'border-rose-500 ring-2 ring-rose-500/40 bg-rose-500/10 text-rose-600' : (isPreviousCensusConflict ? 'border-amber-500 ring-2 ring-amber-500/35 bg-amber-500/10 text-amber-700 dark:text-amber-300' : '')"
                                       class="paper-input text-center w-24 font-bold transition">
                                <template x-if="hasYesterdayIpdReport">
                                    <div class="mt-1 text-[10px] font-mono"
                                         :class="isPreviousCensusConflict ? 'text-amber-600 dark:text-amber-400 font-bold' : 'text-emerald-600 dark:text-emerald-400'">
                                        <span x-text="isPreviousCensusConflict ? ('Yesterday [=F]: ' + yesterdayIpdClosingF) : 'Synced w/ yesterday [=F]'"></span>
                                    </div>
                                </template>
                            </td>
                            <td>
                                <label class="inline-flex items-start gap-2 cursor-pointer px-2 py-1 rounded-md border transition select-none"
                                       :class="auditChecks.previousHandoverVerified ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-800 dark:text-emerald-200' : (auditCheckError ? 'border-rose-500 ring-1 ring-rose-500/40 bg-rose-500/10 text-rose-700 dark:text-rose-300' : 'border-[var(--hc-border)] bg-[var(--hc-surface-alt)] text-[var(--hc-text)]')">
                                    <input type="checkbox" x-model="auditChecks.previousHandoverVerified" @change="if(allAuditChecksConfirmed) auditCheckError = ''; performAutosave()"
                                           class="mt-0.5 h-3.5 w-3.5 rounded border-slate-400 text-emerald-600 focus:ring-emerald-500 shrink-0">
                                    <span class="text-[11px] font-medium leading-snug">Verified from yesterday's 7:30 AM handover register</span>
                                </label>
                            </td>
                        </tr>
                        <tr class="bg-[var(--hc-surface-alt)]">
                            <td class="font-bold font-mono text-center text-[var(--hc-success)]">[+B]</td>
                            <td class="font-bold text-[var(--hc-text)]">Newly Admitted Today</td>
                            <td class="text-center font-mono font-bold text-[var(--hc-success)] text-sm" x-text="newlyAdmittedB"></td>
                            <td class="text-xs space-y-1.5">
                                <div>
                                    Source: E.R (<input type="number" min="0" :value="admittedFromEr" @input="setCensusValue('admittedFromEr', $event.target.value, $event.target)"
                                                       :class="censusErrorField === 'admittedFromEr' ? 'border-rose-500 ring-2 ring-rose-500/40 bg-rose-500/10 text-rose-600' : (isErAdmittedConflict ? 'border-amber-500 ring-2 ring-amber-500/35 bg-amber-500/10 text-amber-700 dark:text-amber-300' : '')"
                                                       class="paper-input w-14 text-center font-bold text-[var(--hc-warning)] transition">) +
                                    OPD (<input type="number" min="0" :value="admittedFromOpd" @input="setCensusValue('admittedFromOpd', $event.target.value, $event.target)"
                                                :class="censusErrorField === 'admittedFromOpd' ? 'border-rose-500 ring-2 ring-rose-500/40 bg-rose-500/10 text-rose-600' : (isOpdAdmittedExceedsReception ? 'border-amber-500 ring-2 ring-amber-500/35 bg-amber-500/10' : '')"
                                                class="paper-input w-14 text-center font-bold transition">)
                                    <template x-if="hasErReport">
                                        <span class="ml-1.5 text-[10px] font-mono" :class="isErAdmittedConflict ? 'text-amber-600 dark:text-amber-400 font-bold' : 'text-emerald-600 dark:text-emerald-400'"
                                              x-text="isErAdmittedConflict ? ('ER: ' + erAdmittedIpd) : 'ER Synced'"></span>
                                    </template>
                                </div>
                                <label class="inline-flex items-start gap-2 cursor-pointer px-2 py-1 rounded-md border transition select-none"
                                       :class="auditChecks.admissionsSlipsCrosschecked ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-800 dark:text-emerald-200' : (auditCheckError ? 'border-rose-500 ring-1 ring-rose-500/40 bg-rose-500/10 text-rose-700 dark:text-rose-300' : 'border-[var(--hc-border)] bg-[var(--hc-surface)] text-[var(--hc-text)]')">
                                    <input type="checkbox" x-model="auditChecks.admissionsSlipsCrosschecked" @change="if(allAuditChecksConfirmed) auditCheckError = ''; performAutosave()"
                                           class="mt-0.5 h-3.5 w-3.5 rounded border-slate-400 text-emerald-600 focus:ring-emerald-500 shrink-0">
                                    <span class="text-[11px] font-medium leading-snug">Cross-checked against Emergency &amp; OPD admission slips</span>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono text-center text-[var(--hc-danger)]">[-C]</td>
                            <td class="font-semibold text-[var(--hc-text)]">Discharged Today</td>
                            <td class="text-center font-mono font-bold text-sm" x-text="totalDischargesC"></td>
                            <td class="text-xs space-y-1.5">
                                <div>
                                    Recovered (<input type="number" min="0" :value="dischargedRecovered" @input="setCensusValue('dischargedRecovered', $event.target.value, $event.target)"
                                                      :class="censusErrorField === 'dischargedRecovered' ? 'border-rose-500 ring-2 ring-rose-500/40 bg-rose-500/10 text-rose-600' : ''"
                                                      class="paper-input w-14 text-center transition">) +
                                    <abbr title="Discharged Against Medical Advice (Left Against Medical Advice)"
                                          aria-label="Discharged Against Medical Advice"
                                          class="font-bold text-[var(--hc-danger)] underline decoration-dotted cursor-help">DAMA</abbr>
                                    (<input type="number" min="0" :value="dischargedDama" @input="setCensusValue('dischargedDama', $event.target.value, $event.target)"
                                            :class="censusErrorField === 'dischargedDama' ? 'border-rose-500 ring-2 ring-rose-500/40 bg-rose-500/10 text-rose-600' : ''"
                                            title="Discharged Against Medical Advice" class="paper-input w-14 text-center text-[var(--hc-danger)] transition">)
                                </div>
                                <label class="inline-flex items-start gap-2 cursor-pointer px-2 py-1 rounded-md border transition select-none"
                                       :class="auditChecks.dischargeSummariesSigned ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-800 dark:text-emerald-200' : (auditCheckError ? 'border-rose-500 ring-1 ring-rose-500/40 bg-rose-500/10 text-rose-700 dark:text-rose-300' : 'border-[var(--hc-border)] bg-[var(--hc-surface-alt)] text-[var(--hc-text)]')">
                                    <input type="checkbox" x-model="auditChecks.dischargeSummariesSigned" @change="if(allAuditChecksConfirmed) auditCheckError = ''; performAutosave()"
                                           class="mt-0.5 h-3.5 w-3.5 rounded border-slate-400 text-emerald-600 focus:ring-emerald-500 shrink-0">
                                    <span class="text-[11px] font-medium leading-snug">Physician discharge summaries signed &amp; verified</span>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono text-center text-[var(--hc-danger)]">[-E]</td>
                            <td class="font-bold text-[var(--hc-danger)]">Inpatient Deaths Today</td>
                            <td class="text-center">
                                <input type="number" min="0" :value="deathsE" @input="setCensusValue('deathsE', $event.target.value, $event.target)"
                                       :class="censusErrorField === 'deathsE' ? 'border-rose-500 ring-2 ring-rose-500/40 bg-rose-500/10 text-rose-600' : ''"
                                       class="paper-input text-center w-24 text-[var(--hc-danger)] font-bold transition">
                            </td>
                            <td>
                                <label class="inline-flex items-start gap-2 cursor-pointer px-2 py-1 rounded-md border transition select-none"
                                       :class="auditChecks.mortalityCertificatesLogged ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-800 dark:text-emerald-200' : (auditCheckError ? 'border-rose-500 ring-1 ring-rose-500/40 bg-rose-500/10 text-rose-700 dark:text-rose-300' : 'border-[var(--hc-border)] bg-[var(--hc-surface-alt)] text-[var(--hc-text)]')">
                                    <input type="checkbox" x-model="auditChecks.mortalityCertificatesLogged" @change="if(allAuditChecksConfirmed) auditCheckError = ''; performAutosave()"
                                           class="mt-0.5 h-3.5 w-3.5 rounded border-slate-400 text-emerald-600 focus:ring-emerald-500 shrink-0">
                                    <span class="text-[11px] font-medium leading-snug">Clinical death certificates completed &amp; logged</span>
                                </label>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="bg-[var(--hc-surface-alt)] font-bold text-xs border-t-2 border-[var(--hc-text)]"
                            :class="censusErrorMessage ? 'bg-rose-500/10 border-rose-500' : ''">
                            <td class="font-mono text-center text-[var(--color-primary)]">[=F]</td>
                            <td class="text-[var(--hc-text)] uppercase">CURRENT ADMISSIONS (7:30 AM Shift Handover)</td>
                            <td class="text-center">
                                <input type="number" min="0" :value="currentCensusF" @input="setCensusValue('currentCensusF', $event.target.value, $event.target)"
                                       :class="censusErrorField === 'currentCensusF' ? 'border-rose-500 ring-2 ring-rose-500/40 bg-rose-500/10 text-rose-600' : ''"
                                       class="paper-input text-center w-24 font-black text-sm text-[var(--color-primary)] transition">
                            </td>
                            <td class="font-mono text-xs font-bold" :style="(isCensusBalanced && !censusErrorMessage) ? 'color: var(--hc-success);' : 'color: var(--hc-danger);'">
                                Formula Status:
                                <span x-text="isCensusBalanced ? 'BALANCED [A+B-C-E = ' + calculatedEndingF + ']' : 'MISMATCH (Expected: ' + calculatedEndingF + ' vs Entered: ' + currentCensusF + ')'"></span>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            {{-- Section C: Maternity, Labor, Newborn & OT Register (Large + Sign Popup, Always Reports 0) --}}
            <div class="paper-section space-y-3">
                <div class="paper-section-header flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[var(--hc-text)]">
                        SECTION C — MATERNITY, LABOR, NEWBORN DELIVERY &amp; OT REGISTER
                    </span>
                    <div class="flex flex-wrap items-center gap-2 text-xs font-mono">
                        <span class="px-2.5 py-0.5 rounded-full bg-[var(--color-primary)]/10 text-[var(--color-primary)] font-bold">
                            Sum Total: <strong x-text="sectionCSum"></strong>
                        </span>
                        <span class="text-[11px] text-[var(--hc-text-muted)]"
                              x-text="'Deliveries: ' + totalDeliveries + ' · OT Surgeries: ' + totalOtSurgeries + ' · Births & NICU: ' + totalNewbornAndNicu"></span>
                    </div>
                </div>

                <template x-if="totalLiveBirths !== totalDeliveries">
                    <div class="p-3 rounded-lg border border-amber-400 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-700 text-xs text-amber-800 dark:text-amber-200 flex items-center justify-between gap-2 font-semibold">
                        <span class="flex items-center gap-2">
                            <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 shrink-0"></i>
                            <span x-text="'Please update Newborn Male / Female: Deliveries (NVD + C-Section) = ' + totalDeliveries + ', while Newborn Male + Female = ' + totalLiveBirths + '.'"></span>
                        </span>
                        <button type="button" @click="openSectionCModal()" class="px-2.5 py-1 rounded bg-amber-600 text-white text-[11px] font-bold shrink-0 cursor-pointer">Update Newborns</button>
                    </div>
                </template>

                <div class="p-3.5 rounded-xl border bg-[var(--hc-surface)] flex flex-col sm:flex-row sm:items-center justify-between gap-4"
                     :class="totalLiveBirths !== totalDeliveries ? 'border-amber-400 ring-1 ring-amber-400/40' : 'border-[var(--hc-border)]'">
                    <div class="space-y-2 flex-1">
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="px-2 py-0.5 rounded-md border text-[11px] font-semibold"
                                  :class="nvdDeliveries > 0 ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-700 dark:text-emerald-300' : 'bg-[var(--hc-surface-alt)] border-[var(--hc-border)] text-[var(--hc-text-muted)]'">
                                NVD: <strong class="font-mono" x-text="nvdDeliveries"></strong>
                            </span>
                            <span class="px-2 py-0.5 rounded-md border text-[11px] font-semibold"
                                  :class="cSectionDeliveries > 0 ? 'bg-amber-500/10 border-amber-500/30 text-amber-700 dark:text-amber-300' : 'bg-[var(--hc-surface-alt)] border-[var(--hc-border)] text-[var(--hc-text-muted)]'">
                                C-Section: <strong class="font-mono" x-text="cSectionDeliveries"></strong>
                            </span>
                            <span class="px-2 py-0.5 rounded-md border text-[11px] font-semibold"
                                  :class="nicuAdmissions > 0 ? 'bg-cyan-500/10 border-cyan-500/30 text-cyan-700 dark:text-cyan-300' : 'bg-[var(--hc-surface-alt)] border-[var(--hc-border)] text-[var(--hc-text-muted)]'">
                                NICU: <strong class="font-mono" x-text="nicuAdmissions"></strong>
                            </span>
                            <span class="px-2 py-0.5 rounded-md border text-[11px] font-semibold"
                                  :class="newbornMale > 0 ? 'bg-sky-500/10 border-sky-500/30 text-sky-700 dark:text-sky-300' : 'bg-[var(--hc-surface-alt)] border-[var(--hc-border)] text-[var(--hc-text-muted)]'">
                                Newborn M: <strong class="font-mono" x-text="newbornMale"></strong>
                            </span>
                            <span class="px-2 py-0.5 rounded-md border text-[11px] font-semibold"
                                  :class="newbornFemale > 0 ? 'bg-pink-500/10 border-pink-500/30 text-pink-700 dark:text-pink-300' : 'bg-[var(--hc-surface-alt)] border-[var(--hc-border)] text-[var(--hc-text-muted)]'">
                                Newborn F: <strong class="font-mono" x-text="newbornFemale"></strong>
                            </span>
                            <span class="px-2 py-0.5 rounded-md border text-[11px] font-semibold"
                                  :class="generalSurgery > 0 ? 'bg-indigo-500/10 border-indigo-500/30 text-indigo-700 dark:text-indigo-300' : 'bg-[var(--hc-surface-alt)] border-[var(--hc-border)] text-[var(--hc-text-muted)]'">
                                General Surgery: <strong class="font-mono" x-text="generalSurgery"></strong>
                            </span>
                            <span class="px-2 py-0.5 rounded-md border text-[11px] font-semibold"
                                  :class="ophthalmologySurgery > 0 ? 'bg-indigo-500/10 border-indigo-500/30 text-indigo-700 dark:text-indigo-300' : 'bg-[var(--hc-surface-alt)] border-[var(--hc-border)] text-[var(--hc-text-muted)]'">
                                Ophthalmology Surgery: <strong class="font-mono" x-text="ophthalmologySurgery"></strong>
                            </span>
                            <span class="px-2 py-0.5 rounded-md border text-[11px] font-semibold"
                                  :class="orthopedicSurgery > 0 ? 'bg-indigo-500/10 border-indigo-500/30 text-indigo-700 dark:text-indigo-300' : 'bg-[var(--hc-surface-alt)] border-[var(--hc-border)] text-[var(--hc-text-muted)]'">
                                Orthopedic Surgery: <strong class="font-mono" x-text="orthopedicSurgery"></strong>
                            </span>
                            <span class="px-2 py-0.5 rounded-md border text-[11px] font-semibold"
                                  :class="gynecologyOperation > 0 ? 'bg-purple-500/10 border-purple-500/30 text-purple-700 dark:text-purple-300' : 'bg-[var(--hc-surface-alt)] border-[var(--hc-border)] text-[var(--hc-text-muted)]'">
                                Gynecology Operation: <strong class="font-mono" x-text="gynecologyOperation"></strong>
                            </span>
                        </div>
                        <p class="text-[11px] text-[var(--hc-text-muted)]">
                            Unfilled items stay <strong>0</strong> and are automatically reported as 0 &bull; Sum Total combines all Maternity, Newborn, NICU &amp; OT entries.
                        </p>
                    </div>

                    <button type="button"
                            @click="openSectionCModal()"
                            data-audit-section-c-trigger="true"
                            class="shrink-0 flex flex-col items-center justify-center px-5 py-3 rounded-2xl border-2 border-dashed border-[var(--color-primary)]/45 hover:border-[var(--color-primary)] bg-[var(--color-primary)]/[0.04] hover:bg-[var(--color-primary)]/[0.1] transition cursor-pointer group">
                        <span class="w-11 h-11 rounded-xl bg-[var(--color-primary)] text-white flex items-center justify-center shadow-md group-hover:scale-105 transition-transform text-2xl font-light leading-none">+</span>
                        <span class="text-[11px] font-bold text-[var(--hc-text)] mt-1.5">Log Deliveries &amp; OT</span>
                    </button>
                </div>
            </div>

            {{-- Section D: IPD NIL / Out-of-Stock Items --}}
            @include('reports.forms.partials.ipd-nil-items')

            <div class="pt-4 mt-6 border-t-2 border-[var(--hc-text)] flex flex-col sm:flex-row items-center justify-between text-xs text-[var(--hc-text-muted)]">
                <div>
                    <div>IPD Charge Nurse / Ward Supervisor: <strong class="text-[var(--hc-text)]" x-text="ipdLead"></strong></div>
                    <div class="text-[11px] font-mono mt-0.5">Mathematical Balance Certified via Daily Census Engine (Shift A: 7:30 AM – 7:30 PM | Shift B: 7:30 PM – 7:30 AM)</div>
                </div>
                <div class="text-right mt-2 sm:mt-0">
                    <div class="text-[var(--hc-success)] font-mono font-bold">MATHEMATICAL BALANCE CERTIFIED</div>
                </div>
            </div>
        </div>
    </div>

    @if($enableModeB)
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
                    <h2 class="text-base font-bold text-[var(--hc-text)]">Mode B — Fast Step-by-Step Bed Census Balancing</h2>
                    <p class="text-xs text-[var(--hc-text-muted)]">Auto-calculating [A+B-C-E=F] &bull; 7:30 AM Shift Handover</p>
                </div>
            </div>
            <div class="flex items-center gap-3 text-xs">
                <div class="hc-badge" :class="isCensusBalanced ? 'hc-badge-success' : 'hc-badge-danger'">
                    <span class="status-dot" :class="isCensusBalanced ? 'status-dot-success' : 'status-dot-danger'"></span>
                    <span x-text="isCensusBalanced ? '100% Balanced' : 'Unbalanced Formula'"></span>
                </div>
                <div class="hc-badge hc-badge-brand">
                    <span class="font-bold">Occupancy:</span>
                    <span class="font-mono font-bold" x-text="bedOccupancyRate + '%'"></span>
                </div>
                <button type="button" @click="viewMode = 'paper'" class="btn btn-secondary btn-xs">
                    <i data-lucide="file-text" class="w-3.5 h-3.5"></i>
                    <span>Switch to A4 View</span>
                </button>
            </div>
        </div>

        <!-- Guided Section A -->
        <div class="hc-card space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-[var(--hc-border)]">
                <div class="flex items-center gap-2">
                    <span class="hc-badge hc-badge-brand">SECTION A</span>
                    <h3 class="text-sm font-bold text-[var(--hc-text)]">Bed Census Reconciliation Formula (7:30 AM Handover)</h3>
                </div>
                <div class="text-xs font-mono font-semibold" :style="isCensusBalanced ? 'color: var(--hc-success);' : 'color: var(--hc-danger);'">
                    Formula: [<span x-text="censusA"></span> + <span x-text="newlyAdmittedB"></span> - <span x-text="totalDischargesC"></span> - <span x-text="deathsE"></span>] = <strong x-text="calculatedEndingF"></strong>
                </div>
            </div>

            <template x-if="censusErrorMessage">
                <div class="p-3 rounded-lg border border-rose-400 bg-rose-50 dark:bg-rose-950/40 dark:border-rose-700 text-xs text-rose-700 dark:text-rose-300 flex items-center justify-between gap-2 font-semibold">
                    <span class="flex items-center gap-2">
                        <i data-lucide="alert-octagon" class="w-4 h-4 text-rose-600 shrink-0"></i>
                        <span x-text="censusErrorMessage"></span>
                    </span>
                    <button type="button" @click="censusErrorMessage = ''; censusErrorField = ''" class="text-rose-600 font-bold">&times;</button>
                </div>
            </template>

            <template x-if="isPreviousCensusConflict || isErAdmittedConflict">
                <div class="p-3 rounded-lg border border-amber-400 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-700 text-xs text-amber-800 dark:text-amber-200 flex flex-wrap items-center justify-between gap-2 font-semibold">
                    <span class="flex items-center gap-2">
                        <i data-lucide="git-compare" class="w-4 h-4 text-amber-600 shrink-0"></i>
                        <span x-text="(isPreviousCensusConflict ? ('Yesterday [=F]=' + yesterdayIpdClosingF + ' vs [A]=' + censusA + '. ') : '') + (isErAdmittedConflict ? ('ER->IPD=' + erAdmittedIpd + ' vs IPD=' + admittedFromEr + '.') : '')"></span>
                    </span>
                    <div class="flex items-center gap-1.5">
                        <button type="button" x-show="isPreviousCensusConflict" @click="syncCensusAFromYesterday(true)" class="px-2 py-1 rounded bg-amber-600 text-white text-[11px] font-bold hover:bg-amber-700 cursor-pointer" x-text="'Sync [A] (' + yesterdayIpdClosingF + ')'"></button>
                        <button type="button" x-show="isErAdmittedConflict" @click="syncAdmittedFromEr(true)" class="px-2 py-1 rounded bg-amber-600 text-white text-[11px] font-bold hover:bg-amber-700 cursor-pointer" x-text="'Match ER (' + erAdmittedIpd + ')'"></button>
                    </div>
                </div>
            </template>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="p-4 rounded-md border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] space-y-2"
                     :class="censusErrorField === 'censusA' ? 'border-rose-500 ring-2 ring-rose-500/30 bg-rose-500/5' : (isPreviousCensusConflict ? 'border-amber-500 ring-2 ring-amber-500/30 bg-amber-500/5' : '')">
                    <span class="font-bold text-xs text-[var(--hc-text)]">1. Previous Admissions [A]</span>
                    <p class="text-[11px] text-[var(--hc-text-muted)]">7:30 AM handover starting census</p>
                    <div class="flex items-center gap-1 pt-1">
                        <button type="button" @click="stepCensusValue('censusA', -1)" class="w-8 h-8 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] text-xs font-bold">-</button>
                        <input type="number" min="0" :value="censusA" @input="setCensusValue('censusA', $event.target.value, $event.target)" class="hc-input text-center font-bold text-sm w-24">
                        <button type="button" @click="stepCensusValue('censusA', 1)" class="w-8 h-8 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] text-xs font-bold">+</button>
                    </div>
                </div>

                <div class="p-4 rounded-md border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-xs text-[var(--hc-brand)]">2. New Admissions [B]</span>
                        <span class="font-mono font-bold text-xs text-[var(--hc-brand)]" x-text="'Total: ' + newlyAdmittedB"></span>
                    </div>
                    <div class="grid grid-cols-2 gap-2 pt-1">
                        <div>
                            <label class="hc-label">From E.R</label>
                            <div class="flex items-center gap-0.5">
                                <button type="button" @click="stepCensusValue('admittedFromEr', -1)" class="w-6 h-6 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] text-xs font-bold">-</button>
                                <input type="number" min="0" :value="admittedFromEr" @input="setCensusValue('admittedFromEr', $event.target.value, $event.target)" :class="censusErrorField === 'admittedFromEr' ? 'border-rose-500 bg-rose-500/10 text-rose-600' : ''" class="hc-input text-center font-bold text-xs w-12 py-0.5">
                                <button type="button" @click="stepCensusValue('admittedFromEr', 1)" class="w-6 h-6 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] text-xs font-bold">+</button>
                            </div>
                        </div>
                        <div>
                            <label class="hc-label">From OPD</label>
                            <div class="flex items-center gap-0.5">
                                <button type="button" @click="stepCensusValue('admittedFromOpd', -1)" class="w-6 h-6 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] text-xs font-bold">-</button>
                                <input type="number" min="0" :value="admittedFromOpd" @input="setCensusValue('admittedFromOpd', $event.target.value, $event.target)" :class="censusErrorField === 'admittedFromOpd' ? 'border-rose-500 bg-rose-500/10 text-rose-600' : ''" class="hc-input text-center font-bold text-xs w-12 py-0.5">
                                <button type="button" @click="stepCensusValue('admittedFromOpd', 1)" class="w-6 h-6 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] text-xs font-bold">+</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="p-4 rounded-md border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-xs text-[var(--hc-success)]">3. Discharges [C]</span>
                        <span class="font-mono font-bold text-xs text-[var(--hc-success)]" x-text="'Total: ' + totalDischargesC"></span>
                    </div>
                    <div class="grid grid-cols-2 gap-2 pt-1">
                        <div>
                            <label class="hc-label">Recovered</label>
                            <div class="flex items-center gap-0.5">
                                <button type="button" @click="stepCensusValue('dischargedRecovered', -1)" class="w-6 h-6 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] text-xs font-bold">-</button>
                                <input type="number" min="0" :value="dischargedRecovered" @input="setCensusValue('dischargedRecovered', $event.target.value, $event.target)" :class="censusErrorField === 'dischargedRecovered' ? 'border-rose-500 bg-rose-500/10 text-rose-600' : ''" class="hc-input text-center font-bold text-xs w-12 py-0.5">
                                <button type="button" @click="stepCensusValue('dischargedRecovered', 1)" class="w-6 h-6 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] text-xs font-bold">+</button>
                            </div>
                        </div>
                        <div>
                            <label class="hc-label cursor-help underline decoration-dotted" title="Discharged Against Medical Advice">DAMA</label>
                            <div class="flex items-center gap-0.5">
                                <button type="button" @click="stepCensusValue('dischargedDama', -1)" class="w-6 h-6 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] text-xs font-bold">-</button>
                                <input type="number" min="0" :value="dischargedDama" @input="setCensusValue('dischargedDama', $event.target.value, $event.target)" :class="censusErrorField === 'dischargedDama' ? 'border-rose-500 bg-rose-500/10 text-rose-600' : ''" title="Discharged Against Medical Advice" class="hc-input text-center font-bold text-xs w-12 py-0.5">
                                <button type="button" @click="stepCensusValue('dischargedDama', 1)" class="w-6 h-6 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] text-xs font-bold">+</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2">
                <div class="p-3 rounded-md border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] space-y-1"
                     :class="censusErrorField === 'deathsE' ? 'border-rose-500 ring-2 ring-rose-500/30 bg-rose-500/5' : ''">
                    <span class="text-xs font-bold block text-[var(--hc-danger)]">Deaths Today [E]</span>
                    <div class="flex items-center gap-1">
                        <button type="button" @click="stepCensusValue('deathsE', -1)" class="w-7 h-7 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] text-xs font-bold">-</button>
                        <input type="number" min="0" :value="deathsE" @input="setCensusValue('deathsE', $event.target.value, $event.target)" class="hc-input text-center font-bold text-sm w-20 text-[var(--hc-danger)]">
                        <button type="button" @click="stepCensusValue('deathsE', 1)" class="w-7 h-7 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] text-xs font-bold">+</button>
                    </div>
                </div>

                <div class="p-3 rounded-md border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] space-y-1"
                     :class="censusErrorField === 'currentCensusF' ? 'border-rose-500 ring-2 ring-rose-500/30 bg-rose-500/5' : ''">
                    <span class="text-xs font-bold block text-[var(--color-primary)]">Current Admissions (7:30 AM Handover) [=F]</span>
                    <div class="flex items-center gap-1">
                        <button type="button" @click="stepCensusValue('currentCensusF', -1)" class="w-7 h-7 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] text-xs font-bold">-</button>
                        <input type="number" min="0" :value="currentCensusF" @input="setCensusValue('currentCensusF', $event.target.value, $event.target)" class="hc-input text-center font-bold text-sm w-20" :style="isCensusBalanced ? 'border-color: var(--hc-success); color: var(--hc-success);' : 'border-color: var(--hc-danger); color: var(--hc-danger);'">
                        <button type="button" @click="stepCensusValue('currentCensusF', 1)" class="w-7 h-7 rounded border border-[var(--hc-border)] bg-[var(--hc-surface)] text-xs font-bold">+</button>
                    </div>
                </div>

                <div class="p-3 rounded-md border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] space-y-1">
                    <span class="text-xs font-bold block text-[var(--hc-text)]">Total Bed-Days</span>
                    <input type="number" min="0" :value="patientBedDays" @input="setCensusValue('patientBedDays', $event.target.value, $event.target)" class="hc-input text-center font-bold text-sm w-full">
                </div>
            </div>

            <!-- Required Audit Source & Cross-Check Verification (Mode B) -->
            <div class="p-4 rounded-xl border space-y-2.5"
                 :class="auditCheckError && !allAuditChecksConfirmed ? 'border-rose-400 bg-rose-50/70 dark:bg-rose-950/30 dark:border-rose-700' : 'border-[var(--hc-border)] bg-[var(--hc-surface-alt)]'">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wider text-[var(--hc-text)]">Audit Source &amp; Cross-Check Verification (All 4 Required)</span>
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-mono font-bold"
                          :class="allAuditChecksConfirmed ? 'bg-emerald-500/15 text-emerald-600' : 'bg-amber-500/15 text-amber-600'"
                          x-text="confirmedAuditCheckCount + '/4 Confirmed'"></span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                    <label class="flex items-start gap-2 p-2.5 rounded-lg border cursor-pointer transition select-none"
                           :class="auditChecks.previousHandoverVerified ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-800 dark:text-emerald-200' : 'border-[var(--hc-border)] bg-[var(--hc-surface)] text-[var(--hc-text)]'">
                        <input type="checkbox" x-model="auditChecks.previousHandoverVerified" @change="if(allAuditChecksConfirmed) auditCheckError = ''; performAutosave()" class="mt-0.5 h-3.5 w-3.5 rounded border-slate-400 text-emerald-600 shrink-0">
                        <span><strong>[A]</strong> Verified from yesterday's 7:30 AM handover register</span>
                    </label>
                    <label class="flex items-start gap-2 p-2.5 rounded-lg border cursor-pointer transition select-none"
                           :class="auditChecks.admissionsSlipsCrosschecked ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-800 dark:text-emerald-200' : 'border-[var(--hc-border)] bg-[var(--hc-surface)] text-[var(--hc-text)]'">
                        <input type="checkbox" x-model="auditChecks.admissionsSlipsCrosschecked" @change="if(allAuditChecksConfirmed) auditCheckError = ''; performAutosave()" class="mt-0.5 h-3.5 w-3.5 rounded border-slate-400 text-emerald-600 shrink-0">
                        <span><strong>[+B]</strong> Cross-checked against Emergency &amp; OPD admission slips</span>
                    </label>
                    <label class="flex items-start gap-2 p-2.5 rounded-lg border cursor-pointer transition select-none"
                           :class="auditChecks.dischargeSummariesSigned ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-800 dark:text-emerald-200' : 'border-[var(--hc-border)] bg-[var(--hc-surface)] text-[var(--hc-text)]'">
                        <input type="checkbox" x-model="auditChecks.dischargeSummariesSigned" @change="if(allAuditChecksConfirmed) auditCheckError = ''; performAutosave()" class="mt-0.5 h-3.5 w-3.5 rounded border-slate-400 text-emerald-600 shrink-0">
                        <span><strong>[-C]</strong> Physician discharge summaries signed &amp; verified</span>
                    </label>
                    <label class="flex items-start gap-2 p-2.5 rounded-lg border cursor-pointer transition select-none"
                           :class="auditChecks.mortalityCertificatesLogged ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-800 dark:text-emerald-200' : 'border-[var(--hc-border)] bg-[var(--hc-surface)] text-[var(--hc-text)]'">
                        <input type="checkbox" x-model="auditChecks.mortalityCertificatesLogged" @change="if(allAuditChecksConfirmed) auditCheckError = ''; performAutosave()" class="mt-0.5 h-3.5 w-3.5 rounded border-slate-400 text-emerald-600 shrink-0">
                        <span><strong>[-E]</strong> Clinical death certificates completed &amp; logged</span>
                    </label>
                </div>
            </div>
        </div>

        <!-- Guided Section C: Minimalist Big + Trigger -->
        <div class="hc-card space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-[var(--hc-border)]">
                <div class="flex items-center gap-2">
                    <span class="hc-badge hc-badge-purple">SECTION C</span>
                    <h3 class="text-sm font-bold text-[var(--hc-text)]">Maternity, Labor, Newborn Delivery &amp; OT Register</h3>
                </div>
                <span class="font-mono text-xs font-bold text-[var(--color-primary)]">Sum Total: <strong x-text="sectionCSum"></strong></span>
            </div>

            <div class="flex flex-col items-center justify-center py-6 px-4 rounded-xl border-2 border-dashed border-[var(--color-primary)]/35 bg-[var(--color-primary)]/[0.02]">
                <button type="button"
                        @click="openSectionCModal()"
                        class="flex flex-col items-center gap-2 cursor-pointer group">
                    <span class="w-14 h-14 rounded-2xl bg-[var(--color-primary)] text-white flex items-center justify-center shadow-lg group-hover:scale-105 transition-transform text-3xl font-light leading-none">+</span>
                    <span class="text-xs font-bold text-[var(--hc-text)]">Tap to Log Deliveries &amp; OT Surgeries</span>
                    <span class="text-[11px] font-mono text-[var(--hc-text-muted)] text-center"
                          x-text="'Sum Total: ' + sectionCSum + ' · Deliveries: ' + totalDeliveries + ' · OT Surgeries: ' + totalOtSurgeries + ' · Births & NICU: ' + totalNewbornAndNicu"></span>
                </button>
            </div>
        </div>

        <!-- Guided Section D: IPD NIL Items -->
        <div class="hc-card">
            @include('reports.forms.partials.ipd-nil-items')
        </div>
    </div>
    @endif

    {{-- ═══════════════════════════════════════════════════════════
         SECTION C POPUP MODAL: MATERNITY, NEWBORN & OT SURGERIES
         ═══════════════════════════════════════════════════════════ --}}
    <div x-show="sectionCModalOpen" x-cloak @keydown.escape.window="sectionCModalOpen = false"
         class="fixed inset-0 z-50 bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-3">
        <div @click.outside="sectionCModalOpen = false"
             class="w-full max-w-lg rounded-2xl border border-[var(--hc-border)] bg-[var(--hc-surface)] shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">
            <div class="px-5 py-4 border-b border-[var(--hc-border)] bg-[var(--hc-surface-alt)] flex items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-bold text-[var(--hc-text)]">Maternity, Newborn &amp; OT Register</h3>
                    <p class="text-[11px] text-[var(--hc-text-muted)]">All fields default to 0 and are included in Sum Total</p>
                </div>
                <span class="px-2.5 py-1 rounded-full bg-[var(--color-primary)]/10 text-[var(--color-primary)] font-mono font-bold text-xs shrink-0"
                      x-text="'Sum Total: ' + sectionCSum"></span>
            </div>

            <div class="p-5 overflow-y-auto space-y-4 text-xs">
                <template x-if="sectionCErrorMessage">
                    <div class="p-2.5 rounded-lg border border-rose-400 bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 text-xs font-semibold flex items-center justify-between gap-2">
                        <span x-text="sectionCErrorMessage"></span>
                        <button type="button" @click="sectionCErrorMessage = ''; sectionCErrorField = ''" class="font-bold">&times;</button>
                    </div>
                </template>

                <div class="grid grid-cols-3 gap-2 text-center font-mono">
                    <div class="p-2 rounded-lg bg-[var(--hc-surface-alt)] border border-[var(--hc-border)]">
                        <span class="text-[10px] text-[var(--hc-text-muted)] block">Deliveries</span>
                        <strong class="text-sm text-[var(--hc-text)]" x-text="totalDeliveries"></strong>
                    </div>
                    <div class="p-2 rounded-lg bg-[var(--hc-surface-alt)] border border-[var(--hc-border)]">
                        <span class="text-[10px] text-[var(--hc-text-muted)] block">Births &amp; NICU</span>
                        <strong class="text-sm text-[var(--hc-text)]" x-text="totalNewbornAndNicu"></strong>
                    </div>
                    <div class="p-2 rounded-lg bg-[var(--hc-surface-alt)] border border-[var(--hc-border)]">
                        <span class="text-[10px] text-[var(--hc-text-muted)] block">OT Surgeries</span>
                        <strong class="text-sm text-[var(--hc-text)]" x-text="totalOtSurgeries"></strong>
                    </div>
                </div>

                <div class="space-y-2">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--hc-text-muted)]">Obstetrics, Labor &amp; NICU</div>
                    <template x-for="field in [
                        { label: 'Normal Delivery (NVD)', key: 'nvdDeliveries' },
                        { label: 'C-Section Delivery', key: 'cSectionDeliveries' },
                        { label: 'NICU Admissions', key: 'nicuAdmissions' }
                    ]" :key="field.key">
                        <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl border bg-[var(--hc-surface-alt)]"
                             :class="sectionCErrorField === field.key ? 'border-rose-500 ring-1 ring-rose-500/40' : 'border-[var(--hc-border)]'">
                            <span class="font-bold text-[var(--hc-text)]" x-text="field.label"></span>
                            <div class="flex items-center gap-1.5">
                                <button type="button" @click="stepSectionCValue(field.key, -1)" class="w-7 h-7 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface)] font-bold cursor-pointer">-</button>
                                <input type="number" min="0" :value="$data[field.key]" @input="setSectionCValue(field.key, $event.target.value, $event.target)" class="hc-input text-center font-bold text-sm w-16 py-1 bg-[var(--hc-surface)]">
                                <button type="button" @click="stepSectionCValue(field.key, 1)" class="w-7 h-7 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface)] font-bold cursor-pointer">+</button>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Newborn Sex Auto-Split Card (Strictly adheres to Total Deliveries = NVD + C-Section) -->
                <div class="p-3 rounded-xl border space-y-2 transition"
                     :class="(totalLiveBirths !== totalDeliveries || sectionCErrorField === 'newbornSplit') ? 'border-amber-500 ring-2 ring-amber-500/30 bg-amber-500/10' : 'border-purple-400/40 bg-purple-500/[0.04]'">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider text-purple-700 dark:text-purple-300">Newborn Breakdown (Strictly Equals NVD + C-Section)</div>
                            <p class="text-[10px] text-[var(--hc-text-muted)]">Enter Male or Female &mdash; the other auto-calculates out of <strong x-text="totalDeliveries"></strong> deliveries</p>
                        </div>
                        <span class="px-2 py-0.5 rounded-full font-mono font-bold text-[10px]"
                              :class="totalLiveBirths === totalDeliveries ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-rose-500/15 text-rose-700 dark:text-rose-300'"
                              x-text="newbornMale + 'M + ' + newbornFemale + 'F = ' + totalDeliveries"></span>
                    </div>
                    <template x-for="field in [
                        { label: 'Newborn Male', key: 'newbornMale' },
                        { label: 'Newborn Female', key: 'newbornFemale' }
                    ]" :key="field.key">
                        <div class="flex items-center justify-between gap-2 p-2 rounded-lg border bg-[var(--hc-surface)]"
                             :class="sectionCErrorField === field.key ? 'border-rose-500 ring-1 ring-rose-500/40 bg-rose-500/10' : 'border-[var(--hc-border)]'">
                            <span class="font-bold text-[var(--hc-text)]" x-text="field.label"></span>
                            <div class="flex items-center gap-1.5">
                                <button type="button" @click="stepSectionCValue(field.key, -1)" class="w-7 h-7 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] font-bold cursor-pointer">-</button>
                                <input type="number" min="0" :max="totalDeliveries" :value="$data[field.key]" @input="setSectionCValue(field.key, $event.target.value, $event.target)" class="hc-input text-center font-bold text-sm w-16 py-1 bg-[var(--hc-surface-alt)]">
                                <button type="button" @click="stepSectionCValue(field.key, 1)" class="w-7 h-7 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] font-bold cursor-pointer">+</button>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="space-y-2 pt-2 border-t border-[var(--hc-border)]">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--hc-text-muted)]">Operating Theatre (OT) Surgical Procedures</div>
                    <template x-for="field in [
                        { label: 'General Surgery', key: 'generalSurgery' },
                        { label: 'Ophthalmology Surgery', key: 'ophthalmologySurgery' },
                        { label: 'Orthopedic Surgery', key: 'orthopedicSurgery' },
                        { label: 'Gynecology Operation', key: 'gynecologyOperation' }
                    ]" :key="field.key">
                        <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface-alt)]">
                            <span class="font-bold text-[var(--hc-text)]" x-text="field.label"></span>
                            <div class="flex items-center gap-1.5">
                                <button type="button" @click="stepSectionCValue(field.key, -1)" class="w-7 h-7 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface)] font-bold cursor-pointer">-</button>
                                <input type="number" min="0" :value="$data[field.key]" @input="setSectionCValue(field.key, $event.target.value, $event.target)" class="hc-input text-center font-bold text-sm w-16 py-1 bg-[var(--hc-surface)]">
                                <button type="button" @click="stepSectionCValue(field.key, 1)" class="w-7 h-7 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface)] font-bold cursor-pointer">+</button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <div class="px-5 py-3 border-t border-[var(--hc-border)] bg-[var(--hc-surface-alt)] flex items-center justify-between">
                <span class="text-xs font-mono font-bold text-[var(--hc-text)]" x-text="'Sum Total (All Section C): ' + sectionCSum"></span>
                <button type="button" @click="sectionCModalOpen = false; performAutosave()" class="btn btn-primary btn-sm font-bold">Done</button>
            </div>
        </div>
    </div>

    {{-- ═══════════════════════════════════════════════════════════
         A4 CLINICAL REPORT PREVIEW & FINAL APPROVAL MODAL
         ═══════════════════════════════════════════════════════════ --}}
    <div x-show="openA4Preview" x-cloak
         class="fixed inset-0 bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-2 sm:p-4 z-50 text-left">
        <div @click.away="openA4Preview = false"
             class="bg-[var(--hc-surface)] rounded-xl max-w-5xl w-full border border-[var(--hc-border)] shadow-2xl flex flex-col max-h-[92vh]">

            <div class="px-6 py-4 bg-[var(--hc-surface)] border-b border-[var(--hc-border)] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shrink-0">
                <div>
                    <span class="hc-badge hc-badge-brand font-mono">FORM: ANL-IPD-03</span>
                    <h2 class="text-base font-bold text-[var(--hc-text)] mt-1">
                        Inpatient Bed Census (7:30 AM Handover) &amp; OT Verification
                    </h2>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" @click="openA4Preview = false" class="btn btn-secondary btn-sm">Back to Edit</button>
                    <button type="button" @click="submitAndApprove()" :disabled="!isEditMode && alreadySubmitted" :data-submitted-frozen="(!isEditMode && alreadySubmitted) ? '1' : null"
                            class="btn btn-primary btn-sm font-bold"
                            :class="(!isEditMode && alreadySubmitted) ? 'opacity-50 cursor-not-allowed' : ''"
                            x-text="isEditMode ? ((isApprovedReport && !canDirectApprove) ? 'Submit Update (Approval)' : 'Update') : (alreadySubmitted ? 'Already Submitted (Frozen)' : 'Approve & Submit Official Report')">Approve &amp; Submit Official Report</button>
                </div>
            </div>

            <div class="p-4 sm:p-6 overflow-y-auto bg-[var(--hc-surface-alt)] flex-1">
                <div class="paper-container mb-4">
                    <div class="paper-sheet shadow-md">
                        <div class="paper-header">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded bg-[var(--color-primary)] text-white flex items-center justify-center font-bold text-base">
                                        {{ substr($hospital->hospital_name ?? 'K', 0, 1) }}
                                    </div>
                                    <div>
                                        <h1 class="text-lg font-black uppercase tracking-wider text-[var(--hc-text)]">{{ $hospital->hospital_name ?? 'KAAFI HOSPITAL' }}</h1>
                                        <p class="text-xs font-semibold text-[var(--hc-text-muted)]">INPATIENT CARE, 7:30 AM BED CENSUS &amp; OT RECONCILIATION</p>
                                    </div>
                                </div>
                                <div class="text-right font-mono text-xs">
                                    <div class="font-bold" x-text="reportDate"></div>
                                    <div class="text-[10px] text-[var(--hc-text-muted)]" x-text="shift + ' • Lead: ' + ipdLead"></div>
                                </div>
                            </div>
                        </div>

                        <div class="p-4 border-b border-[var(--hc-border)] space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-xs uppercase tracking-wider text-[var(--hc-text)]">SECTION A: [A + B - C - E = F] (7:30 AM HANDOVER)</span>
                                <span class="font-mono text-xs font-bold text-[var(--color-primary)]" x-text="'BOR: ' + bedOccupancyRate + '%'"></span>
                            </div>

                            <div class="grid grid-cols-2 sm:grid-cols-5 gap-2 text-xs font-mono">
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[10px] text-[var(--hc-text-muted)] block uppercase">Previous [A]</span>
                                    <span class="font-bold text-sm text-[var(--hc-text)]" x-text="censusA"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[10px] text-[var(--hc-text-muted)] block uppercase">Admitted [+B]</span>
                                    <span class="font-bold text-sm text-[var(--hc-success)]" x-text="newlyAdmittedB"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[10px] text-[var(--hc-text-muted)] block uppercase">Discharged [-C]</span>
                                    <span class="font-bold text-sm text-[var(--hc-text)]" x-text="totalDischargesC"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[10px] text-[var(--hc-text-muted)] block uppercase">Deaths [-E]</span>
                                    <span class="font-bold text-sm text-[var(--hc-danger)]" x-text="deathsE"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border-2 border-[var(--color-primary)] text-center">
                                    <span class="text-[10px] text-[var(--color-primary)] font-bold block uppercase">7:30 AM Census [=F]</span>
                                    <span class="font-black text-sm text-[var(--color-primary)]" x-text="currentCensusF"></span>
                                </div>
                            </div>
                        </div>

                        <div class="p-4 space-y-3 text-xs">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-bold uppercase tracking-wider text-[var(--hc-text)]">SECTION C: MATERNITY, LABOR, NEWBORN &amp; OT REGISTER</span>
                                <span class="font-mono font-bold text-[var(--color-primary)]" x-text="'Sum Total: ' + sectionCSum"></span>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] flex justify-between"><span>NVD Delivery:</span><strong class="font-mono" x-text="nvdDeliveries"></strong></div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] flex justify-between"><span>C-Section Delivery:</span><strong class="font-mono" x-text="cSectionDeliveries"></strong></div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] flex justify-between"><span>NICU Admissions:</span><strong class="font-mono" x-text="nicuAdmissions"></strong></div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] flex justify-between"><span>Newborn Male:</span><strong class="font-mono" x-text="newbornMale"></strong></div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] flex justify-between"><span>Newborn Female:</span><strong class="font-mono" x-text="newbornFemale"></strong></div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] flex justify-between"><span>General Surgery:</span><strong class="font-mono" x-text="generalSurgery"></strong></div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] flex justify-between"><span>Ophthalmology Surgery:</span><strong class="font-mono" x-text="ophthalmologySurgery"></strong></div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] flex justify-between"><span>Orthopedic Surgery:</span><strong class="font-mono" x-text="orthopedicSurgery"></strong></div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] flex justify-between"><span>Gynecology Operation:</span><strong class="font-mono" x-text="gynecologyOperation"></strong></div>
                            </div>

                            <!-- Preview Section D: IPD NIL / Out-of-Stock Items -->
                            <div class="mt-3 p-3 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] space-y-2">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold uppercase tracking-wider text-[11px] text-[var(--hc-text)]">SECTION D: IPD NIL / OUT-OF-STOCK ITEMS</span>
                                    <span class="font-mono font-bold text-[11px] text-[var(--color-primary)]" x-text="nilItems.length + ' item(s)'"></span>
                                </div>
                                <template x-if="nilItems.length > 0">
                                    <div class="space-y-1">
                                        <template x-for="(nRow, nIdx) in nilItems" :key="'prev-nil-'+nIdx">
                                            <div class="flex items-center justify-between px-2.5 py-1.5 rounded bg-[var(--hc-surface)] border border-[var(--hc-border)] text-[11px]">
                                                <span class="font-semibold text-[var(--hc-text)]" x-text="(nIdx + 1) + '. ' + nRow.item"></span>
                                                <span class="font-mono font-bold text-[var(--hc-text)]" x-text="nRow.qty + ' ' + nRow.unit"></span>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                                <template x-if="nilItems.length === 0">
                                    <div class="text-[11px] text-[var(--hc-text-muted)] italic">Zero NIL items reported for this shift.</div>
                                </template>
                            </div>

                            <!-- Audit Source & Cross-Check Required Sign-Off inside Preview -->
                            <div class="mt-3 p-3 rounded-xl border"
                                 :class="allAuditChecksConfirmed ? 'border-emerald-400/50 bg-emerald-50/40 dark:bg-emerald-950/20' : 'border-rose-400 bg-rose-50/70 dark:bg-rose-950/30'">
                                <div class="flex items-center justify-between mb-2">
                                    <span class="font-bold uppercase tracking-wider text-[11px]"
                                          :class="allAuditChecksConfirmed ? 'text-emerald-700 dark:text-emerald-300' : 'text-rose-700 dark:text-rose-300'">
                                        Audit Source &amp; Cross-Check Sign-Off Required Before Submission
                                    </span>
                                    <span class="font-mono font-bold text-[11px]" x-text="confirmedAuditCheckCount + '/4 Confirmed'"></span>
                                </div>
                                <template x-if="auditCheckError">
                                    <div class="mb-2 text-[11px] font-bold text-rose-700 dark:text-rose-300" x-text="auditCheckError"></div>
                                </template>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 text-[11px]">
                                    <label class="flex items-center gap-2 cursor-pointer">
                                        <input type="checkbox" x-model="auditChecks.previousHandoverVerified" @change="if(allAuditChecksConfirmed) auditCheckError = ''; performAutosave()" class="h-3.5 w-3.5 rounded text-emerald-600">
                                        <span>[A] Verified from yesterday's 7:30 AM handover register</span>
                                    </label>
                                    <label class="flex items-center gap-2 cursor-pointer">
                                        <input type="checkbox" x-model="auditChecks.admissionsSlipsCrosschecked" @change="if(allAuditChecksConfirmed) auditCheckError = ''; performAutosave()" class="h-3.5 w-3.5 rounded text-emerald-600">
                                        <span>[+B] Cross-checked against Emergency &amp; OPD admission slips</span>
                                    </label>
                                    <label class="flex items-center gap-2 cursor-pointer">
                                        <input type="checkbox" x-model="auditChecks.dischargeSummariesSigned" @change="if(allAuditChecksConfirmed) auditCheckError = ''; performAutosave()" class="h-3.5 w-3.5 rounded text-emerald-600">
                                        <span>[-C] Physician discharge summaries signed &amp; verified</span>
                                    </label>
                                    <label class="flex items-center gap-2 cursor-pointer">
                                        <input type="checkbox" x-model="auditChecks.mortalityCertificatesLogged" @change="if(allAuditChecksConfirmed) auditCheckError = ''; performAutosave()" class="h-3.5 w-3.5 rounded text-emerald-600">
                                        <span>[-E] Clinical death certificates completed &amp; logged</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="px-6 py-3.5 bg-[var(--hc-surface)] border-t border-[var(--hc-border)] flex items-center justify-end gap-2 shrink-0 text-xs">
                <button type="button" @click="openA4Preview = false" class="btn btn-secondary">Edit Form</button>
                <button type="button" @click="saveDraft()" class="btn btn-secondary">Save as Draft</button>
                <button type="button" @click="submitAndApprove()" :disabled="!isEditMode && alreadySubmitted" :data-submitted-frozen="(!isEditMode && alreadySubmitted) ? '1' : null"
                        class="btn btn-primary font-bold"
                        :class="(!isEditMode && alreadySubmitted) ? 'opacity-50 cursor-not-allowed' : ''"
                        x-text="isEditMode ? ((isApprovedReport && !canDirectApprove) ? 'Submit Update (Approval)' : 'Update') : (alreadySubmitted ? 'Already Submitted (Frozen)' : 'Approve & Submit Official Report')">Approve &amp; Submit Official Report</button>
            </div>
        </div>
    </div>
</div>
@endsection
