<?php
require_once '../../config.php';
requireModuleAccess('maintenance');

$success_msg = $error_msg = '';

// CSRF
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error_msg = 'Security validation failed.';
        $_POST['action'] = 'invalid';
    }
}

// ── Save / Submit Maintenance Record ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_maintenance') {
    try {
        $sql = "INSERT INTO maintenance (
            asset_id, department, employee_name, control_number, processor, memory, gpu,
            maintenance_date, status, performance_score,
            hw_monitor, hw_motherboard, hw_power_supply, hw_video_card, hw_hard_disk,
            hw_cdrom, hw_lan_card, hw_keyboard_mouse, hw_printer_scanner, hw_ups_avr, hw_modem,
            hw_monitor_remarks, hw_motherboard_remarks, hw_power_supply_remarks, hw_video_card_remarks,
            hw_hard_disk_remarks, hw_cdrom_remarks, hw_lan_card_remarks, hw_keyboard_remarks,
            hw_printer_remarks, hw_ups_avr_remarks, hw_modem_remarks,
            sw_defrag, sw_registry, sw_antivirus, sw_os_patch, sw_recycle_bin, sw_temp_files,
            sw_installed, sw_os_integrity, sw_office, sw_cloud_backup, sw_browser_cache,
            sw_defrag_remarks, sw_registry_remarks, sw_antivirus_remarks, sw_os_patch_remarks,
            sw_recycle_remarks, sw_temp_remarks, sw_installed_remarks, sw_integrity_remarks,
            sw_office_remarks, sw_backup_remarks, sw_browser_remarks,
            env_observations, action_taken, recommendation, checked_by, verified_by, audit_date
        ) VALUES (
            ?,?,?,?,?,?,?,?,?,?,
            ?,?,?,?,?,?,?,?,?,?,?,
            ?,?,?,?,?,?,?,?,?,?,?,
            ?,?,?,?,?,?,?,?,?,?,?,
            ?,?,?,?,?,?,?,?,?,?,?,
            ?,?,?,?,?,?
        )";
        $p = $_POST;
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            !empty($p['asset_id']) ? (int)$p['asset_id'] : null,
            $p['department']??'', $p['employee_name']??'', $p['control_number']??'',
            $p['processor']??'', $p['memory']??'', $p['gpu']??'',
            !empty($p['maintenance_date']) ? $p['maintenance_date'] : date('Y-m-d'),
            $p['status']??'Completed', (int)($p['performance_score']??100),
            // hw checks
            $p['hw_monitor']??'Pass', $p['hw_motherboard']??'Pass', $p['hw_power_supply']??'Pass',
            $p['hw_video_card']??'Pass', $p['hw_hard_disk']??'Pass', $p['hw_cdrom']??'N/A',
            $p['hw_lan_card']??'Pass', $p['hw_keyboard_mouse']??'Pass', $p['hw_printer_scanner']??'N/A',
            $p['hw_ups_avr']??'Pass', $p['hw_modem']??'N/A',
            // hw remarks
            $p['hw_monitor_remarks']??'', $p['hw_motherboard_remarks']??'', $p['hw_power_supply_remarks']??'',
            $p['hw_video_card_remarks']??'', $p['hw_hard_disk_remarks']??'', $p['hw_cdrom_remarks']??'',
            $p['hw_lan_card_remarks']??'', $p['hw_keyboard_remarks']??'', $p['hw_printer_remarks']??'',
            $p['hw_ups_avr_remarks']??'', $p['hw_modem_remarks']??'',
            // sw checks
            $p['sw_defrag']??'Pass', $p['sw_registry']??'Pass', $p['sw_antivirus']??'Pass',
            $p['sw_os_patch']??'Pass', $p['sw_recycle_bin']??'Pass', $p['sw_temp_files']??'Pass',
            $p['sw_installed']??'Pass', $p['sw_os_integrity']??'Pass', $p['sw_office']??'Pass',
            $p['sw_cloud_backup']??'N/A', $p['sw_browser_cache']??'Pass',
            // sw remarks
            $p['sw_defrag_remarks']??'', $p['sw_registry_remarks']??'', $p['sw_antivirus_remarks']??'',
            $p['sw_os_patch_remarks']??'', $p['sw_recycle_remarks']??'', $p['sw_temp_remarks']??'',
            $p['sw_installed_remarks']??'', $p['sw_integrity_remarks']??'', $p['sw_office_remarks']??'',
            $p['sw_backup_remarks']??'', $p['sw_browser_remarks']??'',
            // narrative
            $p['env_observations']??'', $p['action_taken']??'', $p['recommendation']??'',
            $p['checked_by']??'', $p['verified_by']??'',
            !empty($p['audit_date']) ? $p['audit_date'] : null,
        ]);
        logAudit($pdo, 'add_maintenance', 'Maintenance record submitted for: ' . ($p['control_number']??''), 'maintenance');
        $success_msg = 'Maintenance record saved successfully.';
    } catch (Exception $e) { $error_msg = hsnmSafeError($e, 'Error'); }
}

// ── Delete Maintenance ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_maintenance') {
    try {
        $id = (int)$_POST['id'];
        $pdo->prepare("DELETE FROM maintenance WHERE id=?")->execute([$id]);
        logAudit($pdo, 'delete_maintenance', "Deleted maintenance ID: $id", 'maintenance', $id);
        $success_msg = 'Record deleted.';
    } catch (Exception $e) { $error_msg = hsnmSafeError($e, 'Error'); }
}

$isAjaxPost = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || (isset($_POST['ajax']) && $_POST['ajax'] === '1');
if ($isAjaxPost && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $ok = empty($error_msg);
    $t_m = (int)($pdo->query("SELECT COUNT(*) FROM maintenance")->fetchColumn() ?: 0);
    $c_m = (int)($pdo->query("SELECT COUNT(*) FROM maintenance WHERE status='Completed'")->fetchColumn() ?: 0);
    $n_m = (int)($pdo->query("SELECT COUNT(*) FROM maintenance WHERE status='Needs Action'")->fetchColumn() ?: 0);
    $f_m = (int)($pdo->query("SELECT COUNT(*) FROM maintenance WHERE status='Critical Failure'")->fetchColumn() ?: 0);
    $a_m = (int)($pdo->query("SELECT ROUND(AVG(performance_score)) FROM maintenance")->fetchColumn() ?: 0);
    echo json_encode([
        'ok' => $ok,
        'message' => $ok ? ($success_msg ?: 'Saved successfully.') : $error_msg,
        'stats' => [
            'total'         => $t_m,
            'completed'     => $c_m,
            'needs_action'  => $n_m,
            'critical_fail' => $f_m,
            'avg_score'     => $a_m . '%',
        ],
    ]);
    exit;
}

// ── Filters / Pagination ──────────────────────────────────────────────────────
$is_ajax  = isset($_GET['ajax']);
$search   = $_GET['search']  ?? '';
$status_f = $_GET['status']  ?? 'All';
$sort_by  = $_GET['sort']    ?? 'date_desc';
$limit_p  = $_GET['limit']   ?? '15';
$asset_id = isset($_GET['asset_id']) ? (int)$_GET['asset_id'] : 0;
$page     = max(1, (int)($_GET['page'] ?? 1));
$limit    = ($limit_p === 'all') ? 999999 : (int)$limit_p;
$offset   = ($page - 1) * $limit;

$where = ['1=1']; $params = [];
if ($search) {
    $where[] = "(m.control_number ILIKE ? OR a.control_id ILIKE ? OR a.brand_model ILIKE ? OR m.employee_name ILIKE ? OR m.department ILIKE ? OR m.checked_by ILIKE ?)";
    $sp = "%$search%";
    $params[] = $sp; $params[] = $sp; $params[] = $sp; $params[] = $sp; $params[] = $sp; $params[] = $sp;
}
if ($status_f !== 'All') { $where[] = "m.status = ?"; $params[] = $status_f; }
if ($asset_id > 0) { $where[] = "m.asset_id = ?"; $params[] = $asset_id; }
$where_sql = implode(' AND ', $where);
$order = match($sort_by) { 'date_asc'=>'m.maintenance_date ASC','score_asc'=>'m.performance_score ASC','score_desc'=>'m.performance_score DESC', default=>'m.maintenance_date DESC' };

$cnt = $pdo->prepare("SELECT COUNT(*) FROM maintenance m LEFT JOIN assets a ON a.id=m.asset_id WHERE $where_sql"); $cnt->execute($params);
$total_items = $cnt->fetchColumn();
$total_pages = max(1, ceil($total_items / $limit));
$page_params = "&search=".urlencode($search)."&status=".urlencode($status_f)."&sort=".urlencode($sort_by)."&limit=".urlencode($limit_p).($asset_id?"&asset_id=$asset_id":'');

$stmt = $pdo->prepare("SELECT m.*, a.brand_model AS asset_name, a.control_id AS asset_control_id FROM maintenance m LEFT JOIN assets a ON a.id=m.asset_id WHERE $where_sql ORDER BY $order LIMIT $limit OFFSET $offset");
$stmt->execute($params); $records = $stmt->fetchAll();

if (!$is_ajax) {
    // Stats
    $total_maint  = (int)($pdo->query("SELECT COUNT(*) FROM maintenance")->fetchColumn() ?: 0);
    $completed    = (int)($pdo->query("SELECT COUNT(*) FROM maintenance WHERE status='Completed'")->fetchColumn() ?: 0);
    $needs_action = (int)($pdo->query("SELECT COUNT(*) FROM maintenance WHERE status='Needs Action'")->fetchColumn() ?: 0);
    $critical_fail= (int)($pdo->query("SELECT COUNT(*) FROM maintenance WHERE status='Critical Failure'")->fetchColumn() ?: 0);
    $avg_score    = (int)($pdo->query("SELECT ROUND(AVG(performance_score)) FROM maintenance")->fetchColumn() ?: 0);

    // Pre-fill from asset if coming from assets page
    $prefill_asset = null;
    if ($asset_id > 0) {
        $prefill_asset = $pdo->prepare("SELECT * FROM assets WHERE id=?");
        $prefill_asset->execute([$asset_id]);
        $prefill_asset = $prefill_asset->fetch();
    }

    // All assets for dropdown
    $all_assets = $pdo->query("SELECT id, control_id, brand_model FROM assets ORDER BY control_id")->fetchAll();
    $staff_users = $pdo->query("SELECT full_name FROM users WHERE full_name IS NOT NULL AND TRIM(full_name)!='' ORDER BY full_name")->fetchAll(PDO::FETCH_COLUMN);

    $hw_items = [
        'hw_monitor'=>'Monitor','hw_motherboard'=>'Motherboard','hw_power_supply'=>'Power Supply',
        'hw_video_card'=>'Video Card','hw_hard_disk'=>'Hard Disk / SSD','hw_cdrom'=>'CD-ROM Drive',
        'hw_lan_card'=>'LAN Card / WiFi','hw_keyboard_mouse'=>'Keyboard & Mouse',
        'hw_printer_scanner'=>'Printer / Scanner','hw_ups_avr'=>'UPS and AVR','hw_modem'=>'Modem',
    ];
    $sw_items = [
        'sw_defrag'=>'Defragmentation','sw_registry'=>'Registry Cleaning','sw_antivirus'=>'Antivirus Updates',
        'sw_os_patch'=>'OS Patching','sw_recycle_bin'=>'Empty Recycle Bin','sw_temp_files'=>'Temporary Files',
        'sw_installed'=>'Check Installed SW','sw_os_integrity'=>'Check OS Integrity',
        'sw_office'=>'Office Applications','sw_cloud_backup'=>'Cloud Backup Sync','sw_browser_cache'=>'Browser Cache',
    ];

    $page_title = 'Maintenance';
    require_once '../../includes/header.php';
    require_once '../../includes/sidebar.php';
}
?>

<?php if (!$is_ajax): ?>
<main data-hsnm-workspace class="flex-1 min-w-0 overflow-y-auto custom-scrollbar bg-light-background dark:bg-dark-background print:overflow-visible">
    <div class="w-full max-w-[1680px] mx-auto px-gutter-md lg:px-page-margin py-gutter-lg flex flex-col gap-gutter-lg relative z-10">

    <!-- Page Header -->
    <header class="flex flex-col md:flex-row md:items-center justify-between gap-gutter-md no-print">
        <div>
            <div class="flex items-center gap-gutter-sm mb-1">
                <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-amber-500 uppercase">Preventive Maintenance</span>
            </div>
            <h1 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">Maintenance History &amp; Checklist</h1>
            <p class="font-body text-body-md text-light-outline dark:text-dark-outline mt-0.5">Manage and track system unit health, hardware audits, and PMS checklists across departments.</p>
        </div>
        <div class="no-print flex flex-wrap items-center gap-gutter-sm">
            <button type="button" onclick="toggleInlinePanel('addMaintenancePanel')" class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer transition-all">
                <span class="material-symbols-outlined text-title-md">add</span>
                <span>Schedule PM</span>
            </button>
            <button type="button" onclick="exportPdfTable()" class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer" title="Export selected records or table to PDF">
                <span class="material-symbols-outlined text-title-md text-light-error dark:text-dark-error">picture_as_pdf</span>
                <span>Export PDF</span>
            </button>
            <button type="button" onclick="printSelected()" class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer" title="Print Preventive Maintenance Checklist for selected records">
                <span class="material-symbols-outlined text-title-md">print</span>
                <span>Print Checklist</span>
            </button>
        </div>
    </header>

    <!-- Notification Alerts -->
    <?php if ($success_msg): ?>
        <div class="p-3 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary text-light-on-surface dark:text-dark-on-surface font-body text-body-md flex items-center justify-between no-print">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">check_circle</span>
                <span><?= htmlspecialchars($success_msg) ?></span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="cursor-pointer"><span class="material-symbols-outlined text-[18px]">close</span></button>
        </div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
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

    <!-- Stats Cards Grid -->
    <section data-hsnm-refresh="kpis" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-gutter-md no-print">
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Total Logs</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">history</span>
            </div>
            <span data-kpi="total" class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($total_maint) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Recorded PMS events</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Completed</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">check_circle</span>
            </div>
            <span data-kpi="completed" class="font-headline text-headline-md tabular-nums text-light-primary dark:text-dark-primary"><?= number_format($completed) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Healthy / passed</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Needs Action</span>
                <span class="material-symbols-outlined text-title-md text-amber-500">warning</span>
            </div>
            <span data-kpi="needs_action" class="font-headline text-headline-md tabular-nums text-amber-500"><?= number_format($needs_action) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Requires attention</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Critical Failure</span>
                <span class="material-symbols-outlined text-title-md text-light-error dark:text-dark-error">error</span>
            </div>
            <span data-kpi="critical_fail" class="font-headline text-headline-md tabular-nums text-light-error dark:text-dark-error"><?= number_format($critical_fail) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Defective units</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm col-span-2 sm:col-span-1">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Avg Health</span>
                <span class="material-symbols-outlined text-title-md text-sky-500">speed</span>
            </div>
            <span data-kpi="avg_score" class="font-headline text-headline-md tabular-nums text-sky-500"><?= $avg_score ?>%</span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Fleet performance score</span>
        </div>
    </section>

    <?php
    $mfc = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
    $mlbl = 'font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant';
    ?>

    <!-- Inline AJAX Panel 1: Add / Schedule PM Checklist -->
    <section id="addMaintenancePanel" data-panel-group="maint" aria-labelledby="inline-add-maint-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-amber-500">build</span>
                <h2 id="inline-add-maint-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Preventive Maintenance Checklist</h2>
            </div>
            <button type="button" data-close-panel="addMaintenancePanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <span class="material-symbols-outlined text-[18px]">close</span> Close
            </button>
        </div>
        <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
        <form method="POST" data-ajax-form class="flex flex-col gap-gutter-lg">
            <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
            <input type="hidden" name="action" value="save_maintenance">

            <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter-md rounded bg-light-surface-container/50 dark:bg-dark-surface-container/50 border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $mlbl ?>">Link to Asset</span>
                    <select name="asset_id" class="<?= $mfc ?> cursor-pointer">
                        <option value="">— None / Manual —</option>
                        <?php foreach ($all_assets as $aa): ?>
                            <option value="<?= $aa['id'] ?>" <?= $asset_id==$aa['id']?'selected':'' ?>><?= htmlspecialchars($aa['control_id'].' — '.$aa['brand_model']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $mlbl ?>">Department</span>
                    <input type="text" name="department" value="<?= htmlspecialchars($prefill_asset['department']??'') ?>" class="<?= $mfc ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $mlbl ?>">IHOMS Control #</span>
                    <input type="text" name="control_number" value="<?= htmlspecialchars($prefill_asset['control_id']??'') ?>" class="<?= $mfc ?> font-mono">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $mlbl ?>">Employee Name</span>
                    <input type="text" name="employee_name" value="<?= htmlspecialchars($prefill_asset['end_user']??'') ?>" class="<?= $mfc ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $mlbl ?>">Processor</span>
                    <input type="text" name="processor" value="<?= htmlspecialchars($prefill_asset['processor']??'') ?>" class="<?= $mfc ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $mlbl ?>">Memory</span>
                    <input type="text" name="memory" value="<?= htmlspecialchars($prefill_asset['memory']??'') ?>" class="<?= $mfc ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $mlbl ?>">Maintenance Date</span>
                    <input type="date" name="maintenance_date" value="<?= date('Y-m-d') ?>" class="<?= $mfc ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $mlbl ?>">Status</span>
                    <select name="status" class="<?= $mfc ?> cursor-pointer">
                        <option value="Completed">Completed</option>
                        <option value="Needs Action">Needs Action</option>
                        <option value="Critical Failure">Critical Failure</option>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $mlbl ?>">Performance Score (%)</span>
                    <input type="number" name="performance_score" value="100" min="0" max="100" class="<?= $mfc ?> font-mono">
                </label>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-gutter-md">
                <div class="rounded border border-light-outline-variant dark:border-dark-outline-variant overflow-hidden">
                    <div class="bg-light-surface-container-high dark:bg-dark-surface-container-high px-gutter-md py-2.5 flex items-center gap-2 border-b border-light-outline-variant dark:border-dark-outline-variant">
                        <span class="material-symbols-outlined text-title-sm text-light-primary dark:text-dark-primary">monitor</span>
                        <span class="font-label text-label-md text-light-on-surface dark:text-dark-on-surface">Hardware Maintenance</span>
                        <span class="ml-auto font-body text-body-sm text-light-outline dark:text-dark-outline">Physical Inspection</span>
                    </div>
                    <table class="w-full text-[11px]">
                        <thead class="bg-light-surface-container dark:bg-dark-surface-container border-b border-light-outline-variant dark:border-dark-outline-variant">
                            <tr>
                                <th class="px-3 py-2 text-left font-label text-label-sm text-light-outline dark:text-dark-outline uppercase w-2/5">Component</th>
                                <th class="px-3 py-2 text-center font-label text-label-sm text-light-outline dark:text-dark-outline uppercase w-24">Status</th>
                                <th class="px-3 py-2 text-left font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Remarks</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-light-outline-variant dark:divide-dark-outline-variant">
                            <?php foreach ($hw_items as $key => $label): ?>
                            <tr>
                                <td class="px-3 py-1.5 font-medium text-light-on-surface dark:text-dark-on-surface"><?= $label ?></td>
                                <td class="px-3 py-1.5">
                                    <select name="<?= $key ?>" class="w-full h-7 px-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant text-[11px] text-light-on-surface dark:text-dark-on-surface">
                                        <option value="Pass">Pass</option><option value="Fail">Fail</option><option value="N/A">N/A</option>
                                    </select>
                                </td>
                                <td class="px-3 py-1.5">
                                    <input type="text" name="<?= $key ?>_remarks" placeholder="..." class="w-full bg-transparent border-0 text-[11px] text-light-on-surface-variant dark:text-dark-on-surface-variant focus:ring-0 p-0">
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="rounded border border-light-outline-variant dark:border-dark-outline-variant overflow-hidden">
                    <div class="bg-light-surface-container-high dark:bg-dark-surface-container-high px-gutter-md py-2.5 flex items-center gap-2 border-b border-light-outline-variant dark:border-dark-outline-variant">
                        <span class="material-symbols-outlined text-title-sm text-sky-500">terminal</span>
                        <span class="font-label text-label-md text-light-on-surface dark:text-dark-on-surface">Software Maintenance</span>
                        <span class="ml-auto font-body text-body-sm text-light-outline dark:text-dark-outline">Optimization Logs</span>
                    </div>
                    <table class="w-full text-[11px]">
                        <thead class="bg-light-surface-container dark:bg-dark-surface-container border-b border-light-outline-variant dark:border-dark-outline-variant">
                            <tr>
                                <th class="px-3 py-2 text-left font-label text-label-sm text-light-outline dark:text-dark-outline uppercase w-2/5">Routine</th>
                                <th class="px-3 py-2 text-center font-label text-label-sm text-light-outline dark:text-dark-outline uppercase w-24">Status</th>
                                <th class="px-3 py-2 text-left font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Remarks</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-light-outline-variant dark:divide-dark-outline-variant">
                            <?php foreach ($sw_items as $key => $label): ?>
                            <tr>
                                <td class="px-3 py-1.5 font-medium text-light-on-surface dark:text-dark-on-surface"><?= $label ?></td>
                                <td class="px-3 py-1.5">
                                    <select name="<?= $key ?>" class="w-full h-7 px-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant text-[11px] text-light-on-surface dark:text-dark-on-surface">
                                        <option value="Pass">Pass</option><option value="Fail">Fail</option><option value="Pending">Pending</option><option value="N/A">N/A</option>
                                    </select>
                                </td>
                                <td class="px-3 py-1.5">
                                    <input type="text" name="<?= $key ?>_remarks" placeholder="..." class="w-full bg-transparent border-0 text-[11px] text-light-on-surface-variant dark:text-dark-on-surface-variant focus:ring-0 p-0">
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $mlbl ?>">Observations</span>
                    <textarea name="env_observations" rows="2" placeholder="Room temperature, dust, ventilation issues..." class="<?= $mfc ?>"></textarea>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $mlbl ?>">Action Taken</span>
                    <textarea name="action_taken" rows="2" placeholder="Specific fixes applied or parts replaced..." class="<?= $mfc ?>"></textarea>
                </label>
                <label class="md:col-span-2 flex flex-col gap-gutter-xs">
                    <span class="<?= $mlbl ?>">Final Recommendation</span>
                    <textarea name="recommendation" rows="2" placeholder="Future upgrades or maintenance schedule..." class="<?= $mfc ?>"></textarea>
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter-md rounded bg-light-surface-container/50 dark:bg-dark-surface-container/50 border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $mlbl ?>">Checked By</span>
                    <input type="text" name="checked_by" list="staff_list_maint" class="<?= $mfc ?>">
                    <datalist id="staff_list_maint">
                        <?php foreach ($staff_users as $su): ?><option value="<?= htmlspecialchars($su) ?>"><?php endforeach; ?>
                    </datalist>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $mlbl ?>">Verified By</span>
                    <input type="text" name="verified_by" list="staff_list_maint" class="<?= $mfc ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $mlbl ?>">Audit Date</span>
                    <input type="date" name="audit_date" value="<?= date('Y-m-d') ?>" class="<?= $mfc ?>">
                </label>
            </div>

            <div class="flex justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="addMaintenancePanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
                <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Submit Audit</button>
            </div>
        </form>
    </section>

    <!-- Inline Panel 2: View Maintenance Record -->
    <section id="viewMaintenancePanel" data-panel-group="maint" aria-labelledby="inline-view-maint-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">description</span>
                <h2 id="inline-view-maint-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Maintenance Record Details</h2>
            </div>
            <button type="button" data-close-panel="viewMaintenancePanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <span class="material-symbols-outlined text-[18px]">close</span> Close
            </button>
        </div>
        <div id="viewModalContent" class="space-y-4 font-body text-body-md"></div>
    </section>

    <!-- Inline Panel 3: Print Checklist Recommendation -->
    <section id="printChecklistPanel" data-panel-group="maint" aria-labelledby="inline-print-maint-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-indigo-400/60 p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-indigo-400">print</span>
                <h2 id="inline-print-maint-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Print Maintenance Checklist</h2>
                <span id="printModalCount" class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high font-label text-label-sm text-indigo-400">1 record selected</span>
            </div>
            <button type="button" data-close-panel="printChecklistPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <span class="material-symbols-outlined text-[18px]">close</span> Close
            </button>
        </div>
        <div class="flex flex-col gap-gutter-md">
            <label class="flex flex-col gap-gutter-xs">
                <span class="<?= $mlbl ?>">Recommendation (Optional)</span>
                <textarea id="print_modal_recommendation" rows="2" placeholder="Type custom recommendation (e.g., Clean fans, apply thermal paste, keep OS and antivirus updated)..." class="<?= $mfc ?>"></textarea>
            </label>
            <div class="flex flex-wrap items-center justify-between gap-gutter-sm">
                <div class="flex flex-wrap gap-1.5">
                    <button type="button" onclick="setPrintRecomPreset('Recommended for regular scheduled maintenance and updates.')" class="px-2.5 py-1 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-light-on-surface-variant dark:text-dark-on-surface-variant cursor-pointer">+ Regular Maintenance</button>
                    <button type="button" onclick="setPrintRecomPreset('Clean internal dust, inspect fans, and re-apply thermal paste.')" class="px-2.5 py-1 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-light-on-surface-variant dark:text-dark-on-surface-variant cursor-pointer">+ Fan &amp; Thermal Paste</button>
                    <button type="button" onclick="setPrintRecomPreset('Recommended RAM / Storage SSD upgrade for improved performance.')" class="px-2.5 py-1 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-light-on-surface-variant dark:text-dark-on-surface-variant cursor-pointer">+ Hardware Upgrade</button>
                    <button type="button" onclick="setPrintRecomPreset('')" class="px-2.5 py-1 rounded text-light-error dark:text-dark-error font-label text-label-sm cursor-pointer">Clear</button>
                </div>
                <div class="flex items-center gap-gutter-sm">
                    <button type="button" data-close-panel="printChecklistPanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
                    <button type="button" onclick="executePrintChecklist()" class="inline-flex items-center gap-1 px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">
                        <span class="material-symbols-outlined text-[18px]">print</span> Proceed to Print
                    </button>
                </div>
            </div>
        </div>
    </section>

    <!-- Filter / Control Bar -->
    <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md no-print">
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <?php if ($asset_id): ?><input type="hidden" name="asset_id" value="<?= $asset_id ?>"><?php endif; ?>
            <div class="relative flex-1 min-w-[200px]">
                <span class="material-symbols-outlined absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm">search</span>
                <input type="text" name="search" id="searchInput" value="<?= htmlspecialchars($search) ?>" placeholder="Search Control #, Employee, Dept, Auditor..." class="w-full pl-9 pr-3 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white placeholder-slate-400 focus:outline-none focus:border-primary" autocomplete="off">
            </div>
            <select name="status" class="px-2.5 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 focus:outline-none focus:border-primary">
                <option value="All" <?= $status_f==='All'?'selected':'' ?>>All Status</option>
                <option value="Completed" <?= $status_f==='Completed'?'selected':'' ?>>Completed</option>
                <option value="Needs Action" <?= $status_f==='Needs Action'?'selected':'' ?>>Needs Action</option>
                <option value="Critical Failure" <?= $status_f==='Critical Failure'?'selected':'' ?>>Critical Failure</option>
            </select>
            <select name="sort" class="px-2.5 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 focus:outline-none focus:border-primary">
                <option value="date_desc" <?= $sort_by==='date_desc'?'selected':'' ?>>Newest First</option>
                <option value="date_asc" <?= $sort_by==='date_asc'?'selected':'' ?>>Oldest First</option>
                <option value="score_desc" <?= $sort_by==='score_desc'?'selected':'' ?>>Score (High)</option>
                <option value="score_asc" <?= $sort_by==='score_asc'?'selected':'' ?>>Score (Low)</option>
            </select>
            <select name="limit" class="px-2.5 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 focus:outline-none focus:border-primary">
                <option value="15" <?= $limit_p=='15'?'selected':'' ?>>15</option>
                <option value="50" <?= $limit_p=='50'?'selected':'' ?>>50</option>
                <option value="all" <?= $limit_p=='all'?'selected':'' ?>>All</option>
            </select>
            <button type="submit" class="px-3.5 py-1.5 text-xs font-bold rounded-lg bg-primary hover:bg-primary-hover text-white transition-all shadow-sm">
                Filter
            </button>
            <?php if ($search || $status_f !== 'All' || $sort_by !== 'date_desc' || $limit_p !== '15' || $asset_id): ?>
                <a href="index.php" class="px-2.5 py-1.5 text-xs font-medium text-red-500 hover:text-red-600 transition-colors">
                    Clear
                </a>
            <?php endif; ?>
            <?php if ($asset_id && $prefill_asset): ?>
                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 bg-blue-500/10 text-blue-500 text-[11px] font-bold rounded border border-blue-500/20">
                    <span class="material-symbols-outlined text-[13px]">filter_alt</span>
                    Asset: <?= htmlspecialchars($prefill_asset['control_id']??'Asset') ?>
                </span>
            <?php endif; ?>

            <?php if ($total_pages > 1): ?>
                <div class="ml-auto flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400">
                    <span>Page <?= $page ?> of <?= $total_pages ?></span>
                    <a href="?page=<?= max(1, $page - 1) ?><?= $page_params ?>"
                        class="p-1 rounded bg-slate-100 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-600 dark:text-slate-300 <?= $page <= 1 ? 'pointer-events-none opacity-40' : 'hover:bg-slate-200 dark:hover:bg-[#232b3d]' ?>">
                        <span class="material-symbols-outlined text-sm block">chevron_left</span>
                    </a>
                    <a href="?page=<?= min($total_pages, $page + 1) ?><?= $page_params ?>"
                        class="p-1 rounded bg-slate-100 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-600 dark:text-slate-300 <?= $page >= $total_pages ? 'pointer-events-none opacity-40' : 'hover:bg-slate-200 dark:hover:bg-[#232b3d]' ?>">
                        <span class="material-symbols-outlined text-sm block">chevron_right</span>
                    </a>
                </div>
            <?php endif; ?>
        </form>
    </div>
<?php endif; ?>

    <!-- Maintenance History Table -->
    <div id="maintenance-table-container" data-hsnm-refresh="table" class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant overflow-hidden transition-opacity duration-200">
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container dark:bg-dark-surface-container">
                        <th class="no-print px-3 py-2 w-8 text-center"><input type="checkbox" onclick="toggleAll(this)" class="rounded h-3 w-3 text-primary"></th>
                        <th class="px-3 py-2 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Date</th>
                        <th class="px-3 py-2 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Asset / Control #</th>
                        <th class="px-3 py-2 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Employee</th>
                        <th class="px-3 py-2 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Department</th>
                        <th class="px-3 py-2 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Status</th>
                        <th class="px-3 py-2 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Health Score</th>
                        <th class="px-3 py-2 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Checked By</th>
                        <th class="no-print px-3 py-2 text-[10px] font-bold text-slate-500 uppercase text-right whitespace-nowrap">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-[#232b3d]/50">
                    <?php if (empty($records)): ?>
                        <tr>
                            <td colspan="9" class="px-6 py-12 text-center text-slate-400 text-sm">
                                <div class="flex flex-col items-center justify-center gap-2">
                                    <span class="material-symbols-outlined text-4xl text-slate-300 dark:text-slate-600">build_circle</span>
                                    <p class="font-medium text-slate-700 dark:text-slate-200">No maintenance records found<?= $search ? ' matching "'.htmlspecialchars($search).'"' : '.' ?></p>
                                    <p class="text-xs text-slate-500 max-w-md"><?= $search ? 'Try adjusting your search terms or filters.' : 'Click <strong>+ Schedule PM</strong> to add one.' ?></p>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($records as $r): ?>
                        <?php
                        $st = $r['status'] ?? 'Completed';
                        $sc = match($st) {
                            'Completed'       => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/20 dark:text-emerald-400',
                            'Needs Action'    => 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-900/20 dark:text-amber-400',
                            'Critical Failure'=> 'bg-red-50 text-red-700 border-red-200 dark:bg-red-900/20 dark:text-red-400',
                            default           => 'bg-slate-100 text-slate-500 border-slate-200',
                        };
                        $score = (int)($r['performance_score'] ?? 100);
                        $bar_color = $score >= 80 ? 'bg-emerald-500' : ($score >= 50 ? 'bg-amber-500' : 'bg-red-500');
                        $score_text = $score >= 80 ? 'text-emerald-600' : ($score >= 50 ? 'text-amber-600' : 'text-red-500');
                        ?>
                        <tr class="hover:bg-slate-50 dark:hover:bg-white/5 transition-colors text-[11px]">
                            <td class="no-print px-3 py-2 text-center"><input type="checkbox" class="item-checkbox h-3 w-3 rounded text-primary" value="<?= $r['id'] ?>"></td>
                            <td class="px-3 py-2 font-mono text-slate-500 whitespace-nowrap"><?= htmlspecialchars($r['maintenance_date'] ?? '-') ?></td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <div class="font-bold text-primary"><?= htmlspecialchars($r['control_number'] ?: ($r['asset_control_id'] ?? '-')) ?></div>
                                <?php if ($r['asset_name']): ?><div class="text-[10px] text-slate-400"><?= htmlspecialchars($r['asset_name']) ?></div><?php endif; ?>
                            </td>
                            <td class="px-3 py-2 text-slate-700 dark:text-slate-300 whitespace-nowrap"><?= htmlspecialchars($r['employee_name'] ?? '-') ?></td>
                            <td class="px-3 py-2 text-slate-500 whitespace-nowrap"><?= htmlspecialchars($r['department'] ?? '-') ?></td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold border <?= $sc ?>">
                                    <span class="w-1.5 h-1.5 rounded-full bg-current"></span><?= htmlspecialchars($st) ?>
                                </span>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <div class="flex items-center gap-2">
                                    <div class="w-16 h-1.5 bg-slate-200 dark:bg-slate-700 rounded-full overflow-hidden">
                                        <div class="<?= $bar_color ?> h-full rounded-full" style="width:<?= $score ?>%"></div>
                                    </div>
                                    <span class="text-[11px] font-bold <?= $score_text ?>"><?= $score ?>%</span>
                                </div>
                            </td>
                            <td class="px-3 py-2 text-slate-500 whitespace-nowrap"><?= htmlspecialchars($r['checked_by'] ?? '-') ?></td>
                            <td class="no-print py-2.5 px-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1 text-light-outline dark:text-dark-outline">
                                    <button type="button" onclick="printSingle(<?= $r['id'] ?>)" class="p-1 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high hover:text-indigo-400 cursor-pointer" title="Print PM Checklist">
                                        <span class="material-symbols-outlined text-title-sm">print</span>
                                    </button>
                                    <button type="button" onclick='openViewModal(<?= htmlspecialchars(json_encode($r), ENT_QUOTES) ?>)' class="p-1 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high hover:text-light-primary dark:hover:text-dark-primary cursor-pointer" title="View">
                                        <span class="material-symbols-outlined text-title-sm">visibility</span>
                                    </button>
                                    <form method="POST" data-ajax-form data-ajax-confirm="Delete this maintenance record?" data-reset-on-success="false" data-close-on-success="false" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                                        <input type="hidden" name="action" value="delete_maintenance">
                                        <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                        <button type="submit" class="p-1 rounded hover:bg-light-error-container/30 dark:hover:bg-dark-error-container/30 hover:text-light-error dark:hover:text-dark-error cursor-pointer" title="Delete">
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
        <div class="px-4 py-3 border-t border-slate-200 dark:border-[#232b3d] flex items-center justify-between text-xs text-slate-400">
            <span>Showing <?= count($records) ?> of <?= number_format($total_items) ?> records</span>
            <?php if ($total_pages > 1): ?>
            <div class="flex gap-1">
                <a href="?page=<?= max(1,$page-1) ?><?= $page_params ?>" class="px-3 py-1 border border-slate-200 dark:border-[#232b3d] rounded hover:bg-slate-100 dark:hover:bg-[#232b3d] <?= $page<=1?'opacity-40 pointer-events-none':'' ?>">&#8249;</a>
                <span class="px-3 py-1 bg-primary text-white rounded"><?= $page ?></span>
                <a href="?page=<?= min($total_pages,$page+1) ?><?= $page_params ?>" class="px-3 py-1 border border-slate-200 dark:border-[#232b3d] rounded hover:bg-slate-100 dark:hover:bg-[#232b3d] <?= $page>=$total_pages?'opacity-40 pointer-events-none':'' ?>">&#8250;</a>
            </div>
            <?php endif; ?>
        </div>
    </div>
<?php if ($is_ajax) { exit; } ?>
</div>

<script>
function toggleAll(source){document.querySelectorAll('.item-checkbox').forEach(cb=>cb.checked=source.checked);}

let selectedPrintIds = [];

function printSelected(){
    const ids = (window.HSNMSelection && typeof window.HSNMSelection.getIds === 'function')
        ? window.HSNMSelection.getIds()
        : [...document.querySelectorAll('.item-checkbox:checked')].map(c => c.value);
    if (ids.length === 0) {
        alert('Please select at least one maintenance record to print.');
        return;
    }
    selectedPrintIds = ids;
    document.getElementById('printModalCount').textContent = ids.length + (ids.length === 1 ? ' record selected' : ' records selected');
    if (typeof toggleInlinePanel === 'function') toggleInlinePanel('printChecklistPanel', true, { focusSelector: '#print_modal_recommendation' });
}

function printSingle(id){
    selectedPrintIds = [id];
    document.getElementById('printModalCount').textContent = '1 record selected';
    if (typeof toggleInlinePanel === 'function') toggleInlinePanel('printChecklistPanel', true, { focusSelector: '#print_modal_recommendation' });
}

function setPrintRecomPreset(text){
    document.getElementById('print_modal_recommendation').value = text;
}

function executePrintChecklist(){
    if (selectedPrintIds.length === 0) {
        alert('Please select at least one record to print.');
        return;
    }
    const recom = document.getElementById('print_modal_recommendation').value.trim();
    let url = 'print.php?ids=' + selectedPrintIds.join(',');
    if (recom) {
        url += '&recom=' + encodeURIComponent(recom);
    }
    window.open(url, '_blank');
    if (typeof toggleInlinePanel === 'function') toggleInlinePanel('printChecklistPanel', false, { open: false });
}

function exportPdfTable(){
    const checkboxes = document.querySelectorAll('.item-checkbox:checked');
    const allRows = document.querySelectorAll('tbody tr');
    
    if (checkboxes.length === 0) {
        if (!confirm('No maintenance records selected. Do you want to export all visible records in the table to PDF?')) {
            return;
        }
        document.body.classList.remove('print-filtered');
        allRows.forEach(tr => tr.classList.remove('print-row-selected'));
    } else {
        document.body.classList.add('print-filtered');
        allRows.forEach(tr => {
            const cb = tr.querySelector('.item-checkbox');
            if (cb && cb.checked) {
                tr.classList.add('print-row-selected');
            } else {
                tr.classList.remove('print-row-selected');
            }
        });
    }

    setTimeout(() => {
        window.print();
    }, 300);
}

window.addEventListener('afterprint', () => {
    document.body.classList.remove('print-filtered');
    document.querySelectorAll('tbody tr').forEach(tr => tr.classList.remove('print-row-selected'));
});

function openViewModal(r){
    const c=document.getElementById('viewModalContent');
    const row=(label,val,cls='')=>`<div class="flex justify-between border-b border-light-outline-variant dark:border-dark-outline-variant pb-2"><span class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">${label}</span><span class="font-medium text-light-on-surface dark:text-dark-on-surface ${cls}">${val||'-'}</span></div>`;
    const score=parseInt(r.performance_score||100);
    const sc=score>=80?'text-emerald-500':score>=50?'text-amber-500':'text-red-400';
    c.innerHTML=`
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-gutter-md">
            ${row('Date',r.maintenance_date)}${row('Status',r.status)}
            ${row('Control #',r.control_number)}${row('Employee',r.employee_name)}
            ${row('Department',r.department)}${row('Health Score',score+'%',sc)}
            ${row('Checked By',r.checked_by)}${row('Verified By',r.verified_by)}
        </div>
        ${r.action_taken?`<div class="mt-3"><p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-1">Action Taken</p><p class="text-light-on-surface-variant dark:text-dark-on-surface-variant">${r.action_taken}</p></div>`:''}
        ${r.recommendation?`<div class="mt-3"><p class="font-label text-label-sm text-light-outline dark:text-dark-outline uppercase mb-1">Recommendation</p><p class="text-light-on-surface-variant dark:text-dark-on-surface-variant">${r.recommendation}</p></div>`:''}
    `;
    if(typeof toggleInlinePanel==='function') toggleInlinePanel('viewMaintenancePanel',true);
}

// ── Live Search ─────────────────────────────────────────────────────────────
(function() {
    let searchTimeout = null;
    let searchController = null;
    const searchInput = document.getElementById('searchInput');
    if (!searchInput) return;

    const form = searchInput.form || searchInput.closest('form');

    function performSearch() {
        const container = document.getElementById('maintenance-table-container');
        if (container) container.classList.add('opacity-50');

        if (searchController) {
            searchController.abort();
        }
        searchController = new AbortController();

        const formData = form ? new FormData(form) : new FormData();
        if (!form) {
            formData.set('search', searchInput.value);
        }
        const params = new URLSearchParams(formData);
        params.set('page', '1');
        params.set('ajax', '1');

        fetch(window.location.pathname + '?' + params.toString(), {
            signal: searchController.signal
        })
        .then(response => {
            if (!response.ok) throw new Error('Network response was not ok');
            return response.text();
        })
        .then(html => {
            if (html.includes('<!DOCTYPE html>')) {
                console.warn('Full page received instead of partial.');
                return;
            }

            const currentContainer = document.getElementById('maintenance-table-container');
            if (currentContainer) {
                currentContainer.outerHTML = html;
            }

            params.delete('ajax');
            const newUrl = window.location.pathname + (params.toString() ? '?' + params.toString() : '');
            window.history.replaceState({}, '', newUrl);
            document.dispatchEvent(new CustomEvent('hsnm:workspace-refreshed', { detail: { url: newUrl } }));
        })
        .catch(err => {
            if (err.name !== 'AbortError') {
                console.error('Search error:', err);
                const currentContainer = document.getElementById('maintenance-table-container');
                if (currentContainer) currentContainer.classList.remove('opacity-50');
            }
        });
    }

    searchInput.addEventListener('input', function() {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(performSearch, 300);
    });

    searchInput.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            if (this.value !== '') {
                this.value = '';
                clearTimeout(searchTimeout);
                performSearch();
            }
        }
    });

    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            clearTimeout(searchTimeout);
            performSearch();
        });
    }
})();
</script>

<!-- Print Styles for Table Export -->
<style>
@media print {
    @page {
        size: landscape;
        margin: 8mm;
    }
    body {
        background: #fff !important;
        color: #000 !important;
        zoom: 80%;
    }
    aside, .sidebar, header .no-print, .no-print,
    form, .grid, .fixed, #printChecklistModal, #viewModal, #deleteModal,
    .border-b.sticky {
        display: none !important;
    }
    body.print-filtered tbody tr:not(.print-row-selected) {
        display: none !important;
    }
    th.no-print, td.no-print,
    th:first-child, td:first-child,
    th:last-child, td:last-child {
        display: none !important;
    }
    .overflow-x-auto, .overflow-hidden, .custom-scrollbar, .rounded-2xl {
        overflow: visible !important;
        height: auto !important;
        border-radius: 0 !important;
        box-shadow: none !important;
        border: none !important;
    }
    table {
        width: 100% !important;
        border-collapse: collapse !important;
    }
    th, td {
        border: 1px solid #cbd5e1 !important;
        color: #000 !important;
        padding: 5px 8px !important;
        font-size: 10px !important;
    }
    th {
        background: #f1f5f9 !important;
        font-weight: bold !important;
    }
}
</style>
<?php require_once '../../includes/footer.php'; ?>
