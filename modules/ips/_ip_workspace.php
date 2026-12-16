<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(403); exit('Forbidden'); }
/**
 * Shared IP Inventory Workspace (used by modules/ips/index.php and modules/ips_outsourced/index.php)
 *
 * Expected variables:
 *   $active_ip_tab   ('main' | 'outsourced')
 *   $is_outsourced_ip (bool)
 *   $ip_badge_text, $ip_heading, $ip_subtitle_html, $ip_pool_desc
 *   $ips, $subnets, $total_ips, $active_ips, $available_ips, $offline_ips, $reserved_ips
 *   $search_term, $filter_subnet, $filter_status, $sort_by, $limit_param, $limit, $offset, $page, $total_items, $total_pages
 *   $success_msg, $error_msg
 */
$is_outsourced_ip = !empty($is_outsourced_ip);
$ip_buildings = ['ACIS', 'Bayanihan', 'Bio Safety', 'Capiz', 'Dietary', 'Frontline', 'HOPSS', 'Isolation', 'Lingap Baga', 'Medicine', 'OB-Gyne/Pedia', 'OPD', 'Orthopaedics', 'Surgery', 'Trauma', 'Wellness'];
$ip_floors = ['GF', '2F', '3F', '4F', '5F', '6F', '7F'];
$ip_device_types = ['HCI', 'Server', 'Workstation', 'Outsourced', 'Printer', 'LED', 'Router', 'Switch', 'Access Point', 'Laptop', 'Firewall', 'Other'];
$inputClass = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary transition-colors duration-state-change';
$monoInputClass = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-mono text-mono-md tabular-nums text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary transition-colors duration-state-change';
?>

<main data-hsnm-workspace class="flex-1 min-w-0 p-gutter-lg overflow-y-auto custom-scrollbar flex flex-col gap-gutter-lg bg-light-background dark:bg-dark-background">
    <?php require __DIR__ . '/../../includes/satellite_ip_tabs.php'; ?>

    <!-- Header -->
    <header class="flex flex-wrap items-center justify-between gap-gutter-md">
        <div class="flex flex-col gap-gutter-xs">
            <div class="flex items-center gap-gutter-sm flex-wrap">
                <span class="px-2 py-0.5 rounded font-label text-label-sm border <?= $is_outsourced_ip ? 'bg-violet-500/15 border-violet-500/30 text-violet-400' : 'bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary' ?>">
                    <?= htmlspecialchars($ip_badge_text) ?>
                </span>
                <h1 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface"><?= htmlspecialchars($ip_heading) ?></h1>
            </div>
            <p class="font-body text-body-md text-light-on-surface-variant dark:text-dark-on-surface-variant flex items-center gap-2 flex-wrap">
                <?= $ip_subtitle_html ?>
            </p>
        </div>

        <div class="no-print flex flex-wrap items-center gap-gutter-sm">
            <button type="button" onclick="toggleInlinePanel('addIpPanel')" aria-expanded="false" aria-controls="addIpPanel"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded <?= $is_outsourced_ip ? 'bg-violet-600 text-white' : 'bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container' ?> hover:opacity-90 font-label text-label-lg cursor-pointer">
                <span class="material-symbols-outlined text-title-md">add</span>
                <span><?= $is_outsourced_ip ? 'Add Outsourced IP' : 'Add IP' ?></span>
            </button>
            <button type="button" onclick="toggleInlinePanel('importIpPanel')" aria-expanded="false" aria-controls="importIpPanel"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer">
                <span class="material-symbols-outlined text-title-md text-amber-500">upload_file</span>
                <span>Import CSV</span>
            </button>
            <a href="?export=excel"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">table_chart</span>
                <span>Export Excel</span>
            </a>
            <a href="?export=csv"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md">
                <span class="material-symbols-outlined text-title-md text-sky-500">download</span>
                <span>Export CSV</span>
            </a>
            <button type="button" onclick="runArpScan()"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer" title="Scan local network for active ARP entries">
                <span class="material-symbols-outlined text-title-md text-teal-400">router</span>
                <span>ARP Scan</span>
            </button>
            <form method="POST" data-ajax-form data-ajax-confirm="Run batch check to set Device Type to Workstation for all JBL- control numbers?" data-reset-on-success="false" data-close-on-success="false" class="inline">
                <?= getCsrfInput() ?>
                <input type="hidden" name="action" value="batch_update_device_types">
                <button type="submit"
                    class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer">
                    <span class="material-symbols-outlined text-title-md text-purple-400">sync_alt</span>
                    <span>Sync Types</span>
                </button>
            </form>
            <form method="POST" data-ajax-form data-ajax-confirm="Batch update: set status to Available for all IPs with empty identity fields, and convert any Conflict status to Available?" data-reset-on-success="false" data-close-on-success="false" class="inline">
                <?= getCsrfInput() ?>
                <input type="hidden" name="action" value="batch_update_available_status">
                <button type="submit"
                    class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer">
                    <span class="material-symbols-outlined text-title-md text-cyan-400">dns</span>
                    <span>Sync Available</span>
                </button>
            </form>
            <button type="button" onclick="printData()"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer">
                <span class="material-symbols-outlined text-title-md">print</span>
                <span>Print</span>
            </button>
        </div>
    </header>

    <?php if ($success_msg): ?>
        <div class="p-3 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary text-light-on-surface dark:text-dark-on-surface font-body text-body-md flex items-center justify-between">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">check_circle</span>
                <span><?= htmlspecialchars($success_msg) ?></span>
            </div>
            <button type="button" onclick="this.parentElement.remove()"><span class="material-symbols-outlined text-[18px]">close</span></button>
        </div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md flex items-center justify-between">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md">error</span>
                <span><?= htmlspecialchars($error_msg) ?></span>
            </div>
            <button type="button" onclick="this.parentElement.remove()"><span class="material-symbols-outlined text-[18px]">close</span></button>
        </div>
    <?php endif; ?>

    <!-- AJAX Toast Banner -->
    <div id="ajax-toast" role="status" aria-live="polite" class="hidden items-center justify-between px-gutter-md py-2.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary no-print">
        <div class="flex items-center gap-gutter-sm min-w-0">
            <span id="ajax-toast-icon" class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary shrink-0">check_circle</span>
            <span id="ajax-toast-text" class="font-body text-body-md text-light-on-surface dark:text-dark-on-surface truncate"></span>
        </div>
        <button type="button" onclick="document.getElementById('ajax-toast').classList.add('hidden');document.getElementById('ajax-toast').classList.remove('flex');" class="ml-3 text-light-outline dark:text-dark-outline cursor-pointer"><span class="material-symbols-outlined text-[18px]">close</span></button>
    </div>

    <!-- Stats Cards -->
    <section data-hsnm-refresh="kpis" class="grid grid-cols-2 md:grid-cols-5 gap-gutter-md">
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Total IPs</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">dns</span>
            </div>
            <span data-kpi="total" class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($total_ips) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline"><?= htmlspecialchars($ip_pool_desc) ?></span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Active IPs</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">check_circle</span>
            </div>
            <span data-kpi="active" class="font-headline text-headline-md tabular-nums text-light-primary dark:text-dark-primary"><?= number_format($active_ips) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Assigned &amp; online</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Available IPs</span>
                <span class="material-symbols-outlined text-title-md text-sky-500">radio_button_unchecked</span>
            </div>
            <span data-kpi="available" class="font-headline text-headline-md tabular-nums text-sky-500"><?= number_format($available_ips) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Ready for allocation</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Offline IPs</span>
                <span class="material-symbols-outlined text-title-md text-amber-500">power_off</span>
            </div>
            <span data-kpi="offline" class="font-headline text-headline-md tabular-nums text-amber-500"><?= number_format($offline_ips) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Unreachable / inactive</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm col-span-2 md:col-span-1">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Reserved IPs</span>
                <span class="material-symbols-outlined text-title-md text-purple-400">bookmark</span>
            </div>
            <span data-kpi="reserved" class="font-headline text-headline-md tabular-nums text-purple-400"><?= number_format($reserved_ips) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Static / infrastructure</span>
        </div>
    </section>

    <!-- Inline AJAX Panel 1: Add IP -->
    <section id="addIpPanel" data-panel-group="ips" aria-labelledby="inline-add-ip-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">add_circle</span>
                <h2 id="inline-add-ip-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface"><?= $is_outsourced_ip ? 'Add Outsourced IP Address' : 'Add IP Address' ?></h2>
            </div>
            <button type="button" data-close-panel="addIpPanel" class="text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer"><span class="material-symbols-outlined text-title-md">close</span></button>
        </div>

        <form method="POST" data-ajax-form class="flex flex-col gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="add_ip">
            <div data-panel-error class="hidden p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-sm"></div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">IP Address</span>
                    <input type="text" name="ip_address" required placeholder="192.163.10.50" class="<?= $monoInputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">MAC Address</span>
                    <input type="text" name="mac_address" placeholder="00-11-22-33-44-55" class="<?= $monoInputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Hostname</span>
                    <input type="text" name="hostname" placeholder="Hostname" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Control Number</span>
                    <?php if ($is_outsourced_ip): ?>
                        <div class="flex items-center">
                            <span class="px-2.5 py-2 text-xs font-mono font-bold bg-violet-500/15 text-violet-400 border border-violet-500/30 rounded-l border-r-0 whitespace-nowrap">JBL-OS-</span>
                            <input type="text" name="control_number" id="add_ip_control_number" placeholder="e.g. LAB-PC001" oninput="enforceIpOsPrefix(this)" class="<?= $monoInputClass ?> rounded-l-none">
                        </div>
                    <?php else: ?>
                        <input type="text" name="control_number" placeholder="Control Number" class="<?= $monoInputClass ?>">
                    <?php endif; ?>
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Building</span>
                    <select name="building" class="<?= $inputClass ?> cursor-pointer">
                        <option value="">Select Building</option>
                        <?php foreach ($ip_buildings as $b): ?><option value="<?= htmlspecialchars($b) ?>"><?= htmlspecialchars($b) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Floor</span>
                    <select name="floor" class="<?= $inputClass ?> cursor-pointer">
                        <option value="">Select Floor</option>
                        <?php foreach ($ip_floors as $f): ?><option value="<?= htmlspecialchars($f) ?>"><?= htmlspecialchars($f) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Department</span>
                    <input type="text" name="department" placeholder="Department" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">OM Name</span>
                    <input type="text" name="om_name" placeholder="OM Name" class="<?= $inputClass ?>">
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Subnet (Optional)</span>
                    <select name="subnet_id" class="<?= $inputClass ?> cursor-pointer">
                        <option value="">Select Subnet (Optional)</option>
                        <?php foreach ($subnets as $subnet): ?>
                            <option value="<?= $subnet['id'] ?>"><?= htmlspecialchars($subnet['name']) ?> (<?= htmlspecialchars($subnet['cidr']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Status</span>
                    <select name="status" class="<?= $inputClass ?> cursor-pointer">
                        <option value="active">Active</option>
                        <option value="available">Available</option>
                        <option value="reserved">Reserved</option>
                        <option value="offline">Offline</option>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Device Type</span>
                    <select name="device_type" class="<?= $inputClass ?> cursor-pointer">
                        <?php foreach ($ip_device_types as $dt): ?>
                            <option value="<?= htmlspecialchars($dt) ?>" <?= ($is_outsourced_ip && $dt === 'Outsourced') ? 'selected' : '' ?>><?= htmlspecialchars($dt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Description</span>
                    <textarea name="description" rows="2" placeholder="Description" class="<?= $inputClass ?> resize-y"></textarea>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Remarks</span>
                    <textarea name="remarks" rows="2" placeholder="Remarks" class="<?= $inputClass ?> resize-y"></textarea>
                </label>
            </div>

            <footer class="flex items-center justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="addIpPanel" class="px-gutter-md py-2 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high font-label text-label-lg cursor-pointer">Cancel</button>
                <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container hover:opacity-90 font-label text-label-lg cursor-pointer">Save IP</button>
            </footer>
        </form>
    </section>

    <!-- Inline AJAX Panel 2: Edit IP -->
    <section id="editIpPanel" data-panel-group="ips" data-inline-edit-panel aria-labelledby="inline-edit-ip-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">edit_square</span>
                <h2 id="inline-edit-ip-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Edit IP Address</h2>
            </div>
            <button type="button" data-close-panel="editIpPanel" class="text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer"><span class="material-symbols-outlined text-title-md">close</span></button>
        </div>

        <form method="POST" data-ajax-form class="flex flex-col gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="edit_ip">
            <input type="hidden" name="id" id="edit_id">
            <div data-panel-error class="hidden p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-sm"></div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">IP Address</span>
                    <input type="text" name="ip_address" id="edit_ip_address" required class="<?= $monoInputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">MAC Address</span>
                    <input type="text" name="mac_address" id="edit_mac_address" placeholder="00-11-22-33-44-55" class="<?= $monoInputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Hostname</span>
                    <input type="text" name="hostname" id="edit_hostname" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Control Number</span>
                    <input type="text" name="control_number" id="edit_control_number" class="<?= $monoInputClass ?>">
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Building</span>
                    <select name="building" id="edit_building" class="<?= $inputClass ?> cursor-pointer">
                        <option value="">Select Building</option>
                        <?php foreach ($ip_buildings as $b): ?><option value="<?= htmlspecialchars($b) ?>"><?= htmlspecialchars($b) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Floor</span>
                    <select name="floor" id="edit_floor" class="<?= $inputClass ?> cursor-pointer">
                        <option value="">Select Floor</option>
                        <?php foreach ($ip_floors as $f): ?><option value="<?= htmlspecialchars($f) ?>"><?= htmlspecialchars($f) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Department</span>
                    <input type="text" name="department" id="edit_department" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">OM Name</span>
                    <input type="text" name="om_name" id="edit_om_name" class="<?= $inputClass ?>">
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Status</span>
                    <select name="status" id="edit_status" class="<?= $inputClass ?> cursor-pointer">
                        <option value="active">Active</option>
                        <option value="available">Available</option>
                        <option value="reserved">Reserved</option>
                        <option value="offline">Offline</option>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Device Type</span>
                    <select name="device_type" id="edit_device_type" class="<?= $inputClass ?> cursor-pointer">
                        <?php foreach ($ip_device_types as $dt): ?><option value="<?= htmlspecialchars($dt) ?>"><?= htmlspecialchars($dt) ?></option><?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Description</span>
                    <textarea name="description" id="edit_description" rows="2" class="<?= $inputClass ?> resize-y"></textarea>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Remarks</span>
                    <textarea name="remarks" id="edit_remarks" rows="2" class="<?= $inputClass ?> resize-y"></textarea>
                </label>
            </div>

            <footer class="flex items-center justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="editIpPanel" class="px-gutter-md py-2 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high font-label text-label-lg cursor-pointer">Cancel</button>
                <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container hover:opacity-90 font-label text-label-lg cursor-pointer">Update IP</button>
            </footer>
        </form>
    </section>

    <!-- Inline AJAX Panel 3: Import CSV/XLSX -->
    <section id="importIpPanel" data-panel-group="ips" aria-labelledby="inline-import-ip-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-amber-500/60 p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-amber-500">upload_file</span>
                <h2 id="inline-import-ip-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Import IPs from CSV / Excel</h2>
            </div>
            <button type="button" data-close-panel="importIpPanel" class="text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer"><span class="material-symbols-outlined text-title-md">close</span></button>
        </div>

        <form method="POST" enctype="multipart/form-data" data-ajax-form class="flex flex-col gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="import_csv">
            <div data-panel-error class="hidden p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-sm"></div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-gutter-md items-start">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Select CSV / XLSX File</span>
                    <input type="file" name="csv_file" accept=".csv,.xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" required
                        class="w-full text-body-sm text-light-on-surface-variant dark:text-dark-on-surface-variant file:mr-4 file:py-2 file:px-4 file:rounded file:border-0 file:text-label-sm file:font-semibold file:bg-amber-500/15 file:text-amber-500 hover:file:bg-amber-500/25 file:cursor-pointer border border-light-outline-variant dark:border-dark-outline-variant rounded p-2 bg-light-surface-container dark:bg-dark-surface-container">
                </label>
                <div class="p-3 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-sm text-light-on-surface-variant dark:text-dark-on-surface-variant space-y-1">
                    <p class="font-label text-label-md text-light-on-surface dark:text-dark-on-surface flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-[16px] text-amber-500">info</span> Supported Format
                    </p>
                    <p>Existing IPs update MAC, Hostname, Control Number &amp; Location automatically.</p>
                    <a href="?download_template=csv" class="inline-flex items-center gap-1 font-label text-label-sm text-light-primary dark:text-dark-primary hover:underline pt-1">
                        <span class="material-symbols-outlined text-[15px]">download</span> Download Import Template (.xlsx)
                    </a>
                </div>
            </div>

            <footer class="flex items-center justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="importIpPanel" class="px-gutter-md py-2 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high font-label text-label-lg cursor-pointer">Cancel</button>
                <button type="submit" class="inline-flex items-center gap-gutter-xs px-gutter-lg py-2 rounded bg-amber-600 text-white hover:bg-amber-700 font-label text-label-lg cursor-pointer">
                    <span class="material-symbols-outlined text-title-md">upload</span> Upload &amp; Import
                </button>
            </footer>
        </form>
    </section>

    <!-- Inline AJAX Panel 4: Ping / ARP Diagnostics -->
    <section id="pingIpPanel" data-panel-group="ips" data-keep-table="true" aria-labelledby="inline-ping-ip-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">network_ping</span>
                <h2 id="inline-ping-ip-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Ping &amp; ARP Diagnostics</h2>
            </div>
            <button type="button" onclick="closePingPanel()" class="text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer"><span class="material-symbols-outlined text-title-md">close</span></button>
        </div>
        <pre id="pingOutput" class="bg-dark-surface-container-lowest border border-dark-outline-variant rounded p-gutter-md font-mono text-body-sm text-dark-primary max-h-60 overflow-y-auto whitespace-pre-wrap custom-scrollbar"></pre>
        <div class="flex justify-end pt-gutter-md">
            <button type="button" onclick="closePingPanel()" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest cursor-pointer">Close &amp; Sync</button>
        </div>
    </section>

    <!-- Control Bar -->
    <section aria-label="Filter IPs" class="no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-sm">
        <form method="GET" data-hsnm-filter-form class="flex flex-wrap items-center gap-gutter-sm">
            <div class="relative flex-1 min-w-60 flex items-center">
                <span class="material-symbols-outlined absolute left-3 text-title-md text-light-outline dark:text-dark-outline pointer-events-none">search</span>
                <input type="search" name="search" id="searchInput" value="<?= htmlspecialchars($search_term) ?>" placeholder="Search IP, MAC, Hostname, Control#, Location..."
                    class="w-full pl-10 pr-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary">
            </div>

            <select name="subnet" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer max-w-[200px]">
                <option value="All" <?= $filter_subnet === 'All' ? 'selected' : '' ?>>All Subnets</option>
                <?php foreach ($subnets as $sn): ?>
                    <option value="<?= htmlspecialchars($sn['id']) ?>" <?= (string)$filter_subnet === (string)$sn['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($sn['name']) ?> (<?= htmlspecialchars($sn['cidr']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="status" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="All" <?= $filter_status === 'All' ? 'selected' : '' ?>>All Status</option>
                <option value="active" <?= $filter_status === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="available" <?= $filter_status === 'available' ? 'selected' : '' ?>>Available</option>
                <option value="offline" <?= $filter_status === 'offline' ? 'selected' : '' ?>>Offline</option>
                <option value="reserved" <?= $filter_status === 'reserved' ? 'selected' : '' ?>>Reserved</option>
            </select>

            <select name="sort" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="ip_asc" <?= $sort_by === 'ip_asc' ? 'selected' : '' ?>>IP (Asc)</option>
                <option value="ip_desc" <?= $sort_by === 'ip_desc' ? 'selected' : '' ?>>IP (Desc)</option>
                <option value="hostname_asc" <?= $sort_by === 'hostname_asc' ? 'selected' : '' ?>>Hostname (A-Z)</option>
                <option value="hostname_desc" <?= $sort_by === 'hostname_desc' ? 'selected' : '' ?>>Hostname (Z-A)</option>
                <option value="status_asc" <?= $sort_by === 'status_asc' ? 'selected' : '' ?>>Status (A-Z)</option>
                <option value="status_desc" <?= $sort_by === 'status_desc' ? 'selected' : '' ?>>Status (Z-A)</option>
                <option value="location_asc" <?= $sort_by === 'location_asc' ? 'selected' : '' ?>>Location (A-Z)</option>
                <option value="location_desc" <?= $sort_by === 'location_desc' ? 'selected' : '' ?>>Location (Z-A)</option>
            </select>

            <select name="limit" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-mono text-mono-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="15" <?= $limit_param == '15' ? 'selected' : '' ?>>15</option>
                <option value="25" <?= $limit_param == '25' ? 'selected' : '' ?>>25</option>
                <option value="50" <?= $limit_param == '50' ? 'selected' : '' ?>>50</option>
                <option value="100" <?= $limit_param == '100' ? 'selected' : '' ?>>100</option>
                <option value="all" <?= $limit_param === 'all' ? 'selected' : '' ?>>All</option>
            </select>

            <button type="submit" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest cursor-pointer">Filter</button>
            <?php if ($search_term !== '' || $filter_subnet !== 'All' || $filter_status !== 'All'): ?>
                <a href="index.php" class="px-3 py-2 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 text-light-error dark:text-dark-error font-label text-label-md hover:opacity-80">Clear</a>
            <?php endif; ?>
        </form>
    </section>

    <!-- Data Table -->
    <section data-hsnm-refresh="table" class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant overflow-hidden flex flex-col">
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container dark:bg-dark-surface-container">
                        <th class="no-print py-3 px-3 w-10 text-center">
                            <input type="checkbox" onclick="toggleAll(this)" class="rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary">
                        </th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">IP Address</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">MAC Address</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Hostname</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Control Number</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Location</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">OM Name</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Status</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Type</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Remarks</th>
                        <th class="no-print py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Last Edited By</th>
                        <th class="no-print py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase text-right whitespace-nowrap">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-light-outline-variant dark:divide-dark-outline-variant font-body text-body-sm">
                    <?php if (empty($ips)): ?>
                        <tr>
                            <td colspan="12" class="px-6 py-12 text-center text-light-outline dark:text-dark-outline">No IPs found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($ips as $item): ?>
                            <?php $item_json = htmlspecialchars(json_encode($item), ENT_QUOTES, 'UTF-8'); ?>
                            <tr id="row-<?= str_replace('.', '-', $item['ip_address']) ?>" class="hover:bg-light-surface-container dark:hover:bg-dark-surface-container transition-colors" data-item='<?= $item_json ?>'>
                                <td class="no-print py-2.5 px-3 text-center">
                                    <input type="checkbox" class="item-checkbox rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary" value="<?= $item['id'] ?>">
                                </td>
                                <td class="py-2.5 px-3 font-mono font-medium text-light-on-surface dark:text-dark-on-surface whitespace-nowrap cursor-pointer hover:text-light-primary dark:hover:text-dark-primary transition-colors"
                                    onclick='openEditModal(<?= $item_json ?>)' title="Click to edit">
                                    <?= htmlspecialchars($item['ip_address']) ?>
                                </td>
                                <td class="col-mac py-2.5 px-3 font-mono tabular-nums text-light-outline dark:text-dark-outline whitespace-nowrap"><?= htmlspecialchars($item['mac_address'] ?: '-') ?></td>
                                <td class="col-hostname py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap"><?= htmlspecialchars($item['hostname'] ?: '-') ?></td>
                                <td class="py-2.5 px-3 font-mono text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap"><?= htmlspecialchars($item['control_number'] ?: '-') ?></td>
                                <td class="py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap"><?= htmlspecialchars($item['location'] ?: '-') ?></td>
                                <td class="py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap"><?= htmlspecialchars($item['om_name'] ?: '-') ?></td>
                                <td class="col-status py-2.5 px-3 whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <span class="status-dot w-1.5 h-1.5 rounded-full <?= getIpDotClass($item['status']) ?>"></span>
                                        <span class="status-text font-label <?= getIpStatusColor($item['status']) ?>"><?= ucfirst(htmlspecialchars($item['status'])) ?></span>
                                    </div>
                                </td>
                                <td class="py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap"><?= htmlspecialchars($item['device_type'] ?: 'Other') ?></td>
                                <td class="py-2.5 px-3 text-light-outline dark:text-dark-outline truncate max-w-[140px] whitespace-nowrap" title="<?= htmlspecialchars($item['remarks'] ?? '') ?>"><?= htmlspecialchars($item['remarks'] ?: '-') ?></td>
                                <td class="no-print py-2.5 px-3 text-light-outline dark:text-dark-outline whitespace-nowrap">
                                    <?php if (!empty($item['last_edited_by'])): ?>
                                        <span><?= htmlspecialchars($item['last_edited_by']) ?> &middot; <?= date('M d', strtotime($item['last_edited_at'])) ?></span>
                                    <?php else: ?>
                                        <span>&mdash;</span>
                                    <?php endif; ?>
                                </td>
                                <td class="no-print py-2.5 px-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1 text-light-outline dark:text-dark-outline">
                                        <button type="button" onclick="pingIP('<?= htmlspecialchars($item['ip_address'], ENT_QUOTES) ?>')" title="Ping IP"
                                            class="p-1 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high hover:text-light-primary dark:hover:text-dark-primary transition-colors cursor-pointer">
                                            <span class="material-symbols-outlined text-title-sm">network_ping</span>
                                        </button>
                                        <button type="button" onclick='openEditModal(<?= $item_json ?>)' title="Edit IP"
                                            class="p-1 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high hover:text-light-primary dark:hover:text-dark-primary transition-colors cursor-pointer">
                                            <span class="material-symbols-outlined text-title-sm">edit</span>
                                        </button>
                                        <form method="POST" data-ajax-form data-ajax-confirm="Delete IP?" data-reset-on-success="false" data-close-on-success="false" class="inline">
                                            <?= getCsrfInput() ?>
                                            <input type="hidden" name="action" value="delete_ip">
                                            <input type="hidden" name="id" value="<?= $item['id'] ?>">
                                            <button type="submit" title="Delete IP"
                                                class="p-1 rounded hover:bg-light-error-container/30 dark:hover:bg-dark-error-container/30 hover:text-light-error dark:hover:text-dark-error transition-colors cursor-pointer">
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
        <?php if ($total_items > 0): ?>
            <footer data-hsnm-pagination class="no-print px-gutter-md py-3 border-t border-light-outline-variant dark:border-dark-outline-variant flex flex-wrap items-center justify-between gap-gutter-sm">
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline tabular-nums">
                    Showing <?= $offset + 1 ?> to <?= min($offset + $limit, $total_items) ?> of <?= number_format($total_items) ?> results
                </span>
                <?php if ($total_pages > 1): ?>
                    <div class="flex items-center gap-gutter-xs">
                        <a href="?page=1&search=<?= urlencode($search_term) ?>&subnet=<?= urlencode($filter_subnet) ?>&status=<?= urlencode($filter_status) ?>&sort=<?= urlencode($sort_by) ?>&limit=<?= $limit ?>"
                            class="px-2 py-1 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high <?= $page <= 1 ? 'pointer-events-none opacity-40' : '' ?>" title="First Page">
                            <span class="material-symbols-outlined text-title-sm">first_page</span>
                        </a>
                        <a href="?page=<?= max(1, $page - 1) ?>&search=<?= urlencode($search_term) ?>&subnet=<?= urlencode($filter_subnet) ?>&status=<?= urlencode($filter_status) ?>&sort=<?= urlencode($sort_by) ?>&limit=<?= $limit ?>"
                            class="px-2 py-1 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high <?= $page <= 1 ? 'pointer-events-none opacity-40' : '' ?>">
                            <span class="material-symbols-outlined text-title-sm">chevron_left</span>
                        </a>
                        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                            <a href="?page=<?= $i ?>&search=<?= urlencode($search_term) ?>&subnet=<?= urlencode($filter_subnet) ?>&status=<?= urlencode($filter_status) ?>&sort=<?= urlencode($sort_by) ?>&limit=<?= $limit ?>"
                                class="px-2.5 py-1 rounded font-label text-label-sm tabular-nums transition-colors <?= $i === $page ? 'bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>
                        <a href="?page=<?= min($total_pages, $page + 1) ?>&search=<?= urlencode($search_term) ?>&subnet=<?= urlencode($filter_subnet) ?>&status=<?= urlencode($filter_status) ?>&sort=<?= urlencode($sort_by) ?>&limit=<?= $limit ?>"
                            class="px-2 py-1 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high <?= $page >= $total_pages ? 'pointer-events-none opacity-40' : '' ?>">
                            <span class="material-symbols-outlined text-title-sm">chevron_right</span>
                        </a>
                        <a href="?page=<?= $total_pages ?>&search=<?= urlencode($search_term) ?>&subnet=<?= urlencode($filter_subnet) ?>&status=<?= urlencode($filter_status) ?>&sort=<?= urlencode($sort_by) ?>&limit=<?= $limit ?>"
                            class="px-2 py-1 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high <?= $page >= $total_pages ? 'pointer-events-none opacity-40' : '' ?>" title="Last Page">
                            <span class="material-symbols-outlined text-title-sm">last_page</span>
                        </a>
                    </div>
                <?php endif; ?>
            </footer>
        <?php endif; ?>
    </section>
</main>

<script>
    const IP_BUILDINGS = <?= json_encode($ip_buildings) ?>;
    const IP_FLOORS = <?= json_encode($ip_floors) ?>;

    function enforceIpOsPrefix(el) {
        if (!el) return;
        let v = el.value.toUpperCase();
        if (v.startsWith('JBL-OS-')) {
            el.value = v.substring(7);
        }
    }

    function openEditModal(item) {
        document.getElementById('edit_id').value = item.id;
        document.getElementById('edit_ip_address').value = item.ip_address || '';
        document.getElementById('edit_mac_address').value = item.mac_address || '';
        document.getElementById('edit_hostname').value = item.hostname || '';
        document.getElementById('edit_control_number').value = item.control_number || '';

        let dept = item.location || '';
        let building = '', floor = '';
        for (const b of IP_BUILDINGS) {
            if (dept.startsWith(b)) { building = b; dept = dept.substring(b.length).trim(); break; }
        }
        for (const f of IP_FLOORS) {
            if (dept.startsWith(f)) { floor = f; dept = dept.substring(f.length).trim(); break; }
        }

        document.getElementById('edit_building').value = building;
        document.getElementById('edit_floor').value = floor;
        document.getElementById('edit_department').value = dept;
        document.getElementById('edit_om_name').value = item.om_name || '';
        document.getElementById('edit_status').value = item.status || 'active';
        document.getElementById('edit_device_type').value = item.device_type || 'Other';
        document.getElementById('edit_description').value = item.description || '';
        document.getElementById('edit_remarks').value = item.remarks || '';
        toggleInlinePanel('editIpPanel', true, { open: true });
    }

    function pingIP(ip) {
        const heading = document.getElementById('inline-ping-ip-heading');
        const outputDiv = document.getElementById('pingOutput');
        if (heading) heading.textContent = 'Ping Diagnostics (' + ip + ')';
        toggleInlinePanel('pingIpPanel', true, { open: true });
        outputDiv.textContent = "Pinging " + ip + "...\n";

        const formData = new FormData();
        formData.append('action', 'ping_ip');
        formData.append('ip_address', ip);
        formData.append('csrf_token', '<?= generateCsrfToken() ?>');

        fetch('', { method: 'POST', body: formData, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    outputDiv.textContent = data.output;
                    if (typeof window.refreshHsnmWorkspace === 'function') window.refreshHsnmWorkspace();
                } else {
                    outputDiv.textContent = "Error: " + (data.error || 'Unknown error');
                }
            })
            .catch(err => { outputDiv.textContent = "Request failed: " + err; });
    }

    function runArpScan() {
        const heading = document.getElementById('inline-ping-ip-heading');
        const outputDiv = document.getElementById('pingOutput');
        if (heading) heading.textContent = 'ARP Scan Results';
        toggleInlinePanel('pingIpPanel', true, { open: true });
        outputDiv.textContent = "Running ARP scan...\nScanning network for active devices...\n";

        const formData = new FormData();
        formData.append('action', 'arp_scan');
        formData.append('csrf_token', '<?= generateCsrfToken() ?>');

        fetch('', { method: 'POST', body: formData, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.json())
            .then(data => {
                outputDiv.textContent = data.success ? data.output : ("Error: " + (data.error || 'Unknown error'));
            })
            .catch(err => { outputDiv.textContent = "Request failed: " + err; });
    }

    function closePingPanel() {
        toggleInlinePanel('pingIpPanel', true, { open: false });
        document.getElementById('pingOutput').textContent = '';
        if (typeof window.refreshHsnmWorkspace === 'function') window.refreshHsnmWorkspace();
    }

    function toggleAll(source) {
        document.querySelectorAll('.item-checkbox').forEach(cb => cb.checked = source.checked);
    }

    function printData() {
        const checkboxes = document.querySelectorAll('.item-checkbox:checked');
        const rows = document.querySelectorAll('tbody tr');
        if (checkboxes.length > 0 && checkboxes.length < rows.length) {
            document.body.classList.add('print-filtered');
            rows.forEach(tr => {
                const cb = tr.querySelector('.item-checkbox');
                tr.classList.toggle('print-row-selected', !!(cb && cb.checked));
            });
        } else {
            document.body.classList.remove('print-filtered');
            rows.forEach(tr => tr.classList.remove('print-row-selected'));
        }
        setTimeout(() => window.print(), 300);
    }

    const searchInputEl = document.getElementById('searchInput');
    if (searchInputEl) {
        searchInputEl.addEventListener('input', function () {
            if (this.value.includes(':')) {
                const s = this.selectionStart, e = this.selectionEnd;
                this.value = this.value.replace(/:/g, '-');
                if (s !== null) this.setSelectionRange(s, e);
            }
        });
    }
</script>

<style>
    @media print {
        .no-print, aside, .sidebar, #mobile-topbar, #bulk-edit-bar { display: none !important; }
        body.print-filtered tbody tr:not(.print-row-selected) { display: none !important; }
        .overflow-x-auto, .overflow-hidden, .custom-scrollbar { overflow: visible !important; height: auto !important; border-radius: 0 !important; box-shadow: none !important; }
        td:first-child, th:first-child, td:last-child, th:last-child { display: none !important; }
        body { background: white !important; color: black !important; }
        table { width: 100% !important; border-collapse: collapse !important; }
        th, td { border: 1px solid #ddd !important; padding: 6px !important; color: black !important; background: white !important; }
        th { background-color: #f2f2f2 !important; font-weight: bold !important; }
    }
</style>

<?php require_once '../../includes/footer.php'; ?>
