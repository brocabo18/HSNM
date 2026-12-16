<?php
require_once '../../config.php';
requireModuleAccess('supervisor_approval', ['admin', 'supervisor']);

$success_msg = $error_msg = '';
$current_user = $_SESSION['username'] ?? '';
$current_role = $_SESSION['role'] ?? 'viewer';
$current_fullname = $_SESSION['full_name'] ?? $current_user;

// Only admins and supervisors may approve/reject
$can_approve = in_array($current_role, ['admin', 'supervisor']);

// ── Ensure table exists ───────────────────────────────────────────────────────
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS pending_computers (
            id               SERIAL PRIMARY KEY,
            department       TEXT, end_user TEXT, mr_par TEXT,
            status           TEXT DEFAULT 'Working', transferred_to TEXT,
            control_number   TEXT NOT NULL,
            system_unit TEXT, system_unit_sn TEXT, monitor TEXT, monitor_sn TEXT,
            mouse TEXT, mouse_sn TEXT, keyboard TEXT, keyboard_sn TEXT,
            printer TEXT, printer_sn TEXT, scanner TEXT, scanner_sn TEXT,
            avr_ups TEXT, avr_ups_sn TEXT,
            processor TEXT, memory TEXT, storage TEXT,
            os TEXT, os_product_key TEXT, license TEXT DEFAULT 'N',
            microsoft_office TEXT, ms_office_email TEXT,
            ip_address TEXT, mac_address TEXT,
            endpoint_secure TEXT DEFAULT 'N', firewall TEXT DEFAULT 'N',
            checked_by TEXT, encoded_by TEXT, remarks TEXT, remarks_date DATE,
            submitted_by_user_id INTEGER, submitted_by_name TEXT,
            confirmed_by_supervisor TEXT,
            approval_status TEXT DEFAULT 'Pending',
            reviewed_by TEXT, review_note TEXT, reviewed_at TIMESTAMPTZ,
            created_at TIMESTAMPTZ DEFAULT NOW(), updated_at TIMESTAMPTZ DEFAULT NOW()
        )
    ");
} catch (Exception $e) {
    // Table may already exist
}

// ── Handle Approve / Reject ───────────────────────────────────────────────────
$isAjaxPost = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest' || !empty($_POST['ajax']);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error_msg = "Security validation failed. Please refresh and try again.";
    } elseif ($_POST['action'] === 'approve' || $_POST['action'] === 'reject') {
        $pending_id  = (int)($_POST['pending_id'] ?? 0);
        $review_note = trim($_POST['review_note'] ?? '');
        $new_status  = $_POST['action'] === 'approve' ? 'Approved' : 'Rejected';

        if (!$can_approve) {
            $error_msg = "You do not have permission to approve or reject submissions.";
        } elseif (!$pending_id) {
            $error_msg = "Invalid submission ID.";
        } else {
            try {
                // Fetch the pending record
                $fetch = $pdo->prepare("SELECT * FROM pending_computers WHERE id = ? AND approval_status = 'Pending'");
                $fetch->execute([$pending_id]);
                $pc = $fetch->fetch(PDO::FETCH_ASSOC);

                if (!$pc) {
                    $error_msg = "Submission not found or already processed.";
                } else {
                    // Guard against approving a duplicate active control number
                    $dup_cn_block = false;
                    if ($new_status === 'Approved') {
                        $cn_norm = strtoupper(trim($pc['control_number'] ?? ''));
                        if ($cn_norm !== '') {
                            $dupChk = $pdo->prepare("SELECT id, end_user, department FROM computers WHERE UPPER(TRIM(control_number)) = ? AND deleted_at IS NULL LIMIT 1");
                            $dupChk->execute([$cn_norm]);
                            if ($dupRow = $dupChk->fetch(PDO::FETCH_ASSOC)) {
                                $who = trim((string)$dupRow['end_user']) !== '' ? $dupRow['end_user'] : ($dupRow['department'] ?? 'Inventory');
                                $error_msg = "Cannot approve: Control Number '" . $cn_norm . "' already exists in Computer Inventory (assigned to " . $who . "). Please reject this duplicate submission instead.";
                                $dup_cn_block = true;
                            }
                        }
                    }

                    if (!$dup_cn_block) {
                        $pdo->beginTransaction();

                        // Update pending record
                        $upd = $pdo->prepare("
                            UPDATE pending_computers SET
                                approval_status = ?,
                                reviewed_by     = ?,
                                review_note     = ?,
                                reviewed_at     = NOW(),
                                updated_at      = NOW()
                            WHERE id = ?
                        ");
                        $upd->execute([$new_status, $current_fullname, $review_note, $pending_id]);

                        if ($new_status === 'Approved') {
                            $cn_norm = strtoupper(trim($pc['control_number'] ?? ''));
                            if ($cn_norm !== '') {
                                registerControlNumberPrefixIfNew($pdo, $cn_norm);
                            }
                            // Insert into the computers table
                            $ins = $pdo->prepare("
                                INSERT INTO computers (
                                    department, end_user, mr_par, status, transferred_to,
                                    control_number, system_unit, system_unit_sn,
                                    monitor, monitor_sn, mouse, mouse_sn, keyboard, keyboard_sn,
                                    printer, printer_sn, scanner, scanner_sn, avr_ups, avr_ups_sn,
                                    processor, memory, storage, os, os_product_key, license,
                                    microsoft_office, ms_office_email, ip_address, mac_address,
                                    endpoint_secure, firewall, checked_by, encoded_by, remarks, remarks_date
                                ) VALUES (
                                    ?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?
                                )
                            ");
                            $ins->execute([
                                $pc['department'], $pc['end_user'], $pc['mr_par'],
                                $pc['status'], $pc['transferred_to'],
                                $cn_norm !== '' ? $cn_norm : $pc['control_number'],
                                $pc['system_unit'], $pc['system_unit_sn'],
                                $pc['monitor'], $pc['monitor_sn'], $pc['mouse'], $pc['mouse_sn'],
                                $pc['keyboard'], $pc['keyboard_sn'],
                                $pc['printer'], $pc['printer_sn'], $pc['scanner'], $pc['scanner_sn'],
                                $pc['avr_ups'], $pc['avr_ups_sn'],
                                $pc['processor'], $pc['memory'], $pc['storage'],
                                $pc['os'], $pc['os_product_key'], $pc['license'],
                                $pc['microsoft_office'], $pc['ms_office_email'],
                                $pc['ip_address'], $pc['mac_address'],
                                $pc['endpoint_secure'], $pc['firewall'],
                                $pc['checked_by'], $pc['encoded_by'],
                                $pc['remarks'], $pc['remarks_date'],
                            ]);
                            $computer_id = $pdo->lastInsertId();

                            $pdo->commit();

                            // Sync firewall status
                            if (!empty($cn_norm)) {
                                try {
                                    $fw_val = ($pc['firewall'] === 'Y') ? 'Yes' : 'No';
                                    $fw_sync = $pdo->prepare("
                                        INSERT INTO firewall_status (control_number, status, last_edited_by, updated_at)
                                        VALUES (?, ?, ?, NOW())
                                        ON CONFLICT (control_number) DO UPDATE
                                            SET status = EXCLUDED.status,
                                                last_edited_by = EXCLUDED.last_edited_by,
                                                updated_at = NOW()
                                    ");
                                    $fw_sync->execute([$cn_norm, $fw_val, $current_user]);
                                } catch (Exception $fe) { /* silent */ }
                            }

                            // Sync IP address to IP module if present
                            if (!empty($pc['ip_address']) && function_exists('syncComputerIpToIpModule')) {
                                syncComputerIpToIpModule($pdo, $pc['ip_address'], $pc['mac_address'] ?? '', $cn_norm !== '' ? $cn_norm : ($pc['control_number'] ?? ''), $pc['department'] ?? '');
                            }

                            // Sync to asset inventory
                            if (function_exists('syncComputerToAsset')) syncComputerToAsset($pdo, $computer_id);

                            logAudit($pdo, 'approve_computer',
                                "Approved pending Computer | Control #: {$pc['control_number']} | Submitted by: {$pc['submitted_by_name']} | Supervisor: {$pc['confirmed_by_supervisor']}",
                                'computer', $computer_id);

                            $success_msg = "Computer '" . ($cn_norm !== '' ? $cn_norm : $pc['control_number']) . "' approved and added to the inventory.";
                        } else {
                            $pdo->commit();

                            logAudit($pdo, 'reject_computer',
                                "Rejected pending Computer | Control #: {$pc['control_number']} | Note: $review_note",
                                'computer');
                            $success_msg = "Submission for '{$pc['control_number']}' has been rejected.";
                        }
                    }
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error_msg = hsnmSafeError($e, 'Error');
            }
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

// ── Fetch pending records ─────────────────────────────────────────────────────
$filter_status = $_GET['filter'] ?? 'Pending';
$valid_statuses = ['Pending', 'Approved', 'Rejected', 'All'];
if (!in_array($filter_status, $valid_statuses)) $filter_status = 'Pending';

$where = $filter_status === 'All' ? '1=1' : "approval_status = ?";
$params = $filter_status === 'All' ? [] : [$filter_status];

try {
    $stmt = $pdo->prepare("SELECT * FROM pending_computers WHERE $where ORDER BY created_at DESC LIMIT 200");
    $stmt->execute($params);
    $pending_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $pending_list = [];
    $error_msg = hsnmSafeError($e, 'Could not fetch submissions');
}

$pending_count = 0;
try {
    $pending_count = (int)$pdo->query("SELECT COUNT(*) FROM pending_computers WHERE approval_status = 'Pending'")->fetchColumn();
} catch (Exception $e) {}

$page_title = "Supervisor Approval";
require_once '../../includes/header.php';
require_once '../../includes/sidebar.php';
?>

<div class="p-gutter-md lg:p-gutter-lg flex-1 overflow-y-auto custom-scrollbar space-y-gutter-lg">

    <!-- Page Header -->
    <header class="flex flex-col md:flex-row md:items-end justify-between gap-gutter-md border-b border-light-outline-variant/60 dark:border-dark-outline-variant/60 pb-gutter-md">
        <div class="flex flex-col gap-1">
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded text-[11px] font-semibold tracking-wider uppercase bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/25">Supervisor Approval</span>
                <span data-hsnm-refresh="supervisor-header-badge">
                <?php if ($pending_count > 0): ?>
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-light-error-container/60 dark:bg-dark-error-container/40 text-light-on-error-container dark:text-dark-error border border-light-error/25 dark:border-dark-error/25"><?= $pending_count ?> Pending</span>
                <?php endif; ?>
                </span>
            </div>
            <h1 class="font-headline text-headline-md text-light-on-background dark:text-dark-on-background">Computer Approval Queue</h1>
            <p class="font-body text-body-md text-light-outline dark:text-dark-outline">Review and approve new computer additions submitted by staff.</p>
        </div>
        <!-- Filter tabs -->
        <div class="flex items-center gap-gutter-sm flex-wrap">
            <?php foreach (['Pending', 'Approved', 'Rejected', 'All'] as $s): ?>
                <a href="?filter=<?= $s ?>"
                   class="px-3.5 py-2 rounded text-label-md border transition-colors
                          <?= $filter_status === $s
                              ? 'bg-light-primary-container text-light-on-primary-container border-light-primary-container font-semibold'
                              : 'bg-light-surface-container-low dark:bg-dark-surface-container-low text-light-on-surface-variant dark:text-dark-on-surface-variant border-light-outline-variant dark:border-dark-outline-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>">
                    <?= $s ?>
                </a>
            <?php endforeach; ?>
        </div>
    </header>

    <!-- Alerts -->
    <?php if ($success_msg): ?>
        <div class="mb-4 p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-600 dark:text-emerald-400 text-xs font-semibold flex items-center justify-between">
            <div class="flex items-center gap-2"><span class="material-symbols-outlined text-sm">check_circle</span><span><?= htmlspecialchars($success_msg) ?></span></div>
            <button onclick="this.parentElement.remove()"><span class="material-symbols-outlined text-sm">close</span></button>
        </div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="mb-4 p-3 rounded-xl bg-red-500/10 border border-red-500/20 text-red-500 text-xs font-semibold flex items-center justify-between">
            <div class="flex items-center gap-2"><span class="material-symbols-outlined text-sm">error</span><span><?= htmlspecialchars($error_msg) ?></span></div>
            <button onclick="this.parentElement.remove()"><span class="material-symbols-outlined text-sm">close</span></button>
        </div>
    <?php endif; ?>

    <div id="ajax-toast" role="status" aria-live="polite" class="hidden items-center justify-between px-gutter-md py-2.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary no-print">
        <div class="flex items-center gap-gutter-sm min-w-0">
            <span id="ajax-toast-icon" class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary shrink-0">check_circle</span>
            <span id="ajax-toast-text" class="font-body text-body-md text-light-on-surface dark:text-dark-on-surface truncate"></span>
        </div>
        <button type="button" onclick="document.getElementById('ajax-toast').classList.add('hidden');document.getElementById('ajax-toast').classList.remove('flex');" class="ml-3 text-light-outline dark:text-dark-outline cursor-pointer"><span class="material-symbols-outlined text-[18px]">close</span></button>
    </div>

    <div data-hsnm-refresh="approval-workspace" class="space-y-4">
    <?php if (empty($pending_list)): ?>
        <div class="bg-light-surface-container-low dark:bg-dark-surface-container-low rounded-md border border-light-outline-variant dark:border-dark-outline-variant p-12 text-center">
            <span class="material-symbols-outlined text-5xl text-light-outline dark:text-dark-outline">inbox</span>
            <p class="text-light-on-surface-variant dark:text-dark-on-surface-variant mt-3 font-medium">No <?= strtolower($filter_status) ?> submissions.</p>
        </div>
    <?php else: ?>
        <div class="space-y-4">
        <?php foreach ($pending_list as $pc): ?>
            <?php
            $status_badge = match($pc['approval_status']) {
                'Approved' => 'text-light-primary dark:text-dark-primary',
                'Rejected' => 'text-light-error dark:text-dark-error',
                default    => 'text-amber-600 dark:text-amber-400',
            };
            $status_dot = match($pc['approval_status']) {
                'Approved' => 'bg-light-primary-container',
                'Rejected' => 'bg-light-error dark:bg-dark-error',
                default    => 'bg-amber-500',
            };
            ?>
            <div class="bg-light-surface-container-low dark:bg-dark-surface-container-low rounded-md border border-light-outline-variant dark:border-dark-outline-variant overflow-hidden">
                <!-- Card Header -->
                <div class="flex flex-col md:flex-row items-start md:items-center justify-between px-5 py-3.5 border-b border-light-outline-variant/60 dark:border-dark-outline-variant/60 gap-3">
                    <div class="flex items-center gap-3 flex-wrap">
                        <span class="font-mono font-semibold text-light-primary dark:text-dark-primary text-sm"><?= htmlspecialchars($pc['control_number']) ?></span>
                        <span class="inline-flex items-center gap-1.5 text-xs font-medium <?= $status_badge ?>">
                            <span class="w-2 h-2 rounded-full <?= $status_dot ?>"></span>
                            <?= htmlspecialchars($pc['approval_status']) ?>
                        </span>
                        <span class="text-xs text-light-outline dark:text-dark-outline">
                            Submitted <?= date('M d, Y H:i', strtotime($pc['created_at'])) ?>
                            <?php if ($pc['submitted_by_name']): ?>
                                by <span class="font-medium text-light-on-surface dark:text-dark-on-surface"><?= htmlspecialchars($pc['submitted_by_name']) ?></span>
                            <?php endif; ?>
                        </span>
                        <?php if ($pc['confirmed_by_supervisor']): ?>
                            <span class="inline-flex items-center gap-1 text-[11px] text-amber-600 dark:text-amber-400 font-medium bg-amber-500/10 px-2 py-0.5 rounded border border-amber-500/20">
                                <span class="material-symbols-outlined text-[13px]">verified_user</span>
                                Supervisor: <?= htmlspecialchars($pc['confirmed_by_supervisor']) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="toggleDetails(<?= $pc['id'] ?>)"
                            class="text-xs font-medium text-light-primary dark:text-dark-primary hover:underline flex items-center gap-1">
                            <span class="material-symbols-outlined text-[15px]">expand_more</span> Details
                        </button>
                    </div>
                </div>

                <!-- Summary row -->
                <div class="px-5 py-3 grid grid-cols-2 md:grid-cols-4 gap-3 text-xs">
                    <div>
                        <span class="text-light-outline dark:text-dark-outline block text-[11px] uppercase font-medium">End User</span>
                        <span class="font-medium text-light-on-surface dark:text-dark-on-surface"><?= htmlspecialchars($pc['end_user'] ?: '—') ?></span>
                    </div>
                    <div>
                        <span class="text-light-outline dark:text-dark-outline block text-[11px] uppercase font-medium">Location</span>
                        <span class="text-light-on-surface-variant dark:text-dark-on-surface-variant"><?= htmlspecialchars($pc['department'] ?: '—') ?></span>
                    </div>
                    <div>
                        <span class="text-light-outline dark:text-dark-outline block text-[11px] uppercase font-medium">System Unit</span>
                        <span class="text-light-on-surface-variant dark:text-dark-on-surface-variant"><?= htmlspecialchars($pc['system_unit'] ?: '—') ?></span>
                    </div>
                    <div>
                        <span class="text-light-outline dark:text-dark-outline block text-[11px] uppercase font-medium">IP Address</span>
                        <span class="font-mono text-light-on-surface-variant dark:text-dark-on-surface-variant"><?= htmlspecialchars($pc['ip_address'] ?: '—') ?></span>
                    </div>
                </div>

                <!-- Expandable Details -->
                <div id="details-<?= $pc['id'] ?>" class="hidden border-t border-light-outline-variant/60 dark:border-dark-outline-variant/60 px-5 py-4 bg-light-surface-container-lowest/40 dark:bg-dark-surface-container-lowest/40">
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-xs mb-4">
                        <?php
                        $detail_fields = [
                            'MR/PAR' => $pc['mr_par'], 'Status' => $pc['status'],
                            'Processor' => $pc['processor'], 'Memory' => $pc['memory'],
                            'Storage' => $pc['storage'], 'OS' => $pc['os'],
                            'OS Product Key' => $pc['os_product_key'], 'License' => $pc['license'],
                            'MS Office' => $pc['microsoft_office'], 'MS Office Email' => $pc['ms_office_email'],
                            'Monitor' => $pc['monitor'], 'Monitor S/N' => $pc['monitor_sn'],
                            'Mouse' => $pc['mouse'], 'Keyboard' => $pc['keyboard'],
                            'Printer' => $pc['printer'], 'Scanner' => $pc['scanner'],
                            'AVR/UPS' => $pc['avr_ups'], 'MAC Address' => $pc['mac_address'],
                            'Endpoint Secure' => ($pc['endpoint_secure'] === 'Y' ? 'Yes' : 'No'),
                            'Firewall' => ($pc['firewall'] === 'Y' ? 'Yes' : 'No'),
                            'Checked By' => $pc['checked_by'], 'Encoded By' => $pc['encoded_by'],
                            'Remarks' => $pc['remarks'],
                        ];
                        foreach ($detail_fields as $label => $val):
                        ?>
                            <div>
                                <span class="text-light-outline dark:text-dark-outline block text-[11px] uppercase font-medium"><?= $label ?></span>
                                <span class="text-light-on-surface dark:text-dark-on-surface"><?= htmlspecialchars($val ?: '—') ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($pc['approval_status'] !== 'Pending'): ?>
                        <!-- Already reviewed -->
                        <div class="bg-light-surface-container-lowest dark:bg-dark-surface-container-lowest border border-light-outline-variant/60 dark:border-dark-outline-variant/60 rounded p-3 text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant">
                            <span class="font-semibold text-light-on-surface dark:text-dark-on-surface">Reviewed by <?= htmlspecialchars($pc['reviewed_by'] ?? '—') ?></span>
                            on <?= $pc['reviewed_at'] ? date('M d, Y H:i', strtotime($pc['reviewed_at'])) : '—' ?>
                            <?php if ($pc['review_note']): ?>
                                <br><span class="text-light-outline dark:text-dark-outline">Note: <?= htmlspecialchars($pc['review_note']) ?></span>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($can_approve): ?>
                        <!-- Approve / Reject inline AJAX form -->
                        <form method="POST" data-ajax-form class="space-y-3 mt-2">
                            <?= getCsrfInput() ?>
                            <input type="hidden" name="pending_id" value="<?= $pc['id'] ?>">
                            <div>
                                <label class="block text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant mb-1">Review Note (optional)</label>
                                <textarea name="review_note" rows="2" placeholder="Add a note for the submitter..."
                                    class="w-full bg-light-surface-container-lowest dark:bg-dark-surface-container-lowest border border-light-outline-variant dark:border-dark-outline-variant rounded px-3 py-2 text-body-md text-light-on-surface dark:text-dark-on-surface focus:outline-none focus:border-light-primary dark:focus:border-dark-primary resize-none"></textarea>
                            </div>
                            <div class="flex items-center gap-gutter-sm flex-wrap">
                                <button type="submit" name="action" value="approve"
                                    onclick="return confirm('Approve and add this computer to the inventory?')"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 bg-light-primary-container hover:opacity-90 text-light-on-primary-container text-label-md font-semibold rounded transition-opacity">
                                    <span class="material-symbols-outlined text-[16px]">check_circle</span> Approve &amp; Add to Inventory
                                </button>
                                <button type="submit" name="action" value="reject"
                                    onclick="return confirm('Reject this submission?')"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 bg-light-error-container/70 dark:bg-dark-error-container/40 hover:opacity-90 text-light-on-error-container dark:text-dark-error border border-light-error/30 dark:border-dark-error/30 text-label-md font-semibold rounded transition-opacity">
                                    <span class="material-symbols-outlined text-[16px]">cancel</span> Reject
                                </button>
                            </div>
                        </form>
                    <?php else: ?>
                        <p class="text-xs text-amber-600 dark:text-amber-400 font-semibold flex items-center gap-1.5 mt-2">
                            <span class="material-symbols-outlined text-[15px]">lock</span>
                            Awaiting supervisor/admin review.
                        </p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
    </div>
</div>

<script>
function toggleDetails(id) {
    const el = document.getElementById('details-' + id);
    if (!el) return;
    el.classList.toggle('hidden');
}
</script>

<?php require_once '../../includes/footer.php'; ?>
