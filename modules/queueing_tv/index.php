<?php
require_once '../../config.php';
requireModuleAccess('queueing_tv');

// --- Export CSV ---
// --- CSV Template Download ---
if (isset($_GET['download_template']) && $_GET['download_template'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="queueing_tv_template.csv"');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['Location', 'Department', 'Remote Status', 'Remote Link', 'Queuing Link', 'IP Address', 'Anydesk ID', 'TeamViewer ID', 'RustDesk ID', 'Password', 'Remarks']);
    fputcsv($output, ['Capiz 2F Waiting Area', 'OPD', 'Online', 'http://192.168.1.100:8080', 'http://queue.hospital.gov.ph', '192.168.1.100', '123456789', '987654321', '555666777', 'tvpass123', 'Samsung 55" Smart TV']);
    fclose($output);
    exit;
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    requireRole(['admin'], 'Administrator privileges required to export Queueing TV credentials.');
    $stmt = $pdo->query("SELECT * FROM queueing_tvs ORDER BY id ASC");
    $items = $stmt->fetchAll();

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="queueing_tv_export_' . date('Y-m-d_His') . '.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Location', 'Department', 'Remote Status', 'Remote Link', 'Queuing Link', 'IP Address', 'Anydesk ID', 'TeamViewer ID', 'RustDesk ID', 'Password', 'Remarks']);
    
    foreach ($items as $row) {
        fputcsv($output, [
            escapeCsvField($row['location']),
            escapeCsvField($row['department']),
            escapeCsvField($row['remote_status']),
            escapeCsvField($row['remote_link']),
            escapeCsvField($row['queuing_link']),
            escapeCsvField($row['ip_address']),
            escapeCsvField($row['anydesk_id']),
            escapeCsvField($row['teamviewer_id']),
            escapeCsvField($row['rustdesk_id']),
            escapeCsvField($row['password']),
            escapeCsvField($row['remarks'])
        ]);
    }
    fclose($output);
    exit;
}

// Handle CSRF and Actions
$success_msg = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error_msg = "Security validation failed. Please try again.";
    } elseif ($_POST['action'] === 'import_csv') {
        if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === 0) {
            try {
                $file = fopen($_FILES['csv_file']['tmp_name'], 'r');
                $header = fgetcsv($file); // Skip header
                $imported = 0;
                $skipped = 0;
                
                while (($row = fgetcsv($file)) !== false) {
                    if (count($row) < 11) continue;
                    
                    try {
                        $stmt = $pdo->prepare("INSERT INTO queueing_tvs (location, department, remote_status, remote_link, queuing_link, ip_address, anydesk_id, teamviewer_id, rustdesk_id, password, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([
                            $row[0] ?? '',
                            $row[1] ?? '',
                            $row[2] ?? 'No',
                            $row[3] ?? '',
                            $row[4] ?? '',
                            $row[5] ?? '',
                            $row[6] ?? '',
                            $row[7] ?? '',
                            $row[8] ?? '',
                            $row[9] ?? '',
                            $row[10] ?? ''
                        ]);
                        $imported++;
                    } catch (Exception $e) {
                        $skipped++;
                    }
                }
                fclose($file);
                
                $msg_parts = ["Imported $imported Queueing TVs"];
                if ($skipped > 0) $msg_parts[] = "$skipped failed";
                $success_msg = implode(', ', $msg_parts) . '.';
                logAudit($pdo, 'import_qtv', "Imported $imported Queueing TVs", 'queueing_tv');
                /* logChangelog($pdo, 'feature', 'Queueing TVs', "Imported CSV data", "Records: $imported"); removed */
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error importing CSV');
            }
        } else {
            $error_msg = "Please select a valid CSV file.";
        }
    } elseif ($_POST['action'] === 'add_qtv') {
        $location = $_POST['location'] ?? '';
        $department = $_POST['department'] ?? '';
        $remote_status = $_POST['remote_status'] ?? 'No';
        $remote_link = $_POST['remote_link'] ?? '';
        $queuing_link = $_POST['queuing_link'] ?? '';
        $ip_address = $_POST['ip_address'] ?? '';
        $anydesk_id = $_POST['anydesk_id'] ?? '';
        $teamviewer_id = $_POST['teamviewer_id'] ?? '';
        $rustdesk_id = $_POST['rustdesk_id'] ?? '';
        $password = $_POST['password'] ?? '';
        $remarks = $_POST['remarks'] ?? '';

        if ($location && $department) {
            try {
                $stmt = $pdo->prepare("INSERT INTO queueing_tvs (location, department, remote_status, remote_link, queuing_link, ip_address, anydesk_id, teamviewer_id, rustdesk_id, password, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$location, $department, $remote_status, $remote_link, $queuing_link, $ip_address, $anydesk_id, $teamviewer_id, $rustdesk_id, $password, $remarks]);
                $new_id = $pdo->lastInsertId();
                logAudit($pdo, 'add_qtv', "Added Queueing TV | Loc: $location | Dept: $department | IP: $ip_address", 'queueing_tv', $new_id);
                /* logChangelog($pdo, 'feature', 'Queueing TV', "Added new Queueing TV", "IP: $ip_address"); removed */
                $success_msg = "Queueing TV added successfully.";
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error adding TV');
            }
        } else {
            $error_msg = "Location and Department are required.";
        }
    } elseif ($_POST['action'] === 'edit_qtv') {
        $id = $_POST['id'] ?? 0;
        $location = $_POST['location'] ?? '';
        $department = $_POST['department'] ?? '';
        $remote_status = $_POST['remote_status'] ?? 'No';
        $remote_link = $_POST['remote_link'] ?? '';
        $queuing_link = $_POST['queuing_link'] ?? '';
        $ip_address = $_POST['ip_address'] ?? '';
        $anydesk_id = $_POST['anydesk_id'] ?? '';
        $teamviewer_id = $_POST['teamviewer_id'] ?? '';
        $rustdesk_id = $_POST['rustdesk_id'] ?? '';
        $password = $_POST['password'] ?? '';
        $remarks = $_POST['remarks'] ?? '';

        if ($id && $location && $department) {
            try {
                $stmt = $pdo->prepare("UPDATE queueing_tvs SET location=?, department=?, remote_status=?, remote_link=?, queuing_link=?, ip_address=?, anydesk_id=?, teamviewer_id=?, rustdesk_id=?, password=?, remarks=? WHERE id=?");
                $stmt->execute([$location, $department, $remote_status, $remote_link, $queuing_link, $ip_address, $anydesk_id, $teamviewer_id, $rustdesk_id, $password, $remarks, $id]);
                logAudit($pdo, 'update_qtv', "Updated Queueing TV | ID: $id | IP: $ip_address", 'queueing_tv', $id);
                /* logChangelog($pdo, 'enhancement', 'Queueing TV', "Updated Queueing TV details", "IP: $ip_address"); removed */
                $success_msg = "Queueing TV updated successfully.";
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error updating TV');
            }
        }
    } elseif ($_POST['action'] === 'delete_qtv') {
        $id = $_POST['id'] ?? 0;
        if ($id) {
            try {
                $stmt = $pdo->prepare("DELETE FROM queueing_tvs WHERE id = ?");
                $stmt->execute([$id]);
                logAudit($pdo, 'delete_qtv', "Deleted Queueing TV ID $id", 'queueing_tv', $id);
                /* logChangelog($pdo, 'bugfix', 'Queueing TV', "Removed Queueing TV", "ID: $id"); removed */
                $success_msg = "Queueing TV deleted successfully.";
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error deleting TV');
            }
        }
    }
}

$isAjaxPost = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || (isset($_POST['ajax']) && $_POST['ajax'] === '1');
if ($isAjaxPost && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $ok = empty($error_msg);
    $ttv = (int)($pdo->query("SELECT COUNT(*) FROM queueing_tvs")->fetchColumn() ?: 0);
    $arv = (int)($pdo->query("SELECT COUNT(*) FROM queueing_tvs WHERE LOWER(remote_status) = 'yes'")->fetchColumn() ?: 0);
    $nrv = (int)($pdo->query("SELECT COUNT(*) FROM queueing_tvs WHERE LOWER(remote_status) != 'yes' OR remote_status IS NULL")->fetchColumn() ?: 0);
    $locv = (int)($pdo->query("SELECT COUNT(DISTINCT location) FROM queueing_tvs WHERE location IS NOT NULL AND location != ''")->fetchColumn() ?: 0);
    $ipv = (int)($pdo->query("SELECT COUNT(*) FROM queueing_tvs WHERE ip_address IS NOT NULL AND ip_address != ''")->fetchColumn() ?: 0);
    echo json_encode([
        'ok' => $ok,
        'message' => $ok ? ($success_msg ?: 'Saved successfully.') : $error_msg,
        'stats' => [
            'total'         => $ttv,
            'active_remote' => $arv,
            'no_remote'     => $nrv,
            'locations'     => $locv,
            'with_ip'       => $ipv,
        ],
    ]);
    exit;
}

// Data fetching for UI table
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$where = "1=1";
$params = [];
if ($search) {
    $where .= " AND (ip_address ILIKE ? OR anydesk_id ILIKE ? OR remarks ILIKE ? OR location ILIKE ? OR department ILIKE ?)";
    $s = "%$search%";
    $params = [$s, $s, $s, $s, $s];
}
if ($status) {
    $where .= " AND LOWER(remote_status) = LOWER(?)";
    $params[] = $status;
}

$sort = $_GET['sort'] ?? 'id_desc';
$orderBy = "id DESC";
if ($sort === 'id_asc') $orderBy = "id ASC";
elseif ($sort === 'location') $orderBy = "location ASC";
elseif ($sort === 'dept') $orderBy = "department ASC";

$query = "SELECT * FROM queueing_tvs WHERE $where ORDER BY $orderBy";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$qtvs = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_tvs = (int)($pdo->query("SELECT COUNT(*) FROM queueing_tvs")->fetchColumn() ?: 0);
$active_remote = (int)($pdo->query("SELECT COUNT(*) FROM queueing_tvs WHERE LOWER(remote_status) = 'yes'")->fetchColumn() ?: 0);
$no_remote = (int)($pdo->query("SELECT COUNT(*) FROM queueing_tvs WHERE LOWER(remote_status) != 'yes' OR remote_status IS NULL")->fetchColumn() ?: 0);
$locations_count = (int)($pdo->query("SELECT COUNT(DISTINCT location) FROM queueing_tvs WHERE location IS NOT NULL AND location != ''")->fetchColumn() ?: 0);
$with_ip_count = (int)($pdo->query("SELECT COUNT(*) FROM queueing_tvs WHERE ip_address IS NOT NULL AND ip_address != ''")->fetchColumn() ?: 0);
?>
<?php
$page_title = "Queueing TV Inventory";
require_once '../../includes/header.php';
require_once '../../includes/sidebar.php';
?>

<!-- Print Styles -->
<style>
@media print {
    title { display: none; }
    body { background-color: white !important; margin: 0; padding: 0; color: black !important; }
    .no-print, header, aside, #mobile-topbar, #bulk-edit-bar, .hsnm-inline-panel { display: none !important; }
    #printArea { box-shadow: none !important; border: none !important; width: 100% !important; overflow: visible !important; }
    table { width: 100%; border-collapse: collapse !important; font-size: 10px !important; }
    th { background-color: #f1f5f9 !important; color: black !important; border: 1px solid #cbd5e1 !important; padding: 4px !important; }
    td { border: 1px solid #cbd5e1 !important; padding: 4px !important; color: black !important; }
    .pw-show { display: inline !important; }
    .pw-hide { display: none !important; }
    .material-symbols-outlined { display: none !important; }
    body.print-filtered tbody tr { display: none; }
    body.print-filtered tbody tr.print-row-selected { display: table-row; }
    .action-col, .checkbox-col { display: none !important; }
}
</style>

<main data-hsnm-workspace class="flex-1 min-w-0 overflow-y-auto custom-scrollbar bg-light-background dark:bg-dark-background print:overflow-visible">
    <div class="w-full max-w-[1680px] mx-auto px-gutter-md lg:px-page-margin py-gutter-lg flex flex-col gap-gutter-lg relative z-10 print:p-0 print:overflow-visible">
    <!-- Page Header -->
    <header class="flex flex-col md:flex-row md:items-center justify-between gap-gutter-md no-print">
        <div>
            <div class="flex items-center gap-gutter-sm mb-1">
                <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-light-primary dark:text-dark-primary uppercase">Display Systems</span>
            </div>
            <h1 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">Queueing TV Inventory</h1>
            <p class="font-body text-body-md text-light-outline dark:text-dark-outline mt-0.5">Manage queuing display systems, stream links, and remote access credentials.</p>
        </div>
        <div class="flex flex-wrap items-center gap-gutter-sm">
            <button type="button" onclick="toggleInlinePanel('addQtvPanel')" class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer transition-all">
                <span class="material-symbols-outlined text-title-md">add</span>
                <span>Add Queueing TV</span>
            </button>
            <button type="button" onclick="toggleInlinePanel('importQtvPanel')" class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer">
                <span class="material-symbols-outlined text-title-md text-amber-500">upload_file</span>
                <span>Import CSV</span>
            </button>
            <a href="?export=csv" class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md">
                <span class="material-symbols-outlined text-title-md text-sky-500">download</span>
                <span>Export CSV</span>
            </a>
            <button type="button" onclick="printData()" class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer">
                <span class="material-symbols-outlined text-title-md">print</span>
                <span>Print</span>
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
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Total TVs</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">tv</span>
            </div>
            <span data-kpi="total" class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($total_tvs) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Total queuing displays</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Online Remote</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">check_circle</span>
            </div>
            <span data-kpi="active_remote" class="font-headline text-headline-md tabular-nums text-light-primary dark:text-dark-primary"><?= number_format($active_remote) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Accessible remotely</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Offline / Local</span>
                <span class="material-symbols-outlined text-title-md text-light-outline dark:text-dark-outline">desktop_access_disabled</span>
            </div>
            <span data-kpi="no_remote" class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($no_remote) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Local control only</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Locations</span>
                <span class="material-symbols-outlined text-title-md text-indigo-400">location_on</span>
            </div>
            <span data-kpi="locations" class="font-headline text-headline-md tabular-nums text-indigo-400"><?= number_format($locations_count) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Active areas</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm col-span-2 sm:col-span-1">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">IP Configured</span>
                <span class="material-symbols-outlined text-title-md text-sky-500">lan</span>
            </div>
            <span data-kpi="with_ip" class="font-headline text-headline-md tabular-nums text-sky-500"><?= number_format($with_ip_count) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Network mapped</span>
        </div>
    </section>

    <?php
    $qfc = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
    $qlbl = 'font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant';
    ?>

    <!-- Inline AJAX Panel 1: Add Queueing TV -->
    <section id="addQtvPanel" data-panel-group="qtv" aria-labelledby="inline-add-qtv-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">tv</span>
                <h2 id="inline-add-qtv-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Add Queueing TV</h2>
            </div>
            <button type="button" data-close-panel="addQtvPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <span class="material-symbols-outlined text-[18px]">close</span> Close
            </button>
        </div>
        <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
        <form method="POST" data-ajax-form class="flex flex-col gap-gutter-md">
            <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
            <input type="hidden" name="action" value="add_qtv">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $qlbl ?>">Location <span class="text-light-error dark:text-dark-error">*</span></span><input type="text" name="location" required placeholder="e.g. Lobby" class="<?= $qfc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $qlbl ?>">Department <span class="text-light-error dark:text-dark-error">*</span></span><input type="text" name="department" required placeholder="e.g. OPD" class="<?= $qfc ?>"></label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $qlbl ?>">Remote Status</span>
                    <select name="remote_status" class="<?= $qfc ?> cursor-pointer"><option value="No">No</option><option value="Yes">Yes</option></select>
                </label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $qlbl ?>">IP Address</span><input type="text" name="ip_address" class="<?= $qfc ?> font-mono"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $qlbl ?>">Anydesk ID</span><input type="text" name="anydesk_id" class="<?= $qfc ?> font-mono"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $qlbl ?>">TeamViewer ID</span><input type="text" name="teamviewer_id" class="<?= $qfc ?> font-mono"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $qlbl ?>">RustDesk ID</span><input type="text" name="rustdesk_id" class="<?= $qfc ?> font-mono"></label>
                <div class="flex flex-col gap-gutter-xs">
                    <span class="<?= $qlbl ?>">Password</span>
                    <div class="relative">
                        <input type="password" name="password" id="add_qtv_pass" class="<?= $qfc ?> pr-10 font-mono">
                        <button type="button" data-toggle-password="add_qtv_pass" aria-label="Show or hide password" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer"><span class="material-symbols-outlined text-[18px]">visibility</span></button>
                    </div>
                </div>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $qlbl ?>">Remote Link</span><input type="url" name="remote_link" class="<?= $qfc ?> font-mono"></label>
                <label class="sm:col-span-2 lg:col-span-3 flex flex-col gap-gutter-xs"><span class="<?= $qlbl ?>">Queuing Link</span><input type="url" name="queuing_link" class="<?= $qfc ?> font-mono"></label>
                <label class="sm:col-span-2 lg:col-span-3 flex flex-col gap-gutter-xs"><span class="<?= $qlbl ?>">Remarks</span><textarea name="remarks" rows="2" class="<?= $qfc ?> resize-y"></textarea></label>
            </div>
            <div class="flex justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="addQtvPanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
                <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Save TV</button>
            </div>
        </form>
    </section>

    <!-- Inline AJAX Panel 2: Edit Queueing TV -->
    <section id="editQtvPanel" data-panel-group="qtv" data-inline-edit-panel aria-labelledby="inline-edit-qtv-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">edit</span>
                <h2 id="inline-edit-qtv-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Edit Queueing TV</h2>
                <span id="editQtvBadge" class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high font-mono text-body-sm text-light-primary dark:text-dark-primary"></span>
            </div>
            <button type="button" data-close-panel="editQtvPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <span class="material-symbols-outlined text-[18px]">close</span> Close
            </button>
        </div>
        <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
        <form method="POST" data-ajax-form data-reset-on-success="false" class="flex flex-col gap-gutter-md">
            <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
            <input type="hidden" name="action" value="edit_qtv">
            <input type="hidden" name="id" id="edit_id">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $qlbl ?>">Location <span class="text-light-error dark:text-dark-error">*</span></span><input type="text" name="location" id="edit_loc" required class="<?= $qfc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $qlbl ?>">Department <span class="text-light-error dark:text-dark-error">*</span></span><input type="text" name="department" id="edit_dep" required class="<?= $qfc ?>"></label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $qlbl ?>">Remote Status</span>
                    <select name="remote_status" id="edit_remote_status" class="<?= $qfc ?> cursor-pointer"><option value="No">No</option><option value="Yes">Yes</option></select>
                </label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $qlbl ?>">IP Address</span><input type="text" name="ip_address" id="edit_ip" class="<?= $qfc ?> font-mono"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $qlbl ?>">Anydesk ID</span><input type="text" name="anydesk_id" id="edit_anydesk" class="<?= $qfc ?> font-mono"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $qlbl ?>">TeamViewer ID</span><input type="text" name="teamviewer_id" id="edit_teamviewer" class="<?= $qfc ?> font-mono"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $qlbl ?>">RustDesk ID</span><input type="text" name="rustdesk_id" id="edit_rustdesk" class="<?= $qfc ?> font-mono"></label>
                <div class="flex flex-col gap-gutter-xs">
                    <span class="<?= $qlbl ?>">Password</span>
                    <div class="relative">
                        <input type="password" name="password" id="edit_password" class="<?= $qfc ?> pr-10 font-mono">
                        <button type="button" data-toggle-password="edit_password" aria-label="Show or hide password" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer"><span class="material-symbols-outlined text-[18px]">visibility</span></button>
                    </div>
                </div>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $qlbl ?>">Remote Link</span><input type="url" name="remote_link" id="edit_rlink" class="<?= $qfc ?> font-mono"></label>
                <label class="sm:col-span-2 lg:col-span-3 flex flex-col gap-gutter-xs"><span class="<?= $qlbl ?>">Queuing Link</span><input type="url" name="queuing_link" id="edit_qlink" class="<?= $qfc ?> font-mono"></label>
                <label class="sm:col-span-2 lg:col-span-3 flex flex-col gap-gutter-xs"><span class="<?= $qlbl ?>">Remarks</span><textarea name="remarks" id="edit_remarks" rows="2" class="<?= $qfc ?> resize-y"></textarea></label>
            </div>
            <div class="flex justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="editQtvPanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
                <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Update TV</button>
            </div>
        </form>
    </section>

    <!-- Inline AJAX Panel 3: Import CSV -->
    <section id="importQtvPanel" data-panel-group="qtv" aria-labelledby="inline-import-qtv-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-amber-500/60 p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-amber-500">upload_file</span>
                <h2 id="inline-import-qtv-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Import Queueing TVs (CSV)</h2>
            </div>
            <button type="button" data-close-panel="importQtvPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <span class="material-symbols-outlined text-[18px]">close</span> Close
            </button>
        </div>
        <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
        <form method="POST" enctype="multipart/form-data" data-ajax-form class="flex flex-col md:flex-row md:items-end justify-between gap-gutter-md">
            <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
            <input type="hidden" name="action" value="import_csv">
            <div class="flex-1 flex flex-col gap-gutter-xs">
                <label class="<?= $qlbl ?>">Select CSV File</label>
                <input type="file" name="csv_file" accept=".csv" required
                    class="w-full px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-sm text-light-on-surface dark:text-dark-on-surface file:mr-3 file:py-1 file:px-3 file:rounded file:border-0 file:bg-light-primary-container file:text-light-on-primary-container file:font-label file:text-label-sm">
            </div>
            <div class="flex flex-wrap items-center gap-gutter-sm shrink-0">
                <a href="?download_template=csv" class="inline-flex items-center gap-1 px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface">
                    <span class="material-symbols-outlined text-[18px] text-amber-500">download</span> Download Template
                </a>
                <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Upload &amp; Import</button>
            </div>
        </form>
    </section>

    <!-- Filter / Control Bar -->
    <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md no-print">
        <form method="GET" data-hsnm-filter-form class="flex flex-wrap items-center gap-2">
                <div class="relative flex-1 min-w-[200px]">
                    <span class="material-symbols-outlined absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm">search</span>
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search IP, AnyDesk, Location, Department..." class="w-full pl-9 pr-3 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white placeholder-slate-400 focus:outline-none focus:border-primary">
                </div>
                <select name="status" class="px-2.5 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 focus:outline-none focus:border-primary">
                    <option value="">All Status</option>
                    <option value="Yes" <?= ($status === 'Yes') ? 'selected' : '' ?>>Remote: Yes</option>
                    <option value="No" <?= ($status === 'No') ? 'selected' : '' ?>>Remote: No</option>
                </select>
                <select name="sort" class="px-2.5 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 focus:outline-none focus:border-primary">
                    <option value="id_desc" <?= ($sort === 'id_desc') ? 'selected' : '' ?>>ID (Desc)</option>
                    <option value="id_asc" <?= ($sort === 'id_asc') ? 'selected' : '' ?>>ID (Asc)</option>
                    <option value="location" <?= ($sort === 'location') ? 'selected' : '' ?>>Location</option>
                    <option value="dept" <?= ($sort === 'dept') ? 'selected' : '' ?>>Department</option>
                </select>
                <button type="submit" class="px-3.5 py-1.5 text-xs font-bold rounded-lg bg-primary hover:bg-primary-hover text-white transition-all shadow-sm">
                    Filter
                </button>
                <?php if ($search || $status || $sort !== 'id_desc'): ?>
                    <a href="index.php" class="px-2.5 py-1.5 text-xs font-medium text-red-500 hover:text-red-600 transition-colors">
                        Clear
                    </a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Table -->
        <div id="printArea" data-hsnm-refresh="table" class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant overflow-hidden print:shadow-none print:border-none">
            
            <div class="hidden print:block mb-4">
                <h1 class="text-xl font-bold text-black border-b border-black pb-2 mb-2">Queueing TV Inventory Report</h1>
                <p class="text-xs text-gray-500">Generated on <?= date('Y-m-d H:i:s') ?> | <?= $total_tvs ?> Total TVs</p>
                <?php if($search) echo "<p class='text-xs text-gray-500'>Filtered by Search: " . htmlspecialchars($search) . "</p>"; ?>
            </div>

            <div class="overflow-x-auto custom-scrollbar print:overflow-visible">
                <table class="w-full text-left border-collapse whitespace-nowrap min-w-[1200px]" id="responsiveTable">
                    <thead>
                        <tr class="bg-light-surface-container dark:bg-dark-surface-container border-b border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">
                            <th class="p-4 w-12 text-center checkbox-col no-print">
                                <div class="flex items-center justify-center">
                                    <input type="checkbox" id="selectAll" onclick="toggleAllChecks(this)" class="w-4 h-4 text-primary bg-slate-100 border-slate-300 rounded focus:ring-primary dark:bg-[#101622] dark:border-[#232b3d] transition-shadow cursor-pointer">
                                </div>
                            </th>
                            <th class="p-4" style="width:120px">Location</th>
                            <th class="p-4" style="width:120px">Department</th>
                            <th class="p-4">Remote Status</th>
                            <th class="p-4">Remote Link</th>
                            <th class="p-4">Queuing Link</th>
                            <th class="p-4">IP Address</th>
                            <th class="p-4">AnyDesk ID</th>
                            <th class="p-4">TeamViewer ID</th>
                            <th class="p-4">RustDesk ID</th>
                            <th class="p-4">Password</th>
                            <th class="p-4">Remarks</th>
                            <th class="p-4 text-center action-col no-print">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="text-sm">
                        <?php if (empty($qtvs)): ?>
                            <tr><td colspan="12" class="p-8 text-center text-slate-500 dark:text-slate-400">No queueing TVs found matching your search.</td></tr>
                        <?php else: ?>
                            <?php foreach ($qtvs as $tv): ?>
                                <tr class="border-b border-slate-100 dark:border-[#232b3d]/50 hover:bg-slate-50 dark:hover:bg-[#1e2636]/50 transition-colors" data-item='<?= htmlspecialchars(json_encode($tv), ENT_QUOTES, "UTF-8") ?>'>
                                    <td class="p-4 text-center checkbox-col no-print">
                                        <div class="flex items-center justify-center">
                                            <input type="checkbox" value="<?= $tv['id'] ?>" class="item-checkbox w-4 h-4 text-primary bg-slate-100 border-slate-300 rounded focus:ring-primary dark:bg-[#101622] dark:border-[#232b3d] transition-shadow cursor-pointer">
                                        </div>
                                    </td>
                                    <td class="p-4 text-slate-900 dark:text-slate-200 font-medium"><?= htmlspecialchars($tv['location'] ?? '-') ?></td>
                                    <td class="p-4 text-slate-600 dark:text-slate-400"><?= htmlspecialchars($tv['department'] ?? '-') ?></td>
                                    <td class="p-4">
                                        <?php if(strtolower($tv['remote_status']) == 'yes'): ?>
                                            <span class="px-2 py-1 bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400 rounded text-xs font-bold print:border print:border-black print:text-black">Yes</span>
                                        <?php else: ?>
                                            <span class="px-2 py-1 bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400 rounded text-xs font-bold print:border print:border-black print:text-black">No</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-4 text-xs font-mono text-blue-500">
                                        <?php if($tv['remote_link'] && isValidHttpUrl($tv['remote_link'])): ?>
                                            <a href="<?= safeHref($tv['remote_link']) ?>" target="_blank" rel="noopener noreferrer" class="hover:underline"><?= htmlspecialchars($tv['remote_link']) ?></a>
                                        <?php elseif($tv['remote_link']): ?>
                                            <span class="text-slate-500"><?= htmlspecialchars($tv['remote_link']) ?></span>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-4 text-xs font-mono text-blue-500">
                                        <?php if($tv['queuing_link'] && isValidHttpUrl($tv['queuing_link'])): ?>
                                            <a href="<?= safeHref($tv['queuing_link']) ?>" target="_blank" rel="noopener noreferrer" class="hover:underline"><?= htmlspecialchars($tv['queuing_link']) ?></a>
                                        <?php elseif($tv['queuing_link']): ?>
                                            <span class="text-slate-500"><?= htmlspecialchars($tv['queuing_link']) ?></span>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-4 text-slate-600 dark:text-slate-400 font-mono"><?= htmlspecialchars($tv['ip_address']) ?></td>
                                    <td class="p-4 text-slate-600 dark:text-slate-400"><?= htmlspecialchars($tv['anydesk_id']) ?></td>
                                    <td class="p-4 text-slate-600 dark:text-slate-400"><?= htmlspecialchars($tv['teamviewer_id']) ?></td>
                                    <td class="p-4 text-slate-600 dark:text-slate-400"><?= htmlspecialchars($tv['rustdesk_id']) ?></td>
                                    <td class="p-4 text-slate-600 dark:text-slate-400">
                                        <div class="relative inline-flex items-center group cursor-pointer" onclick="this.querySelector('.pw-hide').classList.toggle('hidden'); this.querySelector('.pw-show').classList.toggle('hidden');">
                                            <span class="pw-hide tracking-[0.2em] font-bold text-slate-400">••••••••</span>
                                            <span class="pw-show hidden font-mono"><?= htmlspecialchars($tv['password'] ?: 'N/A') ?></span>
                                            <span class="material-symbols-outlined text-[14px] text-slate-300 ml-2 group-hover:text-primary transition-colors">visibility</span>
                                        </div>
                                    </td>
                                    <td class="p-4"><div class="max-w-[200px] truncate text-slate-500" title="<?= htmlspecialchars($tv['remarks'] ?? '') ?>"><?= htmlspecialchars($tv['remarks'] ?? '-') ?></div></td>
                                    <td class="p-4 text-center action-col no-print">
                                        <div class="inline-flex items-center justify-center gap-1 text-light-outline dark:text-dark-outline">
                                            <button type="button" onclick='editQTV(<?= json_encode($tv, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>)' title="Edit Queueing TV" class="p-1.5 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high hover:text-light-primary dark:hover:text-dark-primary cursor-pointer"><span class="material-symbols-outlined text-title-sm">edit</span></button>
                                            <form method="POST" data-ajax-form data-ajax-confirm="Delete Queueing TV <?= htmlspecialchars($tv['location'] ?: ('#' . $tv['id']), ENT_QUOTES) ?>?" data-reset-on-success="false" data-close-on-success="false" class="inline">
                                                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                                                <input type="hidden" name="action" value="delete_qtv">
                                                <input type="hidden" name="id" value="<?= $tv['id'] ?>">
                                                <button type="submit" title="Delete Queueing TV" class="p-1.5 rounded hover:bg-light-error-container/30 dark:hover:bg-dark-error-container/30 hover:text-light-error dark:hover:text-dark-error cursor-pointer"><span class="material-symbols-outlined text-title-sm">delete</span></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

</div>
<script>
    function editQTV(tv){
        document.getElementById('edit_id').value = tv.id;
        const badge = document.getElementById('editQtvBadge');
        if (badge) badge.textContent = (tv.location || 'TV') + ' #' + tv.id;
        document.getElementById('edit_loc').value = tv.location || '';
        document.getElementById('edit_dep').value = tv.department || '';
        document.getElementById('edit_remote_status').value = tv.remote_status || 'No';
        document.getElementById('edit_ip').value = tv.ip_address || '';
        document.getElementById('edit_qlink').value = tv.queuing_link || '';
        document.getElementById('edit_rlink').value = tv.remote_link || '';
        document.getElementById('edit_anydesk').value = tv.anydesk_id || '';
        document.getElementById('edit_teamviewer').value = tv.teamviewer_id || '';
        document.getElementById('edit_rustdesk').value = tv.rustdesk_id || '';
        document.getElementById('edit_password').value = tv.password || '';
        document.getElementById('edit_remarks').value = tv.remarks || '';
        if (typeof toggleInlinePanel === 'function') {
            toggleInlinePanel('editQtvPanel', true, { focusSelector: '#edit_loc', resetDirtyFromCurrent: true });
        }
    }
    window.openEditModal = editQTV;

    function toggleAllChecks(source) {
        let checkboxes = document.querySelectorAll('.item-checkbox');
        for(let i=0; i<checkboxes.length; i++) {
            checkboxes[i].checked = source.checked;
        }
    }

    function printData() {
        const checkboxes = document.querySelectorAll('.item-checkbox:checked');
        const rows = document.querySelectorAll('tbody tr');

        if (checkboxes.length > 0 && checkboxes.length < rows.length) {
            document.body.classList.add('print-filtered');
            rows.forEach(tr => {
                const cb = tr.querySelector('.item-checkbox');
                if (cb && cb.checked) {
                    tr.classList.add('print-row-selected');
                } else {
                    tr.classList.remove('print-row-selected');
                }
            });
        } else {
            document.body.classList.remove('print-filtered');
            rows.forEach(tr => tr.classList.remove('print-row-selected'));
        }

        setTimeout(() => {
            window.print();
        }, 100);
    }
</script>
<?php require_once '../../includes/footer.php'; ?>
