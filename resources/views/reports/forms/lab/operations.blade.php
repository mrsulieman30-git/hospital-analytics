{{-- =========================================================================
     TAB 2: LAB OPERATIONS & SHIFT HANDOVER (PRESETS + INLINE CUSTOM TYPING)
     ========================================================================= --}}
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
                                    <div x-show="!inc._edit_reason" class="flex items-center gap-1">
                                        <select :value="inc.reason || ''"
                                                @change="onOpsSelectChange(inc, 'reason', '_edit_reason', $event.target.value)"
                                                class="hc-input hc-select text-xs flex-1 min-w-0">
                                            <option value="">-- Select Reason --</option>
                                            <option x-show="inc.reason && !opsDelayReasons.includes(inc.reason)" :value="inc.reason" x-text="inc.reason"></option>
                                            <template x-for="rs in opsDelayReasons" :key="'dr-'+rs">
                                                <option :value="rs" :selected="inc.reason === rs" x-text="rs"></option>
                                            </template>
                                            <option value="__custom__">+ Type Custom Reason...</option>
                                        </select>
                                        <button type="button"
                                                @click="inc._edit_reason = true; $nextTick(() => $el.closest('td').querySelector('input')?.focus())"
                                                class="btn btn-secondary btn-xs px-1.5 py-1.5 shrink-0"
                                                title="Type custom delay reason & save for future shifts">
                                            <i data-lucide="pencil" class="w-3 h-3"></i>
                                        </button>
                                    </div>
                                    <div x-show="inc._edit_reason" x-cloak class="flex items-center gap-1">
                                        <input type="text"
                                               x-model="inc.reason"
                                               @input="performAutosave()"
                                               @keydown.enter.prevent="saveOpsCustomValue(inc, 'reason', '_edit_reason', 'delay_reasons', true)"
                                               @blur="saveOpsCustomValue(inc, 'reason', '_edit_reason', 'delay_reasons', false)"
                                               class="hc-input text-xs flex-1 min-w-0"
                                               placeholder="Type custom reason...">
                                        <button type="button"
                                                @click="saveOpsCustomValue(inc, 'reason', '_edit_reason', 'delay_reasons', true)"
                                                class="btn btn-primary btn-xs px-2 py-1.5 font-bold shrink-0"
                                                title="Save to reusable list">Save</button>
                                        <button type="button"
                                                @click="inc._edit_reason = false"
                                                class="btn btn-ghost btn-xs px-1.5 py-1.5 shrink-0"
                                                title="Back to list">&times;</button>
                                    </div>
                                </td>

                                <td>
                                    <div x-show="!inc._edit_status" class="flex items-center gap-1">
                                        <select :value="inc.status || ''"
                                                @change="onOpsSelectChange(inc, 'status', '_edit_status', $event.target.value)"
                                                class="hc-input hc-select text-xs font-semibold flex-1 min-w-0">
                                            <option x-show="inc.status && !opsStatuses.includes(inc.status)" :value="inc.status" x-text="inc.status"></option>
                                            <template x-for="st in opsStatuses" :key="'st-'+st">
                                                <option :value="st" :selected="inc.status === st" x-text="st"></option>
                                            </template>
                                            <option value="__custom__">+ Type Custom Status...</option>
                                        </select>
                                        <button type="button"
                                                @click="inc._edit_status = true; $nextTick(() => $el.closest('td').querySelector('input')?.focus())"
                                                class="btn btn-secondary btn-xs px-1.5 py-1.5 shrink-0"
                                                title="Type custom Current Status (auto-saves)">
                                            <i data-lucide="pencil" class="w-3 h-3"></i>
                                        </button>
                                    </div>
                                    <div x-show="inc._edit_status" x-cloak class="flex items-center gap-1">
                                        <input type="text"
                                               x-model="inc.status"
                                               @input="performAutosave()"
                                               @keydown.enter.prevent="saveOpsCustomValue(inc, 'status', '_edit_status', 'incomplete_statuses', true)"
                                               @blur="saveOpsCustomValue(inc, 'status', '_edit_status', 'incomplete_statuses', false)"
                                               class="hc-input text-xs font-semibold flex-1 min-w-0"
                                               placeholder="Type custom status...">
                                        <button type="button"
                                                @click="saveOpsCustomValue(inc, 'status', '_edit_status', 'incomplete_statuses', true)"
                                                class="btn btn-primary btn-xs px-2 py-1.5 font-bold shrink-0"
                                                title="Save custom status">Save</button>
                                        <button type="button"
                                                @click="inc._edit_status = false"
                                                class="btn btn-ghost btn-xs px-1.5 py-1.5 shrink-0"
                                                title="Back to list">&times;</button>
                                    </div>
                                </td>

                                <td>
                                    <div x-show="!inc._edit_action" class="flex items-center gap-1">
                                        <select :value="inc.action_required || ''"
                                                @change="onOpsSelectChange(inc, 'action_required', '_edit_action', $event.target.value)"
                                                class="hc-input hc-select text-xs flex-1 min-w-0">
                                            <option value="">-- Select Action --</option>
                                            <option x-show="inc.action_required && !opsActions.includes(inc.action_required)" :value="inc.action_required" x-text="inc.action_required"></option>
                                            <template x-for="act in opsActions" :key="'act-'+act">
                                                <option :value="act" :selected="inc.action_required === act" x-text="act"></option>
                                            </template>
                                            <option value="__custom__">+ Type Custom Action...</option>
                                        </select>
                                        <button type="button"
                                                @click="inc._edit_action = true; $nextTick(() => $el.closest('td').querySelector('input')?.focus())"
                                                class="btn btn-secondary btn-xs px-1.5 py-1.5 shrink-0"
                                                title="Type custom Action Required (auto-saves)">
                                            <i data-lucide="pencil" class="w-3 h-3"></i>
                                        </button>
                                    </div>
                                    <div x-show="inc._edit_action" x-cloak class="flex items-center gap-1">
                                        <input type="text"
                                               x-model="inc.action_required"
                                               @input="performAutosave()"
                                               @keydown.enter.prevent="saveOpsCustomValue(inc, 'action_required', '_edit_action', 'action_required_options', true)"
                                               @blur="saveOpsCustomValue(inc, 'action_required', '_edit_action', 'action_required_options', false)"
                                               class="hc-input text-xs flex-1 min-w-0"
                                               placeholder="Type action required...">
                                        <button type="button"
                                                @click="saveOpsCustomValue(inc, 'action_required', '_edit_action', 'action_required_options', true)"
                                                class="btn btn-primary btn-xs px-2 py-1.5 font-bold shrink-0"
                                                title="Save custom action">Save</button>
                                        <button type="button"
                                                @click="inc._edit_action = false"
                                                class="btn btn-ghost btn-xs px-1.5 py-1.5 shrink-0"
                                                title="Back to list">&times;</button>
                                    </div>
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
                <button type="button"
                        @click="addEquipmentPreset('Centrifuge', 'Centrifuge rotor imbalance / vibration error', 'Centrifuge rotor balanced, buckets inspected & lid latch verified')"
                        class="btn btn-secondary btn-xs text-[11px]">
                    + Centrifuge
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
                                    <div x-show="!eq._edit_name" class="flex items-center gap-1">
                                        <select :value="eq.equipment_name || ''"
                                                @change="onOpsSelectChange(eq, 'equipment_name', '_edit_name', $event.target.value)"
                                                class="hc-input hc-select text-xs font-semibold flex-1 min-w-0">
                                            <option value="">-- Select Instrument --</option>
                                            <option x-show="eq.equipment_name && !opsAnalyzers.includes(eq.equipment_name)" :value="eq.equipment_name" x-text="eq.equipment_name"></option>
                                            <template x-for="inst in opsAnalyzers" :key="'inst-'+inst">
                                                <option :value="inst" :selected="eq.equipment_name === inst" x-text="inst"></option>
                                            </template>
                                            <option value="__custom__">+ Type Custom Instrument...</option>
                                        </select>
                                        <button type="button"
                                                @click="eq._edit_name = true; $nextTick(() => $el.closest('td').querySelector('input')?.focus())"
                                                class="btn btn-secondary btn-xs px-1.5 py-1.5 shrink-0"
                                                title="Type custom instrument">
                                            <i data-lucide="pencil" class="w-3 h-3"></i>
                                        </button>
                                    </div>
                                    <div x-show="eq._edit_name" x-cloak class="flex items-center gap-1">
                                        <input type="text"
                                               x-model="eq.equipment_name"
                                               @input="performAutosave()"
                                               @keydown.enter.prevent="saveOpsCustomValue(eq, 'equipment_name', '_edit_name', 'analyzers', true)"
                                               @blur="saveOpsCustomValue(eq, 'equipment_name', '_edit_name', 'analyzers', false)"
                                               class="hc-input text-xs font-semibold flex-1 min-w-0"
                                               placeholder="Type instrument name...">
                                        <button type="button"
                                                @click="saveOpsCustomValue(eq, 'equipment_name', '_edit_name', 'analyzers', true)"
                                                class="btn btn-primary btn-xs px-2 py-1.5 font-bold shrink-0">Save</button>
                                        <button type="button"
                                                @click="eq._edit_name = false"
                                                class="btn btn-ghost btn-xs px-1.5 py-1.5 shrink-0">&times;</button>
                                    </div>
                                </td>

                                <td>
                                    <div x-show="!eq._edit_issue" class="flex items-center gap-1">
                                        <select :value="eq.issue_description || ''"
                                                @change="onOpsSelectChange(eq, 'issue_description', '_edit_issue', $event.target.value)"
                                                class="hc-input hc-select text-xs flex-1 min-w-0">
                                            <option value="">-- Select Issue / Error --</option>
                                            <option x-show="eq.issue_description && !opsEquipmentIssues.includes(eq.issue_description)" :value="eq.issue_description" x-text="eq.issue_description"></option>
                                            <template x-for="iss in opsEquipmentIssues" :key="'iss-'+iss">
                                                <option :value="iss" :selected="eq.issue_description === iss" x-text="iss"></option>
                                            </template>
                                            <option value="__custom__">+ Type Issue / Error Code...</option>
                                        </select>
                                        <button type="button"
                                                @click="eq._edit_issue = true; $nextTick(() => $el.closest('td').querySelector('input')?.focus())"
                                                class="btn btn-secondary btn-xs px-1.5 py-1.5 shrink-0"
                                                title="Type custom Issue / Error message (auto-saves)">
                                            <i data-lucide="pencil" class="w-3 h-3"></i>
                                        </button>
                                    </div>
                                    <div x-show="eq._edit_issue" x-cloak class="flex items-center gap-1">
                                        <input type="text"
                                               x-model="eq.issue_description"
                                               @input="performAutosave()"
                                               @keydown.enter.prevent="saveOpsCustomValue(eq, 'issue_description', '_edit_issue', 'equipment_issues', true)"
                                               @blur="saveOpsCustomValue(eq, 'issue_description', '_edit_issue', 'equipment_issues', false)"
                                               class="hc-input text-xs flex-1 min-w-0"
                                               placeholder="Type issue or error code...">
                                        <button type="button"
                                                @click="saveOpsCustomValue(eq, 'issue_description', '_edit_issue', 'equipment_issues', true)"
                                                class="btn btn-primary btn-xs px-2 py-1.5 font-bold shrink-0">Save</button>
                                        <button type="button"
                                                @click="eq._edit_issue = false"
                                                class="btn btn-ghost btn-xs px-1.5 py-1.5 shrink-0">&times;</button>
                                    </div>
                                </td>

                                <td>
                                    <div x-show="!eq._edit_action" class="flex items-center gap-1">
                                        <select :value="eq.troubleshooting_action || ''"
                                                @change="onOpsSelectChange(eq, 'troubleshooting_action', '_edit_action', $event.target.value)"
                                                class="hc-input hc-select text-xs flex-1 min-w-0">
                                            <option value="">-- Select Resolution --</option>
                                            <option x-show="eq.troubleshooting_action && !opsEquipmentActions.includes(eq.troubleshooting_action)" :value="eq.troubleshooting_action" x-text="eq.troubleshooting_action"></option>
                                            <template x-for="act in opsEquipmentActions" :key="'eqact-'+act">
                                                <option :value="act" :selected="eq.troubleshooting_action === act" x-text="act"></option>
                                            </template>
                                            <option value="__custom__">+ Type Custom Action...</option>
                                        </select>
                                        <button type="button"
                                                @click="eq._edit_action = true; $nextTick(() => $el.closest('td').querySelector('input')?.focus())"
                                                class="btn btn-secondary btn-xs px-1.5 py-1.5 shrink-0"
                                                title="Type custom troubleshooting action">
                                            <i data-lucide="pencil" class="w-3 h-3"></i>
                                        </button>
                                    </div>
                                    <div x-show="eq._edit_action" x-cloak class="flex items-center gap-1">
                                        <input type="text"
                                               x-model="eq.troubleshooting_action"
                                               @input="performAutosave()"
                                               @keydown.enter.prevent="saveOpsCustomValue(eq, 'troubleshooting_action', '_edit_action', 'equipment_actions', true)"
                                               @blur="saveOpsCustomValue(eq, 'troubleshooting_action', '_edit_action', 'equipment_actions', false)"
                                               class="hc-input text-xs flex-1 min-w-0"
                                               placeholder="Type troubleshooting action...">
                                        <button type="button"
                                                @click="saveOpsCustomValue(eq, 'troubleshooting_action', '_edit_action', 'equipment_actions', true)"
                                                class="btn btn-primary btn-xs px-2 py-1.5 font-bold shrink-0">Save</button>
                                        <button type="button"
                                                @click="eq._edit_action = false"
                                                class="btn btn-ghost btn-xs px-1.5 py-1.5 shrink-0">&times;</button>
                                    </div>
                                </td>

                                <td>
                                    <select x-model="eq.status" class="hc-input hc-select text-xs font-semibold">
                                        <option value="Resolved & Online">Resolved &amp; Online</option>
                                        <option value="Running with Backup">Running with Backup</option>
                                        <option value="Intermittent / Monitoring">Intermittent / Monitoring</option>
                                        <option value="Pending Calibration / Service">Pending Calibration / Service</option>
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
