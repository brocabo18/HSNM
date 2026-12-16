<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(403); exit('Forbidden'); }
/**
 * Shared form fields for Asset add/edit inline AJAX panels.
 * JS populates values for edit; fields start empty for add.
 */
$fc  = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
$fcm = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-mono text-mono-md tabular-nums text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
$lbl = 'font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant';
?>
<div>
    <p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-gutter-sm">General Information</p>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter-md">
        <label class="md:col-span-2 flex flex-col gap-gutter-xs">
            <span class="<?= $lbl ?>">Brand / Model</span>
            <input type="text" name="brand_model" placeholder="e.g. Dell OptiPlex 7090" class="<?= $fc ?>">
        </label>
        <label class="flex flex-col gap-gutter-xs">
            <span class="<?= $lbl ?>">Status</span>
            <select name="status" class="<?= $fc ?> cursor-pointer">
                <option value="Active">Active</option>
                <option value="Maintenance">Maintenance</option>
                <option value="Retired">Retired</option>
            </select>
        </label>
        <label class="flex flex-col gap-gutter-xs">
            <span class="<?= $lbl ?>">Control ID</span>
            <input type="text" name="control_id" placeholder="e.g. CU-2024-001" class="<?= $fcm ?>">
        </label>
        <label class="flex flex-col gap-gutter-xs">
            <span class="<?= $lbl ?>">Serial Number</span>
            <input type="text" name="serial_number" placeholder="SN-XXXX" class="<?= $fcm ?>">
        </label>
        <label class="flex flex-col gap-gutter-xs">
            <span class="<?= $lbl ?>">PTR Number</span>
            <input type="text" name="ptr_number" placeholder="PTR-001" class="<?= $fcm ?>">
        </label>
        <label class="flex flex-col gap-gutter-xs">
            <span class="<?= $lbl ?>">Department</span>
            <input type="text" name="department" placeholder="e.g. IT Operations" class="<?= $fc ?>">
        </label>
        <label class="flex flex-col gap-gutter-xs">
            <span class="<?= $lbl ?>">End User</span>
            <input type="text" name="end_user" placeholder="Full name" class="<?= $fc ?>">
        </label>
        <label class="flex flex-col gap-gutter-xs">
            <span class="<?= $lbl ?>">Source</span>
            <select name="source" class="<?= $fc ?> cursor-pointer">
                <option value="Purchased">Purchased</option>
                <option value="Donation">Donation</option>
                <option value="Personal">Personal</option>
            </select>
        </label>
        <label class="flex flex-col gap-gutter-xs">
            <span class="<?= $lbl ?>">MR / ICS #</span>
            <input type="text" name="mr_ics" placeholder="Reference Number" class="<?= $fcm ?>">
        </label>
        <label class="flex flex-col gap-gutter-xs">
            <span class="<?= $lbl ?>">Item Code</span>
            <input type="text" name="item_code" placeholder="IC-A001" class="<?= $fcm ?>">
        </label>
        <label class="flex flex-col gap-gutter-xs">
            <span class="<?= $lbl ?>">Cost (₱)</span>
            <input type="number" step="0.01" name="cost" placeholder="0.00" class="<?= $fcm ?>">
        </label>
        <label class="flex flex-col gap-gutter-xs">
            <span class="<?= $lbl ?>">Encoded By</span>
            <input type="text" name="encoded_by" list="staff_list_assets" class="<?= $fc ?>">
            <datalist id="staff_list_assets">
                <?php foreach ($staff_users as $su): ?>
                    <option value="<?= htmlspecialchars($su) ?>">
                <?php endforeach; ?>
            </datalist>
        </label>
    </div>
</div>

<div class="border-t border-light-outline-variant dark:border-dark-outline-variant pt-gutter-md">
    <p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-gutter-sm">Core Hardware Specifications</p>
    <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Processor</span><input type="text" name="processor" placeholder="Intel i7-13700K" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Memory (RAM)</span><input type="text" name="memory" placeholder="16GB DDR4" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Storage</span><input type="text" name="storage" placeholder="512GB NVMe" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">GPU</span><input type="text" name="gpu" placeholder="Integrated / RTX 4070" class="<?= $fc ?>"></label>
    </div>
</div>

<div class="border-t border-light-outline-variant dark:border-dark-outline-variant pt-gutter-md">
    <p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-gutter-sm">Peripheral Components</p>
    <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Monitor</span><input type="text" name="monitor" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Monitor S/N</span><input type="text" name="monitor_sn" class="<?= $fcm ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Printer</span><input type="text" name="printer" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Printer S/N</span><input type="text" name="printer_sn" class="<?= $fcm ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">UPS / AVR</span><input type="text" name="ups_avr" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">UPS / AVR S/N</span><input type="text" name="ups_avr_sn" class="<?= $fcm ?>"></label>
        <label class="md:col-span-2 flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Keyboard / Mouse</span><input type="text" name="keyboard_mouse" placeholder="e.g. Logitech MK270" class="<?= $fc ?>"></label>
    </div>
</div>

<div class="border-t border-light-outline-variant dark:border-dark-outline-variant pt-gutter-md">
    <p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-gutter-sm">System &amp; Network</p>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter-md">
        <div class="flex flex-col gap-gutter-xs">
            <div class="flex items-center justify-between">
                <span class="<?= $lbl ?>">OS Version</span>
                <label class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high font-label text-label-sm text-light-on-surface-variant dark:text-dark-on-surface-variant cursor-pointer select-none">
                    <input type="checkbox" name="os_licensed" class="rounded text-light-primary dark:text-dark-primary h-3.5 w-3.5">
                    <span>Licensed</span>
                </label>
            </div>
            <input type="text" name="os_version" placeholder="Windows 11 Pro" class="<?= $fc ?>">
        </div>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">IP Address</span><input type="text" name="ip_address" placeholder="192.163.10.x" class="<?= $fcm ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">MAC Address</span><input type="text" name="mac_address" placeholder="00-1A-2B-3C-4D-5E" class="<?= $fcm ?>"></label>
        <div class="flex flex-col gap-gutter-xs">
            <div class="flex items-center justify-between">
                <span class="<?= $lbl ?>">MS Office</span>
                <label class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high font-label text-label-sm text-light-on-surface-variant dark:text-dark-on-surface-variant cursor-pointer select-none">
                    <input type="checkbox" name="ms_office_licensed" class="rounded text-light-primary dark:text-dark-primary h-3.5 w-3.5">
                    <span>Licensed</span>
                </label>
            </div>
            <input type="text" name="ms_office" placeholder="Microsoft 365" class="<?= $fc ?>">
        </div>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Anti-Virus</span><input type="text" name="antivirus" placeholder="e.g. Athena EPP" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Last Scan Date</span><input type="date" name="scan_date" class="<?= $fc ?>"></label>
        <label class="md:col-span-3 flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Remarks</span><textarea name="remarks" rows="2" placeholder="Additional notes..." class="<?= $fc ?> resize-y"></textarea></label>
    </div>
</div>
