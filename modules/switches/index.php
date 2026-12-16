<?php
require_once '../../config.php';
requireModuleAccess('switches');

// Handle CSV Export
// --- CSV Template Download ---
if (isset($_GET['download_template']) && $_GET['download_template'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="switches_template.csv"');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['Switch ID', 'Model', 'Manufacturer', 'Serial Number', 'IP Address', 'MAC Address', 'Location', 'Port Count', 'Port Details', 'Port Status', 'Status', 'Personnel', 'Last Maintenance', 'Next Maintenance', 'Remarks']);
    fputcsv($output, ['SW-01', 'Catalyst 2960-X', 'Cisco', 'FOC1234567', '192.168.1.2', '00:1A:2B:3C:4D:5E', 'Server Room Rack 1', '24', '1-24 GigabitEthernet', 'All Up', 'Online', 'Network Team', '2026-01-10', '2026-07-10', 'Core Distribution Switch']);
    fclose($output);
    exit;
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $stmt = $pdo->query("SELECT * FROM switches ORDER BY id ASC");
    $switches = $stmt->fetchAll();

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="switches_export_' . date('Y-m-d_His') . '.csv"');

    $output = fopen('php://output', 'w');
    // Align with DB: switch_id, model, manufacturer, serial, ip_address, mac_address, building_location, floor, ports, port_details, ports_status, status, personnel, last_maintenance, next_maintenance, remarks
    fputcsv($output, ['Switch ID', 'Model', 'Manufacturer', 'Serial', 'IP Address', 'MAC Address', 'Building Location', 'Floor', 'Ports', 'Port Details', 'Port Status', 'Status', 'Personnel', 'Last Maintenance', 'Next Maintenance', 'Remarks']);

    foreach ($switches as $switch) {
        fputcsv($output, [
            escapeCsvField($switch['switch_id']),
            escapeCsvField($switch['model']),
            escapeCsvField($switch['manufacturer']),
            escapeCsvField($switch['serial']),
            escapeCsvField($switch['ip_address']),
            escapeCsvField($switch['mac_address']),
            escapeCsvField($switch['building_location']),
            escapeCsvField($switch['floor']),
            escapeCsvField($switch['ports']),
            escapeCsvField($switch['port_details']),
            escapeCsvField($switch['ports_status']),
            escapeCsvField($switch['status']),
            escapeCsvField($switch['personnel']),
            escapeCsvField($switch['last_maintenance']),
            escapeCsvField($switch['next_maintenance']),
            escapeCsvField($switch['remarks'])
        ]);
    }

    fclose($output);
    exit;
}

// Handle Actions
// Handle Actions
$success_msg = '';
$error_msg = '';

function generateNextSwitchId($pdo)
{
    // Find the latest SW-XXXXX ID
    $stmt = $pdo->query("SELECT switch_id FROM switches WHERE switch_id LIKE 'SW-%' ORDER BY LENGTH(switch_id) DESC, switch_id DESC LIMIT 1");
    $last_id = $stmt->fetchColumn();

    if ($last_id) {
        // Extract number
        $num = (int) substr($last_id, 3);
        $next_num = $num + 1;
    } else {
        $next_num = 1;
    }

    return 'SW-' . str_pad($next_num, 5, '0', STR_PAD_LEFT);
}

$success_msg = $success_msg ?? '';
$error_msg = $error_msg ?? '';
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

                    // switch_id, model, manufacturer, serial, ip_address, mac_address
                    $sid = $row[0] ?? '';
                    if (empty($sid)) {
                        $sid = generateNextSwitchId($pdo);
                    }
                    $sn = trim($row[3] ?? '');
                    if (in_array(strtolower($sn), ['', 'n/a', 'na', 'none'])) {
                        $sn = null;
                    }
                    $ip = $row[4] ?? '';
                    $mac = $row[5] ?? '';

                    // Duplicate Check
                    $check_clauses = [];
                    $check_params = [];

                    if (!empty($sid)) {
                        $check_clauses[] = "switch_id = ?";
                        $check_params[] = $sid;
                    }
                    if (!empty($sn)) {
                        $check_clauses[] = "serial = ?";
                        $check_params[] = $sn;
                    }
                    if (!empty($ip)) {
                        $check_clauses[] = "ip_address = ?";
                        $check_params[] = $ip;
                    }
                    if (!empty($mac)) {
                        $check_clauses[] = "mac_address = ?";
                        $check_params[] = $mac;
                    }

                    if (!empty($check_clauses)) {
                        $check_sql = "SELECT COUNT(*) FROM switches WHERE " . implode(" OR ", $check_clauses);
                        $chk = $pdo->prepare($check_sql);
                        $chk->execute($check_params);
                        if ($chk->fetchColumn() > 0) {
                            $duplicates++;
                            continue;
                        }
                    }

                    try {
                        // switch_id, model, manufacturer, serial, ip_address, mac_address, building_location, floor, ports, port_details, ports_status, status, personnel, last_maintenance, next_maintenance, remarks
                        $stmt = $pdo->prepare("INSERT INTO switches (switch_id, model, manufacturer, serial, ip_address, mac_address, building_location, floor, ports, port_details, ports_status, status, personnel, last_maintenance, next_maintenance, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([
                            $sid, // switch_id
                            $row[1] ?? '', // model
                            $row[2] ?? '', // manufacturer
                            $sn, // serial
                            $ip, // ip_address
                            $mac, // mac_address
                            $row[6] ?? '', // building_location
                            $row[7] ?? '', // floor
                            $row[8] ?? '', // ports
                            $row[9] ?? '', // port_details
                            $row[10] ?? '', // ports_status
                            $row[11] ?? 'Active', // status
                            $row[12] ?? '', // personnel
                            !empty($row[13]) ? $row[13] : null, // last_maintenance
                            $row[14] ?? '', // next_maintenance
                            $row[15] ?? ''  // remarks
                        ]);
                        $imported++;
                    } catch (Exception $e) {
                        $errors[] = "Row " . ($imported + $duplicates + 1) . ": " . $e->getMessage();
                    }
                }

                fclose($file);

                $msg_parts = ["Imported $imported switches"];
                if ($duplicates > 0)
                    $msg_parts[] = "$duplicates duplicates skipped";
                if (!empty($errors))
                    $msg_parts[] = count($errors) . " failed";

                $success_msg = implode(", ", $msg_parts) . ".";
                logAudit($pdo, 'import_switches', "Imported $imported switches (Skipped $duplicates)", 'switch', null);
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error importing CSV');
            }
        }
    } elseif ($_POST['action'] === 'add_switch') {
        $sid = $_POST['switch_id'] ?? '';
        if (empty($sid)) {
            $sid = generateNextSwitchId($pdo);
        }
        $model = $_POST['model'] ?? '';
        $manu = $_POST['manufacturer'] ?? '';
        $sn = trim($_POST['serial'] ?? '');
        if (in_array(strtolower($sn), ['', 'n/a', 'na', 'none'])) {
            $sn = null;
        }
        $ip = $_POST['ip_address'] ?? '';
        $mac = $_POST['mac_address'] ?? '';
        $building_location = $_POST['building_location'] ?? '';
        $floor = $_POST['floor'] ?? '';
        $ports = $_POST['ports'] ?? '';
        $p_det = $_POST['port_details'] ?? '';
        $p_stat = $_POST['ports_status'] ?? '';
        $status = $_POST['status'] ?? 'Active';
        $personnel = $_POST['personnel'] ?? '';
        $last_m = !empty($_POST['last_maintenance']) ? $_POST['last_maintenance'] : null;
        $next_m = $_POST['next_maintenance'] ?? '';
        $remarks = $_POST['remarks'] ?? '';

        if (true) {
            // Check Duplicates
            $dups = [];
            if (!empty($sid)) {
                $c = $pdo->prepare("SELECT COUNT(*) FROM switches WHERE switch_id = ?");
                $c->execute([$sid]);
                if ($c->fetchColumn() > 0)
                    $dups[] = "Switch ID";
            }
            if (!empty($sn)) {
                $c = $pdo->prepare("SELECT COUNT(*) FROM switches WHERE serial = ?");
                $c->execute([$sn]);
                if ($c->fetchColumn() > 0)
                    $dups[] = "Serial Number";
            }
            if (!empty($ip)) {
                $c = $pdo->prepare("SELECT COUNT(*) FROM switches WHERE ip_address = ?");
                $c->execute([$ip]);
                if ($c->fetchColumn() > 0)
                    $dups[] = "IP Address";
            }
            if (!empty($mac)) {
                $c = $pdo->prepare("SELECT COUNT(*) FROM switches WHERE mac_address = ?");
                $c->execute([$mac]);
                if ($c->fetchColumn() > 0)
                    $dups[] = "MAC Address";
            }

            if (!empty($dups)) {
                $error_msg = "Duplicate data found: " . implode(', ', $dups);
            } else {
                try {
                    $stmt = $pdo->prepare("INSERT INTO switches (switch_id, model, manufacturer, serial, ip_address, mac_address, building_location, floor, ports, port_details, ports_status, status, personnel, last_maintenance, next_maintenance, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$sid, $model, $manu, $sn, $ip, $mac, $building_location, $floor, $ports, $p_det, $p_stat, $status, $personnel, $last_m, $next_m, $remarks]);
                    $new_sw_id = $pdo->lastInsertId();
                    $add_detail = "Added Switch | Switch ID: $sid | Model: $model | Manu: $manu | Serial: $sn | IP: $ip | MAC: $mac | Location: $building_location $floor | Status: $status | Personnel: $personnel";
                    if ($remarks)
                        $add_detail .= " | Remarks: $remarks";
                    logAudit($pdo, 'add_switch', $add_detail, 'switch', $new_sw_id);
                    /* logChangelog($pdo, 'feature', 'Switch Inventory', "Added Switch: $sid ($model)", "Location: $building_location $floor | Status: $status"); removed */
                    $success_msg = "Switch added successfully.";
                } catch (Exception $e) {
                    $error_msg = hsnmSafeError($e, 'Error adding switch');
                }
            }
        }
    } elseif ($_POST['action'] === 'edit_switch') {
        $id = $_POST['id'] ?? 0;
        $sid = $_POST['switch_id'] ?? '';
        if (empty($sid)) {
            $sid = generateNextSwitchId($pdo);
        }
        $model = $_POST['model'] ?? '';
        $manu = $_POST['manufacturer'] ?? '';
        $sn = trim($_POST['serial'] ?? '');
        if (in_array(strtolower($sn), ['', 'n/a', 'na', 'none'])) {
            $sn = null;
        }
        $ip = $_POST['ip_address'] ?? '';
        $mac = $_POST['mac_address'] ?? '';
        $building_location = $_POST['building_location'] ?? '';
        $floor = $_POST['floor'] ?? '';
        $ports = $_POST['ports'] ?? '';
        $p_det = $_POST['port_details'] ?? '';
        $p_stat = $_POST['ports_status'] ?? '';
        $status = $_POST['status'] ?? 'Active';
        $personnel = $_POST['personnel'] ?? '';
        $last_m = !empty($_POST['last_maintenance']) ? $_POST['last_maintenance'] : null;
        $next_m = $_POST['next_maintenance'] ?? '';
        $remarks = $_POST['remarks'] ?? '';

        if ($id) {
            // Check Duplicates (excluding current ID)
            $dups = [];
            if (!empty($sid)) {
                $c = $pdo->prepare("SELECT COUNT(*) FROM switches WHERE switch_id = ? AND id != ?");
                $c->execute([$sid, $id]);
                if ($c->fetchColumn() > 0)
                    $dups[] = "Switch ID";
            }
            if (!empty($sn)) {
                $c = $pdo->prepare("SELECT COUNT(*) FROM switches WHERE serial = ? AND id != ?");
                $c->execute([$sn, $id]);
                if ($c->fetchColumn() > 0)
                    $dups[] = "Serial Number";
            }
            if (!empty($ip)) {
                $c = $pdo->prepare("SELECT COUNT(*) FROM switches WHERE ip_address = ? AND id != ?");
                $c->execute([$ip, $id]);
                if ($c->fetchColumn() > 0)
                    $dups[] = "IP Address";
            }
            if (!empty($mac)) {
                $c = $pdo->prepare("SELECT COUNT(*) FROM switches WHERE mac_address = ? AND id != ?");
                $c->execute([$mac, $id]);
                if ($c->fetchColumn() > 0)
                    $dups[] = "MAC Address";
            }

            if (!empty($dups)) {
                $error_msg = "Duplicate data found: " . implode(', ', $dups);
            } else {
                try {
                    // Snapshot old record for field-level diff
                    $snap_sw = $pdo->prepare("SELECT * FROM switches WHERE id = ?");
                    $snap_sw->execute([$id]);
                    $old_sw = $snap_sw->fetch(PDO::FETCH_ASSOC) ?: [];

                    $stmt = $pdo->prepare("UPDATE switches SET switch_id=?, model=?, manufacturer=?, serial=?, ip_address=?, mac_address=?, building_location=?, floor=?, ports=?, port_details=?, ports_status=?, status=?, personnel=?, last_maintenance=?, next_maintenance=?, remarks=? WHERE id=?");
                    $stmt->execute([$sid, $model, $manu, $sn, $ip, $mac, $building_location, $floor, $ports, $p_det, $p_stat, $status, $personnel, $last_m, $next_m, $remarks, $id]);

                    $sw_labels = [
                        'switch_id' => 'Switch ID', 'model' => 'Model', 'manufacturer' => 'Manufacturer',
                        'serial' => 'Serial', 'ip_address' => 'IP', 'mac_address' => 'MAC',
                        'building_location' => 'Building', 'floor' => 'Floor', 'ports' => 'Ports',
                        'ports_status' => 'Port Status', 'status' => 'Status', 'personnel' => 'Personnel',
                        'last_maintenance' => 'Last Maint.', 'next_maintenance' => 'Next Maint.', 'remarks' => 'Remarks',
                    ];
                    $new_sw = [
                        'switch_id' => $sid, 'model' => $model, 'manufacturer' => $manu,
                        'serial' => $sn, 'ip_address' => $ip, 'mac_address' => $mac,
                        'building_location' => $building_location, 'floor' => $floor, 'ports' => $ports,
                        'ports_status' => $p_stat, 'status' => $status, 'personnel' => $personnel,
                        'last_maintenance' => $last_m, 'next_maintenance' => $next_m, 'remarks' => $remarks,
                    ];
                    $sw_changes = [];
                    foreach ($sw_labels as $f => $lbl) {
                        $o = trim((string)($old_sw[$f] ?? '')); $n = trim((string)($new_sw[$f] ?? ''));
                        if ($o !== $n) $sw_changes[] = "{$lbl}: \"{$o}\" → \"{$n}\"";
                    }
                    $upd_detail = empty($sw_changes)
                        ? "Updated Switch (no field changes) | ID: $id | Switch ID: $sid"
                        : "Updated Switch | Switch ID: $sid | " . implode(' | ', $sw_changes);
                    logAudit($pdo, 'update_switch', $upd_detail, 'switch', $id);
                    /* logChangelog($pdo, 'enhancement', 'Switch Inventory', "Updated Switch: $sid ($model)", "Location: $building_location $floor | Status: $status"); removed */
                    $success_msg = "Switch updated successfully.";
                } catch (Exception $e) {
                    $error_msg = hsnmSafeError($e, 'Error updating switch');
                }
            }
        }
    } elseif ($_POST['action'] === 'delete_switch') {
        $id = $_POST['id'] ?? 0;
        if ($id) {
            try {
                $snap = $pdo->prepare("SELECT * FROM switches WHERE id = ?");
                $snap->execute([$id]);
                $del_sw = $snap->fetch(PDO::FETCH_ASSOC);
                $del_detail = "Deleted Switch ID $id";
                if ($del_sw) {
                    $del_detail = "Deleted Switch | ID: $id | Switch ID: {$del_sw['switch_id']} | Model: {$del_sw['model']} | Manu: {$del_sw['manufacturer']} | Serial: {$del_sw['serial']} | IP: {$del_sw['ip_address']} | MAC: {$del_sw['mac_address']} | Location: {$del_sw['building_location']} {$del_sw['floor']} | Status: {$del_sw['status']}";
                    if ($del_sw['remarks'])
                        $del_detail .= " | Remarks: {$del_sw['remarks']}";
                }
                $stmt = $pdo->prepare("DELETE FROM switches WHERE id = ?");
                $stmt->execute([$id]);
                logAudit($pdo, 'delete_switch', $del_detail, 'switch', $id);
                /* if ($del_sw) logChangelog($pdo, 'bugfix', 'Switch Inventory', "Removed Switch: {$del_sw['switch_id']} ({$del_sw['model']})", ...); removed — data changes not tracked in changelog */
                $success_msg = "Switch deleted successfully.";
            } catch (Exception $e) {
                $error_msg = hsnmSafeError($e, 'Error deleting switch');
            }
        }
    }

    if ($isAjax) {
        header('Content-Type: application/json');
        $switchStats = [
            'total'       => (int) $pdo->query("SELECT COUNT(*) FROM switches")->fetchColumn(),
            'active'      => (int) $pdo->query("SELECT COUNT(*) FROM switches WHERE status = 'Active'")->fetchColumn(),
            'maintenance' => (int) $pdo->query("SELECT COUNT(*) FROM switches WHERE status = 'Maintenance'")->fetchColumn(),
            'offline'     => (int) $pdo->query("SELECT COUNT(*) FROM switches WHERE status = 'Inactive' OR status = 'Offline'")->fetchColumn(),
            'manus'       => (int) $pdo->query("SELECT COUNT(DISTINCT manufacturer) FROM switches WHERE manufacturer IS NOT NULL AND manufacturer != ''")->fetchColumn(),
        ];
        echo json_encode([
            'success' => empty($error_msg),
            'message' => $error_msg ?: ($success_msg ?: 'Action completed.'),
            'stats'   => $switchStats,
            'next_id' => function_exists('generateNextSwitchId') ? generateNextSwitchId($pdo) : null,
        ]);
        exit;
    }
}

// Stats
$total_switches = $pdo->query("SELECT COUNT(*) FROM switches")->fetchColumn();
$active_switches = $pdo->query("SELECT COUNT(*) FROM switches WHERE status = 'Active'")->fetchColumn();
$m_switches = $pdo->query("SELECT COUNT(*) FROM switches WHERE status = 'Maintenance'")->fetchColumn();
$offline_switches = $pdo->query("SELECT COUNT(*) FROM switches WHERE status = 'Inactive' OR status = 'Offline'")->fetchColumn();
$manu_count = $pdo->query("SELECT COUNT(DISTINCT manufacturer) FROM switches WHERE manufacturer IS NOT NULL AND manufacturer != ''")->fetchColumn();

// Filters
$search_term = $_GET['search'] ?? '';
$filter_manu = $_GET['manufacturer'] ?? 'All';
$filter_status = $_GET['status'] ?? 'All';
$filter_building = $_GET['building_location'] ?? 'All';
$sort_by = $_GET['sort'] ?? 'sid_asc';

$where_clauses = ["1=1"];
$params = [];

if ($search_term) {
    $where_clauses[] = "(switch_id ILIKE ? OR model ILIKE ? OR manufacturer ILIKE ? OR serial ILIKE ? OR ip_address::text ILIKE ? OR building_location ILIKE ? OR floor ILIKE ?)";
    $search_param = "%$search_term%";
    for ($i = 0; $i < 7; $i++) // Adjusted from 6 to 7 for building_location and floor
        $params[] = $search_param;
}

if ($filter_manu !== 'All' && !empty($filter_manu)) {
    $where_clauses[] = "manufacturer = ?";
    $params[] = $filter_manu;
}

if ($filter_status !== 'All' && !empty($filter_status)) {
    $where_clauses[] = "status = ?";
    $params[] = $filter_status;
}

if ($filter_building !== 'All' && !empty($filter_building)) {
    $where_clauses[] = "building_location = ?";
    $params[] = $filter_building;
}

$where_sql = implode(' AND ', $where_clauses);

// Dynamic Manufacturers List for filter
$manus = $pdo->query("SELECT DISTINCT manufacturer FROM switches WHERE manufacturer IS NOT NULL AND manufacturer != '' ORDER BY manufacturer ASC")->fetchAll(PDO::FETCH_COLUMN);

// Dynamic Buildings List for filter
$buildings = $pdo->query("SELECT DISTINCT building_location FROM switches WHERE building_location IS NOT NULL AND building_location != '' ORDER BY building_location ASC")->fetchAll(PDO::FETCH_COLUMN);

// Sorting
$order_by = "switch_id ASC";
switch ($sort_by) {
    case 'sid_asc':
        $order_by = "switch_id ASC";
        break;
    case 'sid_desc':
        $order_by = "switch_id DESC";
        break;
    case 'model_asc':
        $order_by = "model ASC";
        break;
    case 'ip_asc':
        $order_by = "split_part(COALESCE(NULLIF(ip_address,''),'0.0.0.0'), '.', 1)::int ASC, split_part(COALESCE(NULLIF(ip_address,''),'0.0.0.0'), '.', 2)::int ASC, split_part(COALESCE(NULLIF(ip_address,''),'0.0.0.0'), '.', 3)::int ASC, split_part(COALESCE(NULLIF(ip_address,''),'0.0.0.0'), '.', 4)::int ASC";
        break;
    case 'status_asc':
        $order_by = "status ASC";
        break;
    case 'id_desc':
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

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM switches WHERE $where_sql");
$count_stmt->execute($params);
$total_items = $count_stmt->fetchColumn();
$total_pages = ceil($total_items / $limit);

$sql = "SELECT t.*, last_edit.username AS last_edited_by, last_edit.created_at AS last_edited_at
    FROM switches t
    LEFT JOIN LATERAL (
        SELECT u.username, al.created_at
        FROM audit_logs al
        LEFT JOIN users u ON al.user_id = u.id
        WHERE al.resource_type = 'switch' AND al.resource_id::text = t.id::text
        ORDER BY al.created_at DESC
        LIMIT 1
    ) last_edit ON true
    WHERE $where_sql ORDER BY $order_by LIMIT $limit OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$switches = $stmt->fetchAll();

$page_title = "Switch Inventory";
require_once '../../includes/header.php';
require_once '../../includes/sidebar.php';

// Generate ID for the Add Panel
$next_switch_id = generateNextSwitchId($pdo);
$sw_buildings = ['Capiz', 'Frontline', 'Ortho', 'Trauma', 'Surgery', 'Wellness', 'OPD', 'OB-Pedia', 'Medicine', 'Bayanihan ISO', 'Dietary', 'HOPSS', 'ACIS', 'Isolation', 'Bio-Safety'];
$sw_floors = ['GF', '2F', '3F', '4F', '5F', '6F', '7F'];
$sw_port_details = [
    '5x1G Base-T', '8x1G Base-T', '16x1G Base-T', '24x1G Base-T', '24xGE, 2xSFP',
    '48x1G Base-T', '24x1G PoE+, 4x10G SFP+', '48x1G PoE+, 4x10G SFP+',
    '24x1G, 4xSFP+', '48x1G, 4xSFP+', '48x1G/10G SFP+', '24x10G SFP+',
    '48x10G SFP+', '24x10G, 8x40G QSFP+', '48x10G SFP+, 6x40G QSFP+',
    '32x40G QSFP+', '32x100G QSFP28'
];
$inputClass = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary transition-colors duration-state-change';
$monoInputClass = 'w-full px-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-mono text-mono-md tabular-nums text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary transition-colors duration-state-change';
?>

<main data-hsnm-workspace class="flex-1 min-w-0 p-gutter-lg overflow-y-auto custom-scrollbar flex flex-col gap-gutter-lg bg-light-background dark:bg-dark-background">
    <!-- Page Header -->
    <header class="flex flex-wrap items-center justify-between gap-gutter-md">
        <div class="flex flex-col gap-gutter-xs">
            <div class="flex items-center gap-gutter-sm flex-wrap">
                <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-sm text-light-primary dark:text-dark-primary">SWITCH INVENTORY</span>
                <h1 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">Switch Inventory</h1>
            </div>
            <p class="font-body text-body-md text-light-on-surface-variant dark:text-dark-on-surface-variant">
                Manage network switches, port configurations, and maintenance schedules.
            </p>
        </div>

        <div class="no-print flex flex-wrap items-center gap-gutter-sm">
            <button type="button" onclick="toggleInlinePanel('addSwitchPanel')" aria-expanded="false" aria-controls="addSwitchPanel"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container hover:opacity-90 transition-opacity cursor-pointer">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">add</span>
                <span class="font-label text-label-lg">Add Switch</span>
            </button>
            <button type="button" onclick="toggleInlinePanel('importSwitchPanel')" aria-expanded="false" aria-controls="importSwitchPanel"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest transition-colors cursor-pointer">
                <span class="material-symbols-outlined text-title-md text-amber-500" aria-hidden="true">upload_file</span>
                <span class="font-label text-label-md">Import CSV</span>
            </button>
            <a href="?export=csv"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest transition-colors">
                <span class="material-symbols-outlined text-title-md text-sky-500" aria-hidden="true">download</span>
                <span class="font-label text-label-md">Export CSV</span>
            </a>
            <button type="button" onclick="printData()"
                class="inline-flex items-center justify-center gap-gutter-xs px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest transition-colors cursor-pointer">
                <span class="material-symbols-outlined text-title-md" aria-hidden="true">print</span>
                <span class="font-label text-label-md">Print</span>
            </button>
        </div>
    </header>

    <?php if ($success_msg): ?>
        <div class="p-3 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary text-light-on-surface dark:text-dark-on-surface font-body text-body-md flex items-center justify-between">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">check_circle</span>
                <span><?= htmlspecialchars($success_msg) ?></span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface"><span class="material-symbols-outlined text-[18px]">close</span></button>
        </div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-md flex items-center justify-between">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md">error</span>
                <span><?= htmlspecialchars($error_msg) ?></span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="hover:opacity-75"><span class="material-symbols-outlined text-[18px]">close</span></button>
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
    <section data-hsnm-refresh="kpis" aria-label="Switch inventory summary" class="grid grid-cols-2 md:grid-cols-5 gap-gutter-md">
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Total Switches</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary" aria-hidden="true">developer_board</span>
            </div>
            <span data-kpi="total" class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($total_switches) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Active distribution pool</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Active</span>
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary" aria-hidden="true">check_circle</span>
            </div>
            <span data-kpi="active" class="font-headline text-headline-md tabular-nums text-light-primary dark:text-dark-primary"><?= number_format($active_switches) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Operational units</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Maintenance</span>
                <span class="material-symbols-outlined text-title-md text-amber-500" aria-hidden="true">build</span>
            </div>
            <span data-kpi="maintenance" class="font-headline text-headline-md tabular-nums text-amber-500"><?= number_format($m_switches) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Scheduled / servicing</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Offline / Inactive</span>
                <span class="material-symbols-outlined text-title-md text-light-outline dark:text-dark-outline" aria-hidden="true">power_off</span>
            </div>
            <span data-kpi="offline" class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($offline_switches) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Standby / retired</span>
        </div>
        <div class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-sm col-span-2 md:col-span-1">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Manufacturers</span>
                <span class="material-symbols-outlined text-title-md text-light-secondary dark:text-dark-secondary" aria-hidden="true">factory</span>
            </div>
            <span data-kpi="manus" class="font-headline text-headline-md tabular-nums text-light-secondary dark:text-dark-secondary"><?= number_format($manu_count) ?></span>
            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Unique vendor brands</span>
        </div>
    </section>

    <!-- Inline AJAX Panel 1: Add Switch -->
    <section id="addSwitchPanel" data-panel-group="switches" aria-labelledby="inline-add-switch-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">add_circle</span>
                <h2 id="inline-add-switch-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Add New Switch</h2>
            </div>
            <div class="flex items-center gap-gutter-sm">
                <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high font-label text-label-sm text-light-primary dark:text-dark-primary">AJAX Inline Form</span>
                <button type="button" data-close-panel="addSwitchPanel" class="text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer"><span class="material-symbols-outlined text-title-md">close</span></button>
            </div>
        </div>

        <form id="addSwitchForm" method="POST" data-ajax-form class="flex flex-col gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="add_switch">
            <div data-panel-error class="hidden p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-sm"></div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Switch ID</span>
                    <input type="text" id="add_switch_id" name="switch_id" value="<?= htmlspecialchars($next_switch_id) ?>" readonly class="<?= $monoInputClass ?> opacity-70 cursor-not-allowed">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Model</span>
                    <input type="text" name="model" required placeholder="e.g. Catalyst 2960X" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Manufacturer</span>
                    <input type="text" name="manufacturer" placeholder="e.g. Cisco, TP-Link" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Serial Number</span>
                    <input type="text" name="serial" placeholder="Serial Number" class="<?= $monoInputClass ?>">
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">IP Address</span>
                    <input type="text" name="ip_address" placeholder="192.168.1.10" class="<?= $monoInputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">MAC Address</span>
                    <input type="text" name="mac_address" placeholder="AA-BB-CC-DD-EE-FF" class="<?= $monoInputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Building Location</span>
                    <select name="building_location" required class="<?= $inputClass ?> cursor-pointer">
                        <option value="">Select Building Location</option>
                        <?php foreach ($sw_buildings as $b): ?>
                            <option value="<?= htmlspecialchars($b) ?>"><?= htmlspecialchars($b) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Floor</span>
                    <select name="floor" required class="<?= $inputClass ?> cursor-pointer">
                        <option value="">Select Floor</option>
                        <?php foreach ($sw_floors as $f): ?>
                            <option value="<?= htmlspecialchars($f) ?>"><?= htmlspecialchars($f) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Ports</span>
                    <input type="text" name="ports" placeholder="e.g. 24" class="<?= $monoInputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Port Details</span>
                    <select name="port_details" required class="<?= $inputClass ?> cursor-pointer">
                        <option value="">Select Port Details</option>
                        <?php foreach ($sw_port_details as $pd): ?>
                            <option value="<?= htmlspecialchars($pd) ?>"><?= htmlspecialchars($pd) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Ports Status</span>
                    <input type="text" name="ports_status" placeholder="Ports Status" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Status</span>
                    <select name="status" class="<?= $inputClass ?> cursor-pointer">
                        <option value="Active">Active</option>
                        <option value="Maintenance">Maintenance</option>
                        <option value="Inactive">Inactive</option>
                    </select>
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Personnel Name</span>
                    <input type="text" name="personnel" placeholder="Personnel Name" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Last Maintenance</span>
                    <input type="date" name="last_maintenance" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Next Maintenance Info</span>
                    <input type="text" name="next_maintenance" placeholder="Next Maintenance Info" class="<?= $inputClass ?>">
                </label>
            </div>

            <label class="flex flex-col gap-gutter-xs">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Remarks</span>
                <textarea name="remarks" rows="2" placeholder="Remarks" class="<?= $inputClass ?> resize-y"></textarea>
            </label>

            <footer class="flex items-center justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="addSwitchPanel" class="px-gutter-md py-2 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high font-label text-label-lg cursor-pointer">Cancel</button>
                <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container hover:opacity-90 font-label text-label-lg cursor-pointer">Save Switch</button>
            </footer>
        </form>
    </section>

    <!-- Inline AJAX Panel 2: Edit Switch -->
    <section id="editSwitchPanel" data-panel-group="switches" data-inline-edit-panel aria-labelledby="inline-edit-switch-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-primary dark:border-dark-primary p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary">edit_square</span>
                <h2 id="inline-edit-switch-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Edit Switch Details</h2>
            </div>
            <div class="flex items-center gap-gutter-sm">
                <span class="px-2 py-0.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high font-label text-label-sm text-light-primary dark:text-dark-primary">AJAX Inline Edit</span>
                <button type="button" data-close-panel="editSwitchPanel" class="text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer"><span class="material-symbols-outlined text-title-md">close</span></button>
            </div>
        </div>

        <form method="POST" data-ajax-form class="flex flex-col gap-gutter-md">
            <?= getCsrfInput() ?>
            <input type="hidden" name="action" value="edit_switch">
            <input type="hidden" name="id" id="edit_id">
            <div data-panel-error class="hidden p-3 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 border border-light-error dark:border-dark-error text-light-error dark:text-dark-error font-body text-body-sm"></div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Switch ID</span>
                    <input type="text" name="switch_id" id="edit_sid" readonly class="<?= $monoInputClass ?> opacity-70 cursor-not-allowed">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Model</span>
                    <input type="text" name="model" id="edit_model" required class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Manufacturer</span>
                    <input type="text" name="manufacturer" id="edit_manu" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Serial Number</span>
                    <input type="text" name="serial" id="edit_sn" class="<?= $monoInputClass ?>">
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">IP Address</span>
                    <input type="text" name="ip_address" id="edit_ip" class="<?= $monoInputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">MAC Address</span>
                    <input type="text" name="mac_address" id="edit_mac" class="<?= $monoInputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Building Location</span>
                    <select name="building_location" id="edit_loc" required class="<?= $inputClass ?> cursor-pointer">
                        <option value="">Select Building Location</option>
                        <?php foreach ($sw_buildings as $b): ?>
                            <option value="<?= htmlspecialchars($b) ?>"><?= htmlspecialchars($b) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Floor</span>
                    <select name="floor" id="edit_floor" required class="<?= $inputClass ?> cursor-pointer">
                        <option value="">Select Floor</option>
                        <?php foreach ($sw_floors as $f): ?>
                            <option value="<?= htmlspecialchars($f) ?>"><?= htmlspecialchars($f) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Ports</span>
                    <input type="text" name="ports" id="edit_ports" class="<?= $monoInputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Port Details</span>
                    <select name="port_details" id="edit_port_details" required class="<?= $inputClass ?> cursor-pointer">
                        <option value="">Select Port Details</option>
                        <?php foreach ($sw_port_details as $pd): ?>
                            <option value="<?= htmlspecialchars($pd) ?>"><?= htmlspecialchars($pd) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Port Status</span>
                    <input type="text" name="ports_status" id="edit_ports_status" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Status</span>
                    <select name="status" id="edit_status" class="<?= $inputClass ?> cursor-pointer">
                        <option value="Active">Active</option>
                        <option value="Maintenance">Maintenance</option>
                        <option value="Inactive">Inactive</option>
                    </select>
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter-md">
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Personnel</span>
                    <input type="text" name="personnel" id="edit_personnel" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Last Maintenance</span>
                    <input type="date" name="last_maintenance" id="edit_last_m" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Next Maint. Info</span>
                    <input type="text" name="next_maintenance" id="edit_next_m" class="<?= $inputClass ?>">
                </label>
            </div>

            <label class="flex flex-col gap-gutter-xs">
                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Remarks</span>
                <textarea name="remarks" id="edit_remarks" rows="2" class="<?= $inputClass ?> resize-y"></textarea>
            </label>

            <footer class="flex items-center justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="editSwitchPanel" class="px-gutter-md py-2 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high font-label text-label-lg cursor-pointer">Cancel</button>
                <button type="submit" class="px-gutter-lg py-2 rounded bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container hover:opacity-90 font-label text-label-lg cursor-pointer">Update Switch</button>
            </footer>
        </form>
    </section>

    <!-- Inline AJAX Panel 3: Import CSV -->
    <section id="importSwitchPanel" data-panel-group="switches" aria-labelledby="inline-import-switch-heading"
        class="hsnm-inline-panel hidden no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-amber-500/60 p-gutter-lg">
        <div class="flex items-center justify-between pb-gutter-md mb-gutter-md border-b border-light-outline-variant dark:border-dark-outline-variant">
            <div class="flex items-center gap-gutter-sm">
                <span class="material-symbols-outlined text-title-md text-amber-500">upload_file</span>
                <h2 id="inline-import-switch-heading" class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Import Switches from CSV</h2>
            </div>
            <button type="button" data-close-panel="importSwitchPanel" class="text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface cursor-pointer"><span class="material-symbols-outlined text-title-md">close</span></button>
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
                    <p>Columns: Switch ID, Model, Manufacturer, Serial, IP, MAC, Location, Ports, Status, Personnel, etc.</p>
                    <a href="?download_template=csv" class="inline-flex items-center gap-1 font-label text-label-sm text-light-primary dark:text-dark-primary hover:underline pt-1">
                        <span class="material-symbols-outlined text-[15px]">download</span> Download CSV Template
                    </a>
                </div>
            </div>

            <footer class="flex items-center justify-end gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <button type="button" data-close-panel="importSwitchPanel" class="px-gutter-md py-2 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high font-label text-label-lg cursor-pointer">Cancel</button>
                <button type="submit" class="inline-flex items-center gap-gutter-xs px-gutter-lg py-2 rounded bg-amber-600 text-white hover:bg-amber-700 font-label text-label-lg cursor-pointer">
                    <span class="material-symbols-outlined text-title-md">upload</span> Upload &amp; Import
                </button>
            </footer>
        </form>
    </section>

    <!-- Search & Filter Bar -->
    <section aria-label="Filter switches" class="no-print rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant p-gutter-sm">
        <form method="GET" data-hsnm-filter-form class="flex flex-wrap items-center gap-gutter-sm">
            <div class="relative flex-1 min-w-60 flex items-center">
                <span class="material-symbols-outlined absolute left-3 text-title-md text-light-outline dark:text-dark-outline pointer-events-none" aria-hidden="true">search</span>
                <input type="search" name="search" id="searchInput" value="<?= htmlspecialchars($search_term) ?>" placeholder="Search Switch ID, Model, IP, MAC, Location..."
                    class="w-full pl-10 pr-3.5 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary">
            </div>

            <?php if (!empty($manus)): ?>
                <select name="manufacturer" aria-label="Filter by brand"
                    class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer max-w-[170px]">
                    <option value="All" <?= $filter_manu === 'All' ? 'selected' : '' ?>>All Brands</option>
                    <?php foreach ($manus as $m): ?>
                        <option value="<?= htmlspecialchars($m) ?>" <?= $filter_manu === $m ? 'selected' : '' ?>><?= htmlspecialchars($m) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <?php if (!empty($buildings)): ?>
                <select name="building_location" aria-label="Filter by location"
                    class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer max-w-[170px]">
                    <option value="All" <?= $filter_building === 'All' ? 'selected' : '' ?>>All Locations</option>
                    <?php foreach ($buildings as $b): ?>
                        <option value="<?= htmlspecialchars($b) ?>" <?= $filter_building === $b ? 'selected' : '' ?>><?= htmlspecialchars($b) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <select name="status" aria-label="Filter by status"
                class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="All" <?= $filter_status === 'All' ? 'selected' : '' ?>>All Status</option>
                <option value="Active" <?= $filter_status === 'Active' ? 'selected' : '' ?>>Active</option>
                <option value="Maintenance" <?= $filter_status === 'Maintenance' ? 'selected' : '' ?>>Maintenance</option>
                <option value="Inactive" <?= $filter_status === 'Inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>

            <select name="sort" aria-label="Sort order"
                class="px-3 py-2 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface cursor-pointer">
                <option value="id_desc" <?= $sort_by === 'id_desc' ? 'selected' : '' ?>>Newest First</option>
                <option value="sid_asc" <?= $sort_by === 'sid_asc' ? 'selected' : '' ?>>Switch ID (Asc)</option>
                <option value="sid_desc" <?= $sort_by === 'sid_desc' ? 'selected' : '' ?>>Switch ID (Desc)</option>
                <option value="model_asc" <?= $sort_by === 'model_asc' ? 'selected' : '' ?>>Model (A-Z)</option>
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
                class="px-gutter-md py-2 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-label text-label-md text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-highest dark:hover:bg-dark-surface-container-highest cursor-pointer">Filter</button>
            <?php if ($search_term !== '' || $filter_manu !== 'All' || $filter_building !== 'All' || $filter_status !== 'All'): ?>
                <a href="index.php" class="px-3 py-2 rounded bg-light-error-container/30 dark:bg-dark-error-container/30 text-light-error dark:text-dark-error font-label text-label-md hover:opacity-80">Clear</a>
            <?php endif; ?>
        </form>
    </section>

    <!-- Data Table -->
    <section data-hsnm-refresh="table" aria-label="Switch inventory table"
        class="rounded-md bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant overflow-hidden flex flex-col">
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container dark:bg-dark-surface-container">
                        <th class="no-print py-3 px-3 w-10 text-center">
                            <input type="checkbox" onclick="toggleAll(this)" aria-label="Select all switches"
                                class="rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary">
                        </th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Switch ID</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Model</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Manufacturer</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Serial</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">IP Address</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">MAC Address</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Location</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Floor</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Ports</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Port Details</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Port Status</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Status</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Personnel</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Last Maint.</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Next Maint.</th>
                        <th class="py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Remarks</th>
                        <th class="no-print py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase whitespace-nowrap">Last Edited By</th>
                        <th class="no-print py-3 px-3 font-label text-label-sm text-light-outline dark:text-dark-outline uppercase text-right whitespace-nowrap">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-light-outline-variant dark:divide-dark-outline-variant font-body text-body-sm">
                    <?php if (empty($switches)): ?>
                        <tr>
                            <td colspan="19" class="px-6 py-12 text-center text-light-outline dark:text-dark-outline">No switches found matching your criteria.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($switches as $item): ?>
                            <?php $item_json = htmlspecialchars(json_encode($item), ENT_QUOTES, 'UTF-8'); ?>
                            <tr class="hover:bg-light-surface-container dark:hover:bg-dark-surface-container transition-colors" data-item='<?= $item_json ?>'>
                                <td class="no-print py-2.5 px-3 text-center">
                                    <input type="checkbox" class="item-checkbox rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary" value="<?= $item['id'] ?>">
                                </td>
                                <td class="py-2.5 px-3 font-mono font-medium text-light-primary dark:text-dark-primary whitespace-nowrap cursor-pointer hover:underline"
                                    onclick="openEditModal(<?= $item_json ?>)">
                                    <?= htmlspecialchars($item['switch_id']) ?>
                                </td>
                                <td class="py-2.5 px-3 text-light-on-surface dark:text-dark-on-surface whitespace-nowrap"><?= htmlspecialchars($item['model']) ?></td>
                                <td class="py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap"><?= htmlspecialchars($item['manufacturer']) ?></td>
                                <td class="py-2.5 px-3 font-mono text-light-outline dark:text-dark-outline whitespace-nowrap"><?= htmlspecialchars($item['serial'] ?: 'N/A') ?></td>
                                <td class="py-2.5 px-3 font-mono tabular-nums text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap"><?= htmlspecialchars($item['ip_address']) ?></td>
                                <td class="py-2.5 px-3 font-mono tabular-nums text-light-outline dark:text-dark-outline whitespace-nowrap"><?= htmlspecialchars($item['mac_address']) ?></td>
                                <td class="py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap"><?= htmlspecialchars($item['building_location']) ?></td>
                                <td class="py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap"><?= htmlspecialchars($item['floor'] ?: '-') ?></td>
                                <td class="py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap text-center tabular-nums"><?= htmlspecialchars($item['ports']) ?></td>
                                <td class="py-2.5 px-3 text-light-outline dark:text-dark-outline truncate max-w-[100px] whitespace-nowrap" title="<?= htmlspecialchars($item['port_details'] ?: '-') ?>"><?= htmlspecialchars($item['port_details'] ?: '-') ?></td>
                                <td class="py-2.5 px-3 text-light-outline dark:text-dark-outline truncate max-w-[100px] whitespace-nowrap" title="<?= htmlspecialchars($item['ports_status'] ?: '-') ?>"><?= htmlspecialchars($item['ports_status'] ?: '-') ?></td>
                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <span class="w-1.5 h-1.5 rounded-full <?= getStatusDotClass($item['status']) ?>"></span>
                                        <span class="font-label <?= getStatusColor($item['status']) ?>"><?= htmlspecialchars($item['status']) ?></span>
                                    </div>
                                </td>
                                <td class="py-2.5 px-3 text-light-on-surface-variant dark:text-dark-on-surface-variant whitespace-nowrap"><?= htmlspecialchars($item['personnel'] ?: '-') ?></td>
                                <td class="py-2.5 px-3 text-light-outline dark:text-dark-outline whitespace-nowrap"><?= htmlspecialchars($item['last_maintenance'] ?: 'N/A') ?></td>
                                <td class="py-2.5 px-3 text-light-outline dark:text-dark-outline whitespace-nowrap"><?= htmlspecialchars($item['next_maintenance'] ?: 'N/A') ?></td>
                                <td class="py-2.5 px-3 text-light-outline dark:text-dark-outline truncate max-w-[120px] whitespace-nowrap" title="<?= htmlspecialchars($item['remarks'] ?? '') ?>"><?= htmlspecialchars($item['remarks'] ?: '-') ?></td>
                                <td class="no-print py-2.5 px-3 text-light-outline dark:text-dark-outline whitespace-nowrap">
                                    <?php if (!empty($item['last_edited_by'])): ?>
                                        <span><?= htmlspecialchars($item['last_edited_by']) ?> &middot; <?= date('M d', strtotime($item['last_edited_at'])) ?></span>
                                    <?php else: ?>
                                        <span>&mdash;</span>
                                    <?php endif; ?>
                                </td>
                                <td class="no-print py-2.5 px-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1 text-light-outline dark:text-dark-outline">
                                        <button type="button" onclick="openEditModal(<?= $item_json ?>)" title="Edit Switch"
                                            class="p-1 rounded hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high hover:text-light-primary dark:hover:text-dark-primary transition-colors cursor-pointer">
                                            <span class="material-symbols-outlined text-title-sm">edit</span>
                                        </button>
                                        <form method="POST" data-ajax-form data-ajax-confirm="Delete switch?" data-reset-on-success="false" data-close-on-success="false" class="inline">
                                            <?= getCsrfInput() ?>
                                            <input type="hidden" name="action" value="delete_switch">
                                            <input type="hidden" name="id" value="<?= $item['id'] ?>">
                                            <button type="submit" title="Delete Switch"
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
                        <a href="?page=1&search=<?= urlencode($search_term) ?>&manufacturer=<?= urlencode($filter_manu) ?>&building_location=<?= urlencode($filter_building) ?>&status=<?= urlencode($filter_status) ?>&sort=<?= urlencode($sort_by) ?>&limit=<?= $limit ?>"
                            class="px-2 py-1 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high <?= $page <= 1 ? 'pointer-events-none opacity-40' : '' ?>" title="First Page">
                            <span class="material-symbols-outlined text-title-sm">first_page</span>
                        </a>
                        <a href="?page=<?= max(1, $page - 1) ?>&search=<?= urlencode($search_term) ?>&manufacturer=<?= urlencode($filter_manu) ?>&building_location=<?= urlencode($filter_building) ?>&status=<?= urlencode($filter_status) ?>&sort=<?= urlencode($sort_by) ?>&limit=<?= $limit ?>"
                            class="px-2 py-1 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high <?= $page <= 1 ? 'pointer-events-none opacity-40' : '' ?>">
                            <span class="material-symbols-outlined text-title-sm">chevron_left</span>
                        </a>
                        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                            <a href="?page=<?= $i ?>&search=<?= urlencode($search_term) ?>&manufacturer=<?= urlencode($filter_manu) ?>&building_location=<?= urlencode($filter_building) ?>&status=<?= urlencode($filter_status) ?>&sort=<?= urlencode($sort_by) ?>&limit=<?= $limit ?>"
                                class="px-2.5 py-1 rounded font-label text-label-sm tabular-nums transition-colors <?= $i === $page ? 'bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high' ?>">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>
                        <a href="?page=<?= min($total_pages, $page + 1) ?>&search=<?= urlencode($search_term) ?>&manufacturer=<?= urlencode($filter_manu) ?>&building_location=<?= urlencode($filter_building) ?>&status=<?= urlencode($filter_status) ?>&sort=<?= urlencode($sort_by) ?>&limit=<?= $limit ?>"
                            class="px-2 py-1 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high <?= $page >= $total_pages ? 'pointer-events-none opacity-40' : '' ?>">
                            <span class="material-symbols-outlined text-title-sm">chevron_right</span>
                        </a>
                        <a href="?page=<?= $total_pages ?>&search=<?= urlencode($search_term) ?>&manufacturer=<?= urlencode($filter_manu) ?>&building_location=<?= urlencode($filter_building) ?>&status=<?= urlencode($filter_status) ?>&sort=<?= urlencode($sort_by) ?>&limit=<?= $limit ?>"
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
    function openEditModal(item) {
        document.getElementById('edit_id').value = item.id;
        document.getElementById('edit_sid').value = item.switch_id || '';
        document.getElementById('edit_model').value = item.model || '';
        document.getElementById('edit_manu').value = item.manufacturer || '';
        document.getElementById('edit_sn').value = item.serial || 'N/A';
        document.getElementById('edit_ip').value = item.ip_address || '';
        document.getElementById('edit_mac').value = item.mac_address || '';
        document.getElementById('edit_loc').value = item.building_location || '';
        document.getElementById('edit_floor').value = item.floor || '';
        document.getElementById('edit_ports').value = item.ports || '';
        document.getElementById('edit_port_details').value = item.port_details || '';
        document.getElementById('edit_ports_status').value = item.ports_status || '';
        document.getElementById('edit_status').value = item.status || 'Active';
        document.getElementById('edit_personnel').value = item.personnel || '';
        document.getElementById('edit_last_m').value = item.last_maintenance || '';
        document.getElementById('edit_next_m').value = item.next_maintenance || '';
        document.getElementById('edit_remarks').value = item.remarks || '';
        toggleInlinePanel('editSwitchPanel', true, { open: true });
    }

    document.getElementById('addSwitchForm')?.addEventListener('hsnm:ajax-saved', function (e) {
        if (e.detail && e.detail.next_id) {
            var sid = document.getElementById('add_switch_id');
            if (sid) sid.value = e.detail.next_id;
        }
    });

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
                tr.classList.toggle('print-row-selected', !!(cb && cb.checked));
            });
        } else {
            document.body.classList.remove('print-filtered');
            rows.forEach(tr => tr.classList.remove('print-row-selected'));
        }
        setTimeout(() => window.print(), 300);
    }
</script>

<style>
    @media print {
        .no-print, aside, .sidebar, #mobile-topbar, #bulk-edit-bar { display: none !important; }
        body.print-filtered tbody tr:not(.print-row-selected) { display: none !important; }
        .overflow-x-auto, .overflow-hidden, .custom-scrollbar { overflow: visible !important; height: auto !important; border-radius: 0 !important; box-shadow: none !important; }
        td:first-child, th:first-child, td:last-child, th:last-child { display: none !important; }
        body { background: white !important; color: black !important; }
        table { width: 100% !important; border-collapse: collapse !important; }
        th, td { border: 1px solid #ddd !important; padding: 6px !important; color: black !important; background: white !important; }
        th { background-color: #f2f2f2 !important; font-weight: bold !important; }
    }
</style>

<?php require_once '../../includes/footer.php'; ?>
