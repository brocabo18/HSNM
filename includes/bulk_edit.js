/**
 * HSNM Bulk Edit & Persistent Multi-Search Selection Controller
 *
 * How it works:
 *  1. Tick checkboxes across one or multiple live searches / pages.
 *     Selection is persisted per module (in memory + sessionStorage) so
 *     live searching again or paging preserves earlier selections.
 *  2. Floating bar shows total selected count (click count to inspect/remove
 *     individual items) and "Edit Selected" (when the module supports editing).
 *  3. "Edit Selected" steps through all selected items with Prev / Next.
 *     -> If there are unsaved changes (window.isFormDirty === true), clicking
 *        Prev/Next auto-submits the form, saves via AJAX (or POST), and advances.
 *     -> Saving the last item finishes bulk mode and clears the selection.
 *     -> Closing/canceling the edit panel mid-bulk exits bulk mode while
 *        keeping the current selection intact.
 */
(function () {
    'use strict';

    var ROW_CB_SELECTOR = '.item-checkbox, .row-checkbox';
    var SESSION_KEY     = 'hsnm_bulk_edit';
    var SELECTION_KEY   = 'hsnm_multi_select:' + window.location.pathname;

    var _items             = [];   // snapshot array for active bulk edit session
    var _idx               = -1;   // current position in _items
    var _inBulk            = false;
    var _pendingNextIdx    = null;
    var _transitioningItem = false;
    var _isRestoring       = false;

    // Ordered multi-search selection store
    var _selectionOrder = [];      // array of string IDs
    var _selectionData  = {};      // id -> { id, item, label }

    // ── Selection Storage Helpers ──────────────────────────────────────────
    function saveSelection() {
        try {
            if (_selectionOrder.length === 0) {
                sessionStorage.removeItem(SELECTION_KEY);
                return;
            }
            sessionStorage.setItem(SELECTION_KEY, JSON.stringify({
                order: _selectionOrder,
                data : _selectionData
            }));
        } catch (e) {}
    }

    function loadSelection() {
        try {
            var raw = sessionStorage.getItem(SELECTION_KEY);
            if (!raw) return;
            var parsed = JSON.parse(raw);
            if (!parsed || !Array.isArray(parsed.order) || typeof parsed.data !== 'object') return;
            _selectionOrder = [];
            _selectionData  = {};
            parsed.order.forEach(function (id) {
                var key = String(id);
                if (parsed.data[key]) {
                    _selectionOrder.push(key);
                    _selectionData[key] = parsed.data[key];
                }
            });
        } catch (e) {}
    }

    function getRowItem(cb) {
        var tr = cb ? cb.closest('tr') : null;
        if (!tr) return null;
        var raw = tr.getAttribute('data-item');
        if (!raw) return null;
        try {
            return JSON.parse(raw);
        } catch (e) {
            return null;
        }
    }

    function getRowId(cb) {
        if (!cb) return null;
        var attrVal = (cb.getAttribute('value') || '').trim();
        if (attrVal && attrVal !== 'on') return attrVal;

        var item = getRowItem(cb);
        if (item && item.id !== undefined && item.id !== null && String(item.id) !== '') {
            return String(item.id);
        }

        var tr = cb.closest('tr');
        if (tr) {
            var idInput = tr.querySelector('input[name="id"]');
            if (idInput && idInput.value) return String(idInput.value);
            if (tr.id) return String(tr.id);
        }
        return null;
    }

    function buildLabel(item, id) {
        if (!item || typeof item !== 'object') return '#' + id;
        var primary = item.control_number || item.control_id || item.ip_address ||
                      item.ssid || item.switch_id || item.ics_no || item.printer_no ||
                      item.local_number || item.system_name || item.location || '';
        var secondary = item.end_user || item.hostname || item.department ||
                        item.person_responsible || item.user_accountable || item.display_name || '';
        if (primary && secondary && String(primary) !== String(secondary)) {
            return String(primary) + ' — ' + String(secondary);
        }
        return String(primary || secondary || ('#' + id));
    }

    function addToSelection(id, item) {
        if (!id) return;
        var key = String(id);
        if (!_selectionData[key]) {
            _selectionOrder.push(key);
        }
        var existingItem = _selectionData[key] ? _selectionData[key].item : null;
        var finalItem = item || existingItem || { id: key };
        _selectionData[key] = {
            id   : key,
            item : finalItem,
            label: buildLabel(finalItem, key)
        };
    }

    function removeFromSelection(id) {
        if (!id) return;
        var key = String(id);
        if (!_selectionData[key]) return;
        delete _selectionData[key];
        _selectionOrder = _selectionOrder.filter(function (existing) {
            return existing !== key;
        });
    }

    function clearSelectionStore() {
        _selectionOrder = [];
        _selectionData  = {};
        saveSelection();
    }

    function getSelectedIds() {
        return _selectionOrder.slice();
    }

    function getSelectedItems() {
        var list = [];
        _selectionOrder.forEach(function (key) {
            var entry = _selectionData[key];
            if (entry && entry.item) {
                list.push(entry.item);
            }
        });
        return list;
    }

    // ── DOM <-> Selection Synchronization ──────────────────────────────────
    function updateMasterCheckbox() {
        var cbs = document.querySelectorAll(ROW_CB_SELECTOR);
        var master = document.querySelector('thead input[type="checkbox"]');
        if (!master) return;

        if (cbs.length === 0) {
            master.checked = false;
            master.indeterminate = false;
            return;
        }
        var checkedCount = 0;
        for (var i = 0; i < cbs.length; i++) {
            if (cbs[i].checked) checkedCount++;
        }
        master.checked = (checkedCount > 0 && checkedCount === cbs.length);
        master.indeterminate = (checkedCount > 0 && checkedCount < cbs.length);
    }

    function restoreDom() {
        if (_isRestoring) return;
        _isRestoring = true;
        try {
            var changed = false;
            document.querySelectorAll(ROW_CB_SELECTOR).forEach(function (cb) {
                var id = getRowId(cb);
                var isSelected = !!(id && _selectionData[id]);
                if (cb.checked !== isSelected) {
                    cb.checked = isSelected;
                }
                if (isSelected) {
                    var freshItem = getRowItem(cb);
                    if (freshItem) {
                        _selectionData[id].item  = freshItem;
                        _selectionData[id].label = buildLabel(freshItem, id);
                        changed = true;
                    }
                }
            });
            if (changed) saveSelection();
            updateMasterCheckbox();
            onCheck();
            if (typeof window.updateSelectedCount === 'function') {
                window.updateSelectedCount();
            }
        } finally {
            _isRestoring = false;
        }
    }

    function syncFromDom() {
        document.querySelectorAll(ROW_CB_SELECTOR).forEach(function (cb) {
            var id = getRowId(cb);
            if (!id) return;
            if (cb.checked) {
                addToSelection(id, getRowItem(cb));
            } else {
                removeFromSelection(id);
            }
        });
        saveSelection();
        updateMasterCheckbox();
        onCheck();
        if (typeof window.updateSelectedCount === 'function') {
            window.updateSelectedCount();
        }
    }

    // ── Save / Restore bulk session across legacy page reloads ─────────────
    function saveSession(nextIdx) {
        try {
            sessionStorage.setItem(SESSION_KEY, JSON.stringify({
                items: _items,
                index: nextIdx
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

            _items  = data.items;
            _idx    = typeof data.index === 'number' ? data.index : 0;
            _inBulk = true;

            setTimeout(function () {
                window.HSNM_BULK_ACTIVE = true;
                setNavVisible(true);
                syncBarsVisibility();

                if (_idx < _items.length) {
                    showItem(_idx);
                } else {
                    endBulk(true);
                }
            }, 450);
        } catch (e) {}
    }

    // ── Floating action bar & selection review popover ─────────────────────
    function injectBar() {
        if (document.getElementById('bulk-edit-bar')) return;
        var bar = document.createElement('div');
        bar.id  = 'bulk-edit-bar';
        bar.innerHTML = [
            '<div id="bulk-selected-popover" class="hidden absolute bottom-full left-0 mb-2 w-72 max-h-60 overflow-y-auto rounded-lg border border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container-low dark:bg-dark-surface-container-low shadow-2xl p-2 text-xs"></div>',
            '<button id="bulk-count-btn" type="button" title="Click to review selected items"',
                'class="flex items-center gap-2 px-2 py-1 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high transition-colors cursor-pointer">',
                '<span class="material-symbols-outlined text-light-primary dark:text-dark-primary text-[20px]">checklist</span>',
                '<span id="bulk-bar-count" class="text-sm font-bold text-light-on-surface dark:text-dark-on-surface tabular-nums"></span>',
                '<span class="text-light-outline dark:text-dark-outline text-xs">selected</span>',
                '<span class="material-symbols-outlined text-light-outline dark:text-dark-outline text-[16px]">expand_less</span>',
            '</button>',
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

        document.getElementById('bulk-count-btn').addEventListener('click', function (e) {
            e.stopPropagation();
            var pop = document.getElementById('bulk-selected-popover');
            if (!pop) return;
            var willOpen = pop.classList.contains('hidden');
            if (willOpen) renderSelectedPopover();
            pop.classList.toggle('hidden', !willOpen);
        });

        document.addEventListener('click', function (e) {
            var pop = document.getElementById('bulk-selected-popover');
            var barEl = document.getElementById('bulk-edit-bar');
            if (pop && !pop.classList.contains('hidden') && barEl && !barEl.contains(e.target)) {
                pop.classList.add('hidden');
            }
        });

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

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function renderSelectedPopover() {
        var pop = document.getElementById('bulk-selected-popover');
        if (!pop) return;
        if (_selectionOrder.length === 0) {
            pop.innerHTML = '<div class="p-2 text-center text-light-outline dark:text-dark-outline">No items selected</div>';
            return;
        }
        var html = '<div class="px-2 py-1 mb-1 border-b border-light-outline-variant dark:border-dark-outline-variant font-bold text-light-outline dark:text-dark-outline uppercase text-[10px]">Selected Items (' + _selectionOrder.length + ')</div>';
        html += '<div class="space-y-1">';
        _selectionOrder.forEach(function (id, i) {
            var entry = _selectionData[id];
            if (!entry) return;
            html += '<div class="flex items-center justify-between gap-2 px-2 py-1 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high">';
            html += '<span class="truncate font-mono text-light-on-surface dark:text-dark-on-surface">' + (i + 1) + '. ' + escapeHtml(entry.label) + '</span>';
            html += '<button type="button" data-bulk-remove-id="' + escapeHtml(id) + '" title="Remove from selection" class="shrink-0 text-light-outline dark:text-dark-outline hover:text-light-error dark:hover:text-dark-error cursor-pointer">&times;</button>';
            html += '</div>';
        });
        html += '</div>';
        pop.innerHTML = html;

        pop.querySelectorAll('[data-bulk-remove-id]').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                var rid = btn.getAttribute('data-bulk-remove-id');
                removeFromSelection(rid);
                saveSelection();
                restoreDom();
                renderSelectedPopover();
                if (_selectionOrder.length === 0) {
                    pop.classList.add('hidden');
                }
            });
        });
    }

    function syncBarsVisibility() {
        var bar           = document.getElementById('bulk-edit-bar');
        var countEl       = document.getElementById('bulk-bar-count');
        var editBtn       = document.getElementById('bulk-edit-btn');
        var satBar        = document.getElementById('floatingBulkBar');
        var totalSelected = _selectionOrder.length;
        var canEdit       = (typeof window.openEditModal === 'function');

        if (editBtn) {
            editBtn.style.display = (!_inBulk && canEdit) ? 'flex' : 'none';
        }

        if (_inBulk) {
            if (satBar) satBar.classList.add('hidden');
            if (bar)    bar.style.display = 'flex';
            if (countEl) countEl.textContent = _items.length;
            setNavVisible(true);
            return;
        }

        // If module has its own #floatingBulkBar (e.g. satellite IPs), let it own the bar when not in edit mode
        if (satBar) {
            if (bar) bar.style.display = 'none';
            return;
        }

        if (totalSelected > 0) {
            if (bar)     bar.style.display = 'flex';
            if (countEl) countEl.textContent = totalSelected;
            setNavVisible(false);
        } else {
            if (bar) bar.style.display = 'none';
            var pop = document.getElementById('bulk-selected-popover');
            if (pop) pop.classList.add('hidden');
            window.HSNM_BULK_ACTIVE = false;
            setNavVisible(false);
        }
    }

    // ── Collect JSON from persistent selection (fallback to DOM) ───────────
    function collect() {
        var selected = getSelectedItems();
        if (selected.length === 0) {
            syncFromDom();
            selected = getSelectedItems();
        }
        _items = selected.filter(function (obj) {
            return obj && typeof obj === 'object' && Object.keys(obj).length > 0 && !(Object.keys(obj).length === 1 && obj.id && Object.keys(obj)[0] === 'id' && !document.querySelector('tr[data-item]'));
        });
        return _items;
    }

    // ── Start bulk session ─────────────────────────────────────────────────
    function startBulk() {
        collect();
        if (_items.length === 0) {
            alert('No items selected, or rows are missing data-item attributes.');
            return;
        }
        if (typeof window.openEditModal !== 'function') {
            alert('Inline editing is not available on this page.');
            return;
        }
        var pop = document.getElementById('bulk-selected-popover');
        if (pop) pop.classList.add('hidden');

        _idx    = 0;
        _inBulk = true;
        window.HSNM_BULK_ACTIVE = true;
        syncBarsVisibility();
        showItem(_idx);
    }

    // ── Show the item at _idx ──────────────────────────────────────────────
    function showItem(index) {
        var item = _items[index];
        if (!item) return;

        _transitioningItem = true;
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
            _transitioningItem = false;
        }, 60);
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
                    if (ajaxBtn) {
                        ajaxBtn.click();
                    } else {
                        form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
                    }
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
    function endBulk(clearAllAfter) {
        _inBulk = false;
        _pendingNextIdx = null;
        window.HSNM_BULK_ACTIVE = false;
        setNavVisible(false);

        var m = getVisibleModal();
        if (m && m.classList.contains('hsnm-inline-panel') && typeof window.toggleInlinePanel === 'function') {
            window.toggleInlinePanel(m.id, true, { open: false });
        }

        if (clearAllAfter) {
            clearSelectionStore();
            restoreDom();
        } else {
            syncBarsVisibility();
            if (typeof window.updateSelectedCount === 'function') {
                window.updateSelectedCount();
            }
        }
    }

    // ── Helpers ────────────────────────────────────────────────────────────
    function getVisibleModal() {
        var els = document.querySelectorAll('[data-inline-edit-panel],[id*="edit"][id*="Panel"],[id*="Edit"][id*="Panel"],[id*="edit"][id*="odal"],[id*="Edit"][id*="odal"]');
        for (var i = 0; i < els.length; i++) {
            var el = els[i];
            if (!el.classList.contains('hidden') && getComputedStyle(el).display !== 'none') {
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
        if (prev) { prev.disabled = (_idx === 0);                prev.style.opacity = prev.disabled ? '0.35' : '1'; }
        if (next) { next.disabled = (_idx >= _items.length - 1); next.style.opacity = next.disabled ? '0.35' : '1'; }
    }

    // ── Checkbox state -> floating bar ─────────────────────────────────────
    function onCheck() {
        syncBarsVisibility();
        var pop = document.getElementById('bulk-selected-popover');
        if (pop && !pop.classList.contains('hidden')) {
            renderSelectedPopover();
        }
    }

    function deselectAll() {
        clearSelectionStore();
        document.querySelectorAll(ROW_CB_SELECTOR).forEach(function (cb) { cb.checked = false; });
        var h = document.querySelector('thead input[type=checkbox]');
        if (h) {
            h.checked = false;
            h.indeterminate = false;
        }
        if (_inBulk) {
            endBulk(true);
        } else {
            onCheck();
            if (typeof window.updateSelectedCount === 'function') {
                window.updateSelectedCount();
            }
        }
    }

    function attachListeners() {
        document.addEventListener('change', function (e) {
            if (_isRestoring) return;
            var target = e.target;
            if (!target) return;

            if (target.matches && target.matches(ROW_CB_SELECTOR)) {
                var id = getRowId(target);
                if (id) {
                    if (target.checked) {
                        addToSelection(id, getRowItem(target));
                    } else {
                        removeFromSelection(id);
                    }
                    saveSelection();
                }
                updateMasterCheckbox();
                onCheck();
                if (typeof window.updateSelectedCount === 'function') {
                    window.updateSelectedCount();
                }
                return;
            }

            if (target.closest && target.closest('thead') && target.type === 'checkbox') {
                setTimeout(function () {
                    syncFromDom();
                }, 15);
            }
        });

        // After an AJAX edit save in bulk mode, advance inline without reload
        document.addEventListener('hsnm:ajax-saved', function (e) {
            if (!_inBulk) return;
            var form = e.target;
            if (!form || !form.closest || !form.closest('.hsnm-inline-panel')) return;

            // Refresh snapshot of just-edited item from DOM if visible
            var currentItem = _items[_idx];
            if (currentItem && currentItem.id !== undefined && _selectionData[String(currentItem.id)]) {
                _items[_idx] = _selectionData[String(currentItem.id)].item;
            }

            var targetIdx = (_pendingNextIdx !== null) ? _pendingNextIdx : (_idx + 1);
            _pendingNextIdx = null;

            if (targetIdx >= 0 && targetIdx < _items.length) {
                _idx = targetIdx;
                showItem(_idx);
            } else {
                endBulk(true);
                if ((!e.detail || !e.detail.message) && typeof window.showHsnmToast === 'function') {
                    window.showHsnmToast('Completed editing all selected items.', 'success');
                }
            }
        });

        document.addEventListener('hsnm:workspace-refreshed', function () {
            restoreDom();
        });

        // If user closes edit panel manually during bulk mode, exit bulk edit without losing selections
        document.addEventListener('click', function (e) {
            if (!_inBulk || _transitioningItem) return;
            var closeTrigger = e.target.closest('[data-close-panel]');
            if (closeTrigger) {
                setTimeout(function () {
                    if (_inBulk && !_transitioningItem && !getVisibleModal()) {
                        endBulk(false);
                    }
                }, 50);
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && _inBulk && !_transitioningItem) {
                setTimeout(function () {
                    if (_inBulk && !_transitioningItem && !getVisibleModal()) {
                        endBulk(false);
                    }
                }, 50);
            }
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
        var root = document.querySelector('[data-hsnm-workspace]') || document.querySelector('main') || document.body;
        if (!root) return;

        var timer = null;
        new MutationObserver(function (mutations) {
            if (_isRestoring) return;
            var shouldRestore = false;
            for (var i = 0; i < mutations.length; i++) {
                var m = mutations[i];
                if (m.target && m.target.closest && m.target.closest('#bulk-edit-bar')) continue;
                if (m.addedNodes && m.addedNodes.length > 0) {
                    for (var j = 0; j < m.addedNodes.length; j++) {
                        var n = m.addedNodes[j];
                        if (n.nodeType === 1 && (
                            n.matches && (n.matches('tr, tbody, table, [data-hsnm-refresh]') ||
                            (n.querySelector && n.querySelector(ROW_CB_SELECTOR)))
                        )) {
                            shouldRestore = true;
                            break;
                        }
                    }
                }
                if (shouldRestore) break;
            }
            if (!shouldRestore) return;
            clearTimeout(timer);
            timer = setTimeout(restoreDom, 0);
        }).observe(root, { childList: true, subtree: true });
    }

    // Public API for module-level bulk actions (export, print, batch update, etc.)
    window.HSNMSelection = {
        getIds       : getSelectedIds,
        getItems     : getSelectedItems,
        count        : function () { return _selectionOrder.length; },
        clear        : deselectAll,
        syncFromDom  : syncFromDom,
        restoreDom   : restoreDom,
        startBulkEdit: startBulk
    };

    function init() {
        loadSelection();
        injectBar();
        attachListeners();
        observeTable();
        restoreDom();
        restoreSession();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

})();
