<?php
require_once 'config.php';
requireLogin();

// Fetch Token Stats
$stats = [
    'routers' => ['total' => 0, 'online' => 0, 'offline' => 0],
    'switches' => ['total' => 0, 'active' => 0, 'inactive' => 0],
    'ips' => ['total' => 0, 'active' => 0, 'available' => 0],
    'computers' => ['total' => 0, 'working' => 0, 'transferred' => 0, 'condemned' => 0],
    'jasmc_st' => ['total' => 0],
    'jasmc_vt' => ['total' => 0],
    'doh_jbl_cmc' => ['total' => 0],
    'assets' => ['total' => 0, 'active' => 0, 'maintenance' => 0, 'retired' => 0, 'total_cost' => 0],
    'maintenance' => ['total' => 0, 'completed' => 0, 'alerts' => 0, 'avg_score' => 0],
    'ics' => ['total' => 0],
    'office' => ['total' => 0],
    'reconciliation' => ['total' => 0],
    'pabx' => ['total' => 0],
    'printers' => ['total' => 0],
    'queueing_tv' => ['total' => 0]
];

$dbConnectionError = defined('DB_ERROR') ? DB_ERROR : null;

// Safe counting helper that catches missing tables/columns without aborting other stats
$safeCount = function($sql, $default = 0) use ($pdo) {
    if (!$pdo) return $default;
    try {
        $val = $pdo->query($sql)->fetchColumn();
        return $val !== false ? (int)$val : $default;
    } catch (Exception $e) {
        return $default;
    }
};

$safeSum = function($sql, $default = 0.0) use ($pdo) {
    if (!$pdo) return $default;
    try {
        $val = $pdo->query($sql)->fetchColumn();
        return $val !== false ? (float)$val : $default;
    } catch (Exception $e) {
        return $default;
    }
};

// Routers
$stats['routers']['total']   = $safeCount("SELECT COUNT(*) FROM routers");
$stats['routers']['online']  = $safeCount("SELECT COUNT(*) FROM routers WHERE status = 'Online'");
$stats['routers']['offline'] = $safeCount("SELECT COUNT(*) FROM routers WHERE status = 'Offline'");

// Switches
$stats['switches']['total']    = $safeCount("SELECT COUNT(*) FROM switches");
$stats['switches']['active']   = $safeCount("SELECT COUNT(*) FROM switches WHERE status = 'Active'");
$stats['switches']['inactive'] = $safeCount("SELECT COUNT(*) FROM switches WHERE status = 'Inactive'");

// IPs
$stats['ips']['total']     = $safeCount("SELECT COUNT(*) FROM ips");
$stats['ips']['active']    = $safeCount("SELECT COUNT(*) FROM ips WHERE status = 'active'");
$stats['ips']['available'] = max(0, $stats['ips']['total'] - $stats['ips']['active']);

// Computers & Status Breakdown
$stats['computers']['total']       = $safeCount("SELECT COUNT(*) FROM computers");
$stats['computers']['working']     = $safeCount("SELECT COUNT(*) FROM computers WHERE status = 'Working'");
$stats['computers']['transferred'] = $safeCount("SELECT COUNT(*) FROM computers WHERE status = 'Transferred'");
$stats['computers']['condemned']   = $safeCount("SELECT COUNT(*) FROM computers WHERE status = 'Condemned'");

// Satellite Branches
$stats['jasmc_st']['total']    = $safeCount("SELECT COUNT(*) FROM computers_jasmc_st");
$stats['jasmc_vt']['total']    = $safeCount("SELECT COUNT(*) FROM computers_jasmc_vt");
$stats['doh_jbl_cmc']['total'] = $safeCount("SELECT COUNT(*) FROM computers_doh_jbl_cmc");

// Asset Inventory
$stats['assets']['total']       = $safeCount("SELECT COUNT(*) FROM assets");
$stats['assets']['active']      = $safeCount("SELECT COUNT(*) FROM assets WHERE status = 'Active'");
$stats['assets']['maintenance'] = $safeCount("SELECT COUNT(*) FROM assets WHERE status = 'Maintenance'");
$stats['assets']['retired']     = $safeCount("SELECT COUNT(*) FROM assets WHERE status = 'Retired'");
$stats['assets']['total_cost']  = $safeSum("SELECT COALESCE(SUM(cost), 0) FROM assets");

// Preventive Maintenance
$stats['maintenance']['total']       = $safeCount("SELECT COUNT(*) FROM maintenance");
$stats['maintenance']['completed']   = $safeCount("SELECT COUNT(*) FROM maintenance WHERE status = 'Completed'");
$stats['maintenance']['alerts']      = $safeCount("SELECT COUNT(*) FROM maintenance WHERE status = 'Needs Action' OR status = 'Critical Failure'");
$stats['maintenance']['avg_score']   = $safeCount("SELECT COALESCE(ROUND(AVG(performance_score)), 0) FROM maintenance");

// ICS, Office, PABX, Printers, TVs
$stats['ics']['total']         = $safeCount("SELECT COUNT(*) FROM ics_inventory");
$stats['office']['total']      = $safeCount("SELECT COUNT(*) FROM office_licenses");
$stats['pabx']['total']        = $safeCount("SELECT COUNT(*) FROM pabx_directory");
$stats['printers']['total']    = $safeCount("SELECT COUNT(*) FROM printers");
$stats['queueing_tv']['total'] = $safeCount("SELECT COUNT(*) FROM queueing_tvs");

// Reconciliation (Mismatches + Conflicts)
// Only count real mismatches: BOTH sides must have a non-empty value that actually differs.
// Excludes the ~1,025 false positives where one side simply has no IP/MAC recorded yet.
$mismatch_count = $safeCount("SELECT COUNT(*) FROM computers c
    INNER JOIN ips i ON c.control_number = i.control_number
    WHERE c.control_number != '' AND c.control_number IS NOT NULL
    AND (
        (c.ip_address IS NOT NULL AND TRIM(c.ip_address) != ''
         AND i.ip_address IS NOT NULL AND TRIM(i.ip_address) != ''
         AND TRIM(c.ip_address) != TRIM(i.ip_address)
         AND c.ip_address NOT ILIKE '%DHCP%' AND i.ip_address NOT ILIKE '%DHCP%')
        OR
        (c.mac_address IS NOT NULL AND TRIM(c.mac_address) != ''
         AND i.mac_address IS NOT NULL AND TRIM(i.mac_address) != ''
         AND REPLACE(TRIM(UPPER(c.mac_address)),':','-') != REPLACE(TRIM(UPPER(i.mac_address)),':','-'))
    )");
$conflict_count = $safeCount("SELECT COUNT(*) FROM computers c
    INNER JOIN ips i ON (i.ip_address = c.ip_address OR i.mac_address = c.mac_address)
    WHERE i.control_number != c.control_number
      AND c.control_number != '' AND c.control_number IS NOT NULL
      AND i.control_number != '' AND i.control_number IS NOT NULL
      AND (
        (i.ip_address = c.ip_address AND i.ip_address != '' AND i.ip_address IS NOT NULL
         AND c.ip_address NOT ILIKE '%DHCP%' AND i.ip_address NOT ILIKE '%DHCP%')
        OR
        (i.mac_address = c.mac_address AND i.mac_address != '' AND i.mac_address IS NOT NULL)
      )");
$stats['reconciliation']['total'] = $mismatch_count + $conflict_count;

// Compute aggregate overview numbers
$total_hardware_endpoints = $stats['computers']['total'] + $stats['jasmc_st']['total'] + $stats['jasmc_vt']['total'] + $stats['doh_jbl_cmc']['total'] + $stats['routers']['total'] + $stats['switches']['total'] + $stats['printers']['total'] + $stats['queueing_tv']['total'];
$total_satellite_units = $stats['jasmc_st']['total'] + $stats['jasmc_vt']['total'] + $stats['doh_jbl_cmc']['total'];
$ip_utilization = $stats['ips']['total'] > 0 ? round(($stats['ips']['active'] / $stats['ips']['total']) * 100, 1) : 0;

// Fetch Recent Logs
$logs = [];
// $hasTable: PostgreSQL-compatible helper to check if a table exists in the public schema
$hasTable = function(string $table) use ($pdo): bool {
    try {
        $s = $pdo->prepare("SELECT 1 FROM pg_tables WHERE schemaname='public' AND tablename=?");
        $s->execute([$table]);
        return (bool)$s->fetchColumn();
    } catch (Exception $e) {
        return false;
    }
};
try {
    if ($pdo && $hasTable('audit_logs')) {
        $stmt = $pdo->query("SELECT al.*, u.username FROM audit_logs al LEFT JOIN users u ON al.user_id = u.id ORDER BY al.created_at DESC LIMIT 6");
        $logs = $stmt->fetchAll();
    }
} catch (Exception $e) {
    //
}

$page_title = "Dashboard";
require_once 'includes/header.php';
require_once 'includes/sidebar.php';
?>

<?php
$main_facility_devices = max(0, $total_hardware_endpoints - $total_satellite_units);
$router_online_pct = $stats['routers']['total'] > 0 ? round(($stats['routers']['online'] / $stats['routers']['total']) * 100, 1) : 0;
$switch_active_pct = $stats['switches']['total'] > 0 ? round(($stats['switches']['active'] / $stats['switches']['total']) * 100, 1) : 0;
$has_offline_routers = $stats['routers']['offline'] > 0;
$has_sync_issues = $stats['reconciliation']['total'] > 0;
?>

<main data-hsnm-workspace class="flex-1 min-w-0 overflow-y-auto custom-scrollbar bg-light-background dark:bg-dark-background">
<div class="w-full max-w-[1680px] mx-auto px-gutter-md lg:px-page-margin py-gutter-lg flex flex-col gap-gutter-lg">

    <!-- Dashboard Header & Action Strip -->
    <header class="flex flex-col gap-gutter-md">
        <div class="flex flex-col gap-1">
            <div class="flex items-center gap-gutter-sm flex-wrap">
                <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm uppercase tracking-wider text-light-primary dark:text-dark-primary">System Operations</span>
                <h1 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">Dashboard Overview</h1>
                <span class="ml-auto font-mono text-body-sm text-light-outline dark:text-dark-outline hidden sm:inline"><?= htmlspecialchars($pdo ? getAppVersion($pdo) : 'v1.16.0') ?></span>
            </div>
            <p class="font-body text-body-md text-light-outline dark:text-dark-outline">Unified infrastructure health, active alerts, and satellite hospital status.</p>
        </div>

        <div class="flex flex-wrap items-center gap-gutter-sm">
            <div class="inline-flex items-center gap-2 px-3 py-2 rounded bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface">
                <span class="material-symbols-outlined text-[16px] <?= empty($dbConnectionError) ? 'text-light-primary dark:text-dark-primary' : 'text-amber-500' ?>"><?= empty($dbConnectionError) ? 'check_circle' : 'warning' ?></span>
                <span><?= empty($dbConnectionError) ? 'System Operational' : 'Database Alert' ?></span>
            </div>
            <a href="<?= BASE_URL ?>/modules/routers/?open=addRouterPanel"
                class="inline-flex items-center gap-1.5 px-4 py-2 rounded bg-light-primary-container hover:brightness-105 text-light-on-primary-container font-label text-label-lg transition-all">
                <span class="material-symbols-outlined text-[18px]">add</span>
                <span>Add Router</span>
            </a>
            <a href="<?= BASE_URL ?>/modules/reconciliation/"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded bg-light-surface-container-low dark:bg-dark-surface-container-low hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface transition-colors">
                <span class="material-symbols-outlined text-[16px]">sync</span>
                <span>Sync Check</span>
            </a>
            <a href="<?= BASE_URL ?>/modules/computers/?open=addComputerPanel"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded bg-light-surface-container-low dark:bg-dark-surface-container-low hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface transition-colors">
                <span class="material-symbols-outlined text-[16px]">computer</span>
                <span>Add Computer</span>
            </a>
        </div>
    </header>

    <?php if (!empty($dbConnectionError)): ?>
    <div class="p-gutter-md rounded bg-amber-500/10 border border-amber-500/30 text-amber-700 dark:text-amber-300 flex items-center gap-3">
        <span class="material-symbols-outlined text-amber-500 text-2xl shrink-0">warning</span>
        <div class="font-body text-body-md">
            <strong>Database Connection Alert:</strong> Unable to reach the primary database service. Please check server logs and verify the <code>DATABASE_URL</code> configuration.
        </div>
    </div>
    <?php endif; ?>

    <!-- Top Metric & Alert Strip -->
    <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-gutter-md">
        <!-- Tracked Devices -->
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col justify-between gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Tracked Devices</span>
                <span class="material-symbols-outlined text-[18px] text-light-primary dark:text-dark-primary">devices</span>
            </div>
            <div class="font-headline text-[28px] leading-tight font-bold tabular-nums text-light-on-surface dark:text-dark-on-surface">
                <?= number_format($total_hardware_endpoints) ?>
            </div>
            <div class="font-body text-body-sm text-light-outline dark:text-dark-outline">
                <?= number_format($main_facility_devices) ?> main facility &middot; <?= number_format($total_satellite_units) ?> satellite
            </div>
        </div>

        <!-- IP Allocation -->
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col justify-between gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">IP Allocation</span>
                <span class="material-symbols-outlined text-[18px] text-light-primary dark:text-dark-primary">dns</span>
            </div>
            <div class="flex items-baseline justify-between gap-2">
                <span class="font-headline text-[28px] leading-tight font-bold tabular-nums text-light-primary dark:text-dark-primary">
                    <?= $ip_utilization ?>%
                </span>
                <span class="font-mono text-body-sm tabular-nums text-light-outline dark:text-dark-outline">
                    <?= number_format($stats['ips']['active']) ?> / <?= number_format($stats['ips']['total']) ?>
                </span>
            </div>
            <div class="h-1.5 w-full rounded-full bg-light-surface-container-highest dark:bg-dark-surface-container-highest overflow-hidden">
                <div class="h-full rounded-full bg-light-primary-container" style="width: <?= min(100, max(0, $ip_utilization)) ?>%"></div>
            </div>
        </div>

        <!-- Offline Routers -->
        <div class="rounded-md p-gutter-md flex flex-col justify-between gap-gutter-sm border <?= $has_offline_routers ? 'bg-light-error-container/15 dark:bg-dark-error-container/15 border-light-error/50 dark:border-dark-error/40' : 'bg-light-surface-container-low dark:bg-dark-surface-container-low border-light-outline-variant dark:border-dark-outline-variant' ?>">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Offline Routers</span>
                <span class="material-symbols-outlined text-[18px] <?= $has_offline_routers ? 'text-light-error dark:text-dark-error' : 'text-light-primary dark:text-dark-primary' ?>">
                    <?= $has_offline_routers ? 'wifi_off' : 'wifi' ?>
                </span>
            </div>
            <div class="flex items-baseline justify-between gap-2">
                <span class="font-headline text-[28px] leading-tight font-bold tabular-nums <?= $has_offline_routers ? 'text-light-error dark:text-dark-error' : 'text-light-primary dark:text-dark-primary' ?>">
                    <?= number_format($stats['routers']['offline']) ?>
                </span>
                <span class="font-body text-body-sm tabular-nums text-light-outline dark:text-dark-outline">
                    of <?= number_format($stats['routers']['total']) ?> APs
                </span>
            </div>
            <a href="<?= BASE_URL ?>/modules/routers/<?= $has_offline_routers ? '?status=Offline' : '' ?>"
                class="inline-flex items-center gap-1 font-label text-label-sm text-light-primary dark:text-dark-primary hover:underline w-fit">
                <span><?= $has_offline_routers ? 'Review offline units' : 'All routers healthy' ?></span>
                <span class="material-symbols-outlined text-[14px]">arrow_forward</span>
            </a>
        </div>

        <!-- Sync Discrepancies -->
        <div class="rounded-md p-gutter-md flex flex-col justify-between gap-gutter-sm border <?= $has_sync_issues ? 'bg-light-error-container/15 dark:bg-dark-error-container/15 border-light-error/50 dark:border-dark-error/40' : 'bg-light-surface-container-low dark:bg-dark-surface-container-low border-light-outline-variant dark:border-dark-outline-variant' ?>">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Sync Discrepancies</span>
                <span class="material-symbols-outlined text-[18px] <?= $has_sync_issues ? 'text-light-error dark:text-dark-error' : 'text-light-primary dark:text-dark-primary' ?>">
                    <?= $has_sync_issues ? 'warning' : 'verified' ?>
                </span>
            </div>
            <div class="flex items-baseline justify-between gap-2">
                <span class="font-headline text-[28px] leading-tight font-bold tabular-nums <?= $has_sync_issues ? 'text-light-error dark:text-dark-error' : 'text-light-primary dark:text-dark-primary' ?>">
                    <?= number_format($stats['reconciliation']['total']) ?>
                </span>
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">
                    <?= $has_sync_issues ? 'IP/MAC conflicts' : 'All synced' ?>
                </span>
            </div>
            <a href="<?= BASE_URL ?>/modules/reconciliation/"
                class="inline-flex items-center gap-1 font-label text-label-sm text-light-primary dark:text-dark-primary hover:underline w-fit">
                <span>Compare &amp; Sync</span>
                <span class="material-symbols-outlined text-[14px]">arrow_forward</span>
            </a>
        </div>
    </section>

    <!-- Main 2-Column Operations Grid -->
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-gutter-lg items-start">

        <!-- Left Column: Network, Endpoints, Peripherals -->
        <div class="xl:col-span-8 flex flex-col gap-gutter-lg">

            <!-- Network Infrastructure -->
            <section class="flex flex-col gap-gutter-sm">
                <div class="flex items-baseline justify-between gap-2">
                    <h2 class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Network Infrastructure</h2>
                    <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Core switching &amp; wireless gateways</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-gutter-md">
                    <!-- Routers -->
                    <a href="<?= BASE_URL ?>/modules/routers/"
                        class="group rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant hover:border-light-primary dark:hover:border-dark-primary p-gutter-md flex flex-col gap-gutter-sm transition-colors">
                        <div class="flex items-center justify-between">
                            <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Routers</span>
                            <span class="material-symbols-outlined text-[18px] text-light-primary dark:text-dark-primary">router</span>
                        </div>
                        <div class="flex items-baseline justify-between gap-2">
                            <span class="font-headline text-headline-md font-bold tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($stats['routers']['total']) ?></span>
                            <span class="font-label text-label-sm tabular-nums text-light-primary dark:text-dark-primary"><?= number_format($stats['routers']['online']) ?> online</span>
                        </div>
                        <div class="h-1.5 w-full rounded-full bg-light-surface-container-highest dark:bg-dark-surface-container-highest overflow-hidden">
                            <div class="h-full rounded-full bg-light-primary-container" style="width: <?= min(100, max(0, $router_online_pct)) ?>%"></div>
                        </div>
                    </a>

                    <!-- Switches -->
                    <a href="<?= BASE_URL ?>/modules/switches/"
                        class="group rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant hover:border-light-primary dark:hover:border-dark-primary p-gutter-md flex flex-col gap-gutter-sm transition-colors">
                        <div class="flex items-center justify-between">
                            <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Switches</span>
                            <span class="material-symbols-outlined text-[18px] text-light-primary dark:text-dark-primary">switch</span>
                        </div>
                        <div class="flex items-baseline justify-between gap-2">
                            <span class="font-headline text-headline-md font-bold tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($stats['switches']['total']) ?></span>
                            <span class="font-label text-label-sm tabular-nums text-light-primary dark:text-dark-primary"><?= number_format($stats['switches']['active']) ?> active</span>
                        </div>
                        <div class="h-1.5 w-full rounded-full bg-light-surface-container-highest dark:bg-dark-surface-container-highest overflow-hidden">
                            <div class="h-full rounded-full bg-light-primary-container" style="width: <?= min(100, max(0, $switch_active_pct)) ?>%"></div>
                        </div>
                    </a>

                    <!-- IP & DHCP Pools -->
                    <a href="<?= BASE_URL ?>/modules/ips/"
                        class="group rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant hover:border-light-primary dark:hover:border-dark-primary p-gutter-md flex flex-col gap-gutter-sm transition-colors">
                        <div class="flex items-center justify-between">
                            <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">IP &amp; DHCP Pools</span>
                            <span class="material-symbols-outlined text-[18px] text-light-primary dark:text-dark-primary">dns</span>
                        </div>
                        <div class="flex items-baseline justify-between gap-2">
                            <span class="font-headline text-headline-md font-bold tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($stats['ips']['total']) ?></span>
                            <span class="font-body text-body-sm tabular-nums text-light-outline dark:text-dark-outline"><?= number_format($stats['ips']['available']) ?> free</span>
                        </div>
                        <div class="h-1.5 w-full rounded-full bg-light-surface-container-highest dark:bg-dark-surface-container-highest overflow-hidden">
                            <div class="h-full rounded-full bg-light-primary-container" style="width: <?= min(100, max(0, $ip_utilization)) ?>%"></div>
                        </div>
                    </a>
                </div>
            </section>

            <!-- Endpoints & Lifecycle -->
            <section class="flex flex-col gap-gutter-sm">
                <div class="flex items-baseline justify-between gap-2">
                    <h2 class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Endpoints &amp; Lifecycle</h2>
                    <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Workstations, inventory &amp; compliance</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-gutter-md">
                    <!-- Computers -->
                    <a href="<?= BASE_URL ?>/modules/computers/"
                        class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant hover:border-light-primary dark:hover:border-dark-primary p-gutter-md flex items-center justify-between gap-gutter-md transition-colors">
                        <div class="min-w-0 flex flex-col gap-1">
                            <span class="font-title text-title-sm text-light-on-surface dark:text-dark-on-surface">Computers</span>
                            <span class="font-body text-body-sm text-light-primary dark:text-dark-primary truncate">
                                <?= number_format($stats['computers']['working']) ?> Working &middot; <?= number_format($stats['computers']['condemned']) ?> Condemned
                            </span>
                        </div>
                        <span class="font-headline text-headline-md font-bold tabular-nums text-light-on-surface dark:text-dark-on-surface shrink-0">
                            <?= number_format($stats['computers']['total']) ?>
                        </span>
                    </a>

                    <!-- Asset Inventory -->
                    <a href="<?= BASE_URL ?>/modules/assets/"
                        class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant hover:border-light-primary dark:hover:border-dark-primary p-gutter-md flex items-center justify-between gap-gutter-md transition-colors">
                        <div class="min-w-0 flex flex-col gap-1">
                            <span class="font-title text-title-sm text-light-on-surface dark:text-dark-on-surface">Asset Inventory</span>
                            <span class="font-body text-body-sm text-light-primary dark:text-dark-primary truncate">
                                <?= number_format($stats['assets']['active']) ?> Active &middot; Registry
                            </span>
                        </div>
                        <span class="font-headline text-headline-md font-bold tabular-nums text-light-on-surface dark:text-dark-on-surface shrink-0">
                            <?= number_format($stats['assets']['total']) ?>
                        </span>
                    </a>

                    <!-- Maintenance (PM) -->
                    <a href="<?= BASE_URL ?>/modules/maintenance/"
                        class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant hover:border-light-primary dark:hover:border-dark-primary p-gutter-md flex items-center justify-between gap-gutter-md transition-colors">
                        <div class="min-w-0 flex flex-col gap-1">
                            <span class="font-title text-title-sm text-light-on-surface dark:text-dark-on-surface">Maintenance (PM)</span>
                            <span class="font-body text-body-sm <?= $stats['maintenance']['alerts'] > 0 ? 'text-amber-500' : 'text-light-primary dark:text-dark-primary' ?> truncate">
                                Health <?= $stats['maintenance']['avg_score'] > 0 ? $stats['maintenance']['avg_score'] . '%' : '100%' ?> &middot; <?= number_format($stats['maintenance']['alerts']) ?> Action Req.
                            </span>
                        </div>
                        <span class="font-headline text-headline-md font-bold tabular-nums text-light-on-surface dark:text-dark-on-surface shrink-0">
                            <?= number_format($stats['maintenance']['total']) ?>
                        </span>
                    </a>

                    <!-- Office Licenses -->
                    <a href="<?= BASE_URL ?>/modules/office/"
                        class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant hover:border-light-primary dark:hover:border-dark-primary p-gutter-md flex items-center justify-between gap-gutter-md transition-colors">
                        <div class="min-w-0 flex flex-col gap-1">
                            <span class="font-title text-title-sm text-light-on-surface dark:text-dark-on-surface">Office Licenses</span>
                            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline truncate">
                                Volume &amp; retail keys
                            </span>
                        </div>
                        <span class="font-headline text-headline-md font-bold tabular-nums text-light-on-surface dark:text-dark-on-surface shrink-0">
                            <?= number_format($stats['office']['total']) ?>
                        </span>
                    </a>
                </div>
            </section>

            <!-- Facility Peripherals -->
            <section class="flex flex-col gap-gutter-sm">
                <div class="flex items-baseline justify-between gap-2">
                    <h2 class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Facility Peripherals</h2>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-gutter-md">
                    <a href="<?= BASE_URL ?>/modules/printers/"
                        class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant hover:border-light-primary dark:hover:border-dark-primary p-gutter-md flex flex-col gap-1 transition-colors">
                        <span class="font-label text-label-sm text-light-outline dark:text-dark-outline">Printers</span>
                        <span class="font-headline text-headline-md font-bold tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($stats['printers']['total']) ?></span>
                    </a>
                    <a href="<?= BASE_URL ?>/modules/queueing_tv/"
                        class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant hover:border-light-primary dark:hover:border-dark-primary p-gutter-md flex flex-col gap-1 transition-colors">
                        <span class="font-label text-label-sm text-light-outline dark:text-dark-outline">Queueing TVs</span>
                        <span class="font-headline text-headline-md font-bold tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($stats['queueing_tv']['total']) ?></span>
                    </a>
                    <a href="<?= BASE_URL ?>/modules/pabx/"
                        class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant hover:border-light-primary dark:hover:border-dark-primary p-gutter-md flex flex-col gap-1 transition-colors">
                        <span class="font-label text-label-sm text-light-outline dark:text-dark-outline">PABX Lines</span>
                        <span class="font-headline text-headline-md font-bold tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($stats['pabx']['total']) ?></span>
                    </a>
                    <a href="<?= BASE_URL ?>/modules/ics/"
                        class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant hover:border-light-primary dark:hover:border-dark-primary p-gutter-md flex flex-col gap-1 transition-colors">
                        <span class="font-label text-label-sm text-light-outline dark:text-dark-outline">ICS Slips</span>
                        <span class="font-headline text-headline-md font-bold tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($stats['ics']['total']) ?></span>
                    </a>
                </div>
            </section>

        </div>

        <!-- Right Column: Satellite Hospitals + Recent Activity -->
        <aside class="xl:col-span-4 flex flex-col gap-gutter-lg">

            <!-- Satellite Hospitals -->
            <section class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-md">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Satellite Hospitals</h2>
                    <span class="font-label text-label-sm text-light-primary dark:text-dark-primary">3 Connected</span>
                </div>

                <div class="divide-y divide-light-outline-variant/40 dark:divide-dark-outline-variant/40">
                    <a href="<?= BASE_URL ?>/modules/jasmc_st/" class="py-3 first:pt-0 last:pb-0 flex items-center justify-between gap-3 group">
                        <div class="min-w-0">
                            <div class="font-title text-title-sm text-light-on-surface dark:text-dark-on-surface group-hover:text-light-primary dark:group-hover:text-dark-primary transition-colors truncate">JASMC &mdash; Sto. Tomas</div>
                            <div class="font-body text-body-sm text-light-outline dark:text-dark-outline"><?= number_format($stats['jasmc_st']['total']) ?> units deployed</div>
                        </div>
                        <span class="font-label text-label-md text-light-primary dark:text-dark-primary shrink-0">Open</span>
                    </a>

                    <a href="<?= BASE_URL ?>/modules/jasmc_vt/" class="py-3 first:pt-0 last:pb-0 flex items-center justify-between gap-3 group">
                        <div class="min-w-0">
                            <div class="font-title text-title-sm text-light-on-surface dark:text-dark-on-surface group-hover:text-light-primary dark:group-hover:text-dark-primary transition-colors truncate">JASMC &mdash; Victoria Tarlac</div>
                            <div class="font-body text-body-sm text-light-outline dark:text-dark-outline"><?= number_format($stats['jasmc_vt']['total']) ?> units deployed</div>
                        </div>
                        <span class="font-label text-label-md text-light-primary dark:text-dark-primary shrink-0">Open</span>
                    </a>

                    <a href="<?= BASE_URL ?>/modules/doh_jbl_cmc/" class="py-3 first:pt-0 last:pb-0 flex items-center justify-between gap-3 group">
                        <div class="min-w-0">
                            <div class="font-title text-title-sm text-light-on-surface dark:text-dark-on-surface group-hover:text-light-primary dark:group-hover:text-dark-primary transition-colors truncate">DOH-JBL Children's Medical</div>
                            <div class="font-body text-body-sm text-light-outline dark:text-dark-outline"><?= number_format($stats['doh_jbl_cmc']['total']) ?> units deployed</div>
                        </div>
                        <span class="font-label text-label-md text-light-primary dark:text-dark-primary shrink-0">Open</span>
                    </a>
                </div>
            </section>

            <!-- Recent Activity -->
            <section class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-md">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Recent Activity</h2>
                    <a href="<?= BASE_URL ?>/modules/logs/" class="font-label text-label-sm text-light-primary dark:text-dark-primary hover:underline">Audit Trail</a>
                </div>

                <?php if (empty($logs)): ?>
                    <div class="py-10 flex flex-col items-center justify-center text-light-outline dark:text-dark-outline text-body-sm">
                        <span class="material-symbols-outlined text-4xl mb-2 opacity-60">history_toggle_off</span>
                        No recent activity logged
                    </div>
                <?php else: ?>
                    <div class="divide-y divide-light-outline-variant/40 dark:divide-dark-outline-variant/40">
                        <?php foreach ($logs as $log):
                            $actionType = (string)($log['action_type'] ?? 'Action');
                            $isDestructive = stripos($actionType, 'delete') !== false || stripos($actionType, 'condemn') !== false;
                            $labelTitle = ucwords(str_replace('_', ' ', $actionType));
                            $who = $log['username'] ?? 'System';
                            $details = trim((string)($log['details'] ?? ''));
                        ?>
                            <div class="py-3 first:pt-0 last:pb-0 flex flex-col gap-0.5">
                                <div class="flex items-baseline justify-between gap-2">
                                    <span class="font-label text-label-md font-semibold truncate <?= $isDestructive ? 'text-light-error dark:text-dark-error' : 'text-light-on-surface dark:text-dark-on-surface' ?>">
                                        <?= htmlspecialchars($labelTitle) ?>
                                    </span>
                                    <span class="font-mono text-[11px] tabular-nums text-light-outline dark:text-dark-outline shrink-0">
                                        <?= date('H:i', strtotime($log['created_at'])) ?>
                                    </span>
                                </div>
                                <p class="font-body text-body-sm text-light-outline dark:text-dark-outline truncate">
                                    <?= $details !== '' ? htmlspecialchars($details) . ' &middot; ' : '' ?>by <?= htmlspecialchars($who) ?>
                                </p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

        </aside>
    </div>

</div>
<?php require_once 'includes/footer.php'; ?>