<?php
require_once '../../config.php';
requireModuleAccess('ips_dhcp');

$success_msg = $error_msg = '';
$current_role = $_SESSION['role'] ?? 'viewer';
$can_edit     = in_array($current_role, ['admin', 'editor']);

// Base scope: active (non-deleted) computers whose ip_address is DHCP
$base_where = "deleted_at IS NULL AND ip_address ILIKE '%DHCP%'";

// ── Handle Filters (used by UI and Exports) ───────────────────────────────────
$search_term   = trim($_GET['search'] ?? '');
$filter_status = $_GET['status'] ?? 'All';
$filter_dept   = $_GET['dept'] ?? 'All';
$sort_by       = $_GET['sort'] ?? 'newest';
$limit_param   = $_GET['limit'] ?? '25';
$page          = max(1, (int)($_GET['page'] ?? 1));

$where_clauses = [$base_where];
$params = [];

if ($search_term !== '') {
    $mac_search = str_replace(':', '-', $search_term);
    $where_clauses[] = "(control_number ILIKE ? OR end_user ILIKE ? OR department ILIKE ? OR mac_address ILIKE ? OR system_unit ILIKE ? OR remarks ILIKE ? OR ip_address ILIKE ?)";
    $like = "%$search_term%";
    $like_mac = "%$mac_search%";
    array_push($params, $like, $like, $like, $like_mac, $like, $like, $like);
}

if ($filter_status !== 'All' && $filter_status !== '') {
    $where_clauses[] = "status = ?";
    $params[] = $filter_status;
}

if ($filter_dept !== 'All' && $filter_dept !== '') {
    $where_clauses[] = "department = ?";
    $params[] = $filter_dept;
}

$where_sql = implode(' AND ', $where_clauses);

$order_map = [
    'newest'        => 'id DESC',
    'ctrl_asc'      => 'control_number ASC, id ASC',
    'ctrl_desc'     => 'control_number DESC, id DESC',
    'dept_asc'      => 'department ASC, control_number ASC',
    'user_asc'      => 'end_user ASC, control_number ASC',
];
$order_sql = $order_map[$sort_by] ?? 'id DESC';

// ── Excel Export (.xlsx built via ZipArchive, scoped to DHCP computers) ───────
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    try {
        $stmt = $pdo->prepare("SELECT * FROM computers WHERE $where_sql ORDER BY $order_sql");
        $stmt->execute($params);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $buildings = ['ACIS','Bayanihan','Bio Safety','Capiz','Dietary','Frontline','HOPSS','Isolation','Lingap Baga','Medicine','OB-Gyne/Pedia','OPD','Orthopaedics','Surgery','Trauma','Wellness'];
        $floors    = ['GF','2F','3F','4F','5F','6F','7F'];
        $parse_loc = function(string $loc) use ($buildings, $floors): array {
            $rem = $loc; $b = ''; $f = '';
            foreach ($buildings as $bld) { if (stripos($rem, $bld) === 0) { $b = $bld; $rem = ltrim(substr($rem, strlen($bld))); break; } }
            foreach ($floors as $fl)    { if (stripos($rem, $fl) === 0)  { $f = $fl;  $rem = ltrim(substr($rem, strlen($fl)));  break; } }
            return [$b, $f, $rem];
        };

        $xmlEsc = fn($v) => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $sharedStrings = [];
        $ssi = function(string $s) use (&$sharedStrings): int {
            $key = array_search($s, $sharedStrings, true);
            if ($key === false) { $sharedStrings[] = $s; $key = count($sharedStrings) - 1; }
            return $key;
        };

        $headers = ['Control Number','Building','Floor','Department','End User','IP Mode','MAC Address','Status','System Unit','System Unit S/N','Endpoint Secure','Firewall','Encoded By','Remarks'];
        $cols    = ['A','B','C','D','E','F','G','H','I','J','K','L','M','N'];

        $rows = [];
        $headerRow = [];
        foreach ($headers as $h) { $headerRow[] = ['t' => 's', 'v' => $ssi($h)]; }
        $rows[] = $headerRow;

        foreach ($items as $item) {
            [$bld, $fl, $dept] = $parse_loc($item['department'] ?? '');
            $rows[] = [
                ['t' => 's', 'v' => $ssi($item['control_number'] ?? '')],
                ['t' => 's', 'v' => $ssi($bld)],
                ['t' => 's', 'v' => $ssi($fl)],
                ['t' => 's', 'v' => $ssi($dept)],
                ['t' => 's', 'v' => $ssi($item['end_user'] ?? '')],
                ['t' => 's', 'v' => $ssi($item['ip_address'] ?? 'DHCP')],
                ['t' => 's', 'v' => $ssi($item['mac_address'] ?? '')],
                ['t' => 's', 'v' => $ssi($item['status'] ?? 'Working')],
                ['t' => 's', 'v' => $ssi($item['system_unit'] ?? '')],
                ['t' => 's', 'v' => $ssi($item['system_unit_sn'] ?? '')],
                ['t' => 's', 'v' => $ssi(($item['endpoint_secure'] ?? '') === 'Y' ? 'Yes' : 'No')],
                ['t' => 's', 'v' => $ssi(($item['firewall'] ?? '') === 'Y' ? 'Yes' : 'No')],
                ['t' => 's', 'v' => $ssi($item['encoded_by'] ?? '')],
                ['t' => 's', 'v' => $ssi($item['remarks'] ?? '')],
            ];
        }

        $sheetXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $sheetXml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach ($rows as $ri => $row) {
            $rIdx = $ri + 1;
            $sheetXml .= "<row r=\"$rIdx\">";
            foreach ($row as $ci => $cell) {
                $ref = $cols[$ci] . $rIdx;
                $sheetXml .= "<c r=\"$ref\" t=\"s\"><v>{$cell['v']}</v></c>";
            }
            $sheetXml .= '</row>';
        }
        $sheetXml .= '</sheetData></worksheet>';

        $ssXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $ssXml .= '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . count($sharedStrings) . '" uniqueCount="' . count($sharedStrings) . '">';
        foreach ($sharedStrings as $s) { $ssXml .= '<si><t xml:space="preserve">' . $xmlEsc($s) . '</t></si>'; }
        $ssXml .= '</sst>';

        $stylesXml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $stylesXml .= '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $stylesXml .= '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>';
        $stylesXml .= '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>';
        $stylesXml .= '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>';
        $stylesXml .= '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>';
        $stylesXml .= '<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>';
        $stylesXml .= '</styleSheet>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="DHCP Computers" sheetId="1" r:id="rId1"/></sheets></workbook>';
        $wbRels      = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
        $rootRels    = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>';

        $tmpFile = tempnam(sys_get_temp_dir(), 'hsnm_dhcp_');
        $zip = new ZipArchive();
        $zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml',        $contentTypes);
        $zip->addFromString('_rels/.rels',                $rootRels);
        $zip->addFromString('xl/workbook.xml',            $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
        $zip->addFromString('xl/worksheets/sheet1.xml',   $sheetXml);
        $zip->addFromString('xl/sharedStrings.xml',       $ssXml);
        $zip->addFromString('xl/styles.xml',              $stylesXml);
        $zip->close();

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="dhcp_computers_' . date('Y-m-d_His') . '.xlsx"');
        header('Content-Length: ' . filesize($tmpFile));
        readfile($tmpFile);
        unlink($tmpFile);
        exit;
    } catch (Exception $e) {
        $error_msg = hsnmSafeError($e, 'Export failed');
    }
}

// ── CSV Export ────────────────────────────────────────────────────────────────
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="dhcp_computers_' . date('Y-m-d_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Control Number', 'Department / Location', 'End User', 'IP Mode', 'MAC Address', 'Status', 'System Unit', 'System Unit S/N', 'Endpoint Secure', 'Firewall', 'Encoded By', 'Remarks']);

    $stmt = $pdo->prepare("SELECT * FROM computers WHERE $where_sql ORDER BY $order_sql");
    $stmt->execute($params);
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($out, [
            escapeCsvField($r['control_number'] ?? ''),
            escapeCsvField($r['department'] ?? ''),
            escapeCsvField($r['end_user'] ?? ''),
            escapeCsvField($r['ip_address'] ?? 'DHCP'),
            escapeCsvField($r['mac_address'] ?? ''),
            escapeCsvField($r['status'] ?? 'Working'),
            escapeCsvField($r['system_unit'] ?? ''),
            escapeCsvField($r['system_unit_sn'] ?? ''),
            escapeCsvField(($r['endpoint_secure'] ?? '') === 'Y' ? 'Yes' : 'No'),
            escapeCsvField(($r['firewall'] ?? '') === 'Y' ? 'Yes' : 'No'),
            escapeCsvField($r['encoded_by'] ?? ''),
            escapeCsvField($r['remarks'] ?? ''),
        ]);
    }
    fclose($out);
    exit;
}

// ── POST: Assign Static IP or Update DHCP Computer IP/MAC/Remarks ─────────────
$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || isset($_POST['ajax']);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'assign_ip') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error_msg = "Security validation failed. Please refresh the page and try again.";
    } elseif (!$can_edit) {
        $error_msg = "You do not have permission to edit records.";
    } else {
        $comp_id  = (int)($_POST['id'] ?? 0);
        $new_ip   = trim($_POST['ip_address'] ?? '');
        $new_mac  = strtoupper(str_replace(':', '-', trim($_POST['mac_address'] ?? '')));
        $remarks  = trim($_POST['remarks'] ?? '');

        if ($comp_id <= 0 || $new_ip === '') {
            $error_msg = "Invalid computer ID or IP address.";
        } elseif (!in_array(strtolower($new_ip), ['dhcp', 'obtain', 'wifi', 'n/a'], true) && !filter_var($new_ip, FILTER_VALIDATE_IP)) {
            $error_msg = "Please enter a valid IPv4 address (e.g. 192.163.10.50) or 'DHCP'.";
        } else {
            $dups = checkDuplicateComputerFields($pdo, '', $new_ip, $new_mac, $comp_id);
            if (!empty($dups)) {
                $error_msg = "Error: Duplicate found for " . implode(' and ', $dups) . ".";
            } else {
                try {
                    $curStmt = $pdo->prepare("SELECT * FROM computers WHERE id = ? AND deleted_at IS NULL");
                    $curStmt->execute([$comp_id]);
                    $curRow = $curStmt->fetch(PDO::FETCH_ASSOC);

                    if (!$curRow) {
                        $error_msg = "Computer record not found.";
                    } else {
                        $upd = $pdo->prepare("UPDATE computers SET ip_address = ?, mac_address = ?, remarks = ?, updated_at = NOW() WHERE id = ?");
                        $upd->execute([$new_ip, $new_mac, $remarks, $comp_id]);

                        if (filter_var($new_ip, FILTER_VALIDATE_IP)) {
                            syncComputerIpToIpModule($pdo, $new_ip, $new_mac, $curRow['control_number'] ?? '', $curRow['department'] ?? '', '', $curRow['ip_address'] ?? null);
                        }
                        syncComputerToAsset($pdo, $comp_id);

                        $cnLabel = $curRow['control_number'] ?? "ID#$comp_id";
                        logAudit($pdo, 'assign_dhcp_ip', "Updated IP for {$cnLabel} from '{$curRow['ip_address']}' to '{$new_ip}' (MAC: {$new_mac})", 'computer', $comp_id);
                        $success_msg = "Updated {$cnLabel} IP address to {$new_ip}.";
                    }
                } catch (Exception $e) {
                    $error_msg = hsnmSafeError($e, 'Error updating IP');
                }
            }
        }
    }

    if ($isAjax) {
        header('Content-Type: application/json');
        $dhcpStats = [
            'total'      => (int)$pdo->query("SELECT COUNT(*) FROM computers WHERE $base_where")->fetchColumn(),
            'working'    => (int)$pdo->query("SELECT COUNT(*) FROM computers WHERE $base_where AND status = 'Working'")->fetchColumn(),
            'with_mac'   => (int)$pdo->query("SELECT COUNT(*) FROM computers WHERE $base_where AND mac_address IS NOT NULL AND TRIM(mac_address) != '' AND UPPER(TRIM(mac_address)) NOT IN ('N/A', '-')")->fetchColumn(),
            'outsourced' => (int)$pdo->query("SELECT COUNT(*) FROM computers WHERE $base_where AND control_number LIKE 'JBL-OS-%'")->fetchColumn(),
        ];
        echo json_encode([
            'success' => empty($error_msg),
            'message' => $error_msg ?: ($success_msg ?: 'Updated IP assignment.'),
            'stats'   => $dhcpStats,
        ]);
        exit;
    }
}

// ── Stats Queries ─────────────────────────────────────────────────────────────
$total_dhcp      = (int)$pdo->query("SELECT COUNT(*) FROM computers WHERE $base_where")->fetchColumn();
$working_dhcp    = (int)$pdo->query("SELECT COUNT(*) FROM computers WHERE $base_where AND status = 'Working'")->fetchColumn();
$with_mac_dhcp   = (int)$pdo->query("SELECT COUNT(*) FROM computers WHERE $base_where AND mac_address IS NOT NULL AND TRIM(mac_address) != '' AND UPPER(TRIM(mac_address)) NOT IN ('N/A', '-')")->fetchColumn();
$outsourced_dhcp = (int)$pdo->query("SELECT COUNT(*) FROM computers WHERE $base_where AND control_number LIKE 'JBL-OS-%'")->fetchColumn();

// Distinct departments for filter dropdown
$dept_options = $pdo->query("SELECT DISTINCT department FROM computers WHERE $base_where AND department IS NOT NULL AND TRIM(department) != '' ORDER BY department ASC")->fetchAll(PDO::FETCH_COLUMN);

// Available static IPs from `ips` table for convenience datalist when assigning
$available_static_ips = [];
try {
    $available_static_ips = $pdo->query("SELECT ip_address FROM ips WHERE status = 'available' ORDER BY id ASC LIMIT 200")->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}

// ── Fetch Paginated Rows ──────────────────────────────────────────────────────
$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM computers WHERE $where_sql");
$count_stmt->execute($params);
$total_items = (int)$count_stmt->fetchColumn();

if ($limit_param === 'all') {
    $limit       = max(1, $total_items);
    $offset      = 0;
    $total_pages = 1;
    $data_stmt   = $pdo->prepare("SELECT * FROM computers WHERE $where_sql ORDER BY $order_sql");
    $data_stmt->execute($params);
} else {
    $limit       = max(1, (int)$limit_param);
    $total_pages = max(1, (int)ceil($total_items / $limit));
    $page        = min($page, $total_pages);
    $offset      = ($page - 1) * $limit;
    $data_stmt   = $pdo->prepare("SELECT * FROM computers WHERE $where_sql ORDER BY $order_sql LIMIT ? OFFSET ?");
    $exec_params = array_merge($params, [$limit, $offset]);
    $data_stmt->execute($exec_params);
}
$dhcp_items = $data_stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "DHCP Computers (IP Addresses)";
require_once '../../includes/header.php';
require_once '../../includes/sidebar.php';
$inputClass = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
$monoInputClass = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-mono text-mono-md tabular-nums text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
?>

<main data-hsnm-workspace class="flex-1 min-w-0 p-gutter-lg overflow-y-auto custom-scrollbar flex flex-col gap-gutter-lg bg-light-background dark:bg-dark-background">
    <?php
    $active_ip_tab = 'dhcp';
    require __DIR__ . '/../../includes/satellite_ip_tabs.php';
    ?>

    <!-- Header -->
    <header class="flex flex-wrap items-center justify-between gap-gutter-md">
        <div class="flex flex-col gap-gutter-xs">
            <div class="flex items-center gap-gutter-sm flex-wrap">
                <span class="px-2 py-0.5 rounded bg-sky-500/15 border border-sky-500/30 font-label text-label-sm text-sky-400">DHCP POOL</span>
                <h1 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">DHCP Computers</h1>
            </div>
            <p class="font-body text-body-md text-light-on-surface-variant dark:text-dark-on-surface-variant flex items-center gap-2 flex-wrap">
                <span>Workstations configured with <span class="font-mono font-semibold text-sky-400">DHCP</span> in Computer Inventory.</span>
                <a href="<?= BASE_URL ?>/modules/computers/" class="text-light-primary dark:text-dark-primary hover:underline font-label text-label-sm inline-flex items-center gap-1">
                    <span>View Computer Inventory</span>
                    <span class="material-symbols-outlined text-[14px]">arrow_forward</span>
                </a>
            </p>
        </div>
        <div class="no-print flex flex-wrap items-center gap-gutter-sm">
            <a href="<?= BASE_URL ?>/modules/ips/"
               class="inline-flex items-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md">
                <span class="material-symbols-outlined text-title-md">arrow_back</span>
                <span>All IPs</span>
            </a>
            <?php
            $qs = http_build_query([
                'search' => $search_term,
                'status' => $filter_status,
                'dept'   => $filter_dept,
                'sort'   => $sort_by,
            ]);
            ?>
            <a href="?export=excel&amp;<?= htmlspecialchars($qs) ?>"
               class="inline-flex items-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container hover:opacity-90 font-label text-label-md">
                <span class="material-symbols-outlined text-title-md">table_chart</span>
                <span>Export Excel</span>
            </a>
            <a href="?export=csv&amp;<?= htmlspecialchars($qs) ?>"
               class="inline-flex items-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md">
                <span class="material-symbols-outlined text-title-md text-sky-500">download</span>
                <span>Export CSV</span>
            </a>
            <button type="button" onclick="window.print()"
               class="inline-flex items-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest font-label text-label-md cursor-pointer">
                <span class="material-symbols-outlined text-title-md">print</span>
                <span>Print</span>
            </button>
        </div>
    </header>

    <?php if ($success_msg): ?>
        <div class="p-3 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary text-light-on-surface dark:text-dark-on-surface font-body text-body-md flex items-center justify-between">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">check_circle</span>
                <span><?= htmlspecialchars($success_msg) ?></span>
            </div>
            <button type="button" onclick="this.parentElement.remove()"><span class="material-symbols-outlined text-[18px]">close</span></button>
        </div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md flex items-center justify-between">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md">error</span>
                <span><?= htmlspecialchars($error_msg) ?></span>
            </div>
            <button type="button" onclick="this.parentElement.remove()"><span class="material-symbols-outlined text-[18px]">close</span></button>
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

    <!-- Stats Cards -->
    <section data-hsnm-refresh="kpis" class="grid grid-cols-2 lg:grid-cols-4 gap-gutter-md">
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Total DHCP Computers</span>
                <span class="material-symbols-outlined text-title-md text-sky-500">dynamic_form</span>
            </div>
            <span data-kpi="total" class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($total_dhcp) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Dynamic IP workstations</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Working Status</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">check_circle</span>
            </div>
            <span data-kpi="working" class="font-headline text-headline-md tabular-nums text-light-primary dark:text-dark-primary"><?= number_format($working_dhcp) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Active units in service</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">With MAC Recorded</span>
                <span class="material-symbols-outlined text-title-md text-sky-500">lan</span>
            </div>
            <span data-kpi="with_mac" class="font-headline text-headline-md tabular-nums text-sky-500"><?= number_format($with_mac_dhcp) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Ready for DHCP reservation</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Outsourced (JBL-OS-)</span>
                <span class="material-symbols-outlined text-title-md text-violet-400">handshake</span>
            </div>
            <span data-kpi="outsourced" class="font-headline text-headline-md tabular-nums text-violet-400"><?= number_format($outsourced_dhcp) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Donated / outsourced DHCP units</span>
        </div>
    </section>

    <?php if ($can_edit): ?>
    <!-- Inline AJAX Panel: Assign Static IP / Edit DHCP -->
    <section id="assignIpPanel" data-panel-group="dhcp" data-inline-edit-panel aria-labelledby="inline-assign-ip-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-sky-500/60 p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-sky-500">lan</span>
                <h2 id="inline-assign-ip-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Assign Static IP / Edit DHCP</h2>
            </div>
            <button type="button" data-close-panel="assignIpPanel" class="text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer">
                <span class="material-symbols-outlined text-title-md">close</span>
            </button>
        </div>
        <form method="POST" data-ajax-form class="flex flex-col gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="assign_ip">
            <input type="hidden" name="id" id="assign_id">
            <div data-panel-error class="hidden p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-sm"></div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter-md p-3 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-sm">
                <div><span class="text-light-outline dark:text-dark-outline font-label">Control #:</span> <span id="assign_ctrl" class="font-mono font-semibold text-light-primary dark:text-dark-primary"></span></div>
                <div><span class="text-light-outline dark:text-dark-outline font-label">Department:</span> <span id="assign_dept" class="text-light-on-surface dark:text-dark-on-surface"></span></div>
                <div><span class="text-light-outline dark:text-dark-outline font-label">End User:</span> <span id="assign_user" class="text-light-on-surface dark:text-dark-on-surface"></span></div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">IP Address <span class="text-light-error dark:text-dark-error">*</span></span>
                    <input type="text" name="ip_address" id="assign_ip_address" list="available_ips_list" required placeholder="e.g. 192.163.10.50 or DHCP" class="<?= $monoInputClass ?>">
                    <datalist id="available_ips_list">
                        <?php foreach ($available_static_ips as $avail): ?>
                            <option value="<?= htmlspecialchars($avail) ?>">
                        <?php endforeach; ?>
                    </datalist>
                    <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Assigning a static IP automatically syncs it to Hospital IP Inventory.</span>
                </label>

                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">MAC Address</span>
                    <input type="text" name="mac_address" id="assign_mac_address" placeholder="00-1A-2B-3C-4D-5E" class="<?= $monoInputClass ?>">
                </label>
            </div>

            <label class="flex flex-col gap-gutter-xs">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Remarks</span>
                <textarea name="remarks" id="assign_remarks" rows="2" class="<?= $inputClass ?> resize-y"></textarea>
            </label>

            <footer class="flex items-center justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="assignIpPanel" class="px-gutter-md py-2 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high font-label text-label-lg cursor-pointer">Cancel</button>
                <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container hover:opacity-90 font-label text-label-lg cursor-pointer">Save Changes</button>
            </footer>
        </form>
    </section>
    <?php endif; ?>

    <!-- Filter Bar -->
    <section class="no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-sm">
        <form method="GET" data-hsnm-filter-form class="flex flex-wrap items-center gap-gutter-sm">
            <div class="relative flex-1 min-w-60 flex items-center">
                <span class="material-symbols-outlined absolute left-3 text-title-md text-light-outline dark:text-dark-outline pointer-events-none">search</span>
                <input type="search" name="search" value="<?= htmlspecialchars($search_term) ?>"
                       placeholder="Search Control #, End User, Department, MAC, System Unit..."
                       class="w-full pl-10 pr-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary">
            </div>

            <select name="dept" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface max-w-[220px] cursor-pointer">
                <option value="All">All Departments</option>
                <?php foreach ($dept_options as $d): ?>
                    <option value="<?= htmlspecialchars($d) ?>" <?= $filter_dept === $d ? 'selected' : '' ?>><?= htmlspecialchars($d) ?></option>
                <?php endforeach; ?>
            </select>

            <select name="status" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="All" <?= $filter_status === 'All' ? 'selected' : '' ?>>All Status</option>
                <option value="Working" <?= $filter_status === 'Working' ? 'selected' : '' ?>>Working</option>
                <option value="Maintenance" <?= $filter_status === 'Maintenance' ? 'selected' : '' ?>>Maintenance</option>
                <option value="Transferred" <?= $filter_status === 'Transferred' ? 'selected' : '' ?>>Transferred</option>
                <option value="Condemned" <?= $filter_status === 'Condemned' ? 'selected' : '' ?>>Condemned</option>
            </select>

            <select name="sort" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="newest" <?= $sort_by === 'newest' ? 'selected' : '' ?>>Newest First</option>
                <option value="ctrl_asc" <?= $sort_by === 'ctrl_asc' ? 'selected' : '' ?>>Control # (A-Z)</option>
                <option value="ctrl_desc" <?= $sort_by === 'ctrl_desc' ? 'selected' : '' ?>>Control # (Z-A)</option>
                <option value="dept_asc" <?= $sort_by === 'dept_asc' ? 'selected' : '' ?>>Department (A-Z)</option>
                <option value="user_asc" <?= $sort_by === 'user_asc' ? 'selected' : '' ?>>End User (A-Z)</option>
            </select>

            <select name="limit" class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-mono text-mono-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="15" <?= $limit_param == '15' ? 'selected' : '' ?>>15</option>
                <option value="25" <?= $limit_param == '25' ? 'selected' : '' ?>>25</option>
                <option value="50" <?= $limit_param == '50' ? 'selected' : '' ?>>50</option>
                <option value="100" <?= $limit_param == '100' ? 'selected' : '' ?>>100</option>
                <option value="all" <?= $limit_param === 'all' ? 'selected' : '' ?>>All</option>
            </select>

            <button type="submit" class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest cursor-pointer">Filter</button>
            <?php if ($search_term !== '' || $filter_status !== 'All' || $filter_dept !== 'All'): ?>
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
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Control Number</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Department / Location</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">End User</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">IP Mode</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">MAC Address</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">System Unit</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Status</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Security</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Remarks</th>
                        <th class="no-print py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase text-right whitespace-nowrap">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-light-outline-variant dark:divide-dark-outline-variant font-body text-body-sm">
                    <?php if (empty($dhcp_items)): ?>
                        <tr>
                            <td colspan="10" class="px-6 py-12 text-center text-light-outline dark:text-dark-outline">No DHCP computers found matching your filters.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($dhcp_items as $item):
                            $st = $item['status'] ?? 'Working';
                            $stBadge = match ($st) {
                                'Working'     => 'bg-emerald-500/10 text-emerald-500 border-emerald-500/20',
                                'Maintenance' => 'bg-amber-500/10 text-amber-500 border-amber-500/20',
                                'Transferred' => 'bg-blue-500/10 text-blue-500 border-blue-500/20',
                                'Condemned'   => 'bg-red-500/10 text-red-500 border-red-500/20',
                                default       => 'bg-slate-500/10 text-slate-400 border-slate-500/20',
                            };
                        ?>
                            <tr class="hover:bg-light-surface-container dark:hover:bg-dark-surface-container transition-colors">
                                <td class="py-2.5 px-3 font-mono font-bold text-light-primary dark:text-dark-primary whitespace-nowrap">
                                    <?= htmlspecialchars($item['control_number'] ?: '-') ?>
                                </td>
                                <td class="py-2.5 px-3 text-light-on-surface dark:text-dark-on-surface whitespace-nowrap">
                                    <?= htmlspecialchars($item['department'] ?: '-') ?>
                                </td>
                                <td class="py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap">
                                    <?= htmlspecialchars($item['end_user'] ?: '-') ?>
                                </td>
                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-sky-500/15 text-sky-400 border border-sky-500/30">
                                        <?= htmlspecialchars($item['ip_address'] ?: 'DHCP') ?>
                                    </span>
                                </td>
                                <td class="py-2.5 px-3 font-mono text-light-outline dark:text-dark-outline whitespace-nowrap">
                                    <?= htmlspecialchars($item['mac_address'] ?: '-') ?>
                                </td>
                                <td class="py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap">
                                    <?= htmlspecialchars($item['system_unit'] ?: '-') ?>
                                </td>
                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border <?= $stBadge ?>">
                                        <?= htmlspecialchars($st) ?>
                                    </span>
                                </td>
                                <td class="py-2.5 px-3 whitespace-nowrap text-[11px]">
                                    <span class="<?= ($item['endpoint_secure'] ?? '') === 'Y' ? 'text-light-primary dark:text-dark-primary font-bold' : 'text-light-outline dark:text-dark-outline' ?>">ES: <?= ($item['endpoint_secure'] ?? '') === 'Y' ? 'Y' : 'N' ?></span>
                                    <span class="text-light-outline-variant dark:text-dark-outline-variant mx-1">/</span>
                                    <span class="<?= ($item['firewall'] ?? '') === 'Y' ? 'text-sky-400 font-bold' : 'text-light-outline dark:text-dark-outline' ?>">FW: <?= ($item['firewall'] ?? '') === 'Y' ? 'Y' : 'N' ?></span>
                                </td>
                                <td class="py-2.5 px-3 text-light-outline dark:text-dark-outline max-w-[200px] truncate" title="<?= htmlspecialchars($item['remarks'] ?? '') ?>">
                                    <?= htmlspecialchars($item['remarks'] ?: '-') ?>
                                </td>
                                <td class="no-print py-2.5 px-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1">
                                        <?php if ($can_edit): ?>
                                            <button type="button"
                                                onclick='openAssignIpModal(<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>)'
                                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-sky-500/15 hover:bg-sky-500/25 text-sky-400 font-label text-label-sm transition-colors cursor-pointer"
                                                title="Assign Static IP / Edit MAC">
                                                <span class="material-symbols-outlined text-[14px]">edit</span> Assign IP
                                            </button>
                                        <?php endif; ?>
                                        <a href="<?= BASE_URL ?>/modules/computers/?search=<?= urlencode($item['control_number'] ?? '') ?>"
                                           class="p-1 hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high hover:text-light-primary dark:hover:text-dark-primary text-light-outline dark:text-dark-outline rounded"
                                           title="Open in Computer Inventory">
                                            <span class="material-symbols-outlined text-[16px]">open_in_new</span>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($total_items > 0): ?>
            <?php
            $pgQs = 'search=' . urlencode($search_term) . '&status=' . urlencode($filter_status) . '&dept=' . urlencode($filter_dept) . '&sort=' . urlencode($sort_by) . '&limit=' . urlencode($limit_param);
            ?>
            <footer data-hsnm-pagination class="no-print px-gutter-md py-3 border-t border-light-outline-variant dark:border-dark-outline-variant flex items-center justify-between flex-wrap gap-2">
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline tabular-nums">
                    Showing <?= $offset + 1 ?> to <?= min($offset + $limit, $total_items) ?> of <?= number_format($total_items) ?> DHCP computers
                </span>
                <?php if ($total_pages > 1): ?>
                    <div class="flex items-center gap-gutter-xs">
                        <a href="?page=1&amp;<?= $pgQs ?>" class="px-2 py-1 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high <?= $page <= 1 ? 'pointer-events-none opacity-40' : '' ?>">
                            <span class="material-symbols-outlined text-title-sm">first_page</span>
                        </a>
                        <a href="?page=<?= max(1, $page - 1) ?>&amp;<?= $pgQs ?>" class="px-2 py-1 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high <?= $page <= 1 ? 'pointer-events-none opacity-40' : '' ?>">
                            <span class="material-symbols-outlined text-title-sm">chevron_left</span>
                        </a>
                        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                            <a href="?page=<?= $i ?>&amp;<?= $pgQs ?>"
                               class="px-2.5 py-1 rounded font-label text-label-sm tabular-nums transition-colors <?= $i === $page ? 'bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>
                        <a href="?page=<?= min($total_pages, $page + 1) ?>&amp;<?= $pgQs ?>" class="px-2 py-1 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high <?= $page >= $total_pages ? 'pointer-events-none opacity-40' : '' ?>">
                            <span class="material-symbols-outlined text-title-sm">chevron_right</span>
                        </a>
                        <a href="?page=<?= $total_pages ?>&amp;<?= $pgQs ?>" class="px-2 py-1 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high <?= $page >= $total_pages ? 'pointer-events-none opacity-40' : '' ?>">
                            <span class="material-symbols-outlined text-title-sm">last_page</span>
                        </a>
                    </div>
                <?php endif; ?>
            </footer>
        <?php endif; ?>
    </section>
</main>

<script>
function openAssignIpModal(item) {
    document.getElementById('assign_id').value          = item.id || '';
    document.getElementById('assign_ctrl').textContent  = item.control_number || '-';
    document.getElementById('assign_dept').textContent  = item.department || '-';
    document.getElementById('assign_user').textContent  = item.end_user || '-';
    document.getElementById('assign_ip_address').value  = item.ip_address || 'DHCP';
    document.getElementById('assign_mac_address').value = item.mac_address || '';
    document.getElementById('assign_remarks').value     = item.remarks || '';
    toggleInlinePanel('assignIpPanel', true, { open: true });
}
</script>

<?php require_once '../../includes/footer.php'; ?>
