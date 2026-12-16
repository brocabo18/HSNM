<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(403); exit('Forbidden'); }
// Determine active page based on current path
$current_path = $_SERVER['REQUEST_URI'] ?? '';
$active_page = 'dashboard';
if (strpos($current_path, '/modules/routers') !== false)
    $active_page = 'routers';
elseif (strpos($current_path, '/modules/switches') !== false)
    $active_page = 'switches';
elseif (strpos($current_path, '/modules/ips_jasmc_st') !== false)
    $active_page = 'ips_jasmc_st';
elseif (strpos($current_path, '/modules/ips_jasmc_vt') !== false)
    $active_page = 'ips_jasmc_vt';
elseif (strpos($current_path, '/modules/ips_doh_jbl_cmc') !== false)
    $active_page = 'ips_doh_jbl_cmc';
elseif (strpos($current_path, '/modules/ips_outsourced') !== false)
    $active_page = 'ips_outsourced';
elseif (strpos($current_path, '/modules/ips_dhcp') !== false)
    $active_page = 'ips_dhcp';
elseif (strpos($current_path, '/modules/ips') !== false)
    $active_page = 'ips';
elseif (strpos($current_path, '/modules/outsourced') !== false)
    $active_page = 'outsourced';
elseif (strpos($current_path, '/modules/supervisor_approval') !== false)
    $active_page = 'supervisor_approval';
elseif (strpos($current_path, '/modules/trash') !== false)
    $active_page = 'trash';
elseif (strpos($current_path, '/modules/computers') !== false)
    $active_page = 'computers';
elseif (strpos($current_path, '/modules/jasmc_st') !== false)
    $active_page = 'jasmc_st';
elseif (strpos($current_path, '/modules/jasmc_vt') !== false)
    $active_page = 'jasmc_vt';
elseif (strpos($current_path, '/modules/doh_jbl_cmc') !== false)
    $active_page = 'doh_jbl_cmc';
elseif (strpos($current_path, '/modules/assets') !== false)
    $active_page = 'assets';
elseif (strpos($current_path, '/modules/maintenance') !== false)
    $active_page = 'maintenance';
elseif (strpos($current_path, '/modules/firewall') !== false)
    $active_page = 'firewall';
elseif (strpos($current_path, '/modules/office') !== false)
    $active_page = 'office';
elseif (strpos($current_path, '/modules/logs') !== false)
    $active_page = 'logs';
elseif (strpos($current_path, '/modules/reconciliation') !== false)
    $active_page = 'reconciliation';
elseif (strpos($current_path, '/modules/ics') !== false)
    $active_page = 'ics';
elseif (strpos($current_path, '/modules/pabx') !== false)
    $active_page = 'pabx';
elseif (strpos($current_path, '/modules/ihoms_links') !== false)
    $active_page = 'ihoms_links';
elseif (strpos($current_path, '/modules/printers') !== false)
    $active_page = 'printers';
elseif (strpos($current_path, '/modules/changelog') !== false)
    $active_page = 'changelog';
elseif (strpos($current_path, '/sync_neon.php') !== false)
    $active_page = 'data_sync';
elseif (strpos($current_path, '/modules/reports') !== false)
    $active_page = 'reports';
elseif (strpos($current_path, '/modules/settings') !== false)
    $active_page = 'settings';

$navBase = 'flex items-center gap-gutter-sm px-3 py-2 rounded transition-colors duration-state-change';
$navInactive = 'text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high';
$navActive = 'bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary';
$subBase = 'px-3 py-1.5 rounded flex items-center gap-gutter-xs font-body text-body-sm transition-colors duration-state-change';
$subInactive = 'text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface hover:bg-light-surface-container-high/50 dark:hover:bg-dark-surface-container-high/50';
$subActive = 'bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary font-semibold';
?>
<!-- Sidebar -->
<aside id="main-sidebar"
    class="w-60 shrink-0 bg-light-surface-container-low dark:bg-dark-surface-container-low border-r border-light-outline-variant dark:border-dark-outline-variant flex flex-col justify-between p-gutter-md gap-gutter-md h-screen">
    <!-- Brand -->
    <div class="flex items-center justify-between gap-gutter-sm px-gutter-xs pt-gutter-xs shrink-0">
        <div class="flex items-center gap-gutter-sm min-w-0">
            <div class="w-9 h-9 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant flex items-center justify-center text-light-primary dark:text-dark-primary shrink-0">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">hub</span>
            </div>
            <div class="flex flex-col min-w-0">
                <span class="font-headline text-title-sm text-light-on-surface dark:text-dark-on-surface truncate"><?= APP_NAME ?></span>
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline truncate">Network Management</span>
            </div>
        </div>
        <!-- Mobile close button -->
        <button onclick="closeSidebar()"
            class="lg:hidden w-8 h-8 flex items-center justify-center rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high transition-colors shrink-0"
            aria-label="Close menu">
            <span class="material-symbols-outlined text-[18px]">close</span>
        </button>
    </div>

    <nav aria-label="Main navigation" class="flex-1 flex flex-col gap-gutter-xs overflow-y-auto custom-scrollbar pr-1">
        <a class="<?= $navBase ?> <?= $active_page === 'dashboard' ? $navActive : $navInactive ?>"
            href="<?= BASE_URL ?>/">
            <span class="material-symbols-outlined text-title-md" aria-hidden="true">grid_view</span>
            <span class="font-label text-label-md">Overview</span>
        </a>

        <?php if (canAccessModule('routers')): ?>
            <a class="<?= $navBase ?> <?= $active_page === 'routers' ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/modules/routers/">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">router</span>
                <span class="font-label text-label-md">Routers</span>
            </a>
        <?php endif; ?>

        <?php if (canAccessModule('switches')): ?>
            <a class="<?= $navBase ?> <?= $active_page === 'switches' ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/modules/switches/">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">dns</span>
                <span class="font-label text-label-md">Switches</span>
            </a>
        <?php endif; ?>

        <?php if (canAccessModule('ips')): ?>
            <a class="<?= $navBase ?> <?= $active_page === 'ips' ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/modules/ips/">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">lan</span>
                <span class="font-label text-label-md">IP Addresses</span>
            </a>
            <div class="pl-5 flex flex-col gap-gutter-xs">
                <a class="<?= $subBase ?> <?= $active_page === 'ips_jasmc_st' ? $subActive : $subInactive ?>"
                    href="<?= BASE_URL ?>/modules/ips_jasmc_st/" title="JASMC &mdash; Sto. Tomas IP Addresses">
                    <span>JASMC-ST</span>
                </a>
                <a class="<?= $subBase ?> <?= $active_page === 'ips_jasmc_vt' ? $subActive : $subInactive ?>"
                    href="<?= BASE_URL ?>/modules/ips_jasmc_vt/" title="JASMC &mdash; Victoria Tarlac IP Addresses">
                    <span>JASMC-VT</span>
                </a>
                <a class="<?= $subBase ?> <?= $active_page === 'ips_doh_jbl_cmc' ? $subActive : $subInactive ?>"
                    href="<?= BASE_URL ?>/modules/ips_doh_jbl_cmc/" title="DOH-JBL Children's Medical Center IP Addresses">
                    <span>DOH-JBL-CMC</span>
                </a>
                <a class="<?= $subBase ?> <?= $active_page === 'ips_outsourced' ? 'bg-violet-500/10 border border-violet-500/30 text-violet-500 font-semibold' : $subInactive ?>"
                    href="<?= BASE_URL ?>/modules/ips_outsourced/" title="Outsourced / Donated IPs (JBL-OS-)">
                    <span>Outsourced IPs</span>
                </a>
                <?php
                $dhcp_nav_count = 0;
                try {
                    $dhcp_nav_count = (int)$pdo->query("SELECT COUNT(*) FROM computers WHERE deleted_at IS NULL AND ip_address ILIKE '%DHCP%'")->fetchColumn();
                } catch (Exception $dhcp_e) {}
                ?>
                <a class="<?= $subBase ?> justify-between <?= $active_page === 'ips_dhcp' ? $subActive : $subInactive ?>"
                    href="<?= BASE_URL ?>/modules/ips_dhcp/" title="Workstations set to DHCP in Computer Inventory">
                    <span>DHCP</span>
                    <?php if ($dhcp_nav_count > 0): ?>
                        <span class="px-1.5 py-0.5 rounded-full bg-light-surface-container-highest dark:bg-dark-surface-container-highest font-label text-label-sm text-light-primary dark:text-dark-primary tabular-nums leading-none"><?= $dhcp_nav_count ?></span>
                    <?php endif; ?>
                </a>
            </div>
        <?php endif; ?>

        <?php if (canAccessModule('computers')): ?>
            <a class="<?= $navBase ?> <?= $active_page === 'computers' ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/modules/computers/">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">computer</span>
                <span class="font-label text-label-md">Computers</span>
            </a>
            <div class="pl-5 flex flex-col gap-gutter-xs">
                <?php
                $sa_role = $_SESSION['role'] ?? '';
                if (in_array($sa_role, ['admin', 'supervisor'])):
                    $sa_pending = 0;
                    try {
                        $sa_q = $pdo->query("SELECT COUNT(*) FROM pending_computers WHERE approval_status = 'Pending'");
                        $sa_pending = (int)$sa_q->fetchColumn();
                    } catch (Exception $sa_e) {}
                ?>
                    <a class="<?= $subBase ?> justify-between <?= $active_page === 'supervisor_approval' ? 'bg-amber-500/10 border border-amber-500/30 text-amber-500 font-semibold' : $subInactive ?>"
                        href="<?= BASE_URL ?>/modules/supervisor_approval/index.php"
                        title="Review and approve newly submitted computers">
                        <span>Supervisor Approval</span>
                        <span data-hsnm-refresh="supervisor-badge">
                        <?php if ($sa_pending > 0): ?>
                            <span class="px-1.5 py-0.5 rounded-full bg-amber-500 text-white font-label text-label-sm tabular-nums leading-none"><?= $sa_pending ?></span>
                        <?php endif; ?>
                        </span>
                    </a>
                <?php endif; ?>

                <?php
                $tr_role = $_SESSION['role'] ?? '';
                if (in_array($tr_role, ['admin', 'editor'])):
                    $trash_count = 0;
                    try {
                        $trash_q = $pdo->query("SELECT COUNT(*) FROM computers WHERE deleted_at IS NOT NULL");
                        $trash_count = (int)$trash_q->fetchColumn();
                    } catch (Exception $trash_e) {}
                ?>
                    <a class="<?= $subBase ?> justify-between <?= $active_page === 'trash' ? 'bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error/30 dark:border-dark-error/30 text-light-error dark:text-dark-error font-semibold' : $subInactive ?>"
                        href="<?= BASE_URL ?>/modules/trash/index.php"
                        title="Deleted computers — restore or permanently remove">
                        <span>Trash</span>
                        <?php if ($trash_count > 0): ?>
                            <span class="px-1.5 py-0.5 rounded-full bg-light-error dark:bg-dark-error text-light-on-error dark:text-dark-on-error font-label text-label-sm tabular-nums leading-none"><?= $trash_count ?></span>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>

                <a class="<?= $subBase ?> <?= $active_page === 'jasmc_st' ? $subActive : $subInactive ?>"
                    href="<?= BASE_URL ?>/modules/jasmc_st/" title="JASMC &mdash; Sto. Tomas">
                    <span>JASMC-ST</span>
                </a>
                <a class="<?= $subBase ?> <?= $active_page === 'jasmc_vt' ? $subActive : $subInactive ?>"
                    href="<?= BASE_URL ?>/modules/jasmc_vt/" title="JASMC &mdash; Victoria Tarlac">
                    <span>JASMC-VT</span>
                </a>
                <a class="<?= $subBase ?> <?= $active_page === 'doh_jbl_cmc' ? $subActive : $subInactive ?>"
                    href="<?= BASE_URL ?>/modules/doh_jbl_cmc/" title="DOH-JBL Children's Medical Center">
                    <span>DOH-JBL-CMC</span>
                </a>
                <a class="<?= $subBase ?> <?= $active_page === 'outsourced' ? 'bg-violet-500/10 border border-violet-500/30 text-violet-500 font-semibold' : $subInactive ?>"
                    href="<?= BASE_URL ?>/modules/outsourced/" title="Outsourced / Donated Computers (JBL-OS-)">
                    <span>Outsourced</span>
                </a>
            </div>
        <?php endif; ?>

        <?php if (canAccessModule('computers')): ?>
            <a class="<?= $navBase ?> <?= $active_page === 'assets' ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/modules/assets/">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">inventory_2</span>
                <span class="font-label text-label-md">Asset Inventory</span>
            </a>
            <a class="<?= $navBase ?> <?= $active_page === 'maintenance' ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/modules/maintenance/">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">build</span>
                <span class="font-label text-label-md">Maintenance</span>
            </a>
        <?php endif; ?>

        <?php if (canAccessModule('firewall')): ?>
            <a class="<?= $navBase ?> <?= $active_page === 'firewall' ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/modules/firewall/">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">security</span>
                <span class="font-label text-label-md">Firewall</span>
            </a>
        <?php endif; ?>

        <?php if (canAccessModule('office')): ?>
            <a class="<?= $navBase ?> <?= $active_page === 'office' ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/modules/office/">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">apps</span>
                <span class="font-label text-label-md">MS Office</span>
            </a>
        <?php endif; ?>

        <?php if (canAccessModule('reconciliation')): ?>
            <a class="<?= $navBase ?> <?= $active_page === 'reconciliation' ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/modules/reconciliation/">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">sync_alt</span>
                <span class="font-label text-label-md">Compare &amp; Sync</span>
            </a>
        <?php endif; ?>

        <?php if (canAccessModule('ics')): ?>
            <a class="<?= $navBase ?> <?= $active_page === 'ics' ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/modules/ics/">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">inventory</span>
                <span class="font-label text-label-md">ICS Inventory</span>
            </a>
        <?php endif; ?>

        <?php if (canAccessModule('pabx')): ?>
            <a class="<?= $navBase ?> <?= $active_page === 'pabx' ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/modules/pabx/">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">phone_in_talk</span>
                <span class="font-label text-label-md">PABX Directory</span>
            </a>
        <?php endif; ?>

        <?php if (canAccessModule('ihoms_links')): ?>
            <a class="<?= $navBase ?> <?= $active_page === 'ihoms_links' ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/modules/ihoms_links/">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">link</span>
                <span class="font-label text-label-md">IS Links</span>
            </a>
        <?php endif; ?>

        <?php if (canAccessModule('printers')): ?>
            <a class="<?= $navBase ?> <?= $active_page === 'printers' ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/modules/printers/">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">print</span>
                <span class="font-label text-label-md">Printers</span>
            </a>
        <?php endif; ?>

        <?php if (canAccessModule('queueing_tv')): ?>
            <a class="<?= $navBase ?> <?= $active_page === 'queueing_tv' ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/modules/queueing_tv/">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">tv</span>
                <span class="font-label text-label-md">Queueing TV</span>
            </a>
        <?php endif; ?>

        <?php if (canAccessModule('reports')): ?>
            <a class="<?= $navBase ?> <?= $active_page === 'reports' ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/modules/reports/">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">bar_chart</span>
                <span class="font-label text-label-md">Reports</span>
            </a>
        <?php endif; ?>

        <div class="h-px bg-light-outline-variant dark:bg-dark-outline-variant my-gutter-xs"></div>

        <?php if ((!isset($_SESSION['role']) || $_SESSION['role'] !== 'viewer') && canAccessModule('logs')): ?>
            <a class="<?= $navBase ?> <?= $active_page === 'logs' ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/modules/logs/">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">history</span>
                <span class="font-label text-label-md">Audit Logs</span>
            </a>
        <?php endif; ?>

        <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
            <?php
            $ar_pending = 0;
            try {
                if (isset($pdo) && $pdo) {
                    $ar_q = $pdo->query("SELECT COUNT(*) FROM access_requests WHERE status = 'Pending'");
                    $ar_pending = (int)$ar_q->fetchColumn();
                }
            } catch (Exception $ar_e) {}
            $is_access_ctrl_tab = ($active_page === 'settings' && (($_GET['tab'] ?? '') === 'access_control'));
            ?>
            <a class="<?= $navBase ?> justify-between <?= ($active_page === 'settings' && !$is_access_ctrl_tab) ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/modules/settings/">
                <span class="flex items-center gap-gutter-sm min-w-0">
                    <span class="material-symbols-outlined text-title-md" aria-hidden="true">settings</span>
                    <span class="font-label text-label-md">Settings</span>
                </span>
                <span data-hsnm-refresh="access-badge" id="nav-settings-pending-wrap">
                    <?php if ($ar_pending > 0): ?>
                        <span class="px-1.5 py-0.5 rounded-full bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container font-label text-label-sm tabular-nums leading-none"><?= $ar_pending ?></span>
                    <?php endif; ?>
                </span>
            </a>
            <div class="pl-5 flex flex-col gap-gutter-xs">
                <a class="<?= $subBase ?> justify-between <?= $is_access_ctrl_tab ? $subActive : $subInactive ?>"
                    href="<?= BASE_URL ?>/modules/settings/?tab=access_control"
                    title="Access Control — Supervisor Approval">
                    <span>Access Control</span>
                    <span data-hsnm-refresh="access-sub-badge" id="nav-pending-badge-wrap">
                        <?php if ($ar_pending > 0): ?>
                            <span id="nav-pending-badge" class="px-1.5 py-0.5 rounded-full bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container font-label text-label-sm tabular-nums leading-none"><?= $ar_pending ?></span>
                        <?php endif; ?>
                    </span>
                </a>
            </div>
        <?php endif; ?>

        <?php if (canAccessModule('changelog')): ?>
            <a class="<?= $navBase ?> <?= $active_page === 'changelog' ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/modules/changelog/">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">update</span>
                <span class="font-label text-label-md">Changelog</span>
            </a>
        <?php endif; ?>

        <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
            <a class="<?= $navBase ?> <?= $active_page === 'data_sync' ? $navActive : $navInactive ?>"
                href="<?= BASE_URL ?>/sync_neon.php">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">sync</span>
                <span class="font-label text-label-md">Data Sync</span>
            </a>
        <?php endif; ?>
    </nav>

    <!-- Sidebar Footer -->
    <div class="flex flex-col gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant shrink-0">
        <button id="theme-toggle-btn" type="button" onclick="toggleTheme()"
            class="flex items-center justify-between px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface-variant dark:text-dark-on-surface-variant hover:text-light-on-surface dark:hover:text-dark-on-surface transition-colors duration-state-change cursor-pointer">
            <span class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary dark:block hidden" aria-hidden="true">light_mode</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary dark:hidden block" aria-hidden="true">dark_mode</span>
                <span class="font-label text-label-sm">Switch theme</span>
            </span>
            <span class="material-symbols-outlined text-title-md dark:hidden block" aria-hidden="true">toggle_off</span>
            <span class="material-symbols-outlined text-title-md dark:block hidden text-light-primary dark:text-dark-primary" aria-hidden="true">toggle_on</span>
        </button>

        <a href="<?= BASE_URL ?>/logout"
            class="flex items-center justify-between px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant hover:border-light-error/50 dark:hover:border-dark-error/50 transition-colors group">
            <div class="flex items-center gap-gutter-sm min-w-0">
                <span class="w-7 h-7 rounded-full bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container flex items-center justify-center font-label text-label-sm shrink-0">
                    <?= strtoupper(substr($_SESSION['username'] ?? 'U', 0, 1)) ?>
                </span>
                <div class="flex flex-col min-w-0">
                    <span class="font-label text-label-sm text-light-on-surface dark:text-dark-on-surface truncate">
                        <?= htmlspecialchars($_SESSION['username'] ?? 'User') ?>
                    </span>
                    <span class="font-body text-body-sm text-light-outline dark:text-dark-outline truncate">
                        <?= htmlspecialchars($_SESSION['role'] ?? 'user') ?>
                    </span>
                </div>
            </div>
            <span class="material-symbols-outlined text-title-md text-light-outline dark:text-dark-outline group-hover:text-light-error dark:group-hover:text-dark-error transition-colors" aria-hidden="true">logout</span>
        </a>

        <a href="<?= BASE_URL ?>/modules/changelog/" class="text-center font-mono text-body-sm text-light-outline dark:text-dark-outline hover:text-light-primary dark:hover:text-dark-primary transition-colors">
            <?= isset($pdo) ? getAppVersion($pdo) : 'v1.16.0' ?>
        </a>
    </div>
</aside>
