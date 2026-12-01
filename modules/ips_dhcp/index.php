<?php
require_once '../../config.php';
requireLogin();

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
        $error_msg = "Export failed: " . $e->getMessage();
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
            // Check duplicate IP / MAC across active computers and pending queue (excluding self)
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

                        // Sync static IP into IP inventory and Asset Registry
                        if (filter_var($new_ip, FILTER_VALIDATE_IP)) {
                            syncComputerIpToIpModule($pdo, $new_ip, $new_mac, $curRow['control_number'] ?? '', $curRow['department'] ?? '', '', $curRow['ip_address'] ?? null);
                        }
                        syncComputerToAsset($pdo, $comp_id);

                        $cnLabel = $curRow['control_number'] ?? "ID#$comp_id";
                        logAudit($pdo, 'assign_dhcp_ip', "Updated IP for {$cnLabel} from '{$curRow['ip_address']}' to '{$new_ip}' (MAC: {$new_mac})", 'computer', $comp_id);
                        $success_msg = "Updated <strong>" . htmlspecialchars($cnLabel) . "</strong> IP address to <strong>" . htmlspecialchars($new_ip) . "</strong>.";
                    }
                } catch (Exception $e) {
                    $error_msg = "Error updating IP: " . $e->getMessage();
                }
            }
        }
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
?>

<div class="p-4 md:p-8 flex-1 overflow-y-auto custom-scrollbar relative z-10 bg-slate-50 dark:bg-background-dark">
    <?php
    $active_ip_tab = 'dhcp';
    require __DIR__ . '/../../includes/satellite_ip_tabs.php';
    ?>

    <!-- Header -->
    <header class="mb-6 flex flex-col md:flex-row items-start md:items-end justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded text-[11px] font-bold tracking-wider uppercase bg-sky-500/10 text-sky-500 border border-sky-500/20">DHCP Pool</span>
                <h2 class="text-2xl font-bold text-slate-900 dark:text-white">DHCP Computers</h2>
            </div>
            <p class="text-xs text-slate-500 mt-1 flex items-center gap-2 flex-wrap">
                <span>Workstations configured with <span class="font-mono font-semibold text-sky-500">DHCP</span> in the Computer Inventory.</span>
                <span class="text-slate-300 dark:text-slate-600">&bull;</span>
                <a href="<?= BASE_URL ?>/modules/computers/" class="text-primary hover:underline font-semibold inline-flex items-center gap-1">
                    <span>View Computer Inventory</span>
                    <span class="material-symbols-outlined text-[13px]">arrow_forward</span>
                </a>
            </p>
        </div>
        <div class="no-print flex items-center gap-2 flex-wrap">
            <a href="<?= BASE_URL ?>/modules/ips/"
               class="flex items-center gap-1.5 rounded-lg h-9 px-3 bg-slate-200 dark:bg-[#232b3d] hover:bg-slate-300 dark:hover:bg-[#2d374d] text-slate-700 dark:text-slate-200 text-xs font-bold transition-all shadow-sm">
                <span class="material-symbols-outlined text-[16px]">arrow_back</span>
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
               class="flex items-center gap-1.5 rounded-lg h-9 px-3 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-all shadow-sm">
                <span class="material-symbols-outlined text-[17px]">table_chart</span>
                <span>Export Excel</span>
            </a>
            <a href="?export=csv&amp;<?= htmlspecialchars($qs) ?>"
               class="flex items-center gap-1.5 rounded-lg h-9 px-3 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition-all shadow-sm">
                <span class="material-symbols-outlined text-[17px]">download</span>
                <span>Export CSV</span>
            </a>
            <button onclick="window.print()"
               class="flex items-center gap-1.5 rounded-lg h-9 px-3 bg-white dark:bg-[#1a2130] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white transition-all text-xs font-bold shadow-sm">
                <span class="material-symbols-outlined text-[17px]">print</span>
                <span>Print</span>
            </button>
        </div>
    </header>

    <?php if ($success_msg): ?>
        <div class="mb-5 p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-500 text-xs font-semibold flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-[18px]">check_circle</span>
                <span><?= $success_msg ?></span>
            </div>
            <button onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-400">
                <span class="material-symbols-outlined text-[16px]">close</span>
            </button>
        </div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="mb-5 p-3 rounded-xl bg-red-500/10 border border-red-500/20 text-red-500 text-xs font-semibold flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-[18px]">error</span>
                <span><?= htmlspecialchars($error_msg) ?></span>
            </div>
            <button onclick="this.parentElement.remove()" class="text-red-500 hover:text-red-400">
                <span class="material-symbols-outlined text-[16px]">close</span>
            </button>
        </div>
    <?php endif; ?>

    <!-- Stats Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
        <div class="bg-white dark:bg-[#161d2b] p-4 rounded-xl border border-slate-200 dark:border-[#232b3d] shadow-sm">
            <div class="flex items-center justify-between">
                <span class="text-slate-500 dark:text-slate-400 text-xs font-medium">Total DHCP Computers</span>
                <span class="material-symbols-outlined text-sky-500 text-[18px]">dynamic_form</span>
            </div>
            <div class="text-2xl font-bold text-slate-800 dark:text-white mt-1"><?= number_format($total_dhcp) ?></div>
            <span class="text-[10px] text-slate-400">Dynamic IP workstations</span>
        </div>
        <div class="bg-white dark:bg-[#161d2b] p-4 rounded-xl border border-slate-200 dark:border-[#232b3d] shadow-sm">
            <div class="flex items-center justify-between">
                <span class="text-slate-500 dark:text-slate-400 text-xs font-medium">Working Status</span>
                <span class="material-symbols-outlined text-emerald-500 text-[18px]">check_circle</span>
            </div>
            <div class="text-2xl font-bold text-emerald-500 mt-1"><?= number_format($working_dhcp) ?></div>
            <span class="text-[10px] text-slate-400">Active units in service</span>
        </div>
        <div class="bg-white dark:bg-[#161d2b] p-4 rounded-xl border border-slate-200 dark:border-[#232b3d] shadow-sm">
            <div class="flex items-center justify-between">
                <span class="text-slate-500 dark:text-slate-400 text-xs font-medium">With MAC Recorded</span>
                <span class="material-symbols-outlined text-blue-500 text-[18px]">lan</span>
            </div>
            <div class="text-2xl font-bold text-blue-500 mt-1"><?= number_format($with_mac_dhcp) ?></div>
            <span class="text-[10px] text-slate-400">Ready for DHCP reservation</span>
        </div>
        <div class="bg-white dark:bg-[#161d2b] p-4 rounded-xl border border-slate-200 dark:border-[#232b3d] shadow-sm">
            <div class="flex items-center justify-between">
                <span class="text-slate-500 dark:text-slate-400 text-xs font-medium">Outsourced (JBL-OS-)</span>
                <span class="material-symbols-outlined text-violet-500 text-[18px]">handshake</span>
            </div>
            <div class="text-2xl font-bold text-violet-500 mt-1"><?= number_format($outsourced_dhcp) ?></div>
            <span class="text-[10px] text-slate-400">Donated / outsourced DHCP units</span>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="bg-white dark:bg-[#161d2b] p-3 rounded-xl border border-slate-200 dark:border-[#232b3d] shadow-sm mb-4 no-print">
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-[220px]">
                <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px]">search</span>
                <input type="text" name="search" value="<?= htmlspecialchars($search_term) ?>"
                       placeholder="Search Control #, End User, Department, MAC, System Unit..."
                       class="w-full pl-9 pr-3 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-800 dark:text-slate-200 focus:outline-none focus:border-primary">
            </div>

            <select name="dept" onchange="this.form.submit()"
                    class="px-2.5 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 focus:outline-none focus:border-primary max-w-[220px]">
                <option value="All">All Departments</option>
                <?php foreach ($dept_options as $d): ?>
                    <option value="<?= htmlspecialchars($d) ?>" <?= $filter_dept === $d ? 'selected' : '' ?>><?= htmlspecialchars($d) ?></option>
                <?php endforeach; ?>
            </select>

            <select name="status" onchange="this.form.submit()"
                    class="px-2.5 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 focus:outline-none focus:border-primary">
                <option value="All" <?= $filter_status === 'All' ? 'selected' : '' ?>>All Status</option>
                <option value="Working" <?= $filter_status === 'Working' ? 'selected' : '' ?>>Working</option>
                <option value="Maintenance" <?= $filter_status === 'Maintenance' ? 'selected' : '' ?>>Maintenance</option>
                <option value="Transferred" <?= $filter_status === 'Transferred' ? 'selected' : '' ?>>Transferred</option>
                <option value="Condemned" <?= $filter_status === 'Condemned' ? 'selected' : '' ?>>Condemned</option>
            </select>

            <select name="sort" onchange="this.form.submit()"
                    class="px-2.5 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 focus:outline-none focus:border-primary">
                <option value="newest" <?= $sort_by === 'newest' ? 'selected' : '' ?>>Newest First</option>
                <option value="ctrl_asc" <?= $sort_by === 'ctrl_asc' ? 'selected' : '' ?>>Control # (A-Z)</option>
                <option value="ctrl_desc" <?= $sort_by === 'ctrl_desc' ? 'selected' : '' ?>>Control # (Z-A)</option>
                <option value="dept_asc" <?= $sort_by === 'dept_asc' ? 'selected' : '' ?>>Department (A-Z)</option>
                <option value="user_asc" <?= $sort_by === 'user_asc' ? 'selected' : '' ?>>End User (A-Z)</option>
            </select>

            <select name="limit" onchange="this.form.submit()"
                    class="px-2.5 py-1.5 text-xs rounded-lg bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-slate-700 dark:text-slate-300 focus:outline-none focus:border-primary">
                <option value="15" <?= $limit_param == '15' ? 'selected' : '' ?>>15</option>
                <option value="25" <?= $limit_param == '25' ? 'selected' : '' ?>>25</option>
                <option value="50" <?= $limit_param == '50' ? 'selected' : '' ?>>50</option>
                <option value="100" <?= $limit_param == '100' ? 'selected' : '' ?>>100</option>
                <option value="all" <?= $limit_param === 'all' ? 'selected' : '' ?>>All</option>
            </select>

            <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-200 dark:bg-[#232b3d] hover:bg-slate-300 dark:hover:bg-[#2e384e] text-slate-700 dark:text-slate-300 text-xs font-bold transition-all">Filter</button>
            <?php if ($search_term !== '' || $filter_status !== 'All' || $filter_dept !== 'All'): ?>
                <a href="index.php" class="px-2.5 py-1.5 rounded-lg bg-red-500/10 text-red-500 hover:bg-red-500/20 text-xs font-semibold">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Table -->
    <div class="bg-white dark:bg-[#1a2130] border border-slate-200 dark:border-[#232b3d] rounded-2xl overflow-hidden shadow-sm">
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-white dark:bg-[#1a2130] border-b border-slate-200 dark:border-[#232b3d]">
                        <th class="px-3 py-2 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Control Number</th>
                        <th class="px-3 py-2 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Department / Location</th>
                        <th class="px-3 py-2 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">End User</th>
                        <th class="px-3 py-2 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">IP Mode</th>
                        <th class="px-3 py-2 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">MAC Address</th>
                        <th class="px-3 py-2 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">System Unit</th>
                        <th class="px-3 py-2 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Status</th>
                        <th class="px-3 py-2 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Security</th>
                        <th class="px-3 py-2 text-[10px] font-bold text-slate-500 uppercase whitespace-nowrap">Remarks</th>
                        <th class="no-print px-3 py-2 text-[10px] font-bold text-slate-500 uppercase text-right whitespace-nowrap">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-[#232b3d]/60">
                    <?php if (empty($dhcp_items)): ?>
                        <tr>
                            <td colspan="10" class="px-6 py-12 text-center text-slate-500">No DHCP computers found matching your filters.</td>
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
                            <tr class="hover:bg-slate-50 dark:hover:bg-white/5 transition-colors text-[11px]">
                                <td class="px-3 py-2 font-mono font-bold text-primary whitespace-nowrap">
                                    <?= htmlspecialchars($item['control_number'] ?: '-') ?>
                                </td>
                                <td class="px-3 py-2 text-slate-700 dark:text-slate-300 whitespace-nowrap">
                                    <?= htmlspecialchars($item['department'] ?: '-') ?>
                                </td>
                                <td class="px-3 py-2 text-slate-700 dark:text-slate-300 whitespace-nowrap">
                                    <?= htmlspecialchars($item['end_user'] ?: '-') ?>
                                </td>
                                <td class="px-3 py-2 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-sky-500/15 text-sky-500 border border-sky-500/30">
                                        <?= htmlspecialchars($item['ip_address'] ?: 'DHCP') ?>
                                    </span>
                                </td>
                                <td class="px-3 py-2 font-mono text-[10px] text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                    <?= htmlspecialchars($item['mac_address'] ?: '-') ?>
                                </td>
                                <td class="px-3 py-2 text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                    <?= htmlspecialchars($item['system_unit'] ?: '-') ?>
                                </td>
                                <td class="px-3 py-2 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border <?= $stBadge ?>">
                                        <?= htmlspecialchars($st) ?>
                                    </span>
                                </td>
                                <td class="px-3 py-2 whitespace-nowrap text-[10px]">
                                    <span class="<?= ($item['endpoint_secure'] ?? '') === 'Y' ? 'text-emerald-500 font-bold' : 'text-slate-400' ?>" title="Endpoint Secure">ES: <?= ($item['endpoint_secure'] ?? '') === 'Y' ? 'Y' : 'N' ?></span>
                                    <span class="text-slate-300 dark:text-slate-600 mx-1">/</span>
                                    <span class="<?= ($item['firewall'] ?? '') === 'Y' ? 'text-blue-500 font-bold' : 'text-slate-400' ?>" title="Firewall">FW: <?= ($item['firewall'] ?? '') === 'Y' ? 'Y' : 'N' ?></span>
                                </td>
                                <td class="px-3 py-2 text-slate-500 dark:text-slate-400 max-w-[200px] truncate" title="<?= htmlspecialchars($item['remarks'] ?? '') ?>">
                                    <?= htmlspecialchars($item['remarks'] ?: '-') ?>
                                </td>
                                <td class="no-print px-3 py-2 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1">
                                        <?php if ($can_edit): ?>
                                            <button type="button"
                                                onclick='openAssignIpModal(<?= htmlspecialchars(json_encode($item), ENT_QUOTES, "UTF-8") ?>)'
                                                class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-sky-500/10 hover:bg-sky-500/20 text-sky-500 font-bold text-[10px] transition-colors"
                                                title="Assign Static IP / Edit MAC">
                                                <span class="material-symbols-outlined text-[14px]">edit</span> Assign IP
                                            </button>
                                        <?php endif; ?>
                                        <a href="<?= BASE_URL ?>/modules/computers/?search=<?= urlencode($item['control_number'] ?? '') ?>"
                                           class="p-1 hover:bg-primary/10 hover:text-primary text-slate-500 rounded-lg"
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
        <?php if ($total_pages > 1): ?>
            <?php
            $pgQs = 'search=' . urlencode($search_term) . '&status=' . urlencode($filter_status) . '&dept=' . urlencode($filter_dept) . '&sort=' . urlencode($sort_by) . '&limit=' . urlencode($limit_param);
            ?>
            <div class="px-6 py-4 border-t border-slate-200 dark:border-[#232b3d] flex items-center justify-between bg-white dark:bg-[#1a2130] flex-wrap gap-2">
                <div class="text-xs text-slate-500">
                    Showing <span class="font-bold text-slate-900 dark:text-white"><?= $offset + 1 ?></span>
                    to <span class="font-bold text-slate-900 dark:text-white"><?= min($offset + $limit, $total_items) ?></span>
                    of <span class="font-bold text-slate-900 dark:text-white"><?= $total_items ?></span> DHCP computers
                </div>
                <div class="flex items-center gap-1">
                    <a href="?page=1&amp;<?= $pgQs ?>" class="p-2 hover:bg-slate-100 dark:hover:bg-white/5 text-slate-400 hover:text-slate-900 dark:hover:text-white rounded-lg <?= $page <= 1 ? 'pointer-events-none opacity-40' : '' ?>">
                        <span class="material-symbols-outlined text-[18px]">first_page</span>
                    </a>
                    <a href="?page=<?= max(1, $page - 1) ?>&amp;<?= $pgQs ?>" class="p-2 hover:bg-slate-100 dark:hover:bg-white/5 text-slate-400 hover:text-slate-900 dark:hover:text-white rounded-lg <?= $page <= 1 ? 'pointer-events-none opacity-40' : '' ?>">
                        <span class="material-symbols-outlined text-[18px]">chevron_left</span>
                    </a>
                    <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                        <a href="?page=<?= $i ?>&amp;<?= $pgQs ?>"
                           class="w-8 h-8 flex items-center justify-center rounded-lg text-xs font-bold transition-colors <?= $i === $page ? 'bg-sky-500 text-white' : 'text-slate-400 hover:bg-slate-100 dark:hover:bg-white/5 hover:text-slate-900 dark:hover:text-white' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>
                    <a href="?page=<?= min($total_pages, $page + 1) ?>&amp;<?= $pgQs ?>" class="p-2 hover:bg-slate-100 dark:hover:bg-white/5 text-slate-400 hover:text-slate-900 dark:hover:text-white rounded-lg <?= $page >= $total_pages ? 'pointer-events-none opacity-40' : '' ?>">
                        <span class="material-symbols-outlined text-[18px]">chevron_right</span>
                    </a>
                    <a href="?page=<?= $total_pages ?>&amp;<?= $pgQs ?>" class="p-2 hover:bg-slate-100 dark:hover:bg-white/5 text-slate-400 hover:text-slate-900 dark:hover:text-white rounded-lg <?= $page >= $total_pages ? 'pointer-events-none opacity-40' : '' ?>">
                        <span class="material-symbols-outlined text-[18px]">last_page</span>
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($can_edit): ?>
<!-- Assign Static IP Modal -->
<div id="assignIpModal" class="hidden fixed inset-0 z-50 overflow-y-auto">
    <div class="flex items-center justify-center min-h-screen px-4">
        <div class="fixed inset-0 bg-background-dark/80 backdrop-blur-sm" onclick="toggleAssignModal(false)"></div>
        <div class="relative bg-white dark:bg-[#1a2130] border border-slate-200 dark:border-[#232b3d] rounded-2xl max-w-md w-full p-6 shadow-2xl">
            <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-200 dark:border-[#232b3d]">
                <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                    <span class="material-symbols-outlined text-sky-500">lan</span> Assign Static IP / Edit DHCP
                </h3>
                <button type="button" onclick="toggleAssignModal(false)" class="text-slate-400 hover:text-white">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
            <form method="POST" class="space-y-4">
                <?= getCsrfInput() ?>
                <input type="hidden" name="action" value="assign_ip">
                <input type="hidden" name="id" id="assign_id">

                <div class="p-3 rounded-xl bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] text-xs space-y-1">
                    <div><span class="text-slate-400 font-semibold">Control #:</span> <span id="assign_ctrl" class="font-mono font-bold text-primary"></span></div>
                    <div><span class="text-slate-400 font-semibold">Department:</span> <span id="assign_dept" class="text-slate-700 dark:text-slate-200"></span></div>
                    <div><span class="text-slate-400 font-semibold">End User:</span> <span id="assign_user" class="text-slate-700 dark:text-slate-200"></span></div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-1">IP Address <span class="text-red-500">*</span></label>
                    <input type="text" name="ip_address" id="assign_ip_address" list="available_ips_list" required
                           placeholder="e.g. 192.163.10.50 or DHCP"
                           class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-sky-500">
                    <datalist id="available_ips_list">
                        <?php foreach ($available_static_ips as $avail): ?>
                            <option value="<?= htmlspecialchars($avail) ?>">
                        <?php endforeach; ?>
                    </datalist>
                    <p class="text-[10px] text-slate-400 mt-1">Assigning a static IP automatically syncs it to the Hospital IP Inventory and removes it from the DHCP list.</p>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-1">MAC Address</label>
                    <input type="text" name="mac_address" id="assign_mac_address" placeholder="00-1A-2B-3C-4D-5E"
                           class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm font-mono text-slate-800 dark:text-white focus:ring-2 focus:ring-sky-500">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Remarks</label>
                    <textarea name="remarks" id="assign_remarks" rows="2"
                              class="w-full bg-slate-50 dark:bg-[#101622] border border-slate-200 dark:border-[#232b3d] rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-white focus:ring-2 focus:ring-sky-500 resize-none"></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-200 dark:border-[#232b3d]">
                    <button type="button" onclick="toggleAssignModal(false)" class="px-4 py-2 rounded-xl text-xs font-bold text-slate-500 hover:bg-slate-100 dark:hover:bg-[#232b3d]">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-sky-500 hover:bg-sky-600 text-white font-bold text-xs rounded-xl transition-colors">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
function toggleAssignModal(show) {
    const el = document.getElementById('assignIpModal');
    if (!el) return;
    el.classList.toggle('hidden', !show);
}

function openAssignIpModal(item) {
    document.getElementById('assign_id').value          = item.id || '';
    document.getElementById('assign_ctrl').textContent  = item.control_number || '-';
    document.getElementById('assign_dept').textContent  = item.department || '-';
    document.getElementById('assign_user').textContent  = item.end_user || '-';
    document.getElementById('assign_ip_address').value  = item.ip_address || 'DHCP';
    document.getElementById('assign_mac_address').value = item.mac_address || '';
    document.getElementById('assign_remarks').value     = item.remarks || '';
    toggleAssignModal(true);
}
</script>

<?php require_once '../../includes/footer.php'; ?>
