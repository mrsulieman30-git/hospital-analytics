@php
    $historyDate = $date ?? \Carbon\Carbon::today()->toDateString();
    $historyIsPastDate = $historyDate < \Carbon\Carbon::today()->toDateString();
    $historyIsFrozen = $historyIsPastDate || in_array($report?->status ?? null, ['submitted', 'approved'], true);
    $historyPayload = $editHistory ?? ['total_edited_fields' => 0, 'total_edit_events' => 0, 'fields' => []];
    $historySubmitFormId = $submitFormId ?? 'submit-form';
    $historyScopeId = 'history-guard-' . \Illuminate\Support\Str::slug($departmentSlug ?? 'dept') . '-' . ($report?->id ?? 'new');
@endphp

<style>
    .report-field-edited {
        background-color: #fef08a !important;
        border-color: #eab308 !important;
        box-shadow: 0 0 0 2px rgba(234, 179, 8, 0.38) !important;
        color: #713f12 !important;
    }
    html.dark .report-field-edited {
        background-color: rgba(234, 179, 8, 0.24) !important;
        border-color: #facc15 !important;
        box-shadow: 0 0 0 2px rgba(250, 204, 21, 0.35) !important;
        color: #fef08a !important;
    }
    [data-history-frozen="1"] input:not([data-freeze-exempt]):not([type="hidden"]),
    [data-history-frozen="1"] textarea:not([data-freeze-exempt]),
    [data-history-frozen="1"] select:not([data-freeze-exempt]) {
        cursor: not-allowed !important;
        opacity: 0.9;
    }
</style>

<script type="application/json" id="{{ $historyScopeId }}-data">@json($historyPayload)</script>

<div id="{{ $historyScopeId }}"
     data-freeze-exempt="true"
     x-data="{
        isFrozen: {{ $historyIsFrozen ? 'true' : 'false' }},
        confirmOpen: false,
        editedFieldsCount: {{ (int) ($historyPayload['total_edited_fields'] ?? 0) }},
        unlockPromptNote: false,
        init() {
            this.$nextTick(() => {
                if (window.KaafiReportHistoryGuard) {
                    let parsedHistory = {};
                    try {
                        parsedHistory = JSON.parse(document.getElementById('{{ $historyScopeId }}-data')?.textContent || '{}');
                    } catch (e) {}
                    window.KaafiReportHistoryGuard.register(this.$el, {
                        submitFormId: '{{ $historySubmitFormId }}',
                        isFrozen: this.isFrozen,
                        history: parsedHistory,
                        onFrozenBlocked: () => {
                            this.unlockPromptNote = true;
                            this.confirmOpen = true;
                        }
                    });
                }
            });
        },
        openConfirm() {
            this.unlockPromptNote = false;
            this.confirmOpen = true;
            this.$nextTick(() => window.lucide?.createIcons());
        },
        unlockEditing() {
            this.isFrozen = false;
            this.confirmOpen = false;
            this.unlockPromptNote = false;
            if (window.KaafiReportHistoryGuard) {
                window.KaafiReportHistoryGuard.setFrozen(this.$el, false);
            }
        },
        relockEditing() {
            this.isFrozen = true;
            if (window.KaafiReportHistoryGuard) {
                window.KaafiReportHistoryGuard.setFrozen(this.$el, true);
            }
        }
     }"
     class="no-print space-y-2">

    {{-- History Freeze / Unlocked Status Bar --}}
    @if($historyIsFrozen)
        <div x-show="isFrozen"
             class="p-3.5 rounded-xl border border-amber-400/70 bg-amber-50 dark:bg-amber-950/35 dark:border-amber-700 flex flex-wrap items-center justify-between gap-3 text-xs shadow-xs">
            <div class="flex items-start sm:items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-amber-500/20 text-amber-700 dark:text-amber-300 flex items-center justify-center shrink-0">
                    <i data-lucide="lock" class="w-4 h-4"></i>
                </div>
                <div>
                    <div class="font-bold text-amber-950 dark:text-amber-100 flex flex-wrap items-center gap-2">
                        <span>
                            {{ $historyIsPastDate ? 'Historical Report Frozen (Read-Only)' : 'Saved Report Frozen (Read-Only)' }}
                        </span>
                        <span class="px-2 py-0.5 rounded-full bg-amber-500/15 border border-amber-500/30 font-mono text-[10px]">
                            {{ $historyDate }} &bull; {{ $shift ?? '' }}
                        </span>
                        @if(in_array($report?->status ?? null, ['submitted', 'approved'], true))
                            <span class="px-2 py-0.5 rounded-full bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-500/30 font-bold text-[10px]">
                                {{ strtoupper((string) $report->status) }} &bull; Review &amp; Submit Frozen
                            </span>
                        @endif
                        <template x-if="editedFieldsCount > 0">
                            <span class="px-2 py-0.5 rounded-full bg-yellow-300/70 dark:bg-yellow-500/25 text-yellow-950 dark:text-yellow-200 border border-yellow-500/50 font-bold text-[10px]">
                                <span x-text="editedFieldsCount"></span> Edited Field(s) Highlighted Yellow (Hover for History)
                            </span>
                        </template>
                    </div>
                    <p class="text-[11px] text-amber-800 dark:text-amber-200/90 mt-0.5">
                        Fields are locked while viewing saved/history records to prevent accidental changes. Navigate freely or click <strong>Edit Report</strong> to unlock.
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <a href="{{ route('reports.create', ['department' => $departmentSlug ?? 'pharmacy', 'date' => \Carbon\Carbon::today()->toDateString()]) }}"
                   class="btn btn-secondary btn-xs py-1.5 px-3 font-semibold"
                   data-freeze-exempt="true">
                    Go to Today
                </a>
                <button type="button"
                        @click="openConfirm()"
                        data-freeze-exempt="true"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs shadow-xs transition cursor-pointer">
                    <i data-lucide="unlock" class="w-3.5 h-3.5"></i>
                    <span>Edit Report</span>
                </button>
            </div>
        </div>

        <div x-show="!isFrozen" x-cloak
             class="p-2.5 rounded-xl border border-emerald-400/60 bg-emerald-50 dark:bg-emerald-950/30 dark:border-emerald-700 flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="flex items-center gap-2 text-emerald-800 dark:text-emerald-200 font-semibold">
                <i data-lucide="unlock" class="w-4 h-4 text-emerald-600 shrink-0"></i>
                <span>Editing Unlocked for {{ $historyDate }} ({{ $shift ?? '' }}) &mdash; Saved changes will highlight yellow with audit history.</span>
                <template x-if="editedFieldsCount > 0">
                    <span class="px-2 py-0.5 rounded-full bg-yellow-300/70 dark:bg-yellow-500/25 text-yellow-950 dark:text-yellow-200 border border-yellow-500/50 font-bold text-[10px]">
                        <span x-text="editedFieldsCount"></span> Previously Edited
                    </span>
                </template>
            </div>
            <button type="button"
                    @click="relockEditing()"
                    data-freeze-exempt="true"
                    class="px-2.5 py-1 rounded-md border border-emerald-500/40 bg-white/80 dark:bg-slate-900/60 text-emerald-700 dark:text-emerald-300 font-bold text-[11px] hover:opacity-80 cursor-pointer">
                Lock Read-Only
            </button>
        </div>
    @elseif(($historyPayload['total_edited_fields'] ?? 0) > 0)
        <div class="p-2.5 rounded-xl border border-yellow-400/70 bg-yellow-50 dark:bg-yellow-950/30 text-xs text-yellow-900 dark:text-yellow-200 flex items-center gap-2 font-semibold">
            <i data-lucide="history" class="w-4 h-4 text-yellow-600 shrink-0"></i>
            <span>{{ $historyPayload['total_edited_fields'] }} edited field(s) highlighted in yellow &mdash; hover any yellow field to inspect previous &amp; current values.</span>
        </div>
    @endif

    {{-- Confirm Unlock Modal --}}
    <div x-show="confirmOpen" x-cloak @keydown.escape.window="confirmOpen = false"
         data-freeze-exempt="true"
         class="fixed inset-0 z-[70] bg-slate-950/75 backdrop-blur-xs flex items-center justify-center p-4">
        <div @click.outside="confirmOpen = false"
             data-freeze-exempt="true"
             class="w-full max-w-md rounded-2xl border border-[var(--hc-border)] bg-[var(--hc-surface)] shadow-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-[var(--hc-border)] bg-amber-50 dark:bg-amber-950/40 flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-amber-500 text-white flex items-center justify-center shrink-0">
                    <i data-lucide="shield-alert" class="w-5 h-5"></i>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-[var(--hc-text)]">Confirm Editing Saved / History Report</h3>
                    <p class="text-[11px] text-[var(--hc-text-muted)]">{{ $historyDate }} &bull; {{ $shift ?? '' }}</p>
                </div>
            </div>

            <div class="p-5 space-y-3 text-xs text-[var(--hc-text-muted)]">
                <template x-if="unlockPromptNote">
                    <div class="p-2.5 rounded-lg bg-amber-500/10 border border-amber-400/50 text-amber-800 dark:text-amber-200 font-semibold">
                        This history report is currently frozen in read-only mode to avoid accidental changes.
                    </div>
                </template>
                <p class="leading-relaxed text-[var(--hc-text)]">
                    Are you sure you want to unlock and edit this saved report? Any modified values will be highlighted in <strong class="px-1 rounded bg-yellow-200 text-yellow-900">yellow</strong> with an on-hover audit history showing previous and current values.
                </p>
            </div>

            <div class="px-5 py-3.5 border-t border-[var(--hc-border)] bg-[var(--hc-surface-alt)] flex items-center justify-end gap-2">
                <button type="button"
                        @click="confirmOpen = false"
                        data-freeze-exempt="true"
                        class="btn btn-secondary btn-sm">
                    Cancel (Keep Frozen)
                </button>
                <button type="button"
                        @click="unlockEditing()"
                        data-freeze-exempt="true"
                        class="btn btn-primary btn-sm font-bold">
                    Yes, Enable Editing
                </button>
            </div>
        </div>
    </div>
</div>

@once
<div id="report-edit-history-popover"
     data-freeze-exempt="true"
     class="fixed z-[90] hidden max-w-sm rounded-xl border border-yellow-500 bg-slate-900 text-white shadow-2xl p-3 text-xs pointer-events-none">
</div>
<script>
window.KaafiReportHistoryGuard = window.KaafiReportHistoryGuard || (() => {
    const instances = new WeakMap();
    let popoverEl = null;

    function getPopover() {
        if (!popoverEl) {
            popoverEl = document.getElementById('report-edit-history-popover');
        }
        return popoverEl;
    }

    function escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, (ch) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[ch]));
    }

    function showPopover(target, entry) {
        const pop = getPopover();
        if (!pop || !entry) return;

        const editsHtml = (entry.edits || []).map(ed => `
            <div class="pt-1.5 mt-1.5 border-t border-slate-700/80 text-[11px]">
                <div class="flex items-center justify-between text-slate-300 font-semibold gap-2">
                    <span>Edit #${ed.version} &bull; ${escapeHtml(ed.edited_by)}</span>
                    <span class="font-mono text-[10px] text-slate-400">${escapeHtml(ed.edited_at)}</span>
                </div>
                <div class="mt-0.5 font-mono text-[11px]">
                    <span class="text-rose-300 line-through">${escapeHtml(ed.previous)}</span>
                    <span class="text-slate-400 mx-1">&rarr;</span>
                    <span class="text-yellow-300 font-bold">${escapeHtml(ed.current)}</span>
                </div>
            </div>
        `).join('');

        pop.innerHTML = `
            <div class="flex items-center justify-between gap-2 mb-1">
                <span class="font-bold text-yellow-300">${escapeHtml(entry.label)}</span>
                <span class="px-1.5 py-0.5 rounded bg-yellow-400/20 text-yellow-200 font-mono text-[10px] font-bold shrink-0">
                    ${entry.edit_count} edit${entry.edit_count > 1 ? 's' : ''}
                </span>
            </div>
            <div class="text-[11px] font-mono text-slate-200 bg-slate-800/90 rounded px-2 py-1">
                Prev: <span class="text-rose-300">${escapeHtml(entry.first_previous)}</span>
                &nbsp;&bull;&nbsp;
                Curr: <span class="text-emerald-300 font-bold">${escapeHtml(entry.latest_current)}</span>
            </div>
            ${editsHtml}
        `;

        const rect = target.getBoundingClientRect();
        pop.classList.remove('hidden');
        const popRect = pop.getBoundingClientRect();
        const top = Math.max(8, rect.top - popRect.height - 8 < 8 ? rect.bottom + 8 : rect.top - popRect.height - 8);
        const left = Math.min(window.innerWidth - popRect.width - 12, Math.max(12, rect.left));
        pop.style.top = top + 'px';
        pop.style.left = left + 'px';
    }

    function hidePopover() {
        const pop = getPopover();
        if (pop) pop.classList.add('hidden');
    }

    function markEditedElement(el, entry) {
        if (!el || el.dataset.auditBoundKey === entry.field_key) return;
        el.dataset.auditBoundKey = entry.field_key;
        el.classList.add('report-field-edited');
        el.setAttribute('title', entry.hover_text);

        if (!el.dataset.auditHoverAttached) {
            el.dataset.auditHoverAttached = '1';
            el.addEventListener('mouseenter', () => showPopover(el, entry));
            el.addEventListener('mouseleave', hidePopover);
            el.addEventListener('focus', () => showPopover(el, entry));
            el.addEventListener('blur', hidePopover);
        }
    }

    function applyEditHighlights(root, submitFormId, history) {
        const fields = (history && history.fields) ? history.fields : {};
        const fieldKeys = Object.keys(fields);
        if (fieldKeys.length === 0) return;

        // 1. Direct [data-audit-key] matches
        root.querySelectorAll('[data-audit-key]').forEach((el) => {
            const key = el.getAttribute('data-audit-key');
            if (key && fields[key]) {
                markEditedElement(el, fields[key]);
            }
        });

        // 2. Discover Alpine variable expressions from hidden submit form
        const submitForm = document.getElementById(submitFormId);
        const exprToEntry = new Map();
        if (submitForm) {
            submitForm.querySelectorAll('input[name^="form_data["]').forEach((hiddenInput) => {
                const rawName = hiddenInput.getAttribute('name') || '';
                const dotKey = rawName
                    .replace(/^form_data\[/, 'form_data.')
                    .replace(/\]\[/g, '.')
                    .replace(/\]$/, '');
                const entry = fields[dotKey];
                if (!entry) return;

                const expr = (hiddenInput.getAttribute(':value') || hiddenInput.getAttribute('x-bind:value') || '').trim();
                if (expr && /^[a-zA-Z0-9_.]+$/.test(expr)) {
                    exprToEntry.set(expr, entry);
                }
            });
        }

        // Fallback matching by prefix for composite Section C / outside / array cards
        const sectionCPrefixEntries = fieldKeys
            .filter(k => k.startsWith('form_data.section_c_maternity.'))
            .map(k => fields[k]);
        if (sectionCPrefixEntries.length > 0) {
            const combinedC = {
                field_key: 'form_data.section_c_maternity',
                label: 'Section C — Maternity & OT Register',
                edit_count: sectionCPrefixEntries.reduce((s, e) => s + e.edit_count, 0),
                first_previous: sectionCPrefixEntries.map(e => `${e.label.split('›').pop().trim()}: ${e.first_previous}`).join(', '),
                latest_current: sectionCPrefixEntries.map(e => `${e.label.split('›').pop().trim()}: ${e.latest_current}`).join(', '),
                hover_text: sectionCPrefixEntries.map(e => e.hover_text).join('\n\n'),
                edits: sectionCPrefixEntries.flatMap(e => e.edits.map(ed => ({ ...ed, edited_by: `${e.label.split('›').pop().trim()} • ${ed.edited_by}` }))),
            };
            root.querySelectorAll('[data-audit-section-c-trigger]').forEach(el => markEditedElement(el, combinedC));
        }

        if (exprToEntry.size === 0) return;

        // 3. Match visible inputs, selects, textareas referencing the Alpine expression
        root.querySelectorAll('input:not([type="hidden"]), select, textarea').forEach((ctrl) => {
            const xModel = (ctrl.getAttribute('x-model.number') || ctrl.getAttribute('x-model') || '').trim();
            const vBind = (ctrl.getAttribute(':value') || ctrl.getAttribute('x-bind:value') || '').trim();
            const onInput = (ctrl.getAttribute('@input') || '');

            let matchedEntry = exprToEntry.get(xModel) || exprToEntry.get(vBind) || null;
            if (!matchedEntry && onInput) {
                for (const [expr, entry] of exprToEntry.entries()) {
                    if (onInput.includes(`'${expr}'`) || onInput.includes(`"${expr}"`) || onInput.includes('onWalkinPtsInput') && expr === 'walkinPts') {
                        matchedEntry = entry;
                        break;
                    }
                }
            }
            if (matchedEntry) {
                markEditedElement(ctrl, matchedEntry);
            }
        });
    }

    function applyFreezeToControls(root, submitFormId, frozen) {
        root.dataset.historyFrozen = frozen ? '1' : '0';

        // Mark top date/mode/view/navigation controls as exempt automatically
        const topToolbar = root.querySelector('.hc-card');
        if (topToolbar) {
            topToolbar.querySelectorAll('input[type="date"], select, a, [data-freeze-exempt], button').forEach((btn) => {
                const text = (btn.textContent || '').trim();
                const clickAttr = btn.getAttribute('@click') || '';
                const changeAttr = btn.getAttribute('@change') || '';
                const isNavOrModeOrPreview =
                    btn.tagName === 'A' ||
                    btn.tagName === 'SELECT' ||
                    btn.type === 'date' ||
                    changeAttr.includes('changeShift') ||
                    clickAttr.includes('prevDay') ||
                    clickAttr.includes('nextDay') ||
                    clickAttr.includes('goToToday') ||
                    clickAttr.includes('viewMode') ||
                    clickAttr.includes('setSection') ||
                    clickAttr.includes('openA4Preview') ||
                    btn.hasAttribute('data-freeze-exempt') ||
                    /Today|Mode A|Mode B|Paper-Replica|Guided Form|View|Preview|History|Edit Report/i.test(text);
                if (isNavOrModeOrPreview) {
                    btn.setAttribute('data-freeze-exempt', 'true');
                }
            });
        }

        // Toggle readonly & tabindex on form controls while keeping hover active
        root.querySelectorAll('input:not([type="hidden"]), textarea').forEach((ctrl) => {
            if (ctrl.closest('[data-freeze-exempt]') || ctrl.hasAttribute('data-freeze-exempt')) return;
            if (frozen) {
                if (!ctrl.hasAttribute('data-was-readonly')) {
                    ctrl.dataset.wasReadonly = ctrl.hasAttribute('readonly') ? '1' : '0';
                }
                ctrl.setAttribute('readonly', 'readonly');
            } else if (ctrl.dataset.wasReadonly === '0') {
                ctrl.removeAttribute('readonly');
            }
        });

        // Update submit/draft labels safely & enforce freeze on already-submitted Review/Submit controls
        root.querySelectorAll('button').forEach((btn) => {
            const clickAttr = btn.getAttribute('@click') || '';
            if (clickAttr.includes('openA4Preview = false') || clickAttr.includes('openA4Preview=false')) {
                btn.setAttribute('data-freeze-exempt', 'true');
            }
            if (btn.hasAttribute('data-submitted-frozen') && btn.disabled) {
                btn.setAttribute('aria-disabled', 'true');
            }
        });
    }

    function isInteractiveAllowedWhileFrozen(target) {
        if (!target || !(target instanceof Element)) return true;
        if (target.closest('[data-freeze-exempt]')) return true;
        if (target.closest('#report-edit-history-popover')) return true;
        if (target.closest('a[href]')) return true;
        const btn = target.closest('button');
        if (btn) {
            const clickAttr = btn.getAttribute('@click') || '';
            const text = (btn.textContent || '').trim();
            if (
                clickAttr.includes('prevDay') ||
                clickAttr.includes('nextDay') ||
                clickAttr.includes('goToToday') ||
                clickAttr.includes('viewMode') ||
                clickAttr.includes('setSection') ||
                clickAttr.includes('openA4Preview') ||
                clickAttr.includes('SectionModal') ||
                /Switch to|Prev|Next|Today|Back to Edit|Close|View/i.test(text)
            ) {
                return true;
            }
        }
        return false;
    }

    return {
        register(guardEl, config) {
            const root = guardEl.closest('[x-data]');
            if (!root) return;

            const state = { ...config, root };
            instances.set(guardEl, state);

            applyEditHighlights(root, config.submitFormId, config.history);
            applyFreezeToControls(root, config.submitFormId, config.isFrozen);

            let debounceTimer = null;
            const observer = new MutationObserver(() => {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(() => {
                    applyEditHighlights(root, state.submitFormId, state.history);
                    applyFreezeToControls(root, state.submitFormId, state.isFrozen);
                }, 60);
            });
            observer.observe(root, { childList: true, subtree: true });

            if (!root.dataset.freezeListenersAttached) {
                root.dataset.freezeListenersAttached = '1';
                const guardEvent = (e) => {
                    if (root.dataset.historyFrozen !== '1') return;
                    if (isInteractiveAllowedWhileFrozen(e.target)) return;

                    const isFormControl = e.target instanceof Element && Boolean(
                        e.target.closest('input:not([type="hidden"]), select, textarea, button, label')
                    );
                    if (!isFormControl) return;

                    e.preventDefault();
                    e.stopPropagation();
                    if (e.type === 'click' || e.type === 'beforeinput') {
                        state.onFrozenBlocked?.();
                    }
                };
                root.addEventListener('click', guardEvent, true);
                root.addEventListener('change', guardEvent, true);
                root.addEventListener('beforeinput', guardEvent, true);
                root.addEventListener('keydown', (e) => {
                    if (root.dataset.historyFrozen !== '1') return;
                    if (e.key === 'Tab' || e.key === 'Escape') return;
                    if (isInteractiveAllowedWhileFrozen(e.target)) return;
                    const isCtrl = e.target instanceof Element && Boolean(e.target.closest('input:not([type="hidden"]), select, textarea'));
                    if (isCtrl) {
                        e.preventDefault();
                        e.stopPropagation();
                        state.onFrozenBlocked?.();
                    }
                }, true);
            }
        },
        setFrozen(guardEl, frozen) {
            const state = instances.get(guardEl);
            if (!state) return;
            state.isFrozen = frozen;
            applyFreezeToControls(state.root, state.submitFormId, frozen);
        }
    };
})();
</script>
@endonce
