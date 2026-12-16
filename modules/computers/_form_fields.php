<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(403); exit('Forbidden'); }
/**
 * Shared form fields for satellite computer inventory modules (JASMC-ST, JASMC-VT, DOH-JBL-CMC).
 * Included inside both Add and Edit inline AJAX panels.
 */
$is_edit = isset($is_edit_form) && $is_edit_form;
$fc = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
$fcm = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-mono text-mono-md tabular-nums text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
$lbl = 'font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant';
?>

<div class="grid grid-cols-1 md:grid-cols-3 gap-gutter-md">
    <label class="md:col-span-2 flex flex-col gap-gutter-xs">
        <span class="<?= $lbl ?>">Department / Location</span>
        <input type="text" name="department" placeholder="e.g. Nursing Station" class="<?= $fc ?>">
    </label>
    <label class="flex flex-col gap-gutter-xs">
        <span class="<?= $lbl ?>">Status</span>
        <select name="status" class="<?= $fc ?> cursor-pointer">
            <option value="Working">Working</option>
            <option value="Maintenance">Maintenance</option>
            <option value="Transferred">Transferred</option>
            <option value="Condemned">Condemned</option>
        </select>
    </label>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-gutter-md">
    <label class="flex flex-col gap-gutter-xs">
        <span class="<?= $lbl ?>">End User</span>
        <input type="text" name="end_user" placeholder="Full name" class="<?= $fc ?>">
    </label>
    <label class="flex flex-col gap-gutter-xs">
        <span class="<?= $lbl ?>">MR/PAR #</span>
        <input type="text" name="mr_par" class="<?= $fcm ?>">
    </label>
    <label class="flex flex-col gap-gutter-xs">
        <span class="<?= $lbl ?>">Control Number <span class="text-light-error dark:text-dark-error">*</span></span>
        <input type="text" name="control_number" required class="<?= $fcm ?>">
    </label>
</div>

<div class="border-t border-light-outline-variant dark:border-dark-outline-variant pt-gutter-md">
    <p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-gutter-sm">Hardware</p>
    <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">System Unit</span><input type="text" name="system_unit" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">System Unit S/N</span><input type="text" name="system_unit_sn" class="<?= $fcm ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Monitor</span><input type="text" name="monitor" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Monitor S/N</span><input type="text" name="monitor_sn" class="<?= $fcm ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Mouse</span><input type="text" name="mouse" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Mouse S/N</span><input type="text" name="mouse_sn" class="<?= $fcm ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Keyboard</span><input type="text" name="keyboard" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Keyboard S/N</span><input type="text" name="keyboard_sn" class="<?= $fcm ?>"></label>
    </div>
</div>

<div class="border-t border-light-outline-variant dark:border-dark-outline-variant pt-gutter-md">
    <p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-gutter-sm">Peripherals</p>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter-md">
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Printer</span><input type="text" name="printer" placeholder="Printer model(s)" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Printer S/N</span><input type="text" name="printer_sn" class="<?= $fcm ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Scanner</span><input type="text" name="scanner" placeholder="Scanner model(s)" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Scanner S/N</span><input type="text" name="scanner_sn" class="<?= $fcm ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">AVR/UPS</span><input type="text" name="avr_ups" placeholder="AVR/UPS model(s)" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">AVR/UPS S/N</span><input type="text" name="avr_ups_sn" class="<?= $fcm ?>"></label>
    </div>
</div>

<div class="border-t border-light-outline-variant dark:border-dark-outline-variant pt-gutter-md">
    <p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-gutter-sm">System Specs</p>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter-md">
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Processor</span><input type="text" name="processor" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Memory (RAM)</span><input type="text" name="memory" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Storage</span><input type="text" name="storage" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Operating System</span><input type="text" name="os" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">OS Product Key</span><input type="text" name="os_product_key" class="<?= $fcm ?>"></label>
        <label class="flex flex-col gap-gutter-xs">
            <span class="<?= $lbl ?>">License</span>
            <select name="license" class="<?= $fc ?> cursor-pointer">
                <option value="N">No</option>
                <option value="Y">Yes</option>
            </select>
        </label>
    </div>
</div>

<div class="border-t border-light-outline-variant dark:border-dark-outline-variant pt-gutter-md">
    <p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-gutter-sm">Office &amp; Network</p>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter-md">
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">Microsoft Office</span><input type="text" name="microsoft_office" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">MS Office Email</span><input type="email" name="ms_office_email" class="<?= $fc ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">IP Address</span><input type="text" name="ip_address" class="<?= $fcm ?>"></label>
        <label class="flex flex-col gap-gutter-xs"><span class="<?= $lbl ?>">MAC Address</span><input type="text" name="mac_address" class="<?= $fcm ?>"></label>
        <label class="flex flex-col gap-gutter-xs">
            <span class="<?= $lbl ?>">Endpoint Secure <span class="text-light-error dark:text-dark-error">*</span></span>
            <select name="endpoint_secure" required class="<?= $fc ?> cursor-pointer">
                <option value="">-- Select Yes/No --</option>
                <option value="Y">Yes</option>
                <option value="N">No</option>
            </select>
        </label>
        <label class="flex flex-col gap-gutter-xs">
            <span class="<?= $lbl ?>">Firewall <span class="text-light-error dark:text-dark-error">*</span></span>
            <select name="firewall" required class="<?= $fc ?> cursor-pointer">
                <option value="">-- Select Yes/No --</option>
                <option value="Y">Yes</option>
                <option value="N">No</option>
            </select>
        </label>
    </div>
</div>

<div class="border-t border-light-outline-variant dark:border-dark-outline-variant pt-gutter-md">
    <p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-gutter-sm">Personnel &amp; Remarks</p>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter-md">
        <label class="flex flex-col gap-gutter-xs">
            <span class="<?= $lbl ?>">Checked By <span class="text-light-error dark:text-dark-error">*</span></span>
            <input type="text" name="checked_by" list="staff_list_sat" required class="<?= $fc ?>">
            <datalist id="staff_list_sat">
                <?php foreach ($staff_users as $su): ?>
                    <option value="<?= htmlspecialchars($su) ?>">
                <?php endforeach; ?>
            </datalist>
        </label>
        <label class="flex flex-col gap-gutter-xs">
            <span class="<?= $lbl ?>">Encoded By <span class="text-light-error dark:text-dark-error">*</span></span>
            <input type="text" name="encoded_by" list="staff_list_sat" required class="<?= $fc ?>">
        </label>
        <label class="flex flex-col gap-gutter-xs">
            <span class="<?= $lbl ?>">Remarks Date</span>
            <input type="date" name="remarks_date" class="<?= $fc ?>">
        </label>
    </div>
    <label class="flex flex-col gap-gutter-xs mt-gutter-md">
        <span class="<?= $lbl ?>">Remarks</span>
        <textarea name="remarks" rows="2" class="<?= $fc ?> resize-y"></textarea>
    </label>
</div>
