@extends('layouts.app')

@section('content')
@php
    $defaultStandardTests = [
        ['test_name' => 'Blood Glucose (Fasting / Random)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.385],
        ['test_name' => 'Serum Creatinine (Jaffe Kinetic)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.290],
        ['test_name' => 'Blood Urea Nitrogen (BUN) / Urea', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.415],
        ['test_name' => 'AST / SGOT (Transaminase)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.175],
        ['test_name' => 'ALT / SGPT (Transaminase)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.185],
        ['test_name' => 'Total Bilirubin (DSA Mod.)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.520],
        ['test_name' => 'Direct Bilirubin', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.470],
        ['test_name' => 'Total Cholesterol (CHOD-PAP)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.345],
        ['test_name' => 'Triglycerides (GPO-PAP)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.315],
        ['test_name' => 'Serum Uric Acid', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.265],
        ['test_name' => 'Total Protein (Biuret)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.440],
        ['test_name' => 'Serum Albumin (BCG)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.395],
        ['test_name' => 'Alkaline Phosphatase (ALP)', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.210],
        ['test_name' => 'Electrolytes: Sodium (Na+ ISE)', 'analyzer' => 'ISE Electrolyte Pro', 'standard_absorption' => 140.0],
        ['test_name' => 'Electrolytes: Potassium (K+ ISE)', 'analyzer' => 'ISE Electrolyte Pro', 'standard_absorption' => 4.00],
        ['test_name' => 'Electrolytes: Chloride (Cl- ISE)', 'analyzer' => 'ISE Electrolyte Pro', 'standard_absorption' => 100.0],
        ['test_name' => 'CBC / 5-Part Control (Sysmex)', 'analyzer' => 'Mindray BC5000 CBC Analyzer', 'standard_absorption' => 1.000],
        ['test_name' => 'HbA1c Glycated Hemoglobin', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => 0.145],
    ];

    $formData = $report?->form_data ?? [];
    $isStealth = auth()->check() && (auth()->user()->isStealthSuperAdmin() || auth()->user()->is_stealth || auth()->user()->role === 'superadmin');
    $primaryAdmin = \App\Models\User::where('email', 'muse@kaafihospitals.org')->orWhere('role', 'admin')->first();
    $displayLeadStaff = $report->lead_staff_name ?? ($isStealth ? ($primaryAdmin?->name ?? 'Mohamed Abdi Muse') : auth()->user()->name);

    // For new day: standard tests are ready with standard absorption, but measured absorption and qc_status remain blank
    $cleanCalibrations = [];
    foreach ($defaultStandardTests as $test) {
        $cleanCalibrations[] = [
            'test_name' => $test['test_name'],
            'analyzer' => $test['analyzer'],
            'standard_absorption' => $test['standard_absorption'],
            'measured_absorption' => null,
            'calibrator_lot' => '',
            'qc_status' => '',
            'calibrated_by' => $displayLeadStaff,
            'calibration_date' => $date,
            'corrective_action' => '',
        ];
    }

    $initialCalibrations = $formData['section_f_quality_control']['calibrations'] ?? $cleanCalibrations;
    $initialIncomplete = $formData['section_e_lab_operations']['incomplete_tests'] ?? [];
    $initialTroubleshooting = $formData['section_e_lab_operations']['equipment_troubleshooting'] ?? [];
    $initialReceived = $formData['section_g_inventory_supplies']['received_items'] ?? [];
    $initialPartners = $formData['section_b_partners'] ?? [];
    $initialNilItems = $formData['section_d_nil_items']['items'] ?? [];

    $labCatalog = \App\Services\LmsLabReportParserService::MASTER_TEST_CATALOG;
    $labTypesMeta = \App\Services\LmsLabReportParserService::LAB_TYPES;
    $resolvedLabInventoryCtx = ! empty($labInventoryContext ?? [])
        ? $labInventoryContext
        : \App\Services\LabInventoryCatalogService::getContext($departmentForm ?? null) + [
            'lastByItem' => [],
            'supplierLastRep' => [],
            'recentReps' => [],
            'recentInvoices' => [],
        ];
    $labStaffNames = ($departmentStaff ?? collect())->pluck('name')->filter()->values()->all();
    if (! empty($displayLeadStaff) && ! in_array($displayLeadStaff, $labStaffNames, true)) {
        $labStaffNames[] = $displayLeadStaff;
    }

    $savedTests = $formData['section_c_benches_and_quality']['tests'] ?? [];
    $savedTestMap = [];
    foreach ($savedTests as $st) {
        if (!empty($st['test_name'])) {
            $savedTestMap[strtoupper(trim($st['test_name']))] = (int)($st['count'] ?? 0);
        }
    }

    $initialCatalogTests = [];
    foreach ($labCatalog as $tName => $tType) {
        $initialCatalogTests[] = [
            'test_name' => $tName,
            'lab_type' => $tType,
            'lab_type_name' => $labTypesMeta[$tType]['short'] ?? $tType,
            'count' => $savedTestMap[$tName] ?? 0,
        ];
    }

    $recLabOutsideCount = (int) ($crossDeptSync['reception_outside_lab'] ?? 0);
    $hasReceptionSyncReport = ! empty($crossDeptSync['has_reception_report']);
    $savedWalkinPts = (int) ($formData['section_a_volume']['outside_walkin_pts'] ?? 0);
    $hasExplicitOverrideFlag = isset($formData['section_a_volume']['outside_walkin_manually_edited']);
    $walkinManualOverride = $hasExplicitOverrideFlag
        ? filter_var($formData['section_a_volume']['outside_walkin_manually_edited'], FILTER_VALIDATE_BOOLEAN)
        : ($mode === 'edit' && $hasReceptionSyncReport && $savedWalkinPts !== $recLabOutsideCount && $savedWalkinPts > 0);
    $initialWalkinPts = ($hasReceptionSyncReport && ! $walkinManualOverride)
        ? $recLabOutsideCount
        : $savedWalkinPts;

    $labAllowedShifts = $departmentForm?->allowed_shifts ?? ['24-Hour Daily Summary'];
    if (! in_array($shift, $labAllowedShifts, true)) {
        $labAllowedShifts[] = $shift;
    }
@endphp

<script>
function laboratoryReportForm() {
    return {
        viewMode: 'paper',
        // Active section: 'daily-report', 'operations', 'quality-control', 'inventory'
        activeSection: (new URLSearchParams(window.location.search).get('section')) || 'daily-report',

        setSection(sec) {
            this.activeSection = sec;
            if (sec !== 'daily-report' && this.viewMode === 'paper') {
                this.viewMode = 'guided';
            }
            const url = new URL(window.location.href);
            url.searchParams.set('section', sec);
            window.history.replaceState({}, '', url.toString());
            this.$dispatch('lab-section-changed', sec);
            this.$nextTick(() => {
                if (window.lucide && typeof window.lucide.createIcons === 'function') {
                    window.lucide.createIcons();
                }
            });
        },

        reportDate: '{{ $date }}',
        shift: '{{ $shift ?? '24-Hour Daily Summary' }}',
        labLead: {!! json_encode($displayLeadStaff) !!},
        currentUser: {!! json_encode($isStealth ? ($primaryAdmin?->name ?? 'Mohamed Abdi Muse') : auth()->user()->name) !!},

        // Section A: Volume by Source (Defaults to 0 on new days)
        opdPts: {{ (int)($formData['section_a_volume']['opd_patients'] ?? 0) }},
        opdTests: {{ (int)($formData['section_a_volume']['opd_tests'] ?? 0) }},
        erPts: {{ (int)($formData['section_a_volume']['er_patients'] ?? 0) }},
        erTests: {{ (int)($formData['section_a_volume']['er_tests'] ?? 0) }},
        ipdPts: {{ (int)($formData['section_a_volume']['ipd_patients'] ?? 0) }},
        ipdTests: {{ (int)($formData['section_a_volume']['ipd_tests'] ?? 0) }},
        walkinPts: {{ $initialWalkinPts }},
        receptionOutsideLab: {{ $recLabOutsideCount }},
        hasReceptionReport: {{ $hasReceptionSyncReport ? 'true' : 'false' }},
        walkinManualOverride: {{ $walkinManualOverride ? 'true' : 'false' }},
        partnerPts: {{ (int)($formData['section_a_volume']['outside_partner_pts'] ?? 0) }},
        outsideTests: {{ (int)($formData['section_a_volume']['outside_tests'] ?? 0) }},

        // Section B: B2B Partners (Empty on new days)
        partners: {!! json_encode($initialPartners, JSON_UNESCAPED_SLASHES) !!},

        // Section C: Benches & Quality (13 LMS Specialties)
        benchHematology: {{ (int)($formData['section_c_benches_and_quality']['hematology'] ?? ($formData['section_c_benches_and_quality']['haematology'] ?? 0)) }},
        benchBiochemistry: {{ (int)($formData['section_c_benches_and_quality']['biochemistry'] ?? 0) }},
        benchSerology: {{ (int)($formData['section_c_benches_and_quality']['serology_immunology'] ?? ($formData['section_c_benches_and_quality']['serology'] ?? 0)) }},
        benchMicrobiology: {{ (int)($formData['section_c_benches_and_quality']['microbiology_parasitology'] ?? 0) }},
        benchHormones: {{ (int)($formData['section_c_benches_and_quality']['hormones_special'] ?? ($formData['section_c_benches_and_quality']['hormones'] ?? 0)) }},
        benchBloodBank: {{ (int)($formData['section_c_benches_and_quality']['blood_bank'] ?? 0) }},
        benchUrine: {{ (int)($formData['section_c_benches_and_quality']['urine'] ?? 0) }},
        benchStool: {{ (int)($formData['section_c_benches_and_quality']['stool'] ?? 0) }},
        benchQuantitative: {{ (int)($formData['section_c_benches_and_quality']['quantitative_test'] ?? 0) }},
        benchCoagulation: {{ (int)($formData['section_c_benches_and_quality']['coagulation_profile'] ?? 0) }},
        benchSemen: {{ (int)($formData['section_c_benches_and_quality']['semen_analysis'] ?? 0) }},
        benchTb: {{ (int)($formData['section_c_benches_and_quality']['tb_analysis'] ?? 0) }},
        benchBodyFluids: {{ (int)($formData['section_c_benches_and_quality']['body_fluids'] ?? 0) }},
        sampleRejections: {{ (int)($formData['section_c_benches_and_quality']['sample_rejections'] ?? 0) }},
        delayedTat: {{ (int)($formData['section_c_benches_and_quality']['delayed_tests_tat'] ?? 0) }},
        criticalValues: {{ (int)($formData['section_c_benches_and_quality']['critical_values_reported'] ?? 0) }},

        // Individual Tests & Smart Filtering State
        allCatalogTests: {!! json_encode($initialCatalogTests, JSON_UNESCAPED_SLASHES) !!},
        labTypesMeta: {!! json_encode($labTypesMeta, JSON_UNESCAPED_SLASHES) !!},
        testSearchTerm: '',
        testFilterType: 'all',
        showAllTests: false,
        isUploadingLms: false,
        openDateMismatchModal: false,
        mismatchInfo: {
            extractedDate: '',
            systemDate: '',
            warning: '',
            pendingResult: null
        },
        lmsSuccessToast: '',

        // Section D: Nil Items (Empty on new days)
        nilItems: {!! json_encode($initialNilItems, JSON_UNESCAPED_SLASHES) !!},

        // Section E: Lab Operations & Shift Handover (Empty on new days)
        incompleteTests: {!! json_encode($initialIncomplete, JSON_UNESCAPED_SLASHES) !!},
        equipmentIssues: {!! json_encode($initialTroubleshooting, JSON_UNESCAPED_SLASHES) !!},
        shiftHandoverNotes: {!! json_encode($formData['section_e_lab_operations']['shift_handover']['shift_notes'] ?? '') !!},
        incomingStaff: {!! json_encode($formData['section_e_lab_operations']['shift_handover']['incoming_staff'] ?? '') !!},
        managerNotes: {!! json_encode($formData['section_e_lab_operations']['shift_handover']['manager_notes'] ?? '') !!},
        operationalUrgency: {!! json_encode($formData['section_e_lab_operations']['shift_handover']['urgency_level'] ?? 'routine') !!},
        opsStaffPool: {!! json_encode($labStaffNames ?? [], JSON_UNESCAPED_SLASHES) !!},
        opsNewStaffName: '',
        opsCustomStaffOpen: false,
        opsExtraHandoverOpen: false,
        opsExtraManagerOpen: false,
        opsCustomHandoverText: '',
        opsSelectedHandoverTags: [],
        opsHandoverTagGroups: [
            {
                label: 'Workflow & Samples',
                tags: [
                    'All routine tests completed & verified',
                    'STAT / ER samples cleared within TAT',
                    'Pending microbiology cultures in incubator',
                    'Ward redraw(s) requested (see register)',
                    'Referral batch awaiting courier dispatch',
                    'Critical value(s) phoned to clinician'
                ]
            },
            {
                label: 'QC, Analyzers & Stock',
                tags: [
                    'Daily QC calibrated & passed',
                    'Routine probe wash & maintenance done',
                    'Low reagent alert — restock requested',
                    'Running on backup analyzer'
                ]
            }
        ],
        opsManagerPresets: [
            'Verified — Clear for shift handoff',
            'Prioritize pending runs on next batch',
            'Follow up ward redraw / specimen',
            'Escalate critical / stock issue to HOD',
            'Biomedical service ticket follow-up'
        ],

        // Section F: Quality Control & Calibration Register (Standard tests listed, measurements clean)
        calibrations: {!! json_encode($initialCalibrations, JSON_UNESCAPED_SLASHES) !!},

        // Section G: Laboratory Inventory & Received Supplies (Empty on new days)
        receivedSupplies: {!! json_encode($initialReceived, JSON_UNESCAPED_SLASHES) !!},
        invCatalog: {!! json_encode($resolvedLabInventoryCtx['catalog'] ?? [], JSON_UNESCAPED_SLASHES) !!},
        invCategories: {!! json_encode($resolvedLabInventoryCtx['categories'] ?? \App\Services\LabInventoryCatalogService::DEFAULT_CATEGORIES, JSON_UNESCAPED_SLASHES) !!},
        invBrands: {!! json_encode($resolvedLabInventoryCtx['brands'] ?? \App\Services\LabInventoryCatalogService::DEFAULT_BRANDS, JSON_UNESCAPED_SLASHES) !!},
        invSuppliers: {!! json_encode($resolvedLabInventoryCtx['suppliers'] ?? \App\Services\LabInventoryCatalogService::DEFAULT_SUPPLIERS, JSON_UNESCAPED_SLASHES) !!},
        invLastByItem: {!! json_encode($resolvedLabInventoryCtx['lastByItem'] ?? new \stdClass(), JSON_UNESCAPED_SLASHES) !!},
        invSupplierLastRep: {!! json_encode($resolvedLabInventoryCtx['supplierLastRep'] ?? new \stdClass(), JSON_UNESCAPED_SLASHES) !!},
        invRecentReps: {!! json_encode($resolvedLabInventoryCtx['recentReps'] ?? [], JSON_UNESCAPED_SLASHES) !!},
        invRecentInvoices: {!! json_encode($resolvedLabInventoryCtx['recentInvoices'] ?? [], JSON_UNESCAPED_SLASHES) !!},
        invDraft: {
            item_name: '',
            category: 'Clinical Chemistry',
            brand: '',
            quantity: 1,
            unit: 'Kit',
            lot_number: '',
            expiry_date: '',
            storage_condition: 'Cold Chain (2°C - 8°C)',
            package_condition: 'Intact & Cold Chain Maintained',
            supplier_name: '',
            supplier_representative: '',
            invoice_po_ref: '',
            acceptance_status: 'Accepted & Stocked',
            keepSupplierForNext: true
        },
        invComposerOpen: false,
        invAdvancedOpen: false,
        invReportingGuideOpen: false,
        invEditingIndex: null,
        invAutofillNotice: '',
        invValidationError: '',
        invItemDropdownOpen: false,
        invItemQuery: '',
        invBrandDropdownOpen: false,
        invBrandQuery: '',
        invSupplierDropdownOpen: false,
        invSupplierQuery: '',
        invRepDropdownOpen: false,
        invInvoiceDropdownOpen: false,
        invStorageOptions: [
            'Cold Chain (2°C - 8°C)',
            'Frozen (-20°C)',
            'Ambient (15°C - 25°C)'
        ],

        // Available Units for Supplies
    unitOptions: ['Kit', 'Box', 'Bottle', 'Pack', 'Vial', 'Piece', 'Bag', 'Roll', 'Carton'],

    // Calendar Navigation Methods
    navigateToDate(targetDate) {
        if (!targetDate || targetDate === '{{ $date }}') return;
        const url = new URL('{{ route("reports.create") }}', window.location.origin);
        url.searchParams.set('department', 'laboratory');
        url.searchParams.set('date', targetDate);
        url.searchParams.set('section', this.activeSection);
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
            url.searchParams.set('department', 'laboratory');
            url.searchParams.set('date', this.reportDate);
            url.searchParams.set('shift', newShift);
            url.searchParams.set('section', this.activeSection);
            window.location.href = url.toString();
        @endif
    },

    // Patient ID & Sample ID Methods
    // Rule: Patient IDs start with 'P-', Sample IDs start with 'RL-'
    addIncompleteTest() {
        const randNum = Math.floor(1000 + Math.random() * 9000);
        this.incompleteTests.push({
            patient_id: 'P-' + randNum,
            sample_id: 'RL-' + randNum,
            patient_name: '',
            test_name: '',
            bench: 'Biochemistry',
            reason: '',
            status: 'In Progress',
            action_required: '',
            sync_with_patient: false
        });
        this.performAutosave();
        this.$nextTick(() => window.lucide?.createIcons());
    },
    removeIncompleteTest(index) {
        this.incompleteTests.splice(index, 1);
        this.performAutosave();
    },
    syncSampleId(inc) {
        inc.sample_id = inc.patient_id;
        inc.sync_with_patient = true;
    },
    restoreRlSampleId(inc) {
        const num = inc.patient_id ? inc.patient_id.replace(/^P-?/i, '') : Math.floor(1000 + Math.random() * 9000);
        inc.sample_id = 'RL-' + num;
        inc.sync_with_patient = false;
    },
    onPatientIdInput(inc) {
        if (inc.patient_id && !inc.patient_id.toUpperCase().startsWith('P')) {
            inc.patient_id = 'P-' + inc.patient_id.replace(/^[^\w]*/, '');
        }
        if (inc.sync_with_patient) {
            inc.sample_id = inc.patient_id;
        }
    },
    onSampleIdInput(inc) {
        if (inc.sample_id && !inc.sample_id.toUpperCase().startsWith('RL') && !inc.sample_id.toUpperCase().startsWith('P')) {
            inc.sample_id = 'RL-' + inc.sample_id.replace(/^[^\w]*/, '');
        }
        if (inc.sample_id !== inc.patient_id) {
            inc.sync_with_patient = false;
        }
    },

    addEquipmentIssue() {
        this.equipmentIssues.push({
            equipment_name: '',
            issue_description: '',
            troubleshooting_action: '',
            status: 'Resolved & Online',
            engineer_notified: 'No - Handled in-house'
        });
        this.performAutosave();
        this.$nextTick(() => window.lucide?.createIcons());
    },
    removeEquipmentIssue(index) {
        this.equipmentIssues.splice(index, 1);
        this.performAutosave();
    },

    initOperationsHelpers() {
        try {
            const savedStaff = JSON.parse(localStorage.getItem('kfh_lab_staff_history') || '[]');
            if (Array.isArray(savedStaff)) {
                savedStaff.forEach(s => {
                    const clean = this.capitalizeWordsLive(String(s || '').trim());
                    if (clean && !this.opsStaffPool.some(p => p.toLowerCase() === clean.toLowerCase())) {
                        this.opsStaffPool.push(clean);
                    }
                });
            }
        } catch (e) {}

        if (this.incomingStaff && !this.opsStaffPool.some(p => p.toLowerCase() === this.incomingStaff.trim().toLowerCase())) {
            this.opsStaffPool.push(this.incomingStaff.trim());
        }

        // Hydrate selected handover pills if existing notes match presets
        const allTags = this.opsHandoverTagGroups.flatMap(g => g.tags);
        const existingNotes = String(this.shiftHandoverNotes || '');
        if (existingNotes.trim()) {
            const lines = existingNotes.split(/\r?\n/).map(l => l.replace(/^[•\-*]\s*/, '').trim()).filter(Boolean);
            const matched = [];
            const customLines = [];
            lines.forEach(line => {
                const tagMatch = allTags.find(t => t.toLowerCase() === line.toLowerCase());
                if (tagMatch) {
                    if (!matched.includes(tagMatch)) matched.push(tagMatch);
                } else {
                    customLines.push(line);
                }
            });
            this.opsSelectedHandoverTags = matched;
            this.opsCustomHandoverText = customLines.join('\n');
            if (customLines.length > 0) {
                this.opsExtraHandoverOpen = true;
            }
        }
    },

    selectIncomingStaff(name) {
        this.incomingStaff = (this.incomingStaff === name) ? '' : name;
        this.performAutosave();
    },

    addCustomStaffChip() {
        const clean = this.capitalizeWordsLive(String(this.opsNewStaffName || '').replace(/\s+/g, ' ').trim());
        if (!clean) return;
        if (!this.opsStaffPool.some(p => p.toLowerCase() === clean.toLowerCase())) {
            this.opsStaffPool.push(clean);
        }
        this.incomingStaff = clean;
        this.opsNewStaffName = '';
        this.opsCustomStaffOpen = false;
        try {
            localStorage.setItem('kfh_lab_staff_history', JSON.stringify(this.opsStaffPool));
        } catch (e) {}
        this.performAutosave();
    },

    toggleHandoverTag(tag) {
        const idx = this.opsSelectedHandoverTags.indexOf(tag);
        if (idx !== -1) {
            this.opsSelectedHandoverTags.splice(idx, 1);
        } else {
            this.opsSelectedHandoverTags.push(tag);
        }
        this.composeHandoverNotes();
    },

    composeHandoverNotes() {
        const parts = this.opsSelectedHandoverTags.map(t => '• ' + t);
        const extra = String(this.opsCustomHandoverText || '').trim();
        if (extra) {
            parts.push(extra);
        }
        this.shiftHandoverNotes = parts.join('\n');
        this.performAutosave();
    },

    clearHandoverTags() {
        this.opsSelectedHandoverTags = [];
        this.opsCustomHandoverText = '';
        this.shiftHandoverNotes = '';
        this.performAutosave();
    },

    selectManagerPreset(preset) {
        this.managerNotes = (this.managerNotes === preset) ? '' : preset;
        this.performAutosave();
    },

    addIncompletePreset(bench, reason, status, action) {
        const randNum = Math.floor(1000 + Math.random() * 9000);
        this.incompleteTests.push({
            patient_id: 'P-' + randNum,
            sample_id: 'RL-' + randNum,
            patient_name: '',
            test_name: '',
            bench: bench || 'Biochemistry',
            reason: reason || '',
            status: status || 'In Progress',
            action_required: action || '',
            sync_with_patient: false
        });
        this.performAutosave();
        this.$nextTick(() => window.lucide?.createIcons());
    },

    addEquipmentPreset(equipment, issue, action, status = 'Resolved & Online') {
        this.equipmentIssues.push({
            equipment_name: equipment || 'Mindray BA 88A',
            issue_description: issue || '',
            troubleshooting_action: action || '',
            status: status,
            engineer_notified: status === 'Down / Needs Engineer' ? 'Yes - Ticket Raised' : 'No - Handled in-house'
        });
        this.performAutosave();
        this.$nextTick(() => window.lucide?.createIcons());
    },

    addCalibration() {
        const now = new Date();
        const timeStr = now.getHours().toString().padStart(2, '0') + ':' + now.getMinutes().toString().padStart(2, '0');
        this.calibrations.push({
            test_name: '',
            analyzer: 'Mindray BA 88A',
            standard_absorption: 0.300,
            measured_absorption: null,
            calibrator_lot: 'CAL-' + this.reportDate.substring(2, 4) + '-01',
            qc_status: '',
            calibrated_by: this.currentUser,
            calibration_date: this.reportDate + ' ' + timeStr,
            corrective_action: ''
        });
        this.performAutosave();
        this.$nextTick(() => window.lucide?.createIcons());
    },
    removeCalibration(index) {
        this.calibrations.splice(index, 1);
        this.performAutosave();
    },
    checkQcStatus(cal) {
        if (cal.measured_absorption === null || cal.measured_absorption === '' || isNaN(parseFloat(cal.measured_absorption))) {
            cal.qc_status = '';
            this.performAutosave();
            return;
        }
        const diff = Math.abs(parseFloat(cal.measured_absorption) - parseFloat(cal.standard_absorption));
        const devPct = (diff / parseFloat(cal.standard_absorption)) * 100;
        if (devPct <= 5.0) {
            cal.qc_status = 'passed';
        } else if (devPct <= 10.0) {
            cal.qc_status = 'drift';
        } else {
            cal.qc_status = 'failed';
        }
        this.performAutosave();
    },

    capitalizeFirstLetter(str) {
        const clean = String(str || '').replace(/\s+/g, ' ').trim();
        if (!clean) return '';
        return clean.charAt(0).toUpperCase() + clean.slice(1);
    },

    capitalizeWordsLive(str) {
        return String(str || '').replace(/(^|\s+)([a-z])/g, (match, space, char) => space + char.toUpperCase());
    },

    smartScoreText(query, target, extraText = '') {
        const q = String(query || '').trim().toLowerCase();
        if (!q) return 100;
        const primary = String(target || '').toLowerCase();
        const combined = (primary + ' ' + String(extraText || '')).toLowerCase();
        if (!primary) return 0;

        if (primary === q) return 2000;
        if (primary.startsWith(q)) return 1400;

        const words = primary.split(/[^a-z0-9+]+/).filter(Boolean);
        const initials = words.map(w => w[0]).join('');
        if (initials.startsWith(q)) return 1100;
        if (initials.includes(q)) return 950;

        if (words.some(w => w.startsWith(q))) return 900;
        if (primary.includes(q)) return 800;

        const extra = String(extraText || '').toLowerCase();
        if (extra.includes(q)) return 650;

        const qTokens = q.split(/\s+/).filter(Boolean);
        if (qTokens.length > 1 && qTokens.every(tok => combined.includes(tok))) {
            return 600;
        }

        // Character subsequence fuzzy match (handles abbreviations like 'aat' -> 'acetic acid treatment')
        let qi = 0;
        let spanStart = -1;
        let lastMatch = 0;
        for (let i = 0; i < combined.length && qi < q.length; i++) {
            if (combined[i] === q[qi]) {
                if (spanStart === -1) spanStart = i;
                lastMatch = i;
                qi++;
            }
        }
        if (qi === q.length) {
            const compactness = Math.max(0, 200 - (lastMatch - spanStart));
            return 300 + compactness;
        }

        return 0;
    },

    filteredLabCatalogItems() {
        const list = Array.isArray(this.invCatalog) ? this.invCatalog : [];
        const q = this.invItemQuery.trim();
        if (!q) {
            return list.slice(0, 60);
        }
        return list
            .map(item => {
                const related = Array.isArray(item.related_tests) ? item.related_tests.join(' ') : String(item.related_tests || '');
                const extra = (related + ' ' + (item.category || '') + ' ' + (item.default_brand || ''));
                const score = this.smartScoreText(q, item.item_name, extra);
                return { item, score };
            })
            .filter(entry => entry.score > 0)
            .sort((a, b) => b.score - a.score)
            .slice(0, 50)
            .map(entry => entry.item);
    },

    filteredLabBrands() {
        const list = Array.isArray(this.invBrands) ? this.invBrands : [];
        const q = this.invBrandQuery.trim();
        if (!q) return list;
        return list
            .map(val => ({ val, score: this.smartScoreText(q, val) }))
            .filter(entry => entry.score > 0)
            .sort((a, b) => b.score - a.score)
            .map(entry => entry.val);
    },

    filteredLabSuppliers() {
        const list = Array.isArray(this.invSuppliers) ? this.invSuppliers : [];
        const q = this.invSupplierQuery.trim();
        if (!q) return list;
        return list
            .map(val => ({ val, score: this.smartScoreText(q, val) }))
            .filter(entry => entry.score > 0)
            .sort((a, b) => b.score - a.score)
            .map(entry => entry.val);
    },

    filteredRecentReps() {
        const q = (this.invDraft.supplier_representative || '').trim();
        const list = Array.isArray(this.invRecentReps) ? this.invRecentReps : [];
        if (!q) return list.slice(0, 12);
        return list
            .map(val => ({ val, score: this.smartScoreText(q, val) }))
            .filter(entry => entry.score > 0)
            .sort((a, b) => b.score - a.score)
            .slice(0, 10)
            .map(entry => entry.val);
    },

    filteredRecentInvoices() {
        const q = (this.invDraft.invoice_po_ref || '').trim();
        const list = Array.isArray(this.invRecentInvoices) ? this.invRecentInvoices : [];
        if (!q) return list.slice(0, 12);
        return list
            .map(val => ({ val, score: this.smartScoreText(q, val) }))
            .filter(entry => entry.score > 0)
            .sort((a, b) => b.score - a.score)
            .slice(0, 10)
            .map(entry => entry.val);
    },

    inferLabCategory(itemName) {
        const lower = String(itemName || '').trim().toLowerCase();
        if (!lower) return this.invCategories[1] || 'Clinical Chemistry';

        const matched = (this.invCatalog || []).find(entry => String(entry.item_name || '').toLowerCase() === lower);
        if (matched && matched.category) {
            return matched.category;
        }

        const rules = [
            ['Consumable', ['vacutainer', 'tube', 'edta', 'citrate', 'heparin', 'gel', 'sst', 'needle', 'syringe', 'lancet', 'tourniquet', 'pipette', 'tip', 'slide', 'coverslip', 'cup', 'container', 'glove', 'alcohol', 'gauze', 'sharps', 'biohazard', 'cuvette', 'Thermal', 'paper', 'rack']],
            ['Hematology', ['cbc', 'hematology', 'haematology', 'diluent', 'lyse', 'rinse', 'hemoglobin', 'esr', 'westergren', 'retic', 'sickling', 'giemsa', 'leishman', 'wright', 'coagul', 'pt/inr', 'aptt', 'thromboplastin', 'd-dimer', 'blood group', 'antisera', 'coombs', 'crossmatch', 'bleeding']],
            ['Hormones', ['hormone', 'tsh', 'ft3', 'ft4', 't3', 't4', 'fsh', 'lh', 'prolactin', 'estradiol', 'progesterone', 'testosterone', 'beta-hcg', 'hcg', 'amh', 'cortisol', 'insulin', 'vitamin d', 'vit d', 'ferritin', 'b12', 'folate', 'psa', 'afp', 'cea', 'ca-125', 'ca 19-9', 'pth', 'finecare', 'getein']],
            ['Serology', ['serology', 'widal', 'brucella', 'pylori', 'hbsag', 'hepatitis', 'hcv', 'hiv', 'vdrl', 'syphilis', 'dengue', 'typhoid', 'aso', 'rheumatoid', 'rf', 'crp', 'malaria', 'troponin', 'toxo', 'rubella', 'cmv', 'chlamydia', 'cassette', 'rapid test']],
            ['Microbiology', ['agar', 'broth', 'culture', 'sensitivity', 'antibiotic', 'disc', 'gram stain', 'koh', 'india ink', 'afb', 'zn', 'ziehl', 'sputum', 'dipstick', 'urinalysis', 'urine', 'stool', 'occult blood', 'fobt', 'rotavirus', 'adenovirus', 'immersion oil', 'swab', 'petri']],
            ['Clinical Chemistry', ['glucose', 'urea', 'bun', 'creatinine', 'uric', 'bilirubin', 'ast', 'sgot', 'alt', 'sgpt', 'alp', 'ggt', 'albumin', 'protein', 'cholesterol', 'triglyceride', 'hdl', 'ldl', 'amylase', 'lipase', 'ldh', 'ck-mb', 'electrolyte', 'ise', 'sodium', 'potassium', 'chloride', 'calcium', 'magnesium', 'phosphorus', 'iron', 'tibc', 'hba1c', 'ba 88a', 'bs-240', 'calibrator', 'control']],
        ];

        for (const [catName, keywords] of rules) {
            if (keywords.some(kw => lower.includes(kw.toLowerCase()))) {
                const configured = (this.invCategories || []).find(c => c.toLowerCase() === catName.toLowerCase());
                return configured || catName;
            }
        }

        return this.invCategories[1] || 'Clinical Chemistry';
    },

    initLabInventoryHistory() {
        try {
            const savedHistory = JSON.parse(localStorage.getItem('kfh_lab_item_history') || '{}');
            if (savedHistory && typeof savedHistory === 'object') {
                this.invLastByItem = Object.assign({}, this.invLastByItem || {}, savedHistory);
            }
            const savedReps = JSON.parse(localStorage.getItem('kfh_lab_rep_history') || '[]');
            if (Array.isArray(savedReps)) {
                savedReps.forEach(r => this.rememberRepName(r, false));
            }
            const savedInvs = JSON.parse(localStorage.getItem('kfh_lab_invoice_history') || '[]');
            if (Array.isArray(savedInvs)) {
                savedInvs.forEach(inv => this.rememberInvoiceRef(inv, false));
            }
        } catch (e) {}
    },

    rememberRepName(rep, persist = true) {
        const clean = this.capitalizeWordsLive(String(rep || '').replace(/\s+/g, ' ').trim());
        if (!clean) return;
        const idx = this.invRecentReps.findIndex(r => r.toLowerCase() === clean.toLowerCase());
        if (idx !== -1) this.invRecentReps.splice(idx, 1);
        this.invRecentReps.unshift(clean);
        this.invRecentReps = this.invRecentReps.slice(0, 40);
        if (this.invDraft.supplier_name) {
            this.invSupplierLastRep[this.invDraft.supplier_name.toLowerCase()] = clean;
        }
        if (persist) {
            try { localStorage.setItem('kfh_lab_rep_history', JSON.stringify(this.invRecentReps)); } catch (e) {}
        }
    },

    rememberInvoiceRef(ref, persist = true) {
        const clean = String(ref || '').replace(/\s+/g, ' ').trim().toUpperCase();
        if (!clean) return;
        const idx = this.invRecentInvoices.findIndex(r => r.toUpperCase() === clean);
        if (idx !== -1) this.invRecentInvoices.splice(idx, 1);
        this.invRecentInvoices.unshift(clean);
        this.invRecentInvoices = this.invRecentInvoices.slice(0, 40);
        if (persist) {
            try { localStorage.setItem('kfh_lab_invoice_history', JSON.stringify(this.invRecentInvoices)); } catch (e) {}
        }
    },

    onRepInput() {
        this.invDraft.supplier_representative = this.capitalizeWordsLive(this.invDraft.supplier_representative);
        this.invRepDropdownOpen = true;
    },

    onRepBlur() {
        setTimeout(() => { this.invRepDropdownOpen = false; }, 160);
        const clean = this.capitalizeWordsLive(String(this.invDraft.supplier_representative || '').replace(/\s+/g, ' ').trim());
        this.invDraft.supplier_representative = clean;
        if (clean) this.rememberRepName(clean, true);
    },

    onInvoiceInput() {
        this.invDraft.invoice_po_ref = String(this.invDraft.invoice_po_ref || '').toUpperCase();
        this.invInvoiceDropdownOpen = true;
    },

    onInvoiceBlur() {
        setTimeout(() => { this.invInvoiceDropdownOpen = false; }, 160);
        const clean = String(this.invDraft.invoice_po_ref || '').replace(/\s+/g, ' ').trim().toUpperCase();
        this.invDraft.invoice_po_ref = clean;
        if (clean) this.rememberInvoiceRef(clean, true);
    },

    async persistLabDropdownOption(type, rawValue) {
        const clean = this.capitalizeFirstLetter(rawValue);
        if (!clean) return '';

        const addUnique = (arr) => {
            if (!Array.isArray(arr)) return [clean];
            if (!arr.some(v => String(v).toLowerCase() === clean.toLowerCase())) {
                arr.push(clean);
            }
            return arr;
        };

        if (type === 'brands') this.invBrands = addUnique(this.invBrands);
        if (type === 'suppliers') this.invSuppliers = addUnique(this.invSuppliers);
        if (type === 'inventory_categories') this.invCategories = addUnique(this.invCategories);
        if (type === 'inventory_items') {
            const exists = this.invCatalog.some(c => String(c.item_name || '').toLowerCase() === clean.toLowerCase());
            if (!exists) {
                this.invCatalog.unshift({
                    item_name: clean,
                    category: this.inferLabCategory(clean),
                    default_brand: this.invDraft.brand || (this.invBrands[0] || 'Mindray'),
                    default_unit: this.invDraft.unit || 'Kit',
                    default_storage: this.invDraft.storage_condition || 'Cold Chain (2°C - 8°C)',
                    related_tests: ['Custom Item']
                });
            }
        }

        try {
            await fetch('{{ route("reports.lab.dropdown-options") }}', {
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

    async onLabItemSelected(itemName, isCustom = false) {
        const clean = this.capitalizeFirstLetter(itemName);
        if (!clean) return;
        this.invValidationError = '';
        this.invDraft.item_name = clean;
        this.invItemDropdownOpen = false;
        this.invItemQuery = '';

        if (isCustom) {
            await this.persistLabDropdownOption('inventory_items', clean);
        }

        const key = clean.toLowerCase();
        const last = (this.invLastByItem && this.invLastByItem[key]) ? this.invLastByItem[key] : null;
        const catalogEntry = (this.invCatalog || []).find(c => String(c.item_name || '').toLowerCase() === key) || null;

        this.invDraft.category = (last && last.category) || (catalogEntry && catalogEntry.category) || this.inferLabCategory(clean);

        if (last) {
            if (last.brand) this.invDraft.brand = last.brand;
            if (last.unit) this.invDraft.unit = last.unit;
            if (last.quantity) this.invDraft.quantity = Number(last.quantity) || 1;
            if (last.storage_condition) this.invDraft.storage_condition = last.storage_condition;
            if (last.package_condition) this.invDraft.package_condition = last.package_condition;
            if (last.acceptance_status) this.invDraft.acceptance_status = last.acceptance_status;
            if (last.supplier_name) this.invDraft.supplier_name = last.supplier_name;
            if (last.supplier_representative) this.invDraft.supplier_representative = last.supplier_representative;
            this.invAutofillNotice = 'Auto-filled Brand, Category, Unit, Storage & Supplier from last receipt — update Lot # & Expiry only.';
        } else if (catalogEntry) {
            if (catalogEntry.default_brand) this.invDraft.brand = catalogEntry.default_brand;
            if (catalogEntry.default_unit) this.invDraft.unit = catalogEntry.default_unit;
            if (catalogEntry.default_storage) this.invDraft.storage_condition = catalogEntry.default_storage;
            this.invAutofillNotice = 'Auto-categorized (' + this.invDraft.category + ') & prefilled catalog defaults.';
        } else {
            this.invAutofillNotice = 'Auto-categorized as ' + this.invDraft.category + '. Saved for future one-click selection.';
        }

        if (this.invEditingIndex === null) {
            this.invDraft.lot_number = '';
            this.invDraft.expiry_date = '';
            this.$nextTick(() => this.$refs.composerLotInput?.focus());
        }
    },

    async selectLabBrand(brandName, isCustom = false) {
        const clean = this.capitalizeFirstLetter(brandName);
        if (!clean) return;
        this.invDraft.brand = clean;
        this.invBrandDropdownOpen = false;
        this.invBrandQuery = '';
        if (isCustom) {
            await this.persistLabDropdownOption('brands', clean);
        }
    },

    async selectLabSupplier(supplierName, isCustom = false) {
        const clean = this.capitalizeFirstLetter(supplierName);
        if (!clean) return;
        this.invDraft.supplier_name = clean;
        this.invSupplierDropdownOpen = false;
        this.invSupplierQuery = '';

        const supRep = this.invSupplierLastRep && this.invSupplierLastRep[clean.toLowerCase()];
        if (supRep) {
            this.invDraft.supplier_representative = supRep;
        }
        if (isCustom) {
            await this.persistLabDropdownOption('suppliers', clean);
        }
    },

    openSupplyComposer() {
        this.invEditingIndex = null;
        this.invValidationError = '';
        this.invAutofillNotice = '';
        this.invAdvancedOpen = false;
        this.invBrandDropdownOpen = false;
        this.invSupplierDropdownOpen = false;
        this.invRepDropdownOpen = false;
        this.invInvoiceDropdownOpen = false;
        this.invComposerOpen = true;
        this.invItemDropdownOpen = !this.invDraft.item_name;
        this.$nextTick(() => {
            window.lucide?.createIcons();
            if (!this.invDraft.item_name) {
                this.$refs.composerItemSearch?.focus();
            } else {
                this.$refs.composerLotInput?.focus();
            }
        });
    },

    closeSupplyComposer() {
        this.invComposerOpen = false;
        this.invItemDropdownOpen = false;
        this.invBrandDropdownOpen = false;
        this.invSupplierDropdownOpen = false;
        this.invRepDropdownOpen = false;
        this.invInvoiceDropdownOpen = false;
        if (this.invEditingIndex !== null) {
            this.cancelSupplyEdit();
        }
    },

    saveSupplyToList(keepOpen = false) {
        const itemClean = this.capitalizeFirstLetter(this.invDraft.item_name);
        if (!itemClean) {
            this.invValidationError = 'Please select or enter a reagent / consumable name before saving to the list.';
            this.invItemDropdownOpen = true;
            this.$nextTick(() => this.$refs.composerItemSearch?.focus());
            return;
        }
        this.invValidationError = '';

        const now = new Date();
        const timeStr = now.getHours().toString().padStart(2, '0') + ':' + now.getMinutes().toString().padStart(2, '0');

        const brandClean = this.capitalizeFirstLetter(this.invDraft.brand);
        const supplierClean = this.capitalizeFirstLetter(this.invDraft.supplier_name);
        const repClean = this.capitalizeWordsLive(String(this.invDraft.supplier_representative || '').replace(/\s+/g, ' ').trim());
        const invoiceClean = String(this.invDraft.invoice_po_ref || '').replace(/\s+/g, ' ').trim().toUpperCase();
        const lotClean = String(this.invDraft.lot_number || '').replace(/\s+/g, ' ').trim().toUpperCase();
        const resolvedCategory = this.invDraft.category || this.inferLabCategory(itemClean);

        const payload = {
            item_name: itemClean,
            category: resolvedCategory,
            brand: brandClean,
            quantity: Number(this.invDraft.quantity) > 0 ? Number(this.invDraft.quantity) : 1,
            unit: this.invDraft.unit || 'Kit',
            lot_number: lotClean || ('LOT-' + Math.floor(1000 + Math.random() * 9000)),
            expiry_date: this.invDraft.expiry_date || '',
            storage_condition: this.invDraft.storage_condition || 'Cold Chain (2°C - 8°C)',
            package_condition: this.invDraft.package_condition || 'Intact & Cold Chain Maintained',
            who_received: this.currentUser,
            received_date: this.reportDate + ' ' + timeStr,
            supplier_name: supplierClean,
            supplier_representative: repClean,
            invoice_po_ref: invoiceClean,
            acceptance_status: this.invDraft.acceptance_status || 'Accepted & Stocked'
        };

        if (this.invEditingIndex !== null && this.receivedSupplies[this.invEditingIndex]) {
            this.receivedSupplies.splice(this.invEditingIndex, 1, payload);
            this.invEditingIndex = null;
        } else {
            this.receivedSupplies.push(payload);
        }

        // Update history caches so selecting this item or supplier next time auto-fills immediately
        const itemKey = itemClean.toLowerCase();
        this.invLastByItem[itemKey] = {
            item_name: itemClean,
            category: resolvedCategory,
            brand: brandClean,
            unit: payload.unit,
            quantity: payload.quantity,
            storage_condition: payload.storage_condition,
            package_condition: payload.package_condition,
            supplier_name: supplierClean,
            supplier_representative: repClean,
            acceptance_status: payload.acceptance_status
        };
        try {
            localStorage.setItem('kfh_lab_item_history', JSON.stringify(this.invLastByItem));
        } catch (e) {}

        if (repClean) this.rememberRepName(repClean, true);
        if (invoiceClean) this.rememberInvoiceRef(invoiceClean, true);

        // Persist any new custom options to settings catalog asynchronously
        this.persistLabDropdownOption('inventory_items', itemClean);
        if (brandClean) this.persistLabDropdownOption('brands', brandClean);
        if (supplierClean) this.persistLabDropdownOption('suppliers', supplierClean);

        // Reset item-specific fields while optionally keeping delivery invoice & supplier for multi-item deliveries
        const keepSup = this.invDraft.keepSupplierForNext;
        this.invDraft.item_name = '';
        this.invDraft.lot_number = '';
        this.invDraft.expiry_date = '';
        this.invDraft.quantity = 1;
        this.invAutofillNotice = '';
        if (!keepSup) {
            this.invDraft.supplier_name = '';
            this.invDraft.supplier_representative = '';
            this.invDraft.invoice_po_ref = '';
        }

        this.performAutosave();
        if (keepOpen) {
            this.invItemDropdownOpen = true;
            this.$nextTick(() => {
                window.lucide?.createIcons();
                this.$refs.composerItemSearch?.focus();
            });
        } else {
            this.invComposerOpen = false;
            this.invItemDropdownOpen = false;
            this.$nextTick(() => window.lucide?.createIcons());
        }
    },

    editSupplyFromList(index) {
        const row = this.receivedSupplies[index];
        if (!row) return;
        this.invEditingIndex = index;
        this.invDraft.item_name = row.item_name || '';
        this.invDraft.category = row.category || this.inferLabCategory(row.item_name || '');
        this.invDraft.brand = row.brand || '';
        this.invDraft.quantity = Number(row.quantity) || 1;
        this.invDraft.unit = row.unit || 'Kit';
        this.invDraft.lot_number = row.lot_number || '';
        this.invDraft.expiry_date = row.expiry_date || '';
        this.invDraft.storage_condition = row.storage_condition || 'Cold Chain (2°C - 8°C)';
        this.invDraft.package_condition = row.package_condition || 'Intact & Cold Chain Maintained';
        this.invDraft.supplier_name = row.supplier_name || '';
        this.invDraft.supplier_representative = row.supplier_representative || '';
        this.invDraft.invoice_po_ref = row.invoice_po_ref || '';
        this.invDraft.acceptance_status = row.acceptance_status || 'Accepted & Stocked';
        this.invAutofillNotice = 'Editing Item #' + (index + 1) + ' — click "Update Item in List" to apply changes.';
        this.invValidationError = '';
        this.invItemDropdownOpen = false;
        this.invAdvancedOpen = false;
        this.invComposerOpen = true;
        this.$nextTick(() => window.lucide?.createIcons());
    },

    duplicateSupply(index) {
        const row = this.receivedSupplies[index];
        if (!row) return;
        this.invEditingIndex = null;
        this.invDraft.item_name = row.item_name || '';
        this.invDraft.category = row.category || this.inferLabCategory(row.item_name || '');
        this.invDraft.brand = row.brand || '';
        this.invDraft.quantity = Number(row.quantity) || 1;
        this.invDraft.unit = row.unit || 'Kit';
        this.invDraft.lot_number = '';
        this.invDraft.expiry_date = '';
        this.invDraft.storage_condition = row.storage_condition || 'Cold Chain (2°C - 8°C)';
        this.invDraft.package_condition = row.package_condition || 'Intact & Cold Chain Maintained';
        this.invDraft.supplier_name = row.supplier_name || '';
        this.invDraft.supplier_representative = row.supplier_representative || '';
        this.invDraft.invoice_po_ref = row.invoice_po_ref || '';
        this.invDraft.acceptance_status = row.acceptance_status || 'Accepted & Stocked';
        this.invAutofillNotice = 'Cloned item details — enter new Lot # and Expiry, then save.';
        this.invValidationError = '';
        this.invItemDropdownOpen = false;
        this.invAdvancedOpen = false;
        this.invComposerOpen = true;
        this.$nextTick(() => {
            window.lucide?.createIcons();
            this.$refs.composerLotInput?.focus();
        });
    },

    cancelSupplyEdit() {
        this.invEditingIndex = null;
        this.invDraft.item_name = '';
        this.invDraft.lot_number = '';
        this.invDraft.expiry_date = '';
        this.invAutofillNotice = '';
        this.invValidationError = '';
        this.invComposerOpen = false;
    },

    addReceivedSupply() {
        this.saveSupplyToList();
    },
    removeReceivedSupply(index) {
        this.receivedSupplies.splice(index, 1);
        if (this.invEditingIndex === index) {
            this.cancelSupplyEdit();
        } else if (this.invEditingIndex !== null && this.invEditingIndex > index) {
            this.invEditingIndex--;
        }
        this.performAutosave();
    },

    addNilItem() {
        this.nilItems.push({
            item_name: '',
            bench: 'Biochemistry',
            reason: '',
            expected_restock: ''
        });
        this.performAutosave();
        this.$nextTick(() => window.lucide?.createIcons());
    },
    removeNilItem(index) {
        this.nilItems.splice(index, 1);
        this.performAutosave();
    },

    addPartner() {
        this.partners.push({
            partner: '',
            patients: 0,
            tests: 0
        });
        this.performAutosave();
        this.$nextTick(() => window.lucide?.createIcons());
    },
    removePartner(index) {
        this.partners.splice(index, 1);
        this.performAutosave();
    },

    // Computed Properties
    get isOutsideWalkinConflict() {
        return this.hasReceptionReport && parseInt(this.walkinPts || 0) !== parseInt(this.receptionOutsideLab || 0);
    },
    get outsideWalkinVariance() {
        return Math.abs(parseInt(this.walkinPts || 0) - parseInt(this.receptionOutsideLab || 0));
    },
    onWalkinPtsInput(rawValue) {
        const parsed = Math.max(0, parseInt(rawValue, 10) || 0);
        this.walkinPts = parsed;
        if (this.hasReceptionReport) {
            this.walkinManualOverride = (parsed !== parseInt(this.receptionOutsideLab || 0));
        } else {
            this.walkinManualOverride = parsed > 0;
        }
        this.performAutosave();
    },
    syncWalkinFromReception(forceReset = false) {
        if (!this.hasReceptionReport) return;
        this.walkinPts = Math.max(0, parseInt(this.receptionOutsideLab || 0));
        if (forceReset) {
            this.walkinManualOverride = false;
        }
        this.performAutosave();
    },
    async refreshReceptionOutsideSync() {
        try {
            const url = '{{ route("reports.lab.reception-outside-sync") }}?date=' + encodeURIComponent(this.reportDate);
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const payload = await res.json();
            this.hasReceptionReport = Boolean(payload.has_reception_report);
            this.receptionOutsideLab = Math.max(0, parseInt(payload.reception_outside_lab || 0));
            if (this.hasReceptionReport && !this.walkinManualOverride) {
                this.walkinPts = this.receptionOutsideLab;
            }
        } catch (e) {}
    },
    get totalOutsidePts() {
        return parseInt(this.walkinPts || 0) + parseInt(this.partnerPts || 0);
    },
    get totalLabPatients() {
        return parseInt(this.opdPts || 0) + parseInt(this.erPts || 0) + parseInt(this.ipdPts || 0) + this.totalOutsidePts;
    },
    get totalLabTests() {
        return parseInt(this.opdTests || 0) + parseInt(this.erTests || 0) + parseInt(this.ipdTests || 0) + parseInt(this.outsideTests || 0);
    },
    get testsPerPatientRatio() {
        return this.totalLabPatients > 0 ? (this.totalLabTests / this.totalLabPatients).toFixed(2) : 0;
    },
    get partnerShare() {
        return this.totalLabPatients > 0 ? ((this.partnerPts / this.totalLabPatients) * 100).toFixed(1) : 0;
    },

    get totalBenchTests() {
        return parseInt(this.benchHematology || 0) +
            parseInt(this.benchBiochemistry || 0) +
            parseInt(this.benchSerology || 0) +
            parseInt(this.benchMicrobiology || 0) +
            parseInt(this.benchHormones || 0) +
            parseInt(this.benchBloodBank || 0) +
            parseInt(this.benchUrine || 0) +
            parseInt(this.benchStool || 0) +
            parseInt(this.benchQuantitative || 0) +
            parseInt(this.benchCoagulation || 0) +
            parseInt(this.benchSemen || 0) +
            parseInt(this.benchTb || 0) +
            parseInt(this.benchBodyFluids || 0);
    },

    get orderedTests() {
        return this.allCatalogTests.filter(t => parseInt(t.count || 0) > 0);
    },

    get activeOrderedTests() {
        return this.orderedTests;
    },

    get visibleTests() {
        let list = this.showAllTests ? this.allCatalogTests : this.orderedTests;
        if (this.testFilterType !== 'all') {
            list = list.filter(t => t.lab_type === this.testFilterType);
        }
        if (this.testSearchTerm.trim()) {
            const q = this.testSearchTerm.toLowerCase();
            list = list.filter(t => t.test_name.toLowerCase().includes(q) || (t.lab_type_name && t.lab_type_name.toLowerCase().includes(q)));
        }
        return list;
    },

    updateTestCount(testName, count) {
        const item = this.allCatalogTests.find(t => t.test_name === testName);
        if (item) {
            const strVal = String(count).trim();
            if (strVal.startsWith('+')) {
                // Inline additive entry e.g. "+5" -> old + 5!
                const addVal = parseInt(strVal.substring(1)) || 0;
                item.count = Math.max(0, (parseInt(item.count) || 0) + addVal);
            } else {
                item.count = Math.max(0, parseInt(count || 0));
            }
            this.recalculateBenchFromTests();
            this.performAutosave();
        }
    },

    addTestCountManual(testName, additional) {
        const item = this.allCatalogTests.find(t => t.test_name === testName);
        if (item) {
            const addVal = parseInt(additional) || 0;
            if (addVal !== 0) {
                const oldCount = parseInt(item.count || 0);
                item.count = Math.max(0, oldCount + addVal);
                this.recalculateBenchFromTests();
                this.performAutosave();
                this.lmsSuccessToast = `Manual entry added: +${addVal} to ${testName} (Old: ${oldCount} + New: ${addVal} = ${item.count} total)`;
                setTimeout(() => { if (this.lmsSuccessToast.startsWith('Manual entry')) this.lmsSuccessToast = ''; }, 5000);
            }
        }
    },

    recalculateBenchFromTests() {
        const totals = {};
        for (const k in this.labTypesMeta) {
            totals[k] = 0;
        }
        this.allCatalogTests.forEach(t => {
            const cnt = parseInt(t.count || 0);
            totals[t.lab_type] = (totals[t.lab_type] || 0) + cnt;
        });
        this.benchHematology = totals['haematology'] || 0;
        this.benchBiochemistry = totals['biochemistry'] || 0;
        this.benchSerology = totals['serology'] || 0;
        this.benchHormones = totals['hormones'] || 0;
        this.benchUrine = totals['urine'] || 0;
        this.benchStool = totals['stool'] || 0;
        this.benchQuantitative = totals['quantitative_test'] || 0;
        this.benchCoagulation = totals['coagulation_profile'] || 0;
        this.benchMicrobiology = totals['microbiology_parasitology'] || 0;
        this.benchBloodBank = totals['blood_bank'] || 0;
        this.benchSemen = totals['semen_analysis'] || 0;
        this.benchTb = totals['tb_analysis'] || 0;
        this.benchBodyFluids = totals['body_fluids'] || 0;
    },

    triggerLmsUpload() {
        if (this.$refs.lmsFileInput) {
            this.$refs.lmsFileInput.click();
        }
    },

    async handleLmsFileUpload(e) {
        const file = e.target.files[0];
        if (!file) return;

        this.isUploadingLms = true;
        const formData = new FormData();
        formData.append('lms_file', file);
        formData.append('current_date', this.reportDate);
        formData.append('_token', '{{ csrf_token() }}');

        try {
            const res = await fetch('{{ route("reports.lab.parse-lms") }}', {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            });
            const data = await res.json();
            if (!data.success) {
                alert(data.message || 'Error parsing LMS report');
                return;
            }

            if (!data.date_matches && data.date_warning) {
                this.mismatchInfo = {
                    extractedDate: data.extracted_date,
                    systemDate: data.system_date,
                    warning: data.date_warning,
                    pendingResult: data
                };
                this.openDateMismatchModal = true;
            } else {
                this.applyLmsParsedData(data);
            }
        } catch (err) {
            console.error(err);
            alert('Failed to parse uploaded LMS report file.');
        } finally {
            this.isUploadingLms = false;
            e.target.value = '';
        }
    },

    applyLmsParsedData(data) {
        if (!data) return;

        // When LMS report is uploaded on the same date, report is cumulative:
        // Afternoon upload with 5 RBG updates morning 4 RBG -> total becomes 5 (not 9)
        if (data.bench_totals) {
            this.benchHematology = Math.max(parseInt(this.benchHematology || 0), parseInt(data.bench_totals.haematology || 0));
            this.benchBiochemistry = Math.max(parseInt(this.benchBiochemistry || 0), parseInt(data.bench_totals.biochemistry || 0));
            this.benchSerology = Math.max(parseInt(this.benchSerology || 0), parseInt(data.bench_totals.serology || 0));
            this.benchHormones = Math.max(parseInt(this.benchHormones || 0), parseInt(data.bench_totals.hormones || 0));
            this.benchUrine = Math.max(parseInt(this.benchUrine || 0), parseInt(data.bench_totals.urine || 0));
            this.benchStool = Math.max(parseInt(this.benchStool || 0), parseInt(data.bench_totals.stool || 0));
            this.benchQuantitative = Math.max(parseInt(this.benchQuantitative || 0), parseInt(data.bench_totals.quantitative_test || 0));
            this.benchCoagulation = Math.max(parseInt(this.benchCoagulation || 0), parseInt(data.bench_totals.coagulation_profile || 0));
            this.benchMicrobiology = Math.max(parseInt(this.benchMicrobiology || 0), parseInt(data.bench_totals.microbiology_parasitology || 0));
            this.benchBloodBank = Math.max(parseInt(this.benchBloodBank || 0), parseInt(data.bench_totals.blood_bank || 0));
            this.benchSemen = Math.max(parseInt(this.benchSemen || 0), parseInt(data.bench_totals.semen_analysis || 0));
            this.benchTb = Math.max(parseInt(this.benchTb || 0), parseInt(data.bench_totals.tb_analysis || 0));
            this.benchBodyFluids = Math.max(parseInt(this.benchBodyFluids || 0), parseInt(data.bench_totals.body_fluids || 0));
        }

        if (data.all_tests) {
            const map = {};
            data.all_tests.forEach(t => {
                map[t.test_name.toUpperCase()] = parseInt(t.count || 0);
            });

            this.allCatalogTests.forEach(item => {
                const k = item.test_name.toUpperCase();
                if (map[k] !== undefined) {
                    // Cumulative: take the higher cumulative tally between existing and new LMS export
                    item.count = Math.max(parseInt(item.count || 0), map[k]);
                }
            });
        }

        if (data.total_tests_examined) {
            this.opdTests = Math.max(parseInt(this.opdTests || 0), parseInt(data.total_tests_examined || 0));
        }

        this.openDateMismatchModal = false;
        this.performAutosave();
        this.lmsSuccessToast = '✓ Cumulative LMS report imported: Latest shift totals reconciled cumulatively (' + (data.ordered_tests_count || 0) + ' active test orders, ' + Number(data.total_tests_examined || 0).toLocaleString() + ' total tests).';
        setTimeout(() => { this.lmsSuccessToast = ''; }, 7000);
        this.$nextTick(() => {
            if (window.lucide && typeof window.lucide.createIcons === 'function') {
                window.lucide.createIcons();
            }
        });
    },

    confirmMismatchImport() {
        if (this.mismatchInfo.pendingResult) {
            this.applyLmsParsedData(this.mismatchInfo.pendingResult);
        }
    },
    // Autosave State & Methods
    alreadySubmitted: {{ in_array($report?->status ?? null, ['submitted', 'approved'], true) ? 'true' : 'false' }},
    openA4Preview: false,
    autosaveStatus: 'idle',
    lastAutosavedAt: null,
    serverSaveToast: '',
    autosaveKey: 'kfh_autosave_lab_v2_{{ $date }}_{{ \Illuminate\Support\Str::slug($shift) }}',

    init() {
        this.restoreAutosave();
        if (this.hasReceptionReport && !this.walkinManualOverride) {
            this.walkinPts = this.receptionOutsideLab;
        }
        this.refreshReceptionOutsideSync();
        this.initLabInventoryHistory();
        this.initOperationsHelpers();
        if (this.activeSection !== 'daily-report' && this.viewMode === 'paper') {
            this.viewMode = 'guided';
        }
    },

    restoreAutosave() {
        @if($mode === 'create')
        try {
            const saved = localStorage.getItem(this.autosaveKey);
            if (saved) {
                const data = JSON.parse(saved);
                if (data && typeof data === 'object') {
                    const numericKeys = [
                        'opdPts', 'opdTests', 'erPts', 'erTests', 'ipdPts', 'ipdTests',
                        'walkinPts', 'partnerPts', 'outsideTests',
                        'benchHematology', 'benchBiochemistry', 'benchSerology',
                        'benchMicrobiology', 'benchHormones', 'benchBloodBank',
                        'benchUrine', 'benchStool', 'benchQuantitative', 'benchCoagulation',
                        'benchSemen', 'benchTb', 'benchBodyFluids',
                        'sampleRejections', 'delayedTat', 'criticalValues'
                    ];
                    numericKeys.forEach(k => {
                        if (data[k] !== undefined) {
                            this[k] = Math.max(0, parseInt(data[k], 10) || 0);
                        }
                    });
                    if (data.walkinManualOverride !== undefined) this.walkinManualOverride = Boolean(data.walkinManualOverride);
                    if (Array.isArray(data.partners)) this.partners = data.partners;
                    if (Array.isArray(data.nilItems)) this.nilItems = data.nilItems;
                    if (Array.isArray(data.incompleteTests)) this.incompleteTests = data.incompleteTests;
                    if (Array.isArray(data.equipmentIssues)) this.equipmentIssues = data.equipmentIssues;
                    if (data.shiftHandoverNotes !== undefined) this.shiftHandoverNotes = String(data.shiftHandoverNotes);
                    if (data.incomingStaff !== undefined) this.incomingStaff = String(data.incomingStaff);
                    if (data.managerNotes !== undefined) this.managerNotes = String(data.managerNotes);
                    if (data.operationalUrgency !== undefined) this.operationalUrgency = String(data.operationalUrgency);
                    if (Array.isArray(data.calibrations) && data.calibrations.length > 0) this.calibrations = data.calibrations;
                    if (Array.isArray(data.receivedSupplies)) this.receivedSupplies = data.receivedSupplies;
                    if (data.orderedTestCounts && typeof data.orderedTestCounts === 'object') {
                        this.allCatalogTests.forEach(item => {
                            const key = String(item.test_name || '').toUpperCase();
                            if (data.orderedTestCounts[key] !== undefined) {
                                item.count = Math.max(0, parseInt(data.orderedTestCounts[key], 10) || 0);
                            }
                        });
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
            const orderedTestCounts = {};
            (this.allCatalogTests || []).forEach(t => {
                const cnt = Math.max(0, parseInt(t.count || 0));
                if (cnt > 0 && t.test_name) {
                    orderedTestCounts[String(t.test_name).toUpperCase()] = cnt;
                }
            });
            const dataToSave = {
                opdPts: this.opdPts,
                opdTests: this.opdTests,
                erPts: this.erPts,
                erTests: this.erTests,
                ipdPts: this.ipdPts,
                ipdTests: this.ipdTests,
                walkinPts: this.walkinPts,
                walkinManualOverride: this.walkinManualOverride,
                partnerPts: this.partnerPts,
                outsideTests: this.outsideTests,
                partners: this.partners,
                benchHematology: this.benchHematology,
                benchBiochemistry: this.benchBiochemistry,
                benchSerology: this.benchSerology,
                benchMicrobiology: this.benchMicrobiology,
                benchHormones: this.benchHormones,
                benchBloodBank: this.benchBloodBank,
                benchUrine: this.benchUrine,
                benchStool: this.benchStool,
                benchQuantitative: this.benchQuantitative,
                benchCoagulation: this.benchCoagulation,
                benchSemen: this.benchSemen,
                benchTb: this.benchTb,
                benchBodyFluids: this.benchBodyFluids,
                orderedTestCounts: orderedTestCounts,
                sampleRejections: this.sampleRejections,
                delayedTat: this.delayedTat,
                criticalValues: this.criticalValues,
                nilItems: this.nilItems,
                incompleteTests: this.incompleteTests,
                equipmentIssues: this.equipmentIssues,
                shiftHandoverNotes: this.shiftHandoverNotes,
                incomingStaff: this.incomingStaff,
                managerNotes: this.managerNotes,
                operationalUrgency: this.operationalUrgency,
                calibrations: this.calibrations,
                receivedSupplies: this.receivedSupplies,
                labLead: this.labLead
            };
            localStorage.setItem(this.autosaveKey, JSON.stringify(dataToSave));
            if (window.HospitalReportAutosave) {
                window.HospitalReportAutosave.schedule(this, 'lab-submit-form');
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
            window.HospitalReportAutosave?.clearPending('lab-submit-form');
        } catch(e) {}
    },

    submitAndApprove() {
        if (this.alreadySubmitted) {
            return;
        }
        this.clearAutosave();
        const form = document.getElementById('lab-submit-form');
        if (form) {
            form.status.value = 'submitted';
            this.$nextTick(() => form.submit());
        }
    },

    async saveDraft() {
        if (window.HospitalReportAutosave) {
            this.performAutosave();
            await window.HospitalReportAutosave.saveNow(this, 'lab-submit-form');
            return;
        }
        this.clearAutosave();
        const form = document.getElementById('lab-submit-form');
        if (form) {
            form.status.value = 'draft';
            this.$nextTick(() => form.submit());
        }
    },

    get qcPassedCount() {
        return this.calibrations.filter(c => c.qc_status === 'passed').length;
    },
    get qcDriftCount() {
        return this.calibrations.filter(c => c.qc_status === 'drift').length;
    },
        get qcFailedCount() {
            return this.calibrations.filter(c => c.qc_status === 'failed').length;
        }
    };
}
</script>

<div x-data="laboratoryReportForm()"
     @input.debounce.1000ms="performAutosave()"
     @change.debounce.1000ms="performAutosave()"
     x-on:switch-lab-tab.window="setSection($event.detail)"
     @focus.window="refreshReceptionOutsideSync()"
     class="max-w-7xl w-full min-w-0 overflow-x-clip mx-auto space-y-6">
    @include('reports.forms.partials.autosave-sync')
    @include('reports.forms.partials.history-freeze-and-audit', [
        'departmentSlug' => 'laboratory',
        'submitFormId' => 'lab-submit-form',
        'mode' => $mode,
        'date' => $date,
        'shift' => $shift,
        'report' => $report ?? null,
        'editHistory' => $editHistory ?? null,
    ])

    {{-- Cross-Department Conflict Alerts (Reception Outside Lab vs Laboratory Outside Walk-Ins) --}}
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
         UNIFIED SECONDARY CONTROL HEADER & SECTION NAVIGATION
         ═══════════════════════════════════════════════════════════ --}}
    <div class="no-print hc-card p-3 lg:p-4 space-y-3 shadow-xs">

        {{-- Row 1: Department Identification, Autosave & Primary Actions --}}
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <div class="flex items-center gap-2.5 min-w-0">
                <div class="w-8 h-8 rounded-lg bg-[var(--hc-purple)] text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-xs">
                    <i data-lucide="flask-conical" class="w-4 h-4"></i>
                </div>
                <div class="flex items-center gap-2 min-w-0 flex-wrap">
                    <span class="hc-badge hc-badge-purple font-mono font-bold text-xs shrink-0">ANL-LAB-04</span>
                    <h1 class="text-sm lg:text-base font-bold text-[var(--hc-text)] tracking-tight">
                        Laboratory Operations &amp; Daily Diagnostics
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
                <!-- Autosave Status Badge -->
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

                <!-- Mode Switcher -->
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

                <!-- Clear Unambiguous Actions: Preview (No Save) | Save Draft (Stay) | Submit Official -->
                <div class="flex items-center gap-1.5">
                    @include('reports.forms.partials.shift-readiness', ['departmentSlug' => 'laboratory'])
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

        {{-- Row 2: Operational Parameters (Date Navigator, Shift, Lead Staff) & Metric Badges --}}
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-2.5 pt-2 border-t border-[var(--hc-border)] text-xs">
            {{-- Left: Interactive Calendar Controls + Shift + Lead Staff --}}
            <div class="flex flex-wrap items-center gap-2">
                <div class="inline-flex items-center rounded-md border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] p-0.5">
                    <button type="button" @click="prevDay()" class="btn-ghost btn-xs px-1.5 py-1 text-[var(--hc-text-muted)] hover:text-[var(--hc-text)]" title="Previous Day">
                        <i data-lucide="chevron-left" class="w-3.5 h-3.5"></i>
                    </button>
                    <div class="flex items-center px-1.5 gap-1 border-x border-[var(--hc-border)]">
                        <i data-lucide="calendar" class="w-3 h-3 text-[var(--hc-text-muted)]"></i>
                        <input type="date" :value="reportDate" @change="navigateToDate($event.target.value)"
                               class="bg-transparent border-none text-xs font-bold font-mono text-[var(--hc-text)] outline-none cursor-pointer p-0 h-auto">
                    </div>
                    <button type="button" @click="nextDay()" class="btn-ghost btn-xs px-1.5 py-1 text-[var(--hc-text-muted)] hover:text-[var(--hc-text)]" title="Next Day">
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
                        @foreach($labAllowedShifts as $allowedShift)
                            <option value="{{ $allowedShift }}">{{ $allowedShift }}</option>
                        @endforeach
                    </select>
                    @if(isset($autoShift))
                        <span class="hc-badge hc-badge-info text-[10px] py-0.5 hidden xl:inline-flex" title="Auto-determined shift based on current hospital time">
                            Auto: {{ $autoShift }}
                        </span>
                    @endif
                </div>

                <div class="flex items-center gap-1.5">
                    <span class="text-[var(--hc-text-muted)] text-[11px] font-semibold hidden lg:inline">Lab Lead:</span>
                    <div class="flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 text-xs font-bold text-slate-800 dark:text-slate-100">
                        <i data-lucide="user-check" class="w-3.5 h-3.5 text-emerald-500"></i>
                        <span>{{ $displayLeadStaff }}</span>
                        <span class="text-[10px] text-slate-400 font-mono font-normal">(Automated)</span>
                    </div>
                </div>
            </div>

            {{-- Right: Live Metric Badges --}}
            <div class="flex flex-wrap items-center gap-1.5">
                <div class="hc-badge hc-badge-purple text-xs py-0.5" title="Total diagnostic tests">
                    <i data-lucide="activity" class="w-3 h-3"></i>
                    <span x-text="totalLabTests + ' Tests (' + testsPerPatientRatio + 'x/pt)'"></span>
                </div>
                <div class="hc-badge hc-badge-warning text-xs py-0.5" title="Incomplete tests requiring action">
                    <span class="status-dot status-dot-warning"></span>
                    <span x-text="incompleteTests.length + ' Incomplete'"></span>
                </div>
                <div class="hc-badge hc-badge-brand text-xs py-0.5" title="Supplies received today">
                    <span class="status-dot status-dot-brand"></span>
                    <span x-text="receivedSupplies.length + ' Supplies'"></span>
                </div>
                <a href="{{ route('lab.qc.index') }}" class="hc-badge hc-badge-purple text-xs py-0.5 hover:opacity-85 transition" title="Open Separate Standalone QC Report">
                    <i data-lucide="flask-conical" class="w-3 h-3"></i>
                    <span>Standalone QC Portal &rarr;</span>
                </a>
                <a href="{{ route('lab.search.index') }}" class="hc-badge hc-badge-info text-xs py-0.5 hover:opacity-85 transition" title="Search Lab Operations, QC Std Readings & Inventory">
                    <i data-lucide="search" class="w-3 h-3"></i>
                    <span>Lab Search Console &rarr;</span>
                </a>
            </div>
        </div>

        {{-- Row 3: Integrated Department Section Navigation Tabs --}}
        <div class="flex items-center gap-1.5 pt-2 border-t border-[var(--hc-border)] overflow-x-auto">
            <button type="button" @click="setSection('daily-report')"
                    class="flex items-center gap-2 px-3 py-1.5 text-xs font-bold rounded-md transition whitespace-nowrap cursor-pointer"
                    :style="activeSection === 'daily-report' ? 'background: var(--color-primary); color: #FFFFFF;' : 'color: var(--hc-text-muted); background: var(--hc-surface-alt);'">
                <i data-lucide="bar-chart-2" class="w-3.5 h-3.5"></i>
                <span x-text="$store.app.t('daily_report', 'Daily Report')">Daily Report</span>
                <span class="text-[10px] font-mono px-1.5 py-0.5 rounded"
                      :style="activeSection === 'daily-report' ? 'background: rgba(255,255,255,0.25); color: #FFFFFF;' : 'background: var(--hc-surface); color: var(--hc-text-muted);'"
                      x-text="totalLabTests + ' tests'"></span>
            </button>

            <button type="button" @click="setSection('operations')"
                    class="flex items-center gap-2 px-3 py-1.5 text-xs font-bold rounded-md transition whitespace-nowrap cursor-pointer"
                    :style="activeSection === 'operations' ? 'background: var(--color-primary); color: #FFFFFF;' : 'color: var(--hc-text-muted); background: var(--hc-surface-alt);'">
                <i data-lucide="clipboard-list" class="w-3.5 h-3.5"></i>
                <span x-text="$store.app.t('lab_operations', 'Lab Operations & Handover')">Lab Operations</span>
                <span x-show="incompleteTests.length > 0" class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-500 font-bold"
                      x-text="incompleteTests.length + ' pending'"></span>
            </button>

            <a href="{{ route('lab.qc.index') }}"
               class="flex items-center gap-2 px-3 py-1.5 text-xs font-bold rounded-md transition whitespace-nowrap cursor-pointer"
               style="color: var(--hc-text-muted); background: var(--hc-surface-alt);"
               title="Open Separate Standalone QC Report">
                <i data-lucide="flask-conical" class="w-3.5 h-3.5 text-purple-500"></i>
                <span x-text="$store.app.t('quality_control', 'Quality Control (Separate)')">Quality Control (Separate)</span>
                <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-purple-500/15 text-purple-600 dark:text-purple-300 font-bold">ANL-QC-01 &rarr;</span>
            </a>

            <button type="button" @click="setSection('inventory')"
                    class="flex items-center gap-2 px-3 py-1.5 text-xs font-bold rounded-md transition whitespace-nowrap cursor-pointer"
                    :style="activeSection === 'inventory' ? 'background: var(--color-primary); color: #FFFFFF;' : 'color: var(--hc-text-muted); background: var(--hc-surface-alt);'">
                <i data-lucide="package" class="w-3.5 h-3.5"></i>
                <span x-text="$store.app.t('inventory_supplies', 'Inventory & Supplies Receipt')">Inventory & Supplies</span>
                <span x-show="receivedSupplies.length > 0" class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-500 font-bold"
                      x-text="receivedSupplies.length + ' received'"></span>
            </button>

            <a href="{{ route('lab.search.index') }}"
               class="flex items-center gap-2 px-3 py-1.5 text-xs font-bold rounded-md transition whitespace-nowrap cursor-pointer"
               style="color: var(--hc-text-muted); background: var(--hc-surface-alt);"
               title="Open Laboratory Close-Match Search Console">
                <i data-lucide="search" class="w-3.5 h-3.5 text-blue-500"></i>
                <span>Search Console</span>
                <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-blue-500/15 text-blue-600 dark:text-blue-300 font-bold">QC Std</span>
            </a>
        </div>

    </div>

    {{-- ═══════════════════════════════════════════════════════════
         HIDDEN MASTER FORM (Serializes all 4 sections together)
         ═══════════════════════════════════════════════════════════ --}}
    <form id="lab-submit-form" autocomplete="off" data-report-id="{{ $report?->id ?? '' }}" action="{{ $mode === 'edit' ? route('reports.update', $report) : route('reports.store') }}" method="POST">
        @csrf
        @if($mode === 'edit') @method('PUT') @endif

        <input type="hidden" name="department" value="laboratory">
        <input type="hidden" name="form_code" value="ANL-LAB-04">
        <input type="hidden" name="report_date" :value="reportDate">
        <input type="hidden" name="shift" :value="shift">
        <input type="hidden" name="lead_staff_name" :value="labLead">
        <input type="hidden" name="status" value="draft">

        <!-- Section A: Volume -->
        <input type="hidden" name="form_data[section_a_volume][opd_patients]" :value="opdPts">
        <input type="hidden" name="form_data[section_a_volume][opd_tests]" :value="opdTests">
        <input type="hidden" name="form_data[section_a_volume][er_patients]" :value="erPts">
        <input type="hidden" name="form_data[section_a_volume][er_tests]" :value="erTests">
        <input type="hidden" name="form_data[section_a_volume][ipd_patients]" :value="ipdPts">
        <input type="hidden" name="form_data[section_a_volume][ipd_tests]" :value="ipdTests">
        <input type="hidden" name="form_data[section_a_volume][outside_walkin_pts]" :value="walkinPts">
        <input type="hidden" name="form_data[section_a_volume][outside_walkin_manually_edited]" :value="walkinManualOverride ? 1 : 0">
        <input type="hidden" name="form_data[section_a_volume][outside_partner_pts]" :value="partnerPts">
        <input type="hidden" name="form_data[section_a_volume][outside_patients]" :value="totalOutsidePts">
        <input type="hidden" name="form_data[section_a_volume][outside_tests]" :value="outsideTests">
        <input type="hidden" name="form_data[section_a_volume][total_patients]" :value="totalLabPatients">
        <input type="hidden" name="form_data[section_a_volume][total_tests]" :value="totalLabTests">
        <input type="hidden" name="form_data[section_a_volume][tests_per_patient_ratio]" :value="testsPerPatientRatio">

        <!-- Section B: Partners -->
        <template x-for="(part, idx) in partners" :key="'b-'+idx">
            <div>
                <input type="hidden" :name="`form_data[section_b_partners][${idx}][partner]`" :value="part.partner">
                <input type="hidden" :name="`form_data[section_b_partners][${idx}][patients]`" :value="part.patients">
                <input type="hidden" :name="`form_data[section_b_partners][${idx}][tests]`" :value="part.tests">
            </div>
        </template>

        <!-- Section C: Benches & Quality (13 LMS Specialties) -->
        <input type="hidden" name="form_data[section_c_benches_and_quality][haematology]" :value="benchHematology">
        <input type="hidden" name="form_data[section_c_benches_and_quality][hematology]" :value="benchHematology">
        <input type="hidden" name="form_data[section_c_benches_and_quality][biochemistry]" :value="benchBiochemistry">
        <input type="hidden" name="form_data[section_c_benches_and_quality][serology]" :value="benchSerology">
        <input type="hidden" name="form_data[section_c_benches_and_quality][serology_immunology]" :value="benchSerology">
        <input type="hidden" name="form_data[section_c_benches_and_quality][microbiology_parasitology]" :value="benchMicrobiology">
        <input type="hidden" name="form_data[section_c_benches_and_quality][hormones]" :value="benchHormones">
        <input type="hidden" name="form_data[section_c_benches_and_quality][hormones_special]" :value="benchHormones">
        <input type="hidden" name="form_data[section_c_benches_and_quality][blood_bank]" :value="benchBloodBank">
        <input type="hidden" name="form_data[section_c_benches_and_quality][urine]" :value="benchUrine">
        <input type="hidden" name="form_data[section_c_benches_and_quality][stool]" :value="benchStool">
        <input type="hidden" name="form_data[section_c_benches_and_quality][quantitative_test]" :value="benchQuantitative">
        <input type="hidden" name="form_data[section_c_benches_and_quality][coagulation_profile]" :value="benchCoagulation">
        <input type="hidden" name="form_data[section_c_benches_and_quality][semen_analysis]" :value="benchSemen">
        <input type="hidden" name="form_data[section_c_benches_and_quality][tb_analysis]" :value="benchTb">
        <input type="hidden" name="form_data[section_c_benches_and_quality][body_fluids]" :value="benchBodyFluids">
        <input type="hidden" name="form_data[section_c_benches_and_quality][sample_rejections]" :value="sampleRejections">
        <input type="hidden" name="form_data[section_c_benches_and_quality][delayed_tests_tat]" :value="delayedTat">
        <input type="hidden" name="form_data[section_c_benches_and_quality][critical_values_reported]" :value="criticalValues">

        <!-- Individual Test Counts Serialized in Background (non-zero only to avoid PHP max_input_vars truncation) -->
        <template x-for="(testItem, idx) in activeOrderedTests" :key="'cat-test-'+testItem.test_name">
            <div>
                <input type="hidden" :name="`form_data[section_c_benches_and_quality][tests][${idx}][test_name]`" :value="testItem.test_name">
                <input type="hidden" :name="`form_data[section_c_benches_and_quality][tests][${idx}][lab_type]`" :value="testItem.lab_type">
                <input type="hidden" :name="`form_data[section_c_benches_and_quality][tests][${idx}][count]`" :value="testItem.count">
            </div>
        </template>

        <!-- Section D: Nil Items -->
        <template x-for="(nil, idx) in nilItems" :key="'d-'+idx">
            <div>
                <input type="hidden" :name="`form_data[section_d_nil_items][items][${idx}][item_name]`" :value="nil.item_name">
                <input type="hidden" :name="`form_data[section_d_nil_items][items][${idx}][bench]`" :value="nil.bench">
                <input type="hidden" :name="`form_data[section_d_nil_items][items][${idx}][reason]`" :value="nil.reason">
                <input type="hidden" :name="`form_data[section_d_nil_items][items][${idx}][expected_restock]`" :value="nil.expected_restock">
            </div>
        </template>

        <!-- Section E: Lab Operations & Shift Handover -->
        <input type="hidden" name="form_data[section_e_lab_operations][shift_handover][shift_notes]" :value="shiftHandoverNotes">
        <input type="hidden" name="form_data[section_e_lab_operations][shift_handover][incoming_staff]" :value="incomingStaff">
        <input type="hidden" name="form_data[section_e_lab_operations][shift_handover][manager_notes]" :value="managerNotes">
        <input type="hidden" name="form_data[section_e_lab_operations][shift_handover][urgency_level]" :value="operationalUrgency">

        <template x-for="(inc, idx) in incompleteTests" :key="'e-inc-'+idx">
            <div>
                <input type="hidden" :name="`form_data[section_e_lab_operations][incomplete_tests][${idx}][patient_id]`" :value="inc.patient_id">
                <input type="hidden" :name="`form_data[section_e_lab_operations][incomplete_tests][${idx}][sample_id]`" :value="inc.sample_id">
                <input type="hidden" :name="`form_data[section_e_lab_operations][incomplete_tests][${idx}][patient_name]`" :value="inc.patient_name">
                <input type="hidden" :name="`form_data[section_e_lab_operations][incomplete_tests][${idx}][test_name]`" :value="inc.test_name">
                <input type="hidden" :name="`form_data[section_e_lab_operations][incomplete_tests][${idx}][bench]`" :value="inc.bench">
                <input type="hidden" :name="`form_data[section_e_lab_operations][incomplete_tests][${idx}][reason]`" :value="inc.reason">
                <input type="hidden" :name="`form_data[section_e_lab_operations][incomplete_tests][${idx}][status]`" :value="inc.status">
                <input type="hidden" :name="`form_data[section_e_lab_operations][incomplete_tests][${idx}][action_required]`" :value="inc.action_required">
            </div>
        </template>

        <template x-for="(eq, idx) in equipmentIssues" :key="'e-eq-'+idx">
            <div>
                <input type="hidden" :name="`form_data[section_e_lab_operations][equipment_troubleshooting][${idx}][equipment_name]`" :value="eq.equipment_name">
                <input type="hidden" :name="`form_data[section_e_lab_operations][equipment_troubleshooting][${idx}][issue_description]`" :value="eq.issue_description">
                <input type="hidden" :name="`form_data[section_e_lab_operations][equipment_troubleshooting][${idx}][troubleshooting_action]`" :value="eq.troubleshooting_action">
                <input type="hidden" :name="`form_data[section_e_lab_operations][equipment_troubleshooting][${idx}][status]`" :value="eq.status">
                <input type="hidden" :name="`form_data[section_e_lab_operations][equipment_troubleshooting][${idx}][engineer_notified]`" :value="eq.engineer_notified">
            </div>
        </template>

        <!-- Section G: Inventory & Received Supplies (Section F Quality Control is a Separate Report: ANL-QC-01) -->
        <template x-for="(inv, idx) in receivedSupplies" :key="'g-inv-'+idx">
            <div>
                <input type="hidden" :name="`form_data[section_g_inventory_supplies][received_items][${idx}][item_name]`" :value="inv.item_name">
                <input type="hidden" :name="`form_data[section_g_inventory_supplies][received_items][${idx}][category]`" :value="inv.category">
                <input type="hidden" :name="`form_data[section_g_inventory_supplies][received_items][${idx}][brand]`" :value="inv.brand">
                <input type="hidden" :name="`form_data[section_g_inventory_supplies][received_items][${idx}][quantity]`" :value="inv.quantity">
                <input type="hidden" :name="`form_data[section_g_inventory_supplies][received_items][${idx}][unit]`" :value="inv.unit">
                <input type="hidden" :name="`form_data[section_g_inventory_supplies][received_items][${idx}][lot_number]`" :value="inv.lot_number">
                <input type="hidden" :name="`form_data[section_g_inventory_supplies][received_items][${idx}][expiry_date]`" :value="inv.expiry_date">
                <input type="hidden" :name="`form_data[section_g_inventory_supplies][received_items][${idx}][storage_condition]`" :value="inv.storage_condition">
                <input type="hidden" :name="`form_data[section_g_inventory_supplies][received_items][${idx}][package_condition]`" :value="inv.package_condition">
                <input type="hidden" :name="`form_data[section_g_inventory_supplies][received_items][${idx}][who_received]`" :value="inv.who_received">
                <input type="hidden" :name="`form_data[section_g_inventory_supplies][received_items][${idx}][received_date]`" :value="inv.received_date">
                <input type="hidden" :name="`form_data[section_g_inventory_supplies][received_items][${idx}][supplier_name]`" :value="inv.supplier_name">
                <input type="hidden" :name="`form_data[section_g_inventory_supplies][received_items][${idx}][supplier_representative]`" :value="inv.supplier_representative">
                <input type="hidden" :name="`form_data[section_g_inventory_supplies][received_items][${idx}][invoice_po_ref]`" :value="inv.invoice_po_ref">
                <input type="hidden" :name="`form_data[section_g_inventory_supplies][received_items][${idx}][acceptance_status]`" :value="inv.acceptance_status">
            </div>
        </template>
    </form>

    {{-- ═══════════════════════════════════════════════════════════
         SINGLE-SOURCE LAB WORKSPACE (Mode A Paper & Mode B Guided share 1 DOM)
         ═══════════════════════════════════════════════════════════ --}}
    <div :class="viewMode === 'paper' ? 'paper-container' : 'space-y-6'">
        <!-- Mobile Pan Guidance Notice (Mode A) -->
        <div x-show="viewMode === 'paper'"
             class="sm:hidden flex items-center justify-between px-3.5 py-2 mb-3 rounded-md bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-[11px] text-[var(--hc-text-muted)] font-medium">
            <span class="flex items-center gap-1.5">
                <i data-lucide="move-horizontal" class="w-3.5 h-3.5"></i>
                <span>Original A4 Clinical Sheet — Pan horizontally to view & fill</span>
            </span>
            <span class="font-mono text-[10px] font-bold uppercase bg-[var(--color-primary)] text-white px-1.5 py-0.5 rounded">A4 Sheet</span>
        </div>

        <!-- Mode B Guided Banner -->
        <div x-show="viewMode === 'guided'" x-cloak
             class="hc-card bg-[var(--hc-surface)] border border-[var(--hc-border)] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-md bg-[var(--hc-purple)] text-white flex items-center justify-center font-bold text-sm shrink-0">
                    <i data-lucide="layout-list" class="w-5 h-5"></i>
                </div>
                <div>
                    <h2 class="text-base font-bold text-[var(--hc-text)]">
                        Mode B — Guided Laboratory Operations &amp; Quick Entry
                    </h2>
                    <p class="text-xs text-[var(--hc-text-muted)]">
                        Touch stepper counters, bench tallies &amp; rapid clinical loggers &bull; Single unified form synchronized with Mode A (A4 Sheet)
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-3 text-xs">
                <div class="hc-badge hc-badge-purple">
                    <span class="font-bold">Total Tests:</span>
                    <span class="font-mono font-bold" x-text="totalLabTests"></span>
                </div>
                <div class="hc-badge hc-badge-warning">
                    <span class="font-bold">Incomplete:</span>
                    <span class="font-mono font-bold" x-text="incompleteTests.length"></span>
                </div>
                <div class="hc-badge hc-badge-success">
                    <span class="font-bold">QC Passed:</span>
                    <span class="font-mono font-bold" x-text="qcPassedCount + '/' + calibrations.length"></span>
                </div>
                <button type="button" @click="viewMode = 'paper'" class="btn btn-secondary btn-xs">
                    <i data-lucide="file-text" class="w-3.5 h-3.5"></i>
                    <span>Switch to A4 View</span>
                </button>
            </div>
        </div>

        <div :class="viewMode === 'paper' ? 'paper-sheet' : 'space-y-6'">
            {{-- Official Hospital Letterhead Header (Mode A) --}}
            <div x-show="viewMode === 'paper'">
                <div class="paper-header">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            @if(!empty($hospital->logo_path))
                                <img src="{{ asset($hospital->logo_path) }}" alt="Logo" class="h-12 w-auto object-contain">
                            @else
                                <div class="w-10 h-10 rounded bg-[var(--color-primary)] text-white flex items-center justify-center font-bold text-base">
                                    {{ substr($hospital->hospital_name ?? 'Kaafi Hospital', 0, 1) }}
                                </div>
                            @endif
                            <div>
                                <h1 class="text-lg font-black uppercase tracking-wider text-[var(--hc-text)]">
                                    {{ $hospital->hospital_name ?? 'KAAFI HOSPITAL' }}
                                </h1>
                                <p class="text-xs font-semibold text-[var(--hc-text-muted)]">
                                    DEPARTMENT OF CLINICAL LABORATORY &amp; DIAGNOSTIC PATHOLOGY
                                </p>
                            </div>
                        </div>
                        <div class="text-right">
                            <div class="inline-block px-2.5 py-1 bg-[var(--hc-text)] text-[var(--hc-surface)] font-mono font-bold text-xs rounded">
                                FORM ID: ANL-LAB-04
                            </div>
                            <div class="text-[10px] text-[var(--hc-text-muted)] font-mono mt-1">ISO 15189:2022 &bull; CLINICAL AUDIT SHEET</div>
                        </div>
                    </div>

                    {{-- Metadata Bar --}}
                    <div class="paper-metadata-bar">
                        <div>
                            <span class="font-bold text-[var(--hc-text)]">REPORT DATE:</span>
                            <input type="date" :value="reportDate" @change="navigateToDate($event.target.value)" class="paper-input ml-2 font-mono text-xs">
                        </div>
                        <div>
                            <span class="font-bold text-[var(--hc-text)]">DUTY PERIOD:</span>
                            <span class="ml-2 font-mono font-bold text-xs text-[var(--hc-text)]" x-text="shift"></span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <span class="font-bold text-[var(--hc-text)]">LAB TECHNOLOGIST:</span>
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 font-bold text-xs text-slate-900 dark:text-white border border-slate-300 dark:border-slate-700">
                                <i data-lucide="user-check" class="w-3 h-3 text-emerald-500"></i>
                                {{ $displayLeadStaff }}
                            </span>
                        </div>
                    </div>
                </div>

                {{-- Tab Sub-Letterhead Bar displaying Active Module --}}
                <div class="bg-[var(--hc-surface-alt)] px-6 py-2.5 border-b border-[var(--hc-border)] flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-[var(--hc-text-muted)]">ACTIVE CLINICAL MODULE:</span>
                        <span class="font-bold text-xs font-mono" :style="'color: var(--color-primary);'" x-text="
                            activeSection === 'daily-report' ? 'MODULE 1: DAILY DIAGNOSTIC VOLUME & BENCH REGISTER (SEC A - D)' :
                            (activeSection === 'operations' ? 'MODULE 2: LAB OPERATIONS, INCOMPLETE TESTS & SHIFT HANDOVER (SEC E)' :
                            (activeSection === 'quality-control' ? 'MODULE 3: QUALITY CONTROL & ANALYZER CALIBRATIONS (SEC F)' :
                            'MODULE 4: RECEIVED REAGENTS & SUPPLIES INVENTORY INTAKE (SEC G)'))
                        "></span>
                    </div>
                    <div class="text-[11px] font-mono text-[var(--hc-text-muted)]">
                        Document Ref: <strong class="text-[var(--hc-text)]">KFH-LAB-2026</strong>
                    </div>
                </div>
            </div>

            {{-- Dedicated Single-Instance Section Workspaces --}}
            <div :class="viewMode === 'paper' ? 'p-6 space-y-6' : 'space-y-6'">
                {{-- Section 1: Daily Diagnostic Report --}}
                <div x-show="activeSection === 'daily-report'"
                     x-cloak
                     x-transition:enter="transition ease-out duration-150"
                     x-transition:enter-start="opacity-0 translate-y-1"
                     x-transition:enter-end="opacity-100 translate-y-0">
                    @include('reports.forms.lab.daily-report')
                </div>

                {{-- Section 2: Lab Operations & Shift Handover --}}
                <div x-show="activeSection === 'operations'"
                     x-cloak
                     x-transition:enter="transition ease-out duration-150"
                     x-transition:enter-start="opacity-0 translate-y-1"
                     x-transition:enter-end="opacity-100 translate-y-0">
                    @include('reports.forms.lab.operations')
                </div>

                {{-- Section 3: Quality Control & Calibrations --}}
                <div x-show="activeSection === 'quality-control'"
                     x-cloak
                     x-transition:enter="transition ease-out duration-150"
                     x-transition:enter-start="opacity-0 translate-y-1"
                     x-transition:enter-end="opacity-100 translate-y-0">
                    @include('reports.forms.lab.quality-control')
                </div>

                {{-- Section 4: Inventory & Supplies --}}
                <div x-show="activeSection === 'inventory'"
                     x-cloak
                     x-transition:enter="transition ease-out duration-150"
                     x-transition:enter-start="opacity-0 translate-y-1"
                     x-transition:enter-end="opacity-100 translate-y-0">
                    @include('reports.forms.lab.inventory')
                </div>
            </div>

            {{-- Signature Verification Footer (Mode A) --}}
            <div x-show="viewMode === 'paper'"
                 class="px-6 py-4 bg-[var(--hc-surface-alt)] border-t border-[var(--hc-border)] flex flex-col sm:flex-row items-center justify-between text-xs text-[var(--hc-text-muted)] gap-3">
                <div class="flex items-center gap-2">
                    <i data-lucide="shield-check" class="w-4 h-4 text-[var(--hc-success)]"></i>
                    <span>Official Kaafi Hospital Clinical Laboratory Audit Sheet &bull; All entries certified by Duty Technologist</span>
                </div>
                <div class="font-mono text-[11px] font-bold text-[var(--hc-text)]">
                    Audit Status: <span class="text-[var(--hc-brand)] uppercase">{{ strtoupper($report->status ?? 'Draft Pending Review') }}</span>
                </div>
            </div>
        </div>
    </div>

    {{-- ═══════════════════════════════════════════════════════════
         A4 CLINICAL REPORT PREVIEW & VERIFICATION APPROVAL MODAL
         ═══════════════════════════════════════════════════════════ --}}
    <div x-show="openA4Preview" x-cloak
         class="fixed inset-0 bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-2 sm:p-4 z-50 text-left"
         x-transition:enter="transition ease-out duration-150"
         x-transition:enter-start="opacity-0 scale-95"
         x-transition:enter-end="opacity-100 scale-100">
        <div @click.away="openA4Preview = false"
             class="bg-[var(--hc-surface)] rounded-xl max-w-5xl w-full border border-[var(--hc-border)] shadow-2xl flex flex-col max-h-[92vh]">

            <!-- Modal Header -->
            <div class="px-6 py-4 bg-[var(--hc-surface)] border-b border-[var(--hc-border)] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shrink-0">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-md bg-[var(--hc-purple)] text-white flex items-center justify-center font-bold shrink-0">
                        <i data-lucide="file-check-2" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="hc-badge hc-badge-purple font-mono">FORM: ANL-LAB-04</span>
                            <span class="text-xs text-[var(--hc-text-muted)] font-mono">&bull; Date: <strong class="text-[var(--hc-text)]" x-text="reportDate"></strong></span>
                            <span class="text-xs text-[var(--hc-text-muted)] font-mono">&bull; Shift: <strong class="text-[var(--hc-text)]" x-text="shift"></strong></span>
                        </div>
                        <h2 class="text-base font-bold text-[var(--hc-text)] mt-0.5">
                            Laboratory Clinical Audit Verification &amp; Final Approval
                        </h2>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button type="button" @click="openA4Preview = false" class="btn btn-secondary btn-sm">
                        <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>
                        <span>Back to Edit</span>
                    </button>
                    <button type="button" @click="submitAndApprove()" :disabled="alreadySubmitted" data-submitted-frozen="1"
                            class="btn btn-primary btn-sm font-bold"
                            :class="alreadySubmitted ? 'opacity-50 cursor-not-allowed' : ''">
                        <i :data-lucide="alreadySubmitted ? 'lock' : 'check-circle'" class="w-4 h-4"></i>
                        <span x-text="alreadySubmitted ? 'Already Submitted (Frozen)' : 'Approve & Submit Official Report'">Approve &amp; Submit Official Report</span>
                    </button>
                    <button type="button" @click="openA4Preview = false" class="btn btn-ghost btn-sm text-[var(--hc-text-muted)]">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>
            </div>

            <!-- Modal Body: Real-time A4 Paper Document Preview -->
            <div class="p-4 sm:p-6 overflow-y-auto bg-[var(--hc-surface-alt)] flex-1">
                <template x-if="isOutsideWalkinConflict">
                    <div class="max-w-4xl mx-auto mb-4 p-3.5 rounded-xl border border-amber-400 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-700 text-xs text-amber-900 dark:text-amber-200 flex flex-wrap items-center justify-between gap-2 font-semibold">
                        <span class="flex items-center gap-2">
                            <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 shrink-0"></i>
                            <span x-text="'Conflict Warning: Reception registered ' + receptionOutsideLab + ' Outside Lab patient(s), while Laboratory has ' + walkinPts + ' entered (variance: ' + outsideWalkinVariance + '). Submitting with mismatched numbers will alert Reception, Admin & Analytics Officer.'"></span>
                        </span>
                        <button type="button" @click="syncWalkinFromReception(true)" class="px-2.5 py-1 rounded-lg bg-amber-600 text-white text-[11px] font-bold hover:bg-amber-700 cursor-pointer shrink-0"
                                x-text="'Match Reception (' + receptionOutsideLab + ')'"></button>
                    </div>
                </template>
                <div class="paper-container mb-4">
                    <div class="paper-sheet shadow-md">
                        
                        {{-- Hospital Header --}}
                        <div class="paper-header">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded bg-[var(--color-primary)] text-white flex items-center justify-center font-bold text-base">
                                        {{ substr($hospital->hospital_name ?? 'K', 0, 1) }}
                                    </div>
                                    <div>
                                        <h1 class="text-lg font-black uppercase tracking-wider text-[var(--hc-text)]">
                                            {{ $hospital->hospital_name ?? 'KAAFI HOSPITAL' }}
                                        </h1>
                                        <p class="text-xs font-semibold text-[var(--hc-text-muted)]">
                                            DEPARTMENT OF CLINICAL LABORATORY &amp; DIAGNOSTIC PATHOLOGY
                                        </p>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="inline-block px-2.5 py-1 bg-[var(--hc-text)] text-[var(--hc-surface)] font-mono font-bold text-xs rounded">
                                        FORM ID: ANL-LAB-04
                                    </div>
                                    <div class="text-[10px] text-[var(--hc-text-muted)] font-mono mt-1">ISO 15189:2022 &bull; CLINICAL AUDIT READY</div>
                                </div>
                            </div>

                            <div class="paper-metadata-bar">
                                <div><span class="font-bold text-[var(--hc-text)]">REPORT DATE:</span> <span class="font-mono text-xs font-bold" x-text="reportDate"></span></div>
                                <div><span class="font-bold text-[var(--hc-text)]">DUTY PERIOD:</span> <span class="font-semibold text-xs" x-text="shift"></span></div>
                                <div><span class="font-bold text-[var(--hc-text)]">LAB TECHNOLOGIST:</span> <span class="font-semibold text-xs" x-text="labLead"></span></div>
                            </div>
                        </div>

                        <!-- Section A Preview Summary -->
                        <div class="p-4 border-b border-[var(--hc-border)] space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-xs uppercase tracking-wider text-[var(--hc-text)]">SECTION A: PATIENT &amp; DIAGNOSTIC VOLUME BY SOURCE</span>
                                <span class="font-mono text-xs font-bold text-[var(--color-primary)]" x-text="'Total: ' + totalLabPatients + ' Patients · ' + totalLabTests + ' Tests (' + testsPerPatientRatio + 'x/pt)'"></span>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-5 gap-2 text-xs">
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[9px] uppercase text-[var(--hc-text-muted)] block">OPD Clinic</span>
                                    <span class="font-bold text-sm font-mono text-[var(--hc-text)]" x-text="opdTests + ' tests'"></span>
                                    <span class="text-[10px] text-[var(--hc-text-muted)] block" x-text="opdPts + ' pts'"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[9px] uppercase text-[var(--hc-text-muted)] block">E.R STAT</span>
                                    <span class="font-bold text-sm font-mono text-[var(--hc-danger)]" x-text="erTests + ' tests'"></span>
                                    <span class="text-[10px] text-[var(--hc-text-muted)] block" x-text="erPts + ' pts'"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[9px] uppercase text-[var(--hc-text-muted)] block">IPD Wards</span>
                                    <span class="font-bold text-sm font-mono text-[var(--hc-text)]" x-text="ipdTests + ' tests'"></span>
                                    <span class="text-[10px] text-[var(--hc-text-muted)] block" x-text="ipdPts + ' pts'"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[9px] uppercase text-[var(--hc-text-muted)] block">Outside / B2B</span>
                                    <span class="font-bold text-sm font-mono text-[var(--hc-text)]" x-text="outsideTests + ' tests'"></span>
                                    <span class="text-[10px] text-[var(--hc-text-muted)] block" x-text="totalOutsidePts + ' pts (' + walkinPts + 'w/' + partnerPts + 'b)'"></span>
                                </div>
                                <div class="p-2 rounded bg-purple-500/10 border border-purple-500/30 text-center">
                                    <span class="text-[9px] uppercase text-purple-600 dark:text-purple-300 block">Grand Total</span>
                                    <span class="font-bold text-sm font-mono text-purple-600 dark:text-purple-300" x-text="totalLabTests + ' tests'"></span>
                                    <span class="text-[10px] text-purple-600 dark:text-purple-400 block" x-text="totalLabPatients + ' patients'"></span>
                                </div>
                            </div>

                            <div class="flex items-center justify-between pt-2 border-t border-[var(--hc-border)]">
                                <span class="font-bold text-xs uppercase tracking-wider text-[var(--hc-text)]">MODULE 1: 13 CLINICAL BENCH TALLIES</span>
                                <span class="font-mono text-xs font-bold text-[var(--color-primary)]" x-text="'Sum: ' + Number(totalBenchTests).toLocaleString() + ' Bench Tests · Active Ordered: ' + activeOrderedTests.length"></span>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-2 text-xs font-mono">
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[9px] uppercase text-[var(--hc-text-muted)] block truncate">1. Hematology</span>
                                    <span class="font-bold text-xs text-[var(--hc-text)]" x-text="benchHematology"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[9px] uppercase text-[var(--hc-text-muted)] block truncate">2. Biochemistry</span>
                                    <span class="font-bold text-xs text-[var(--hc-text)]" x-text="benchBiochemistry"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[9px] uppercase text-[var(--hc-text-muted)] block truncate">3. Serology</span>
                                    <span class="font-bold text-xs text-[var(--hc-text)]" x-text="benchSerology"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[9px] uppercase text-[var(--hc-text-muted)] block truncate">4. Hormones</span>
                                    <span class="font-bold text-xs text-[var(--hc-text)]" x-text="benchHormones"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[9px] uppercase text-[var(--hc-text-muted)] block truncate">5. Urine</span>
                                    <span class="font-bold text-xs text-[var(--hc-text)]" x-text="benchUrine"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[9px] uppercase text-[var(--hc-text-muted)] block truncate">6. Stool</span>
                                    <span class="font-bold text-xs text-[var(--hc-text)]" x-text="benchStool"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[9px] uppercase text-[var(--hc-text-muted)] block truncate">7. Quantitative</span>
                                    <span class="font-bold text-xs text-[var(--hc-text)]" x-text="benchQuantitative"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[9px] uppercase text-[var(--hc-text-muted)] block truncate">8. Coagulation</span>
                                    <span class="font-bold text-xs text-[var(--hc-text)]" x-text="benchCoagulation"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[9px] uppercase text-[var(--hc-text-muted)] block truncate">9. Microbiology</span>
                                    <span class="font-bold text-xs text-[var(--hc-text)]" x-text="benchMicrobiology"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[9px] uppercase text-[var(--hc-text-muted)] block truncate">10. Blood Bank</span>
                                    <span class="font-bold text-xs text-[var(--hc-text)]" x-text="benchBloodBank"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[9px] uppercase text-[var(--hc-text-muted)] block truncate">11. Semen</span>
                                    <span class="font-bold text-xs text-[var(--hc-text)]" x-text="benchSemen"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[9px] uppercase text-[var(--hc-text-muted)] block truncate">12. TB</span>
                                    <span class="font-bold text-xs text-[var(--hc-text)]" x-text="benchTb"></span>
                                </div>
                                <div class="p-2 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-center">
                                    <span class="text-[9px] uppercase text-[var(--hc-text-muted)] block truncate">13. Body Fluids</span>
                                    <span class="font-bold text-xs text-[var(--hc-text)]" x-text="benchBodyFluids"></span>
                                </div>
                                <div class="p-2 rounded bg-purple-500/10 border border-purple-500/30 text-center">
                                    <span class="text-[9px] uppercase text-purple-300 block truncate">Total Bench</span>
                                    <span class="font-bold text-xs text-purple-400" x-text="Number(totalBenchTests).toLocaleString()"></span>
                                </div>
                            </div>
                        </div>

                        <!-- Modules 2, 3, 4 Preview Grid -->
                        <div class="grid grid-cols-1 md:grid-cols-3 divide-y md:divide-y-0 md:divide-x border-b border-[var(--hc-border)]">
                            <!-- Operations & Incomplete -->
                            <div class="p-4 space-y-2 text-xs">
                                <span class="font-bold uppercase tracking-wider text-[var(--hc-text)]">MODULE 2: OPERATIONS</span>
                                <div class="space-y-1">
                                    <div class="flex items-center justify-between py-1 border-b border-[var(--hc-border)]">
                                        <span>Incomplete Tests:</span>
                                        <span class="font-bold font-mono text-[var(--hc-warning)]" x-text="incompleteTests.length"></span>
                                    </div>
                                    <div class="flex items-center justify-between py-1 border-b border-[var(--hc-border)]">
                                        <span>TAT Delays:</span>
                                        <span class="font-bold font-mono text-[var(--hc-danger)]" x-text="delayedTat"></span>
                                    </div>
                                    <div class="flex items-center justify-between py-1">
                                        <span>Critical Values:</span>
                                        <span class="font-bold font-mono text-[var(--color-primary)]" x-text="criticalValues"></span>
                                    </div>
                                </div>
                            </div>

                            <!-- B2B Partners & NIL Reagents -->
                            <div class="p-4 space-y-2 text-xs">
                                <span class="font-bold uppercase tracking-wider text-[var(--hc-text)]">MODULE 3: REFERRAL &amp; NIL REAGENTS</span>
                                <div class="space-y-1">
                                    <div class="flex items-center justify-between py-1 border-b border-[var(--hc-border)]">
                                        <span>B2B Partner Clinics:</span>
                                        <span class="font-bold font-mono text-[var(--color-primary)]" x-text="partners.length + ' partners'"></span>
                                    </div>
                                    <div class="flex items-center justify-between py-1 border-b border-[var(--hc-border)]">
                                        <span>NIL Reagents:</span>
                                        <span class="font-bold font-mono text-[var(--hc-danger)]" x-text="nilItems.length + ' items'"></span>
                                    </div>
                                    <div class="flex items-center justify-between py-1">
                                        <span>Sample Rejections:</span>
                                        <span class="font-bold font-mono text-[var(--hc-warning)]" x-text="sampleRejections"></span>
                                    </div>
                                </div>
                            </div>

                            <!-- Inventory Intake -->
                            <div class="p-4 space-y-2 text-xs">
                                <span class="font-bold uppercase tracking-wider text-[var(--hc-text)]">MODULE 4: INVENTORY INTAKE (SECTION G)</span>
                                <div class="space-y-1">
                                    <div class="flex items-center justify-between py-1 border-b border-[var(--hc-border)]">
                                        <span>Received Shipments:</span>
                                        <span class="font-bold font-mono text-[var(--color-primary)]" x-text="receivedSupplies.length + ' items'"></span>
                                    </div>
                                    <div class="flex items-center justify-between py-1 border-b border-[var(--hc-border)]">
                                        <span>Stockout Reagents:</span>
                                        <span class="font-bold font-mono text-[var(--hc-danger)]" x-text="nilItems.length + ' items'"></span>
                                    </div>
                                    <div class="flex items-center justify-between py-1">
                                        <span>Handover Status:</span>
                                        <span class="font-bold uppercase font-mono text-[10px] text-[var(--hc-success)]" x-text="operationalUrgency"></span>
                                    </div>
                                </div>
                                <template x-if="receivedSupplies.length > 0">
                                    <div class="mt-2 pt-2 border-t border-[var(--hc-border)] space-y-1 max-h-36 overflow-y-auto">
                                        <template x-for="(item, rIdx) in receivedSupplies" :key="'prev-inv-'+rIdx">
                                            <div class="flex items-center justify-between gap-2 text-[11px] bg-[var(--hc-surface-alt)] px-2 py-1 rounded">
                                                <div class="truncate">
                                                    <span class="font-bold text-[var(--hc-text)]" x-text="item.item_name"></span>
                                                    <span class="text-[var(--hc-text-muted)]" x-show="item.brand" x-text="' (' + item.brand + ')'"></span>
                                                </div>
                                                <div class="shrink-0 font-mono text-[10px] font-bold text-[var(--color-primary)]"
                                                     x-text="item.quantity + ' ' + item.unit + (item.lot_number ? ' · ' + item.lot_number : '')"></div>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- Certification Footer -->
                        <div class="p-4 bg-[var(--hc-surface-alt)] flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-[var(--hc-text-muted)]">
                            <div class="flex items-center gap-2">
                                <i data-lucide="shield-check" class="w-4 h-4 text-[var(--hc-success)]"></i>
                                <span>Certified Clinical Laboratory Audit Document &bull; Verified by Duty Technologist</span>
                            </div>
                            <span class="font-mono text-[11px] font-bold text-[var(--color-primary)]">Ready for Official Audit Submission</span>
                        </div>

                    </div>
                </div>
            </div>

            <!-- Sticky Modal Footer -->
            <div class="px-6 py-3.5 bg-[var(--hc-surface)] border-t border-[var(--hc-border)] flex flex-col sm:flex-row items-center justify-between gap-3 shrink-0 text-xs">
                <div class="flex items-center gap-2 text-[var(--hc-text-muted)]">
                    <i data-lucide="shield-check" class="w-4 h-4 text-[var(--hc-success)]"></i>
                    <span>All changes are automatically saved. Submitting finalizes this report for clinical audit.</span>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" @click="openA4Preview = false" class="btn btn-secondary">
                        <i data-lucide="edit-2" class="w-3.5 h-3.5"></i>
                        <span>Edit Form</span>
                    </button>
                    <button type="button" @click="saveDraft()" class="btn btn-secondary">
                        <i data-lucide="save" class="w-3.5 h-3.5"></i>
                        <span>Save as Draft</span>
                    </button>
                    <button type="button" @click="submitAndApprove()" :disabled="alreadySubmitted" data-submitted-frozen="1"
                            class="btn btn-primary font-bold"
                            :class="alreadySubmitted ? 'opacity-50 cursor-not-allowed' : ''">
                        <i :data-lucide="alreadySubmitted ? 'lock' : 'send'" class="w-4 h-4"></i>
                        <span x-text="alreadySubmitted ? 'Already Submitted (Frozen)' : 'Approve & Submit Official Report'">Approve &amp; Submit Official Report</span>
                    </button>
                </div>
            </div>

        </div>
    </div>

    {{-- ═══════════════════════════════════════════════════════════
         MINIMALIST SUPPLY INTAKE COMPOSER MODAL (SECTION G)
         ═══════════════════════════════════════════════════════════ --}}
    <div x-show="invComposerOpen" x-cloak
         @keydown.escape.window="if (invComposerOpen && !invItemDropdownOpen && !invBrandDropdownOpen && !invSupplierDropdownOpen) { closeSupplyComposer(); }"
         class="fixed inset-0 bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-3 sm:p-5 z-50 text-left"
         x-transition:enter="transition ease-out duration-150"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100">

        <div @click.outside="closeSupplyComposer()"
             class="w-full max-w-lg rounded-2xl border border-[var(--hc-border)] bg-[var(--hc-surface)] shadow-2xl overflow-hidden flex flex-col max-h-[90vh]"
             x-transition:enter="transition ease-out duration-150"
             x-transition:enter-start="opacity-0 scale-95 translate-y-2"
             x-transition:enter-end="opacity-100 scale-100 translate-y-0">

            {{-- Clean Modal Header --}}
            <div class="px-5 py-4 border-b border-[var(--hc-border)] bg-[var(--hc-surface-alt)] flex items-center justify-between gap-3 shrink-0">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0"
                         :class="invEditingIndex !== null ? 'bg-amber-500/15 text-amber-600' : 'bg-[var(--color-primary)] text-white'">
                        <i data-lucide="package-plus" class="w-4.5 h-4.5"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-[var(--hc-text)]"
                            x-text="invEditingIndex !== null ? ('Edit Supply Item #' + (invEditingIndex + 1)) : 'Log Received Supply'"></h3>
                        <p class="text-[11px] text-[var(--hc-text-muted)]"
                           x-text="invCatalog.length + ' reagents & consumables · Auto-categorized'"></p>
                    </div>
                </div>
                <button type="button"
                        @click="closeSupplyComposer()"
                        class="w-8 h-8 rounded-lg flex items-center justify-center text-[var(--hc-text-muted)] hover:bg-[var(--hc-border)]/40 hover:text-[var(--hc-text)] transition cursor-pointer"
                        title="Close">
                    &times;
                </button>
            </div>

            {{-- Organized Vertical Form Body --}}
            <div class="p-5 overflow-y-auto space-y-4 text-xs">

                {{-- Auto-fill / Validation feedback --}}
                <template x-if="invAutofillNotice">
                    <div class="px-3 py-2 rounded-lg bg-emerald-500/10 border border-emerald-500/25 text-emerald-700 dark:text-emerald-300 flex items-center justify-between gap-2 text-[11px]">
                        <span class="flex items-center gap-1.5 font-medium">
                            <i data-lucide="sparkles" class="w-3.5 h-3.5 shrink-0"></i>
                            <span x-text="invAutofillNotice"></span>
                        </span>
                        <button type="button" @click="invAutofillNotice = ''" class="font-bold opacity-70 hover:opacity-100">&times;</button>
                    </div>
                </template>

                <template x-if="invValidationError">
                    <div class="px-3 py-2 rounded-lg bg-rose-500/10 border border-rose-500/30 text-rose-600 dark:text-rose-400 flex items-center gap-1.5 text-[11px] font-semibold">
                        <i data-lucide="alert-circle" class="w-3.5 h-3.5 shrink-0"></i>
                        <span x-text="invValidationError"></span>
                    </div>
                </template>

                {{-- 1. Reagent / Kit / Consumable Smart Dropdown --}}
                <div class="relative" @click.outside="invItemDropdownOpen = false">
                    <label class="hc-label flex items-center justify-between">
                        <span>Reagent, Kit or Consumable *</span>
                        <span class="text-[10px] font-normal text-[var(--hc-text-muted)]">Smart search (e.g. cbc, tsh, edta)</span>
                    </label>
                    <button type="button"
                            @click="invItemDropdownOpen = !invItemDropdownOpen; if (invItemDropdownOpen) { $nextTick(() => $refs.composerItemSearch?.focus()); }"
                            class="hc-input w-full text-left flex items-center justify-between gap-2 text-xs font-semibold cursor-pointer py-2.5">
                        <span class="truncate"
                              :class="invDraft.item_name ? 'text-[var(--hc-text)]' : 'text-[var(--hc-text-muted)] font-normal'"
                              x-text="invDraft.item_name || 'Search 135-test catalog or type custom item...'"></span>
                        <i data-lucide="search" class="w-3.5 h-3.5 text-[var(--hc-text-muted)] shrink-0"></i>
                    </button>

                    <div x-show="invItemDropdownOpen" x-cloak
                         class="absolute left-0 right-0 mt-1.5 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface)] shadow-2xl z-50 overflow-hidden">
                        <div class="p-2 border-b border-[var(--hc-border)] bg-[var(--hc-surface-alt)]">
                            <div class="flex items-center gap-2 px-2.5 py-1.5 rounded-lg border border-[var(--hc-border)] bg-[var(--hc-surface)]">
                                <i data-lucide="search" class="w-3.5 h-3.5 text-[var(--hc-text-muted)] shrink-0"></i>
                                <input type="text"
                                       x-ref="composerItemSearch"
                                       x-model="invItemQuery"
                                       @keydown.enter.prevent="
                                           const matches = filteredLabCatalogItems();
                                           if (matches.length > 0) { onLabItemSelected(matches[0].item_name, false); }
                                           else if (invItemQuery.trim()) { onLabItemSelected(invItemQuery, true); }
                                       "
                                       @keydown.escape.stop="invItemDropdownOpen = false"
                                       class="w-full bg-transparent text-xs text-[var(--hc-text)] outline-none"
                                       placeholder="Type test name, reagent or acronym...">
                                <button type="button" x-show="invItemQuery" @click="invItemQuery = ''" class="text-xs text-[var(--hc-text-muted)] hover:text-[var(--hc-text)]">&times;</button>
                            </div>
                        </div>

                        <div class="max-h-60 overflow-y-auto divide-y divide-[var(--hc-border)]/50">
                            <template x-for="entry in filteredLabCatalogItems()" :key="'modal-item-'+entry.item_name">
                                <button type="button"
                                        @click="onLabItemSelected(entry.item_name, false)"
                                        class="w-full text-left px-3 py-2 hover:bg-[var(--color-primary)]/10 transition flex items-start justify-between gap-2 cursor-pointer">
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold text-[var(--hc-text)] truncate" x-text="entry.item_name"></div>
                                        <div class="text-[10px] text-[var(--hc-text-muted)] truncate mt-0.5">
                                            <span class="font-semibold" x-text="entry.default_brand"></span>
                                            <span x-show="entry.related_tests && entry.related_tests.length"> &bull; <span x-text="Array.isArray(entry.related_tests) ? entry.related_tests.slice(0, 3).join(', ') : entry.related_tests"></span></span>
                                        </div>
                                    </div>
                                    <div class="flex flex-col items-end gap-0.5 shrink-0">
                                        <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] text-[var(--hc-text-muted)]"
                                              x-text="entry.category"></span>
                                        <span x-show="invLastByItem && invLastByItem[entry.item_name.toLowerCase()]"
                                              class="text-[9px] font-bold text-emerald-600 dark:text-emerald-400">
                                            Auto-fill ready
                                        </span>
                                    </div>
                                </button>
                            </template>

                            <template x-if="invItemQuery.trim() && !invCatalog.some(c => c.item_name.toLowerCase() === invItemQuery.trim().toLowerCase())">
                                <button type="button"
                                        @click="onLabItemSelected(invItemQuery, true)"
                                        class="w-full text-left px-3 py-2.5 bg-[var(--color-primary)]/5 hover:bg-[var(--color-primary)]/15 text-xs font-bold text-[var(--color-primary)] flex items-center gap-2 cursor-pointer">
                                    <i data-lucide="plus-circle" class="w-4 h-4 shrink-0"></i>
                                    <span>Save &amp; Use Custom: "<span x-text="capitalizeFirstLetter(invItemQuery)"></span>"</span>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                {{-- 2. Category (Auto) --}}
                <div>
                    <label class="hc-label flex items-center justify-between">
                        <span>Category</span>
                        <span class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400">Auto-categorized</span>
                    </label>
                    <select x-model="invDraft.category" class="hc-input hc-select text-xs font-semibold">
                        <template x-for="cat in invCategories" :key="'mcat-'+cat">
                            <option :value="cat" x-text="cat"></option>
                        </template>
                    </select>
                </div>

                {{-- 3. Brand / Maker Smart Picker --}}
                <div class="relative" @click.outside="invBrandDropdownOpen = false">
                    <label class="hc-label flex items-center justify-between">
                        <span>Brand / Maker</span>
                        <span class="text-[10px] font-normal text-[var(--hc-text-muted)]">Auto-filled from history</span>
                    </label>
                    <button type="button"
                            @click="invBrandDropdownOpen = !invBrandDropdownOpen; if (invBrandDropdownOpen) { $nextTick(() => $refs.composerBrandSearch?.focus()); }"
                            class="hc-input w-full text-left flex items-center justify-between gap-2 text-xs font-semibold cursor-pointer">
                        <span class="truncate"
                              :class="invDraft.brand ? 'text-[var(--hc-text)]' : 'text-[var(--hc-text-muted)] font-normal'"
                              x-text="invDraft.brand || 'Select brand (Mindray, Getein, Finecare...)'"></span>
                        <i data-lucide="chevron-down" class="w-3.5 h-3.5 text-[var(--hc-text-muted)] shrink-0"></i>
                    </button>

                    <div x-show="invBrandDropdownOpen" x-cloak
                         class="absolute left-0 right-0 mt-1 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface)] shadow-2xl z-50 overflow-hidden">
                        <div class="p-2 border-b border-[var(--hc-border)] bg-[var(--hc-surface-alt)]">
                            <input type="text"
                                   x-ref="composerBrandSearch"
                                   x-model="invBrandQuery"
                                   @keydown.enter.prevent="
                                       const matches = filteredLabBrands();
                                       if (matches.length > 0) { selectLabBrand(matches[0], false); }
                                       else if (invBrandQuery.trim()) { selectLabBrand(invBrandQuery, true); }
                                   "
                                   @keydown.escape.stop="invBrandDropdownOpen = false"
                                   class="hc-input text-xs py-1.5"
                                   placeholder="Search or add brand...">
                        </div>
                        <div class="max-h-48 overflow-y-auto divide-y divide-[var(--hc-border)]/40">
                            <template x-for="b in filteredLabBrands()" :key="'mbrand-'+b">
                                <button type="button"
                                        @click="selectLabBrand(b, false)"
                                        class="w-full text-left px-3 py-1.5 text-xs font-medium hover:bg-[var(--color-primary)]/10 flex items-center justify-between cursor-pointer"
                                        :class="invDraft.brand.toLowerCase() === b.toLowerCase() ? 'bg-[var(--color-primary)]/10 text-[var(--color-primary)] font-bold' : 'text-[var(--hc-text)]'">
                                    <span x-text="b"></span>
                                    <span x-show="invDraft.brand.toLowerCase() === b.toLowerCase()" class="text-[10px]">Selected</span>
                                </button>
                            </template>
                            <template x-if="invBrandQuery.trim() && !invBrands.some(b => b.toLowerCase() === invBrandQuery.trim().toLowerCase())">
                                <button type="button"
                                        @click="selectLabBrand(invBrandQuery, true)"
                                        class="w-full text-left px-3 py-2 text-xs font-bold text-[var(--color-primary)] bg-[var(--color-primary)]/5 hover:bg-[var(--color-primary)]/15 flex items-center gap-1.5 cursor-pointer">
                                    <i data-lucide="plus-circle" class="w-3.5 h-3.5"></i>
                                    <span>Save Brand: "<span x-text="capitalizeFirstLetter(invBrandQuery)"></span>"</span>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                {{-- 4. Lot / Batch #, Expiry Date, Quantity & Unit --}}
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="hc-label text-[var(--color-primary)]">Lot / Batch #</label>
                        <input type="text"
                               x-ref="composerLotInput"
                               x-model="invDraft.lot_number"
                               @input="invDraft.lot_number = $event.target.value.toUpperCase()"
                               class="hc-input font-mono text-xs font-bold uppercase border-[var(--color-primary)]/40"
                               placeholder="LOT-2026-01">
                    </div>
                    <div>
                        <label class="hc-label text-[var(--color-primary)]">Expiry Date</label>
                        <input type="date"
                               x-model="invDraft.expiry_date"
                               class="hc-input font-mono text-xs font-semibold border-[var(--color-primary)]/40">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="hc-label">Quantity</label>
                        <input type="number" min="1" x-model.number="invDraft.quantity" class="hc-input text-center font-bold text-xs" placeholder="1">
                    </div>
                    <div>
                        <label class="hc-label">Unit</label>
                        <select x-model="invDraft.unit" class="hc-input hc-select text-xs">
                            <template x-for="u in unitOptions" :key="'munit-'+u">
                                <option :value="u" x-text="u"></option>
                            </template>
                        </select>
                    </div>
                </div>

                {{-- 5. Supplier / Vendor Company --}}
                <div class="relative" @click.outside="invSupplierDropdownOpen = false">
                    <label class="hc-label">Supplier / Vendor Company</label>
                    <button type="button"
                            @click="invSupplierDropdownOpen = !invSupplierDropdownOpen; if (invSupplierDropdownOpen) { $nextTick(() => $refs.composerSupplierSearch?.focus()); }"
                            class="hc-input w-full text-left flex items-center justify-between gap-2 text-xs font-semibold cursor-pointer">
                        <span class="truncate"
                              :class="invDraft.supplier_name ? 'text-[var(--hc-text)]' : 'text-[var(--hc-text-muted)] font-normal'"
                              x-text="invDraft.supplier_name || 'Select supplier company...'"></span>
                        <i data-lucide="chevron-down" class="w-3.5 h-3.5 text-[var(--hc-text-muted)] shrink-0"></i>
                    </button>

                    <div x-show="invSupplierDropdownOpen" x-cloak
                         class="absolute left-0 right-0 mt-1 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface)] shadow-2xl z-50 overflow-hidden">
                        <div class="p-2 border-b border-[var(--hc-border)] bg-[var(--hc-surface-alt)]">
                            <input type="text"
                                   x-ref="composerSupplierSearch"
                                   x-model="invSupplierQuery"
                                   @keydown.enter.prevent="
                                       const matches = filteredLabSuppliers();
                                       if (matches.length > 0) { selectLabSupplier(matches[0], false); }
                                       else if (invSupplierQuery.trim()) { selectLabSupplier(invSupplierQuery, true); }
                                   "
                                   @keydown.escape.stop="invSupplierDropdownOpen = false"
                                   class="hc-input text-xs py-1.5"
                                   placeholder="Search or add supplier...">
                        </div>
                        <div class="max-h-48 overflow-y-auto divide-y divide-[var(--hc-border)]/40">
                            <template x-for="sup in filteredLabSuppliers()" :key="'msup-'+sup">
                                <button type="button"
                                        @click="selectLabSupplier(sup, false)"
                                        class="w-full text-left px-3 py-1.5 text-xs font-medium hover:bg-[var(--color-primary)]/10 flex items-center justify-between gap-2 cursor-pointer"
                                        :class="invDraft.supplier_name.toLowerCase() === sup.toLowerCase() ? 'bg-[var(--color-primary)]/10 text-[var(--color-primary)] font-bold' : 'text-[var(--hc-text)]'">
                                    <span class="truncate" x-text="sup"></span>
                                    <span x-show="invSupplierLastRep && invSupplierLastRep[sup.toLowerCase()]"
                                          class="text-[10px] text-[var(--hc-text-muted)] shrink-0"
                                          x-text="invSupplierLastRep[sup.toLowerCase()]"></span>
                                </button>
                            </template>
                            <template x-if="invSupplierQuery.trim() && !invSuppliers.some(s => s.toLowerCase() === invSupplierQuery.trim().toLowerCase())">
                                <button type="button"
                                        @click="selectLabSupplier(invSupplierQuery, true)"
                                        class="w-full text-left px-3 py-2 text-xs font-bold text-[var(--color-primary)] bg-[var(--color-primary)]/5 hover:bg-[var(--color-primary)]/15 flex items-center gap-1.5 cursor-pointer">
                                    <i data-lucide="plus-circle" class="w-3.5 h-3.5"></i>
                                    <span>Save Supplier: "<span x-text="capitalizeFirstLetter(invSupplierQuery)"></span>"</span>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                {{-- 6. Supplier Representative & Invoice / PO # (Vertical Stack, Autosave + Auto-Cap) --}}
                <div class="relative" @click.outside="invRepDropdownOpen = false">
                    <label class="hc-label flex items-center justify-between">
                        <span>Supplier Representative</span>
                        <span class="text-[10px] text-emerald-600 font-semibold">AutoCap &bull; Saved</span>
                    </label>
                    <input type="text"
                           x-model="invDraft.supplier_representative"
                           @focus="invRepDropdownOpen = true"
                           @input="onRepInput()"
                           @blur="onRepBlur()"
                           class="hc-input text-xs font-medium"
                           placeholder="e.g. Hassan Warsame">

                    <div x-show="invRepDropdownOpen && filteredRecentReps().length > 0" x-cloak
                         class="absolute left-0 right-0 mt-1 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface)] shadow-xl z-50 max-h-36 overflow-y-auto divide-y divide-[var(--hc-border)]/40">
                        <template x-for="rep in filteredRecentReps()" :key="'mrep-'+rep">
                            <button type="button"
                                    @mousedown.prevent="invDraft.supplier_representative = rep; invRepDropdownOpen = false"
                                    class="w-full text-left px-3 py-1.5 text-xs hover:bg-[var(--color-primary)]/10 text-[var(--hc-text)] cursor-pointer"
                                    x-text="rep"></button>
                        </template>
                    </div>
                </div>

                <div class="relative" @click.outside="invInvoiceDropdownOpen = false">
                    <label class="hc-label flex items-center justify-between">
                        <span>Invoice / PO / Delivery Note #</span>
                        <span class="text-[10px] text-emerald-600 font-semibold">CAPS &bull; Saved</span>
                    </label>
                    <input type="text"
                           x-model="invDraft.invoice_po_ref"
                           @focus="invInvoiceDropdownOpen = true"
                           @input="onInvoiceInput()"
                           @blur="onInvoiceBlur()"
                           class="hc-input font-mono text-xs font-semibold uppercase"
                           placeholder="PO-2026-001">

                    <div x-show="invInvoiceDropdownOpen && filteredRecentInvoices().length > 0" x-cloak
                         class="absolute left-0 right-0 mt-1 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface)] shadow-xl z-50 max-h-36 overflow-y-auto divide-y divide-[var(--hc-border)]/40">
                        <template x-for="ref in filteredRecentInvoices()" :key="'minvref-'+ref">
                            <button type="button"
                                    @mousedown.prevent="invDraft.invoice_po_ref = ref; invInvoiceDropdownOpen = false"
                                    class="w-full text-left px-3 py-1.5 text-xs font-mono hover:bg-[var(--color-primary)]/10 text-[var(--hc-text)] cursor-pointer"
                                    x-text="ref"></button>
                        </template>
                    </div>
                </div>

                {{-- 7. Expandable Minimalist Section: Storage, QC Status & Batch Options --}}
                <div class="rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] overflow-hidden">
                    <button type="button"
                            @click="invAdvancedOpen = !invAdvancedOpen"
                            class="w-full px-3.5 py-2.5 flex items-center justify-between text-left hover:bg-[var(--hc-border)]/20 transition cursor-pointer">
                        <div class="min-w-0">
                            <div class="text-[11px] font-bold text-[var(--hc-text)]">Storage, QC Status &amp; Delivery Options</div>
                            <div class="text-[10px] text-[var(--hc-text-muted)] truncate"
                                 x-text="invDraft.storage_condition + ' · ' + invDraft.acceptance_status"></div>
                        </div>
                        <i data-lucide="chevron-down"
                           class="w-4 h-4 text-[var(--hc-text-muted)] shrink-0 transition-transform"
                           :class="invAdvancedOpen ? 'rotate-180' : ''"></i>
                    </button>

                    <div x-show="invAdvancedOpen" x-cloak class="px-3.5 pb-3.5 pt-2 border-t border-[var(--hc-border)] space-y-3 bg-[var(--hc-surface)]">
                        <div>
                            <label class="hc-label">Cold-Chain Storage</label>
                            <select x-model="invDraft.storage_condition" class="hc-input hc-select text-xs">
                                <template x-for="st in invStorageOptions" :key="'mst-'+st">
                                    <option :value="st" x-text="st"></option>
                                </template>
                            </select>
                        </div>

                        <div>
                            <label class="hc-label">Acceptance Status</label>
                            <select x-model="invDraft.acceptance_status" class="hc-input hc-select text-xs font-bold"
                                    :style="invDraft.acceptance_status === 'Accepted & Stocked' ? 'color: var(--hc-success);' : (invDraft.acceptance_status === 'Rejected & Returned' ? 'color: var(--hc-danger);' : 'color: var(--hc-warning);')">
                                <option value="Accepted & Stocked">Accepted &amp; Stocked</option>
                                <option value="Quarantined - Pending QC">Quarantined - Pending QC</option>
                                <option value="Rejected & Returned">Rejected &amp; Returned</option>
                            </select>
                        </div>

                        <label class="inline-flex items-center gap-2 text-[11px] font-semibold text-[var(--hc-text-muted)] cursor-pointer select-none pt-1">
                            <input type="checkbox" x-model="invDraft.keepSupplierForNext" class="rounded border-[var(--hc-border)] text-[var(--color-primary)]">
                            <span>Keep Supplier, Rep &amp; Invoice for next item</span>
                        </label>
                    </div>
                </div>

            </div>

            {{-- Clean Sticky Modal Footer --}}
            <div class="px-5 py-3.5 border-t border-[var(--hc-border)] bg-[var(--hc-surface-alt)] flex flex-wrap items-center justify-between gap-2 shrink-0">
                <button type="button" @click="closeSupplyComposer()" class="btn btn-secondary btn-sm">
                    Cancel
                </button>
                <div class="flex items-center gap-2">
                    <button type="button"
                            x-show="invEditingIndex === null"
                            @click="saveSupplyToList(true)"
                            class="btn btn-secondary btn-sm font-semibold">
                        + Save &amp; Add Another
                    </button>
                    <button type="button"
                            @click="saveSupplyToList(false)"
                            class="btn btn-primary btn-sm font-bold shadow-xs">
                        <i data-lucide="check" class="w-4 h-4"></i>
                        <span x-text="invEditingIndex !== null ? 'Update Item in List' : 'Save & Add to List'"></span>
                    </button>
                </div>
            </div>

        </div>
    </div>
</div>
@endsection
