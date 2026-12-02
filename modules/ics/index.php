<?php
require_once '../../config.php';
requireLogin();

// Handle CSV Export
// --- CSV Template Download ---
if (isset($_GET['download_template']) && $_GET['download_template'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ics_template.csv"');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['ICS No.', 'RIS No.', 'Inventory Item No.', 'User Accountable', 'Department', 'Model', 'Serial Number', 'Item Code', 'PO#', 'IAR', 'Price', 'Date Acquired', 'Supplier', 'Date Issued', 'Remarks']);
    fputcsv($output, ['ICS-2026-001', 'RIS-001', 'ITEM-001', 'Juan Dela Cruz', 'Accounting', 'Lenovo ThinkCentre M70q', 'SN98765432', 'CODE-01', 'PO-1001', 'IAR-1001', '35000.00', '2026-01-10', 'Tech Solutions Inc.', '2026-01-15', 'Issued in good condition']);
    fclose($output);
    exit;
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $stmt = $pdo->query("SELECT * FROM ics_inventory ORDER BY id ASC");
    $items = $stmt->fetchAll();

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="ics_inventory_export_' . date('Y-m-d_His') . '.csv"');

    $output = fopen('php://output', 'w');
    fputcsv($output, ['ICS No.', 'RIS No.', 'Inventory Item No.', 'User Accountable', 'Department', 'Model', 'Serial Number', 'Item Code', 'PO#', 'IAR', 'Price', 'Date Acquired', 'Supplier', 'Date Issued', 'Remarks']);

    foreach ($items as $item) {
        fputcsv($output, [
            escapeCsvField($item['ics_no']),
            escapeCsvField($item['ris_no'] ?? ''),
            escapeCsvField($item['inventory_item_no']),
            escapeCsvField($item['user_accountable']),
            escapeCsvField($item['department']),
            escapeCsvField($item['model']),
            escapeCsvField($item['serial_number']),
            escapeCsvField($item['item_code']),
            escapeCsvField($item['po_number']),
            escapeCsvField($item['iar']),
            $item['price'] ?? '',
            $item['date_acquired'] ?? '',
            escapeCsvField($item['supplier']),
            $item['date_issued'] ?? '',
            escapeCsvField($item['remarks'] ?? '')
        ]);
    }

    fclose($output);
    exit;
}

// --- Handle Actions ---
$success_msg = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error_msg = "Security validation failed. Please refresh and try again.";
    } elseif ($_POST['action'] === 'import_csv') {
        if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === 0) {
            try {
                $file = fopen($_FILES['csv_file']['tmp_name'], 'r');
                $header = fgetcsv($file); // Skip header row
                $imported = 0;
                $duplicates = 0;
                $errors = [];

                while (($row = fgetcsv($file)) !== false) {
                    if (count($row) < 2)
                        continue;

                    $ics_no = trim($row[0] ?? '');
                    $ris_no = trim($row[1] ?? '');
                    $inventory_item_no = trim($row[2] ?? '');
                    $user_accountable = trim($row[3] ?? '');
                    $department = trim($row[4] ?? '');
                    $model = trim($row[5] ?? '');
                    $serial_number = trim($row[6] ?? '');
                    $item_code = trim($row[7] ?? '');
                    $po_number = trim($row[8] ?? '');
                    $iar = trim($row[9] ?? '');
                    $price = !empty($row[10]) ? (float) $row[10] : 0;
                    $date_acquired = !empty($row[11]) ? trim($row[11]) : null;
                    $supplier = trim($row[12] ?? '');
                    $date_issued = !empty($row[13]) ? trim($row[13]) : null;
                    $remarks = trim($row[14] ?? '');

                    // Duplicate check on ICS No
                    if (!empty($ics_no)) {
                        $chk = $pdo->prepare("SELECT COUNT(*) FROM ics_inventory WHERE ics_no = ?");
                        $chk->execute([$ics_no]);
                        if ($chk->fetchColumn() > 0) {
                            $duplicates++;
                            continue;
                        }
                    }

                    try {
                        $stmt = $pdo->prepare("INSERT INTO ics_inventory (ics_no, ris_no, user_accountable, department, model, serial_number, item_code, inventory_item_no, po_number, iar, price, date_acquired, date_issued, supplier, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$ics_no, $ris_no, $user_accountable, $department, $model, $serial_number, $item_code, $inventory_item_no, $po_number, $iar, $price, $date_acquired, $date_issued, $supplier, $remarks]);
                        $imported++;
                    } catch (Exception $e) {
                        $errors[] = "Row " . ($imported + $duplicates + 1) . ": " . $e->getMessage();
                    }
                }

                fclose($file);

                $msg_parts = ["Imported $imported ICS items"];
                if ($duplicates > 0)
                    $msg_parts[] = "$duplicates duplicates skipped";
                if (!empty($errors))
                    $msg_parts[] = count($errors) . " failed";

                $success_msg = implode(", ", $msg_parts) . ".";
                logAudit($pdo, 'import_ics', "Imported $imported ICS items (Skipped $duplicates)", 'ics', null);
            } catch (Exception $e) {
                $error_msg = "Error importing CSV: " . $e->getMessage();
            }
        }
    } elseif ($_POST['action'] === 'add_ics') {
        // Collect fields
        $ics_no = $_POST['ics_no'] ?? '';
        $ris_no = $_POST['ris_no'] ?? '';
        $user_accountable = $_POST['user_accountable'] ?? '';
        $department = $_POST['department'] ?? '';
        $model = $_POST['model'] ?? '';
        $serial_number = $_POST['serial_number'] ?? '';
        $item_code = $_POST['item_code'] ?? '';
        $inventory_item_no = $_POST['inventory_item_no'] ?? '';
        $po_number = $_POST['po_number'] ?? '';
        $iar = $_POST['iar'] ?? '';
        $price = $_POST['price'] ?? 0;
        $date_acquired = $_POST['date_acquired'] ?? null;
        if (empty($date_acquired))
            $date_acquired = null;
        $date_issued = $_POST['date_issued'] ?? null;
        if (empty($date_issued))
            $date_issued = null;
        $supplier = $_POST['supplier'] ?? '';
        $remarks = $_POST['remarks'] ?? '';

        // Check for duplicate ICS No
        $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM ics_inventory WHERE ics_no = ?");
        $checkStmt->execute([$ics_no]);
        if ($checkStmt->fetchColumn() > 0) {
            $error_msg = "Error: ICS No. '$ics_no' already exists.";
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO ics_inventory (ics_no, ris_no, user_accountable, department, model, serial_number, item_code, inventory_item_no, po_number, iar, price, date_acquired, date_issued, supplier, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$ics_no, $ris_no, $user_accountable, $department, $model, $serial_number, $item_code, $inventory_item_no, $po_number, $iar, $price, $date_acquired, $date_issued, $supplier, $remarks]);
                $new_ics_id = $pdo->lastInsertId();
                $add_detail = "Added ICS | ICS No: $ics_no | RIS No: $ris_no | User: $user_accountable | Dept: $department | Model: $model | S/N: $serial_number | Item Code: $item_code | Inv Item No: $inventory_item_no | PO#: $po_number | IAR: $iar | Price: $price | Supplier: $supplier";
                if ($remarks)
                    $add_detail .= " | Remarks: $remarks";
                logAudit($pdo, 'add_ics', $add_detail, 'ics', $new_ics_id);
                /* logChangelog($pdo, 'feature', 'ICS Inventory', "Added ICS: $ics_no ($model)", "User: $user_accountable | Dept: $department | S/N: $serial_number"); removed */
                $success_msg = "ICS Item added successfully.";
            } catch (Exception $e) {
                $error_msg = "Error adding item: " . $e->getMessage();
            }
        }

    } elseif ($_POST['action'] === 'edit_ics') {
        $id = $_POST['id'] ?? 0;
        $ics_no = $_POST['ics_no'] ?? '';
        $ris_no = $_POST['ris_no'] ?? '';
        $user_accountable = $_POST['user_accountable'] ?? '';
        $department = $_POST['department'] ?? '';
        $model = $_POST['model'] ?? '';
        $serial_number = $_POST['serial_number'] ?? '';
        $item_code = $_POST['item_code'] ?? '';
        $inventory_item_no = $_POST['inventory_item_no'] ?? '';
        $po_number = $_POST['po_number'] ?? '';
        $iar = $_POST['iar'] ?? '';
        $price = $_POST['price'] ?? 0;
        $date_acquired = $_POST['date_acquired'] ?? null;
        if (empty($date_acquired))
            $date_acquired = null;
        $date_issued = $_POST['date_issued'] ?? null;
        if (empty($date_issued))
            $date_issued = null;
        $supplier = $_POST['supplier'] ?? '';
        $remarks = $_POST['remarks'] ?? '';

        if ($id) {
            // Check for duplicate ICS No (excluding current ID)
            $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM ics_inventory WHERE ics_no = ? AND id != ?");
            $checkStmt->execute([$ics_no, $id]);
            if ($checkStmt->fetchColumn() > 0) {
                $error_msg = "Error: ICS No. '$ics_no' already exists.";
            } else {
                try {
                    // Snapshot old record for field-level diff
                    $snap_ics = $pdo->prepare("SELECT * FROM ics_inventory WHERE id = ?");
                    $snap_ics->execute([$id]);
                    $old_ics = $snap_ics->fetch(PDO::FETCH_ASSOC) ?: [];

                    $stmt = $pdo->prepare("UPDATE ics_inventory SET ics_no=?, ris_no=?, user_accountable=?, department=?, model=?, serial_number=?, item_code=?, inventory_item_no=?, po_number=?, iar=?, price=?, date_acquired=?, date_issued=?, supplier=?, remarks=? WHERE id=?");
                    $stmt->execute([$ics_no, $ris_no, $user_accountable, $department, $model, $serial_number, $item_code, $inventory_item_no, $po_number, $iar, $price, $date_acquired, $date_issued, $supplier, $remarks, $id]);

                    $ics_labels = [
                        'ics_no' => 'ICS No', 'ris_no' => 'RIS No', 'user_accountable' => 'User',
                        'department' => 'Department', 'model' => 'Model', 'serial_number' => 'Serial',
                        'item_code' => 'Item Code', 'inventory_item_no' => 'Inv Item No',
                        'po_number' => 'PO #', 'iar' => 'IAR', 'price' => 'Price',
                        'date_acquired' => 'Date Acquired', 'date_issued' => 'Date Issued',
                        'supplier' => 'Supplier', 'remarks' => 'Remarks',
                    ];
                    $new_ics = [
                        'ics_no' => $ics_no, 'ris_no' => $ris_no, 'user_accountable' => $user_accountable,
                        'department' => $department, 'model' => $model, 'serial_number' => $serial_number,
                        'item_code' => $item_code, 'inventory_item_no' => $inventory_item_no,
                        'po_number' => $po_number, 'iar' => $iar, 'price' => $price,
                        'date_acquired' => $date_acquired, 'date_issued' => $date_issued,
                        'supplier' => $supplier, 'remarks' => $remarks,
                    ];
                    $ics_changes = [];
                    foreach ($ics_labels as $f => $lbl) {
                        $o = trim((string)($old_ics[$f] ?? '')); $n = trim((string)($new_ics[$f] ?? ''));
                        if ($o !== $n) $ics_changes[] = "{$lbl}: \"{$o}\" → \"{$n}\"";
                    }
                    $upd_detail = empty($ics_changes)
                        ? "Updated ICS (no field changes) | ID: $id | ICS No: $ics_no"
                        : "Updated ICS | ICS No: $ics_no | " . implode(' | ', $ics_changes);
                    logAudit($pdo, 'update_ics', $upd_detail, 'ics', $id);
                    /* logChangelog removed */
                    $success_msg = "ICS Item updated successfully.";

                } catch (Exception $e) {
                    $error_msg = "Error updating item: " . $e->getMessage();
                }
            }
        }
    } elseif ($_POST['action'] === 'delete_ics') {
        $id = $_POST['id'] ?? 0;
        if ($id) {
            try {
                $snap = $pdo->prepare("SELECT * FROM ics_inventory WHERE id = ?");
                $snap->execute([$id]);
                $del_ics = $snap->fetch(PDO::FETCH_ASSOC);
                $del_detail = "Deleted ICS Item ID $id";
                if ($del_ics) {
                    $del_detail = "Deleted ICS | ID: $id | ICS No: {$del_ics['ics_no']} | RIS No: {$del_ics['ris_no']} | User: {$del_ics['user_accountable']} | Dept: {$del_ics['department']} | Model: {$del_ics['model']} | S/N: {$del_ics['serial_number']} | Item Code: {$del_ics['item_code']} | PO#: {$del_ics['po_number']} | IAR: {$del_ics['iar']} | Supplier: {$del_ics['supplier']}";
                    if ($del_ics['remarks'])
                        $del_detail .= " | Remarks: {$del_ics['remarks']}";
                }
                $stmt = $pdo->prepare("DELETE FROM ics_inventory WHERE id = ?");
                $stmt->execute([$id]);
                logAudit($pdo, 'delete_ics', $del_detail, 'ics', $id);
                /* if ($del_ics) logChangelog($pdo, 'bugfix', 'ICS Inventory', "Removed ICS: ...", ...); removed — data changes not tracked in changelog */
                $success_msg = "ICS Item deleted successfully.";
            } catch (Exception $e) {
                $error_msg = "Error deleting item: " . $e->getMessage();
            }
        }
    }
}

$isAjaxPost = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || (isset($_POST['ajax']) && $_POST['ajax'] === '1');
if ($isAjaxPost && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $ok = empty($error_msg);
    $t_i = (int)($pdo->query("SELECT COUNT(*) FROM ics_inventory")->fetchColumn() ?: 0);
    $v_i = (float)($pdo->query("SELECT COALESCE(SUM(price), 0) FROM ics_inventory")->fetchColumn() ?: 0);
    $u_i = (int)($pdo->query("SELECT COUNT(DISTINCT user_accountable) FROM ics_inventory WHERE user_accountable IS NOT NULL AND user_accountable != ''")->fetchColumn() ?: 0);
    $d_i = (int)($pdo->query("SELECT COUNT(DISTINCT department) FROM ics_inventory WHERE department IS NOT NULL AND department != ''")->fetchColumn() ?: 0);
    $s_i = (int)($pdo->query("SELECT COUNT(DISTINCT supplier) FROM ics_inventory WHERE supplier IS NOT NULL AND supplier != ''")->fetchColumn() ?: 0);
    echo json_encode([
        'ok' => $ok,
        'message' => $ok ? ($success_msg ?: 'Saved successfully.') : $error_msg,
        'stats' => [
            'total'     => $t_i,
            'valuation' => '₱' . number_format($v_i, 2),
            'users'     => $u_i,
            'depts'     => $d_i,
            'suppliers' => $s_i,
        ],
    ]);
    exit;
}

// --- Filtering & Sorting ---
$search_term = $_GET['search'] ?? '';
$sort_by = $_GET['sort'] ?? 'id_desc';

$where_clauses = ["1=1"];
$params = [];

if ($search_term) {
    $where_clauses[] = "(ics_no ILIKE ? OR user_accountable ILIKE ? OR department ILIKE ? OR model ILIKE ? OR serial_number ILIKE ? OR item_code ILIKE ? OR inventory_item_no ILIKE ? OR po_number ILIKE ? OR iar ILIKE ? OR supplier ILIKE ?)";
    $term = "%$search_term%";
    for ($i = 0; $i < 10; $i++)
        $params[] = $term;
}

$where_sql = implode(' AND ', $where_clauses);

// System-wide summary stats
$total_ics = (int)($pdo->query("SELECT COUNT(*) FROM ics_inventory")->fetchColumn() ?: 0);
$total_val = (float)($pdo->query("SELECT COALESCE(SUM(price), 0) FROM ics_inventory")->fetchColumn() ?: 0);
$total_users = (int)($pdo->query("SELECT COUNT(DISTINCT user_accountable) FROM ics_inventory WHERE user_accountable IS NOT NULL AND user_accountable != ''")->fetchColumn() ?: 0);
$total_depts = (int)($pdo->query("SELECT COUNT(DISTINCT department) FROM ics_inventory WHERE department IS NOT NULL AND department != ''")->fetchColumn() ?: 0);
$total_suppliers = (int)($pdo->query("SELECT COUNT(DISTINCT supplier) FROM ics_inventory WHERE supplier IS NOT NULL AND supplier != ''")->fetchColumn() ?: 0);

$order_by = "id DESC";
switch ($sort_by) {
    case 'date_asc':
        $order_by = "date_acquired ASC";
        break;
    case 'date_desc':
        $order_by = "date_acquired DESC";
        break;
    case 'user_asc':
        $order_by = "user_accountable ASC";
        break;
    case 'user_desc':
        $order_by = "user_accountable DESC";
        break;
}

// --- Pagination ---
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
if ($page < 1)
    $page = 1;
$is_ajax = isset($_GET['ajax']);
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
if ($page < 1)
    $page = 1;
$limit_param = $_GET['limit'] ?? '15';
$limit = ($limit_param === 'all') ? 999999 : (int) $limit_param;
$offset = ($page - 1) * $limit;

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM ics_inventory WHERE $where_sql");
$count_stmt->execute($params);
$total_items = $count_stmt->fetchColumn();
$total_pages = ceil($total_items / $limit);

$sql = "SELECT t.*, last_edit.username AS last_edited_by, last_edit.created_at AS last_edited_at
    FROM ics_inventory t
    LEFT JOIN LATERAL (
        SELECT u.username, al.created_at
        FROM audit_logs al
        LEFT JOIN users u ON al.user_id = u.id
        WHERE al.resource_type = 'ics' AND al.resource_id::text = t.id::text
        ORDER BY al.created_at DESC
        LIMIT 1
    ) last_edit ON true
    WHERE $where_sql ORDER BY $order_by LIMIT $limit OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$ics_items = $stmt->fetchAll();

$page_title = "ICS Inventory";
if (!$is_ajax) {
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
                    <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-light-primary dark:text-dark-primary uppercase">Equipment &amp; Property</span>
                </div>
                <h1 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">ICS Inventory</h1>
                <p class="font-body text-body-md text-light-outline dark:text-dark-outline mt-0.5">Inventory Custodian Slip management and property accountability records.</p>
            </div>
            <div class="no-print flex flex-wrap items-center gap-gutter-sm">
                <button type="button" onclick="toggleInlinePanel('addIcsPanel')"
                    class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer transition-all">
                    <span class="material-symbols-outlined text-title-md">add</span>
                    <span>Add ICS</span>
                </button>
                <button type="button" onclick="toggleInlinePanel('importIcsPanel')"
                    class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer">
                    <span class="material-symbols-outlined text-title-md text-amber-500">upload_file</span>
                    <span>Import CSV</span>
                </button>
                <a href="?export=csv"
                    class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md">
                    <span class="material-symbols-outlined text-title-md text-sky-500">download</span>
                    <span>Export CSV</span>
                </a>
                <button type="button" onclick="printForm()"
                    class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer">
                    <span class="material-symbols-outlined text-title-md">description</span>
                    <span>Print Form</span>
                </button>
                <button type="button" onclick="printData()"
                    class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer">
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
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Total Items</span>
                    <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">inventory_2</span>
                </div>
                <span data-kpi="total" class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($total_ics) ?></span>
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Total custodian slips</span>
            </div>
            <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
                <div class="flex items-center justify-between">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Valuation</span>
                    <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">payments</span>
                </div>
                <span data-kpi="valuation" class="font-headline text-headline-md tabular-nums text-light-primary dark:text-dark-primary">₱<?= number_format($total_val, 2) ?></span>
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Total recorded value</span>
            </div>
            <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
                <div class="flex items-center justify-between">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Accountable Users</span>
                    <span class="material-symbols-outlined text-title-md text-amber-500">badge</span>
                </div>
                <span data-kpi="users" class="font-headline text-headline-md tabular-nums text-amber-500"><?= number_format($total_users) ?></span>
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Personnel assigned</span>
            </div>
            <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
                <div class="flex items-center justify-between">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Departments</span>
                    <span class="material-symbols-outlined text-title-md text-indigo-400">corporate_fare</span>
                </div>
                <span data-kpi="depts" class="font-headline text-headline-md tabular-nums text-indigo-400"><?= number_format($total_depts) ?></span>
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Active divisions</span>
            </div>
            <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm col-span-2 sm:col-span-1">
                <div class="flex items-center justify-between">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Suppliers</span>
                    <span class="material-symbols-outlined text-title-md text-sky-500">local_shipping</span>
                </div>
                <span data-kpi="suppliers" class="font-headline text-headline-md tabular-nums text-sky-500"><?= number_format($total_suppliers) ?></span>
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Vendor partners</span>
            </div>
        </section>

        <?php
        $ifc = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
        $ifcm = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-mono text-mono-md tabular-nums text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
        $ilbl = 'font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant';
        ?>

        <!-- Inline AJAX Panel 1: Add ICS -->
        <section id="addIcsPanel" data-panel-group="ics" aria-labelledby="inline-add-ics-heading"
            class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
            <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
                <div class="flex items-center gap-gutter-sm">
                    <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">add_circle</span>
                    <h2 id="inline-add-ics-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Add ICS Item</h2>
                </div>
                <button type="button" data-close-panel="addIcsPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                    <span class="material-symbols-outlined text-[18px]">close</span> Close
                </button>
            </div>
            <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
            <form method="POST" data-ajax-form class="flex flex-col gap-gutter-md">
                <?= getCsrfInput() ?>
                <input type="hidden" name="action" value="add_ics">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-gutter-md">
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">ICS No.</span><input type="text" name="ics_no" placeholder="ICS-2026-001" class="<?= $ifcm ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">RIS No.</span><input type="text" name="ris_no" placeholder="RIS-001" class="<?= $ifcm ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Inventory Item No.</span><input type="text" name="inventory_item_no" placeholder="ITEM-001" class="<?= $ifcm ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">User Accountable <span class="text-light-error dark:text-dark-error">*</span></span><input type="text" name="user_accountable" required class="<?= $ifc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Department</span><input type="text" name="department" class="<?= $ifc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Model</span><input type="text" name="model" class="<?= $ifc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Serial Number</span><input type="text" name="serial_number" class="<?= $ifcm ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Item Code</span><input type="text" name="item_code" class="<?= $ifcm ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">PO#</span><input type="text" name="po_number" class="<?= $ifcm ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">IAR</span><input type="text" name="iar" class="<?= $ifcm ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Price</span><input type="number" step="0.01" name="price" class="<?= $ifcm ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Supplier</span><input type="text" name="supplier" class="<?= $ifc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Date Acquired</span><input type="date" name="date_acquired" class="<?= $ifc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Date Issued</span><input type="date" name="date_issued" class="<?= $ifc ?>"></label>
                    <label class="sm:col-span-2 flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Remarks</span><input type="text" name="remarks" class="<?= $ifc ?>"></label>
                </div>
                <div class="flex justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                    <button type="button" data-close-panel="addIcsPanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
                    <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Save Item</button>
                </div>
            </form>
        </section>

        <!-- Inline AJAX Panel 2: Edit ICS -->
        <section id="editIcsPanel" data-panel-group="ics" data-inline-edit-panel aria-labelledby="inline-edit-ics-heading"
            class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
            <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
                <div class="flex items-center gap-gutter-sm">
                    <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">edit</span>
                    <h2 id="inline-edit-ics-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Edit ICS Item</h2>
                    <span id="editIcsBadge" class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high font-mono text-body-sm text-light-primary dark:text-dark-primary"></span>
                </div>
                <button type="button" data-close-panel="editIcsPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                    <span class="material-symbols-outlined text-[18px]">close</span> Close
                </button>
            </div>
            <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
            <form method="POST" data-ajax-form data-reset-on-success="false" class="flex flex-col gap-gutter-md">
                <?= getCsrfInput() ?>
                <input type="hidden" name="action" value="edit_ics">
                <input type="hidden" name="id" id="edit_id">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-gutter-md">
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">ICS No.</span><input type="text" name="ics_no" id="edit_ics_no" class="<?= $ifcm ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">RIS No.</span><input type="text" name="ris_no" id="edit_ris_no" class="<?= $ifcm ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Inventory Item No.</span><input type="text" name="inventory_item_no" id="edit_inventory_item_no" class="<?= $ifcm ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">User Accountable <span class="text-light-error dark:text-dark-error">*</span></span><input type="text" name="user_accountable" id="edit_user_accountable" required class="<?= $ifc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Department</span><input type="text" name="department" id="edit_department" class="<?= $ifc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Model</span><input type="text" name="model" id="edit_model" class="<?= $ifc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Serial Number</span><input type="text" name="serial_number" id="edit_serial_number" class="<?= $ifcm ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Item Code</span><input type="text" name="item_code" id="edit_item_code" class="<?= $ifcm ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">PO#</span><input type="text" name="po_number" id="edit_po_number" class="<?= $ifcm ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">IAR</span><input type="text" name="iar" id="edit_iar" class="<?= $ifcm ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Price</span><input type="number" step="0.01" name="price" id="edit_price" class="<?= $ifcm ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Supplier</span><input type="text" name="supplier" id="edit_supplier" class="<?= $ifc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Date Acquired</span><input type="date" name="date_acquired" id="edit_date_acquired" class="<?= $ifc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Date Issued</span><input type="date" name="date_issued" id="edit_date_issued" class="<?= $ifc ?>"></label>
                    <label class="sm:col-span-2 flex flex-col gap-gutter-xs"><span class="<?= $ilbl ?>">Remarks</span><input type="text" name="remarks" id="edit_remarks" class="<?= $ifc ?>"></label>
                </div>
                <div class="flex justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                    <button type="button" data-close-panel="editIcsPanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
                    <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Save Changes</button>
                </div>
            </form>
        </section>

        <!-- Inline AJAX Panel 3: Import CSV -->
        <section id="importIcsPanel" data-panel-group="ics" aria-labelledby="inline-import-ics-heading"
            class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-amber-500/60 p-gutter-lg">
            <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
                <div class="flex items-center gap-gutter-sm">
                    <span class="material-symbols-outlined text-title-md text-amber-500">upload_file</span>
                    <h2 id="inline-import-ics-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Import ICS Items (CSV)</h2>
                </div>
                <button type="button" data-close-panel="importIcsPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                    <span class="material-symbols-outlined text-[18px]">close</span> Close
                </button>
            </div>
            <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
            <form method="POST" enctype="multipart/form-data" data-ajax-form class="flex flex-col md:flex-row md:items-end justify-between gap-gutter-md">
                <?= getCsrfInput() ?>
                <input type="hidden" name="action" value="import_csv">
                <div class="flex-1 flex flex-col gap-gutter-xs">
                    <label class="<?= $ilbl ?>">Select CSV File</label>
                    <input type="file" name="csv_file" accept=".csv" required
                        class="w-full px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-sm text-light-on-surface dark:text-dark-on-surface file:mr-3 file:py-1 file:px-3 file:rounded file:border-0 file:bg-light-primary-container file:text-light-on-primary-container file:font-label file:text-label-sm">
                    <p class="font-body text-body-sm text-light-outline dark:text-dark-outline">Standard 15-column ICS CSV format; existing ICS numbers update automatically.</p>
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
            <form method="GET" class="flex flex-wrap items-center gap-2">
                <div class="relative flex-1 min-w-[200px]">
                    <span class="material-symbols-outlined absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm">search</span>
                    <input type="text" name="search" id="searchInput" value="<?= htmlspecialchars($search_term) ?>" placeholder="Search ICS No, User, Dept, Model, S/N, Item No..." class="w-full pl-9 pr-3 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white placeholder-slate-400 focus:outline-none focus:border-primary">
                </div>
                <select name="sort" class="px-2.5 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 focus:outline-none focus:border-primary">
                    <option value="id_desc" <?= $sort_by === 'id_desc' ? 'selected' : '' ?>>Newest First</option>
                    <option value="date_desc" <?= $sort_by === 'date_desc' ? 'selected' : '' ?>>Date (Newest)</option>
                    <option value="date_asc" <?= $sort_by === 'date_asc' ? 'selected' : '' ?>>Date (Oldest)</option>
                    <option value="user_asc" <?= $sort_by === 'user_asc' ? 'selected' : '' ?>>User (A-Z)</option>
                </select>
                <select name="limit" class="px-2.5 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 focus:outline-none focus:border-primary">
                    <option value="15" <?= $limit_param == '15' ? 'selected' : '' ?>>15</option>
                    <option value="50" <?= $limit_param == '50' ? 'selected' : '' ?>>50</option>
                    <option value="100" <?= $limit_param == '100' ? 'selected' : '' ?>>100</option>
                    <option value="all" <?= $limit_param == 'all' ? 'selected' : '' ?>>All</option>
                </select>
                <button type="submit" class="px-3.5 py-1.5 text-xs font-bold rounded-lg bg-primary hover:bg-primary-hover text-white transition-all shadow-sm">
                    Filter
                </button>
                <?php if ($search_term || $sort_by !== 'id_desc' || $limit_param !== '15'): ?>
                    <a href="index.php" class="px-2.5 py-1.5 text-xs font-medium text-red-500 hover:text-red-600 transition-colors">
                        Clear
                    </a>
                <?php endif; ?>

                <?php if ($total_pages > 1): ?>
                    <div class="ml-auto flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400">
                        <span>Page <?= $page ?> of <?= $total_pages ?></span>
                        <a href="?page=<?= max(1, $page - 1) ?>&search=<?= urlencode($search_term) ?>&limit=<?= $limit ?>&sort=<?= $sort_by ?>"
                            class="p-1 rounded bg-slate-100 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-600 dark:text-slate-300 <?= $page <= 1 ? 'pointer-events-none opacity-40' : 'hover:bg-slate-200 dark:hover:bg-[#232b3d]' ?>">
                            <span class="material-symbols-outlined text-sm block">chevron_left</span>
                        </a>
                        <a href="?page=<?= min($total_pages, $page + 1) ?>&search=<?= urlencode($search_term) ?>&limit=<?= $limit ?>&sort=<?= $sort_by ?>"
                            class="p-1 rounded bg-slate-100 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-600 dark:text-slate-300 <?= $page >= $total_pages ? 'pointer-events-none opacity-40' : 'hover:bg-slate-200 dark:hover:bg-[#232b3d]' ?>">
                            <span class="material-symbols-outlined text-sm block">chevron_right</span>
                        </a>
                    </div>
                <?php endif; ?>
            </form>
        </div>

        <!-- Table -->
    <?php endif; ?>

    <div id="ics-table-container" data-hsnm-refresh="table"
        class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant overflow-hidden transition-opacity duration-200">
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-light-surface-container dark:bg-dark-surface-container border-b border-light-outline-variant dark:border-dark-outline-variant">
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase w-10 text-center">
                            <input type="checkbox" onclick="toggleAll(this)"
                                class="rounded border-slate-300 dark:border-[#232b3d] text-primary focus:ring-primary h-4 w-4 bg-slate-50 dark:bg-[#1a2130]">
                        </th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">ICS
                            No.</th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">RIS
                            No.</th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                            Inventory
                            Item No.</th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">User
                            Accountable</th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                            Department</th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Model
                        </th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                            Serial Number</th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Item
                            Code</th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                            PO#</th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                            IAR</th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Price
                        </th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Date
                            Acquired</th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                            Supplier</th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Date
                            Issued</th>
                        <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                            Remarks</th>
                        <th class="no-print px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Last Edited By</th>
                        <th
                            class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase text-right whitespace-nowrap">
                            Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#232b3d]/50">
                    <?php if (empty($ics_items)): ?>
                        <tr>
                            <td colspan="18" class="px-6 py-12 text-center text-slate-500">No ICS items found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($ics_items as $item): ?>
                            <tr class="hover:bg-white/5 transition-colors text-xs" data-item='<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>'>
                                <td class="px-4 py-3 text-center">
                                    <input type="checkbox"
                                        class="item-checkbox rounded border-slate-300 dark:border-[#232b3d] text-primary focus:ring-primary h-4 w-4 bg-slate-50 dark:bg-[#1a2130]">
                                </td>
                                <td class="px-4 py-3 font-medium text-slate-900 dark:text-white whitespace-nowrap">
                                    <a href="#" onclick='openEditModal(<?= json_encode($item) ?>)'
                                        class="text-primary hover:underline font-bold">
                                        <?= htmlspecialchars($item['ics_no'] ?: '-') ?>
                                    </a>
                                </td>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                    <?= htmlspecialchars($item['ris_no'] ?: '-') ?>
                                </td>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-400">
                                    <?= htmlspecialchars($item['inventory_item_no'] ?: '-') ?>
                                </td>
                                <td class="px-4 py-3 text-slate-700 dark:text-slate-300">
                                    <?= htmlspecialchars($item['user_accountable'] ?: '-') ?>
                                </td>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-400">
                                    <?= htmlspecialchars($item['department'] ?: '-') ?>
                                </td>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-400">
                                    <?= htmlspecialchars($item['model'] ?: '-') ?>
                                </td>
                                <td class="px-4 py-3 font-mono text-slate-600 dark:text-slate-400">
                                    <?= htmlspecialchars($item['serial_number'] ?: '-') ?>
                                </td>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-400">
                                    <?= htmlspecialchars($item['item_code'] ?: '-') ?>
                                </td>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-400">
                                    <?= htmlspecialchars($item['po_number'] ?: '-') ?>
                                </td>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-400">
                                    <?= htmlspecialchars($item['iar'] ?: '-') ?>
                                </td>
                                <td class="px-4 py-3 text-slate-700 dark:text-slate-300">
                                    <?= $item['price'] ? number_format($item['price'], 2) : '-' ?>
                                </td>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-400">
                                    <?= htmlspecialchars($item['date_acquired'] ?: '-') ?>
                                </td>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-400">
                                    <?= htmlspecialchars($item['supplier'] ?: '-') ?>
                                </td>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-400">
                                    <?= htmlspecialchars($item['date_issued'] ?: '-') ?>
                                </td>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-400">
                                    <?= htmlspecialchars($item['remarks'] ?: '-') ?>
                                </td>
                                <td class="no-print px-4 py-3 whitespace-nowrap">
                                    <?php if (!empty($item['last_edited_by'])): ?>
                                        <div class="text-[10px] font-semibold text-slate-700 dark:text-slate-300"><?= htmlspecialchars($item['last_edited_by']) ?></div>
                                        <div class="text-[9px] text-slate-400"><?= date('M d, Y H:i', strtotime($item['last_edited_at'])) ?></div>
                                    <?php else: ?>
                                        <span class="text-slate-400 text-[10px]">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="no-print py-2.5 px-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1 text-light-outline dark:text-dark-outline">
                                        <button type="button" onclick='openEditModal(<?= htmlspecialchars(json_encode($item), ENT_QUOTES) ?>)' title="Edit ICS"
                                            class="p-1 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high hover:text-light-primary dark:hover:text-dark-primary cursor-pointer">
                                            <span class="material-symbols-outlined text-title-sm">edit</span>
                                        </button>
                                        <form method="POST" data-ajax-form data-ajax-confirm="Delete ICS item <?= htmlspecialchars($item['ics_no'] ?: ('#' . $item['id']), ENT_QUOTES) ?>?" data-reset-on-success="false" data-close-on-success="false" class="inline">
                                            <?= getCsrfInput() ?>
                                            <input type="hidden" name="action" value="delete_ics">
                                            <input type="hidden" name="id" value="<?= $item['id'] ?>">
                                            <button type="submit" title="Delete ICS" class="p-1 rounded hover:bg-light-error-container/30 dark:hover:bg-dark-error-container/30 hover:text-light-error dark:hover:text-dark-error cursor-pointer">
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
    </div>
    <?php if (!$is_ajax): ?>
    </div>

    <script>


        function openEditModal(item) {
            document.getElementById('edit_id').value = item.id;
            const badge = document.getElementById('editIcsBadge');
            if (badge) badge.textContent = item.ics_no || ('ID #' + item.id);
            document.getElementById('edit_ics_no').value = item.ics_no || '';
            document.getElementById('edit_ris_no').value = item.ris_no || '';
            document.getElementById('edit_inventory_item_no').value = item.inventory_item_no || '';
            document.getElementById('edit_user_accountable').value = item.user_accountable || '';
            document.getElementById('edit_department').value = item.department || '';
            document.getElementById('edit_model').value = item.model || '';
            document.getElementById('edit_serial_number').value = item.serial_number || '';
            document.getElementById('edit_item_code').value = item.item_code || '';
            document.getElementById('edit_po_number').value = item.po_number || '';
            document.getElementById('edit_iar').value = item.iar || '';
            document.getElementById('edit_price').value = item.price || '';
            document.getElementById('edit_date_acquired').value = item.date_acquired || '';
            document.getElementById('edit_date_issued').value = item.date_issued || '';
            document.getElementById('edit_supplier').value = item.supplier || '';
            document.getElementById('edit_remarks').value = item.remarks || '';

            if (typeof toggleInlinePanel === 'function') {
                toggleInlinePanel('editIcsPanel', true, { focusSelector: '#edit_ics_no', resetDirtyFromCurrent: true });
            }
        }

        function toggleAll(source) {
            const checkboxes = document.querySelectorAll('.item-checkbox');
            for (let i = 0; i < checkboxes.length; i++) {
                checkboxes[i].checked = source.checked;
            }
        }

        function printData() {
            // Filter rows based on selection
            const checkboxes = document.querySelectorAll('.item-checkbox:checked');
            const rows = document.querySelectorAll('tbody tr');

            if (checkboxes.length > 0 && checkboxes.length < rows.length) {
                // Some selected - hide unselected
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
                // None or All selected - show all
                document.body.classList.remove('print-filtered');
                rows.forEach(tr => tr.classList.remove('print-row-selected'));
            }

            // Wait for DOM updates then print
            setTimeout(() => {
                window.print();
            }, 100);
        }

        function printForm() {
            const checkboxes = document.querySelectorAll('.item-checkbox:checked');
            if (checkboxes.length === 0) {
                alert('Please select at least one item to print the form.');
                return;
            }

            let ids = [];
            checkboxes.forEach(cb => {
                // Find the closest tr and get the ID from the delete form or edit button
                // But wait, the checkbox doesn't directly store the ID.
                // Let's rely on the row's data.
                // Actually, the edit button has the full item json, but that's hard to get from here.
                // Easier: Add a data-id attribute to the checkbox or the row.
                // Let's use the delete form's input which is in the same row.
                const row = cb.closest('tr');
                const idInput = row.querySelector('input[name="id"]');
                if (idInput) {
                    ids.push(idInput.value);
                }
            });

            if (ids.length > 0) {
                const url = 'print_form.php?ids=' + ids.join(',');
                window.open(url, '_blank');
            }
        }

        // Live Search Logic
        const searchInput = document.getElementById('searchInput');
        let searchTimeout;

        if (searchInput) {
            searchInput.addEventListener('input', function () {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                    const query = this.value;
                    const container = document.getElementById('ics-table-container');
                    if (container) container.classList.add('opacity-50');

                    const searchParams = new URLSearchParams(window.location.search);
                    if (query) {
                        searchParams.set('search', query);
                    } else {
                        searchParams.delete('search');
                    }
                    searchParams.set('page', '1'); // Reset to page 1
                    searchParams.set('ajax', '1');

                    fetch(window.location.pathname + '?' + searchParams.toString())
                        .then(response => response.text())
                        .then(html => {
                            if (html.includes('<!DOCTYPE html>')) {
                                console.warn('Full page received. Reloading...');
                                // return;
                            }

                            const currentContainer = document.getElementById('ics-table-container');
                            if (currentContainer) {
                                currentContainer.outerHTML = html;
                            }

                            searchParams.delete('ajax');
                            window.history.replaceState({}, '', '?' + searchParams.toString());
                        })
                        .catch(error => {
                            console.error('Error:', error);
                            if (container) container.classList.remove('opacity-50');
                        });
                }, 300);
            });
        }
    </script>

    <style>
        @media print {
            .no-print {
                display: none !important;
            }

            aside,
            .sidebar {
                display: none !important;
            }

            .overflow-x-auto,
            .overflow-hidden,
            .custom-scrollbar,
            .rounded-2xl {
                overflow: visible !important;
                height: auto !important;
                border-radius: 0 !important;
                box-shadow: none !important;
            }

            header .flex.items-center.gap-3 {
                display: none !important;
            }

            /* Hide stats, control bar, etc */
            .grid.grid-cols-1.md\:grid-cols-2.gap-4.mb-8 {
                display: none !important;
            }

            .mb-6.flex.gap-3 {
                display: none !important;
            }

            .px-6.py-4.border-t {
                display: none !important;
            }

            /* Hide Action Column and Checkbox Column */
            th:first-child,
            td:first-child {
                display: none !important;
            }

            th:last-child,
            td:last-child {
                display: none !important;
            }

            body {
                background: white !important;
                color: black !important;
            }

            .p-8 {
                padding: 0 !important;
            }

            header h2,
            header p {
                color: black !important;
            }

            table {
                width: 100% !important;
                border-collapse: collapse !important;
            }

            th,
            td {
                border: 1px solid #ddd !important;
                color: black !important;
                padding: 8px !important;
            }

            thead tr {
                background-color: #f1f5f9 !important;
                -webkit-print-color-adjust: exact;
            }

            /* Handle filtered printing */
            body.print-filtered tbody tr:not(.print-row-selected) {
                display: none !important;
            }
        }
    </style>



    <?php require_once '../../includes/footer.php'; ?>
<?php endif; ?>
