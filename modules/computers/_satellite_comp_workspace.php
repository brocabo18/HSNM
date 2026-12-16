<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(403); exit('Forbidden'); }
/**
 * Shared workspace UI + inline AJAX panels for Satellite Computer Inventory modules
 * (JASMC-ST, JASMC-VT, DOH-JBL-CMC).
 */
?>
<style>
@media print {
    .no-print, aside, #mobile-topbar, #bulk-edit-bar, .hsnm-inline-panel { display: none !important; }
    body, main, .p-gutter-md, .p-gutter-lg { background: #fff !important; color: #000 !important; padding: 0 !important; margin: 0 !important; overflow: visible !important; }
    table { width: 100% !important; border-collapse: collapse !important; font-size: 9px !important; }
    th, td { border: 1px solid #cbd5e1 !important; padding: 4px 6px !important; color: #000 !important; background: #fff !important; position: static !important; }
    body.print-filtered tbody tr:not(.print-row-selected) { display: none !important; }
}
</style>

<div class="w-full max-w-[1680px] mx-auto px-gutter-md lg:px-page-margin py-gutter-lg flex flex-col gap-gutter-lg relative z-10">

    <!-- Satellite Computer Tabs -->
    <div data-hsnm-refresh="comp-tabs" class="no-print">
        <?php
        $active_comp_tab = $MODULE_SLUG;
        require __DIR__ . '/../../includes/satellite_computer_tabs.php';
        ?>
    </div>

    <!-- Page Header -->
    <header class="flex flex-col md:flex-row md:items-center justify-between gap-gutter-md">
        <div>
            <div class="flex items-center gap-gutter-sm mb-1">
                <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-light-primary dark:text-dark-primary uppercase"><?= htmlspecialchars($MODULE_LABEL) ?> Computers</span>
            </div>
            <h1 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface"><?= htmlspecialchars($MODULE_LABEL) ?> Computer Inventory</h1>
            <p class="font-body text-body-md text-light-outline dark:text-dark-outline mt-0.5">Manage satellite computer hardware, software licenses, IP assignments, and security compliance.</p>
        </div>
        <div class="flex flex-wrap items-center gap-gutter-sm no-print">
            <button type="button" onclick="toggleInlinePanel('addComputerPanel')"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer transition-all">
                <span class="material-symbols-outlined text-title-md">add</span>
                <span>Add Computer</span>
            </button>
            <button type="button" onclick="toggleInlinePanel('importComputerPanel')"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer">
                <span class="material-symbols-outlined text-title-md text-amber-500">upload_file</span>
                <span>Import CSV/XLSX</span>
            </button>
            <a id="exportExcelBtn" href="?export=excel"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">table_chart</span>
                <span>Export Excel</span>
            </a>
            <button type="button" onclick="handleSatCompPrint()"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer">
                <span class="material-symbols-outlined text-title-md">print</span>
                <span>Print</span>
            </button>
        </div>
    </header>

    <?php if (!empty($success_msg)): ?>
        <div class="p-3 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary text-light-on-surface dark:text-dark-on-surface font-body text-body-md flex items-center justify-between no-print">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">check_circle</span>
                <span><?= htmlspecialchars($success_msg) ?></span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="cursor-pointer"><span class="material-symbols-outlined text-[18px]">close</span></button>
        </div>
    <?php endif; ?>
    <?php if (!empty($error_msg)): ?>
        <div class="p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md flex items-center justify-between no-print">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md">error</span>
                <span><?= htmlspecialchars($error_msg) ?></span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="cursor-pointer"><span class="material-symbols-outlined text-[18px]">close</span></button>
        </div>
    <?php endif; ?>

    <!-- AJAX Toast -->
    <div id="ajax-toast" role="status" aria-live="polite" class="hidden items-center justify-between px-gutter-md py-2.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary no-print">
        <div class="flex items-center gap-gutter-sm min-w-0">
            <span id="ajax-toast-icon" class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary shrink-0">check_circle</span>
            <span id="ajax-toast-text" class="font-body text-body-md text-light-on-surface dark:text-dark-on-surface truncate"></span>
        </div>
        <button type="button" onclick="document.getElementById('ajax-toast').classList.add('hidden');document.getElementById('ajax-toast').classList.remove('flex');" class="ml-3 text-light-outline dark:text-dark-outline cursor-pointer"><span class="material-symbols-outlined text-[18px]">close</span></button>
    </div>

    <!-- Stats Cards -->
    <section data-hsnm-refresh="kpis" class="grid grid-cols-2 lg:grid-cols-4 gap-gutter-md no-print">
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Total Computers</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">computer</span>
            </div>
            <span data-kpi="total" class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($total_computers) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline"><?= htmlspecialchars($MODULE_LABEL) ?> workstations</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Working</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">check_circle</span>
            </div>
            <span data-kpi="working" class="font-headline text-headline-md tabular-nums text-light-primary dark:text-dark-primary"><?= number_format($working_count) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Operational units</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Maintenance</span>
                <span class="material-symbols-outlined text-title-md text-amber-500">build</span>
            </div>
            <span data-kpi="maint" class="font-headline text-headline-md tabular-nums text-amber-500"><?= number_format($maint_count) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Under repair or servicing</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">With IP Assigned</span>
                <span class="material-symbols-outlined text-title-md text-sky-500">lan</span>
            </div>
            <span data-kpi="with_ip" class="font-headline text-headline-md tabular-nums text-sky-500"><?= number_format($with_ip_count) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Synced to IP pool</span>
        </div>
    </section>

    <!-- Inline AJAX Panel 1: Add Computer -->
    <section id="addComputerPanel" data-panel-group="sat-comps" aria-labelledby="inline-add-satcomp-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">add_circle</span>
                <h2 id="inline-add-satcomp-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Add <?= htmlspecialchars($MODULE_LABEL) ?> Computer</h2>
            </div>
            <button type="button" data-close-panel="addComputerPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <span class="material-symbols-outlined text-[18px]">close</span> Close
            </button>
        </div>
        <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
        <form method="POST" data-ajax-form class="flex flex-col gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="add_computer">
            <?php $is_edit_form = false; include __DIR__ . '/../../modules/computers/_form_fields.php'; ?>
            <div class="flex items-center justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="addComputerPanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
                <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Save Computer</button>
            </div>
        </form>
    </section>

    <!-- Inline AJAX Panel 2: Edit Computer -->
    <section id="editComputerPanel" data-panel-group="sat-comps" data-inline-edit-panel aria-labelledby="inline-edit-satcomp-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">edit</span>
                <h2 id="inline-edit-satcomp-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Edit <?= htmlspecialchars($MODULE_LABEL) ?> Computer</h2>
                <span id="editCompBadge" class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high font-mono text-body-sm text-light-primary dark:text-dark-primary"></span>
            </div>
            <button type="button" data-close-panel="editComputerPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <span class="material-symbols-outlined text-[18px]">close</span> Close
            </button>
        </div>
        <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
        <form id="editComputerForm" method="POST" data-ajax-form data-reset-on-success="false" class="flex flex-col gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="edit_computer">
            <input type="hidden" name="id" id="edit_comp_id" value="">
            <?php $is_edit_form = true; include __DIR__ . '/../../modules/computers/_form_fields.php'; ?>
            <div class="flex items-center justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="editComputerPanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
                <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Save Changes</button>
            </div>
        </form>
    </section>

    <!-- Inline AJAX Panel 3: Import CSV / Excel -->
    <section id="importComputerPanel" data-panel-group="sat-comps" aria-labelledby="inline-import-satcomp-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-amber-500/60 p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-amber-500">upload_file</span>
                <h2 id="inline-import-satcomp-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Import <?= htmlspecialchars($MODULE_LABEL) ?> Computers (CSV / XLSX)</h2>
            </div>
            <button type="button" data-close-panel="importComputerPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <span class="material-symbols-outlined text-[18px]">close</span> Close
            </button>
        </div>
        <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
        <form method="POST" enctype="multipart/form-data" data-ajax-form class="flex flex-col md:flex-row md:items-end justify-between gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="import_csv">
            <div class="flex-1 flex flex-col gap-gutter-xs">
                <label class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Upload CSV or Excel (.xlsx) File</label>
                <input type="file" name="csv_file" accept=".csv,.xlsx" required
                    class="w-full px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-sm text-light-on-surface dark:text-dark-on-surface file:mr-3 file:py-1 file:px-3 file:rounded file:border-0 file:bg-light-primary-container file:text-light-on-primary-container file:font-label file:text-label-sm">
                <p class="font-body text-body-sm text-light-outline dark:text-dark-outline">Existing Control Numbers are updated cleanly; new records are inserted and IP addresses sync automatically.</p>
            </div>
            <div class="flex flex-wrap items-center gap-gutter-sm shrink-0">
                <a href="?download_template=csv" class="inline-flex items-center gap-1 px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface">
                    <span class="material-symbols-outlined text-[18px] text-amber-500">download</span> Download Template
                </a>
                <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Upload &amp; Import</button>
            </div>
        </form>
    </section>

    <!-- Filter Bar -->
    <section class="no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md">
        <form method="GET" data-hsnm-filter-form class="flex flex-wrap items-center gap-gutter-sm">
            <div class="flex-1 min-w-[240px] relative">
                <span class="material-symbols-outlined text-title-md text-light-outline dark:text-dark-outline absolute left-3 top-1/2 -translate-y-1/2">search</span>
                <input type="text" name="search" value="<?= htmlspecialchars($search_term) ?>"
                    placeholder="Search Control #, End User, Department, IP, MAC, System Unit..."
                    class="w-full pl-10 pr-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary">
            </div>
            <select name="status" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="All" <?= $status_filter === 'All' ? 'selected' : '' ?>>All Status</option>
                <option value="Working" <?= $status_filter === 'Working' ? 'selected' : '' ?>>Working</option>
                <option value="Maintenance" <?= $status_filter === 'Maintenance' ? 'selected' : '' ?>>Maintenance</option>
                <option value="Transferred" <?= $status_filter === 'Transferred' ? 'selected' : '' ?>>Transferred</option>
                <option value="Condemned" <?= $status_filter === 'Condemned' ? 'selected' : '' ?>>Condemned</option>
            </select>
            <select name="sort" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="id_desc" <?= $sort_by === 'id_desc' ? 'selected' : '' ?>>Newest First</option>
                <option value="id_asc" <?= $sort_by === 'id_asc' ? 'selected' : '' ?>>Oldest First</option>
                <option value="user_asc" <?= $sort_by === 'user_asc' ? 'selected' : '' ?>>End User (A-Z)</option>
                <option value="user_desc" <?= $sort_by === 'user_desc' ? 'selected' : '' ?>>End User (Z-A)</option>
                <option value="dept_asc" <?= $sort_by === 'dept_asc' ? 'selected' : '' ?>>Department (A-Z)</option>
                <option value="dept_desc" <?= $sort_by === 'dept_desc' ? 'selected' : '' ?>>Department (Z-A)</option>
            </select>
            <select name="limit" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <?php foreach (['15', '30', '50', '100', 'all'] as $lim): ?>
                    <option value="<?= $lim ?>" <?= (string)$limit_param === $lim ? 'selected' : '' ?>><?= $lim === 'all' ? 'All' : $lim ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest cursor-pointer">Filter</button>
            <?php if ($search_term || $status_filter !== 'All' || $sort_by !== 'id_desc'): ?>
                <a href="<?= htmlspecialchars($MODULE_PATH) ?>" class="px-3 py-2 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 text-light-error dark:text-dark-error font-label text-label-md hover:opacity-80">Clear</a>
            <?php endif; ?>
        </form>
    </section>

    <!-- Data Table -->
    <section data-hsnm-refresh="table" class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant overflow-hidden flex flex-col">
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse whitespace-nowrap">
                <thead>
                    <tr class="border-b border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container dark:bg-dark-surface-container">
                        <th class="no-print py-3 px-3 w-10 text-center">
                            <input type="checkbox" id="selectAllCheckbox" onchange="toggleSelectAll(this)"
                                class="rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary">
                        </th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Control #</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Department</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">End User</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Status</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">MR/PAR</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">System Unit / S/N</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Specs (CPU/RAM/Disk)</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">IP / MAC</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Peripherals</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">OS / Office</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Sec (ES / FW)</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Checked / Encoded</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Remarks</th>
                        <th class="no-print py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-light-outline-variant dark:divide-dark-outline-variant font-body text-body-sm">
                    <?php if (empty($computers)): ?>
                        <tr>
                            <td colspan="15" class="px-6 py-12 text-center text-light-outline dark:text-dark-outline">No computer records found matching your filters.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($computers as $c): ?>
                            <?php
                            $c_json = htmlspecialchars(json_encode($c), ENT_QUOTES, 'UTF-8');
                            $st = $c['status'] ?: 'Working';
                            $st_class = match ($st) {
                                'Working'     => 'bg-emerald-500/10 text-emerald-500 border border-emerald-500/20',
                                'Maintenance' => 'bg-amber-500/10 text-amber-500 border border-amber-500/20',
                                'Transferred' => 'bg-sky-500/10 text-sky-500 border border-sky-500/20',
                                'Condemned'   => 'bg-red-500/10 text-red-400 border border-red-500/20',
                                default       => 'bg-slate-500/10 text-slate-400 border border-slate-500/20',
                            };
                            ?>
                            <tr class="hover:bg-light-surface-container dark:hover:bg-dark-surface-container transition-colors" id="row-<?= $c['id'] ?>" data-item='<?= $c_json ?>'>
                                <td class="no-print py-2.5 px-3 text-center">
                                    <input type="checkbox" name="row_select[]" value="<?= $c['id'] ?>" onchange="updateSelectedCount()"
                                        class="row-checkbox rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary">
                                </td>
                                <td class="py-2.5 px-3 font-mono font-semibold text-light-primary dark:text-dark-primary cursor-pointer hover:underline" onclick='openEditModal(<?= $c_json ?>)'>
                                    <?= htmlspecialchars($c['control_number'] ?: '—') ?>
                                </td>
                                <td class="py-2.5 px-3 text-light-on-surface dark:text-dark-on-surface font-medium"><?= htmlspecialchars($c['department'] ?: '—') ?></td>
                                <td class="py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant"><?= htmlspecialchars($c['end_user'] ?: '—') ?></td>
                                <td class="py-2.5 px-3">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider <?= $st_class ?>"><?= htmlspecialchars($st) ?></span>
                                </td>
                                <td class="py-2.5 px-3 font-mono text-light-outline dark:text-dark-outline"><?= htmlspecialchars($c['mr_par'] ?: '—') ?></td>
                                <td class="py-2.5 px-3">
                                    <div class="text-light-on-surface dark:text-dark-on-surface"><?= htmlspecialchars($c['system_unit'] ?: '—') ?></div>
                                    <?php if (!empty($c['system_unit_sn'])): ?>
                                        <div class="font-mono text-[11px] text-light-outline dark:text-dark-outline">S/N: <?= htmlspecialchars($c['system_unit_sn']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant">
                                    <div><?= htmlspecialchars($c['processor'] ?: '—') ?></div>
                                    <div class="text-[11px] text-light-outline dark:text-dark-outline">
                                        <?= htmlspecialchars(trim(($c['memory'] ?? '') . (!empty($c['storage']) ? ' / ' . $c['storage'] : '')) ?: '—') ?>
                                    </div>
                                </td>
                                <td class="py-2.5 px-3 font-mono">
                                    <div class="text-light-on-surface dark:text-dark-on-surface"><?= htmlspecialchars($c['ip_address'] ?: '—') ?></div>
                                    <div class="text-[11px] text-light-outline dark:text-dark-outline"><?= htmlspecialchars($c['mac_address'] ?: '') ?></div>
                                </td>
                                <td class="py-2.5 px-3 max-w-[220px] truncate" title="<?= htmlspecialchars(trim(($c['monitor'] ?? '') . ' ' . ($c['printer'] ?? '') . ' ' . ($c['scanner'] ?? '') . ' ' . ($c['avr_ups'] ?? ''))) ?>">
                                    <div class="text-light-on-surface-variant dark:text-dark-on-surface-variant truncate"><?= htmlspecialchars($c['monitor'] ?: ($c['printer'] ?: '—')) ?></div>
                                    <div class="text-[11px] text-light-outline dark:text-dark-outline truncate">
                                        <?= htmlspecialchars(implode(' · ', array_filter([$c['printer'] ?? '', $c['scanner'] ?? '', $c['avr_ups'] ?? ''])) ?: '') ?>
                                    </div>
                                </td>
                                <td class="py-2.5 px-3">
                                    <div class="text-light-on-surface dark:text-dark-on-surface"><?= htmlspecialchars($c['os'] ?: '—') ?> <span class="text-[11px] text-light-outline dark:text-dark-outline">(<?= htmlspecialchars($c['license'] ?: 'N') ?>)</span></div>
                                    <div class="text-[11px] text-light-outline dark:text-dark-outline"><?= htmlspecialchars($c['microsoft_office'] ?: '') ?></div>
                                </td>
                                <td class="py-2.5 px-3 font-mono text-[11px]">
                                    <span class="<?= ($c['endpoint_secure'] ?? 'N') === 'Y' ? 'text-light-primary dark:text-dark-primary' : 'text-light-error dark:text-dark-error' ?>">ES:<?= htmlspecialchars($c['endpoint_secure'] ?: 'N') ?></span>
                                    /
                                    <span class="<?= ($c['firewall'] ?? 'N') === 'Y' ? 'text-light-primary dark:text-dark-primary' : 'text-light-error dark:text-dark-error' ?>">FW:<?= htmlspecialchars($c['firewall'] ?: 'N') ?></span>
                                </td>
                                <td class="py-2.5 px-3">
                                    <div class="text-light-on-surface-variant dark:text-dark-on-surface-variant"><?= htmlspecialchars($c['checked_by'] ?: '—') ?></div>
                                    <div class="text-[11px] text-light-outline dark:text-dark-outline"><?= htmlspecialchars($c['encoded_by'] ?: '') ?></div>
                                </td>
                                <td class="py-2.5 px-3 max-w-[180px] truncate text-light-outline dark:text-dark-outline" title="<?= htmlspecialchars($c['remarks'] ?? '') ?>">
                                    <?= htmlspecialchars($c['remarks'] ?: '—') ?>
                                </td>
                                <td class="no-print py-2.5 px-3 text-right">
                                    <div class="inline-flex items-center justify-end gap-1 text-light-outline dark:text-dark-outline">
                                        <button type="button" onclick='openEditModal(<?= $c_json ?>)' title="Edit"
                                            class="p-1 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high hover:text-light-primary dark:hover:text-dark-primary cursor-pointer">
                                            <span class="material-symbols-outlined text-title-sm">edit</span>
                                        </button>
                                        <form method="POST" data-ajax-form data-ajax-confirm="Delete computer <?= htmlspecialchars($c['control_number'] ?: ('#' . $c['id']), ENT_QUOTES) ?>?" data-reset-on-success="false" data-close-on-success="false" class="inline">
                                            <?= getCsrfInput() ?>
                                            <input type="hidden" name="action" value="delete_computer">
                                            <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                            <button type="submit" title="Delete" class="p-1 rounded hover:bg-light-error-container/30 dark:hover:bg-dark-error-container/30 hover:text-light-error dark:hover:text-dark-error cursor-pointer">
                                                <span class="material-symbols-outlined text-title-sm">delete</span>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div data-hsnm-pagination class="no-print flex flex-wrap items-center justify-between gap-gutter-sm px-gutter-md py-3 border-t border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container dark:bg-dark-surface-container font-body text-body-sm text-light-outline dark:text-dark-outline">
            <div>
                Showing <?= $total_items > 0 ? ($offset + 1) : 0 ?>–<?= min($offset + $limit, $total_items) ?> of <?= number_format($total_items) ?> results
            </div>
            <?php if ($total_pages > 1): ?>
                <div class="flex items-center gap-1">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?= $page - 1 . $page_params ?>" class="px-2.5 py-1 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface">Prev</a>
                    <?php endif; ?>
                    <?php
                    $sp = max(1, $page - 2);
                    $ep = min($total_pages, $page + 2);
                    for ($i = $sp; $i <= $ep; $i++): ?>
                        <a href="?page=<?= $i . $page_params ?>"
                            class="px-2.5 py-1 rounded border font-label text-label-sm <?= $i === $page ? 'bg-light-primary-container text-light-on-primary-container border-transparent' : 'bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>
                    <?php if ($page < $total_pages): ?>
                        <a href="?page=<?= $page + 1 . $page_params ?>" class="px-2.5 py-1 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface">Next</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

</div>

<script>
function openEditModal(item) {
    const form = document.getElementById('editComputerForm');
    if (!form || !item) return;
    document.getElementById('edit_comp_id').value = item.id || '';
    const badge = document.getElementById('editCompBadge');
    if (badge) badge.textContent = item.control_number || ('ID #' + item.id);

    const fields = [
        'department','status','end_user','mr_par','control_number',
        'system_unit','system_unit_sn','monitor','monitor_sn','mouse','mouse_sn','keyboard','keyboard_sn',
        'printer','printer_sn','scanner','scanner_sn','avr_ups','avr_ups_sn',
        'processor','memory','storage','os','os_product_key','license',
        'microsoft_office','ms_office_email','ip_address','mac_address',
        'endpoint_secure','firewall','checked_by','encoded_by','remarks_date','remarks'
    ];
    fields.forEach(function(name) {
        const el = form.querySelector('[name="' + name + '"]');
        if (!el) return;
        let val = item[name] !== undefined && item[name] !== null ? String(item[name]) : '';
        if (name === 'remarks_date' && val.length > 10) val = val.slice(0, 10);
        if (name === 'status' && !val) val = 'Working';
        if (name === 'license' && !val) val = 'N';
        el.value = val;
    });

    if (typeof toggleInlinePanel === 'function') {
        toggleInlinePanel('editComputerPanel', true, {
            focusSelector: '[name="department"]',
            resetDirtyFromCurrent: true
        });
    }
}

function toggleSelectAll(master) {
    document.querySelectorAll('.row-checkbox').forEach(function(cb) {
        cb.checked = !!master.checked;
        const tr = cb.closest('tr');
        if (tr) tr.classList.toggle('print-row-selected', !!master.checked);
    });
    updateSelectedCount();
}

function updateSelectedCount() {
    const checkedIds = (window.HSNMSelection && typeof window.HSNMSelection.getIds === 'function')
        ? window.HSNMSelection.getIds()
        : Array.from(document.querySelectorAll('.row-checkbox:checked')).map(c => c.value);
    document.querySelectorAll('.row-checkbox').forEach(function(cb) {
        const tr = cb.closest('tr');
        if (tr) tr.classList.toggle('print-row-selected', cb.checked);
    });
    const expBtn = document.getElementById('exportExcelBtn');
    if (expBtn) {
        if (checkedIds.length > 0) {
            expBtn.href = '?export=excel&ids=' + encodeURIComponent(checkedIds.join(','));
        } else {
            expBtn.href = '?export=excel';
        }
    }
}

function handleSatCompPrint() {
    const checked = document.querySelectorAll('.row-checkbox:checked');
    if (checked.length > 0) {
        document.body.classList.add('print-filtered');
    } else {
        document.body.classList.remove('print-filtered');
    }
    window.print();
}
</script>

<?php require_once '../../includes/footer.php'; ?>
