/**
 * HSNM Bulk Edit Controller
 *
 * How it works:
 *  1. Tick checkboxes → floating bar appears.
 *  2. "Edit Selected" opens the first item's edit modal.
 *  3. Edit fields, then click Next in the floating bar.
 *     → If there are unsaved changes (isFormDirty=true):
 *        auto-clicks the form's submit button to save,
 *        stores the remaining bulk session in sessionStorage,
 *        page reloads (normal POST), then auto-resumes.
 *     → If form is clean: navigates without saving.
 *  4. After page reload, restoreBulkSession() reopens the next item.
 */
(function () {
    'use strict';

    var _items        = [];   // collected JSON objects for selected rows
    var _idx          = -1;   // current position in _items
    var _inBulk       = false;

    // ── SessionStorage key ─────────────────────────────────────────────────
    var SESSION_KEY = 'hsnm_bulk_edit';

    // ── Save / Restore session across page reloads ─────────────────────────
    function saveSession(nextIdx) {
        try {
            sessionStorage.setItem(SESSION_KEY, JSON.stringify({
                items : _items,
                index : nextIdx
            }));
        } catch (e) {}
    }

    function restoreSession() {
        try {
            var raw = sessionStorage.getItem(SESSION_KEY);
            if (!raw) return;
            sessionStorage.removeItem(SESSION_KEY);
            var data = JSON.parse(raw);
            if (!data || !Array.isArray(data.items) || data.items.length === 0) return;

            _items   = data.items;
            _idx     = typeof data.index === 'number' ? data.index : 0;
            _inBulk  = true;

            // Show the floating bar (checkboxes may have been reset by reload)
            setTimeout(function () {
                var bar   = document.getElementById('bulk-edit-bar');
                var count = document.getElementById('bulk-bar-count');
                if (bar)   bar.style.display = 'flex';
                if (count) count.textContent  = _items.length;
                window.HSNM_BULK_ACTIVE = true;
                setNavVisible(true);

                if (_idx < _items.length) {
                    showItem(_idx);
                } else {
                    // All items done
                    endBulk();
                }
            }, 450);
        } catch (e) {}
    }

    // ── Floating action bar ────────────────────────────────────────────────
    function injectBar() {
        if (document.getElementById('bulk-edit-bar')) return;
        var bar = document.createElement('div');
        bar.id  = 'bulk-edit-bar';
        bar.innerHTML = [
            '<div class="flex items-center gap-2">',
                '<span class="material-symbols-outlined text-light-primary dark:text-dark-primary text-[20px]">checklist</span>',
                '<span id="bulk-bar-count" class="text-sm font-bold text-light-on-surface dark:text-dark-on-surface"></span>',
                '<span class="text-light-outline dark:text-dark-outline text-xs">selected</span>',
            '</div>',
            '<div id="bulk-nav-controls" class="hidden items-center gap-2">',
                '<button id="bulk-prev-btn" type="button"',
                    'class="flex items-center gap-1 px-3 py-2 text-xs font-bold rounded',
                    ' bg-light-surface-container-high dark:bg-dark-surface-container-high text-light-on-surface-variant dark:text-dark-on-surface-variant',
                    ' border border-light-outline-variant dark:border-dark-outline-variant hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest transition-colors cursor-pointer">',
                    '<span class="material-symbols-outlined text-[16px]">arrow_back</span> Prev',
                '</button>',
                '<span id="bulk-counter" class="text-xs text-light-outline dark:text-dark-outline min-w-[44px] text-center font-mono tabular-nums"></span>',
                '<button id="bulk-next-btn" type="button"',
                    'class="flex items-center gap-1 px-3 py-2 text-xs font-bold rounded',
                    ' bg-light-surface-container-high dark:bg-dark-surface-container-high text-light-on-surface-variant dark:text-dark-on-surface-variant',
                    ' border border-light-outline-variant dark:border-dark-outline-variant hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest transition-colors cursor-pointer">',
                    'Next <span class="material-symbols-outlined text-[16px]">arrow_forward</span>',
                '</button>',
            '</div>',
            '<div class="flex items-center gap-2">',
                '<button id="bulk-edit-btn" type="button"',
                    'class="flex items-center gap-2 px-4 py-2 bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container text-xs font-bold',
                    ' rounded hover:opacity-90 transition-opacity cursor-pointer">',
                    '<span class="material-symbols-outlined text-[16px]">edit_note</span> Edit Selected',
                '</button>',
                '<button id="bulk-deselect-btn" type="button"',
                    'class="flex items-center gap-2 px-3 py-2 bg-light-surface-container-high dark:bg-dark-surface-container-high',
                    ' border border-light-outline-variant dark:border-dark-outline-variant',
                    ' text-light-on-surface-variant dark:text-dark-on-surface-variant text-xs font-bold rounded',
                    ' hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest transition-colors cursor-pointer">',
                    '<span class="material-symbols-outlined text-[16px]">close</span> Deselect All',
                '</button>',
            '</div>'
        ].join('');

        bar.className = 'no-print';
        bar.style.cssText = [
            'display:none;',
            'position:fixed;',
            'bottom:24px;',
            'left:50%;',
            'transform:translateX(-50%);',
            'z-index:9999;',
            'border:1px solid rgba(78,222,163,.35);',
            'border-radius:12px;',
            'padding:12px 20px;',
            'box-shadow:0 8px 32px rgba(0,0,0,.28),0 0 0 1px rgba(60,74,66,.4);',
            'align-items:center;',
            'gap:16px;',
            'min-width:320px;',
            'backdrop-filter:blur(12px);',
            'background:rgba(255,255,255,.97);'
        ].join('');

        if (document.documentElement.classList.contains('dark')) {
            bar.style.background = 'rgba(25,32,42,.97)';
        }
        document.body.appendChild(bar);

        document.getElementById('bulk-edit-btn').addEventListener('click', startBulk);
        document.getElementById('bulk-deselect-btn').addEventListener('click', deselectAll);
        document.getElementById('bulk-prev-btn').addEventListener('click', function (e) {
            e.stopPropagation();
            navigate(-1);
        });
        document.getElementById('bulk-next-btn').addEventListener('click', function (e) {
            e.stopPropagation();
            navigate(1);
        });
    }

    // ── Collect JSON from checked rows ─────────────────────────────────────
    function collect() {
        _items = [];
        document.querySelectorAll('.item-checkbox:checked').forEach(function (cb) {
            var tr  = cb.closest('tr');
            var raw = tr ? tr.getAttribute('data-item') : null;
            if (raw) { try { _items.push(JSON.parse(raw)); } catch (e) {} }
        });
        return _items;
    }

    var _pendingNextIdx = null;

    // ── Start bulk session ─────────────────────────────────────────────────
    function startBulk() {
        collect();
        if (_items.length === 0) {
            alert('No items selected, or rows are missing data-item attributes.');
            return;
        }
        _idx     = 0;
        _inBulk  = true;
        window.HSNM_BULK_ACTIVE = true;
        setNavVisible(true);
        showItem(_idx);
    }

    // ── Show the item at _idx ──────────────────────────────────────────────
    function showItem(index) {
        var item = _items[index];
        if (!item) return;

        if (typeof window.resetDirtyState === 'function') window.resetDirtyState();

        var visibleModal = getVisibleModal();
        var origModal    = window.toggleModal;
        var origPanel    = window.toggleInlinePanel;

        if (visibleModal) {
            window.toggleModal = function (id) {
                var el = document.getElementById(id);
                if (el) el.classList.remove('hidden');
                window.toggleModal = origModal;
            };
            window.toggleInlinePanel = function (id) {
                var el = document.getElementById(id);
                if (el) el.classList.remove('hidden');
                window.toggleInlinePanel = origPanel;
            };
        }

        if (typeof window.openEditModal === 'function') {
            window.openEditModal(item);
        }

        if (window.toggleModal !== origModal) window.toggleModal = origModal;
        if (window.toggleInlinePanel !== origPanel) window.toggleInlinePanel = origPanel;

        setTimeout(function () {
            var m = visibleModal || getVisibleModal();
            if (m) {
                m.classList.remove('hidden');
                if (m.style.display === 'none') m.style.display = '';
            }
            updateCounter();
        }, 50);
    }

    // ── Navigate Prev / Next ───────────────────────────────────────────────
    function navigate(dir) {
        var next = _idx + dir;
        if (next < 0 || next >= _items.length) return;

        if (window.isFormDirty) {
            var form = getOpenForm();
            if (form) {
                if (form.hasAttribute('data-ajax-form')) {
                    _pendingNextIdx = next;
                    if (typeof window.resetDirtyState === 'function') window.resetDirtyState();
                    var ajaxBtn = form.querySelector('button[type=submit], input[type=submit]');
                    if (ajaxBtn) { ajaxBtn.click(); } else { form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true })); }
                    return;
                }
                saveSession(next);
                if (typeof window.resetDirtyState === 'function') window.resetDirtyState();
                var btn = form.querySelector('button[type=submit], input[type=submit]');
                if (btn) { btn.click(); } else { form.submit(); }
                return;
            }
        }

        _idx = next;
        showItem(_idx);
    }

    // ── End bulk mode ──────────────────────────────────────────────────────
    function endBulk() {
        _inBulk = false;
        _pendingNextIdx = null;
        window.HSNM_BULK_ACTIVE = false;
        setNavVisible(false);
        var m = getVisibleModal();
        if (m && m.classList.contains('hsnm-inline-panel') && typeof window.toggleInlinePanel === 'function') {
            window.toggleInlinePanel(m.id, true, { open: false });
        }
        var bar = document.getElementById('bulk-edit-bar');
        if (bar) bar.style.display = 'none';
    }

    // ── Helpers ────────────────────────────────────────────────────────────
    function getVisibleModal() {
        var els = document.querySelectorAll('[data-inline-edit-panel],[id*="edit"][id*="Panel"],[id*="Edit"][id*="Panel"],[id*="edit"][id*="odal"],[id*="Edit"][id*="odal"]');
        for (var i = 0; i < els.length; i++) {
            var el = els[i];
            if (!el.classList.contains('hidden') &&
                getComputedStyle(el).display !== 'none') {
                return el;
            }
        }
        return null;
    }

    function getOpenForm() {
        var m = getVisibleModal();
        return m ? m.querySelector('form') : null;
    }

    function setNavVisible(show) {
        var ctrl = document.getElementById('bulk-nav-controls');
        if (!ctrl) return;
        ctrl.classList.toggle('hidden', !show);
        ctrl.classList.toggle('flex', show);
    }

    function updateCounter() {
        var counter = document.getElementById('bulk-counter');
        var prev    = document.getElementById('bulk-prev-btn');
        var next    = document.getElementById('bulk-next-btn');
        if (counter) counter.textContent = (_idx + 1) + ' / ' + _items.length;
        if (prev) { prev.disabled = (_idx === 0);                      prev.style.opacity = prev.disabled ? '0.35' : '1'; }
        if (next) { next.disabled = (_idx >= _items.length - 1);       next.style.opacity = next.disabled ? '0.35' : '1'; }
    }

    // ── Checkbox state → floating bar ─────────────────────────────────────
    function onCheck() {
        var checked = document.querySelectorAll('.item-checkbox:checked');
        var bar     = document.getElementById('bulk-edit-bar');
        var count   = document.getElementById('bulk-bar-count');
        if (checked.length > 0 || _inBulk) {
            if (bar)   bar.style.display = 'flex';
            if (count) count.textContent  = _inBulk ? _items.length : checked.length;
            if (!_inBulk) setNavVisible(false);
        } else {
            if (bar) bar.style.display = 'none';
            _inBulk = false;
            window.HSNM_BULK_ACTIVE = false;
            setNavVisible(false);
        }
    }

    function deselectAll() {
        document.querySelectorAll('.item-checkbox').forEach(function (cb) { cb.checked = false; });
        var h = document.querySelector('thead input[type=checkbox]');
        if (h) h.checked = false;
        endBulk();
        onCheck();
    }

    function attachListeners() {
        document.addEventListener('change', function (e) {
            if (e.target.classList.contains('item-checkbox')) onCheck();
            if (e.target.closest && e.target.closest('thead') && e.target.type === 'checkbox') {
                setTimeout(onCheck, 15);
            }
        });

        // After an AJAX edit save in bulk mode, advance inline without reload
        document.addEventListener('hsnm:ajax-saved', function (e) {
            if (!_inBulk) return;
            var form = e.target;
            if (!form || !form.closest || !form.closest('.hsnm-inline-panel')) return;

            var targetIdx = (_pendingNextIdx !== null) ? _pendingNextIdx : (_idx + 1);
            _pendingNextIdx = null;

            if (targetIdx >= 0 && targetIdx < _items.length) {
                _idx = targetIdx;
                showItem(_idx);
            } else {
                endBulk();
            }
        });

        document.addEventListener('hsnm:workspace-refreshed', function () {
            onCheck();
        });

        // Legacy non-AJAX form submit while in bulk mode
        document.addEventListener('submit', function (e) {
            if (!_inBulk) return;
            var form = e.target;
            if (form.hasAttribute('data-ajax-form')) return;
            if (!form.closest || !form.closest('.fixed.inset-0')) return;

            if (typeof window.resetDirtyState === 'function') window.resetDirtyState();

            var nextIdx = _idx + 1;
            if (nextIdx < _items.length) {
                saveSession(nextIdx);
            }
        }, true);
    }

    function observeTable() {
        var tbody = document.querySelector('tbody');
        if (!tbody) return;
        new MutationObserver(function () { onCheck(); })
            .observe(tbody, { childList: true, subtree: true });
    }

    function init() {
        injectBar();
        attachListeners();
        observeTable();
        restoreSession();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

})();
