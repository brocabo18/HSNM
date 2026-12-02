<?php
require_once '../../config.php';
requireLogin();

// Check admin access
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: " . BASE_URL . "/index");
    exit;
}

$success_msg = '';
$error_msg = '';

// Handle User Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add_user') {
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';
        $email = $_POST['email'] ?? '';
        $full_name = $_POST['full_name'] ?? '';
        $full_name = $_POST['full_name'] ?? '';
        $role = $_POST['role'] ?? 'viewer';
        $module_access = isset($_POST['modules']) ? json_encode($_POST['modules']) : null;

        if ($username && $password) {
            // Check Duplicates
            $check = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ? OR email = ?");
            $check->execute([$username, $email]);
            if ($check->fetchColumn() > 0) {
                $error_msg = "Error: Username or Email already exists.";
            } else {
                try {
                    $hashed = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("INSERT INTO users (username, password, email, full_name, role, module_access) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$username, $hashed, $email, $full_name, $role, $module_access]);
                    $new_user_id = $pdo->lastInsertId();
                    logAudit($pdo, 'create_user', "Created user | Username: $username | Full Name: $full_name | Email: $email | Role: $role", 'user', $new_user_id);
                    $success_msg = "User created successfully.";
                } catch (Exception $e) {
                    $error_msg = "Error creating user: " . $e->getMessage();
                }
            }
        }
    } elseif ($_POST['action'] === 'edit_user') {
        $id = $_POST['user_id'] ?? 0;
        $username = $_POST['username'] ?? '';
        $email = $_POST['email'] ?? '';
        $full_name = $_POST['full_name'] ?? '';
        $role = $_POST['role'] ?? 'viewer';
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        $module_access = isset($_POST['modules']) ? json_encode($_POST['modules']) : null;

        if ($id) {
            // Check Duplicates (excluding current ID)
            $check = $pdo->prepare("SELECT COUNT(*) FROM users WHERE (username = ? OR email = ?) AND id != ?");
            $check->execute([$username, $email, $id]);
            if ($check->fetchColumn() > 0) {
                $error_msg = "Error: Username or Email already exists.";
            } else {
                try {
                    $stmt = $pdo->prepare("UPDATE users SET username=?, email=?, full_name=?, role=?, is_active=?, module_access=? WHERE id=?");
                    $stmt->execute([$username, $email, $full_name, $role, $is_active, $module_access, $id]);
                    logAudit($pdo, 'update_user', "Updated user | ID: $id | Username: $username | Full Name: $full_name | Email: $email | Role: $role | Active: $is_active", 'user', $id);
                    $success_msg = "User updated successfully.";
                } catch (Exception $e) {
                    $error_msg = "Error updating user: " . $e->getMessage();
                }
            }
        }
    } elseif ($_POST['action'] === 'delete_user') {
        $id = $_POST['user_id'] ?? 0;
        if ($id && $id != $_SESSION['user_id']) { // Can't delete self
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
                $error_msg = "Error deleting user: " . $e->getMessage();
            }
        } else {
            $error_msg = "Cannot delete your own account.";
        }
    } elseif ($_POST['action'] === 'reset_password') {
        $id = $_POST['user_id'] ?? 0;
        $new_password = $_POST['new_password'] ?? '';

        if ($id && $new_password) {
            try {
                $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE users SET password=? WHERE id=?");
                $stmt->execute([$hashed, $id]);
                logAudit($pdo, 'reset_password', "Password reset for user ID $id", 'user', $id);
                $success_msg = "Password reset successfully.";
            } catch (Exception $e) {
                $error_msg = "Error resetting password: " . $e->getMessage();
            }
        }
    }
}

$isAjaxPost = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || (isset($_POST['ajax']) && $_POST['ajax'] === '1');
if ($isAjaxPost && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $ok = empty($error_msg);
    echo json_encode([
        'ok' => $ok,
        'message' => $ok ? ($success_msg ?: 'Saved successfully.') : $error_msg,
    ]);
    exit;
}

// Fetch Users
$users = $pdo->query("SELECT * FROM users ORDER BY created_at DESC")->fetchAll();

$page_title = "Settings";
require_once '../../includes/header.php';
require_once '../../includes/sidebar.php';
?>

<main data-hsnm-workspace class="flex-1 min-w-0 overflow-y-auto custom-scrollbar bg-light-background dark:bg-dark-background print:overflow-visible">
    <div class="w-full max-w-[1680px] mx-auto px-gutter-md lg:px-page-margin py-gutter-lg flex flex-col gap-gutter-lg relative z-10">
    <header class="flex flex-col md:flex-row md:items-center justify-between gap-gutter-md">
        <div>
            <div class="flex items-center gap-gutter-sm mb-1">
                <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-light-primary dark:text-dark-primary uppercase">Administration</span>
            </div>
            <h1 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">Settings</h1>
            <p class="font-body text-body-md text-light-outline dark:text-dark-outline mt-0.5">Manage user accounts, role permissions, and system configuration.</p>
        </div>
        <button type="button" onclick="toggleInlinePanel('addUserPanel')"
            class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer transition-all">
            <span class="material-symbols-outlined text-title-md">person_add</span>
            <span>Add User</span>
        </button>
    </header>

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
            <span id="ajax-toast-text" class="font-body text-body-md text-light-on-surface dark:text-dark-on-surface truncate"></span>
        </div>
        <button type="button" onclick="document.getElementById('ajax-toast').classList.add('hidden');document.getElementById('ajax-toast').classList.remove('flex');" class="ml-3 text-light-outline dark:text-dark-outline cursor-pointer"><span class="material-symbols-outlined text-[18px]">close</span></button>
    </div>

    <?php
    $sfc = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
    $slbl = 'font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant';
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
            <input type="hidden" name="action" value="edit_user">
            <input type="hidden" name="user_id" id="edit_user_id">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-gutter-md">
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
                        <th class="px-6 py-4 text-xs font-bold text-slate-500 uppercase">Username</th>
                        <th class="px-6 py-4 text-xs font-bold text-slate-500 uppercase">Full Name</th>
                        <th class="px-6 py-4 text-xs font-bold text-slate-500 uppercase">Email</th>
                        <th class="px-6 py-4 text-xs font-bold text-slate-500 uppercase">Role</th>
                        <th class="px-6 py-4 text-xs font-bold text-slate-500 uppercase">Status</th>
                        <th class="px-6 py-4 text-xs font-bold text-slate-500 uppercase">Last Login</th>
                        <th class="px-6 py-4 text-xs font-bold text-slate-500 uppercase text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#232b3d]/50">
                    <?php foreach ($users as $user): ?>
                        <tr class="hover:bg-white/5 transition-colors">
                            <td class="px-6 py-4 text-sm font-medium text-slate-900 dark:text-white">
                                <?= htmlspecialchars($user['username']) ?>
                            </td>
                            <td class="px-6 py-4 text-sm text-slate-600 dark:text-slate-400">
                                <?= htmlspecialchars($user['full_name'] ?? '-') ?>
                            </td>
                            <td class="px-6 py-4 text-sm text-slate-600 dark:text-slate-400">
                                <?= htmlspecialchars($user['email'] ?? '-') ?>
                            </td>
                            <td class="px-6 py-4">
                                <span class="px-2 py-1 bg-primary/10 text-primary rounded text-xs font-bold uppercase">
                                    <?= htmlspecialchars($user['role']) ?>
                                </span>
                            </td>
                            <td class="px-6 py-4">
                                <?php if ($user['is_active']): ?>
                                    <span
                                        class="px-2 py-1 bg-emerald-500/10 text-emerald-500 rounded text-xs font-bold">Active</span>
                                <?php else: ?>
                                    <span class="px-2 py-1 bg-red-500/10 text-red-500 rounded text-xs font-bold">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 text-sm text-slate-500 font-mono">
                                <?= $user['last_login'] ? date('M d, Y H:i', strtotime($user['last_login'])) : 'Never' ?>
                            </td>
                            <td class="px-6 py-4 text-right whitespace-nowrap">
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
        document.getElementById('edit_is_active').checked = user.is_active == 1;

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