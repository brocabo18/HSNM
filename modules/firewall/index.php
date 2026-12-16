<?php
require_once __DIR__ . '/../../config.php';
requireModuleAccess('firewall');

// ── Handle Status Toggle (AJAX or regular POST) ──────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    if ($_POST['action'] === 'toggle_status') {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            http_response_code(403); echo json_encode(['error' => 'Invalid token']); exit;
        }
        $ctrl      = trim($_POST['control_number'] ?? '');
        $new_status = ($_POST['status'] ?? 'No') === 'Yes' ? 'Yes' : 'No';
        $editor    = $_SESSION['username'] ?? '';

        try {
            $stmt = $pdo->prepare("
                INSERT INTO firewall_status (control_number, status, last_edited_by, updated_at)
                VALUES (?, ?, ?, NOW())
                ON CONFLICT (control_number) DO UPDATE
                    SET status = EXCLUDED.status,
                        last_edited_by = EXCLUDED.last_edited_by,
                        updated_at = NOW()
            ");
            $stmt->execute([$ctrl, $new_status, $editor]);
            logAudit($pdo, 'update_firewall_status', "Firewall status set to $new_status for Control #: $ctrl", 'firewall', null);
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                $yes_count = (int)$pdo->query("SELECT COUNT(*) FROM computers c JOIN firewall_status fs ON fs.control_number = c.control_number WHERE c.firewall = 'Y' AND fs.status = 'Yes'")->fetchColumn();
                $no_count = (int)$pdo->query("SELECT COUNT(*) FROM computers c LEFT JOIN firewall_status fs ON fs.control_number = c.control_number WHERE c.firewall = 'Y' AND (fs.status = 'No' OR fs.status IS NULL)")->fetchColumn();
                echo json_encode(['success' => true, 'status' => $new_status, 'stats' => ['yes' => $yes_count, 'no' => $no_count]]);
                exit;
            }
        } catch (Exception $e) {
            $safeErr = hsnmSafeError($e, 'Failed to update firewall status');
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                http_response_code(500); echo json_encode(['error' => $safeErr]); exit;
            }
        }
        header('Location: ' . $_SERVER['REQUEST_URI']);
        exit;
    }
}

// ── CSV Export ────────────────────────────────────────────────────────────────
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $search  = trim($_GET['search']  ?? '');
    if (strpos($search, ':') !== false) {
        $search = str_replace(':', '-', $search);
    }
    $loc_f   = trim($_GET['location'] ?? '');

    $where = ["c.firewall = 'Y'"];
    $params = [];
    if ($search !== '') {
        $where[]  = "(c.control_number ILIKE ? OR c.department ILIKE ? OR c.end_user ILIKE ? OR c.ip_address ILIKE ? OR c.mac_address ILIKE ?)";
        $params   = array_merge($params, ["%$search%", "%$search%", "%$search%", "%$search%", "%$search%"]);
    }
    if ($loc_f !== '') {
        $where[]  = "c.department ILIKE ?";
        $params[] = "%$loc_f%";
    }
    $sql = "SELECT c.control_number, c.department, c.ip_address, c.mac_address,
                   COALESCE(fs.status,'No') AS fw_status,
                   fs.last_edited_by, fs.updated_at
            FROM computers c
            LEFT JOIN firewall_status fs ON fs.control_number = c.control_number
            WHERE " . implode(' AND ', $where) . "
            ORDER BY c.department, c.control_number";
    $stmt = $pdo->prepare($sql); $stmt->execute($params);
    $rows = $stmt->fetchAll();

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="firewall_' . date('Y-m-d_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Control Number', 'Location', 'IP Address', 'MAC Address', 'Firewall Updated', 'Last Edited By', 'Last Updated At']);
    foreach ($rows as $row) {
        fputcsv($out, [
            $row['control_number'],
            $row['department'],
            $row['ip_address'],
            $row['mac_address'],
            $row['fw_status'],
            $row['last_edited_by'] ?? '',
            $row['updated_at'] ? date('Y-m-d H:i', strtotime($row['updated_at'])) : '',
        ]);
    }
    fclose($out);
    exit;
}

// ── Params ────────────────────────────────────────────────────────────────────
$search    = trim($_GET['search']   ?? '');
if (strpos($search, ':') !== false) {
    $search = str_replace(':', '-', $search);
}
$loc_f     = trim($_GET['location'] ?? '');
$status_f  = trim($_GET['fw_status'] ?? '');
$sort_fw   = trim($_GET['sort'] ?? 'dept_asc');
$page      = max(1, (int)($_GET['page'] ?? 1));
$limit_param = $_GET['limit'] ?? '50';
$per_page  = ($limit_param === 'all') ? 999999 : (int)$limit_param;
$offset    = ($page - 1) * $per_page;

// ── Query ─────────────────────────────────────────────────────────────────────
$where  = ["c.firewall = 'Y'"];
$params = [];
if ($search !== '') {
    $where[]  = "(c.control_number ILIKE ? OR c.department ILIKE ? OR c.end_user ILIKE ? OR c.ip_address ILIKE ? OR c.mac_address ILIKE ?)";
    $params   = array_merge($params, ["%$search%", "%$search%", "%$search%", "%$search%", "%$search%"]);
}
if ($loc_f !== '') {
    $where[]  = "c.department ILIKE ?";
    $params[] = "%$loc_f%";
}
if ($status_f !== '') {
    $where[]  = "COALESCE(fs.status,'No') = ?";
    $params[] = $status_f;
}
$where_sql = 'WHERE ' . implode(' AND ', $where);

// Count
$cnt_stmt = $pdo->prepare("SELECT COUNT(*) FROM computers c LEFT JOIN firewall_status fs ON fs.control_number = c.control_number $where_sql");
$cnt_stmt->execute($params);
$total_records = (int)$cnt_stmt->fetchColumn();
$total_pages   = max(1, (int)ceil($total_records / $per_page));

// Order
$orderBy = "c.department ASC, c.control_number ASC";
if ($sort_fw === 'dept_desc') $orderBy = "c.department DESC, c.control_number ASC";
elseif ($sort_fw === 'ctrl_asc') $orderBy = "c.control_number ASC";
elseif ($sort_fw === 'ctrl_desc') $orderBy = "c.control_number DESC";

// Rows
$sql = "SELECT c.id, c.control_number, c.department, c.end_user, c.ip_address, c.mac_address,
               COALESCE(fs.status,'No') AS fw_status,
               fs.last_edited_by, fs.updated_at AS fw_updated_at
        FROM computers c
        LEFT JOIN firewall_status fs ON fs.control_number = c.control_number
        $where_sql
        ORDER BY $orderBy
        LIMIT $per_page OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();

// Distinct locations for filter
$loc_stmt = $pdo->query("SELECT DISTINCT department FROM computers WHERE firewall = 'Y' AND department IS NOT NULL AND department != '' ORDER BY department");
$locations = $loc_stmt->fetchAll(PDO::FETCH_COLUMN);

// Summary counts
$total_fw = (int)$pdo->query("SELECT COUNT(*) FROM computers WHERE firewall = 'Y'")->fetchColumn();
$yes_count = (int)$pdo->query("SELECT COUNT(*) FROM computers c JOIN firewall_status fs ON fs.control_number = c.control_number WHERE c.firewall = 'Y' AND fs.status = 'Yes'")->fetchColumn();
$no_count = (int)$pdo->query("SELECT COUNT(*) FROM computers c LEFT JOIN firewall_status fs ON fs.control_number = c.control_number WHERE c.firewall = 'Y' AND (fs.status = 'No' OR fs.status IS NULL)")->fetchColumn();
$total_locs = (int)$pdo->query("SELECT COUNT(DISTINCT department) FROM computers WHERE firewall = 'Y' AND department IS NOT NULL AND department != ''")->fetchColumn();
$total_with_ip = (int)$pdo->query("SELECT COUNT(*) FROM computers WHERE firewall = 'Y' AND ip_address IS NOT NULL AND ip_address != ''")->fetchColumn();

$csrf = generateCsrfToken();
$page_title = 'Firewall Inventory';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>

<main data-hsnm-workspace class="flex-1 min-w-0 p-gutter-lg overflow-y-auto custom-scrollbar flex flex-col gap-gutter-lg bg-light-background dark:bg-dark-background">

    <!-- Page Header -->
    <header class="flex flex-wrap items-center justify-between gap-gutter-md no-print">
        <div class="flex flex-col gap-gutter-xs">
            <div class="flex items-center gap-gutter-sm flex-wrap">
                <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-light-primary dark:text-dark-primary">SECURITY INVENTORY</span>
                <h1 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">Firewall Inventory</h1>
            </div>
            <p class="font-body text-body-md text-light-on-surface-variant dark:text-dark-on-surface-variant">
                Track computers with firewall enabled and monitor endpoint update compliance.
            </p>
        </div>
        <div class="no-print flex flex-wrap items-center gap-gutter-sm">
            <a href="?<?= http_build_query(array_merge($_GET, ['export'=>'csv'])) ?>"
               class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest transition-colors">
                <span class="material-symbols-outlined text-title-md text-sky-500">download</span>
                <span class="font-label text-label-md">Export CSV</span>
            </a>
            <button type="button" onclick="window.print()"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest transition-colors cursor-pointer">
                <span class="material-symbols-outlined text-title-md">print</span>
                <span class="font-label text-label-md">Print</span>
            </button>
        </div>
    </header>

    <!-- AJAX Toast Banner -->
    <div id="ajax-toast" role="status" aria-live="polite" class="hidden items-center justify-between px-gutter-md py-2.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary no-print">
        <div class="flex items-center gap-gutter-sm min-w-0">
            <span id="ajax-toast-icon" class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary shrink-0">check_circle</span>
            <span id="ajax-toast-text" class="font-body text-body-md text-light-on-surface dark:text-dark-on-surface truncate"></span>
        </div>
        <button type="button" onclick="document.getElementById('ajax-toast').classList.add('hidden');document.getElementById('ajax-toast').classList.remove('flex');" class="ml-3 text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer">
            <span class="material-symbols-outlined text-[18px]">close</span>
        </button>
    </div>

    <!-- Stats Cards Grid -->
    <section data-hsnm-refresh="kpis" class="grid grid-cols-2 md:grid-cols-5 gap-gutter-md no-print">
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Total Firewall</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">security</span>
            </div>
            <span class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($total_fw) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Firewall enabled units</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Updated (Yes)</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">verified_user</span>
            </div>
            <span data-kpi="yes" class="font-headline text-headline-md tabular-nums text-light-primary dark:text-dark-primary"><?= number_format($yes_count) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Compliant &amp; verified</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Pending (No)</span>
                <span class="material-symbols-outlined text-title-md text-amber-500">gpp_maybe</span>
            </div>
            <span data-kpi="no" class="font-headline text-headline-md tabular-nums text-amber-500"><?= number_format($no_count) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Requires update</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Locations</span>
                <span class="material-symbols-outlined text-title-md text-light-secondary dark:text-dark-secondary">location_on</span>
            </div>
            <span class="font-headline text-headline-md tabular-nums text-light-secondary dark:text-dark-secondary"><?= number_format($total_locs) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Departments covered</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm col-span-2 md:col-span-1">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">IP Assigned</span>
                <span class="material-symbols-outlined text-title-md text-sky-500">lan</span>
            </div>
            <span class="font-headline text-headline-md tabular-nums text-sky-500"><?= number_format($total_with_ip) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Network mapped</span>
        </div>
    </section>

    <!-- Filter / Control Bar -->
    <section class="no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-sm">
        <form method="GET" data-hsnm-filter-form class="flex flex-wrap items-center gap-gutter-sm">
            <div class="relative flex-1 min-w-60 flex items-center">
                <span class="material-symbols-outlined absolute left-3 text-title-md text-light-outline dark:text-dark-outline pointer-events-none">search</span>
                <input type="search" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search control #, location, user, IP, MAC…"
                    class="w-full pl-10 pr-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary">
            </div>
            <select name="location" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer max-w-[180px]">
                <option value="">All Locations</option>
                <?php foreach ($locations as $loc): ?>
                    <option value="<?= htmlspecialchars($loc) ?>" <?= $loc_f === $loc ? 'selected' : '' ?>><?= htmlspecialchars($loc) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="fw_status" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="">All Status</option>
                <option value="Yes" <?= $status_f === 'Yes' ? 'selected' : '' ?>>Updated: Yes</option>
                <option value="No" <?= $status_f === 'No' ? 'selected' : '' ?>>Updated: No</option>
            </select>
            <select name="sort" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="dept_asc" <?= $sort_fw === 'dept_asc' ? 'selected' : '' ?>>Location (A-Z)</option>
                <option value="dept_desc" <?= $sort_fw === 'dept_desc' ? 'selected' : '' ?>>Location (Z-A)</option>
                <option value="ctrl_asc" <?= $sort_fw === 'ctrl_asc' ? 'selected' : '' ?>>Control # (A-Z)</option>
                <option value="ctrl_desc" <?= $sort_fw === 'ctrl_desc' ? 'selected' : '' ?>>Control # (Z-A)</option>
            </select>
            <select name="limit" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-mono text-mono-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="25" <?= $limit_param === '25' ? 'selected' : '' ?>>25</option>
                <option value="50" <?= $limit_param === '50' ? 'selected' : '' ?>>50</option>
                <option value="100" <?= $limit_param === '100' ? 'selected' : '' ?>>100</option>
                <option value="all" <?= $limit_param === 'all' ? 'selected' : '' ?>>All</option>
            </select>
            <button type="submit" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest cursor-pointer">Filter</button>
            <?php if ($search !== '' || $loc_f !== '' || $status_f !== '' || $sort_fw !== 'dept_asc' || $limit_param !== '50'): ?>
                <a href="index.php" class="px-3 py-2 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 text-light-error dark:text-dark-error font-label text-label-md hover:opacity-80">Clear</a>
            <?php endif; ?>
        </form>
    </section>

    <!-- Table -->
    <section data-hsnm-refresh="table" class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant overflow-hidden flex flex-col">
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container dark:bg-dark-surface-container">
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase w-10">#</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Control #</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Location</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">End User</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">IP Address</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">MAC Address</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase text-center">Updated?</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase no-print">Last Edited By</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-light-outline-variant dark:divide-dark-outline-variant font-body text-body-sm">
                    <?php if (empty($items)): ?>
                    <tr>
                        <td colspan="8" class="px-6 py-12 text-center text-light-outline dark:text-dark-outline">
                            No firewall records found. Set Firewall = Yes on computers in Computer Inventory.
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($items as $idx => $item): ?>
                    <?php
                        $is_yes      = $item['fw_status'] === 'Yes';
                        $toggle_next = $is_yes ? 'No' : 'Yes';
                        $ctrl        = htmlspecialchars($item['control_number']);
                        $loc         = htmlspecialchars($item['department'] ?? '—');
                        $user        = htmlspecialchars($item['end_user'] ?? '—');
                        $ip          = htmlspecialchars($item['ip_address'] ?? '—');
                        $mac         = htmlspecialchars($item['mac_address'] ?? '—');
                        $editor      = htmlspecialchars($item['last_edited_by'] ?? '');
                        $fw_at       = $item['fw_updated_at'] ? date('M j, Y g:i A', strtotime($item['fw_updated_at'])) : '';
                    ?>
                    <tr class="hover:bg-light-surface-container dark:hover:bg-dark-surface-container transition-colors" id="row-<?= htmlspecialchars($item['control_number']) ?>">
                        <td class="py-2.5 px-3 font-mono tabular-nums text-light-outline dark:text-dark-outline"><?= $offset + $idx + 1 ?></td>
                        <td class="py-2.5 px-3">
                            <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-mono text-body-sm text-light-primary dark:text-dark-primary">
                                <?= $ctrl ?>
                            </span>
                        </td>
                        <td class="py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap"><?= $loc ?></td>
                        <td class="py-2.5 px-3 text-light-on-surface dark:text-dark-on-surface"><?= $user ?></td>
                        <td class="py-2.5 px-3 font-mono tabular-nums text-light-on-surface-variant dark:text-dark-on-surface-variant"><?= $ip ?></td>
                        <td class="py-2.5 px-3 font-mono tabular-nums text-light-outline dark:text-dark-outline"><?= $mac ?></td>
                        <td class="py-2.5 px-3 text-center">
                            <form method="POST" class="inline no-print" onsubmit="return toggleStatus(event, this)">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="control_number" value="<?= htmlspecialchars($item['control_number']) ?>">
                                <input type="hidden" name="status" value="<?= htmlspecialchars($toggle_next) ?>">
                                <button type="submit"
                                        class="inline-flex items-center gap-1 px-3 py-1 rounded-full font-label text-label-sm transition-colors cursor-pointer
                                               <?= $is_yes
                                                   ? 'bg-light-primary-container/20 dark:bg-dark-primary-container/20 text-light-primary dark:text-dark-primary border border-light-primary/30 dark:border-dark-primary/30'
                                                   : 'bg-amber-500/15 text-amber-500 border border-amber-500/30' ?>"
                                        id="btn-<?= htmlspecialchars($item['control_number']) ?>"
                                        title="Click to toggle">
                                    <span class="material-symbols-outlined text-[14px]">
                                        <?= $is_yes ? 'check_circle' : 'pending' ?>
                                    </span>
                                    <?= $is_yes ? 'Yes' : 'No' ?>
                                </button>
                            </form>
                            <span class="hidden print:inline font-bold <?= $is_yes ? 'text-emerald-600' : 'text-amber-600' ?>">
                                <?= $is_yes ? 'Yes' : 'No' ?>
                            </span>
                        </td>
                        <td class="py-2.5 px-3 text-light-outline dark:text-dark-outline no-print whitespace-nowrap">
                            <?php if ($editor): ?>
                                <span><?= $editor ?><?= $fw_at ? ' &middot; ' . $fw_at : '' ?></span>
                            <?php else: ?>
                                <span>&mdash;</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total_records > 0): ?>
        <footer data-hsnm-pagination class="no-print px-gutter-md py-3 border-t border-light-outline-variant dark:border-dark-outline-variant flex flex-wrap items-center justify-between gap-gutter-sm">
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline tabular-nums">
                Showing <?= number_format($offset + 1) ?>–<?= number_format(min($offset + $per_page, $total_records)) ?> of <?= number_format($total_records) ?> records
            </span>
            <?php if ($total_pages > 1): ?>
                <div class="flex items-center gap-gutter-xs">
                    <?php for ($p = max(1, $page - 3); $p <= min($total_pages, $page + 3); $p++): ?>
                    <a href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"
                       class="px-2.5 py-1 rounded font-label text-label-sm tabular-nums transition-colors
                              <?= $p === $page
                                  ? 'bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container'
                                  : 'text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>">
                        <?= $p ?>
                    </a>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        </footer>
        <?php endif; ?>
    </section>
</main>

<script>
async function toggleStatus(e, form) {
    e.preventDefault();
    const ctrl = form.querySelector('[name="control_number"]').value;
    const btn = document.getElementById('btn-' + ctrl);

    try {
        const fd = new FormData(form);
        const res = await fetch(window.location.pathname, {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        if (data.success) {
            const isYes = data.status === 'Yes';
            btn.className = 'inline-flex items-center gap-1 px-3 py-1 rounded-full font-label text-label-sm transition-colors cursor-pointer ' +
                (isYes
                    ? 'bg-light-primary-container/20 dark:bg-dark-primary-container/20 text-light-primary dark:text-dark-primary border border-light-primary/30 dark:border-dark-primary/30'
                    : 'bg-amber-500/15 text-amber-500 border border-amber-500/30');
            btn.innerHTML = '<span class="material-symbols-outlined text-[14px]">' +
                (isYes ? 'check_circle' : 'pending') + '</span> ' + data.status;
            form.querySelector('[name="status"]').value = isYes ? 'No' : 'Yes';
            if (data.stats && typeof window.updateHsnmKpis === 'function') {
                window.updateHsnmKpis(data.stats);
            }
            if (typeof window.showHsnmToast === 'function') {
                window.showHsnmToast('Firewall status set to ' + data.status + ' for ' + ctrl, isYes ? 'success' : 'warning');
            }
        }
    } catch (err) {
        if (typeof window.showHsnmToast === 'function') {
            window.showHsnmToast('Update failed. Please try again.', 'error');
        }
    }
    return false;
}
</script>

<style>
@media print {
    .no-print, aside, #mobile-topbar { display: none !important; }
    .print\:inline { display: inline !important; }
}
</style>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
