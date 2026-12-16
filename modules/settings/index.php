<?php
require_once '../../config.php';
requireModuleAccess('settings', ['admin']);

// Ensure access control schema columns & table exist
try {
    $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS facility VARCHAR(50) DEFAULT 'main'");
    $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS department VARCHAR(120)");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS access_requests (
            id SERIAL PRIMARY KEY,
            full_name VARCHAR(100) NOT NULL,
            username VARCHAR(50) NOT NULL,
            facility VARCHAR(50) DEFAULT 'main',
            requested_role VARCHAR(50) DEFAULT 'viewer',
            department VARCHAR(120),
            status VARCHAR(20) DEFAULT 'Pending',
            assigned_facility VARCHAR(50),
            assigned_role VARCHAR(20),
            reviewed_by VARCHAR(50),
            review_note TEXT,
            reviewed_at TIMESTAMP,
            created_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");
} catch (Exception $e) {
    // Table/columns already exist or handled gracefully
}

$available_modules = [
    'routers'        => 'Routers',
    'switches'       => 'Switches',
    'ips'            => 'IP Addresses',
    'computers'      => 'Computers',
    'firewall'       => 'Firewall',
    'office'         => 'MS Office',
    'reconciliation' => 'Compare & Sync',
    'ics'            => 'ICS Inventory',
    'pabx'           => 'PABX Directory',
    'ihoms_links'    => 'IS Links',
    'printers'       => 'Printers',
    'queueing_tv'    => 'Queueing TV',
    'logs'           => 'Audit Logs',
    'changelog'      => 'Changelog',
    'reports'        => 'Reports',
];

$facility_short_labels = [
    'main'        => 'JBLMGH',
    'jasmc-st'    => 'JASMC Sto. Tomas',
    'jasmc-vt'    => 'JASMC Victoria Tarlac',
    'doh-jbl-cmc' => "DOH-JBL Children's",
];

$facility_full_labels = [
    'main'        => 'Main Facility (JBLMGH)',
    'jasmc-st'    => 'JASMC — Sto. Tomas',
    'jasmc-vt'    => 'JASMC — Victoria Tarlac',
    'doh-jbl-cmc' => "DOH-JBL Children's",
];

function formatRelativeTime(?string $timestamp): string
{
    if (!$timestamp) return '-';
    $ts = strtotime($timestamp);
    if ($ts === false) return '-';
    $diff = max(0, time() - $ts);
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    if ($diff < 604800) return floor($diff / 86400) . 'd ago';
    return date('M d, Y', $ts);
}

function approveAccessRequestRecord(PDO $pdo, array $req, string $reviewer, array $available_modules, ?string $overrideFacility = null, ?string $overrideRole = null): array
{
    $reqId = (int)$req['id'];
    $username = trim((string)$req['username']);
    $fullName = trim((string)($req['full_name'] ?? ''));
    $department = trim((string)($req['department'] ?? ''));

    $rawRole = $overrideRole ?: ($req['requested_role'] ?? 'viewer');
    $assignedRole = in_array($rawRole, ['viewer', 'editor', 'supervisor', 'admin'], true) ? $rawRole : 'viewer';
    $assignedFacility = $overrideFacility ?: ($req['facility'] ?: 'main');

    $moduleAccess = ($assignedRole === 'admin') ? null : json_encode(array_keys($available_modules));

    // Check if user already exists
    $existingStmt = $pdo->prepare("SELECT id, is_active FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1");
    $existingStmt->execute([$username]);
    $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);

    $tempPassword = null;
    if ($existing) {
        if (!empty($existing['is_active'])) {
            throw new RuntimeException("Username '$username' is already an active account.");
        }
        $userId = (int)$existing['id'];
        $updUser = $pdo->prepare("UPDATE users SET full_name = ?, role = ?, facility = ?, department = ?, module_access = ?, is_active = true, updated_at = NOW() WHERE id = ?");
        $updUser->execute([$fullName, $assignedRole, $assignedFacility, $department, $moduleAccess, $userId]);
    } else {
        $tempPassword = 'HSNM-' . bin2hex(random_bytes(6)) . '!';
        $hashed = password_hash($tempPassword, PASSWORD_DEFAULT);
        $insUser = $pdo->prepare("INSERT INTO users (username, password, full_name, role, is_active, module_access, facility, department) VALUES (?, ?, ?, ?, true, ?, ?, ?)");
        $insUser->execute([$username, $hashed, $fullName, $assignedRole, $moduleAccess, $assignedFacility, $department]);
        $userId = (int)$pdo->lastInsertId();
    }

    $updReq = $pdo->prepare("
        UPDATE access_requests
        SET status = 'Approved',
            assigned_facility = ?,
            assigned_role = ?,
            reviewed_by = ?,
            reviewed_at = NOW(),
            created_user_id = ?
        WHERE id = ? AND status = 'Pending'
    ");
    $updReq->execute([$assignedFacility, $assignedRole, $reviewer, $userId, $reqId]);

    $ticket = '#SA-' . str_pad((string)$reqId, 4, '0', STR_PAD_LEFT);
    logAudit(
        $pdo,
        'approve_access_request',
        "Approved access request $ticket | User: $username | Role: $assignedRole | Facility: $assignedFacility",
        'user',
        $userId
    );

    return [
        'user_id' => $userId,
        'username' => $username,
        'role' => $assignedRole,
        'facility' => $assignedFacility,
        'temp_password' => $tempPassword,
        'ticket' => $ticket,
    ];
}

$success_msg = '';
$error_msg = '';

// Handle User & Access Control Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error_msg = "Security validation failed. Please refresh the page and try again.";
    } elseif ($_POST['action'] === 'add_user') {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $email = trim($_POST['email'] ?? '');
        $full_name = trim($_POST['full_name'] ?? '');
        $role = $_POST['role'] ?? 'viewer';
        if (!in_array($role, ['viewer', 'editor', 'supervisor', 'admin'], true)) $role = 'viewer';
        $facility = trim($_POST['facility'] ?? 'main');
        $department = trim($_POST['department'] ?? '');
        $valid_mods = array_values(array_intersect((array)($_POST['modules'] ?? []), array_keys($available_modules)));
        $module_access = ($role === 'admin') ? null : json_encode($valid_mods);

        if ($username && $password) {
            $pwErr = validatePasswordStrength($password);
            if ($pwErr !== null) {
                $error_msg = $pwErr;
            } else {
                $check = $pdo->prepare("SELECT COUNT(*) FROM users WHERE LOWER(username) = LOWER(?) OR (email IS NOT NULL AND email != '' AND LOWER(email) = LOWER(?))");
                $check->execute([$username, $email]);
                if ($check->fetchColumn() > 0) {
                    $error_msg = "Error: Username or Email already exists.";
                } else {
                    try {
                        $hashed = password_hash($password, PASSWORD_DEFAULT);
                        $stmt = $pdo->prepare("INSERT INTO users (username, password, email, full_name, role, module_access, facility, department) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$username, $hashed, $email ?: null, $full_name, $role, $module_access, $facility, $department]);
                        $new_user_id = $pdo->lastInsertId();
                        logAudit($pdo, 'create_user', "Created user | Username: $username | Full Name: $full_name | Email: $email | Role: $role | Facility: $facility", 'user', $new_user_id);
                        $success_msg = "User created successfully.";
                    } catch (Exception $e) {
                        $error_msg = hsnmSafeError($e, 'Error creating user');
                    }
                }
            }
        } else {
            $error_msg = "Username and password are required.";
        }
    } elseif ($_POST['action'] === 'edit_user') {
        $id = (int)($_POST['user_id'] ?? 0);
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $full_name = trim($_POST['full_name'] ?? '');
        $role = $_POST['role'] ?? 'viewer';
        if (!in_array($role, ['viewer', 'editor', 'supervisor', 'admin'], true)) $role = 'viewer';
        $facility = trim($_POST['facility'] ?? 'main');
        $department = trim($_POST['department'] ?? '');
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        $valid_mods = array_values(array_intersect((array)($_POST['modules'] ?? []), array_keys($available_modules)));
        $module_access = ($role === 'admin') ? null : json_encode($valid_mods);

        if ($id) {
            $check = $pdo->prepare("SELECT COUNT(*) FROM users WHERE (LOWER(username) = LOWER(?) OR (email IS NOT NULL AND email != '' AND LOWER(email) = LOWER(?))) AND id != ?");
            $check->execute([$username, $email, $id]);
            if ($check->fetchColumn() > 0) {
                $error_msg = "Error: Username or Email already exists.";
            } else {
                try {
                    $stmt = $pdo->prepare("UPDATE users SET username=?, email=?, full_name=?, role=?, facility=?, department=?, is_active=?, module_access=?, updated_at=NOW() WHERE id=?");
                    $stmt->execute([$username, $email ?: null, $full_name, $role, $facility, $department, $is_active, $module_access, $id]);
                    logAudit($pdo, 'update_user', "Updated user | ID: $id | Username: $username | Full Name: $full_name | Email: $email | Role: $role | Facility: $facility | Active: $is_active", 'user', $id);
                    $success_msg = "User updated successfully.";
                } catch (Exception $e) {
                    $error_msg = hsnmSafeError($e, 'Error updating user');
                }
            }
        }
    } elseif ($_POST['action'] === 'delete_user') {
        $id = (int)($_POST['user_id'] ?? 0);
        if ($id && $id != $_SESSION['user_id']) {
            try {
                $snap = $pdo->prepare("SELECT username, full_name, email, role FROM users WHERE id = ?");
                $snap->execute([$id]);
                $del_user = $snap->fetch(PDO::FETCH_ASSOC);
                $del_usr_detail = "Deleted User ID $id";
                if ($del_user) {
                    $del_usr_detail = "Deleted User | ID: $id | Username: {$del_user['username']} | Full Name: {$del_user['full_name']} | Email: {$del_user['email']} | Role: {$del_user['role']}";
                }
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$id]);
                logAudit($pdo, 'delete_user', $del_usr_detail, 'user', $id);
                $success_msg = "User deleted successfully.";
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error deleting user');
            }
        } else {
            $error_msg = "Cannot delete your own account.";
        }
    } elseif ($_POST['action'] === 'reset_password') {
        $id = (int)($_POST['user_id'] ?? 0);
        $new_password = $_POST['new_password'] ?? '';

        if ($id && $new_password) {
            $pwErr = validatePasswordStrength($new_password);
            if ($pwErr !== null) {
                $error_msg = $pwErr;
            } else {
                try {
                    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE users SET password=?, updated_at=NOW() WHERE id=?");
                    $stmt->execute([$hashed, $id]);
                    logAudit($pdo, 'reset_password', "Password reset for user ID $id", 'user', $id);
                    $success_msg = "Password reset successfully.";
                } catch (Exception $e) {
                    $error_msg = hsnmSafeError($e, 'Error resetting password');
                }
            }
        } else {
            $error_msg = "User ID and new password are required.";
        }
    } elseif ($_POST['action'] === 'approve_request') {
        $req_id = (int)($_POST['request_id'] ?? 0);
        $overrideFacility = !empty($_POST['assigned_facility']) ? trim($_POST['assigned_facility']) : null;
        $overrideRole = !empty($_POST['assigned_role']) ? trim($_POST['assigned_role']) : null;
        $reviewer = $_SESSION['username'] ?? 'admin';

        if ($req_id <= 0) {
            $error_msg = "Invalid access request ID.";
        } else {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("SELECT * FROM access_requests WHERE id = ? AND status = 'Pending' FOR UPDATE");
                $stmt->execute([$req_id]);
                $req = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$req) {
                    throw new RuntimeException("Request not found or already processed.");
                }
                $res = approveAccessRequestRecord($pdo, $req, $reviewer, $available_modules, $overrideFacility, $overrideRole);
                $pdo->commit();

                $success_msg = "Approved {$res['username']} ({$res['role']}) workspace access.";
                if ($res['temp_password']) {
                    $success_msg .= " Temp password: {$res['temp_password']}";
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error_msg = ($e instanceof RuntimeException) ? $e->getMessage() : hsnmSafeError($e, 'Error approving request');
            }
        }
    } elseif ($_POST['action'] === 'reject_request') {
        $req_id = (int)($_POST['request_id'] ?? 0);
        $reviewer = $_SESSION['username'] ?? 'admin';

        if ($req_id <= 0) {
            $error_msg = "Invalid access request ID.";
        } else {
            try {
                $stmt = $pdo->prepare("SELECT id, username, full_name FROM access_requests WHERE id = ? AND status = 'Pending'");
                $stmt->execute([$req_id]);
                $req = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$req) {
                    $error_msg = "Request not found or already processed.";
                } else {
                    $upd = $pdo->prepare("UPDATE access_requests SET status = 'Rejected', reviewed_by = ?, reviewed_at = NOW() WHERE id = ?");
                    $upd->execute([$reviewer, $req_id]);
                    $ticket = '#SA-' . str_pad((string)$req_id, 4, '0', STR_PAD_LEFT);
                    logAudit($pdo, 'reject_access_request', "Rejected access request $ticket | User: {$req['username']} ({$req['full_name']})", 'user', $req_id);
                    $success_msg = "Rejected {$req['username']} workspace access request.";
                }
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error rejecting request');
            }
        }
    } elseif ($_POST['action'] === 'approve_all_requests') {
        $reviewer = $_SESSION['username'] ?? 'admin';
        try {
            $pendingRows = $pdo->query("SELECT * FROM access_requests WHERE status = 'Pending' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            if (empty($pendingRows)) {
                $error_msg = "There are no pending access requests to approve.";
            } else {
                $approvedCount = 0;
                $skipped = [];
                foreach ($pendingRows as $req) {
                    try {
                        $pdo->beginTransaction();
                        approveAccessRequestRecord($pdo, $req, $reviewer, $available_modules);
                        $pdo->commit();
                        $approvedCount++;
                    } catch (Exception $rowErr) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        $skipped[] = $req['username'] . ' (' . $rowErr->getMessage() . ')';
                    }
                }
                if ($approvedCount > 0) {
                    $success_msg = "Approved $approvedCount pending request(s)." . (!empty($skipped) ? " Skipped: " . implode('; ', $skipped) : '');
                } else {
                    $error_msg = "Could not approve pending requests: " . implode('; ', $skipped);
                }
            }
        } catch (Exception $e) {
            $error_msg = hsnmSafeError($e, 'Error approving requests');
        }
    }
}

$isAjaxPost = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || (isset($_POST['ajax']) && $_POST['ajax'] === '1');
if ($isAjaxPost && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $ok = empty($error_msg);
    echo json_encode([
        'success' => $ok,
        'ok'      => $ok,
        'message' => $ok ? ($success_msg ?: 'Saved successfully.') : $error_msg,
    ]);
    exit;
}

$active_tab = ($_GET['tab'] ?? 'users') === 'access_control' ? 'access_control' : 'users';

// Fetch Users (exclude password hash column from UI/JSON payloads)
$users = $pdo->query("SELECT id, username, email, full_name, role, facility, department, module_access, is_active, last_login, created_at, updated_at FROM users ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);

// Fetch Access Control KPIs & Requests
$pending_count = (int)$pdo->query("SELECT COUNT(*) FROM access_requests WHERE status = 'Pending'")->fetchColumn();
$approved_today_count = (int)$pdo->query("SELECT COUNT(*) FROM access_requests WHERE status = 'Approved' AND reviewed_at::date = CURRENT_DATE")->fetchColumn();
$rejected_recent_count = (int)$pdo->query("SELECT COUNT(*) FROM access_requests WHERE status IN ('Rejected', 'Expired') AND COALESCE(reviewed_at, created_at) >= NOW() - INTERVAL '24 hours'")->fetchColumn();

$req_status_filter = $_GET['req_status'] ?? 'Pending';
if (!in_array($req_status_filter, ['Pending', 'Approved', 'Rejected', 'All'], true)) {
    $req_status_filter = 'Pending';
}
$req_facility_filter = $_GET['req_facility'] ?? '';
$req_search = trim($_GET['req_search'] ?? '');

$arWhere = [];
$arParams = [];
if ($req_status_filter !== 'All') {
    $arWhere[] = "status = ?";
    $arParams[] = $req_status_filter;
}
if ($req_facility_filter !== '') {
    $arWhere[] = "COALESCE(assigned_facility, facility) = ?";
    $arParams[] = $req_facility_filter;
}
if ($req_search !== '') {
    $arWhere[] = "(full_name ILIKE ? OR username ILIKE ? OR department ILIKE ? OR ('#SA-' || LPAD(id::text, 4, '0')) ILIKE ?)";
    $like = '%' . $req_search . '%';
    $arParams[] = $like;
    $arParams[] = $like;
    $arParams[] = $like;
    $arParams[] = $like;
}
$arSql = "SELECT * FROM access_requests";
if (!empty($arWhere)) {
    $arSql .= " WHERE " . implode(' AND ', $arWhere);
}
$arSql .= " ORDER BY CASE WHEN status = 'Pending' THEN 0 ELSE 1 END, id DESC";
$arStmt = $pdo->prepare($arSql);
$arStmt->execute($arParams);
$access_requests = $arStmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = $active_tab === 'access_control' ? "Access Control — Supervisor Approval" : "Settings";
require_once '../../includes/header.php';
require_once '../../includes/sidebar.php';
?>

<main data-hsnm-workspace class="flex-1 min-w-0 overflow-y-auto custom-scrollbar bg-light-background dark:bg-dark-background print:overflow-visible">
    <div class="w-full max-w-[1680px] mx-auto px-gutter-md lg:px-page-margin py-gutter-lg flex flex-col gap-gutter-lg relative z-10">

    <!-- Page Header -->
    <?php if ($active_tab === 'access_control'): ?>
        <header class="flex flex-wrap items-center justify-between gap-gutter-md">
            <div class="flex flex-col gap-gutter-xs">
                <div class="flex items-center gap-gutter-sm">
                    <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-light-primary dark:text-dark-primary uppercase">Access Control</span>
                    <h1 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">Supervisor Approval</h1>
                </div>
                <p class="font-body text-body-md text-light-on-surface-variant dark:text-dark-on-surface-variant">
                    Review incoming IHOMS workspace access requests, assign facility scope, and activate accounts.
                </p>
            </div>

            <form method="POST" data-ajax-form data-ajax-confirm="Approve all pending access requests and activate their accounts?" data-reset-on-success="false" data-close-on-success="false">
                <?= getCsrfInput() ?>
                <input type="hidden" name="action" value="approve_all_requests">
                <button id="approve-all-btn" type="submit"
                    class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container hover:opacity-90 transition-opacity duration-state-change cursor-pointer">
                    <span class="material-symbols-outlined text-title-md" aria-hidden="true">done_all</span>
                    <span class="font-label text-label-lg">Approve All Pending</span>
                </button>
            </form>
        </header>
    <?php else: ?>
        <header class="flex flex-col md:flex-row md:items-center justify-between gap-gutter-md">
            <div>
                <div class="flex items-center gap-gutter-sm mb-1">
                    <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-light-primary dark:text-dark-primary uppercase">Administration</span>
                </div>
                <h1 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">Settings</h1>
                <p class="font-body text-body-md text-light-outline dark:text-dark-outline mt-0.5">Manage user accounts, role permissions, and access control approvals.</p>
            </div>
            <button type="button" onclick="toggleInlinePanel('addUserPanel')"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer transition-all">
                <span class="material-symbols-outlined text-title-md">person_add</span>
                <span>Add User</span>
            </button>
        </header>
    <?php endif; ?>

    <!-- Settings Section Tabs -->
    <div class="flex flex-wrap items-center gap-gutter-sm border-b border-light-outline-variant dark:border-dark-outline-variant pb-gutter-sm">
        <a href="?tab=users"
            class="inline-flex items-center gap-gutter-xs px-3.5 py-2 rounded font-label text-label-md transition-colors <?= $active_tab === 'users' ? 'bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container dark:hover:bg-dark-surface-container' ?>">
            <span class="material-symbols-outlined text-title-sm" aria-hidden="true">manage_accounts</span>
            <span>User Management</span>
        </a>
        <a href="?tab=access_control"
            class="inline-flex items-center gap-gutter-xs px-3.5 py-2 rounded font-label text-label-md transition-colors <?= $active_tab === 'access_control' ? 'bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container dark:hover:bg-dark-surface-container' ?>">
            <span class="material-symbols-outlined text-title-sm" aria-hidden="true">verified_user</span>
            <span>Access Control (Supervisor Approval)</span>
            <span data-hsnm-refresh="tab-access-badge">
                <?php if ($pending_count > 0): ?>
                    <span class="ml-1 px-1.5 py-0.5 rounded-full bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container font-label text-label-sm tabular-nums leading-none"><?= $pending_count ?></span>
                <?php endif; ?>
            </span>
        </a>
    </div>

    <?php if ($success_msg): ?>
        <div class="p-3 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary text-light-on-surface dark:text-dark-on-surface font-body text-body-md flex items-center justify-between">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">check_circle</span>
                <span><?= htmlspecialchars($success_msg) ?></span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="cursor-pointer"><span class="material-symbols-outlined text-[18px]">close</span></button>
        </div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md flex items-center justify-between">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md">error</span>
                <span><?= htmlspecialchars($error_msg) ?></span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="cursor-pointer"><span class="material-symbols-outlined text-[18px]">close</span></button>
        </div>
    <?php endif; ?>

    <!-- AJAX Toast -->
    <div id="ajax-toast" role="status" aria-live="polite" class="hidden items-center justify-between px-gutter-md py-2.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary">
        <div class="flex items-center gap-gutter-sm min-w-0">
            <span id="ajax-toast-icon" class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary shrink-0">check_circle</span>
            <span id="ajax-toast-text" class="font-body text-body-md text-light-on-surface dark:text-dark-on-surface"></span>
        </div>
        <button type="button" onclick="document.getElementById('ajax-toast').classList.add('hidden');document.getElementById('ajax-toast').classList.remove('flex');" class="ml-3 text-light-outline dark:text-dark-outline cursor-pointer"><span class="material-symbols-outlined text-[18px]">close</span></button>
    </div>

    <?php if ($active_tab === 'access_control'): ?>
        <!-- ═══ ACCESS CONTROL: SUPERVISOR APPROVAL ═══ -->

        <!-- Summary KPIs -->
        <section data-hsnm-refresh="access-kpis" aria-label="Approval queue summary" class="grid grid-cols-1 sm:grid-cols-3 gap-gutter-md">
            <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border <?= $pending_count > 0 ? 'border-light-primary dark:border-dark-primary' : 'border-light-outline-variant dark:border-dark-outline-variant' ?> p-gutter-md flex flex-col gap-gutter-xs">
                <div class="flex items-center justify-between">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Pending Requests</span>
                    <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary" aria-hidden="true">pending_actions</span>
                </div>
                <span id="kpi-pending" class="font-headline text-headline-md tabular-nums text-light-primary dark:text-dark-primary"><?= number_format($pending_count) ?></span>
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Awaiting supervisor review</span>
            </div>

            <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-xs">
                <div class="flex items-center justify-between">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Approved Today</span>
                    <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary" aria-hidden="true">how_to_reg</span>
                </div>
                <span id="kpi-approved" class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($approved_today_count) ?></span>
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Accounts activated</span>
            </div>

            <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-xs">
                <div class="flex items-center justify-between">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Rejected / Expired</span>
                    <span class="material-symbols-outlined text-title-md text-light-outline dark:text-dark-outline" aria-hidden="true">person_off</span>
                </div>
                <span id="kpi-rejected" class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($rejected_recent_count) ?></span>
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Last 24 hours</span>
            </div>
        </section>

        <!-- Filter Bar -->
        <section aria-label="Filter access requests" class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-sm">
            <form method="GET" data-hsnm-filter-form class="flex flex-wrap items-center gap-gutter-sm">
                <input type="hidden" name="tab" value="access_control">
                <div class="relative flex-1 min-w-60 flex items-center">
                    <span class="material-symbols-outlined absolute left-3 text-title-md text-light-outline dark:text-dark-outline pointer-events-none" aria-hidden="true">search</span>
                    <input id="approval-search" type="search" name="req_search" value="<?= htmlspecialchars($req_search) ?>"
                        placeholder="Search name, username, department, or ticket ID..."
                        class="w-full pl-10 pr-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary">
                </div>

                <select id="facility-filter" name="req_facility" aria-label="Filter by facility"
                    class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                    <option value="">All Facilities</option>
                    <?php foreach ($facility_full_labels as $fKey => $fLabel): ?>
                        <option value="<?= htmlspecialchars($fKey) ?>" <?= $req_facility_filter === $fKey ? 'selected' : '' ?>><?= htmlspecialchars($fLabel) ?></option>
                    <?php endforeach; ?>
                </select>

                <select name="req_status" aria-label="Filter by status"
                    class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                    <option value="Pending" <?= $req_status_filter === 'Pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="Approved" <?= $req_status_filter === 'Approved' ? 'selected' : '' ?>>Approved</option>
                    <option value="Rejected" <?= $req_status_filter === 'Rejected' ? 'selected' : '' ?>>Rejected</option>
                    <option value="All" <?= $req_status_filter === 'All' ? 'selected' : '' ?>>All Status</option>
                </select>
            </form>
        </section>

        <!-- Approval Queue Table -->
        <section data-hsnm-refresh="access-table" aria-label="Pending approval requests" class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant overflow-hidden flex flex-col">
            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container dark:bg-dark-surface-container">
                            <th class="py-2.5 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Ticket</th>
                            <th class="py-2.5 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Applicant</th>
                            <th class="py-2.5 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Username</th>
                            <th class="py-2.5 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Facility &amp; Dept</th>
                            <th class="py-2.5 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Requested Role</th>
                            <th class="py-2.5 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Submitted</th>
                            <th class="py-2.5 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase text-right">Decision</th>
                        </tr>
                    </thead>
                    <tbody id="approval-table-body" class="divide-y divide-light-outline-variant dark:divide-dark-outline-variant font-body text-body-sm">
                        <?php if (empty($access_requests)): ?>
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center text-light-outline dark:text-dark-outline">
                                    No access requests found matching your filters.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($access_requests as $req): ?>
                                <?php
                                $ticket = '#SA-' . str_pad((string)$req['id'], 4, '0', STR_PAD_LEFT);
                                $facKey = $req['assigned_facility'] ?: ($req['facility'] ?: 'main');
                                $facShort = $facility_short_labels[$facKey] ?? strtoupper($facKey);
                                $deptText = trim((string)($req['department'] ?? ''));
                                $facDeptDisplay = $deptText !== '' ? ($facShort . ' · ' . $deptText) : $facShort;
                                $roleKey = $req['assigned_role'] ?: ($req['requested_role'] ?: 'viewer');
                                $roleLabel = ucfirst(strtolower($roleKey));
                                $statusVal = $req['status'] ?? 'Pending';
                                ?>
                                <tr class="hover:bg-light-surface-container dark:hover:bg-dark-surface-container transition-colors">
                                    <td class="py-3 px-3 font-mono tabular-nums text-light-primary dark:text-dark-primary whitespace-nowrap"><?= htmlspecialchars($ticket) ?></td>
                                    <td class="py-3 px-3 font-label text-label-md text-light-on-surface dark:text-dark-on-surface whitespace-nowrap"><?= htmlspecialchars($req['full_name']) ?></td>
                                    <td class="py-3 px-3 font-mono text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap"><?= htmlspecialchars($req['username']) ?></td>
                                    <td class="py-3 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap"><?= htmlspecialchars($facDeptDisplay) ?></td>
                                    <td class="py-3 px-3 font-label text-label-sm text-light-on-surface dark:text-dark-on-surface whitespace-nowrap"><?= htmlspecialchars($roleLabel) ?></td>
                                    <td class="py-3 px-3 font-mono tabular-nums text-light-outline dark:text-dark-outline whitespace-nowrap" title="<?= htmlspecialchars($req['created_at'] ?? '') ?>">
                                        <?= htmlspecialchars(formatRelativeTime($req['created_at'] ?? null)) ?>
                                    </td>
                                    <td class="py-3 px-3 text-right whitespace-nowrap">
                                        <?php if ($statusVal === 'Pending'): ?>
                                            <div class="inline-flex items-center justify-end gap-1.5">
                                                <form method="POST" data-ajax-form data-reset-on-success="false" data-close-on-success="false" class="inline">
                                                    <?= getCsrfInput() ?>
                                                    <input type="hidden" name="action" value="approve_request">
                                                    <input type="hidden" name="request_id" value="<?= (int)$req['id'] ?>">
                                                    <button type="submit" class="px-2.5 py-1 rounded bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container font-label text-label-sm hover:opacity-90 cursor-pointer">Approve</button>
                                                </form>
                                                <form method="POST" data-ajax-form data-ajax-confirm="Reject access request <?= htmlspecialchars($ticket, ENT_QUOTES) ?> for <?= htmlspecialchars($req['username'], ENT_QUOTES) ?>?" data-reset-on-success="false" data-close-on-success="false" class="inline">
                                                    <?= getCsrfInput() ?>
                                                    <input type="hidden" name="action" value="reject_request">
                                                    <input type="hidden" name="request_id" value="<?= (int)$req['id'] ?>">
                                                    <button type="submit" class="px-2.5 py-1 rounded text-light-error dark:text-dark-error hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high font-label text-label-sm cursor-pointer">Reject</button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded font-label text-label-sm <?= $statusVal === 'Approved' ? 'bg-emerald-500/10 text-emerald-500' : 'bg-red-500/10 text-red-400' ?>">
                                                <?= htmlspecialchars($statusVal) ?><?= !empty($req['reviewed_by']) ? (' · ' . htmlspecialchars($req['reviewed_by'])) : '' ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

    <?php else: ?>
        <!-- ═══ USER MANAGEMENT TAB ═══ -->

        <?php if ($pending_count > 0): ?>
            <div data-hsnm-refresh="pending-callout" class="p-3 rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary/60 dark:border-dark-primary/60 flex flex-wrap items-center justify-between gap-gutter-sm">
                <div class="flex items-center gap-gutter-sm">
                    <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">pending_actions</span>
                    <span class="font-body text-body-md text-light-on-surface dark:text-dark-on-surface">
                        <strong><?= $pending_count ?></strong> pending access request<?= $pending_count === 1 ? '' : 's' ?> awaiting supervisor approval.
                    </span>
                </div>
                <a href="?tab=access_control" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container font-label text-label-sm hover:opacity-90">
                    <span>Review in Access Control</span>
                    <span class="material-symbols-outlined text-[16px]">arrow_forward</span>
                </a>
            </div>
        <?php endif; ?>

        <?php
        $sfc = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
        $slbl = 'font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant';
        ?>

        <!-- Inline AJAX Panel 1: Add User -->
        <section id="addUserPanel" data-panel-group="settings" aria-labelledby="inline-add-user-heading"
            class="hsnm-inline-panel hidden rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
            <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
                <div class="flex items-center gap-gutter-sm">
                    <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">person_add</span>
                    <h2 id="inline-add-user-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Add User</h2>
                </div>
                <button type="button" data-close-panel="addUserPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                    <span class="material-symbols-outlined text-[18px]">close</span> Close
                </button>
            </div>
            <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
            <form method="POST" data-ajax-form class="flex flex-col gap-gutter-md">
                <?= getCsrfInput() ?>
                <input type="hidden" name="action" value="add_user">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-gutter-md">
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $slbl ?>">Username <span class="text-light-error dark:text-dark-error">*</span></span><input type="text" name="username" required class="<?= $sfc ?> font-mono"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $slbl ?>">Full Name</span><input type="text" name="full_name" class="<?= $sfc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $slbl ?>">Email</span><input type="email" name="email" class="<?= $sfc ?>"></label>
                    <div class="flex flex-col gap-gutter-xs">
                        <span class="<?= $slbl ?>">Password <span class="text-light-error dark:text-dark-error">*</span></span>
                        <div class="relative">
                            <input type="password" name="password" id="add_user_pass" required class="<?= $sfc ?> pr-10 font-mono">
                            <button type="button" data-toggle-password="add_user_pass" aria-label="Show or hide password" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer"><span class="material-symbols-outlined text-[18px]">visibility</span></button>
                        </div>
                    </div>
                    <label class="flex flex-col gap-gutter-xs">
                        <span class="<?= $slbl ?>">Role</span>
                        <select name="role" class="<?= $sfc ?> cursor-pointer">
                            <option value="viewer">Viewer</option>
                            <option value="editor">Editor</option>
                            <option value="admin">Admin</option>
                        </select>
                    </label>
                    <label class="flex flex-col gap-gutter-xs">
                        <span class="<?= $slbl ?>">Assigned Facility</span>
                        <select name="facility" class="<?= $sfc ?> cursor-pointer">
                            <?php foreach ($facility_full_labels as $fKey => $fLabel): ?>
                                <option value="<?= htmlspecialchars($fKey) ?>"><?= htmlspecialchars($fLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $slbl ?>">Department / Unit</span><input type="text" name="department" class="<?= $sfc ?>"></label>
                </div>
                <div>
                    <p class="<?= $slbl ?> mb-gutter-xs">Module Access</p>
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2">
                        <?php foreach ($available_modules as $key => $label): ?>
                            <label class="flex items-center gap-2 font-body text-body-sm text-light-on-surface-variant dark:text-dark-on-surface-variant cursor-pointer">
                                <input type="checkbox" name="modules[]" value="<?= $key ?>" checked class="rounded bg-light-surface-container dark:bg-dark-surface-container border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary">
                                <span><?= $label ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="flex justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                    <button type="button" data-close-panel="addUserPanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
                    <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Create User</button>
                </div>
            </form>
        </section>

        <!-- Inline AJAX Panel 2: Edit User -->
        <section id="editUserPanel" data-panel-group="settings" data-inline-edit-panel aria-labelledby="inline-edit-user-heading"
            class="hsnm-inline-panel hidden rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
            <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
                <div class="flex items-center gap-gutter-sm">
                    <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">edit</span>
                    <h2 id="inline-edit-user-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Edit User</h2>
                    <span id="editUserBadge" class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high font-mono text-body-sm text-light-primary dark:text-dark-primary"></span>
                </div>
                <button type="button" data-close-panel="editUserPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                    <span class="material-symbols-outlined text-[18px]">close</span> Close
                </button>
            </div>
            <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
            <form method="POST" data-ajax-form data-reset-on-success="false" class="flex flex-col gap-gutter-md">
                <?= getCsrfInput() ?>
                <input type="hidden" name="action" value="edit_user">
                <input type="hidden" name="user_id" id="edit_user_id">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-gutter-md">
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $slbl ?>">Username <span class="text-light-error dark:text-dark-error">*</span></span><input type="text" name="username" id="edit_username" required class="<?= $sfc ?> font-mono"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $slbl ?>">Full Name</span><input type="text" name="full_name" id="edit_full_name" class="<?= $sfc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $slbl ?>">Email</span><input type="email" name="email" id="edit_email" class="<?= $sfc ?>"></label>
                    <label class="flex flex-col gap-gutter-xs">
                        <span class="<?= $slbl ?>">Role</span>
                        <select name="role" id="edit_role" class="<?= $sfc ?> cursor-pointer">
                            <option value="viewer">Viewer</option>
                            <option value="editor">Editor</option>
                            <option value="admin">Admin</option>
                        </select>
                    </label>
                    <label class="flex flex-col gap-gutter-xs">
                        <span class="<?= $slbl ?>">Assigned Facility</span>
                        <select name="facility" id="edit_facility" class="<?= $sfc ?> cursor-pointer">
                            <?php foreach ($facility_full_labels as $fKey => $fLabel): ?>
                                <option value="<?= htmlspecialchars($fKey) ?>"><?= htmlspecialchars($fLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="flex flex-col gap-gutter-xs"><span class="<?= $slbl ?>">Department / Unit</span><input type="text" name="department" id="edit_department" class="<?= $sfc ?>"></label>
                </div>
                <div>
                    <p class="<?= $slbl ?> mb-gutter-xs">Module Access</p>
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2">
                        <?php foreach ($available_modules as $key => $label): ?>
                            <label class="flex items-center gap-2 font-body text-body-sm text-light-on-surface-variant dark:text-dark-on-surface-variant cursor-pointer">
                                <input type="checkbox" name="modules[]" value="<?= $key ?>" id="edit_module_<?= $key ?>" class="rounded bg-light-surface-container dark:bg-dark-surface-container border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary">
                                <span><?= $label ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <label class="flex items-center gap-2 font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer w-fit">
                    <input type="checkbox" name="is_active" id="edit_is_active" class="rounded bg-light-surface-container dark:bg-dark-surface-container border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary">
                    <span>Active Account</span>
                </label>
                <div class="flex justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                    <button type="button" data-close-panel="editUserPanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
                    <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Update User</button>
                </div>
            </form>
        </section>

        <!-- Inline AJAX Panel 3: Reset Password -->
        <section id="passwordUserPanel" data-panel-group="settings" aria-labelledby="inline-pw-user-heading"
            class="hsnm-inline-panel hidden rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-sky-500/60 p-gutter-lg">
            <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
                <div class="flex items-center gap-gutter-sm">
                    <span class="material-symbols-outlined text-title-md text-sky-500">key</span>
                    <h2 id="inline-pw-user-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Reset User Password</h2>
                    <span id="pwUserBadge" class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high font-mono text-body-sm text-sky-500"></span>
                </div>
                <button type="button" data-close-panel="passwordUserPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                    <span class="material-symbols-outlined text-[18px]">close</span> Close
                </button>
            </div>
            <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
            <form method="POST" data-ajax-form class="flex flex-col sm:flex-row sm:items-end gap-gutter-md">
                <?= getCsrfInput() ?>
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="user_id" id="password_user_id">
                <div class="flex-1 flex flex-col gap-gutter-xs">
                    <span class="<?= $slbl ?>">New Password <span class="text-light-error dark:text-dark-error">*</span></span>
                    <div class="relative">
                        <input type="password" name="new_password" id="reset_new_pass" placeholder="Enter new password" required class="<?= $sfc ?> pr-10 font-mono">
                        <button type="button" data-toggle-password="reset_new_pass" aria-label="Show or hide password" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer"><span class="material-symbols-outlined text-[18px]">visibility</span></button>
                    </div>
                </div>
                <div class="flex items-center gap-gutter-sm shrink-0">
                    <button type="button" data-close-panel="passwordUserPanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
                    <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Reset Password</button>
                </div>
            </form>
        </section>

        <!-- User Management Table -->
        <div data-hsnm-refresh="table"
            class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant overflow-hidden">
            <div class="px-gutter-md py-3 border-b border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container dark:bg-dark-surface-container">
                <h3 class="font-label text-label-lg text-light-on-surface dark:text-dark-on-surface">User Management</h3>
            </div>
            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-light-surface-container dark:bg-dark-surface-container border-b border-light-outline-variant dark:border-dark-outline-variant">
                            <th class="py-3 px-4 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Username</th>
                            <th class="py-3 px-4 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Full Name</th>
                            <th class="py-3 px-4 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Facility &amp; Dept</th>
                            <th class="py-3 px-4 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Email</th>
                            <th class="py-3 px-4 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Role</th>
                            <th class="py-3 px-4 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Status</th>
                            <th class="py-3 px-4 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase">Last Login</th>
                            <th class="py-3 px-4 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-light-outline-variant dark:divide-dark-outline-variant font-body text-body-sm">
                        <?php foreach ($users as $user): ?>
                            <?php
                            $uFac = $user['facility'] ?? 'main';
                            $uFacLabel = $facility_short_labels[$uFac] ?? strtoupper($uFac);
                            $uDept = trim((string)($user['department'] ?? ''));
                            $uScope = $uDept !== '' ? ($uFacLabel . ' · ' . $uDept) : $uFacLabel;
                            ?>
                            <tr class="hover:bg-light-surface-container dark:hover:bg-dark-surface-container transition-colors">
                                <td class="py-3 px-4 font-mono font-semibold text-light-on-surface dark:text-dark-on-surface">
                                    <?= htmlspecialchars($user['username']) ?>
                                </td>
                                <td class="py-3 px-4 text-light-on-surface-variant dark:text-dark-on-surface-variant">
                                    <?= htmlspecialchars($user['full_name'] ?? '-') ?>
                                </td>
                                <td class="py-3 px-4 text-light-on-surface-variant dark:text-dark-on-surface-variant">
                                    <?= htmlspecialchars($uScope) ?>
                                </td>
                                <td class="py-3 px-4 text-light-outline dark:text-dark-outline">
                                    <?= htmlspecialchars($user['email'] ?: '-') ?>
                                </td>
                                <td class="py-3 px-4">
                                    <span class="px-2 py-0.5 bg-light-primary-container/15 text-light-primary dark:text-dark-primary rounded font-label text-label-sm uppercase">
                                        <?= htmlspecialchars($user['role']) ?>
                                    </span>
                                </td>
                                <td class="py-3 px-4">
                                    <?php if ($user['is_active']): ?>
                                        <span class="px-2 py-0.5 bg-emerald-500/10 text-emerald-500 rounded font-label text-label-sm">Active</span>
                                    <?php else: ?>
                                        <span class="px-2 py-0.5 bg-red-500/10 text-red-400 rounded font-label text-label-sm">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3 px-4 text-light-outline dark:text-dark-outline font-mono">
                                    <?= $user['last_login'] ? date('M d, Y H:i', strtotime($user['last_login'])) : 'Never' ?>
                                </td>
                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1 text-light-outline dark:text-dark-outline">
                                        <button type="button" onclick='openEditModal(<?= htmlspecialchars(json_encode($user), ENT_QUOTES) ?>)' title="Edit User"
                                            class="p-1.5 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high hover:text-light-primary dark:hover:text-dark-primary cursor-pointer"><span
                                                class="material-symbols-outlined text-title-sm">edit</span></button>
                                        <button type="button" onclick='openPasswordModal(<?= $user["id"] ?>, "<?= htmlspecialchars($user["username"], ENT_QUOTES) ?>")'
                                            class="p-1.5 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high hover:text-sky-500 cursor-pointer"
                                            title="Reset Password"><span
                                                class="material-symbols-outlined text-title-sm">key</span></button>
                                        <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                            <form method="POST" data-ajax-form data-ajax-confirm="Delete user <?= htmlspecialchars($user['username'], ENT_QUOTES) ?>?" data-reset-on-success="false" data-close-on-success="false" class="inline">
                                                <?= getCsrfInput() ?>
                                                <input type="hidden" name="action" value="delete_user">
                                                <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                                <button type="submit" title="Delete User"
                                                    class="p-1.5 rounded hover:bg-light-error-container/30 dark:hover:bg-dark-error-container/30 hover:text-light-error dark:hover:text-dark-error cursor-pointer"><span
                                                        class="material-symbols-outlined text-title-sm">delete</span></button>
                                            </form>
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

<script>
    function openEditModal(user) {
        document.getElementById('edit_user_id').value = user.id;
        const badge = document.getElementById('editUserBadge');
        if (badge) badge.textContent = user.username || ('#' + user.id);
        document.getElementById('edit_username').value = user.username;
        document.getElementById('edit_email').value = user.email || '';
        document.getElementById('edit_full_name').value = user.full_name || '';
        document.getElementById('edit_role').value = user.role;
        const facEl = document.getElementById('edit_facility');
        if (facEl) facEl.value = user.facility || 'main';
        const deptEl = document.getElementById('edit_department');
        if (deptEl) deptEl.value = user.department || '';
        document.getElementById('edit_is_active').checked = (user.is_active === true || user.is_active === 't' || user.is_active == 1);

        document.querySelectorAll('[id^="edit_module_"]').forEach(el => el.checked = false);

        if (user.module_access) {
            let modules = [];
            try {
                modules = JSON.parse(user.module_access);
            } catch (e) {
                console.error("Invalid JSON for module_access", e);
            }

            if (Array.isArray(modules)) {
                modules.forEach(mod => {
                    const el = document.getElementById('edit_module_' + mod);
                    if (el) el.checked = true;
                });
            }
        } else {
            document.querySelectorAll('[id^="edit_module_"]').forEach(el => el.checked = true);
        }

        if (typeof toggleInlinePanel === 'function') {
            toggleInlinePanel('editUserPanel', true, { focusSelector: '#edit_username', resetDirtyFromCurrent: true });
        }
    }

    function openPasswordModal(userId, username) {
        document.getElementById('password_user_id').value = userId;
        const badge = document.getElementById('pwUserBadge');
        if (badge) badge.textContent = username || ('User #' + userId);
        if (typeof toggleInlinePanel === 'function') {
            toggleInlinePanel('passwordUserPanel', true, { focusSelector: '#reset_new_pass', resetDirtyFromCurrent: true });
        }
    }
</script>

<?php require_once '../../includes/footer.php'; ?>
