@once
<script>
window.HospitalReportAutosave = window.HospitalReportAutosave || (() => {
    const stateMap = new WeakMap();
    const endpointUrl = @json(route('reports.autosave'));
    const csrfToken = @json(csrf_token());

    function getState(form) {
        if (!stateMap.has(form)) {
            stateMap.set(form, {
                timer: null,
                inFlight: false,
                pendingRetry: false,
                dirty: false,
                lastComponent: null,
            });
        }
        return stateMap.get(form);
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

    function buildPayloadFromForm(form) {
        const fd = new FormData(form);
        fd.delete('_method');
        const reportId = form.dataset.reportId || '';
        if (reportId) {
            fd.set('report_id', reportId);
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
            if (!st.dirty) return;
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

    async function runServerSync(component, submitFormId, { showToast = false } = {}) {
        const form = document.getElementById(submitFormId);
        if (!form) return false;
        attachUnloadFlush(form);

        const root = form.closest('[x-data]');
        if (root && root.dataset.historyFrozen === '1') {
            return false;
        }

        const st = getState(form);
        st.lastComponent = component;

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

            const body = buildPayloadFromForm(form);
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
                } else {
                    component.autosaveStatus = 'local';
                }
                return false;
            }

            const result = await response.json();
            if (result && result.ok) {
                st.dirty = false;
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
            st.dirty = true;
            st.lastComponent = component;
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
            return runServerSync(component, submitFormId, { showToast: true });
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
