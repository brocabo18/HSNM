<?php
require_once '../../config.php';
requireModuleAccess('ihoms_links');

// ── Auto-create table if not yet migrated ────────────────────────────────────
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ihoms_links (
            id          SERIAL PRIMARY KEY,
            system_name VARCHAR(255) NOT NULL,
            url         TEXT NOT NULL,
            category    VARCHAR(100) DEFAULT '',
            description TEXT DEFAULT '',
            status      VARCHAR(50) DEFAULT 'Active',
            remarks     TEXT DEFAULT '',
            created_at  TIMESTAMP DEFAULT NOW(),
            updated_at  TIMESTAMP DEFAULT NOW()
        );
        CREATE INDEX IF NOT EXISTS idx_ihoms_links_category ON ihoms_links(category);
        CREATE INDEX IF NOT EXISTS idx_ihoms_links_status   ON ihoms_links(status);
    ");
} catch (Exception $e) {
    // Silently ignore if table already exists or index already exists
}

$success_msg = $error_msg = '';

// ── CRUD ─────────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error_msg = "Security validation failed. Please refresh and try again.";
    } elseif ($_POST['action'] === 'add_link') {
        $system_name = trim($_POST['system_name'] ?? '');
        $url = trim($_POST['url'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $status = $_POST['status'] ?? 'Active';
        $remarks = trim($_POST['remarks'] ?? '');

        if (empty($system_name) || empty($url)) {
            $error_msg = "System Name and URL are required.";
        } elseif (!isValidHttpUrl($url)) {
            $error_msg = "Invalid URL. Only valid http:// or https:// URLs are permitted.";
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO ihoms_links (system_name, url, category, description, status, remarks, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
                $stmt->execute([$system_name, $url, $category, $description, $status, $remarks]);
                $new_link_id = $pdo->lastInsertId();
                $add_lnk_detail = "Added IS Link | Name: $system_name | URL: $url | Category: $category | Status: $status";
                if ($description)
                    $add_lnk_detail .= " | Desc: $description";
                if ($remarks)
                    $add_lnk_detail .= " | Remarks: $remarks";
                logAudit($pdo, 'add_is_link', $add_lnk_detail, 'ihoms_links', $new_link_id);
                /* logChangelog($pdo, 'feature', 'IS Links', "Added IS Link: $system_name", "URL: $url | Category: $category | Status: $status"); removed */
                $success_msg = "IS Link '$system_name' added successfully.";
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error adding link');
            }
        }
    } elseif ($_POST['action'] === 'edit_link') {
        $id = (int) ($_POST['id'] ?? 0);
        $system_name = trim($_POST['system_name'] ?? '');
        $url = trim($_POST['url'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $status = $_POST['status'] ?? 'Active';
        $remarks = trim($_POST['remarks'] ?? '');

        if (empty($system_name) || empty($url)) {
            $error_msg = "System Name and URL are required.";
        } elseif (!isValidHttpUrl($url)) {
            $error_msg = "Invalid URL. Only valid http:// or https:// URLs are permitted.";
        } elseif ($id > 0) {
            try {
                $stmt = $pdo->prepare("UPDATE ihoms_links SET system_name=?, url=?, category=?, description=?, status=?, remarks=?, updated_at=NOW() WHERE id=?");
                $stmt->execute([$system_name, $url, $category, $description, $status, $remarks, $id]);
                $upd_lnk_detail = "Updated IS Link | ID: $id | Name: $system_name | URL: $url | Category: $category | Status: $status";
                if ($description)
                    $upd_lnk_detail .= " | Desc: $description";
                if ($remarks)
                    $upd_lnk_detail .= " | Remarks: $remarks";
                logAudit($pdo, 'update_is_link', $upd_lnk_detail, 'ihoms_links', $id);
                /* logChangelog($pdo, 'enhancement', 'IS Links', "Updated IS Link: $system_name", "URL: $url | Category: $category | Status: $status"); removed */
                $success_msg = "IS Link updated successfully.";
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error updating link');
            }
        }
    } elseif ($_POST['action'] === 'delete_link') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                $snap = $pdo->prepare("SELECT * FROM ihoms_links WHERE id = ?");
                $snap->execute([$id]);
                $del_lnk = $snap->fetch(PDO::FETCH_ASSOC);
                $del_lnk_detail = "Deleted IS Link ID $id";
                if ($del_lnk) {
                    $del_lnk_detail = "Deleted IS Link | ID: $id | Name: {$del_lnk['system_name']} | URL: {$del_lnk['url']} | Category: {$del_lnk['category']} | Status: {$del_lnk['status']}";
                    if ($del_lnk['remarks'])
                        $del_lnk_detail .= " | Remarks: {$del_lnk['remarks']}";
                }
                $stmt = $pdo->prepare("DELETE FROM ihoms_links WHERE id = ?");
                $stmt->execute([$id]);
                logAudit($pdo, 'delete_is_link', $del_lnk_detail, 'ihoms_links', $id);
                /* if ($del_lnk) logChangelog($pdo, 'bugfix', 'IS Links', "Removed IS Link: ...", ...); removed — data changes not tracked in changelog */
                $success_msg = "IS Link deleted successfully.";
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error deleting link');
            }
        }
    }
}

$isAjaxPost = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || (isset($_POST['ajax']) && $_POST['ajax'] === '1');
if ($isAjaxPost && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $ok = empty($error_msg);
    try {
        $tl = (int)($pdo->query("SELECT COUNT(*) FROM ihoms_links")->fetchColumn() ?: 0);
        $al = (int)($pdo->query("SELECT COUNT(*) FROM ihoms_links WHERE status = 'Active'")->fetchColumn() ?: 0);
        $il = (int)($pdo->query("SELECT COUNT(*) FROM ihoms_links WHERE status != 'Active'")->fetchColumn() ?: 0);
        $tc = (int)($pdo->query("SELECT COUNT(DISTINCT category) FROM ihoms_links WHERE category IS NOT NULL AND category != ''")->fetchColumn() ?: 0);
    } catch (Exception $e) {
        $tl = $al = $il = $tc = 0;
    }
    echo json_encode([
        'ok' => $ok,
        'message' => $ok ? ($success_msg ?: 'Saved successfully.') : $error_msg,
        'stats' => [
            'total'      => $tl,
            'active'     => $al,
            'inactive'   => $il,
            'categories' => $tc,
        ],
    ]);
    exit;
}

// ── Filters ───────────────────────────────────────────────────────────────────
$search_term = $_GET['search'] ?? '';
$filter_category = $_GET['category'] ?? 'All';
$filter_status = $_GET['status'] ?? 'All';
$view_mode = $_GET['view'] ?? 'card'; // 'card' or 'table'

$where_clauses = ["1=1"];
$params = [];

if ($search_term) {
    $where_clauses[] = "(system_name ILIKE ? OR url ILIKE ? OR category ILIKE ? OR description ILIKE ? OR remarks ILIKE ?)";
    $term = "%$search_term%";
    for ($i = 0; $i < 5; $i++)
        $params[] = $term;
}

if ($filter_category !== 'All' && !empty($filter_category)) {
    $where_clauses[] = "category = ?";
    $params[] = $filter_category;
}

if ($filter_status !== 'All' && !empty($filter_status)) {
    $where_clauses[] = "status = ?";
    $params[] = $filter_status;
}

$where_sql = implode(' AND ', $where_clauses);

// Fetch all distinct categories for filter dropdown
try {
    $categories = $pdo->query("SELECT DISTINCT category FROM ihoms_links WHERE category IS NOT NULL AND category != '' ORDER BY category ASC")->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $categories = [];
}

// Fetch links
try {
    $stmt = $pdo->prepare("SELECT * FROM ihoms_links WHERE $where_sql ORDER BY category ASC, system_name ASC");
    $stmt->execute($params);
    $links = $stmt->fetchAll();
} catch (Exception $e) {
    $links = [];
    $error_msg = hsnmSafeError($e, 'Error loading data');
}

// Stats
try {
    $total_links = (int)($pdo->query("SELECT COUNT(*) FROM ihoms_links")->fetchColumn() ?: 0);
    $active_links = (int)($pdo->query("SELECT COUNT(*) FROM ihoms_links WHERE status = 'Active'")->fetchColumn() ?: 0);
    $inactive_links = (int)($pdo->query("SELECT COUNT(*) FROM ihoms_links WHERE status != 'Active'")->fetchColumn() ?: 0);
    $total_categories = count($categories);
    $showing_links = count($links);
} catch (Exception $e) {
    $total_links = $active_links = $inactive_links = $total_categories = $showing_links = 0;
}

$page_title = "IS Links";
require_once '../../includes/header.php';
require_once '../../includes/sidebar.php';
?>

<main data-hsnm-workspace class="flex-1 min-w-0 overflow-y-auto custom-scrollbar bg-light-background dark:bg-dark-background print:overflow-visible">
    <div class="w-full max-w-[1680px] mx-auto px-gutter-md lg:px-page-margin py-gutter-lg flex flex-col gap-gutter-lg relative z-10">
    <header class="flex flex-col md:flex-row md:items-center justify-between gap-gutter-md no-print">
        <div>
            <div class="flex items-center gap-gutter-sm mb-1">
                <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-light-primary dark:text-dark-primary uppercase">Information Systems</span>
            </div>
            <h1 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">IS Links</h1>
            <p class="font-body text-body-md text-light-outline dark:text-dark-outline mt-0.5">IHOMS Information System URLs &amp; Quick Access Directory.</p>
        </div>
        <div class="no-print flex flex-wrap items-center gap-gutter-sm">
            <div class="flex rounded border border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container-low dark:bg-dark-surface-container-low overflow-hidden">
                <a href="?view=card&search=<?= urlencode($search_term) ?>&category=<?= urlencode($filter_category) ?>&status=<?= urlencode($filter_status) ?>"
                    class="px-3 py-2 flex items-center gap-1.5 font-label text-label-md transition-colors <?= $view_mode === 'card' ? 'bg-light-primary-container text-light-on-primary-container' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>">
                    <span class="material-symbols-outlined text-[16px]">grid_view</span> Cards
                </a>
                <a href="?view=table&search=<?= urlencode($search_term) ?>&category=<?= urlencode($filter_category) ?>&status=<?= urlencode($filter_status) ?>"
                    class="px-3 py-2 flex items-center gap-1.5 font-label text-label-md transition-colors border-l border-light-outline-variant dark:border-dark-outline-variant <?= $view_mode === 'table' ? 'bg-light-primary-container text-light-on-primary-container' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>">
                    <span class="material-symbols-outlined text-[16px]">table_rows</span> Table
                </a>
            </div>
            <button type="button" onclick="toggleInlinePanel('addLinkPanel')" class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer transition-all">
                <span class="material-symbols-outlined text-title-md">add</span>
                <span>Add IS Link</span>
            </button>
        </div>
    </header>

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
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Total Systems</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">link</span>
            </div>
            <span data-kpi="total" class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($total_links) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Registered links</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Active</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">check_circle</span>
            </div>
            <span data-kpi="active" class="font-headline text-headline-md tabular-nums text-light-primary dark:text-dark-primary"><?= number_format($active_links) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Online &amp; accessible</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Inactive</span>
                <span class="material-symbols-outlined text-title-md text-amber-500">link_off</span>
            </div>
            <span data-kpi="inactive" class="font-headline text-headline-md tabular-nums text-amber-500"><?= number_format($inactive_links) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Offline / decommissioned</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Categories</span>
                <span class="material-symbols-outlined text-title-md text-indigo-400">folder</span>
            </div>
            <span data-kpi="categories" class="font-headline text-headline-md tabular-nums text-indigo-400"><?= number_format($total_categories) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">System modules</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm col-span-2 sm:col-span-1">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Showing</span>
                <span class="material-symbols-outlined text-title-md text-sky-500">filter_list</span>
            </div>
            <span data-kpi="showing" class="font-headline text-headline-md tabular-nums text-sky-500"><?= number_format($showing_links) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Current view count</span>
        </div>
    </section>

    <?php
    $lfc = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
    $llbl = 'font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant';
    ?>

    <!-- Inline AJAX Panel 1: Add IS Link -->
    <section id="addLinkPanel" data-panel-group="links" aria-labelledby="inline-add-link-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">add_link</span>
                <h2 id="inline-add-link-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Add IS Link</h2>
            </div>
            <button type="button" data-close-panel="addLinkPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <span class="material-symbols-outlined text-[18px]">close</span> Close
            </button>
        </div>
        <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
        <form method="POST" data-ajax-form class="flex flex-col gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="add_link">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-gutter-md">
                <label class="sm:col-span-2 flex flex-col gap-gutter-xs"><span class="<?= $llbl ?>">System Name <span class="text-light-error dark:text-dark-error">*</span></span><input type="text" name="system_name" placeholder="e.g. IHOMS Patient Portal" required class="<?= $lfc ?>"></label>
                <label class="sm:col-span-2 flex flex-col gap-gutter-xs"><span class="<?= $llbl ?>">URL <span class="text-light-error dark:text-dark-error">*</span></span><input type="url" name="url" placeholder="https://..." required class="<?= $lfc ?> font-mono"></label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $llbl ?>">Category</span>
                    <input type="text" name="category" placeholder="e.g. Clinical, Finance, Admin" list="category-list" class="<?= $lfc ?>">
                    <datalist id="category-list"><?php foreach ($categories as $cat): ?><option value="<?= htmlspecialchars($cat) ?>"><?php endforeach; ?></datalist>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $llbl ?>">Status</span>
                    <select name="status" class="<?= $lfc ?> cursor-pointer"><option value="Active">Active</option><option value="Inactive">Inactive</option></select>
                </label>
                <label class="sm:col-span-2 flex flex-col gap-gutter-xs"><span class="<?= $llbl ?>">Remarks</span><input type="text" name="remarks" placeholder="Optional remarks" class="<?= $lfc ?>"></label>
                <label class="sm:col-span-2 lg:col-span-4 flex flex-col gap-gutter-xs"><span class="<?= $llbl ?>">Description</span><textarea name="description" rows="2" placeholder="Brief description of the system..." class="<?= $lfc ?> resize-y"></textarea></label>
            </div>
            <div class="flex justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="addLinkPanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
                <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Save Link</button>
            </div>
        </form>
    </section>

    <!-- Inline AJAX Panel 2: Edit IS Link -->
    <section id="editLinkPanel" data-panel-group="links" data-inline-edit-panel aria-labelledby="inline-edit-link-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">edit</span>
                <h2 id="inline-edit-link-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Edit IS Link</h2>
                <span id="editLinkBadge" class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high font-label text-label-sm text-light-primary dark:text-dark-primary"></span>
            </div>
            <button type="button" data-close-panel="editLinkPanel" class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <span class="material-symbols-outlined text-[18px]">close</span> Close
            </button>
        </div>
        <div data-panel-error class="hidden mb-gutter-md p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md"></div>
        <form method="POST" data-ajax-form data-reset-on-success="false" class="flex flex-col gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="edit_link">
            <input type="hidden" name="id" id="edit_id">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-gutter-md">
                <label class="sm:col-span-2 flex flex-col gap-gutter-xs"><span class="<?= $llbl ?>">System Name <span class="text-light-error dark:text-dark-error">*</span></span><input type="text" name="system_name" id="edit_system_name" required class="<?= $lfc ?>"></label>
                <label class="sm:col-span-2 flex flex-col gap-gutter-xs"><span class="<?= $llbl ?>">URL <span class="text-light-error dark:text-dark-error">*</span></span><input type="url" name="url" id="edit_url" required class="<?= $lfc ?> font-mono"></label>
                <label class="flex flex-col gap-gutter-xs"><span class="<?= $llbl ?>">Category</span><input type="text" name="category" id="edit_category" list="category-list" class="<?= $lfc ?>"></label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="<?= $llbl ?>">Status</span>
                    <select name="status" id="edit_status" class="<?= $lfc ?> cursor-pointer"><option value="Active">Active</option><option value="Inactive">Inactive</option></select>
                </label>
                <label class="sm:col-span-2 flex flex-col gap-gutter-xs"><span class="<?= $llbl ?>">Remarks</span><input type="text" name="remarks" id="edit_remarks" class="<?= $lfc ?>"></label>
                <label class="sm:col-span-2 lg:col-span-4 flex flex-col gap-gutter-xs"><span class="<?= $llbl ?>">Description</span><textarea name="description" id="edit_description" rows="2" class="<?= $lfc ?> resize-y"></textarea></label>
            </div>
            <div class="flex justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="editLinkPanel" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">Cancel</button>
                <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container text-light-on-primary-container hover:brightness-105 font-label text-label-lg cursor-pointer">Save Changes</button>
            </div>
        </form>
    </section>

    <!-- Filter / Control Bar -->
    <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md no-print">
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="view" value="<?= htmlspecialchars($view_mode) ?>">
            <div class="relative flex-1 min-w-[200px]">
                <span class="material-symbols-outlined absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm">search</span>
                <input type="text" name="search" id="searchInput" value="<?= htmlspecialchars($search_term) ?>" placeholder="Search system name, URL, category..." class="w-full pl-9 pr-3 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-900 dark:text-white placeholder-slate-400 focus:outline-none focus:border-primary">
            </div>

            <input type="hidden" name="category" id="hid_category" value="<?= htmlspecialchars($filter_category) ?>">
            <input type="hidden" name="status"   id="hid_il_status" value="<?= htmlspecialchars($filter_status) ?>">
            <?php
            $il_ac=''; $il_av='';
            if($filter_category!=='All'&&$filter_category!==''){$il_ac='category'; $il_av=$filter_category;}
            elseif($filter_status!=='All'&&$filter_status!=='') {$il_ac='il_status';$il_av=$filter_status;}
            ?>
            <select id="il_cat" onchange="ilOnCat(this.value)" class="px-2.5 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 focus:outline-none focus:border-primary">
                <option value="">Filter by...</option>
                <option value="category"  <?= $il_ac==='category' ?'selected':'' ?>>Category</option>
                <option value="il_status" <?= $il_ac==='il_status'?'selected':'' ?>>Status</option>
            </select>
            <select id="il_val" onchange="ilApply(this.value)" class="<?= $il_ac?'':'hidden' ?> px-2.5 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 focus:outline-none focus:border-primary">
            </select>
            <?php if($il_ac): ?>
            <div class="inline-flex items-center gap-1 px-2.5 py-1 bg-primary/10 border border-primary/20 text-primary text-xs font-semibold rounded-lg">
                <span class="material-symbols-outlined text-[13px]">filter_alt</span>
                <?= htmlspecialchars($il_av) ?>
                <a href="?search=<?= urlencode($search_term) ?>&view=<?= urlencode($view_mode) ?>" class="ml-1 text-primary/60 hover:text-red-500" title="Clear">
                    <span class="material-symbols-outlined text-[14px]">close</span>
                </a>
            </div>
            <?php endif; ?>
            <button type="submit" class="px-3.5 py-1.5 text-xs font-bold rounded-lg bg-primary hover:bg-primary-hover text-white transition-all shadow-sm">
                Filter
            </button>
            <?php if ($search_term || $filter_category !== 'All' || $filter_status !== 'All'): ?>
                <a href="index.php?view=<?= urlencode($view_mode) ?>" class="px-2.5 py-1.5 text-xs font-medium text-red-500 hover:text-red-600 transition-colors">
                    Clear
                </a>
            <?php endif; ?>
            <script>
            const _ilO={category:<?= json_encode(array_values($categories)) ?>,il_status:['Active','Inactive']};
            const _ilAC=<?= json_encode($il_ac) ?>,_ilAV=<?= json_encode($il_av) ?>;
            const _ilHidMap={category:'hid_category',il_status:'hid_il_status'};
            function ilOnCat(c){
                const v=document.getElementById('il_val');
                if(!c){v.classList.add('hidden');return;}
                Object.keys(_ilHidMap).forEach(function(k){if(k!==c){const h=document.getElementById(_ilHidMap[k]);if(h)h.value='All';}});
                v.innerHTML='<option value="All">All</option>';
                (_ilO[c]||[]).forEach(function(o){const e=document.createElement('option');e.value=o;e.textContent=o;if(c===_ilAC&&o===_ilAV)e.selected=true;v.appendChild(e);});
                v.classList.remove('hidden');
            }
            function ilApply(val){
                const c=document.getElementById('il_cat').value;if(!c)return;
                const h=document.getElementById(_ilHidMap[c]);if(h)h.value=val;
                document.getElementById('il_cat').closest('form').submit();
            }
            document.addEventListener('DOMContentLoaded',function(){if(_ilAC)ilOnCat(_ilAC);});
            </script>
        </form>
    </div>

    <div data-hsnm-refresh="table">
    <?php if ($view_mode === 'card'): ?>
        <!-- ── CARD VIEW ─────────────────────────────────────────────────────────── -->
        <?php if (empty($links)): ?>
            <div class="text-center py-24 text-slate-400">
                <span class="material-symbols-outlined text-[64px] mb-4 block opacity-30">link_off</span>
                <p class="text-lg font-medium">No IS links found.</p>
                <p class="text-sm mt-1">Add your first information system link using the button above.</p>
            </div>
        <?php else: ?>
            <?php
            // Group by category
            $grouped = [];
            foreach ($links as $link) {
                $cat = $link['category'] ?: 'Uncategorized';
                $grouped[$cat][] = $link;
            }
            ksort($grouped);
            ?>
            <?php foreach ($grouped as $cat => $cat_links): ?>
                <div class="mb-8">
                    <h3 class="text-xs font-bold text-slate-500 uppercase tracking-widest mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-[14px]">folder</span>
                        <?= htmlspecialchars($cat) ?>
                        <span class="bg-slate-100 dark:bg-[#232b3d] text-slate-500 rounded-full px-2 py-0.5 text-[10px]">
                            <?= count($cat_links) ?>
                        </span>
                    </h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
                        <?php foreach ($cat_links as $link): ?>
                            <div
                                class="group bg-white dark:bg-[#1a2130] border border-slate-200 dark:border-[#232b3d] rounded-2xl p-5 hover:border-primary/40 hover:shadow-lg hover:shadow-primary/5 transition-all duration-200 flex flex-col">
                                <!-- Top Row -->
                                <div class="flex items-start justify-between mb-3">
                                    <div
                                        class="bg-primary/10 size-10 rounded-xl flex items-center justify-center text-primary flex-shrink-0">
                                        <span class="material-symbols-outlined text-[20px]">language</span>
                                    </div>
                                    <div class="flex items-center gap-1">
                                        <?php if (strtolower($link['status']) === 'active'): ?>
                                            <span
                                                class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-500 bg-emerald-500/10 px-2 py-0.5 rounded-full">
                                                <span class="size-1.5 rounded-full bg-emerald-500"></span>Active
                                            </span>
                                        <?php else: ?>
                                            <span
                                                class="inline-flex items-center gap-1 text-[10px] font-bold text-slate-400 bg-slate-100 dark:bg-[#232b3d] px-2 py-0.5 rounded-full">
                                                <span class="size-1.5 rounded-full bg-slate-400"></span>Inactive
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Name & Description -->
                                <h4 class="text-sm font-bold text-slate-900 dark:text-white mb-1 truncate"
                                    title="<?= htmlspecialchars($link['system_name']) ?>">
                                    <?= htmlspecialchars($link['system_name']) ?>
                                </h4>
                                <?php if (!empty($link['description'])): ?>
                                    <p class="text-xs text-slate-500 mb-3 line-clamp-2 flex-1">
                                        <?= htmlspecialchars($link['description']) ?>
                                    </p>
                                <?php else: ?>
                                    <p class="flex-1"></p>
                                <?php endif; ?>

                                <!-- URL preview -->
                                <div class="text-[10px] text-slate-400 font-mono truncate mb-4"
                                    title="<?= htmlspecialchars($link['url']) ?>">
                                    <?= htmlspecialchars($link['url']) ?>
                                </div>

                                <!-- Actions -->
                                <div class="flex items-center gap-2 mt-auto">
                                    <a href="<?= safeHref($link['url']) ?>" target="_blank" rel="noopener noreferrer"
                                        class="flex-1 flex items-center justify-center gap-1.5 h-8 rounded-lg bg-primary text-white text-xs font-bold hover:bg-primary/90 transition-colors">
                                        <span class="material-symbols-outlined text-[15px]">open_in_new</span> Open
                                    </a>
                                    <button onclick='openEditModal(<?= hsnmJsonAttr($link) ?>)'
                                        class="h-8 w-8 flex items-center justify-center rounded-lg hover:bg-primary/10 hover:text-primary text-slate-400 transition-colors">
                                        <span class="material-symbols-outlined text-[18px]">edit</span>
                                    </button>
                                    <form method="POST" data-ajax-form data-ajax-confirm="Delete IS link <?= htmlspecialchars($link['system_name'], ENT_QUOTES) ?>?" data-reset-on-success="false" data-close-on-success="false" class="inline">
                                        <?= getCsrfInput() ?>
                                        <input type="hidden" name="action" value="delete_link">
                                        <input type="hidden" name="id" value="<?= $link['id'] ?>">
                                        <button type="submit"
                                            class="h-8 w-8 flex items-center justify-center rounded-lg hover:bg-red-500/10 hover:text-red-500 text-slate-400 transition-colors cursor-pointer">
                                            <span class="material-symbols-outlined text-[18px]">delete</span>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

    <?php else: ?>
        <!-- ── TABLE VIEW ────────────────────────────────────────────────────────── -->
        <div
            class="bg-white dark:bg-[#1a2130] border border-slate-200 dark:border-[#232b3d] rounded-2xl overflow-hidden shadow-sm">
            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-white dark:bg-[#1a2130] border-b border-slate-200 dark:border-[#232b3d]">
                            <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">System
                                Name</th>
                            <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">URL</th>
                            <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Category
                            </th>
                            <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">
                                Description</th>
                            <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Status
                            </th>
                            <th class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Remarks
                            </th>
                            <th
                                class="px-4 py-3 text-[10px] font-bold text-slate-500 uppercase text-right whitespace-nowrap">
                                Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#232b3d]/50">
                        <?php if (empty($links)): ?>
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center text-slate-500">No IS links found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($links as $link): ?>
                                <tr class="hover:bg-white/5 transition-colors text-xs">
                                    <td class="px-4 py-3 font-medium text-slate-900 dark:text-white whitespace-nowrap">
                                        <?= htmlspecialchars($link['system_name']) ?>
                                    </td>
                                    <td class="px-4 py-3 font-mono text-primary max-w-[280px] truncate"
                                        title="<?= htmlspecialchars($link['url']) ?>">
                                        <a href="<?= safeHref($link['url']) ?>" target="_blank" rel="noopener noreferrer"
                                            class="hover:underline flex items-center gap-1">
                                            <?= htmlspecialchars($link['url']) ?>
                                            <span class="material-symbols-outlined text-[12px]">open_in_new</span>
                                        </a>
                                    </td>
                                    <td class="px-4 py-3 text-slate-500 whitespace-nowrap">
                                        <?= htmlspecialchars($link['category'] ?: '-') ?>
                                    </td>
                                    <td class="px-4 py-3 text-slate-500 max-w-[200px] truncate"
                                        title="<?= htmlspecialchars($link['description'] ?? '') ?>">
                                        <?= htmlspecialchars($link['description'] ?: '-') ?>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <?php if (strtolower($link['status']) === 'active'): ?>
                                            <span
                                                class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-500 bg-emerald-500/10 px-2 py-0.5 rounded-full">
                                                <span class="size-1.5 rounded-full bg-emerald-500"></span>Active
                                            </span>
                                        <?php else: ?>
                                            <span
                                                class="inline-flex items-center gap-1 text-[10px] font-bold text-slate-400 bg-slate-100 dark:bg-[#232b3d] px-2 py-0.5 rounded-full">
                                                <span class="size-1.5 rounded-full bg-slate-400"></span>Inactive
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3 text-slate-500 max-w-[150px] truncate">
                                        <?= htmlspecialchars($link['remarks'] ?: '-') ?>
                                    </td>
                                    <td class="px-4 py-3 text-right flex items-center justify-end gap-1">
                                        <a href="<?= safeHref($link['url']) ?>" target="_blank" rel="noopener noreferrer"
                                            class="p-1 hover:bg-primary/10 hover:text-primary text-slate-500 rounded-lg"
                                            title="Open">
                                            <span class="material-symbols-outlined text-[18px]">open_in_new</span>
                                        </a>
                                        <button onclick='openEditModal(<?= hsnmJsonAttr($link) ?>)'
                                            class="p-1 hover:bg-primary/10 hover:text-primary text-slate-500 rounded-lg">
                                            <span class="material-symbols-outlined text-[18px]">edit</span>
                                        </button>
                                        <form method="POST" data-ajax-form data-ajax-confirm="Delete IS link <?= htmlspecialchars($link['system_name'], ENT_QUOTES) ?>?" data-reset-on-success="false" data-close-on-success="false" class="inline">
                                            <?= getCsrfInput() ?>
                                            <input type="hidden" name="action" value="delete_link">
                                            <input type="hidden" name="id" value="<?= $link['id'] ?>">
                                            <button type="submit" class="p-1 hover:bg-red-500/10 hover:text-red-500 text-slate-500 rounded-lg cursor-pointer">
                                                <span class="material-symbols-outlined text-[18px]">delete</span>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
    </div>
</div>

<script>
    function openEditModal(item) {
        document.getElementById('edit_id').value = item.id || '';
        const badge = document.getElementById('editLinkBadge');
        if (badge) badge.textContent = item.system_name || ('#' + item.id);
        document.getElementById('edit_system_name').value = item.system_name || '';
        document.getElementById('edit_url').value = item.url || '';
        document.getElementById('edit_category').value = item.category || '';
        document.getElementById('edit_description').value = item.description || '';
        document.getElementById('edit_status').value = item.status || 'Active';
        document.getElementById('edit_remarks').value = item.remarks || '';
        if (typeof toggleInlinePanel === 'function') {
            toggleInlinePanel('editLinkPanel', true, { focusSelector: '#edit_system_name', resetDirtyFromCurrent: true });
        }
    }
</script>

<?php require_once '../../includes/footer.php'; ?>