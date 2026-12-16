<?php
require_once '../../config.php';
requireModuleAccess('office');

// --- CSV Export (Admin only — contains product keys and account passwords) ---
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    requireRole(['admin'], 'Administrator privileges required to export MS Office license credentials.');
    $stmt = $pdo->query("SELECT * FROM office_licenses ORDER BY id ASC");
    $items = $stmt->fetchAll();

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="office_licenses_' . date('Y-m-d_His') . '.csv"');

    $output = fopen('php://output', 'w');
    fputcsv($output, ['Control Number', 'Department', 'MS Office Version', 'Product Key', 'Email', 'Password', 'Remarks', 'Created At']);

    foreach ($items as $item) {
        fputcsv($output, [
            escapeCsvField($item['control_number']),
            escapeCsvField($item['department']),
            escapeCsvField($item['ms_office_version']),
            escapeCsvField($item['product_key']),
            escapeCsvField($item['email']),
            escapeCsvField($item['password']),
            escapeCsvField($item['remarks']),
            escapeCsvField($item['created_at'])
        ]);
    }
    fclose($output);
    exit;
}

// --- Action Handling ---
$success_msg = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error_msg = "Security validation failed.";
    } elseif ($_POST['action'] === 'sync_from_computers') {
        // Bulk UPSERT: pull ms_office_version + department from computers INTO office_licenses
        try {
            $upd = 0;
            $ins = 0;

            // Step 1 — Update existing office_licenses rows where control_number matches
            $update_sql = "
                UPDATE office_licenses ol
                SET ms_office_version = TRIM(c.microsoft_office),
                    department        = TRIM(c.department)
                FROM computers c
                WHERE TRIM(LOWER(ol.control_number)) = TRIM(LOWER(c.control_number))
                  AND c.microsoft_office IS NOT NULL
                  AND TRIM(c.microsoft_office) <> ''
            ";
            $upd = (int)$pdo->exec($update_sql);

            // Step 2 — Insert new rows for computers that have MS Office but NO office_licenses record yet
            $insert_sql = "
                INSERT INTO office_licenses (control_number, department, ms_office_version, email, remarks)
                SELECT
                    TRIM(c.control_number),
                    TRIM(c.department),
                    TRIM(c.microsoft_office),
                    COALESCE(TRIM(c.ms_office_email), ''),
                    'Auto-synced from Computer Inventory'
                FROM computers c
                LEFT JOIN office_licenses ol
                    ON TRIM(LOWER(ol.control_number)) = TRIM(LOWER(c.control_number))
                WHERE ol.id IS NULL
                  AND c.microsoft_office IS NOT NULL
                  AND TRIM(c.microsoft_office) <> ''
                  AND c.control_number IS NOT NULL
                  AND TRIM(c.control_number) <> ''
            ";
            $ins = (int)$pdo->exec($insert_sql);

            $total = $upd + $ins;
            logAudit($pdo, 'sync_office', "Bulk sync from Computer Inventory — $upd updated, $ins inserted", 'sync');
            /* logChangelog($pdo, 'enhancement', 'MS Office Licenses', 'Sync MS Office Versions from Computer Inventory',
                "..."); removed — data changes not tracked in changelog */

            $success_msg = "Sync complete! $upd record(s) updated, $ins new record(s) created — $total total affected.";
        } catch (Exception $e) {
            $error_msg = hsnmSafeError($e, 'Sync failed');
        }

    } elseif ($_POST['action'] === 'add_license') {
        $control_num = $_POST['control_number'] ?? '';
        $dept = $_POST['department'] ?? '';
        $ver = $_POST['ms_office_version'] ?? '';
        $key = $_POST['product_key'] ?? '';
        $email = $_POST['email'] ?? '';
        $pass = $_POST['password'] ?? '';
        $remarks = $_POST['remarks'] ?? '';

        try {
            $stmt = $pdo->prepare("INSERT INTO office_licenses (control_number, department, ms_office_version, product_key, email, password, remarks) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$control_num, $dept, $ver, $key, $email, $pass, $remarks]);
            $new_lic_id = $pdo->lastInsertId();
            $add_lic_detail = "Added Office License | Control #: $control_num | Dept: $dept | Version: $ver | Email: $email";
            if ($remarks)
                $add_lic_detail .= " | Remarks: $remarks";
            logAudit($pdo, 'add_license', $add_lic_detail, 'office', $new_lic_id);
            $success_msg = "License added successfully.";

            // Sync email AND ms_office_version back to Computer Inventory
            try {
                $sync_stmt = $pdo->prepare("UPDATE computers SET ms_office_email = ?, microsoft_office = ? WHERE control_number = ?");
                $sync_stmt->execute([$email, $ver, $control_num]);
                $synced = $sync_stmt->rowCount();
                if ($synced > 0) {
                    logAudit($pdo, 'sync_email', "Synced email + MS Office version to $synced computer(s) for $control_num", 'sync');
                }
            } catch (Exception $sync_e) {
                error_log("Email sync failed: " . $sync_e->getMessage());
            }
        } catch (Exception $e) {
            $error_msg = hsnmSafeError($e, 'Error adding license');
        }

    } elseif ($_POST['action'] === 'edit_license') {
        $id = $_POST['id'] ?? 0;
        $control_num = $_POST['control_number'] ?? '';
        $dept = $_POST['department'] ?? '';
        $ver = $_POST['ms_office_version'] ?? '';
        $key = $_POST['product_key'] ?? '';
        $email = $_POST['email'] ?? '';
        $pass = $_POST['password'] ?? '';
        $remarks = $_POST['remarks'] ?? '';

        if ($id) {
            try {
                // Snapshot old record for field-level diff
                $snap_ol = $pdo->prepare("SELECT * FROM office_licenses WHERE id = ?");
                $snap_ol->execute([$id]);
                $old_ol = $snap_ol->fetch(PDO::FETCH_ASSOC) ?: [];

                $stmt = $pdo->prepare("UPDATE office_licenses SET control_number=?, department=?, ms_office_version=?, product_key=?, email=?, password=?, remarks=? WHERE id=?");
                $stmt->execute([$control_num, $dept, $ver, $key, $email, $pass, $remarks, $id]);

                $ol_labels = [
                    'control_number' => 'Control #', 'department' => 'Department',
                    'ms_office_version' => 'Version', 'product_key' => 'Product Key',
                    'email' => 'Email', 'remarks' => 'Remarks',
                ];
                $new_ol = [
                    'control_number' => $control_num, 'department' => $dept,
                    'ms_office_version' => $ver, 'product_key' => $key,
                    'email' => $email, 'remarks' => $remarks,
                ];
                $ol_changes = [];
                foreach ($ol_labels as $f => $lbl) {
                    $o = trim((string)($old_ol[$f] ?? '')); $n = trim((string)($new_ol[$f] ?? ''));
                    if ($o !== $n) $ol_changes[] = "{$lbl}: \"{$o}\" → \"{$n}\"";
                }
                $upd_lic_detail = empty($ol_changes)
                    ? "Updated Office License (no field changes) | ID: $id | Control #: $control_num"
                    : "Updated Office License | Control #: $control_num | " . implode(' | ', $ol_changes);
                logAudit($pdo, 'update_license', $upd_lic_detail, 'office', $id);
                $success_msg = "License updated successfully.";


                // Sync email AND ms_office_version back to Computer Inventory
                try {
                    $sync_stmt = $pdo->prepare("UPDATE computers SET ms_office_email = ?, microsoft_office = ? WHERE control_number = ?");
                    $sync_stmt->execute([$email, $ver, $control_num]);
                    $synced = $sync_stmt->rowCount();
                    if ($synced > 0) {
                        logAudit($pdo, 'sync_email', "Synced email + MS Office version to $synced computer(s) for $control_num", 'sync');
                    }
                } catch (Exception $sync_e) {
                    error_log("Email sync failed: " . $sync_e->getMessage());
                }
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error updating license');
            }
        }
    } elseif ($_POST['action'] === 'delete_license') {
        $id = $_POST['id'] ?? 0;
        if ($id) {
            try {
                $snap = $pdo->prepare("SELECT * FROM office_licenses WHERE id = ?");
                $snap->execute([$id]);
                $del_lic = $snap->fetch(PDO::FETCH_ASSOC);
                $del_lic_detail = "Deleted Office License ID $id";
                if ($del_lic) {
                    $del_lic_detail = "Deleted Office License | ID: $id | Control #: {$del_lic['control_number']} | Dept: {$del_lic['department']} | Version: {$del_lic['ms_office_version']} | Email: {$del_lic['email']}";
                    if ($del_lic['remarks'])
                        $del_lic_detail .= " | Remarks: {$del_lic['remarks']}";
                }
                $stmt = $pdo->prepare("DELETE FROM office_licenses WHERE id = ?");
                $stmt->execute([$id]);
                logAudit($pdo, 'delete_license', $del_lic_detail, 'office', $id);
                $success_msg = "License deleted successfully.";
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error deleting license');
            }
        }
    }
}

$isAjaxPost = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || (isset($_POST['ajax']) && $_POST['ajax'] === '1');
if ($isAjaxPost && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $ok = empty($error_msg);
    $tl = (int)($pdo->query("SELECT COUNT(*) FROM office_licenses")->fetchColumn() ?: 0);
    $wk = (int)($pdo->query("SELECT COUNT(*) FROM office_licenses WHERE product_key IS NOT NULL AND product_key != ''")->fetchColumn() ?: 0);
    $we = (int)($pdo->query("SELECT COUNT(*) FROM office_licenses WHERE email IS NOT NULL AND email != ''")->fetchColumn() ?: 0);
    $uv = (int)($pdo->query("SELECT COUNT(DISTINCT ms_office_version) FROM office_licenses WHERE ms_office_version IS NOT NULL AND ms_office_version != ''")->fetchColumn() ?: 0);
    $ud = (int)($pdo->query("SELECT COUNT(DISTINCT department) FROM office_licenses WHERE department IS NOT NULL AND department != ''")->fetchColumn() ?: 0);
    echo json_encode([
        'ok' => $ok,
        'message' => $ok ? ($success_msg ?: 'Saved successfully.') : $error_msg,
        'stats' => [
            'total'       => $tl,
            'with_keys'   => $wk,
            'with_emails' => $we,
            'versions'    => $uv,
            'depts'       => $ud,
        ],
    ]);
    exit;
}

// --- Data Fetching & Search ---
$search_term = $_GET['search'] ?? '';
$version_filter = $_GET['version'] ?? '';
$sort_by = $_GET['sort'] ?? 'id_desc';

$where_clauses = ["1=1"];
$params = [];

if ($search_term) {
    $where_clauses[] = "(control_number ILIKE ? OR department ILIKE ? OR ms_office_version ILIKE ? OR product_key ILIKE ? OR email ILIKE ? OR password ILIKE ? OR remarks ILIKE ?)";
    $term = "%$search_term%";
    $params = [$term, $term, $term, $term, $term, $term, $term];
}
if ($version_filter) {
    $where_clauses[] = "ms_office_version = ?";
    $params[] = $version_filter;
}

$where_sql = implode(' AND ', $where_clauses);

// System-wide stats
$total_licenses = (int)($pdo->query("SELECT COUNT(*) FROM office_licenses")->fetchColumn() ?: 0);
$with_keys = (int)($pdo->query("SELECT COUNT(*) FROM office_licenses WHERE product_key IS NOT NULL AND product_key != ''")->fetchColumn() ?: 0);
$with_emails = (int)($pdo->query("SELECT COUNT(*) FROM office_licenses WHERE email IS NOT NULL AND email != ''")->fetchColumn() ?: 0);
$unique_versions = (int)($pdo->query("SELECT COUNT(DISTINCT ms_office_version) FROM office_licenses WHERE ms_office_version IS NOT NULL AND ms_office_version != ''")->fetchColumn() ?: 0);
$unique_depts = (int)($pdo->query("SELECT COUNT(DISTINCT department) FROM office_licenses WHERE department IS NOT NULL AND department != ''")->fetchColumn() ?: 0);

$versions_list = $pdo->query("SELECT DISTINCT ms_office_version FROM office_licenses WHERE ms_office_version IS NOT NULL AND ms_office_version != '' ORDER BY ms_office_version")->fetchAll(PDO::FETCH_COLUMN);

// Sorting
$order_by = "id DESC"; // Default
switch ($sort_by) {
    case 'id_asc':
        $order_by = "id ASC";
        break;
    case 'control_asc':
        $order_by = "control_number ASC";
        break;
    case 'control_desc':
        $order_by = "control_number DESC";
        break;
    case 'dept_asc':
        $order_by = "department ASC";
        break;
    case 'dept_desc':
        $order_by = "department DESC";
        break;
    case 'id_desc':
    default:
        $order_by = "id DESC";
        break;
}

// Pagination
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
if ($page < 1)
    $page = 1;

$limit_param = $_GET['limit'] ?? '15';
$limit = ($limit_param === 'all') ? 999999 : (int) $limit_param;
$offset = ($page - 1) * $limit;

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM office_licenses WHERE $where_sql");
$count_stmt->execute($params);
$total_items = $count_stmt->fetchColumn();
$total_pages = ceil($total_items / $limit);

$stmt = $pdo->prepare("SELECT t.*, last_edit.username AS last_edited_by, last_edit.created_at AS last_edited_at
    FROM office_licenses t
    LEFT JOIN LATERAL (
        SELECT u.username, al.created_at
        FROM audit_logs al
        LEFT JOIN users u ON al.user_id = u.id
        WHERE al.resource_type = 'office' AND al.resource_id::text = t.id::text
        ORDER BY al.created_at DESC
        LIMIT 1
    ) last_edit ON true
    WHERE $where_sql ORDER BY $order_by LIMIT $limit OFFSET $offset");
$stmt->execute($params);
$licenses = $stmt->fetchAll();

// AJAX Search Handler
if (isset($_GET['ajax_search'])) {
    if (empty($licenses)) {
        echo '<tr><td colspan="7" class="px-6 py-12 text-center text-slate-500">No licenses found.</td></tr>';
    } else {
        foreach ($licenses as $item) {
            $json_item = htmlspecialchars(json_encode($item), ENT_QUOTES, 'UTF-8');
            $control = htmlspecialchars($item['control_number']);
            $dept = htmlspecialchars($item['department']);
            $ver = htmlspecialchars($item['ms_office_version']);
            $key = htmlspecialchars($item['product_key']);
            $email = htmlspecialchars($item['email']);
            $pass = htmlspecialchars($item['password']);
            $csrf = getCsrfInput();

            echo "
            <tr class='hover:bg-white/5 transition-colors text-[11px]' data-item='$json_item'>
                <td class='px-2 py-1 text-center'>
                    <input type='checkbox' value='{$item['id']}' class='item-checkbox rounded border-slate-300 dark:border-[#232b3d] text-primary focus:ring-primary h-4 w-4 bg-slate-50 dark:bg-[#1a2130]'>
                </td>
                <td class='px-2 py-1 font-mono text-slate-900 dark:text-white cursor-pointer hover:bg-primary/10 hover:text-primary transition-colors'
                    onclick='openEditModal($json_item)'
                    title='Click to edit'>
                    $control
                </td>
                <td class='px-2 py-1 text-slate-600 dark:text-slate-400'>$dept</td>
                <td class='px-2 py-1 text-slate-600 dark:text-slate-400'>$ver</td>
                <td class='px-2 py-1 text-slate-600 dark:text-slate-400 font-mono'>$key</td>
                <td class='px-2 py-1 text-slate-600 dark:text-slate-400'>$email</td>
                <td class='px-2 py-1 text-slate-600 dark:text-slate-400 font-mono'>$pass</td>
                <td class='px-2 py-1 text-right flex items-center justify-end gap-1'>
                    <button onclick='openEditModal($json_item)' class='p-1 hover:bg-primary/10 hover:text-primary text-slate-500 rounded-lg'>
                        <span class='material-symbols-outlined text-[18px]'>edit</span>
                    </button>
                    <form method='POST' onsubmit=\"return confirm('Delete this license?');\">
                        $csrf
                        <input type='hidden' name='action' value='delete_license'>
                        <input type='hidden' name='id' value='{$item['id']}'>
                        <button class='p-1 hover:bg-red-500/10 hover:text-red-500 text-slate-500 rounded-lg'>
                            <span class='material-symbols-outlined text-[18px]'>delete</span>
                        </button>
                    </form>
                </td>
            </tr>";
        }
    }
    exit;
}

$page_title = "MS Office Licenses";
require_once '../../includes/header.php';
require_once '../../includes/sidebar.php';
?>

<main data-hsnm-workspace class="flex-1 min-w-0 overflow-y-auto custom-scrollbar bg-light-background dark:bg-dark-background print:overflow-visible">
    <div class="w-full max-w-[1680px] mx-auto px-gutter-md lg:px-page-margin py-gutter-lg flex flex-col gap-gutter-lg relative z-10">
    <!-- Page Header -->
    <header class="flex flex-col md:flex-row md:items-center justify-between gap-gutter-md no-print">
        <div>
            <div class="flex items-center gap-gutter-sm mb-1">
                <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-light-primary dark:text-dark-primary uppercase">License Management</span>
            </div>
            <h1 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">MS Office Licenses</h1>
            <p class="font-body text-body-md text-light-outline dark:text-dark-outline mt-0.5">Manage Microsoft Office product keys, accounts, and version activations.</p>
        </div>
        <div class="no-print flex flex-wrap items-center gap-gutter-sm">
            <button type="button" onclick="toggleInlinePanel('addLicensePanel')"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer transition-all">
                <span class="material-symbols-outlined text-title-md">add</span>
                <span>Add License</span>
            </button>
            <form method="POST" data-ajax-form data-ajax-confirm="Sync MS Office versions from Computer Inventory into all matching license records?" data-reset-on-success="false" data-close-on-success="false" class="inline">
                <?= getCsrfInput() ?>
                <input type="hidden" name="action" value="sync_from_computers">
                <button type="submit"
                    class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer">
                    <span class="material-symbols-outlined text-title-md text-violet-400">sync</span>
                    <span>Sync from Computers</span>
                </button>
            </form>
            <a href="?export=csv"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md">
                <span class="material-symbols-outlined text-title-md text-sky-500">download</span>
                <span>Export CSV</span>
            </a>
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
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Total Licenses</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">workspace_premium</span>
            </div>
            <span data-kpi="total" class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($total_licenses) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Total registered licenses</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Product Keys</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">vpn_key</span>
            </div>
            <span data-kpi="with_keys" class="font-headline text-headline-md tabular-nums text-light-primary dark:text-dark-primary"><?= number_format($with_keys) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Keys registered</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Account Emails</span>
                <span class="material-symbols-outlined text-title-md text-amber-500">mail</span>
            </div>
            <span data-kpi="with_emails" class="font-headline text-headline-md tabular-nums text-amber-500"><?= number_format($with_emails) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Active accounts linked</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Versions</span>
                <span class="material-symbols-outlined text-title-md text-indigo-400">app_registration</span>
            </div>
            <span data-kpi="versions" class="font-headline text-headline-md tabular-nums text-indigo-400"><?= number_format($unique_versions) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Distinct editions</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm col-span-2 sm:col-span-1">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Departments</span>
                <span class="material-symbols-outlined text-title-md text-sky-500">corporate_fare</span>
            </div>
            <span data-kpi="depts" class="font-headline text-headline-md tabular-nums text-sky-500"><?= number_format($unique_depts) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Covered divisions</span>
        </div>
    </section>

    <?php
    $ofc = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
    $olbl = 'font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant';
    ?>

    <!-- Inline AJAX Panel 1: Add License -->
    <section id="addLicensePanel" data-panel-group="office" aria-labelledby="inline-add-office-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">workspace_premium</span>
                <h2 id="inline-add-office-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Add New License</h2>
            </div>
            <button type="button" data-close-panel="addLicensePanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <span class="material-symbols-outlined text-[18px]">close</span> Close
            </button>
        </div>
        <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
        <form method="POST" data-ajax-form class="flex flex-col gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="add_license">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $olbl ?>">Control Number <span class="text-light-error dark:text-dark-error">*</span></span><input type="text" name="control_number" required class="<?= $ofc ?> font-mono"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $olbl ?>">Department</span><input type="text" name="department" class="<?= $ofc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $olbl ?>">MS Office Version</span><input type="text" name="ms_office_version" class="<?= $ofc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $olbl ?>">Product Key</span><input type="text" name="product_key" class="<?= $ofc ?> font-mono"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $olbl ?>">Email</span><input type="email" name="email" class="<?= $ofc ?>"></label>
                <div class="flex flex-col gap-gutter-xs">
                    <span class="<?= $olbl ?>">Password</span>
                    <div class="relative">
                        <input type="password" name="password" id="add_office_pass" class="<?= $ofc ?> pr-10 font-mono">
                        <button type="button" data-toggle-password="add_office_pass" aria-label="Show or hide password" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer"><span class="material-symbols-outlined text-[18px]">visibility</span></button>
                    </div>
                </div>
                <label class="sm:col-span-2 lg:col-span-3 flex flex-col gap-gutter-xs"><span class="<?= $olbl ?>">Remarks</span><textarea name="remarks" rows="2" class="<?= $ofc ?> resize-y"></textarea></label>
            </div>
            <div class="flex justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="addLicensePanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
                <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Save License</button>
            </div>
        </form>
    </section>

    <!-- Inline AJAX Panel 2: Edit License -->
    <section id="editLicensePanel" data-panel-group="office" data-inline-edit-panel aria-labelledby="inline-edit-office-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">edit</span>
                <h2 id="inline-edit-office-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Edit License</h2>
                <span id="editOfficeBadge" class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high font-mono text-body-sm text-light-primary dark:text-dark-primary"></span>
            </div>
            <button type="button" data-close-panel="editLicensePanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <span class="material-symbols-outlined text-[18px]">close</span> Close
            </button>
        </div>
        <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
        <form method="POST" data-ajax-form data-reset-on-success="false" class="flex flex-col gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="edit_license">
            <input type="hidden" name="id" id="edit_id">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $olbl ?>">Control Number <span class="text-light-error dark:text-dark-error">*</span></span><input type="text" name="control_number" id="edit_control" required class="<?= $ofc ?> font-mono"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $olbl ?>">Department</span><input type="text" name="department" id="edit_dept" class="<?= $ofc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $olbl ?>">MS Office Version</span><input type="text" name="ms_office_version" id="edit_version" class="<?= $ofc ?>"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $olbl ?>">Product Key</span><input type="text" name="product_key" id="edit_key" class="<?= $ofc ?> font-mono"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $olbl ?>">Email</span><input type="email" name="email" id="edit_email" class="<?= $ofc ?>"></label>
                <div class="flex flex-col gap-gutter-xs">
                    <span class="<?= $olbl ?>">Password</span>
                    <div class="relative">
                        <input type="password" name="password" id="edit_pass" class="<?= $ofc ?> pr-10 font-mono">
                        <button type="button" data-toggle-password="edit_pass" aria-label="Show or hide password" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer"><span class="material-symbols-outlined text-[18px]">visibility</span></button>
                    </div>
                </div>
                <label class="sm:col-span-2 lg:col-span-3 flex flex-col gap-gutter-xs"><span class="<?= $olbl ?>">Remarks</span><textarea name="remarks" id="edit_remarks" rows="2" class="<?= $ofc ?> resize-y"></textarea></label>
            </div>
            <div class="flex justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="editLicensePanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
                <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Update</button>
            </div>
        </form>
    </section>

    <!-- Filter / Control Bar -->
    <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md no-print">
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-[200px]">
                <span class="material-symbols-outlined absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm">search</span>
                <input type="text" name="search" value="<?= htmlspecialchars($search_term) ?>" placeholder="Search Control #, Dept, Key, Email, Remarks..." class="w-full pl-9 pr-3 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white placeholder-slate-400 focus:outline-none focus:border-primary">
            </div>
            <select name="version" class="px-2.5 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 focus:outline-none focus:border-primary">
                <option value="">All Versions</option>
                <?php foreach ($versions_list as $ver_item): ?>
                    <option value="<?= htmlspecialchars($ver_item) ?>" <?= ($version_filter === $ver_item) ? 'selected' : '' ?>><?= htmlspecialchars($ver_item) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="sort" class="px-2.5 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 focus:outline-none focus:border-primary">
                <option value="id_desc" <?= $sort_by === 'id_desc' ? 'selected' : '' ?>>Newest First</option>
                <option value="id_asc" <?= $sort_by === 'id_asc' ? 'selected' : '' ?>>Oldest First</option>
                <option value="control_asc" <?= $sort_by === 'control_asc' ? 'selected' : '' ?>>Control# (A-Z)</option>
                <option value="control_desc" <?= $sort_by === 'control_desc' ? 'selected' : '' ?>>Control# (Z-A)</option>
                <option value="dept_asc" <?= $sort_by === 'dept_asc' ? 'selected' : '' ?>>Dept (A-Z)</option>
                <option value="dept_desc" <?= $sort_by === 'dept_desc' ? 'selected' : '' ?>>Dept (Z-A)</option>
            </select>
            <select name="limit" class="px-2.5 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 focus:outline-none focus:border-primary">
                <option value="15" <?= $limit_param == '15' ? 'selected' : '' ?>>15</option>
                <option value="50" <?= $limit_param == '50' ? 'selected' : '' ?>>50</option>
                <option value="100" <?= $limit_param == '100' ? 'selected' : '' ?>>100</option>
                <option value="200" <?= $limit_param == '200' ? 'selected' : '' ?>>200</option>
                <option value="all" <?= $limit_param == 'all' ? 'selected' : '' ?>>All</option>
            </select>
            <button type="submit" class="px-3.5 py-1.5 text-xs font-bold rounded-lg bg-primary hover:bg-primary-hover text-white transition-all shadow-sm">
                Filter
            </button>
            <?php if ($search_term || $version_filter || $sort_by !== 'id_desc' || $limit_param !== '15'): ?>
                <a href="index.php" class="px-2.5 py-1.5 text-xs font-medium text-red-500 hover:text-red-600 transition-colors">
                    Clear
                </a>
            <?php endif; ?>

            <?php if ($total_pages > 1): ?>
                <div class="ml-auto flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400">
                    <span>Page <?= $page ?> of <?= $total_pages ?></span>
                    <a href="?page=<?= max(1, $page - 1) ?>&search=<?= urlencode($search_term) ?>&version=<?= urlencode($version_filter) ?>&sort=<?= $sort_by ?>&limit=<?= $limit_param ?>"
                        class="p-1 rounded bg-slate-100 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-600 dark:text-slate-300 <?= $page <= 1 ? 'pointer-events-none opacity-40' : 'hover:bg-slate-200 dark:hover:bg-[#232b3d]' ?>">
                        <span class="material-symbols-outlined text-sm block">chevron_left</span>
                    </a>
                    <a href="?page=<?= min($total_pages, $page + 1) ?>&search=<?= urlencode($search_term) ?>&version=<?= urlencode($version_filter) ?>&sort=<?= $sort_by ?>&limit=<?= $limit_param ?>"
                        class="p-1 rounded bg-slate-100 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-600 dark:text-slate-300 <?= $page >= $total_pages ? 'pointer-events-none opacity-40' : 'hover:bg-slate-200 dark:hover:bg-[#232b3d]' ?>">
                        <span class="material-symbols-outlined text-sm block">chevron_right</span>
                    </a>
                </div>
            <?php endif; ?>
        </form>
    </div>

    <!-- Table -->
    <div data-hsnm-refresh="table"
        class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant overflow-hidden">
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-light-surface-container dark:bg-dark-surface-container border-b border-light-outline-variant dark:border-dark-outline-variant">
                        <th class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase w-10 text-center">
                            <input type="checkbox" onclick="toggleAll(this)"
                                class="rounded border-slate-300 dark:border-[#232b3d] text-primary focus:ring-primary h-4 w-4 bg-slate-50 dark:bg-[#1a2130]">
                        </th>
                        <th class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Control
                            Number</th>
                        <th class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                            Department</th>
                        <th class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Version
                        </th>
                        <th class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Product
                            Key</th>
                        <th class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Email
                        </th>
                        <th class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Password
                        </th>
                        <th class="no-print px-2 py-1 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Last Edited By</th>
                        <th class="px-2 py-1 text-[10px] font-bold text-slate-500 uppercase text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#232b3d]/50">
                    <?php if (empty($licenses)): ?>
                        <tr>
                            <td colspan="8" class="px-6 py-12 text-center text-slate-500">No licenses found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($licenses as $item): ?>
                            <tr class="hover:bg-white/5 transition-colors text-[11px]" data-item='<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>'>
                                <td class="px-2 py-1 text-center">
                                    <input type="checkbox" value="<?= $item['id'] ?>"
                                        class="item-checkbox rounded border-slate-300 dark:border-[#232b3d] text-primary focus:ring-primary h-4 w-4 bg-slate-50 dark:bg-[#1a2130]">
                                </td>
                                <td class="px-2 py-1 font-mono text-slate-900 dark:text-white cursor-pointer hover:bg-primary/10 hover:text-primary transition-colors"
                                    onclick='openEditModal(<?= hsnmJsonAttr($item) ?>)' title="Click to edit">
                                    <?= htmlspecialchars($item['control_number'] ?? '') ?>
                                </td>
                                <td class="px-2 py-1 text-slate-600 dark:text-slate-400">
                                    <?= htmlspecialchars($item['department'] ?? '') ?>
                                </td>
                                <td class="px-2 py-1 text-slate-600 dark:text-slate-400">
                                    <?= htmlspecialchars($item['ms_office_version'] ?? '') ?>
                                </td>
                                <td class="px-2 py-1 text-slate-600 dark:text-slate-400 font-mono">
                                    <?= htmlspecialchars($item['product_key'] ?? '') ?>
                                </td>
                                <td class="px-2 py-1 text-slate-600 dark:text-slate-400"><?= htmlspecialchars($item['email'] ?? '') ?>
                                </td>
                                <td class="px-2 py-1 text-slate-600 dark:text-slate-400 font-mono">
                                    <?= htmlspecialchars($item['password'] ?? '') ?>
                                </td>
                                <td class="no-print px-2 py-1 whitespace-nowrap">
                                    <?php if (!empty($item['last_edited_by'])): ?>
                                        <div class="text-[10px] font-semibold text-slate-700 dark:text-slate-300"><?= htmlspecialchars($item['last_edited_by']) ?></div>
                                        <div class="text-[9px] text-slate-400"><?= date('M d, Y H:i', strtotime($item['last_edited_at'])) ?></div>
                                    <?php else: ?>
                                        <span class="text-slate-400 text-[10px]">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="no-print py-2.5 px-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1 text-light-outline dark:text-dark-outline">
                                        <button type="button" onclick='openEditModal(<?= htmlspecialchars(json_encode($item), ENT_QUOTES) ?>)' title="Edit license"
                                            class="p-1 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high hover:text-light-primary dark:hover:text-dark-primary cursor-pointer">
                                            <span class="material-symbols-outlined text-title-sm">edit</span>
                                        </button>
                                        <form method="POST" data-ajax-form data-ajax-confirm="Delete license <?= htmlspecialchars($item['control_number'] ?: ('#' . $item['id']), ENT_QUOTES) ?>?" data-reset-on-success="false" data-close-on-success="false" class="inline">
                                            <?= getCsrfInput() ?>
                                            <input type="hidden" name="action" value="delete_license">
                                            <input type="hidden" name="id" value="<?= $item['id'] ?>">
                                            <button type="submit" title="Delete license" class="p-1 rounded hover:bg-light-error-container/30 dark:hover:bg-dark-error-container/30 hover:text-light-error dark:hover:text-dark-error cursor-pointer">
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

        <!-- Bottom Pagination -->
        <?php if ($total_pages > 1): ?>
            <div
                class="px-6 py-4 border-t border-slate-200 dark:border-[#232b3d] flex items-center justify-between bg-white dark:bg-[#1a2130]">
                <div class="text-xs text-slate-500">Showing <span
                        class="font-bold text-slate-900 dark:text-white"><?= $offset + 1 ?></span> to <span
                        class="font-bold text-slate-900 dark:text-white"><?= min($offset + $limit, $total_items) ?></span>
                    of <span class="font-bold text-slate-900 dark:text-white"><?= $total_items ?></span> results</div>
                <div class="flex items-center gap-2">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?= $page - 1 ?>&search=<?= urlencode($search_term) ?>&sort=<?= $sort_by ?>&limit=<?= $limit_param ?>"
                            class="p-2 hover:bg-white/5 text-slate-400 hover:text-slate-900 dark:hover:text-white rounded-lg transition-colors">
                            <span class="material-symbols-outlined text-[18px]">chevron_left</span>
                        </a>
                    <?php endif; ?>
                    <?php if ($page < $total_pages): ?>
                        <a href="?page=<?= $page + 1 ?>&search=<?= urlencode($search_term) ?>&sort=<?= $sort_by ?>&limit=<?= $limit_param ?>"
                            class="p-2 hover:bg-white/5 text-slate-400 hover:text-slate-900 dark:hover:text-white rounded-lg transition-colors">
                            <span class="material-symbols-outlined text-[18px]">chevron_right</span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>


<script>
    // Live Search Sync with AbortController
    let searchTimeout;
    let searchController = null;
    const searchInput = document.querySelector('input[name="search"]');

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            clearTimeout(searchTimeout);
            const form = searchInput.form;

            searchTimeout = setTimeout(() => {
                // Abort previous request if it's still running
                if (searchController) {
                    searchController.abort();
                }
                searchController = new AbortController();

                const params = new URLSearchParams(new FormData(form));
                params.set('ajax_search', '1');

                fetch(window.location.pathname + '?' + params.toString(), {
                    signal: searchController.signal
                })
                    .then(response => {
                        if (!response.ok) throw new Error('Network response was not ok');
                        return response.text();
                    })
                    .then(html => {
                        if (html.includes('<!DOCTYPE html>')) {
                            console.warn('Received full page instead of partial.');
                            return;
                        }

                        document.querySelector('tbody').innerHTML = html;

                        const urlParams = new URLSearchParams(new FormData(form));
                        window.history.replaceState({}, '', '?' + urlParams.toString());
                        document.dispatchEvent(new CustomEvent('hsnm:workspace-refreshed'));
                    })
                    .catch(err => {
                        if (err.name === 'AbortError') {
                            // console.log('Fetch aborted');
                        } else {
                            console.error('Search error:', err);
                        }
                    });
            }, 300);
        });
    }



    function openEditModal(item) {
        document.getElementById('edit_id').value = item.id;
        const badge = document.getElementById('editOfficeBadge');
        if (badge) badge.textContent = item.control_number || ('ID #' + item.id);
        document.getElementById('edit_control').value = item.control_number;
        document.getElementById('edit_dept').value = item.department;
        document.getElementById('edit_version').value = item.ms_office_version;
        document.getElementById('edit_key').value = item.product_key;
        document.getElementById('edit_email').value = item.email;
        document.getElementById('edit_pass').value = item.password;
        document.getElementById('edit_remarks').value = item.remarks || '';
        if (typeof toggleInlinePanel === 'function') {
            toggleInlinePanel('editLicensePanel', true, { focusSelector: '#edit_control', resetDirtyFromCurrent: true });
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
