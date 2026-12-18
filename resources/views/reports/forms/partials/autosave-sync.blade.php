@once
<script>
window.HospitalReportAutosave = window.HospitalReportAutosave || (() => {
    const stateMap = new WeakMap();
    const endpointUrl = @json(route('reports.autosave'));
    const csrfToken = @json(csrf_token());

    // Fields that must never count as "the user edited the report". The date and shift selectors navigate
    // (or are handled explicitly), so they must not trigger or reshape an autosave on their own.
    const IGNORED_FIELDS = new Set(['_method', '_token', 'report_id', 'allow_submitted_overwrite', 'status', 'report_date', 'shift', 'has_user_changes', 'base_version']);

    function getState(form) {
        if (!stateMap.has(form)) {
            stateMap.set(form, {
                timer: null,
                inFlight: false,
                pendingRetry: false,
                dirty: false,
                lastComponent: null,
                baselineReady: false,
                savedFingerprint: null,
                loadedDate: null,
                loadedShift: null,
                initialReportId: '',
                version: null,
                blocked: false,
                lastStatus: 'idle',
            });
        }
        return stateMap.get(form);
    }

    function fieldValue(form, name) {
        const el = form.querySelector('[name="' + name + '"]');
        return el ? String(el.value || '') : '';
    }

    // Snapshot of the report data in the form. Used to tell real user edits from incidental events.
    function fingerprint(form) {
        const st = getState(form);
        const parts = [];
        new FormData(form).forEach((value, key) => {
            if (IGNORED_FIELDS.has(key)) return;
            parts.push(key + '=' + (typeof value === 'string' ? value : '[file]'));
        });
        // In edit mode the shift may legitimately be corrected on the same report, so it counts as an edit there.
        if (st.initialReportId) {
            parts.push('shift=' + fieldValue(form, 'shift'));
        }
        return parts.join('&');
    }

    function captureBaseline(form) {
        const st = getState(form);
        st.initialReportId = form.dataset.reportId || '';
        st.loadedDate = fieldValue(form, 'report_date');
        st.loadedShift = fieldValue(form, 'shift');
        st.version = form.dataset.reportVersion ? Number(form.dataset.reportVersion) : null;
        st.savedFingerprint = fingerprint(form);
        st.baselineReady = true;
    }

    function captureAllBaselines() {
        document.querySelectorAll('form[id$="-submit-form"]').forEach((form) => {
            if (!getState(form).baselineReady) captureBaseline(form);
        });
    }

    // Wait for Alpine to render the hidden inputs, then remember what the form looked like when it was opened.
    if (document.readyState === 'complete') {
        setTimeout(captureAllBaselines, 800);
    } else {
        window.addEventListener('load', () => setTimeout(captureAllBaselines, 800));
    }

    function hasUserChanges(form) {
        const st = getState(form);
        if (!st.baselineReady) return true;
        return fingerprint(form) !== st.savedFingerprint;
    }

    function ensurePutMethod(form, updateUrl) {
        if (!form || !updateUrl) return;
        form.setAttribute('action', updateUrl);
        let methodInput = form.querySelector('input[name="_method"]');
        if (!methodInput) {
            methodInput = document.createElement('input');
            methodInput.type = 'hidden';
            methodInput.name = '_method';
            form.appendChild(methodInput);
        }
        methodInput.value = 'PUT';
    }

    function replaceCreateUrlWithEdit(editUrl) {
        if (!editUrl || typeof window === 'undefined' || !window.history?.replaceState) return;
        try {
            const current = new URL(window.location.href);
            if (!current.pathname.endsWith('/reports/create')) return;
            const target = new URL(editUrl, window.location.origin);
            const sec = current.searchParams.get('section');
            if (sec) {
                target.searchParams.set('section', sec);
            }
            window.history.replaceState({}, '', target.toString());
        } catch (e) {}
    }

    function buildPayloadFromForm(form, { explicit = false } = {}) {
        const st = getState(form);
        const fd = new FormData(form);
        fd.delete('_method');
        const reportId = form.dataset.reportId || '';
        if (reportId) {
            fd.set('report_id', reportId);
        }
        // Always save under the date the page was opened with. If the user is mid-navigation to another date,
        // the live value belongs to the NEXT page, not to this report.
        if (st.baselineReady && st.loadedDate) {
            fd.set('report_date', st.loadedDate);
        }
        // Shift is only editable on an already-existing report (edit mode). Everywhere else keep the loaded shift.
        if (st.baselineReady && !st.initialReportId && st.loadedShift) {
            fd.set('shift', st.loadedShift);
        }
        if (explicit || hasUserChanges(form)) {
            fd.set('has_user_changes', '1');
        }
        if (reportId && st.version) {
            fd.set('base_version', String(st.version));
        }
        const root = form.closest('[x-data]');
        if (root && root.dataset.historyFrozen === '0') {
            fd.set('allow_submitted_overwrite', '1');
        }
        return fd;
    }

    function attachUnloadFlush(form) {
        if (form.dataset.autosaveUnloadBound === '1') return;
        form.dataset.autosaveUnloadBound = '1';

        window.addEventListener('pagehide', () => {
            const st = getState(form);
            if (!st.dirty || st.blocked || !hasUserChanges(form)) return;
            const root = form.closest('[x-data]');
            if (root && root.dataset.historyFrozen === '1') return;
            try {
                const body = buildPayloadFromForm(form);
                fetch(endpointUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    body,
                    keepalive: true,
                });
                st.dirty = false;
            } catch (e) {}
        });
    }

    async function runServerSync(component, submitFormId, { showToast = false, explicit = false } = {}) {
        const form = document.getElementById(submitFormId);
        if (!form) return false;
        attachUnloadFlush(form);

        const root = form.closest('[x-data]');
        if (root && root.dataset.historyFrozen === '1') {
            return false;
        }

        const st = getState(form);
        st.lastComponent = component;

        if (st.blocked) {
            return false;
        }

        // Nothing changed since the last save/open: do not touch the server (and do not leave the badge on "saving").
        if (!explicit && !hasUserChanges(form)) {
            st.dirty = false;
            component.autosaveStatus = st.lastStatus || 'idle';
            return false;
        }

        if (st.inFlight) {
            st.pendingRetry = true;
            return false;
        }

        st.inFlight = true;
        component.autosaveStatus = 'saving';

        try {
            if (typeof component.$nextTick === 'function') {
                await new Promise(resolve => component.$nextTick(resolve));
            }

            const sentFingerprint = fingerprint(form);
            const body = buildPayloadFromForm(form, { explicit });
            const response = await fetch(endpointUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
                body,
            });

            if (!response.ok) {
                if (response.status === 423) {
                    component.autosaveStatus = 'idle';
                } else if (response.status === 409) {
                    // Stale copy, or the report moved: stop autosaving so we never overwrite newer data.
                    st.blocked = true;
                    component.autosaveStatus = 'idle';
                    let message = 'This report changed elsewhere. Reload the page before editing.';
                    try { message = (await response.json()).message || message; } catch (e) {}
                    if (typeof component.serverSaveToast !== 'undefined') {
                        component.serverSaveToast = '\u26A0 ' + message;
                    }
                } else {
                    component.autosaveStatus = 'local';
                }
                return false;
            }

            const result = await response.json();
            if (result && result.ok && result.skipped) {
                // Server declined to create a report because nothing was actually entered.
                st.dirty = false;
                component.autosaveStatus = st.lastStatus || 'idle';
                return result;
            }
            if (result && result.ok) {
                st.dirty = false;
                st.savedFingerprint = sentFingerprint;
                st.lastStatus = 'saved';
                if (result.version) {
                    st.version = Number(result.version);
                }
                if (result.report_id) {
                    form.dataset.reportId = String(result.report_id);
                }
                if (result.update_url) {
                    ensurePutMethod(form, result.update_url);
                }
                if (result.edit_url) {
                    replaceCreateUrlWithEdit(result.edit_url);
                }
                const savedAt = result.saved_at || new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                component.lastAutosavedAt = savedAt;
                component.autosaveStatus = 'saved';
                if (showToast && typeof component.serverSaveToast !== 'undefined') {
                    component.serverSaveToast = '✓ Draft saved to server at ' + savedAt;
                    setTimeout(() => {
                        if (component.serverSaveToast && component.serverSaveToast.startsWith('✓ Draft saved')) {
                            component.serverSaveToast = '';
                        }
                    }, 4000);
                }
                return result;
            }
            component.autosaveStatus = 'local';
            return false;
        } catch (e) {
            component.autosaveStatus = 'local';
            return false;
        } finally {
            st.inFlight = false;
            if (st.pendingRetry) {
                st.pendingRetry = false;
                setTimeout(() => runServerSync(st.lastComponent || component, submitFormId), 250);
            }
        }
    }

    return {
        schedule(component, submitFormId, delayMs = 850) {
            const form = document.getElementById(submitFormId);
            if (!form) return;
            attachUnloadFlush(form);
            const root = form.closest('[x-data]');
            if (root && root.dataset.historyFrozen === '1') return;

            const st = getState(form);
            st.lastComponent = component;
            if (st.blocked) {
                return;
            }
            // Selecting a date/shift, searching, opening a modal... change nothing in the report data. Ignore them.
            if (!hasUserChanges(form)) {
                component.autosaveStatus = st.lastStatus || 'idle';
                return;
            }
            st.dirty = true;
            component.autosaveStatus = 'saving';

            clearTimeout(st.timer);
            st.timer = setTimeout(() => {
                runServerSync(component, submitFormId);
            }, delayMs);
        },
        async saveNow(component, submitFormId) {
            const form = document.getElementById(submitFormId);
            if (form) {
                const st = getState(form);
                clearTimeout(st.timer);
                st.dirty = true;
            }
            // Explicit "Save Draft" click: always save, even if the form is untouched.
            return runServerSync(component, submitFormId, { showToast: true, explicit: true });
        },
        clearPending(submitFormId) {
            const form = document.getElementById(submitFormId);
            if (!form) return;
            const st = getState(form);
            clearTimeout(st.timer);
            st.dirty = false;
            st.pendingRetry = false;
        }
    };
})();
</script>
@endonce
