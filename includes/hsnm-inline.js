/**
 * HSNM Shared Inline AJAX & UI Controller
 * Handles:
 *  - Inline collapsible form/result panels (.hsnm-inline-panel)
 *  - Password visibility eye-toggles ([data-toggle-password])
 *  - AJAX form submissions ([data-ajax-form]) with JSON responses & workspace refresh
 *  - Inline toast feedback (#ajax-toast or auto-injected banner)
 *  - Live filter/search/pagination syncing ([data-hsnm-filter-form])
 */
(function () {
    'use strict';

    var _toastTimer = null;

    function getWorkspaceRoot() {
        return document.querySelector('[data-hsnm-workspace]') || document.querySelector('main') || document.body;
    }

    function ensureToastElement() {
        var toast = document.getElementById('ajax-toast');
        var innerHtml =
            '<div class="flex items-center gap-gutter-sm min-w-0">' +
                '<span id="ajax-toast-icon" class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary shrink-0" aria-hidden="true">check_circle</span>' +
                '<span id="ajax-toast-text" class="font-body text-body-md text-light-on-surface dark:text-dark-on-surface truncate"></span>' +
            '</div>' +
            '<button type="button" id="ajax-toast-close" class="ml-3 text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer" aria-label="Dismiss notification">' +
                '<span class="material-symbols-outlined text-[18px]">close</span>' +
            '</button>';

        if (toast) {
            if (!toast.querySelector('#ajax-toast-text')) {
                toast.setAttribute('role', 'status');
                toast.setAttribute('aria-live', 'polite');
                toast.className = 'hidden items-center justify-between px-gutter-md py-2.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary mb-gutter-md no-print';
                toast.innerHTML = innerHtml;
                var existingClose = toast.querySelector('#ajax-toast-close');
                if (existingClose) {
                    existingClose.addEventListener('click', function () {
                        toast.classList.add('hidden');
                        toast.classList.remove('flex');
                    });
                }
            }
            return toast;
        }

        toast = document.createElement('div');
        toast.id = 'ajax-toast';
        toast.setAttribute('role', 'status');
        toast.setAttribute('aria-live', 'polite');
        toast.className = 'hidden items-center justify-between px-gutter-md py-2.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary mb-gutter-md no-print';
        toast.innerHTML = innerHtml;

        var root = getWorkspaceRoot();
        var header = root.querySelector('header');
        if (header && header.parentNode === root) {
            header.insertAdjacentElement('afterend', toast);
        } else {
            root.insertAdjacentElement('afterbegin', toast);
        }

        var closeBtn = toast.querySelector('#ajax-toast-close');
        if (closeBtn) {
            closeBtn.addEventListener('click', function () {
                toast.classList.add('hidden');
                toast.classList.remove('flex');
            });
        }
        return toast;
    }

    window.showHsnmToast = function (message, type) {
        type = type || 'success';
        var toast = ensureToastElement();
        var textEl = document.getElementById('ajax-toast-text') || toast.querySelector('span:last-child');
        var iconEl = document.getElementById('ajax-toast-icon') || toast.querySelector('.material-symbols-outlined');

        if (textEl) textEl.textContent = message || '';

        toast.classList.remove(
            'border-light-primary', 'dark:border-dark-primary',
            'border-light-error', 'dark:border-dark-error',
            'border-amber-500', 'hidden'
        );
        toast.classList.add('flex');

        if (type === 'error') {
            toast.classList.add('border-light-error', 'dark:border-dark-error');
            if (iconEl) {
                iconEl.textContent = 'error';
                iconEl.classList.remove('text-light-primary', 'dark:text-dark-primary', 'text-amber-500');
                iconEl.classList.add('text-light-error', 'dark:text-dark-error');
            }
        } else if (type === 'warning') {
            toast.classList.add('border-amber-500');
            if (iconEl) {
                iconEl.textContent = 'warning';
                iconEl.classList.remove('text-light-primary', 'dark:text-dark-primary', 'text-light-error', 'dark:text-dark-error');
                iconEl.classList.add('text-amber-500');
            }
        } else {
            toast.classList.add('border-light-primary', 'dark:border-dark-primary');
            if (iconEl) {
                iconEl.textContent = 'check_circle';
                iconEl.classList.remove('text-light-error', 'dark:text-dark-error', 'text-amber-500');
                iconEl.classList.add('text-light-primary', 'dark:text-dark-primary');
            }
        }

        if (_toastTimer) clearTimeout(_toastTimer);
        _toastTimer = setTimeout(function () {
            toast.classList.add('hidden');
            toast.classList.remove('flex');
        }, 5500);
    };

    window.updateHsnmKpis = function (stats) {
        if (!stats || typeof stats !== 'object') return;
        Object.keys(stats).forEach(function (key) {
            document.querySelectorAll('[data-kpi="' + key + '"]').forEach(function (el) {
                var val = stats[key];
                el.textContent = typeof val === 'number' ? val.toLocaleString() : String(val);
            });
        });
    };

    var _refreshController = null;

    window.refreshHsnmWorkspace = function (targetUrl) {
        var url = targetUrl || (window.location.pathname + window.location.search);
        if (_refreshController) {
            try { _refreshController.abort(); } catch (e) {}
        }
        _refreshController = new AbortController();

        return fetch(url, {
            signal: _refreshController.signal,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (res) {
            if (!res.ok) throw new Error('Refresh failed (' + res.status + ')');
            return res.text();
        })
        .then(function (html) {
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var regions = document.querySelectorAll('[data-hsnm-refresh]');
            regions.forEach(function (cur) {
                var key = cur.getAttribute('data-hsnm-refresh');
                var next = doc.querySelector('[data-hsnm-refresh="' + key + '"]');
                if (next) {
                    cur.innerHTML = next.innerHTML;
                }
            });

            if (typeof window.fitHsnmTables === 'function') {
                requestAnimationFrame(window.fitHsnmTables);
            }
            document.dispatchEvent(new CustomEvent('hsnm:workspace-refreshed', { detail: { url: url } }));
            return true;
        })
        .catch(function (err) {
            if (err && err.name === 'AbortError') return false;
            console.error('Workspace refresh error:', err);
            return false;
        });
    };

    // Password visibility toggle
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-toggle-password]');
        if (!btn) return;
        var targetId = btn.getAttribute('data-toggle-password');
        var input = document.getElementById(targetId);
        if (!input) {
            var wrap = btn.closest('.relative');
            if (wrap) input = wrap.querySelector('input');
        }
        if (!input) return;
        var isPass = input.type === 'password';
        input.type = isPass ? 'text' : 'password';
        var icon = btn.querySelector('.material-symbols-outlined');
        if (icon) icon.textContent = isPass ? 'visibility_off' : 'visibility';
    });

    // Inline Panel close button shortcut ([data-close-panel])
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-close-panel]');
        if (!btn) return;
        var panelId = btn.getAttribute('data-close-panel');
        if (!panelId) {
            var panel = btn.closest('.hsnm-inline-panel');
            if (panel) panelId = panel.id;
        }
        if (panelId && typeof window.toggleInlinePanel === 'function') {
            window.toggleInlinePanel(panelId, false, { open: false });
        }
    });

    // Delegated AJAX form submission for [data-ajax-form]
    document.addEventListener('submit', function (e) {
        var form = e.target.closest('form[data-ajax-form]');
        if (!form) return;

        var confirmMsg = form.getAttribute('data-ajax-confirm');
        if (confirmMsg && !window.confirm(confirmMsg)) {
            e.preventDefault();
            return;
        }

        e.preventDefault();

        if (typeof form.reportValidity === 'function' && !form.reportValidity()) {
            return;
        }

        var submitter = e.submitter || null;
        var formData;
        try {
            formData = submitter ? new FormData(form, submitter) : new FormData(form);
        } catch (_) {
            formData = new FormData(form);
        }
        // Fallback: if submitter had name/value and wasn't included (e.g. edge cases), append explicitly
        if (submitter && submitter.name && !formData.has(submitter.name)) {
            formData.append(submitter.name, submitter.value || '');
        }
        if (!formData.has('ajax')) formData.append('ajax', '1');

        var submitBtn = submitter || form.querySelector('button[type="submit"], input[type="submit"]');
        var origHtml = submitBtn ? submitBtn.innerHTML : null;
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.classList.add('opacity-70', 'cursor-wait');
        }

        var panel = form.closest('.hsnm-inline-panel');
        var panelError = panel ? panel.querySelector('[data-panel-error]') : null;
        if (panelError) {
            panelError.classList.add('hidden');
            panelError.textContent = '';
        }

        var actionUrl = form.getAttribute('action') || window.location.pathname + window.location.search;

        fetch(actionUrl, {
            method: (form.getAttribute('method') || 'POST').toUpperCase(),
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (res) {
            var ct = res.headers.get('content-type') || '';
            if (ct.indexOf('application/json') !== -1) {
                return res.json();
            }
            return res.text().then(function (txt) {
                try {
                    return JSON.parse(txt);
                } catch (parseErr) {
                    throw new Error('Unexpected server response.');
                }
            });
        })
        .then(function (data) {
            if (!data || data.success === false || data.ok === false) {
                var errMsg = (data && (data.message || data.error)) || 'Operation failed.';
                if (panelError) {
                    panelError.textContent = errMsg;
                    panelError.classList.remove('hidden');
                }
                window.showHsnmToast(errMsg, 'error');
                form.dispatchEvent(new CustomEvent('hsnm:ajax-error', { bubbles: true, detail: data }));
                return;
            }

            if (typeof window.resetDirtyState === 'function') window.resetDirtyState();

            if (data.stats) {
                window.updateHsnmKpis(data.stats);
            }

            if (data.message) {
                window.showHsnmToast(data.message, 'success');
            }

            var inBulk = !!(window.HSNM_BULK_ACTIVE);
            var closeOnSuccess = form.getAttribute('data-close-on-success') !== 'false';
            var resetOnSuccess = form.getAttribute('data-reset-on-success') !== 'false';

            if (resetOnSuccess && !inBulk) {
                form.reset();
            }
            if (panel && closeOnSuccess && !inBulk && typeof window.toggleInlinePanel === 'function') {
                window.toggleInlinePanel(panel.id, true, { open: false });
            }

            var refreshPromise = form.getAttribute('data-no-refresh') === 'true'
                ? Promise.resolve(true)
                : window.refreshHsnmWorkspace();

            refreshPromise.then(function () {
                form.dispatchEvent(new CustomEvent('hsnm:ajax-saved', { bubbles: true, detail: data }));
            });
        })
        .catch(function (err) {
            var msg = (err && err.message) || 'Network error while saving.';
            if (panelError) {
                panelError.textContent = msg;
                panelError.classList.remove('hidden');
            }
            window.showHsnmToast(msg, 'error');
            form.dispatchEvent(new CustomEvent('hsnm:ajax-error', { bubbles: true, detail: { error: msg } }));
        })
        .finally(function () {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.classList.remove('opacity-70', 'cursor-wait');
                if (origHtml !== null) submitBtn.innerHTML = origHtml;
            }
        });
    });

    // Live filter form & AJAX pagination support
    document.addEventListener('DOMContentLoaded', function () {
        var filterForm = document.querySelector('form[data-hsnm-filter-form]');
        if (filterForm) {
            var searchTimer = null;

            function submitFilterAjax(resetPage) {
                var params = new URLSearchParams(new FormData(filterForm));
                if (resetPage) params.set('page', '1');
                var nextUrl = window.location.pathname + '?' + params.toString();
                window.history.replaceState({}, '', nextUrl);
                window.refreshHsnmWorkspace(nextUrl);
            }

            filterForm.addEventListener('submit', function (e) {
                e.preventDefault();
                submitFilterAjax(true);
            });

            filterForm.querySelectorAll('select').forEach(function (sel) {
                sel.removeAttribute('onchange');
                sel.addEventListener('change', function () {
                    submitFilterAjax(true);
                });
            });

            var searchEl = filterForm.querySelector('input[name="search"], input[type="search"]');
            if (searchEl) {
                searchEl.addEventListener('input', function () {
                    clearTimeout(searchTimer);
                    searchTimer = setTimeout(function () {
                        submitFilterAjax(true);
                    }, 300);
                });
            }
        }

        // Intercept pagination links inside [data-hsnm-table] for reload-free paging
        document.addEventListener('click', function (e) {
            var link = e.target.closest('[data-hsnm-pagination] a[href]');
            if (!link) return;
            var href = link.getAttribute('href');
            if (!href || href.indexOf('export=') !== -1 || href.indexOf('download') !== -1) return;
            e.preventDefault();
            var nextUrl = href.charAt(0) === '?' ? (window.location.pathname + href) : href;
            window.history.replaceState({}, '', nextUrl);
            window.refreshHsnmWorkspace(nextUrl);
        });

        // Deep-link ?open=<panelId> support (e.g. "+ Add Router" from Dashboard)
        var openPanelId = new URLSearchParams(window.location.search).get('open');
        if (openPanelId && typeof window.toggleInlinePanel === 'function') {
            var targetPanel = document.getElementById(openPanelId);
            if (targetPanel && targetPanel.classList.contains('hsnm-inline-panel')) {
                window.toggleInlinePanel(openPanelId, true, { open: true });
            }
        }
    });
})();
