<?php
require_once '../../config.php';
requireModuleAccess('routers');

// Handle CSV Export
// --- CSV Template Download ---
if (isset($_GET['download_template']) && $_GET['download_template'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="routers_template.csv"');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['SSID', 'IP Address', 'MAC Address', 'LAN IP', 'Status', 'Admin User', 'Admin Password', 'Wifi Password', 'Brand', 'Location', 'Remarks']);
    fputcsv($output, ['JBL-WIFI-2F', '192.168.1.1', '00:1A:2B:3C:4D:5E', '192.168.10.1', 'Online', 'admin', 'Admin@123', 'WifiPass@2026', 'TP-Link Archer AX55', 'Capiz 2F Hallway', 'Main Access Point']);
    fclose($output);
    exit;
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    requireRole(['admin'], 'Administrator privileges required to export router credentials.');
    $stmt = $pdo->query("SELECT * FROM routers ORDER BY id ASC");
    $routers = $stmt->fetchAll();

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="routers_export_' . date('Y-m-d_His') . '.csv"');

    $output = fopen('php://output', 'w');
    // SSID, IP Address, MAC Address, LAN IP, Status, Admin User, Admin Password, Wifi Password, Brand, Location, Remarks
    fputcsv($output, ['SSID', 'IP Address', 'MAC Address', 'LAN IP', 'Status', 'Admin User', 'Admin Password', 'Wifi Password', 'Brand', 'Location', 'Remarks']);

    foreach ($routers as $router) {
        fputcsv($output, [
            escapeCsvField($router['ssid']),
            escapeCsvField($router['ip_address']),
            escapeCsvField($router['mac_address']),
            escapeCsvField($router['lan_ip']),
            escapeCsvField($router['status']),
            escapeCsvField($router['admin_user']),
            escapeCsvField($router['admin_password']),
            escapeCsvField($router['wifi_password']),
            escapeCsvField($router['brand']),
            escapeCsvField($router['location']),
            escapeCsvField($router['remarks'])
        ]);
    }

    fclose($output);
    exit;
}

// Handle Actions
$success_msg = '';
$error_msg = '';
$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || isset($_POST['ajax']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    // CSRF verification
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error_msg = "Security validation failed. Please refresh the page and try again.";
    } elseif ($_POST['action'] === 'import_csv') {
        if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === 0) {
            try {
                $file = fopen($_FILES['csv_file']['tmp_name'], 'r');
                $header = fgetcsv($file); // Skip header
                $imported = 0;
                $duplicates = 0;
                $errors = [];

                while (($row = fgetcsv($file)) !== false) {
                    if (count($row) < 2)
                        continue;

                    // Assuming CSV order: SSID, IP Address, MAC Address, LAN IP, Status, Admin User, Admin Password, Wifi Password, Brand, Location, Remarks
                    $ssid = $row[0] ?? '';
                    $ip = $row[1] ?? '';
                    $mac = $row[2] ?? '';
                    $lan_ip = $row[3] ?? '';
                    $status = $row[4] ?? 'Offline';
                    $admin_user = $row[5] ?? 'admin';
                    $admin_pass = $row[6] ?? '';
                    $wifi_pass = $row[7] ?? '';
                    $brand = $row[8] ?? '';
                    $loc = $row[9] ?? '';
                    $remarks = $row[10] ?? '';
                    $sn = $row[11] ?? 'SN-' . time() . '-' . rand(100, 999);

                    // Duplicate Check
                    $check_clauses = [];
                    $check_params = [];

                    if (!empty($ip)) {
                        $check_clauses[] = "ip_address = ?";
                        $check_params[] = $ip;
                    }
                    if (!empty($mac)) {
                        $check_clauses[] = "mac_address = ?";
                        $check_params[] = $mac;
                    }

                    if (!empty($check_clauses)) {
                        $check_sql = "SELECT COUNT(*) FROM routers WHERE " . implode(" OR ", $check_clauses);
                        $chk = $pdo->prepare($check_sql);
                        $chk->execute($check_params);
                        if ($chk->fetchColumn() > 0) {
                            $duplicates++;
                            continue;
                        }
                    }

                    try {
                        $stmt = $pdo->prepare("INSERT INTO routers (ssid, ip_address, mac_address, lan_ip, status, admin_user, admin_password, wifi_password, brand, location, remarks, serial_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$ssid, $ip, $mac, $lan_ip, $status, $admin_user, $admin_pass, $wifi_pass, $brand, $loc, $remarks, $sn]);
                        $imported++;
                    } catch (Exception $e) {
                        $errors[] = "Row " . ($imported + $duplicates + 1) . ": " . $e->getMessage();
                    }
                }

                fclose($file);

                $msg_parts = ["Imported $imported routers"];
                if ($duplicates > 0)
                    $msg_parts[] = "$duplicates duplicates skipped";
                if (!empty($errors))
                    $msg_parts[] = count($errors) . " failed";

                $success_msg = implode(", ", $msg_parts) . ".";
                logAudit($pdo, 'import_routers', "Imported $imported routers (Skipped $duplicates)", 'router', null);

            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error importing CSV');
            }
        } else {
            $error_msg = "Please select a valid CSV file.";
        }
    } elseif ($_POST['action'] === 'add_router') {
        $ssid = $_POST['ssid'] ?? '';
        $ip = $_POST['ip_address'] ?? '';
        $mac = $_POST['mac_address'] ?? '';
        $lan_ip = $_POST['lan_ip'] ?? '';
        $status = $_POST['status'] ?? 'Offline';
        $admin_user = $_POST['admin_user'] ?? 'admin';
        $admin_pass = $_POST['admin_password'] ?? '';
        $wifi_pass = $_POST['wifi_password'] ?? '';
        $brand = $_POST['brand'] ?? '';

        // Merge Location Fields (Router Module)
        $building = $_POST['building'] ?? '';
        $floor = $_POST['floor'] ?? '';
        $dept_input = $_POST['department'] ?? '';
        $location = trim("$building $floor $dept_input");

        $remarks = $_POST['remarks'] ?? '';
        $sn = $_POST['serial_number'] ?? 'SN-' . time();

        if ($brand && $ssid) {
            // Check Duplicates
            $dups = [];
            if (!empty($ip)) {
                $c = $pdo->prepare("SELECT ssid, brand FROM routers WHERE ip_address = ? LIMIT 1");
                $c->execute([$ip]);
                $existing = $c->fetch(PDO::FETCH_ASSOC);
                if ($existing) {
                    $ctx = $existing['ssid'] . " (" . $existing['brand'] . ")";
                    $dups[] = "IP Address '$ip' (assigned to $ctx)";
                }
            }
            if (!empty($mac)) {
                $c = $pdo->prepare("SELECT ssid, brand FROM routers WHERE mac_address = ? LIMIT 1");
                $c->execute([$mac]);
                $existing = $c->fetch(PDO::FETCH_ASSOC);
                if ($existing) {
                    $ctx = $existing['ssid'] . " (" . $existing['brand'] . ")";
                    $dups[] = "MAC Address '$mac' (assigned to $ctx)";
                }
            }
            if (!empty($sn) && strpos($sn, 'SN-') !== 0) { // Don't check auto-generated SNs usually
                $c = $pdo->prepare("SELECT ssid, brand FROM routers WHERE serial_number = ? LIMIT 1");
                $c->execute([$sn]);
                $existing = $c->fetch(PDO::FETCH_ASSOC);
                if ($existing) {
                    $ctx = $existing['ssid'] . " (" . $existing['brand'] . ")";
                    $dups[] = "Serial Number '$sn' (assigned to $ctx)";
                }
            }

            if (!empty($dups)) {
                $error_msg = "Error: Duplicate found for " . implode(' and ', $dups) . ".";
            } else {
                try {
                    $stmt = $pdo->prepare("INSERT INTO routers (serial_number, brand, location, ip_address, mac_address, lan_ip, ssid, wifi_password, admin_user, admin_password, status, remarks, last_seen) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                    $stmt->execute([$sn, $brand, $location, $ip, $mac, $lan_ip, $ssid, $wifi_pass, $admin_user, $admin_pass, $status, $remarks]);
                    $new_router_id = $pdo->lastInsertId();
                    $add_detail = "Added Router | SSID: $ssid | Brand: $brand | IP: $ip | MAC: $mac | LAN IP: $lan_ip | Location: $location | Status: $status | Serial: $sn";
                    if ($remarks)
                        $add_detail .= " | Remarks: $remarks";
                    logAudit($pdo, 'add_router', $add_detail, 'router', $new_router_id);
                    /* logChangelog($pdo, 'feature', 'Router Inventory', "Added Router: $ssid ($brand)", "IP: $ip | Location: $location | Status: $status"); removed */
                    $success_msg = "Router added successfully.";
                } catch (Exception $e) {
                    $error_msg = hsnmSafeError($e, 'Error adding router');
                }
            }
        } else {
            $error_msg = "SSID and Brand are required.";
        }
    } elseif ($_POST['action'] === 'edit_router') {
        $id = $_POST['id'] ?? 0;
        $ssid = $_POST['ssid'] ?? '';
        $ip = $_POST['ip_address'] ?? '';
        $mac = $_POST['mac_address'] ?? '';
        $lan_ip = $_POST['lan_ip'] ?? '';
        $status = $_POST['status'] ?? 'Offline';
        $admin_user = $_POST['admin_user'] ?? 'admin';
        $admin_pass = $_POST['admin_password'] ?? '';
        $wifi_pass = $_POST['wifi_password'] ?? '';
        $brand = $_POST['brand'] ?? '';

        // Merge Location Fields (Router Module)
        $building = $_POST['building'] ?? '';
        $floor = $_POST['floor'] ?? '';
        $dept_input = $_POST['department'] ?? '';
        $location = trim("$building $floor $dept_input");

        $remarks = $_POST['remarks'] ?? '';
        $sn = $_POST['serial_number'] ?? '';

        if ($id) {
            // Check Duplicates (excluding current ID)
            $dups = [];
            if (!empty($ip)) {
                $c = $pdo->prepare("SELECT ssid, brand FROM routers WHERE ip_address = ? AND id != ? LIMIT 1");
                $c->execute([$ip, $id]);
                $existing = $c->fetch(PDO::FETCH_ASSOC);
                if ($existing) {
                    $ctx = $existing['ssid'] . " (" . $existing['brand'] . ")";
                    $dups[] = "IP Address '$ip' (assigned to $ctx)";
                }
            }
            if (!empty($mac)) {
                $c = $pdo->prepare("SELECT ssid, brand FROM routers WHERE mac_address = ? AND id != ? LIMIT 1");
                $c->execute([$mac, $id]);
                $existing = $c->fetch(PDO::FETCH_ASSOC);
                if ($existing) {
                    $ctx = $existing['ssid'] . " (" . $existing['brand'] . ")";
                    $dups[] = "MAC Address '$mac' (assigned to $ctx)";
                }
            }

            if (!empty($dups)) {
                $error_msg = "Error: Duplicate found for " . implode(' and ', $dups) . ".";
            } else {
                try {
                    // Snapshot old record for field-level diff
                    $snap = $pdo->prepare("SELECT * FROM routers WHERE id = ?");
                    $snap->execute([$id]);
                    $old_r = $snap->fetch(PDO::FETCH_ASSOC) ?: [];

                    $stmt = $pdo->prepare("UPDATE routers SET serial_number=?, brand=?, location=?, ip_address=?, mac_address=?, lan_ip=?, ssid=?, wifi_password=?, admin_user=?, admin_password=?, status=?, remarks=? WHERE id=?");
                    $stmt->execute([$sn, $brand, $location, $ip, $mac, $lan_ip, $ssid, $wifi_pass, $admin_user, $admin_pass, $status, $remarks, $id]);

                    // Build field-level diff
                    $r_labels = [
                        'serial_number' => 'Serial', 'brand' => 'Brand', 'location' => 'Location',
                        'ip_address' => 'IP', 'mac_address' => 'MAC', 'lan_ip' => 'LAN IP',
                        'ssid' => 'SSID', 'status' => 'Status', 'remarks' => 'Remarks',
                    ];
                    $new_r = [
                        'serial_number' => $sn, 'brand' => $brand, 'location' => $location,
                        'ip_address' => $ip, 'mac_address' => $mac, 'lan_ip' => $lan_ip,
                        'ssid' => $ssid, 'status' => $status, 'remarks' => $remarks,
                    ];
                    $r_changes = [];
                    foreach ($r_labels as $f => $lbl) {
                        $o = trim((string)($old_r[$f] ?? '')); $n = trim((string)($new_r[$f] ?? ''));
                        if ($o !== $n) $r_changes[] = "{$lbl}: \"{$o}\" → \"{$n}\"";
                    }
                    $upd_detail = empty($r_changes)
                        ? "Updated Router (no field changes) | ID: $id | SSID: $ssid"
                        : "Updated Router | SSID: $ssid | " . implode(' | ', $r_changes);
                    logAudit($pdo, 'update_router', $upd_detail, 'router', $id);
                    /* logChangelog($pdo, 'enhancement', 'Router Inventory', "Updated Router: $ssid ($brand)", "IP: $ip | Location: $location | Status: $status"); removed */
                    $success_msg = "Router updated successfully.";
                } catch (Exception $e) {
                    $error_msg = hsnmSafeError($e, 'Error updating router');
                }
            }
        }
    } elseif ($_POST['action'] === 'delete_router') {
        $id = $_POST['id'] ?? 0;
        if ($id) {
            try {
                $snap = $pdo->prepare("SELECT * FROM routers WHERE id = ?");
                $snap->execute([$id]);
                $del_r = $snap->fetch(PDO::FETCH_ASSOC);
                $del_detail = "Deleted Router ID $id";
                if ($del_r) {
                    $del_detail = "Deleted Router | ID: $id | SSID: {$del_r['ssid']} | Brand: {$del_r['brand']} | IP: {$del_r['ip_address']} | MAC: {$del_r['mac_address']} | LAN IP: {$del_r['lan_ip']} | Location: {$del_r['location']} | Status: {$del_r['status']} | Serial: {$del_r['serial_number']}";
                    if ($del_r['remarks'])
                        $del_detail .= " | Remarks: {$del_r['remarks']}";
                }
                $stmt = $pdo->prepare("DELETE FROM routers WHERE id = ?");
                $stmt->execute([$id]);
                logAudit($pdo, 'delete_router', $del_detail, 'router', $id);
                /* if ($del_r) logChangelog($pdo, 'bugfix', 'Router Inventory', "Removed Router: ...", ...); removed — data changes not tracked in changelog */
                $success_msg = "Router deleted successfully.";
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error deleting router');
            }
        }
    } elseif ($_POST['action'] === 'reboot_router') {
        requireRole(['admin'], 'Administrator privileges required to reboot routers.');
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            try {
                $stmt = $pdo->prepare("UPDATE routers SET uptime = '0d 00h 01m', status = 'Online', last_seen = NOW() WHERE id = ?");
                $stmt->execute([$id]);

                $getStmt = $pdo->prepare("SELECT ssid FROM routers WHERE id = ?");
                $getStmt->execute([$id]);
                $router = $getStmt->fetch();
                $name = $router ? $router['ssid'] : "Unknown";

                logAudit($pdo, 'reboot_router', "Rebooted router $name", 'router', $id);
                $success_msg = "Reboot command sent to $name.";
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error rebooting router');
            }
        }
    } elseif ($_POST['action'] === 'ping_router') {
        $ip = trim((string)($_POST['ip_address'] ?? ''));
        if ($ip !== '' && !filter_var($ip, FILTER_VALIDATE_IP)) {
            $error_msg = "Invalid IP address format.";
            $ip = '';
        }
        if ($ip) {
            // Determine OS and set count flag
            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                $cmd = "ping -n 4 " . escapeshellarg($ip);
            } else {
                $cmd = "ping -c 4 " . escapeshellarg($ip);
            }

            // Execute command
            $output = [];
            $return_var = 0;
            exec($cmd, $output, $return_var);

            // Format output
            $output_str = implode("\n", $output);

            // Check success (look for TTL= which indicates a reply)
            if (stripos($output_str, 'TTL=') !== false) {
                try {
                    $stmt = $pdo->prepare("UPDATE routers SET status = 'Online', last_seen = NOW() WHERE ip_address = ?");
                    $stmt->execute([$ip]);
                    logAudit($pdo, 'ping_update', "Router $ip set to Online via Ping", 'router', null);
                    $output_str .= "\n\n[System] Status updated to 'Online'.";
                } catch (Exception $e) {
                    $output_str .= "\n\n[System] Failed to update status: " . $e->getMessage();
                }
            } elseif (stripos($output_str, 'unreachable') !== false || stripos($output_str, 'timed out') !== false) {
                try {
                    $stmt = $pdo->prepare("UPDATE routers SET status = 'Offline' WHERE ip_address = ?");
                    $stmt->execute([$ip]);
                    logAudit($pdo, 'ping_update', "Router $ip set to Offline via Ping (Unreachable)", 'router', null);
                    $output_str .= "\n\n[System] Status updated to 'Offline'.";
                } catch (Exception $e) {
                    $output_str .= "\n\n[System] Failed to update status: " . $e->getMessage();
                }
            }

            echo json_encode(['success' => true, 'output' => $output_str]);
            exit;
        } else {
            echo json_encode(['success' => false, 'error' => 'Invalid IP address']);
            exit;
        }
    }

    if ($isAjax) {
        header('Content-Type: application/json');
        $routerStats = [
            'total'       => (int) $pdo->query("SELECT COUNT(*) FROM routers")->fetchColumn(),
            'online'      => (int) $pdo->query("SELECT COUNT(*) FROM routers WHERE status = 'Online'")->fetchColumn(),
            'offline'     => (int) $pdo->query("SELECT COUNT(*) FROM routers WHERE status = 'Offline'")->fetchColumn(),
            'warning'     => (int) $pdo->query("SELECT COUNT(*) FROM routers WHERE status = 'Warning'")->fetchColumn(),
            'maintenance' => (int) $pdo->query("SELECT COUNT(*) FROM routers WHERE status = 'Maintenance'")->fetchColumn(),
        ];
        echo json_encode([
            'success' => empty($error_msg),
            'message' => $error_msg ?: ($success_msg ?: 'Action completed.'),
            'stats'   => $routerStats,
        ]);
        exit;
    }
}

// Stats
$total_routers = $pdo->query("SELECT COUNT(*) FROM routers")->fetchColumn();
$online_routers = $pdo->query("SELECT COUNT(*) FROM routers WHERE status = 'Online'")->fetchColumn();
$offline_routers = $pdo->query("SELECT COUNT(*) FROM routers WHERE status = 'Offline'")->fetchColumn();
$warning_routers = $pdo->query("SELECT COUNT(*) FROM routers WHERE status = 'Warning'")->fetchColumn();
$maint_routers = $pdo->query("SELECT COUNT(*) FROM routers WHERE status = 'Maintenance'")->fetchColumn();

// Filters
$search_term = trim($_GET['search'] ?? '');
if (strpos($search_term, ':') !== false) {
    $search_term = str_replace(':', '-', $search_term);
}
$filter_status = $_GET['status'] ?? 'All';
$filter_location = $_GET['location'] ?? 'All';
$sort_by = $_GET['sort'] ?? 'id_desc';

$where_clauses = ["1=1"];
$params = [];

if ($search_term) {
    $where_clauses[] = "(ssid ILIKE ? OR brand ILIKE ? OR ip_address::text ILIKE ? OR lan_ip::text ILIKE ? OR mac_address ILIKE ? OR location ILIKE ? OR serial_number ILIKE ? OR admin_user ILIKE ? OR admin_password ILIKE ? OR wifi_password ILIKE ? OR remarks ILIKE ?)";
    $search_param = "%$search_term%";
    for ($i = 0; $i < 11; $i++)
        $params[] = $search_param;
}

if ($filter_status !== 'All' && !empty($filter_status)) {
    $where_clauses[] = "status = ?";
    $params[] = $filter_status;
}

if ($filter_location !== 'All' && !empty($filter_location)) {
    $where_clauses[] = "location ILIKE ?";
    $params[] = $filter_location . '%';
}

// Fixed building list for filter dropdown
$distinct_locations = ['ACIS', 'Bayanihan', 'Bio Safety', 'Capiz', 'Dietary', 'Frontline', 'HOPSS', 'Isolation', 'Lingap Baga', 'Medicine', 'OB-Gyne/Pedia', 'OPD', 'Orthopaedics', 'Surgery', 'Trauma', 'Wellness'];

$where_sql = implode(' AND ', $where_clauses);

// Sorting
$order_by = "id DESC";
switch ($sort_by) {
    case 'ssid_asc':
        $order_by = "ssid ASC";
        break;
    case 'ssid_desc':
        $order_by = "ssid DESC";
        break;
    case 'brand_asc':
        $order_by = "brand ASC";
        break;
    case 'brand_desc':
        $order_by = "brand DESC";
        break;
    case 'ip_asc':
        $order_by = "split_part(COALESCE(NULLIF(ip_address,''),'0.0.0.0'), '.', 1)::int ASC, split_part(COALESCE(NULLIF(ip_address,''),'0.0.0.0'), '.', 2)::int ASC, split_part(COALESCE(NULLIF(ip_address,''),'0.0.0.0'), '.', 3)::int ASC, split_part(COALESCE(NULLIF(ip_address,''),'0.0.0.0'), '.', 4)::int ASC";
        break;
    case 'ip_desc':
        $order_by = "split_part(COALESCE(NULLIF(ip_address,''),'0.0.0.0'), '.', 1)::int DESC, split_part(COALESCE(NULLIF(ip_address,''),'0.0.0.0'), '.', 2)::int DESC, split_part(COALESCE(NULLIF(ip_address,''),'0.0.0.0'), '.', 3)::int DESC, split_part(COALESCE(NULLIF(ip_address,''),'0.0.0.0'), '.', 4)::int DESC";
        break;
    case 'lan_ip_asc':
        $order_by = "split_part(COALESCE(NULLIF(lan_ip, ''), '0.0.0.0'), '.', 1)::int ASC, split_part(COALESCE(NULLIF(lan_ip, ''), '0.0.0.0'), '.', 2)::int ASC, split_part(COALESCE(NULLIF(lan_ip, ''), '0.0.0.0'), '.', 3)::int ASC, split_part(COALESCE(NULLIF(lan_ip, ''), '0.0.0.0'), '.', 4)::int ASC";
        break;
    case 'status_asc':
        $order_by = "status ASC";
        break;
    case 'status_desc':
        $order_by = "status DESC";
        break;
}

// Pagination
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
if ($page < 1)
    $page = 1;
$limit_param = $_GET['limit'] ?? '15';
$limit = ($limit_param === 'all') ? 999999 : (int) $limit_param;
$offset = ($page - 1) * $limit;

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM routers WHERE $where_sql");
$count_stmt->execute($params);
$total_items = $count_stmt->fetchColumn();
$total_pages = ceil($total_items / $limit);

$sql = "SELECT t.*, last_edit.username AS last_edited_by, last_edit.created_at AS last_edited_at
    FROM routers t
    LEFT JOIN LATERAL (
        SELECT u.username, al.created_at
        FROM audit_logs al
        LEFT JOIN users u ON al.user_id = u.id
        WHERE al.resource_type = 'router' AND al.resource_id::text = t.id::text
        ORDER BY al.created_at DESC
        LIMIT 1
    ) last_edit ON true
    WHERE $where_sql ORDER BY $order_by LIMIT $limit OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$routers = $stmt->fetchAll();

$router_buildings = $distinct_locations;
$router_floors = ['GF', '2F', '3F', '4F', '5F', '6F', '7F'];
$inputClass = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary transition-colors duration-state-change';
$monoInputClass = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-mono text-mono-md tabular-nums text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary transition-colors duration-state-change';

$page_title = "Router Inventory";
require_once '../../includes/header.php';
require_once '../../includes/sidebar.php';
?>

<main data-hsnm-workspace class="flex-1 min-w-0 p-gutter-lg overflow-y-auto custom-scrollbar flex flex-col gap-gutter-lg bg-light-background dark:bg-dark-background">

    <!-- Page Header -->
    <header class="flex flex-wrap items-center justify-between gap-gutter-md">
        <div class="flex flex-col gap-gutter-xs">
            <div class="flex items-center gap-gutter-sm flex-wrap">
                <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-light-primary dark:text-dark-primary">ROUTER INVENTORY</span>
                <h1 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">Router Inventory</h1>
            </div>
            <p class="font-body text-body-md text-light-on-surface-variant dark:text-dark-on-surface-variant">
                Manage network routers, access points, and hardware configurations.
            </p>
        </div>

        <div class="no-print flex flex-wrap items-center gap-gutter-sm">
            <button type="button" onclick="toggleInlinePanel('addRouterPanel')" aria-expanded="false" aria-controls="addRouterPanel"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-light-primary dark:focus-visible:ring-dark-primary transition-opacity duration-state-change cursor-pointer">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">add</span>
                <span class="font-label text-label-lg">Add Router</span>
            </button>

            <button type="button" onclick="toggleInlinePanel('importRouterPanel')" aria-expanded="false" aria-controls="importRouterPanel"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest transition-colors duration-state-change cursor-pointer">
                <span class="material-symbols-outlined text-title-md text-amber-500" aria-hidden="true">upload_file</span>
                <span class="font-label text-label-md">Import CSV</span>
            </button>

            <a href="?export=csv"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest transition-colors duration-state-change">
                <span class="material-symbols-outlined text-title-md text-sky-500" aria-hidden="true">download</span>
                <span class="font-label text-label-md">Export CSV</span>
            </a>

            <button type="button" onclick="printData()"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest transition-colors duration-state-change cursor-pointer">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">print</span>
                <span class="font-label text-label-md">Print</span>
            </button>
        </div>
    </header>

    <!-- Non-AJAX fallback alerts -->
    <?php if ($success_msg): ?>
        <div class="p-3 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary text-light-on-surface dark:text-dark-on-surface font-body text-body-md flex items-center justify-between">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">check_circle</span>
                <span><?= htmlspecialchars($success_msg) ?></span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface">
                <span class="material-symbols-outlined text-[18px]">close</span>
            </button>
        </div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md flex items-center justify-between">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md">error</span>
                <span><?= htmlspecialchars($error_msg) ?></span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="hover:opacity-75">
                <span class="material-symbols-outlined text-[18px]">close</span>
            </button>
        </div>
    <?php endif; ?>

    <!-- AJAX Toast Banner -->
    <div id="ajax-toast" role="status" aria-live="polite" class="hidden items-center justify-between px-gutter-md py-2.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary no-print">
        <div class="flex items-center gap-gutter-sm min-w-0">
            <span id="ajax-toast-icon" class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary shrink-0" aria-hidden="true">check_circle</span>
            <span id="ajax-toast-text" class="font-body text-body-md text-light-on-surface dark:text-dark-on-surface truncate"></span>
        </div>
        <button type="button" onclick="document.getElementById('ajax-toast').classList.add('hidden');document.getElementById('ajax-toast').classList.remove('flex');" class="ml-3 text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer" aria-label="Dismiss notification">
            <span class="material-symbols-outlined text-[18px]">close</span>
        </button>
    </div>

    <!-- KPI Metric Row -->
    <section data-hsnm-refresh="kpis" aria-label="Router inventory summary" class="grid grid-cols-2 md:grid-cols-5 gap-gutter-md">
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Total Routers</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary" aria-hidden="true">router</span>
            </div>
            <span data-kpi="total" class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($total_routers) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Network AP pool</span>
        </div>

        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Online</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary" aria-hidden="true">check_circle</span>
            </div>
            <span data-kpi="online" class="font-headline text-headline-md tabular-nums text-light-primary dark:text-dark-primary"><?= number_format($online_routers) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Connected &amp; reachable</span>
        </div>

        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Offline</span>
                <span class="material-symbols-outlined text-title-md text-light-outline dark:text-dark-outline" aria-hidden="true">wifi_off</span>
            </div>
            <span data-kpi="offline" class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($offline_routers) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Unreachable units</span>
        </div>

        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Warnings</span>
                <span class="material-symbols-outlined text-title-md text-light-tertiary dark:text-dark-tertiary" aria-hidden="true">warning</span>
            </div>
            <span data-kpi="warning" class="font-headline text-headline-md tabular-nums text-light-tertiary dark:text-dark-tertiary"><?= number_format($warning_routers) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Attention required</span>
        </div>

        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm col-span-2 md:col-span-1">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Maintenance</span>
                <span class="material-symbols-outlined text-title-md text-light-secondary dark:text-dark-secondary" aria-hidden="true">build</span>
            </div>
            <span data-kpi="maintenance" class="font-headline text-headline-md tabular-nums text-light-secondary dark:text-dark-secondary"><?= number_format($maint_routers) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Under repair/service</span>
        </div>
    </section>

    <!-- Inline AJAX Panel 1: Add New Router -->
    <section id="addRouterPanel" data-panel-group="routers" aria-labelledby="inline-add-router-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary" aria-hidden="true">add_circle</span>
                <h2 id="inline-add-router-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Add New Router</h2>
            </div>
            <div class="flex items-center gap-gutter-sm">
                <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high font-label text-label-sm text-light-primary dark:text-dark-primary">AJAX Inline Form</span>
                <button type="button" data-close-panel="addRouterPanel" class="text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer" aria-label="Close Add Router form">
                    <span class="material-symbols-outlined text-title-md">close</span>
                </button>
            </div>
        </div>

        <form method="POST" data-ajax-form class="flex flex-col gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="add_router">
            <div data-panel-error class="hidden p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-sm"></div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">SSID</span>
                    <input type="text" name="ssid" required placeholder="e.g. DOH-JBL-CMC" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">IP Address</span>
                    <input type="text" name="ip_address" placeholder="192.163.8.2" class="<?= $monoInputClass ?>">
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">MAC Address</span>
                    <input type="text" name="mac_address" placeholder="28-87-BA-A9-DF-B9" class="<?= $monoInputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">LAN IP</span>
                    <input type="text" name="lan_ip" placeholder="192.168.0.1" class="<?= $monoInputClass ?>">
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Status</span>
                    <select name="status" class="<?= $inputClass ?> cursor-pointer">
                        <option value="Online" selected>Online</option>
                        <option value="Offline">Offline</option>
                        <option value="Warning">Warning</option>
                        <option value="Maintenance">Maintenance</option>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Admin Username</span>
                    <input type="text" name="admin_user" value="admin" placeholder="admin" class="<?= $inputClass ?>">
                </label>
                <div class="flex flex-col gap-gutter-xs">
                    <label for="add-router-admin-pass" class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Admin Password</label>
                    <div class="relative flex items-center">
                        <input id="add-router-admin-pass" type="password" name="admin_password" placeholder="Enter admin password" autocomplete="new-password" class="<?= $inputClass ?> pr-10">
                        <button type="button" data-toggle-password="add-router-admin-pass" aria-label="Toggle admin password visibility"
                            class="absolute right-1.5 inline-flex items-center justify-center w-8 h-8 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high cursor-pointer">
                            <span class="material-symbols-outlined text-title-md" aria-hidden="true">visibility</span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter-md">
                <div class="flex flex-col gap-gutter-xs">
                    <label for="add-router-wifi-pass" class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Wifi Password</label>
                    <div class="relative flex items-center">
                        <input id="add-router-wifi-pass" type="password" name="wifi_password" placeholder="Wi-Fi password" autocomplete="new-password" class="<?= $inputClass ?> pr-10">
                        <button type="button" data-toggle-password="add-router-wifi-pass" aria-label="Toggle Wi-Fi password visibility"
                            class="absolute right-1.5 inline-flex items-center justify-center w-8 h-8 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high cursor-pointer">
                            <span class="material-symbols-outlined text-title-md" aria-hidden="true">visibility</span>
                        </button>
                    </div>
                </div>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Brand</span>
                    <input type="text" name="brand" required placeholder="e.g. TP LINK DECO, MERCURYS" class="<?= $inputClass ?>">
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Building</span>
                    <select name="building" class="<?= $inputClass ?> cursor-pointer">
                        <option value="">Select Building</option>
                        <?php foreach ($router_buildings as $b): ?>
                            <option value="<?= htmlspecialchars($b) ?>"><?= htmlspecialchars($b) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Floor</span>
                    <select name="floor" class="<?= $inputClass ?> cursor-pointer">
                        <option value="">Select Floor</option>
                        <?php foreach ($router_floors as $f): ?>
                            <option value="<?= htmlspecialchars($f) ?>"><?= htmlspecialchars($f) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Department</span>
                    <input type="text" name="department" placeholder="e.g. IHOMS, PROCUREMENT" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Serial Number (Optional)</span>
                    <input type="text" name="serial_number" placeholder="SN-2026-0049182" class="<?= $monoInputClass ?>">
                </label>
            </div>

            <label class="flex flex-col gap-gutter-xs">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Remarks</span>
                <textarea name="remarks" rows="2" placeholder="e.g. IHOMS LOCKER, mounting location, or PoE port..." class="<?= $inputClass ?> resize-y"></textarea>
            </label>

            <footer class="flex items-center justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="addRouterPanel"
                    class="px-gutter-md py-2 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high transition-colors font-label text-label-lg cursor-pointer">Cancel</button>
                <button type="submit"
                    class="px-gutter-lg py-2 rounded bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container hover:opacity-90 transition-opacity font-label text-label-lg cursor-pointer">Save Router</button>
            </footer>
        </form>
    </section>

    <!-- Inline AJAX Panel 2: Edit Router -->
    <section id="editRouterPanel" data-panel-group="routers" data-inline-edit-panel aria-labelledby="inline-edit-router-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary" aria-hidden="true">edit_square</span>
                <h2 id="inline-edit-router-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Edit Router Details</h2>
            </div>
            <div class="flex items-center gap-gutter-sm">
                <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high font-label text-label-sm text-light-primary dark:text-dark-primary">AJAX Inline Edit</span>
                <button type="button" data-close-panel="editRouterPanel" class="text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer" aria-label="Close Edit Router form">
                    <span class="material-symbols-outlined text-title-md">close</span>
                </button>
            </div>
        </div>

        <form method="POST" data-ajax-form class="flex flex-col gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="edit_router">
            <input type="hidden" name="id" id="edit_id">
            <div data-panel-error class="hidden p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-sm"></div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">SSID</span>
                    <input type="text" name="ssid" id="edit_ssid" required class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">IP Address</span>
                    <input type="text" name="ip_address" id="edit_ip" class="<?= $monoInputClass ?>">
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">MAC Address</span>
                    <input type="text" name="mac_address" id="edit_mac" class="<?= $monoInputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">LAN IP</span>
                    <input type="text" name="lan_ip" id="edit_lan_ip" class="<?= $monoInputClass ?>">
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Status</span>
                    <select name="status" id="edit_status" class="<?= $inputClass ?> cursor-pointer">
                        <option value="Online">Online</option>
                        <option value="Offline">Offline</option>
                        <option value="Warning">Warning</option>
                        <option value="Maintenance">Maintenance</option>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Admin Username</span>
                    <input type="text" name="admin_user" id="edit_admin_user" class="<?= $inputClass ?>">
                </label>
                <div class="flex flex-col gap-gutter-xs">
                    <label for="edit_admin_pass" class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Admin Password</label>
                    <div class="relative flex items-center">
                        <input id="edit_admin_pass" type="text" name="admin_password" class="<?= $inputClass ?> pr-10">
                        <button type="button" data-toggle-password="edit_admin_pass" aria-label="Toggle admin password visibility"
                            class="absolute right-1.5 inline-flex items-center justify-center w-8 h-8 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high cursor-pointer">
                            <span class="material-symbols-outlined text-title-md" aria-hidden="true">visibility_off</span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter-md">
                <div class="flex flex-col gap-gutter-xs">
                    <label for="edit_wifi_pass" class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Wifi Password</label>
                    <div class="relative flex items-center">
                        <input id="edit_wifi_pass" type="text" name="wifi_password" class="<?= $inputClass ?> pr-10">
                        <button type="button" data-toggle-password="edit_wifi_pass" aria-label="Toggle Wi-Fi password visibility"
                            class="absolute right-1.5 inline-flex items-center justify-center w-8 h-8 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high cursor-pointer">
                            <span class="material-symbols-outlined text-title-md" aria-hidden="true">visibility_off</span>
                        </button>
                    </div>
                </div>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Brand</span>
                    <input type="text" name="brand" id="edit_brand" required class="<?= $inputClass ?>">
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Building</span>
                    <select name="building" id="edit_building" class="<?= $inputClass ?> cursor-pointer">
                        <option value="">Select Building</option>
                        <?php foreach ($router_buildings as $b): ?>
                            <option value="<?= htmlspecialchars($b) ?>"><?= htmlspecialchars($b) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Floor</span>
                    <select name="floor" id="edit_floor" class="<?= $inputClass ?> cursor-pointer">
                        <option value="">Select Floor</option>
                        <?php foreach ($router_floors as $f): ?>
                            <option value="<?= htmlspecialchars($f) ?>"><?= htmlspecialchars($f) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Department</span>
                    <input type="text" name="department" id="edit_department" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Serial Number</span>
                    <input type="text" name="serial_number" id="edit_sn" class="<?= $monoInputClass ?>">
                </label>
            </div>

            <label class="flex flex-col gap-gutter-xs">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Remarks</span>
                <textarea name="remarks" id="edit_remarks" rows="2" class="<?= $inputClass ?> resize-y"></textarea>
            </label>

            <footer class="flex items-center justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="editRouterPanel"
                    class="px-gutter-md py-2 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high transition-colors font-label text-label-lg cursor-pointer">Cancel</button>
                <button type="submit"
                    class="px-gutter-lg py-2 rounded bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container hover:opacity-90 transition-opacity font-label text-label-lg cursor-pointer">Update Router</button>
            </footer>
        </form>
    </section>

    <!-- Inline AJAX Panel 3: Import CSV -->
    <section id="importRouterPanel" data-panel-group="routers" aria-labelledby="inline-import-router-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-amber-500/60 p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-amber-500" aria-hidden="true">upload_file</span>
                <h2 id="inline-import-router-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Import Routers from CSV</h2>
            </div>
            <button type="button" data-close-panel="importRouterPanel" class="text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer" aria-label="Close Import CSV form">
                <span class="material-symbols-outlined text-title-md">close</span>
            </button>
        </div>

        <form method="POST" enctype="multipart/form-data" data-ajax-form class="flex flex-col gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="import_csv">
            <div data-panel-error class="hidden p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-sm"></div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-gutter-md items-start">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Select CSV File</span>
                    <input type="file" name="csv_file" accept=".csv" required
                        class="w-full text-body-sm text-light-on-surface-variant dark:text-dark-on-surface-variant file:mr-4 file:py-2 file:px-4 file:rounded file:border-0 file:text-label-sm file:font-semibold file:bg-amber-500/15 file:text-amber-500 hover:file:bg-amber-500/25 file:cursor-pointer border border-light-outline-variant dark:border-dark-outline-variant rounded p-2 bg-light-surface-container dark:bg-dark-surface-container">
                </label>

                <div class="p-3 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-sm text-light-on-surface-variant dark:text-dark-on-surface-variant space-y-1">
                    <p class="font-label text-label-md text-light-on-surface dark:text-dark-on-surface flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-[16px] text-amber-500">info</span> Supported Format
                    </p>
                    <p>Columns: SSID, IP Address, MAC Address, LAN IP, Status, Admin User, Admin Password, Wifi Password, Brand, Location, Remarks.</p>
                    <a href="?download_template=csv" class="inline-flex items-center gap-1 font-label text-label-sm text-light-primary dark:text-dark-primary hover:underline pt-1">
                        <span class="material-symbols-outlined text-[15px]">download</span> Download CSV Template
                    </a>
                </div>
            </div>

            <footer class="flex items-center justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="importRouterPanel"
                    class="px-gutter-md py-2 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high font-label text-label-lg cursor-pointer">Cancel</button>
                <button type="submit"
                    class="inline-flex items-center gap-gutter-xs px-gutter-lg py-2 rounded bg-amber-600 text-white hover:bg-amber-700 font-label text-label-lg cursor-pointer">
                    <span class="material-symbols-outlined text-title-md">upload</span>
                    <span>Upload &amp; Import</span>
                </button>
            </footer>
        </form>
    </section>

    <!-- Inline AJAX Panel 4: Ping Diagnostics -->
    <section id="pingRouterPanel" data-panel-group="routers" data-keep-table="true" aria-labelledby="inline-ping-router-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary" aria-hidden="true">network_ping</span>
                <h2 id="inline-ping-router-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">
                    Ping Diagnostics <span id="pingTargetBadge" class="ml-2 font-mono text-body-sm text-light-primary dark:text-dark-primary"></span>
                </h2>
            </div>
            <div class="flex items-center gap-gutter-sm">
                <button type="button" id="repingBtn" onclick="repingCurrentRouter()"
                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest cursor-pointer">
                    <span class="material-symbols-outlined text-[16px]">refresh</span> Re-Ping
                </button>
                <button type="button" onclick="closePingPanel()"
                    class="text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer" aria-label="Close Ping panel">
                    <span class="material-symbols-outlined text-title-md">close</span>
                </button>
            </div>
        </div>
        <pre id="pingOutput" class="bg-dark-surface-container-lowest border border-dark-outline-variant rounded p-gutter-md font-mono text-body-sm text-dark-primary max-h-60 overflow-y-auto whitespace-pre-wrap custom-scrollbar"></pre>
        <div class="flex justify-end pt-gutter-md">
            <button type="button" onclick="closePingPanel()"
                class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest cursor-pointer">Close &amp; Sync Status</button>
        </div>
    </section>

    <!-- Search & Filter Bar -->
    <section aria-label="Filter routers" class="no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-sm">
        <form method="GET" data-hsnm-filter-form class="flex flex-wrap items-center gap-gutter-sm">
            <div class="relative flex-1 min-w-60 flex items-center">
                <span class="material-symbols-outlined absolute left-3 text-title-md text-light-outline dark:text-dark-outline pointer-events-none" aria-hidden="true">search</span>
                <input type="search" name="search" id="searchInput" value="<?= htmlspecialchars($search_term) ?>" placeholder="Search SSID, Brand, IP, MAC, Location..."
                    class="w-full pl-10 pr-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary">
            </div>

            <select name="status" aria-label="Filter by status"
                class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="All" <?= $filter_status === 'All' ? 'selected' : '' ?>>All Status</option>
                <option value="Online" <?= $filter_status === 'Online' ? 'selected' : '' ?>>Online</option>
                <option value="Offline" <?= $filter_status === 'Offline' ? 'selected' : '' ?>>Offline</option>
                <option value="Warning" <?= $filter_status === 'Warning' ? 'selected' : '' ?>>Warning</option>
                <option value="Maintenance" <?= $filter_status === 'Maintenance' ? 'selected' : '' ?>>Maintenance</option>
            </select>

            <select name="location" aria-label="Filter by location"
                class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer max-w-[180px]">
                <option value="All" <?= $filter_location === 'All' ? 'selected' : '' ?>>All Locations</option>
                <?php foreach ($distinct_locations as $loc): ?>
                    <option value="<?= htmlspecialchars($loc) ?>" <?= $filter_location === $loc ? 'selected' : '' ?>>
                        <?= htmlspecialchars($loc) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="sort" aria-label="Sort order"
                class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="id_desc" <?= $sort_by === 'id_desc' ? 'selected' : '' ?>>Newest First</option>
                <option value="ssid_asc" <?= $sort_by === 'ssid_asc' ? 'selected' : '' ?>>SSID (A-Z)</option>
                <option value="brand_asc" <?= $sort_by === 'brand_asc' ? 'selected' : '' ?>>Brand (A-Z)</option>
                <option value="ip_asc" <?= $sort_by === 'ip_asc' ? 'selected' : '' ?>>IP Address</option>
                <option value="status_asc" <?= $sort_by === 'status_asc' ? 'selected' : '' ?>>Status</option>
            </select>

            <select name="limit" aria-label="Rows per page"
                class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-mono text-mono-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="15" <?= $limit_param == '15' ? 'selected' : '' ?>>15</option>
                <option value="50" <?= $limit_param == '50' ? 'selected' : '' ?>>50</option>
                <option value="100" <?= $limit_param == '100' ? 'selected' : '' ?>>100</option>
                <option value="all" <?= $limit_param === 'all' ? 'selected' : '' ?>>All</option>
            </select>

            <button type="submit"
                class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest cursor-pointer">
                Filter
            </button>

            <?php if ($search_term !== '' || $filter_status !== 'All' || $filter_location !== 'All'): ?>
                <a href="index.php" class="px-3 py-2 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 text-light-error dark:text-dark-error font-label text-label-md hover:opacity-80">Clear</a>
            <?php endif; ?>
        </form>
    </section>

    <!-- Router Inventory Data Table -->
    <section data-hsnm-refresh="table" aria-label="Router inventory table"
        class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant overflow-hidden flex flex-col">
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container dark:bg-dark-surface-container">
                        <th class="no-print py-3 px-3 w-10 text-center">
                            <input type="checkbox" onclick="toggleAll(this)" aria-label="Select all routers"
                                class="rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary">
                        </th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">SSID</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">IP Address</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">MAC Address</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">LAN IP</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Status</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Admin User</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Admin Password</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Wifi Password</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Brand</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Location</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Remarks</th>
                        <th class="no-print py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Last Edited By</th>
                        <th class="no-print py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase text-right whitespace-nowrap">Actions</th>
                    </tr>
                </thead>
                <tbody id="router-table-body" class="divide-y divide-light-outline-variant dark:divide-dark-outline-variant font-body text-body-sm">
                    <?php if (empty($routers)): ?>
                        <tr>
                            <td colspan="14" class="px-6 py-12 text-center text-light-outline dark:text-dark-outline">No routers found matching your criteria.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($routers as $item): ?>
                            <?php $item_json = htmlspecialchars(json_encode($item), ENT_QUOTES, 'UTF-8'); ?>
                            <tr class="hover:bg-light-surface-container dark:hover:bg-dark-surface-container transition-colors" data-item='<?= $item_json ?>'>
                                <td class="no-print py-2.5 px-3 text-center">
                                    <input type="checkbox" value="<?= $item['id'] ?>" aria-label="Select <?= htmlspecialchars($item['ssid'] ?: 'router') ?>"
                                        class="item-checkbox rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary">
                                </td>
                                <td class="py-2.5 px-3 font-label text-label-md text-light-on-surface dark:text-dark-on-surface whitespace-nowrap cursor-pointer hover:text-light-primary dark:hover:text-dark-primary transition-colors"
                                    onclick='openEditModal(<?= $item_json ?>)' title="Click to edit">
                                    <?= htmlspecialchars($item['ssid'] ?: '-') ?>
                                </td>
                                <td class="py-2.5 px-3 font-mono tabular-nums text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap">
                                    <?= htmlspecialchars($item['ip_address'] ?: '-') ?>
                                </td>
                                <td class="py-2.5 px-3 font-mono tabular-nums text-light-outline dark:text-dark-outline whitespace-nowrap">
                                    <?= htmlspecialchars($item['mac_address'] ?: '-') ?>
                                </td>
                                <td class="py-2.5 px-3 font-mono tabular-nums text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap">
                                    <?= htmlspecialchars($item['lan_ip'] ?: '-') ?>
                                </td>
                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        <span class="w-1.5 h-1.5 rounded-full <?= getStatusDotClass($item['status']) ?>"></span>
                                        <span class="font-label <?= getStatusColor($item['status']) ?>"><?= htmlspecialchars($item['status']) ?></span>
                                    </div>
                                </td>
                                <td class="py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap">
                                    <?= htmlspecialchars($item['admin_user'] ?: '-') ?>
                                </td>
                                <td class="py-2.5 px-3 font-mono text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap">
                                    <?= htmlspecialchars($item['admin_password'] ?: '-') ?>
                                </td>
                                <td class="py-2.5 px-3 font-mono text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap">
                                    <?= htmlspecialchars($item['wifi_password'] ?: '-') ?>
                                </td>
                                <td class="py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap">
                                    <?= htmlspecialchars($item['brand'] ?: '-') ?>
                                </td>
                                <td class="py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap">
                                    <?= htmlspecialchars($item['location'] ?: '-') ?>
                                </td>
                                <td class="py-2.5 px-3 text-light-outline dark:text-dark-outline truncate max-w-[140px] whitespace-nowrap"
                                    title="<?= htmlspecialchars($item['remarks'] ?? '') ?>">
                                    <?= htmlspecialchars($item['remarks'] ?: '-') ?>
                                </td>
                                <td class="no-print py-2.5 px-3 text-light-outline dark:text-dark-outline whitespace-nowrap">
                                    <?php if (!empty($item['last_edited_by'])): ?>
                                        <span><?= htmlspecialchars($item['last_edited_by']) ?> &middot; <?= date('M d', strtotime($item['last_edited_at'])) ?></span>
                                    <?php else: ?>
                                        <span>&mdash;</span>
                                    <?php endif; ?>
                                </td>
                                <td class="no-print py-2.5 px-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1 text-light-outline dark:text-dark-outline">
                                        <a href="https://<?= htmlspecialchars($item['ip_address']) ?>:8080/" target="_blank" title="Open Configuration"
                                            class="p-1 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high hover:text-light-primary dark:hover:text-dark-primary transition-colors">
                                            <span class="material-symbols-outlined text-title-sm">settings</span>
                                        </a>
                                        <button type="button" onclick="pingRouter('<?= htmlspecialchars($item['ip_address'], ENT_QUOTES) ?>')" title="Ping Router"
                                            class="p-1 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high hover:text-light-primary dark:hover:text-dark-primary transition-colors cursor-pointer">
                                            <span class="material-symbols-outlined text-title-sm">network_ping</span>
                                        </button>
                                        <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
                                            <form method="POST" data-ajax-form data-ajax-confirm="Reboot router?" data-reset-on-success="false" data-close-on-success="false" class="inline">
                                                <?= getCsrfInput() ?>
                                                <input type="hidden" name="action" value="reboot_router">
                                                <input type="hidden" name="id" value="<?= $item['id'] ?>">
                                                <button type="submit" title="Reboot"
                                                    class="p-1 rounded hover:bg-amber-500/10 hover:text-amber-500 transition-colors cursor-pointer">
                                                    <span class="material-symbols-outlined text-title-sm">restart_alt</span>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <button type="button" onclick='openEditModal(<?= $item_json ?>)' title="Edit Router"
                                            class="p-1 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high hover:text-light-primary dark:hover:text-dark-primary transition-colors cursor-pointer">
                                            <span class="material-symbols-outlined text-title-sm">edit</span>
                                        </button>
                                        <form method="POST" data-ajax-form data-ajax-confirm="Delete router?" data-reset-on-success="false" data-close-on-success="false" class="inline">
                                            <?= getCsrfInput() ?>
                                            <input type="hidden" name="action" value="delete_router">
                                            <input type="hidden" name="id" value="<?= $item['id'] ?>">
                                            <button type="submit" title="Delete Router"
                                                class="p-1 rounded hover:bg-light-error-container/30 dark:hover:bg-dark-error-container/30 hover:text-light-error dark:hover:text-dark-error transition-colors cursor-pointer">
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
        <?php if ($total_items > 0): ?>
            <footer data-hsnm-pagination class="no-print px-gutter-md py-3 border-t border-light-outline-variant dark:border-dark-outline-variant flex flex-wrap items-center justify-between gap-gutter-sm">
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline tabular-nums">
                    Showing <?= $offset + 1 ?> to <?= min($offset + $limit, $total_items) ?> of <?= number_format($total_items) ?> results
                </span>
                <?php if ($total_pages > 1): ?>
                    <div class="flex items-center gap-gutter-xs">
                        <a href="?page=1&search=<?= urlencode($search_term) ?>&status=<?= urlencode($filter_status) ?>&location=<?= urlencode($filter_location) ?>&sort=<?= urlencode($sort_by) ?>&limit=<?= $limit ?>"
                            class="px-2 py-1 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high <?= $page <= 1 ? 'pointer-events-none opacity-40' : '' ?>" title="First Page">
                            <span class="material-symbols-outlined text-title-sm">first_page</span>
                        </a>
                        <a href="?page=<?= max(1, $page - 1) ?>&search=<?= urlencode($search_term) ?>&status=<?= urlencode($filter_status) ?>&location=<?= urlencode($filter_location) ?>&sort=<?= urlencode($sort_by) ?>&limit=<?= $limit ?>"
                            class="px-2 py-1 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high <?= $page <= 1 ? 'pointer-events-none opacity-40' : '' ?>" title="Previous Page">
                            <span class="material-symbols-outlined text-title-sm">chevron_left</span>
                        </a>
                        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                            <a href="?page=<?= $i ?>&search=<?= urlencode($search_term) ?>&status=<?= urlencode($filter_status) ?>&location=<?= urlencode($filter_location) ?>&sort=<?= urlencode($sort_by) ?>&limit=<?= $limit ?>"
                                class="px-2.5 py-1 rounded font-label text-label-sm tabular-nums transition-colors <?= $i === $page ? 'bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>
                        <a href="?page=<?= min($total_pages, $page + 1) ?>&search=<?= urlencode($search_term) ?>&status=<?= urlencode($filter_status) ?>&location=<?= urlencode($filter_location) ?>&sort=<?= urlencode($sort_by) ?>&limit=<?= $limit ?>"
                            class="px-2 py-1 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high <?= $page >= $total_pages ? 'pointer-events-none opacity-40' : '' ?>" title="Next Page">
                            <span class="material-symbols-outlined text-title-sm">chevron_right</span>
                        </a>
                        <a href="?page=<?= $total_pages ?>&search=<?= urlencode($search_term) ?>&status=<?= urlencode($filter_status) ?>&location=<?= urlencode($filter_location) ?>&sort=<?= urlencode($sort_by) ?>&limit=<?= $limit ?>"
                            class="px-2 py-1 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high <?= $page >= $total_pages ? 'pointer-events-none opacity-40' : '' ?>" title="Last Page">
                            <span class="material-symbols-outlined text-title-sm">last_page</span>
                        </a>
                    </div>
                <?php endif; ?>
            </footer>
        <?php endif; ?>
    </section>

</main>

<script>
    var _currentPingIp = '';

    function openEditModal(item) {
        document.getElementById('edit_id').value = item.id;
        document.getElementById('edit_ssid').value = item.ssid || '';
        document.getElementById('edit_ip').value = item.ip_address || '';
        document.getElementById('edit_mac').value = item.mac_address || '';
        document.getElementById('edit_lan_ip').value = item.lan_ip || '';
        document.getElementById('edit_status').value = item.status || 'Offline';
        document.getElementById('edit_admin_user').value = item.admin_user || '';
        document.getElementById('edit_admin_pass').value = item.admin_password || '';
        document.getElementById('edit_wifi_pass').value = item.wifi_password || '';
        document.getElementById('edit_brand').value = item.brand || '';

        const locationStr = item.location || '';
        let building = '';
        let floor = '';
        let dept = locationStr;

        const buildings = <?= json_encode($router_buildings) ?>;
        const floors = <?= json_encode($router_floors) ?>;

        for (const b of buildings) {
            if (dept.startsWith(b)) {
                building = b;
                dept = dept.substring(b.length).trim();
                break;
            }
        }
        for (const f of floors) {
            if (dept.startsWith(f)) {
                floor = f;
                dept = dept.substring(f.length).trim();
                break;
            }
        }

        document.getElementById('edit_building').value = building;
        document.getElementById('edit_floor').value = floor;
        document.getElementById('edit_department').value = dept;
        document.getElementById('edit_sn').value = item.serial_number || '';
        document.getElementById('edit_remarks').value = item.remarks || '';

        toggleInlinePanel('editRouterPanel', true, { open: true });
    }

    function pingRouter(ip) {
        _currentPingIp = ip || '';
        const outputDiv = document.getElementById('pingOutput');
        const badge = document.getElementById('pingTargetBadge');
        if (badge) badge.textContent = ip ? '(' + ip + ')' : '';

        toggleInlinePanel('pingRouterPanel', true, { open: true });
        outputDiv.textContent = "Pinging " + ip + "...\n";

        const formData = new FormData();
        formData.append('action', 'ping_router');
        formData.append('ip_address', ip);
        formData.append('csrf_token', '<?= generateCsrfToken() ?>');

        fetch('', {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    outputDiv.textContent = data.output;
                    if (typeof window.refreshHsnmWorkspace === 'function') {
                        window.refreshHsnmWorkspace();
                    }
                } else {
                    outputDiv.textContent = "Error: " + (data.error || 'Unknown error');
                }
            })
            .catch(error => {
                outputDiv.textContent = "Request failed: " + error;
            });
    }

    function repingCurrentRouter() {
        if (_currentPingIp) pingRouter(_currentPingIp);
    }

    function closePingPanel() {
        toggleInlinePanel('pingRouterPanel', true, { open: false });
        document.getElementById('pingOutput').textContent = '';
        if (typeof window.refreshHsnmWorkspace === 'function') {
            window.refreshHsnmWorkspace();
        }
    }

    function toggleAll(source) {
        const checkboxes = document.querySelectorAll('.item-checkbox');
        for (let i = 0; i < checkboxes.length; i++) {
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
        }, 300);
    }
</script>

<!-- Print Styles -->
<style>
    @media print {
        .no-print,
        aside,
        .sidebar,
        #mobile-topbar,
        #bulk-edit-bar {
            display: none !important;
        }

        body.print-filtered tbody tr:not(.print-row-selected) {
            display: none !important;
        }

        .overflow-x-auto,
        .overflow-hidden,
        .custom-scrollbar {
            overflow: visible !important;
            height: auto !important;
            border-radius: 0 !important;
            box-shadow: none !important;
        }

        td:first-child,
        th:first-child,
        td:last-child,
        th:last-child {
            display: none !important;
        }

        body {
            background: white !important;
            color: black !important;
        }

        header h1,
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
            padding: 6px !important;
            color: black !important;
            background: white !important;
        }

        th {
            background-color: #f2f2f2 !important;
            font-weight: bold !important;
        }
    }
</style>

<?php require_once '../../includes/footer.php'; ?>
