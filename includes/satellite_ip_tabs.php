<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(403); exit('Forbidden'); }
/**
 * Top Satellite Switcher Tabs for IP Address Inventory
 * Displays a unified top tab bar showing real-time count badges across:
 * - Hospital (Main 2,032) — includes ALL records including JBL-OS-
 * - JASMC - Sto. Tomas
 * - JASMC - Victoria Tarlac
 * - DOH-JBL-CMC
 * - Outsourced (JBL-OS-)
 *
 * Expected variable from caller:
 *   $active_ip_tab - 'main', 'jasmc_st', 'jasmc_vt', 'doh_jbl_cmc', 'outsourced' (default 'main')
 */

if (!isset($active_ip_tab)) {
    $active_ip_tab = 'main';
}

$sat_ip_counts = [
    'main'        => 0,
    'jasmc_st'    => 0,
    'jasmc_vt'    => 0,
    'doh_jbl_cmc' => 0,
    'outsourced'  => 0,
    'dhcp'        => 0,
];

try {
    $sat_ip_counts['main']        = (int)$pdo->query("SELECT COUNT(*) FROM ips")->fetchColumn();
    $sat_ip_counts['jasmc_st']    = (int)$pdo->query("SELECT COUNT(*) FROM ips_jasmc_st")->fetchColumn();
    $sat_ip_counts['jasmc_vt']    = (int)$pdo->query("SELECT COUNT(*) FROM ips_jasmc_vt")->fetchColumn();
    $sat_ip_counts['doh_jbl_cmc'] = (int)$pdo->query("SELECT COUNT(*) FROM ips_doh_jbl_cmc")->fetchColumn();
    $sat_ip_counts['outsourced']  = (int)$pdo->query("SELECT COUNT(*) FROM ips WHERE control_number LIKE 'JBL-OS-%'")->fetchColumn();
    $sat_ip_counts['dhcp']        = (int)$pdo->query("SELECT COUNT(*) FROM computers WHERE deleted_at IS NULL AND ip_address ILIKE '%DHCP%'")->fetchColumn();
} catch (Exception $e) {
    // Graceful fallback
}
?>

<!-- Top Satellite Switcher Tabs -->
<div data-hsnm-refresh="ip-tabs" class="no-print shrink-0 flex items-center gap-gutter-xs border-b border-light-outline-variant dark:border-dark-outline-variant pb-2 overflow-x-auto overflow-y-hidden whitespace-nowrap custom-scrollbar w-full mb-4">
    <a href="<?= BASE_URL ?>/modules/ips/" 
       class="shrink-0 px-3 py-1.5 font-label text-label-md rounded transition-colors flex items-center gap-1.5 border <?= $active_ip_tab === 'main' ? 'bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-primary dark:border-dark-primary text-light-primary dark:text-dark-primary font-semibold' : 'border-transparent text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>">
        <span class="material-symbols-outlined text-[15px]">apartment</span>
        <span>Hospital (Main)</span>
        <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-mono tabular-nums <?= $active_ip_tab === 'main' ? 'bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container' : 'bg-light-surface-container-highest dark:bg-dark-surface-container-highest text-light-on-surface-variant dark:text-dark-on-surface-variant' ?>">
            <?= number_format($sat_ip_counts['main']) ?>
        </span>
    </a>
    <a href="<?= BASE_URL ?>/modules/ips_jasmc_st/" 
       class="shrink-0 px-3 py-1.5 font-label text-label-md rounded transition-colors flex items-center gap-1.5 border <?= $active_ip_tab === 'jasmc_st' ? 'bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-primary dark:border-dark-primary text-light-primary dark:text-dark-primary font-semibold' : 'border-transparent text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>">
        <span class="material-symbols-outlined text-[15px]">location_on</span>
        <span>JASMC &mdash; Sto. Tomas</span>
        <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-mono tabular-nums <?= $active_ip_tab === 'jasmc_st' ? 'bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container' : 'bg-light-surface-container-highest dark:bg-dark-surface-container-highest text-light-on-surface-variant dark:text-dark-on-surface-variant' ?>">
            <?= number_format($sat_ip_counts['jasmc_st']) ?>
        </span>
    </a>
    <a href="<?= BASE_URL ?>/modules/ips_jasmc_vt/" 
       class="shrink-0 px-3 py-1.5 font-label text-label-md rounded transition-colors flex items-center gap-1.5 border <?= $active_ip_tab === 'jasmc_vt' ? 'bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-primary dark:border-dark-primary text-light-primary dark:text-dark-primary font-semibold' : 'border-transparent text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>">
        <span class="material-symbols-outlined text-[15px]">location_on</span>
        <span>JASMC &mdash; Victoria Tarlac</span>
        <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-mono tabular-nums <?= $active_ip_tab === 'jasmc_vt' ? 'bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container' : 'bg-light-surface-container-highest dark:bg-dark-surface-container-highest text-light-on-surface-variant dark:text-dark-on-surface-variant' ?>">
            <?= number_format($sat_ip_counts['jasmc_vt']) ?>
        </span>
    </a>
    <a href="<?= BASE_URL ?>/modules/ips_doh_jbl_cmc/" 
       class="shrink-0 px-3 py-1.5 font-label text-label-md rounded transition-colors flex items-center gap-1.5 border <?= $active_ip_tab === 'doh_jbl_cmc' ? 'bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-primary dark:border-dark-primary text-light-primary dark:text-dark-primary font-semibold' : 'border-transparent text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>">
        <span class="material-symbols-outlined text-[15px]">location_on</span>
        <span>DOH-JBL-CMC</span>
        <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-mono tabular-nums <?= $active_ip_tab === 'doh_jbl_cmc' ? 'bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container' : 'bg-light-surface-container-highest dark:bg-dark-surface-container-highest text-light-on-surface-variant dark:text-dark-on-surface-variant' ?>">
            <?= number_format($sat_ip_counts['doh_jbl_cmc']) ?>
        </span>
    </a>
    <a href="<?= BASE_URL ?>/modules/ips_outsourced/"
       class="shrink-0 px-3 py-1.5 font-label text-label-md rounded transition-colors flex items-center gap-1.5 border <?= $active_ip_tab === 'outsourced' ? 'border-violet-500 text-violet-400 bg-violet-500/10 font-semibold' : 'border-transparent text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>"
       title="Outsourced / Donated IPs (JBL-OS-)">
        <span class="material-symbols-outlined text-[15px]">handshake</span>
        <span>Outsourced</span>
        <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-mono tabular-nums <?= $active_ip_tab === 'outsourced' ? 'bg-violet-500 text-white' : 'bg-light-surface-container-highest dark:bg-dark-surface-container-highest text-light-on-surface-variant dark:text-dark-on-surface-variant' ?>">
            <?= number_format($sat_ip_counts['outsourced']) ?>
        </span>
    </a>
    <a href="<?= BASE_URL ?>/modules/ips_dhcp/"
       class="shrink-0 px-3 py-1.5 font-label text-label-md rounded transition-colors flex items-center gap-1.5 border <?= $active_ip_tab === 'dhcp' ? 'border-sky-500 text-sky-400 bg-sky-500/10 font-semibold' : 'border-transparent text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>"
       title="Workstations set to DHCP in Computer Inventory">
        <span class="material-symbols-outlined text-[15px]">dynamic_form</span>
        <span>DHCP (Computers)</span>
        <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-mono tabular-nums <?= $active_ip_tab === 'dhcp' ? 'bg-sky-500 text-white' : 'bg-light-surface-container-highest dark:bg-dark-surface-container-highest text-light-on-surface-variant dark:text-dark-on-surface-variant' ?>">
            <?= number_format($sat_ip_counts['dhcp']) ?>
        </span>
    </a>
</div>
