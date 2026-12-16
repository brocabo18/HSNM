<?php
require_once '../../config.php';
requireModuleAccess('trash', ['admin', 'editor']);

$success_msg = $error_msg = '';
$current_user     = $_SESSION['username']   ?? '';
$current_fullname = $_SESSION['full_name']  ?? $current_user;
$current_role     = $_SESSION['role']       ?? 'viewer';
$can_manage       = in_array($current_role, ['admin', 'editor']);

// ── Handle Restore / Permanent Delete ────────────────────────────────────────
$isAjaxPost = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest' || !empty($_POST['ajax']);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error_msg = "Security validation failed. Please refresh and try again.";
    } else {
        $id = (int)($_POST['id'] ?? 0);

        // ── Restore ──────────────────────────────────────────────────────────
        if ($_POST['action'] === 'restore' && $can_manage) {
            try {
                $snap = $pdo->prepare("SELECT * FROM computers WHERE id = ? AND deleted_at IS NOT NULL");
                $snap->execute([$id]);
                $row = $snap->fetch(PDO::FETCH_ASSOC);
                if (!$row) {
                    $error_msg = "Record not found in trash.";
                } else {
                    $restore_dups = checkDuplicateComputerFields($pdo, $row['control_number'] ?? '', '', '', (int)$id);
                    if (!empty($restore_dups)) {
                        $error_msg = "Cannot restore: " . htmlspecialchars($restore_dups[0]) . ".";
                    } else {
                        $pdo->prepare("UPDATE computers SET deleted_at = NULL, deleted_by = NULL WHERE id = ?")
                            ->execute([$id]);
                        // Re-sync IP if present
                        if (!empty($row['ip_address'])) {
                            syncComputerIpToIpModule($pdo, $row['ip_address'], $row['mac_address'] ?? '',
                                $row['control_number'] ?? '', $row['department'] ?? '');
                        }
                        // Re-sync asset
                        syncComputerToAsset($pdo, $id);
                        // Log
                        $pdo->prepare("INSERT INTO trash_log (table_name, record_id, action, done_by) VALUES ('computers',?,?,?)")
                            ->execute([$id, 'restored', $current_fullname]);
                        logAudit($pdo, 'restore_computer',
                            "Restored Computer | Control #: {$row['control_number']} | User: {$row['end_user']}",
                            'computer', $id);
                        $success_msg = "✅ Computer {$row['control_number']} restored to inventory.";
                    }
                }
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error restoring');
            }

        // ── Permanent Delete ─────────────────────────────────────────────────
        } elseif ($_POST['action'] === 'permanent_delete' && $current_role === 'admin') {
            try {
                $snap = $pdo->prepare("SELECT * FROM computers WHERE id = ? AND deleted_at IS NOT NULL");
                $snap->execute([$id]);
                $row = $snap->fetch(PDO::FETCH_ASSOC);
                if (!$row) {
                    $error_msg = "Record not found in trash.";
                } else {
                    $pdo->prepare("DELETE FROM computers WHERE id = ? AND deleted_at IS NOT NULL")
                        ->execute([$id]);
                    // Log
                    $pdo->prepare("INSERT INTO trash_log (table_name, record_id, action, done_by, snapshot) VALUES ('computers',?,?,?,?::jsonb)")
                        ->execute([$id, 'trashed', $current_fullname, json_encode($row)]);
                    logAudit($pdo, 'permanent_delete_computer',
                        "Permanently Deleted Computer | Control #: {$row['control_number']} | User: {$row['end_user']}",
                        'computer', $id);
                    $success_msg = "🗑️ Computer {$row['control_number']} permanently deleted.";
                }
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error permanently deleting');
            }

        // ── Restore All ──────────────────────────────────────────────────────
        } elseif ($_POST['action'] === 'restore_all' && $current_role === 'admin') {
            try {
                $cnt = $pdo->query("SELECT COUNT(*) FROM computers WHERE deleted_at IS NOT NULL")->fetchColumn();
                $pdo->exec("UPDATE computers SET deleted_at = NULL, deleted_by = NULL WHERE deleted_at IS NOT NULL");
                logAudit($pdo, 'restore_all_computers', "Restored all $cnt trashed computers", 'computer');
                $success_msg = "✅ All $cnt trashed computers restored.";
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error');
            }

        // ── Empty Trash ──────────────────────────────────────────────────────
        } elseif ($_POST['action'] === 'empty_trash' && $current_role === 'admin') {
            try {
                $cnt = $pdo->query("SELECT COUNT(*) FROM computers WHERE deleted_at IS NOT NULL")->fetchColumn();
                $pdo->exec("DELETE FROM computers WHERE deleted_at IS NOT NULL");
                logAudit($pdo, 'empty_trash', "Permanently deleted $cnt trashed computers (empty trash)", 'computer');
                $success_msg = "🗑️ Trash emptied — $cnt records permanently deleted.";
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error emptying trash');
            }
        } else {
            $error_msg = "Access denied. Administrator privileges required for this action.";
        }
    }

    if ($isAjaxPost) {
        header('Content-Type: application/json');
        if ($error_msg) {
            $errPlain = strip_tags($error_msg);
            echo json_encode(['success' => false, 'ok' => false, 'error' => $errPlain, 'message' => $errPlain]);
        } else {
            $okPlain = strip_tags($success_msg);
            echo json_encode(['success' => true, 'ok' => true, 'message' => $okPlain]);
        }
        exit;
    }
}

// ── Fetch trashed records ─────────────────────────────────────────────────────
$search  = trim($_GET['search'] ?? '');
$where   = "deleted_at IS NOT NULL";
$params  = [];
if ($search !== '') {
    $where  .= " AND (control_number ILIKE ? OR end_user ILIKE ? OR department ILIKE ? OR ip_address ILIKE ?)";
    $params  = array_fill(0, 4, "%$search%");
}
$stmt = $pdo->prepare("SELECT * FROM computers WHERE $where ORDER BY deleted_at DESC");
$stmt->execute($params);
$trashed = $stmt->fetchAll(PDO::FETCH_ASSOC);
$total   = count($trashed);

$page_title = "Trash";
require_once '../../includes/header.php';
require_once '../../includes/sidebar.php';
?>
<div class="p-gutter-md lg:p-gutter-lg flex-1 overflow-y-auto custom-scrollbar space-y-gutter-lg">

    <div id="ajax-toast" class="hidden rounded px-4 py-2.5 text-sm font-medium flex items-center justify-between gap-3 border"></div>

    <div data-hsnm-refresh="trash-workspace" class="space-y-gutter-lg">
    <!-- Page Header -->
    <header class="flex flex-col md:flex-row md:items-end justify-between gap-gutter-md">
        <div class="flex flex-col gap-1">
            <span class="text-label-sm uppercase tracking-wider text-light-error dark:text-dark-error font-semibold">Recycle Bin</span>
            <h1 class="font-headline text-headline-md text-light-on-background dark:text-dark-on-background">Trash</h1>
            <p class="font-body text-body-md text-light-outline dark:text-dark-outline">Deleted computers — restore to inventory or permanently remove.</p>
        </div>
        <div class="flex items-center gap-gutter-sm flex-wrap">
            <a href="<?= BASE_URL ?>/modules/computers/"
               class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded text-label-md bg-light-surface-container-low dark:bg-dark-surface-container-low hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high text-light-on-surface dark:text-dark-on-surface border border-light-outline-variant dark:border-dark-outline-variant transition-colors">
                <span class="material-symbols-outlined text-[16px]">arrow_back</span> Back to Computers
            </a>
            <?php if ($current_role === 'admin' && $total > 0): ?>
                <!-- Restore All -->
                <form method="POST" data-ajax-form data-ajax-confirm="Restore all <?= $total ?> trashed computers back to inventory?">
                    <?= getCsrfInput() ?>
                    <input type="hidden" name="action" value="restore_all">
                    <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 rounded text-label-md font-semibold bg-light-primary-container hover:opacity-90 text-light-on-primary-container transition-opacity">
                        <span class="material-symbols-outlined text-[16px]">restore_from_trash</span> Restore All
                    </button>
                </form>
                <!-- Empty Trash -->
                <form method="POST" data-ajax-form data-ajax-confirm="Permanently delete ALL <?= $total ?> trashed records? This CANNOT be undone.">
                    <?= getCsrfInput() ?>
                    <input type="hidden" name="action" value="empty_trash">
                    <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 rounded text-label-md font-semibold bg-light-error-container/70 dark:bg-dark-error-container/40 hover:opacity-90 text-light-on-error-container dark:text-dark-error border border-light-error/30 dark:border-dark-error/30 transition-opacity">
                        <span class="material-symbols-outlined text-[16px]">delete_forever</span> Empty Trash
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </header>

    <!-- Search bar -->
    <form method="GET" data-hsnm-filter-form class="flex flex-wrap items-center gap-gutter-sm bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant rounded-md p-3">
        <div class="relative flex-1 min-w-[220px]">
            <span class="material-symbols-outlined text-[18px] text-light-outline dark:text-dark-outline absolute left-3 top-1/2 -translate-y-1/2">search</span>
            <input type="text" name="search" value="<?= htmlspecialchars($search) ?>"
                placeholder="Search by control #, user, department, IP…"
                class="w-full pl-9 pr-3 py-2 bg-light-surface-container-lowest dark:bg-dark-surface-container-lowest border border-light-outline-variant dark:border-dark-outline-variant rounded text-body-md text-light-on-surface dark:text-dark-on-surface placeholder-light-outline dark:placeholder-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary">
        </div>
        <button type="submit" class="px-4 py-2 bg-light-primary-container hover:opacity-90 text-light-on-primary-container rounded text-label-md font-semibold transition-opacity">Filter</button>
        <?php if ($search): ?>
            <a href="?" class="px-3.5 py-2 rounded text-label-md bg-light-surface-container-high dark:bg-dark-surface-container-high text-light-on-surface-variant dark:text-dark-on-surface-variant border border-light-outline-variant dark:border-dark-outline-variant">Clear</a>
        <?php endif; ?>
        <span class="text-body-sm text-light-outline dark:text-dark-outline ml-auto px-2">
            <?= $total ?> item<?= $total !== 1 ? 's' : '' ?> in trash<?= $search ? ' (filtered)' : '' ?>
        </span>
    </form>

    <!-- Alerts -->
    <?php if ($success_msg): ?>
        <div class="px-4 py-3 bg-emerald-500/15 border border-emerald-500/30 rounded text-light-primary dark:text-dark-primary text-body-md flex items-center gap-2">
            <span class="material-symbols-outlined text-[18px]">check_circle</span>
            <span><?= htmlspecialchars($success_msg) ?></span>
        </div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="px-4 py-3 bg-light-error-container/60 dark:bg-dark-error-container/40 border border-light-error/30 dark:border-dark-error/30 rounded text-light-on-error-container dark:text-dark-error text-body-md flex items-center gap-2">
            <span class="material-symbols-outlined text-[18px]">error</span>
            <span><?= htmlspecialchars($error_msg) ?></span>
        </div>
    <?php endif; ?>

    <?php if (empty($trashed)): ?>
        <!-- Empty state -->
        <div class="bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant rounded-md flex flex-col items-center justify-center py-20 text-light-outline dark:text-dark-outline">
            <span class="material-symbols-outlined text-6xl mb-3">delete_sweep</span>
            <p class="text-title-sm text-light-on-surface dark:text-dark-on-surface">Trash is empty</p>
            <p class="text-body-sm mt-1">Deleted computers will appear here and can be restored.</p>
        </div>
    <?php else: ?>
        <!-- Trash Table -->
        <div class="bg-light-surface-container-low dark:bg-dark-surface-container-low rounded-md border border-light-outline-variant dark:border-dark-outline-variant overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-light-surface-container dark:bg-dark-surface-container text-light-on-surface-variant dark:text-dark-on-surface-variant uppercase text-[11px] font-semibold tracking-wider border-b border-light-outline-variant dark:border-dark-outline-variant">
                    <tr>
                        <th class="px-4 py-3">Control #</th>
                        <th class="px-4 py-3">End User</th>
                        <th class="px-4 py-3">Department</th>
                        <th class="px-4 py-3">System Unit</th>
                        <th class="px-4 py-3">IP Address</th>
                        <th class="px-4 py-3">Deleted By</th>
                        <th class="px-4 py-3">Deleted At</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-light-outline-variant/40 dark:divide-dark-outline-variant/40 text-body-sm">
                    <?php foreach ($trashed as $row): ?>
                    <tr class="hover:bg-light-surface-container-high/40 dark:hover:bg-dark-surface-container-high/40 transition-colors">
                        <td class="px-4 py-3 font-mono font-semibold text-light-on-surface dark:text-dark-on-surface">
                            <?= htmlspecialchars($row['control_number'] ?? '—') ?>
                        </td>
                        <td class="px-4 py-3 text-light-on-surface dark:text-dark-on-surface"><?= htmlspecialchars($row['end_user'] ?? '—') ?></td>
                        <td class="px-4 py-3 text-light-on-surface-variant dark:text-dark-on-surface-variant"><?= htmlspecialchars($row['department'] ?? '—') ?></td>
                        <td class="px-4 py-3 text-light-on-surface-variant dark:text-dark-on-surface-variant"><?= htmlspecialchars($row['system_unit'] ?? '—') ?></td>
                        <td class="px-4 py-3 font-mono text-light-on-surface-variant dark:text-dark-on-surface-variant"><?= htmlspecialchars($row['ip_address'] ?? '—') ?></td>
                        <td class="px-4 py-3 text-light-on-surface-variant dark:text-dark-on-surface-variant"><?= htmlspecialchars($row['deleted_by'] ?? '—') ?></td>
                        <td class="px-4 py-3 text-light-outline dark:text-dark-outline whitespace-nowrap">
                            <?php if ($row['deleted_at']): ?>
                                <span title="<?= htmlspecialchars($row['deleted_at']) ?>">
                                    <?= date('M d, Y g:i A', strtotime($row['deleted_at'])) ?>
                                </span>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <!-- Restore -->
                                <?php if ($can_manage): ?>
                                <form method="POST" class="inline" data-ajax-form
                                    data-ajax-confirm="Restore <?= htmlspecialchars($row['control_number'] ?? 'this computer') ?> back to inventory?">
                                    <?= getCsrfInput() ?>
                                    <input type="hidden" name="action" value="restore">
                                    <input type="hidden" name="id"     value="<?= (int)$row['id'] ?>">
                                    <button type="submit"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded text-[11px] font-semibold bg-light-primary-container hover:opacity-90 text-light-on-primary-container transition-opacity"
                                        title="Restore to inventory">
                                        <span class="material-symbols-outlined text-[14px]">restore_from_trash</span> Restore
                                    </button>
                                </form>
                                <?php endif; ?>
                                <!-- Permanent Delete (admin only) -->
                                <?php if ($current_role === 'admin'): ?>
                                <form method="POST" class="inline" data-ajax-form
                                    data-ajax-confirm="Permanently delete <?= htmlspecialchars($row['control_number'] ?? 'this record') ?>? This CANNOT be undone.">
                                    <?= getCsrfInput() ?>
                                    <input type="hidden" name="action" value="permanent_delete">
                                    <input type="hidden" name="id"     value="<?= (int)$row['id'] ?>">
                                    <button type="submit"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded text-[11px] font-semibold bg-light-error-container/70 dark:bg-dark-error-container/40 hover:opacity-90 text-light-on-error-container dark:text-dark-error border border-light-error/30 dark:border-dark-error/30 transition-opacity"
                                        title="Permanently delete — cannot be undone">
                                        <span class="material-symbols-outlined text-[14px]">delete_forever</span> Delete
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <!-- Metadata details row -->
                    <tr class="bg-light-surface-container-lowest/40 dark:bg-dark-surface-container-lowest/40">
                        <td colspan="8" class="px-4 pb-2.5 pt-1.5">
                            <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-x-6 gap-y-1 text-[11px] text-light-outline dark:text-dark-outline">
                                <span><span class="font-medium text-light-on-surface-variant dark:text-dark-on-surface-variant">OS:</span> <?= htmlspecialchars($row['os'] ?? '—') ?></span>
                                <span><span class="font-medium text-light-on-surface-variant dark:text-dark-on-surface-variant">Processor:</span> <?= htmlspecialchars($row['processor'] ?? '—') ?></span>
                                <span><span class="font-medium text-light-on-surface-variant dark:text-dark-on-surface-variant">Memory:</span> <?= htmlspecialchars($row['memory'] ?? '—') ?></span>
                                <span><span class="font-medium text-light-on-surface-variant dark:text-dark-on-surface-variant">Storage:</span> <?= htmlspecialchars($row['storage'] ?? '—') ?></span>
                                <span><span class="font-medium text-light-on-surface-variant dark:text-dark-on-surface-variant">MAC:</span> <?= htmlspecialchars($row['mac_address'] ?? '—') ?></span>
                                <span><span class="font-medium text-light-on-surface-variant dark:text-dark-on-surface-variant">Status:</span> <?= htmlspecialchars($row['status'] ?? '—') ?></span>
                                <span><span class="font-medium text-light-on-surface-variant dark:text-dark-on-surface-variant">Endpoint Secure:</span> <?= $row['endpoint_secure'] === 'Y' ? 'Yes' : 'No' ?></span>
                                <span><span class="font-medium text-light-on-surface-variant dark:text-dark-on-surface-variant">Firewall:</span> <?= $row['firewall'] === 'Y' ? 'Yes' : 'No' ?></span>
                                <span><span class="font-medium text-light-on-surface-variant dark:text-dark-on-surface-variant">Encoded By:</span> <?= htmlspecialchars($row['encoded_by'] ?? '—') ?></span>
                                <span><span class="font-medium text-light-on-surface-variant dark:text-dark-on-surface-variant">Checked By:</span> <?= htmlspecialchars($row['checked_by'] ?? '—') ?></span>
                                <?php if ($row['remarks']): ?>
                                <span class="col-span-2"><span class="font-medium text-light-on-surface-variant dark:text-dark-on-surface-variant">Remarks:</span> <?= htmlspecialchars($row['remarks']) ?></span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        </div>
    <?php endif; ?>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>
