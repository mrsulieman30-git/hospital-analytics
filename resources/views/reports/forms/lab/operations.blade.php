{{-- =========================================================================
     TAB 2: LAB OPERATIONS & SHIFT HANDOVER (TYPELESS & MINIMALIST)
     ========================================================================= --}}
@php
    $labAnalyzers = $departmentForm?->dropdown_options['analyzers'] ?? [
        'Mindray BA 88A',
        'Mindray BC5000 CBC Analyzer',
        '107 Microscope',
        'Getein 1160 Hormones Analyzer',
        'Finecare Plus Hormones Analyzer',
        'Serology Rotation Mixer',
        'Coagulometer',
        'Mindray BS-240',
        'Sysmex XP-300',
        'ISE Electrolyte Pro',
    ];
    $labDelayReasons = $departmentForm?->dropdown_options['delay_reasons'] ?? [
        'Reagent lot calibration in progress',
        'Hemolyzed sample requiring recollection',
        'Lipemic / clotted sample recollection',
        'Specimen dilution required due to high concentration',
        'Incubation in progress',
        'Routine maintenance / wash cycle in progress',
        'Confirmatory manual microscopy required',
        'Awaiting referral partner run',
        'Awaiting clinical doctor clarification',
    ];
    $labActions = [
        'Call ward nurse for specimen redraw',
        'Dilute 1:5 with saline and re-run on analyzer',
        'Read culture plate at next interval',
        'Dispatch specimen to referral partner lab',
        'Prioritize on immediate next batch run',
        'Doctor contacted for urgent clinical confirmation',
    ];
    $equipmentCommonIssues = [
        'Sample probe needle clot alarm',
        'Photometer absorption baseline drift',
        'Optical lamp intensity calibration error',
        'Reagent aspiration air bubble trapped',
        'Waste drain sensor blockage alert',
        'Power fluctuation / system cold reboot performed',
    ];
    $equipmentCommonActions = [
        'Probe de-proteinized with hypochlorite & back-flushed',
        'Cuvette wheel washed and photometer zeroed',
        'Reagent line primed & fluid tubing de-bubbled',
        'Electrode conditioned and 2-point calibration run',
        'Routine weekly decontamination completed',
    ];
@endphp

<div class="space-y-5">

    {{-- 1. TYPELESS SHIFT HANDOVER & OPERATIONAL NOTES --}}
    <div class="hc-card border border-[var(--hc-border)] space-y-5">

        {{-- Header + 1-Click Segmented Urgency Bar --}}
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 pb-3.5 border-b border-[var(--hc-border)]">
            <div class="flex items-start gap-2.5">
                <span class="hc-badge hc-badge-purple shrink-0 mt-0.5">SECTION E — LAB OPERATIONS</span>
                <div>
                    <h3 class="text-sm font-bold tracking-tight text-[var(--hc-text)]">
                        Shift Handover &amp; Technologist Operational Notes
                    </h3>
                    <p class="text-[11px] text-[var(--hc-text-muted)] mt-0.5">
                        1-tap shift handover — select relieving staff, operational tags &amp; supervisor sign-off without typing.
                    </p>
                </div>
            </div>

            {{-- 1-Click Urgency Segmented Toggle --}}
            <div class="inline-flex items-center p-1 rounded-xl bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] gap-1 self-start lg:self-auto">
                <button type="button"
                        @click="operationalUrgency = 'routine'; performAutosave()"
                        class="px-3 py-1.5 rounded-lg text-[11px] font-bold flex items-center gap-1.5 transition cursor-pointer"
                        :class="operationalUrgency === 'routine' ? 'bg-emerald-600 text-white shadow-xs' : 'text-[var(--hc-text-muted)] hover:text-[var(--hc-text)]'">
                    <span class="w-2 h-2 rounded-full" :class="operationalUrgency === 'routine' ? 'bg-white' : 'bg-emerald-500'"></span>
                    <span>Routine</span>
                </button>
                <button type="button"
                        @click="operationalUrgency = 'attention'; performAutosave()"
                        class="px-3 py-1.5 rounded-lg text-[11px] font-bold flex items-center gap-1.5 transition cursor-pointer"
                        :class="operationalUrgency === 'attention' ? 'bg-amber-500 text-white shadow-xs' : 'text-[var(--hc-text-muted)] hover:text-[var(--hc-text)]'">
                    <span class="w-2 h-2 rounded-full" :class="operationalUrgency === 'attention' ? 'bg-white' : 'bg-amber-500'"></span>
                    <span>Attention</span>
                </button>
                <button type="button"
                        @click="operationalUrgency = 'critical'; performAutosave()"
                        class="px-3 py-1.5 rounded-lg text-[11px] font-bold flex items-center gap-1.5 transition cursor-pointer"
                        :class="operationalUrgency === 'critical' ? 'bg-rose-600 text-white shadow-xs' : 'text-[var(--hc-text-muted)] hover:text-[var(--hc-text)]'">
                    <span class="w-2 h-2 rounded-full" :class="operationalUrgency === 'critical' ? 'bg-white' : 'bg-rose-500'"></span>
                    <span>Critical</span>
                </button>
            </div>
        </div>

        {{-- Step 1: Tap Incoming Relieving Technologist --}}
        <div class="space-y-2">
            <div class="flex items-center justify-between gap-2">
                <label class="hc-label mb-0 flex items-center gap-1.5">
                    <i data-lucide="user-check" class="w-3.5 h-3.5 text-[var(--color-primary)]"></i>
                    <span>Incoming Shift Technologist (Tap to assign)</span>
                </label>
                <span class="text-[11px] font-bold text-[var(--color-primary)]" x-text="incomingStaff || 'Not assigned yet'"></span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <template x-for="staff in opsStaffPool" :key="'staff-chip-'+staff">
                    <button type="button"
                            @click="selectIncomingStaff(staff)"
                            class="px-3 py-1.5 rounded-xl border text-xs font-semibold flex items-center gap-2 transition cursor-pointer"
                            :class="incomingStaff === staff
                                ? 'bg-[var(--color-primary)] text-white border-[var(--color-primary)] shadow-xs'
                                : 'bg-[var(--hc-surface-alt)] text-[var(--hc-text)] border-[var(--hc-border)] hover:border-[var(--color-primary)]/50'">
                        <span class="w-5 h-5 rounded-full text-[10px] font-bold flex items-center justify-center uppercase"
                              :class="incomingStaff === staff ? 'bg-white/20 text-white' : 'bg-[var(--color-primary)]/10 text-[var(--color-primary)]'"
                              x-text="staff.charAt(0)"></span>
                        <span x-text="staff"></span>
                    </button>
                </template>

                {{-- Optional Add Custom Staff Toggle --}}
                <button type="button"
                        @click="opsCustomStaffOpen = !opsCustomStaffOpen"
                        class="px-3 py-1.5 rounded-xl border border-dashed border-[var(--hc-border)] text-xs font-semibold text-[var(--hc-text-muted)] hover:text-[var(--color-primary)] hover:border-[var(--color-primary)] transition cursor-pointer">
                    + Other Staff
                </button>
            </div>

            <div x-show="opsCustomStaffOpen" x-cloak class="flex items-center gap-2 pt-1 max-w-sm">
                <input type="text"
                       x-model="opsNewStaffName"
                       @input="opsNewStaffName = capitalizeWordsLive(opsNewStaffName)"
                       @keydown.enter.prevent="addCustomStaffChip()"
                       class="hc-input text-xs flex-1"
                       placeholder="Type technologist name & press Enter...">
                <button type="button" @click="addCustomStaffChip()" class="btn btn-primary btn-xs">Add</button>
            </div>
        </div>

        {{-- Step 2: Tap Shift Operational Handover Pills --}}
        <div class="space-y-3 pt-3 border-t border-[var(--hc-border)]">
            <div class="flex items-center justify-between gap-2">
                <label class="hc-label mb-0 flex items-center gap-1.5">
                    <i data-lucide="sparkles" class="w-3.5 h-3.5 text-[var(--color-primary)]"></i>
                    <span>Shift Handover Events (Tap all that apply)</span>
                </label>
                <button type="button"
                        x-show="shiftHandoverNotes"
                        @click="clearHandoverTags()"
                        class="text-[11px] font-semibold text-[var(--hc-text-muted)] hover:text-rose-500 cursor-pointer">
                    Clear all
                </button>
            </div>

            <div class="space-y-2.5">
                <template x-for="group in opsHandoverTagGroups" :key="'hgrp-'+group.label">
                    <div class="space-y-1.5">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--hc-text-muted)]" x-text="group.label"></div>
                        <div class="flex flex-wrap gap-1.5">
                            <template x-for="tag in group.tags" :key="'htag-'+tag">
                                <button type="button"
                                        @click="toggleHandoverTag(tag)"
                                        class="px-3 py-1.5 rounded-full border text-[11px] font-semibold transition flex items-center gap-1.5 cursor-pointer"
                                        :class="opsSelectedHandoverTags.includes(tag)
                                            ? 'bg-[var(--color-primary)]/12 border-[var(--color-primary)] text-[var(--color-primary)] font-bold'
                                            : 'bg-[var(--hc-surface-alt)] border-[var(--hc-border)] text-[var(--hc-text)] hover:border-[var(--color-primary)]/40'">
                                    <span class="text-xs leading-none" x-text="opsSelectedHandoverTags.includes(tag) ? '✓' : '+'"></span>
                                    <span x-text="tag"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                </template>
            </div>

            {{-- Compact Live Summary + Expandable Custom Free-Text Note --}}
            <div class="rounded-xl bg-[var(--hc-surface-alt)] border border-[var(--hc-border)] p-3 space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-[var(--hc-text-muted)]">
                        Composed Handover Summary
                    </span>
                    <button type="button"
                            @click="opsExtraHandoverOpen = !opsExtraHandoverOpen"
                            class="text-[11px] font-bold text-[var(--color-primary)] hover:underline cursor-pointer"
                            x-text="opsExtraHandoverOpen ? 'Hide custom note' : '+ Add custom note'"></button>
                </div>

                <div class="text-xs whitespace-pre-line leading-relaxed"
                     :class="shiftHandoverNotes ? 'text-[var(--hc-text)] font-medium' : 'text-[var(--hc-text-muted)] italic'"
                     x-text="shiftHandoverNotes || 'Tap any pills above to build your shift handover summary automatically.'"></div>

                <div x-show="opsExtraHandoverOpen" x-cloak class="pt-2 border-t border-[var(--hc-border)]">
                    <textarea x-model="opsCustomHandoverText"
                              @input="composeHandoverNotes()"
                              class="hc-textarea text-xs bg-[var(--hc-surface)]"
                              rows="2"
                              placeholder="Optional extra instruction or patient context..."></textarea>
                </div>
            </div>
        </div>

        {{-- Step 3: Tap Supervisor / Manager Review Directive --}}
        <div class="space-y-2 pt-3 border-t border-[var(--hc-border)]">
            <div class="flex items-center justify-between gap-2">
                <label class="hc-label mb-0 flex items-center gap-1.5">
                    <i data-lucide="shield-check" class="w-3.5 h-3.5 text-[var(--color-primary)]"></i>
                    <span>Supervisor / Manager Sign-Off Directive (1-Tap)</span>
                </label>
                <button type="button"
                        @click="opsExtraManagerOpen = !opsExtraManagerOpen"
                        class="text-[11px] font-bold text-[var(--color-primary)] hover:underline cursor-pointer"
                        x-text="opsExtraManagerOpen ? 'Hide custom remark' : '+ Custom remark'"></button>
            </div>

            <div class="flex flex-wrap gap-1.5">
                <template x-for="preset in opsManagerPresets" :key="'mgr-'+preset">
                    <button type="button"
                            @click="selectManagerPreset(preset)"
                            class="px-3 py-1.5 rounded-full border text-[11px] font-semibold transition flex items-center gap-1.5 cursor-pointer"
                            :class="managerNotes === preset
                                ? 'bg-emerald-600/15 border-emerald-600 text-emerald-700 dark:text-emerald-300 font-bold'
                                : 'bg-[var(--hc-surface-alt)] border-[var(--hc-border)] text-[var(--hc-text)] hover:border-emerald-500/40'">
                        <span x-show="managerNotes === preset">✓</span>
                        <span x-text="preset"></span>
                    </button>
                </template>
            </div>

            <div x-show="opsExtraManagerOpen || (managerNotes && !opsManagerPresets.includes(managerNotes))" x-cloak class="pt-1">
                <input type="text"
                       x-model="managerNotes"
                       class="hc-input text-xs font-medium"
                       placeholder="Custom manager review directive...">
            </div>
        </div>

    </div>

    {{-- 2. INCOMPLETE & PENDING TESTS REGISTER (1-CLICK PRESETS + SELECTABLE TABLE) --}}
    <div class="hc-card border border-[var(--hc-border)]">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 pb-3 mb-4 border-b border-[var(--hc-border)]">
            <div class="flex items-center gap-2">
                <span class="hc-badge hc-badge-warning">INCOMPLETE TESTS</span>
                <div>
                    <h3 class="text-sm font-bold tracking-tight text-[var(--hc-text)]">
                        Incomplete, Pending &amp; Redraw Register
                    </h3>
                    <p class="text-xs text-[var(--hc-text-muted)]">
                        1-tap preset templates or quick dropdowns — zero typing required
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                <button type="button"
                        @click="addIncompletePreset('Microbiology', 'Incubation in progress', 'In Progress', 'Read culture plate at next interval')"
                        class="btn btn-secondary btn-xs text-[11px]">
                    + Incubation
                </button>
                <button type="button"
                        @click="addIncompletePreset('Hematology', 'Hemolyzed sample requiring recollection', 'Awaiting Redraw', 'Call ward nurse for specimen redraw')"
                        class="btn btn-secondary btn-xs text-[11px]">
                    + Redraw
                </button>
                <button type="button"
                        @click="addIncompletePreset('Biochemistry', 'Specimen dilution required due to high concentration', 'Pending Dilution', 'Dilute 1:5 with saline and re-run on analyzer')"
                        class="btn btn-secondary btn-xs text-[11px]">
                    + Dilution
                </button>
                <button type="button"
                        @click="addIncompletePreset('Biochemistry', 'Awaiting referral partner run', 'Referred to Partner', 'Dispatch specimen to referral partner lab')"
                        class="btn btn-secondary btn-xs text-[11px]">
                    + Referral
                </button>
                <button type="button" @click="addIncompleteTest()" class="btn btn-primary btn-xs font-bold">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                    <span>Log Incomplete Test</span>
                </button>
            </div>
        </div>

        <template x-if="incompleteTests.length === 0">
            <div class="p-6 text-center border border-dashed border-[var(--hc-border)] rounded-xl bg-[var(--hc-surface-alt)]">
                <i data-lucide="check-circle-2" class="w-7 h-7 mx-auto text-[var(--hc-success)] mb-1.5"></i>
                <p class="text-xs font-semibold text-[var(--hc-text)]">Zero Pending Tests — All ordered diagnostic tests completed.</p>
                <p class="text-[11px] text-[var(--hc-text-muted)] mt-1">Tap a quick preset button above if a specimen needs incubation, redraw, or dilution.</p>
            </div>
        </template>

        <template x-if="incompleteTests.length > 0">
            <div class="overflow-x-auto">
                <table class="hc-table">
                    <thead>
                        <tr>
                            <th class="w-32">Patient ID (P#)</th>
                            <th class="w-36">Sample ID (RL#)</th>
                            <th class="w-36">Patient Name</th>
                            <th class="w-40">Test &amp; Bench</th>
                            <th class="w-56">Reason for Delay</th>
                            <th class="w-36">Current Status</th>
                            <th class="w-56">Action Required</th>
                            <th class="w-12 text-center">&times;</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(inc, idx) in incompleteTests" :key="'inc-'+idx">
                            <tr>
                                <td>
                                    <input type="text" x-model="inc.patient_id" @input="onPatientIdInput(inc)"
                                           class="hc-input font-mono text-xs font-bold" placeholder="P-XXXX">
                                </td>

                                <td>
                                    <div class="space-y-1">
                                        <input type="text" x-model="inc.sample_id" @input="onSampleIdInput(inc)"
                                               class="hc-input font-mono text-xs font-bold" placeholder="RL-XXXX">
                                        <div class="flex items-center gap-1">
                                            <button type="button" @click="syncSampleId(inc)"
                                                    class="btn btn-ghost btn-xs text-[10px] py-0 px-1"
                                                    title="Use Patient ID as Sample ID">
                                                <span>= Use Pt ID</span>
                                            </button>
                                            <button type="button" @click="restoreRlSampleId(inc)"
                                                    class="btn btn-ghost btn-xs text-[10px] py-0 px-1"
                                                    title="Generate RL- Sample ID">
                                                <span>RL- ID</span>
                                            </button>
                                        </div>
                                    </div>
                                </td>

                                <td>
                                    <input type="text" x-model="inc.patient_name" class="hc-input text-xs font-medium"
                                           placeholder="Optional">
                                </td>

                                <td>
                                    <select x-model="inc.test_name" class="hc-input hc-select text-xs font-semibold mb-1">
                                        <option value="">-- Select Test --</option>
                                        <option x-show="inc.test_name && !allCatalogTests.some(t => t.test_name === inc.test_name)" :value="inc.test_name" x-text="inc.test_name"></option>
                                        <template x-for="t in allCatalogTests" :key="'inctest-'+t.test_name">
                                            <option :value="t.test_name" x-text="t.test_name"></option>
                                        </template>
                                    </select>
                                    <select x-model="inc.bench" class="hc-input hc-select text-[11px] py-1">
                                        <option value="Biochemistry">Biochemistry</option>
                                        <option value="Hematology">Hematology</option>
                                        <option value="Microbiology">Microbiology</option>
                                        <option value="Serology">Serology</option>
                                        <option value="Hormones">Hormones</option>
                                        <option value="Blood Bank">Blood Bank</option>
                                    </select>
                                </td>

                                <td>
                                    <select x-model="inc.reason" class="hc-input hc-select text-xs">
                                        <option value="">-- Select Reason --</option>
                                        <option x-show="inc.reason && !{{ json_encode($labDelayReasons) }}.includes(inc.reason)" :value="inc.reason" x-text="inc.reason"></option>
                                        @foreach($labDelayReasons as $reason)
                                            <option value="{{ $reason }}">{{ $reason }}</option>
                                        @endforeach
                                    </select>
                                </td>

                                <td>
                                    <select x-model="inc.status" class="hc-input hc-select text-xs font-semibold">
                                        <option value="In Progress">In Progress</option>
                                        <option value="In Incubation">In Incubation</option>
                                        <option value="Awaiting Redraw">Awaiting Redraw</option>
                                        <option value="Pending Dilution">Pending Dilution</option>
                                        <option value="Referred to Partner">Referred to Partner</option>
                                        <option value="Doctor Clarification">Doctor Clarification</option>
                                    </select>
                                </td>

                                <td>
                                    <select x-model="inc.action_required" class="hc-input hc-select text-xs">
                                        <option value="">-- Select Action --</option>
                                        <option x-show="inc.action_required && !{{ json_encode($labActions) }}.includes(inc.action_required)" :value="inc.action_required" x-text="inc.action_required"></option>
                                        @foreach($labActions as $act)
                                            <option value="{{ $act }}">{{ $act }}</option>
                                        @endforeach
                                    </select>
                                </td>

                                <td class="text-center">
                                    <button type="button" @click="removeIncompleteTest(idx)" class="btn btn-danger btn-xs" title="Remove">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </template>
    </div>

    {{-- 3. EQUIPMENT MALFUNCTIONS & TROUBLESHOOTING REGISTER (1-CLICK PRESETS) --}}
    <div class="hc-card border border-[var(--hc-border)]">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 pb-3 mb-4 border-b border-[var(--hc-border)]">
            <div class="flex items-center gap-2">
                <span class="hc-badge hc-badge-danger">EQUIPMENT &amp; ANALYZERS</span>
                <div>
                    <h3 class="text-sm font-bold tracking-tight text-[var(--hc-text)]">
                        Equipment Malfunctions &amp; Troubleshooting Register
                    </h3>
                    <p class="text-xs text-[var(--hc-text-muted)]">
                        Tap a common fault preset or pick analyzer, alarm &amp; resolution directly
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                <button type="button"
                        @click="addEquipmentPreset('Mindray BC5000 CBC Analyzer', 'Sample probe needle clot alarm', 'Probe de-proteinized with hypochlorite & back-flushed')"
                        class="btn btn-secondary btn-xs text-[11px]">
                    + Probe Clot
                </button>
                <button type="button"
                        @click="addEquipmentPreset('Mindray BA 88A', 'Photometer absorption baseline drift', 'Cuvette wheel washed and photometer zeroed')"
                        class="btn btn-secondary btn-xs text-[11px]">
                    + Baseline Drift
                </button>
                <button type="button"
                        @click="addEquipmentPreset('Mindray BS-240', 'Reagent aspiration air bubble trapped', 'Reagent line primed & fluid tubing de-bubbled')"
                        class="btn btn-secondary btn-xs text-[11px]">
                    + Air Bubble
                </button>
                <button type="button" @click="addEquipmentIssue()" class="btn btn-primary btn-xs font-bold">
                    <i data-lucide="wrench" class="w-3.5 h-3.5"></i>
                    <span>Report Equipment Issue</span>
                </button>
            </div>
        </div>

        <template x-if="equipmentIssues.length === 0">
            <div class="p-6 text-center border border-dashed border-[var(--hc-border)] rounded-xl bg-[var(--hc-surface-alt)]">
                <i data-lucide="check-circle" class="w-7 h-7 mx-auto text-[var(--hc-success)] mb-1.5"></i>
                <p class="text-xs font-semibold text-[var(--hc-text)]">All Analyzers Fully Operational.</p>
                <p class="text-[11px] text-[var(--hc-text-muted)] mt-1">All hematology, chemistry, hormones &amp; serology instruments running smoothly.</p>
            </div>
        </template>

        <template x-if="equipmentIssues.length > 0">
            <div class="overflow-x-auto">
                <table class="hc-table">
                    <thead>
                        <tr>
                            <th class="w-48">Instrument / Analyzer</th>
                            <th class="w-60">Issue / Error Encountered</th>
                            <th>Action / Troubleshooting Performed</th>
                            <th class="w-44">Operational Status</th>
                            <th class="w-44">Biomedical Engineer</th>
                            <th class="w-12 text-center">&times;</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(eq, idx) in equipmentIssues" :key="'eq-'+idx">
                            <tr>
                                <td>
                                    <select x-model="eq.equipment_name" class="hc-input hc-select text-xs font-semibold">
                                        <option value="">-- Select Analyzer --</option>
                                        <option x-show="eq.equipment_name && !{{ json_encode($labAnalyzers) }}.includes(eq.equipment_name)" :value="eq.equipment_name" x-text="eq.equipment_name"></option>
                                        @foreach($labAnalyzers as $analyzer)
                                            <option value="{{ $analyzer }}">{{ $analyzer }}</option>
                                        @endforeach
                                    </select>
                                </td>

                                <td>
                                    <select x-model="eq.issue_description" class="hc-input hc-select text-xs">
                                        <option value="">-- Select Issue --</option>
                                        <option x-show="eq.issue_description && !{{ json_encode($equipmentCommonIssues) }}.includes(eq.issue_description)" :value="eq.issue_description" x-text="eq.issue_description"></option>
                                        @foreach($equipmentCommonIssues as $iss)
                                            <option value="{{ $iss }}">{{ $iss }}</option>
                                        @endforeach
                                    </select>
                                </td>

                                <td>
                                    <select x-model="eq.troubleshooting_action" class="hc-input hc-select text-xs">
                                        <option value="">-- Select Resolution --</option>
                                        <option x-show="eq.troubleshooting_action && !{{ json_encode($equipmentCommonActions) }}.includes(eq.troubleshooting_action)" :value="eq.troubleshooting_action" x-text="eq.troubleshooting_action"></option>
                                        @foreach($equipmentCommonActions as $act)
                                            <option value="{{ $act }}">{{ $act }}</option>
                                        @endforeach
                                    </select>
                                </td>

                                <td>
                                    <select x-model="eq.status" class="hc-input hc-select text-xs font-semibold">
                                        <option value="Resolved & Online">Resolved &amp; Online</option>
                                        <option value="Running with Backup">Running with Backup</option>
                                        <option value="Down / Needs Engineer">Down / Needs Engineer</option>
                                    </select>
                                </td>

                                <td>
                                    <select x-model="eq.engineer_notified" class="hc-input hc-select text-xs font-medium">
                                        <option value="No - Handled in-house">No - Handled in-house</option>
                                        <option value="Yes - Ticket Raised">Yes - Ticket Raised</option>
                                        <option value="Engineer On-Site">Engineer On-Site</option>
                                    </select>
                                </td>

                                <td class="text-center">
                                    <button type="button" @click="removeEquipmentIssue(idx)" class="btn btn-danger btn-xs" title="Remove">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </template>
    </div>

</div>
