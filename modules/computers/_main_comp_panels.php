<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(403); exit('Forbidden'); }
/**
 * Shared Inline Collapsible AJAX Panels (Add, Edit, Import CSV/XLSX) for main Computers & Outsourced Computers.
 * Expects $IS_OUTSOURCED (bool), $pdo, $printer_options, $scanner_options, $avr_ups_options, $staff_users, and optionally $supervisor_users.
 */
$is_os = !empty($IS_OUTSOURCED);
$fc  = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
$fcm = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-mono text-mono-md tabular-nums text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
$lbl = 'font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant';
$buildings_list = ['ACIS','Bayanihan','Bio Safety','Capiz','Dietary','Frontline','HOPSS','Isolation','Lingap Baga','Medicine','OB-Gyne/Pedia','OPD','Orthopaedics','Surgery','Trauma','Wellness'];
$floors_list    = ['GF','2F','3F','4F','5F','6F','7F'];
$os_list        = ['WINDOWS 11 HOME SINGLE LANGUAGE','WINDOWS 11 PROFESSIONAL','WINDOWS 10 HOME SINGLE LANGUAGE','WINDOWS 10 PROFESSIONAL','WINDOWS 10 ENTERPRISE','WINDOWS 10 EDUCATION','WINDOWS 7 ULTIMATE','WINDOWS 7 PROFESSIONAL'];
$office_list    = ['MICROSOFT 365','PROFESSIONAL PLUS 2024','LTSC 2024','HOME & STUDENT 2024','HOME BUSINESS 2024','HOME 2024','STANDARD 2024','PROFESSIONAL PLUS 2021','LTSC 2021','HOME & STUDENT 2021','HOME BUSINESS 2021','STANDARD 2021','PROFESSIONAL PLUS 2019','LTSC 2019','HOME & STUDENT 2019','HOME BUSINESS 2019','STANDARD 2019','PROFESSIONAL PLUS 2016','LTSC 2016','HOME & STUDENT 2016','HOME BUSINESS 2016','STANDARD 2016','PROFESSIONAL PLUS 2013','MONDO 2016','WPS'];
?>

<!-- Inline AJAX Panel 1: Import CSV / XLSX -->
<section id="importComputerPanel" data-panel-group="main-comps" aria-labelledby="inline-import-comp-heading"
    class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-amber-500/60 p-gutter-lg">
    <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
        <div class="flex items-center gap-gutter-sm">
            <span class="material-symbols-outlined text-title-md text-amber-500">upload_file</span>
            <h2 id="inline-import-comp-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Import <?= $is_os ? 'Outsourced Computers' : 'Computers (CSV / XLSX)' ?></h2>
        </div>
        <button type="button" data-close-panel="importComputerPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
            <span class="material-symbols-outlined text-[18px]">close</span> Close
        </button>
    </div>
    <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
    <form method="POST" enctype="multipart/form-data" data-ajax-form class="flex flex-col md:flex-row md:items-end justify-between gap-gutter-md">
        <?= getCsrfInput() ?>
        <div class="flex-1 flex flex-col gap-gutter-xs">
            <label class="<?= $lbl ?>">Select File <span class="text-light-outline dark:text-dark-outline">(<?= $is_os ? '.csv' : '.xlsx or .csv' ?>)</span></label>
            <input type="file" name="csv_file" accept="<?= $is_os ? '.csv' : '.csv,.xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv' ?>" required
                class="w-full px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-sm text-light-on-surface dark:text-dark-on-surface file:mr-3 file:py-1 file:px-3 file:rounded file:border-0 file:bg-light-primary-container file:text-light-on-primary-container file:font-label file:text-label-sm">
            <p class="font-body text-body-sm text-light-outline dark:text-dark-outline">
                Existing Control Numbers update automatically and IP/MAC addresses sync with the IP Module.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-gutter-sm shrink-0">
            <a href="?download_template=csv" class="inline-flex items-center gap-1 px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface">
                <span class="material-symbols-outlined text-[18px] text-amber-500">download</span> Download Template
            </a>
            <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Upload &amp; Import</button>
        </div>
    </form>
</section>

<!-- Inline AJAX Panel 2: Add Computer -->
<section id="addComputerPanel" data-panel-group="main-comps" aria-labelledby="inline-add-comp-heading"
    class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
    <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
        <div class="flex items-center gap-gutter-sm">
            <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">computer</span>
            <h2 id="inline-add-comp-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Add New <?= $is_os ? 'Outsourced Computer' : 'Computer' ?></h2>
        </div>
        <button type="button" data-close-panel="addComputerPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
            <span class="material-symbols-outlined text-[18px]">close</span> Close
        </button>
    </div>
    <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
    <form method="POST" id="addComputerForm" data-ajax-form class="flex flex-col gap-gutter-md">
        <?= getCsrfInput() ?>
        <input type="hidden" name="action" value="add_computer">

        <div>
            <p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-gutter-sm">General Information</p>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Building</span>
                    <select name="building" class="<?= $fc ?> cursor-pointer">
                        <option value="">Select Building</option>
                        <?php foreach ($buildings_list as $b): ?><option><?= $b ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Floor</span>
                    <select name="floor" class="<?= $fc ?> cursor-pointer">
                        <option value="">Select Floor</option>
                        <?php foreach ($floors_list as $f): ?><option><?= $f ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Department / Section</span>
                    <input type="text" name="department" placeholder="e.g. Nursing Station" class="<?= $fc ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">End User</span>
                    <input type="text" name="end_user" placeholder="Full name" class="<?= $fc ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">MR / PAR #</span>
                    <input type="text" name="mr_par" class="<?= $fcm ?>">
                </label>
                <div class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Control Number <?php if (!$is_os): ?><span class="text-light-error dark:text-dark-error">*</span><?php endif; ?></span>
                    <?php if (!$is_os): ?>
                        <select id="ctrl_prefix_pick" onchange="onPrefixSelected(this.value)" class="<?= $fc ?> cursor-pointer mb-1">
                            <option value="">— Pick a prefix (auto-fills next #) —</option>
                            <?php foreach (getControlNumberPrefixes($pdo) as $pfx): ?>
                                <option value="<?= htmlspecialchars($pfx) ?>"><?= htmlspecialchars($pfx) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="flex gap-1">
                            <input type="text" name="control_number" id="add_control_number" required placeholder="e.g. JBL-IHO-PC036"
                                class="<?= $fcm ?> uppercase"
                                oninput="onControlNumberInput(this, 'add')"
                                onblur="autoDetectOnBlur(this)">
                            <button type="button" onclick="autoDetectControlNumber()" title="Auto-detect next control number"
                                class="shrink-0 px-2.5 py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary cursor-pointer">
                                <span class="material-symbols-outlined text-title-sm">auto_fix_high</span>
                            </button>
                        </div>
                        <p id="ctrl_num_hint" class="font-body text-body-sm text-light-outline dark:text-dark-outline hidden"></p>
                        <div id="ctrl_new_prefix_bar" class="hidden flex items-center justify-between gap-2 px-2.5 py-1.5 rounded bg-amber-500/10 border border-amber-500/30 font-body text-body-sm text-amber-500">
                            <span id="ctrl_new_prefix_label" class="truncate"></span>
                            <button type="button" id="ctrl_add_prefix_btn" onclick="addDetectedPrefixToList()" class="shrink-0 px-2 py-0.5 rounded bg-amber-500 text-white font-label text-label-sm cursor-pointer">+ Add to List</button>
                        </div>
                        <div id="ctrl_skipped_bar" class="hidden flex flex-col gap-1.5 px-2.5 py-2 rounded bg-sky-500/10 border border-sky-500/30 font-body text-body-sm text-sky-600 dark:text-sky-400">
                            <div class="flex items-center justify-between gap-2">
                                <span id="ctrl_skipped_label" class="font-medium"></span>
                                <button type="button" onclick="dismissSkippedBar('add')" title="Dismiss" class="text-sky-500/70 hover:text-sky-500 cursor-pointer leading-none">
                                    <span class="material-symbols-outlined text-[15px]">close</span>
                                </button>
                            </div>
                            <div id="ctrl_skipped_chips" class="flex flex-wrap gap-1.5"></div>
                        </div>
                    <?php else: ?>
                        <div class="flex items-center">
                            <span class="px-2.5 py-2 font-mono text-body-sm font-bold bg-violet-500/10 text-violet-400 border border-light-outline-variant dark:border-dark-outline-variant border-r-0 rounded-l whitespace-nowrap">JBL-OS-</span>
                            <input type="text" name="control_number" id="add_control_number" placeholder="e.g. LAB-PC001" oninput="enforceOsPrefix(this)" class="<?= $fcm ?> rounded-l-none">
                        </div>
                        <p class="font-body text-body-sm text-light-outline dark:text-dark-outline">Must start with <span class="font-mono text-violet-400">JBL-OS-</span></p>
                    <?php endif; ?>
                </div>
                <div class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Status</span>
                    <select name="status" id="add_status" onchange="handleAddStatusChange(this.value)" class="<?= $fc ?> cursor-pointer">
                        <option value="Working">Working</option><option value="Maintenance">Maintenance</option><option value="Transferred">Transferred</option><option value="Condemned">Condemned</option>
                    </select>
                    <div id="add_transfer_dest_wrap" class="hidden mt-1 p-2.5 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-primary/40 dark:border-dark-primary/40">
                        <span class="block font-label text-label-sm text-light-primary dark:text-dark-primary mb-1">Transfer Destination Facility <span class="text-light-error dark:text-dark-error">*</span></span>
                        <select name="transferred_to" id="add_transferred_to" class="<?= $fc ?> cursor-pointer">
                            <option value="">-- Select Destination --</option>
                            <option value="JASMC-ST">JASMC-ST (Sto. Tomas)</option>
                            <option value="JASMC-VT">JASMC-VT (Victoria Tarlac)</option>
                            <option value="DOH-JBL-CMC">DOH-JBL-CMC (Children's Medical Center)</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="border-t border-light-outline-variant dark:border-dark-outline-variant pt-gutter-md">
            <p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-gutter-sm">System Unit &amp; Core Hardware</p>
            <div class="grid grid-cols-1 md:grid-cols-5 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">System Unit</span><input type="text" name="system_unit" class="<?= $fc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">System Unit S/N</span><input type="text" name="system_unit_sn" class="<?= $fcm ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Processor</span><input type="text" name="processor" placeholder="e.g. Intel i5-12400" class="<?= $fc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Memory (RAM)</span><input type="text" name="memory" placeholder="e.g. 8GB DDR4" class="<?= $fc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Storage</span><input type="text" name="storage" placeholder="e.g. 256GB SSD" class="<?= $fc ?>"></label>
            </div>
        </div>

        <div class="border-t border-light-outline-variant dark:border-dark-outline-variant pt-gutter-md">
            <p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-gutter-sm">Peripheral Components</p>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Monitor</span><input type="text" name="monitor" class="<?= $fc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Monitor S/N</span><input type="text" name="monitor_sn" class="<?= $fcm ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Mouse</span><input type="text" name="mouse" class="<?= $fc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Mouse S/N</span><input type="text" name="mouse_sn" class="<?= $fcm ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Keyboard</span><input type="text" name="keyboard" class="<?= $fc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Keyboard S/N</span><input type="text" name="keyboard_sn" class="<?= $fcm ?>"></label>
                <div class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Printer</span>
                    <div class="multi-select-dropdown" id="add-printer-dropdown">
                        <div class="multi-select-trigger" onclick="toggleMultiSelect('add-printer-dropdown')"><span class="multi-select-label">-- Select Printer(s) --</span><span class="material-symbols-outlined multi-select-arrow">expand_more</span></div>
                        <div class="multi-select-panel"><?php foreach ($printer_options as $opt): ?><label class="multi-select-option"><input type="checkbox" name="printer[]" value="<?= htmlspecialchars($opt) ?>"><span><?= htmlspecialchars($opt) ?></span></label><?php endforeach; ?></div>
                    </div>
                </div>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Printer S/N</span><input type="text" name="printer_sn" class="<?= $fcm ?>"></label>
                <div class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Scanner</span>
                    <div class="multi-select-dropdown" id="add-scanner-dropdown">
                        <div class="multi-select-trigger" onclick="toggleMultiSelect('add-scanner-dropdown')"><span class="multi-select-label">-- Select Scanner(s) --</span><span class="material-symbols-outlined multi-select-arrow">expand_more</span></div>
                        <div class="multi-select-panel"><?php foreach ($scanner_options as $opt): ?><label class="multi-select-option"><input type="checkbox" name="scanner[]" value="<?= htmlspecialchars($opt) ?>"><span><?= htmlspecialchars($opt) ?></span></label><?php endforeach; ?></div>
                    </div>
                </div>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Scanner S/N</span><input type="text" name="scanner_sn" class="<?= $fcm ?>"></label>
                <div class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">AVR / UPS</span>
                    <div class="multi-select-dropdown" id="add-avr-dropdown">
                        <div class="multi-select-trigger" onclick="toggleMultiSelect('add-avr-dropdown')"><span class="multi-select-label">-- Select AVR/UPS --</span><span class="material-symbols-outlined multi-select-arrow">expand_more</span></div>
                        <div class="multi-select-panel"><?php foreach ($avr_ups_options as $opt): ?><label class="multi-select-option"><input type="checkbox" name="avr_ups[]" value="<?= htmlspecialchars($opt) ?>"><span><?= htmlspecialchars($opt) ?></span></label><?php endforeach; ?></div>
                    </div>
                </div>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">AVR/UPS S/N</span><input type="text" name="avr_ups_sn" class="<?= $fcm ?>"></label>
            </div>
        </div>

        <div class="border-t border-light-outline-variant dark:border-dark-outline-variant pt-gutter-md">
            <p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-gutter-sm">System, Office &amp; Network</p>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Operating System</span>
                    <select name="os" class="<?= $fc ?> cursor-pointer">
                        <option value="">-- Select OS --</option>
                        <?php foreach ($os_list as $o): ?><option><?= $o ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">OS Product Key</span><input type="text" name="os_product_key" class="<?= $fcm ?>"></label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">OS License</span>
                    <select name="license" class="<?= $fc ?> cursor-pointer"><option value="N">No</option><option value="Y">Yes</option></select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Microsoft Office</span>
                    <select name="microsoft_office" class="<?= $fc ?> cursor-pointer">
                        <option value="">-- Select Microsoft Office --</option>
                        <?php foreach ($office_list as $mo): ?><option><?= htmlspecialchars($mo) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">MS Office Email</span><input type="email" name="ms_office_email" class="<?= $fc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">IP Address</span><input type="text" name="ip_address" placeholder="192.163.x.x" class="<?= $fcm ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">MAC Address</span><input type="text" name="mac_address" placeholder="00-1A-2B-3C-4D-5E" class="<?= $fcm ?>"></label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Endpoint Secure <?php if (!$is_os): ?><span class="text-light-error dark:text-dark-error">*</span><?php endif; ?></span>
                    <select name="endpoint_secure" <?= !$is_os ? 'required' : '' ?> class="<?= $fc ?> cursor-pointer">
                        <?php if (!$is_os): ?><option value="">-- Select Yes/No --</option><?php endif; ?>
                        <option value="N">No</option><option value="Y">Yes</option>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Firewall <?php if (!$is_os): ?><span class="text-light-error dark:text-dark-error">*</span><?php endif; ?></span>
                    <select name="firewall" <?= !$is_os ? 'required' : '' ?> class="<?= $fc ?> cursor-pointer">
                        <?php if (!$is_os): ?><option value="">-- Select Yes/No --</option><?php endif; ?>
                        <option value="N">No</option><option value="Y">Yes</option>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Checked By <span class="text-light-error dark:text-dark-error">*</span></span>
                    <select name="checked_by" required class="<?= $fc ?> cursor-pointer">
                        <option value="">-- Select --</option><?php foreach ($staff_users as $u): ?><option value="<?= htmlspecialchars($u) ?>"><?= htmlspecialchars($u) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Encoded By <span class="text-light-error dark:text-dark-error">*</span></span>
                    <select name="encoded_by" required class="<?= $fc ?> cursor-pointer">
                        <option value="">-- Select --</option><?php foreach ($staff_users as $u): ?><option value="<?= htmlspecialchars($u) ?>"><?= htmlspecialchars($u) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Date</span><input type="date" name="remarks_date" class="<?= $fc ?>"></label>
            </div>
            <label class="flex flex-col gap-gutter-xs mt-gutter-md"><span class="<?= $lbl ?>">Remarks</span><textarea name="remarks" rows="2" class="<?= $fc ?> resize-y"></textarea></label>
        </div>

        <?php if (!$is_os && !empty($supervisor_users)): ?>
            <div class="rounded bg-amber-500/10 border border-amber-500/40 p-gutter-md">
                <p class="font-label text-label-sm text-amber-500 uppercase mb-gutter-sm flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-[16px]">verified_user</span>
                    Supervisor Confirmation <span class="text-light-error dark:text-dark-error">*</span>
                </p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter-md">
                    <label class="flex flex-col gap-gutter-xs">
                        <span class="<?= $lbl ?>">Confirmed by Supervisor <span class="text-light-error dark:text-dark-error">*</span></span>
                        <select name="confirmed_by_supervisor" id="add_confirmed_by_supervisor" required class="<?= $fc ?> cursor-pointer">
                            <option value="">-- Select Supervisor --</option>
                            <?php foreach ($supervisor_users as $u): ?><option value="<?= htmlspecialchars($u) ?>"><?= htmlspecialchars($u) ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer self-end pb-1">
                        <input type="checkbox" name="supervisor_approved" id="add_supervisor_approved" value="1" required class="h-4 w-4 rounded border-amber-500 text-amber-500">
                        <span class="font-body text-body-sm text-light-on-surface dark:text-dark-on-surface">I confirm that the supervisor has reviewed and approved adding this computer. <span class="text-light-error dark:text-dark-error">*</span></span>
                    </label>
                </div>
            </div>
        <?php endif; ?>

        <div class="flex items-center justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
            <button type="button" data-close-panel="addComputerPanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
            <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Save Computer</button>
        </div>
    </form>
</section>

<!-- Inline AJAX Panel 3: Edit Computer -->
<section id="editComputerPanel" data-panel-group="main-comps" data-inline-edit-panel aria-labelledby="inline-edit-comp-heading"
    class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
    <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
        <div class="flex items-center gap-gutter-sm">
            <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">edit</span>
            <h2 id="inline-edit-comp-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Edit <?= $is_os ? 'Outsourced Computer' : 'Computer' ?></h2>
            <span id="editCompBadge" class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high font-mono text-body-sm text-light-primary dark:text-dark-primary"></span>
        </div>
        <button type="button" data-close-panel="editComputerPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
            <span class="material-symbols-outlined text-[18px]">close</span> Close
        </button>
    </div>
    <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
    <form method="POST" id="editComputerForm" data-ajax-form data-reset-on-success="false" class="flex flex-col gap-gutter-md">
        <?= getCsrfInput() ?>
        <input type="hidden" name="action" value="edit_computer">
        <input type="hidden" name="id" id="edit_id">

        <div>
            <p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-gutter-sm">General Information</p>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Building</span>
                    <select name="building" id="edit_building" class="<?= $fc ?> cursor-pointer">
                        <option value="">Select Building</option>
                        <?php foreach ($buildings_list as $b): ?><option><?= $b ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Floor</span>
                    <select name="floor" id="edit_floor" class="<?= $fc ?> cursor-pointer">
                        <option value="">Select Floor</option>
                        <?php foreach ($floors_list as $f): ?><option><?= $f ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Department / Section</span><input type="text" name="department" id="edit_department" class="<?= $fc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">End User</span><input type="text" name="end_user" id="edit_end_user" class="<?= $fc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">MR / PAR #</span><input type="text" name="mr_par" id="edit_mr_par" class="<?= $fcm ?>"></label>
                <div class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Control Number <span class="text-light-error dark:text-dark-error">*</span></span>
                    <?php if (!$is_os): ?>
                        <input type="text" name="control_number" id="edit_control_number" required oninput="onControlNumberInput(this, 'edit')" onblur="checkControlNumberLive(this.value, 'edit')" class="<?= $fcm ?> uppercase">
                        <p id="edit_ctrl_num_hint" class="font-body text-body-sm text-light-outline dark:text-dark-outline hidden"></p>
                        <div id="edit_ctrl_skipped_bar" class="hidden flex flex-col gap-1.5 px-2.5 py-2 rounded bg-sky-500/10 border border-sky-500/30 font-body text-body-sm text-sky-600 dark:text-sky-400">
                            <div class="flex items-center justify-between gap-2">
                                <span id="edit_ctrl_skipped_label" class="font-medium"></span>
                                <button type="button" onclick="dismissSkippedBar('edit')" title="Dismiss" class="text-sky-500/70 hover:text-sky-500 cursor-pointer leading-none">
                                    <span class="material-symbols-outlined text-[15px]">close</span>
                                </button>
                            </div>
                            <div id="edit_ctrl_skipped_chips" class="flex flex-wrap gap-1.5"></div>
                        </div>
                    <?php else: ?>
                        <input type="text" name="control_number" id="edit_control_number" required oninput="enforceOsPrefix(this)" class="<?= $fcm ?>">
                        <p class="font-body text-body-sm text-light-outline dark:text-dark-outline">Must start with <span class="font-mono text-violet-400">JBL-OS-</span></p>
                    <?php endif; ?>
                </div>
                <div class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Status</span>
                    <select name="status" id="edit_status" onchange="handleEditStatusChange(this.value)" class="<?= $fc ?> cursor-pointer">
                        <option value="Working">Working</option><option value="Maintenance">Maintenance</option><option value="Transferred">Transferred</option><option value="Condemned">Condemned</option>
                    </select>
                    <div id="edit_transfer_dest_wrap" class="hidden mt-1 p-2.5 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-primary/40 dark:border-dark-primary/40">
                        <span class="block font-label text-label-sm text-light-primary dark:text-dark-primary mb-1">Transfer Destination Facility <span class="text-light-error dark:text-dark-error">*</span></span>
                        <select name="transferred_to" id="edit_transferred_to" class="<?= $fc ?> cursor-pointer">
                            <option value="">-- Select Destination --</option>
                            <option value="JASMC-ST">JASMC-ST (Sto. Tomas)</option>
                            <option value="JASMC-VT">JASMC-VT (Victoria Tarlac)</option>
                            <option value="DOH-JBL-CMC">DOH-JBL-CMC (Children's Medical Center)</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="border-t border-light-outline-variant dark:border-dark-outline-variant pt-gutter-md">
            <p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-gutter-sm">System Unit &amp; Core Hardware</p>
            <div class="grid grid-cols-1 md:grid-cols-5 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">System Unit</span><input type="text" name="system_unit" id="edit_system_unit" class="<?= $fc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">System Unit S/N</span><input type="text" name="system_unit_sn" id="edit_system_unit_sn" class="<?= $fcm ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Processor</span><input type="text" name="processor" id="edit_processor" class="<?= $fc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Memory (RAM)</span><input type="text" name="memory" id="edit_memory" class="<?= $fc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Storage</span><input type="text" name="storage" id="edit_storage" class="<?= $fc ?>"></label>
            </div>
        </div>

        <div class="border-t border-light-outline-variant dark:border-dark-outline-variant pt-gutter-md">
            <p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-gutter-sm">Peripheral Components</p>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Monitor</span><input type="text" name="monitor" id="edit_monitor" class="<?= $fc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Monitor S/N</span><input type="text" name="monitor_sn" id="edit_monitor_sn" class="<?= $fcm ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Mouse</span><input type="text" name="mouse" id="edit_mouse" class="<?= $fc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Mouse S/N</span><input type="text" name="mouse_sn" id="edit_mouse_sn" class="<?= $fcm ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Keyboard</span><input type="text" name="keyboard" id="edit_keyboard" class="<?= $fc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Keyboard S/N</span><input type="text" name="keyboard_sn" id="edit_keyboard_sn" class="<?= $fcm ?>"></label>
                <div class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Printer</span>
                    <div class="multi-select-dropdown" id="edit-printer-dropdown">
                        <div class="multi-select-trigger" onclick="toggleMultiSelect('edit-printer-dropdown')"><span class="multi-select-label" id="edit-printer-label">-- Select Printer(s) --</span><span class="material-symbols-outlined multi-select-arrow">expand_more</span></div>
                        <div class="multi-select-panel"><?php foreach ($printer_options as $opt): ?><label class="multi-select-option"><input type="checkbox" class="edit-printer-cb" name="printer[]" value="<?= htmlspecialchars($opt) ?>"><span><?= htmlspecialchars($opt) ?></span></label><?php endforeach; ?></div>
                    </div>
                </div>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Printer S/N</span><input type="text" name="printer_sn" id="edit_printer_sn" class="<?= $fcm ?>"></label>
                <div class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Scanner</span>
                    <div class="multi-select-dropdown" id="edit-scanner-dropdown">
                        <div class="multi-select-trigger" onclick="toggleMultiSelect('edit-scanner-dropdown')"><span class="multi-select-label" id="edit-scanner-label">-- Select Scanner(s) --</span><span class="material-symbols-outlined multi-select-arrow">expand_more</span></div>
                        <div class="multi-select-panel"><?php foreach ($scanner_options as $opt): ?><label class="multi-select-option"><input type="checkbox" class="edit-scanner-cb" name="scanner[]" value="<?= htmlspecialchars($opt) ?>"><span><?= htmlspecialchars($opt) ?></span></label><?php endforeach; ?></div>
                    </div>
                </div>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Scanner S/N</span><input type="text" name="scanner_sn" id="edit_scanner_sn" class="<?= $fcm ?>"></label>
                <div class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">AVR / UPS</span>
                    <div class="multi-select-dropdown" id="edit-avr-dropdown">
                        <div class="multi-select-trigger" onclick="toggleMultiSelect('edit-avr-dropdown')"><span class="multi-select-label" id="edit-avr-label">-- Select AVR/UPS --</span><span class="material-symbols-outlined multi-select-arrow">expand_more</span></div>
                        <div class="multi-select-panel"><?php foreach ($avr_ups_options as $opt): ?><label class="multi-select-option"><input type="checkbox" class="edit-avr-cb" name="avr_ups[]" value="<?= htmlspecialchars($opt) ?>"><span><?= htmlspecialchars($opt) ?></span></label><?php endforeach; ?></div>
                    </div>
                </div>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">AVR/UPS S/N</span><input type="text" name="avr_ups_sn" id="edit_avr_ups_sn" class="<?= $fcm ?>"></label>
            </div>
        </div>

        <div class="border-t border-light-outline-variant dark:border-dark-outline-variant pt-gutter-md">
            <p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-gutter-sm">System, Office &amp; Network</p>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Operating System</span>
                    <select name="os" id="edit_os" class="<?= $fc ?> cursor-pointer">
                        <option value="">-- Select OS --</option>
                        <?php foreach ($os_list as $o): ?><option><?= $o ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">OS Product Key</span><input type="text" name="os_product_key" id="edit_os_product_key" class="<?= $fcm ?>"></label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">OS License</span>
                    <select name="license" id="edit_license" class="<?= $fc ?> cursor-pointer"><option value="N">No</option><option value="Y">Yes</option></select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Microsoft Office</span>
                    <select name="microsoft_office" id="edit_microsoft_office" class="<?= $fc ?> cursor-pointer">
                        <option value="">-- Select Microsoft Office --</option>
                        <?php foreach ($office_list as $mo): ?><option><?= htmlspecialchars($mo) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">MS Office Email</span><input type="email" name="ms_office_email" id="edit_ms_office_email" class="<?= $fc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">IP Address</span><input type="text" name="ip_address" id="edit_ip_address" class="<?= $fcm ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">MAC Address</span><input type="text" name="mac_address" id="edit_mac_address" placeholder="00-1A-2B-3C-4D-5E" class="<?= $fcm ?>"></label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Endpoint Secure <?php if (!$is_os): ?><span class="text-light-error dark:text-dark-error">*</span><?php endif; ?></span>
                    <select name="endpoint_secure" id="edit_endpoint_secure" <?= !$is_os ? 'required' : '' ?> class="<?= $fc ?> cursor-pointer">
                        <?php if (!$is_os): ?><option value="">-- Select Yes/No --</option><?php endif; ?>
                        <option value="N">No</option><option value="Y">Yes</option>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Firewall <?php if (!$is_os): ?><span class="text-light-error dark:text-dark-error">*</span><?php endif; ?></span>
                    <select name="firewall" id="edit_firewall" <?= !$is_os ? 'required' : '' ?> class="<?= $fc ?> cursor-pointer">
                        <?php if (!$is_os): ?><option value="">-- Select Yes/No --</option><?php endif; ?>
                        <option value="N">No</option><option value="Y">Yes</option>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Checked By <span class="text-light-error dark:text-dark-error">*</span></span>
                    <select name="checked_by" id="edit_checked_by" required class="<?= $fc ?> cursor-pointer">
                        <option value="">-- Select --</option><?php foreach ($staff_users as $u): ?><option value="<?= htmlspecialchars($u) ?>"><?= htmlspecialchars($u) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $lbl ?>">Encoded By <span class="text-light-error dark:text-dark-error">*</span></span>
                    <select name="encoded_by" id="edit_encoded_by" required class="<?= $fc ?> cursor-pointer">
                        <option value="">-- Select --</option><?php foreach ($staff_users as $u): ?><option value="<?= htmlspecialchars($u) ?>"><?= htmlspecialchars($u) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Date</span><input type="date" name="remarks_date" id="edit_remarks_date" class="<?= $fc ?>"></label>
            </div>
            <label class="flex flex-col gap-gutter-xs mt-gutter-md"><span class="<?= $lbl ?>">Remarks</span><textarea name="remarks" id="edit_remarks" rows="2" class="<?= $fc ?> resize-y"></textarea></label>
        </div>

        <div class="flex items-center justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
            <button type="button" data-close-panel="editComputerPanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
            <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Update Computer</button>
        </div>
    </form>
</section>

<?php if (!$is_os): ?>
<!-- Inline Panel 4: Skipped Control Numbers Scanner -->
<section id="skippedCtrlPanel" data-panel-group="main-comps" aria-labelledby="skipped-ctrl-heading"
    class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-sky-500/60 p-gutter-lg">
    <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant gap-gutter-sm flex-wrap">
        <div class="flex items-center gap-gutter-sm">
            <span class="material-symbols-outlined text-title-md text-sky-500">find_in_page</span>
            <div>
                <h2 id="skipped-ctrl-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Skipped Control Number Detector</h2>
                <p class="font-body text-body-sm text-light-outline dark:text-dark-outline">Gaps detected in active &amp; pending control number sequences. Click any suggested number to assign it in Add Computer.</p>
            </div>
        </div>
        <div class="flex items-center gap-gutter-xs">
            <button type="button" onclick="loadSkippedCtrlScanner()" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <span class="material-symbols-outlined text-[16px]">refresh</span> Rescan
            </button>
            <button type="button" data-close-panel="skippedCtrlPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <span class="material-symbols-outlined text-[18px]">close</span> Close
            </button>
        </div>
    </div>
    <div id="skippedCtrlScanBody" class="font-body text-body-md text-light-on-surface-variant dark:text-dark-on-surface-variant">
        Loading skipped control numbers…
    </div>
</section>
<?php endif; ?>
