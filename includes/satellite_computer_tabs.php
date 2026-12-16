<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(403); exit('Forbidden'); }
/**
 * Top Satellite Switcher Tabs for Computer Inventory
 * Displays a unified top tab bar showing real-time count badges across:
 * - Hospital (Main)
 * - JASMC - Sto. Tomas
 * - JASMC - Victoria Tarlac
 * - DOH-JBL-CMC
 * - Outsourced (JBL-OS-)
 *
 * Expected variable from caller:
 *   $active_comp_tab - 'main', 'jasmc_st', 'jasmc_vt', 'doh_jbl_cmc', 'outsourced' (default 'main')
 */

if (!isset($active_comp_tab)) {
    $active_comp_tab = 'main';
}

// Fetch real-time counts from each computer inventory table
$comp_tab_counts = [
    'main'        => 0,
    'jasmc_st'    => 0,
    'jasmc_vt'    => 0,
    'doh_jbl_cmc' => 0,
    'outsourced'  => 0,
];

try {
    $comp_tab_counts['main']        = (int)$pdo->query("SELECT COUNT(*) FROM computers")->fetchColumn();
    $comp_tab_counts['jasmc_st']    = (int)$pdo->query("SELECT COUNT(*) FROM computers_jasmc_st")->fetchColumn();
    $comp_tab_counts['jasmc_vt']    = (int)$pdo->query("SELECT COUNT(*) FROM computers_jasmc_vt")->fetchColumn();
    $comp_tab_counts['doh_jbl_cmc'] = (int)$pdo->query("SELECT COUNT(*) FROM computers_doh_jbl_cmc")->fetchColumn();
    $comp_tab_counts['outsourced']  = (int)$pdo->query("SELECT COUNT(*) FROM computers WHERE control_number LIKE 'JBL-OS-%'")->fetchColumn();
} catch (Exception $e) {
    // Graceful fallback if any query fails
}
?>

<!-- Top Satellite Switcher Tabs -->
<div data-hsnm-refresh="comp-tabs" class="no-print shrink-0 flex items-center gap-gutter-xs border-b border-light-outline-variant dark:border-dark-outline-variant pb-2 overflow-x-auto overflow-y-hidden whitespace-nowrap custom-scrollbar w-full mb-3">
    <a href="<?= BASE_URL ?>/modules/computers/" 
       class="shrink-0 px-3 py-1.5 font-label text-label-md rounded transition-colors flex items-center gap-1.5 border <?= $active_comp_tab === 'main' ? 'bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-primary dark:border-dark-primary text-light-primary dark:text-dark-primary font-semibold' : 'border-transparent text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>">
        <span class="material-symbols-outlined text-[15px]">apartment</span>
        <span>Hospital (Main)</span>
        <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-mono tabular-nums <?= $active_comp_tab === 'main' ? 'bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container' : 'bg-light-surface-container-highest dark:bg-dark-surface-container-highest text-light-on-surface-variant dark:text-dark-on-surface-variant' ?>">
            <?= number_format($comp_tab_counts['main']) ?>
        </span>
    </a>
    <a href="<?= BASE_URL ?>/modules/jasmc_st/" 
       class="shrink-0 px-3 py-1.5 font-label text-label-md rounded transition-colors flex items-center gap-1.5 border <?= $active_comp_tab === 'jasmc_st' ? 'bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-primary dark:border-dark-primary text-light-primary dark:text-dark-primary font-semibold' : 'border-transparent text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>">
        <span class="material-symbols-outlined text-[15px]">location_on</span>
        <span>JASMC &mdash; Sto. Tomas</span>
        <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-mono tabular-nums <?= $active_comp_tab === 'jasmc_st' ? 'bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container' : 'bg-light-surface-container-highest dark:bg-dark-surface-container-highest text-light-on-surface-variant dark:text-dark-on-surface-variant' ?>">
            <?= number_format($comp_tab_counts['jasmc_st']) ?>
        </span>
    </a>
    <a href="<?= BASE_URL ?>/modules/jasmc_vt/" 
       class="shrink-0 px-3 py-1.5 font-label text-label-md rounded transition-colors flex items-center gap-1.5 border <?= $active_comp_tab === 'jasmc_vt' ? 'bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-primary dark:border-dark-primary text-light-primary dark:text-dark-primary font-semibold' : 'border-transparent text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>">
        <span class="material-symbols-outlined text-[15px]">location_on</span>
        <span>JASMC &mdash; Victoria Tarlac</span>
        <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-mono tabular-nums <?= $active_comp_tab === 'jasmc_vt' ? 'bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container' : 'bg-light-surface-container-highest dark:bg-dark-surface-container-highest text-light-on-surface-variant dark:text-dark-on-surface-variant' ?>">
            <?= number_format($comp_tab_counts['jasmc_vt']) ?>
        </span>
    </a>
    <a href="<?= BASE_URL ?>/modules/doh_jbl_cmc/" 
       class="shrink-0 px-3 py-1.5 font-label text-label-md rounded transition-colors flex items-center gap-1.5 border <?= $active_comp_tab === 'doh_jbl_cmc' ? 'bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-primary dark:border-dark-primary text-light-primary dark:text-dark-primary font-semibold' : 'border-transparent text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>">
        <span class="material-symbols-outlined text-[15px]">location_on</span>
        <span>DOH-JBL-CMC</span>
        <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-mono tabular-nums <?= $active_comp_tab === 'doh_jbl_cmc' ? 'bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container' : 'bg-light-surface-container-highest dark:bg-dark-surface-container-highest text-light-on-surface-variant dark:text-dark-on-surface-variant' ?>">
            <?= number_format($comp_tab_counts['doh_jbl_cmc']) ?>
        </span>
    </a>
    <a href="<?= BASE_URL ?>/modules/outsourced/" 
       class="shrink-0 px-3 py-1.5 font-label text-label-md rounded transition-colors flex items-center gap-1.5 border <?= $active_comp_tab === 'outsourced' ? 'border-violet-500 text-violet-400 bg-violet-500/10 font-semibold' : 'border-transparent text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>"
       title="Outsourced / Donated Computers (JBL-OS-)">
        <span class="material-symbols-outlined text-[15px]">handshake</span>
        <span>Outsourced</span>
        <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-mono tabular-nums <?= $active_comp_tab === 'outsourced' ? 'bg-violet-500 text-white' : 'bg-light-surface-container-highest dark:bg-dark-surface-container-highest text-light-on-surface-variant dark:text-dark-on-surface-variant' ?>">
            <?= number_format($comp_tab_counts['outsourced']) ?>
        </span>
    </a>
</div>
