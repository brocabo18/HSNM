<?php
require_once '../../config.php';
requireModuleAccess('reconciliation');

$success_msg = '';
$error_msg = '';

$view = $_GET['view'] ?? 'mismatch'; // 'mismatch' or 'conflict'
$tab_class = "px-3.5 py-2 text-label-md rounded transition-colors border";
$active_tab = "bg-light-primary-container text-light-on-primary-container border-light-primary-container font-semibold";
$inactive_tab = "bg-light-surface-container-low dark:bg-dark-surface-container-low text-light-on-surface-variant dark:text-dark-on-surface-variant border-light-outline-variant dark:border-dark-outline-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high";

// Search Parameter
$search = trim($_GET['search'] ?? '');
if (strpos($search, ':') !== false) {
    $search = str_replace(':', '-', $search);
}
$is_ajax = isset($_GET['ajax']);
$isAjaxPost = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest' || !empty($_POST['ajax']);

// --- ACTION HANDLERS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error_msg = "Security validation failed. Please refresh and try again.";
    } else {
    
    // --- ACTIONS FOR DATA MISMATCH VIEW ---
    if ($view === 'mismatch') {
        $control_number = trim($_POST['control_number'] ?? '');
        if ($control_number) {
            if ($_POST['action'] === 'retain_ip') {
                // "Use IP Data": Update Computer Inventory (and Asset) with the IP & MAC from IP Inventory
                try {
                    $stmt = $pdo->prepare("SELECT id, ip_address, mac_address FROM ips WHERE control_number = ? ORDER BY id ASC LIMIT 1");
                    $stmt->execute([$control_number]);
                    $ip_data = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($ip_data && !empty($ip_data['ip_address'])) {
                        $target_ip = trim($ip_data['ip_address']);
                        $target_mac = trim($ip_data['mac_address'] ?? '');

                        // 1. Update Computer Inventory
                        $update_comp = $pdo->prepare("UPDATE computers SET ip_address = ?, mac_address = CASE WHEN ? != '' THEN ? ELSE mac_address END WHERE control_number = ?");
                        $update_comp->execute([$target_ip, $target_mac, $target_mac, $control_number]);

                        // 2. Fetch computer id & details to sync asset & IP metadata
                        $comp_stmt = $pdo->prepare("SELECT id, end_user, department FROM computers WHERE control_number = ? LIMIT 1");
                        $comp_stmt->execute([$control_number]);
                        $comp_row = $comp_stmt->fetch(PDO::FETCH_ASSOC);
                        if ($comp_row) {
                            syncComputerToAsset($pdo, $comp_row['id']);

                            // 3. Ensure the IP row in ips has status='active', device_type='Workstation', and matching details
                            $update_ip = $pdo->prepare("
                                UPDATE ips 
                                SET status = 'active',
                                    device_type = 'Workstation',
                                    om_name = COALESCE(NULLIF(om_name, ''), ?),
                                    department = COALESCE(NULLIF(department, ''), ?),
                                    last_seen = NOW()
                                WHERE id = ?
                            ");
                            $update_ip->execute([$comp_row['end_user'], $comp_row['department'], $ip_data['id']]);
                        }

                        // 4. If any other IP row was also holding this control_number, release it
                        $rel_stmt = $pdo->prepare("
                            UPDATE ips 
                            SET status = 'available',
                                device_type = 'Other',
                                mac_address = NULL,
                                hostname = NULL,
                                control_number = NULL,
                                location = NULL,
                                om_name = NULL,
                                department = NULL,
                                description = NULL,
                                remarks = NULL,
                                last_seen = NOW()
                            WHERE control_number = ? AND id != ?
                        ");
                        $rel_stmt->execute([$control_number, $ip_data['id']]);

                        logAudit($pdo, 'reconcile_update', "Synced Computer Inventory to match IP Inventory ($target_ip) for $control_number", 'reconciliation', null);
                        $success_msg = "Computer Inventory updated successfully with IP Data ($target_ip) for $control_number.";
                    } else {
                        $error_msg = "Source IP address missing in IP Inventory for $control_number.";
                    }
                } catch (Exception $e) {
                    $error_msg = hsnmSafeError($e, 'Error updating Computer Inventory');
                }
            } elseif ($_POST['action'] === 'retain_computer') {
                // "Use Comp Data": Copy Computer Data onto the EXISTING IP address in IP Inventory
                try {
                    $stmt = $pdo->prepare("SELECT id, ip_address, mac_address, end_user, department FROM computers WHERE control_number = ? LIMIT 1");
                    $stmt->execute([$control_number]);
                    $comp_data = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($comp_data) {
                        $target_ip = trim($comp_data['ip_address'] ?? '');
                        $target_mac = strtoupper(str_replace(':', '-', trim($comp_data['mac_address'] ?? '')));
                        $target_user = trim($comp_data['end_user'] ?? '');
                        $target_dept = trim($comp_data['department'] ?? '');

                        // If target IP is a valid IP address:
                        if (!empty($target_ip) && filter_var($target_ip, FILTER_VALIDATE_IP)) {
                            // Find the existing row in `ips` for this IP address (DO NOT change ip_address or create new lines!)
                            $find_ip = $pdo->prepare("SELECT id FROM ips WHERE ip_address = ? LIMIT 1");
                            $find_ip->execute([$target_ip]);
                            $target_ip_row = $find_ip->fetch(PDO::FETCH_ASSOC);

                            if ($target_ip_row) {
                                $target_ip_id = $target_ip_row['id'];

                                // 1. Copy data ONTO THE EXISTING IP ADDRESS row
                                $update_ip = $pdo->prepare("
                                    UPDATE ips 
                                    SET control_number = :ctrl,
                                        mac_address = CASE WHEN :mac != '' THEN :mac ELSE mac_address END,
                                        om_name = :om,
                                        department = :dept,
                                        status = 'active',
                                        device_type = 'Workstation',
                                        last_seen = NOW()
                                    WHERE id = :id
                                ");
                                $update_ip->execute([
                                    ':ctrl' => $control_number,
                                    ':mac'  => $target_mac,
                                    ':om'   => $target_user,
                                    ':dept' => $target_dept,
                                    ':id'   => $target_ip_id,
                                ]);

                                // 2. Release any previous IP row(s) assigned to this control_number
                                $rel_stmt = $pdo->prepare("
                                    UPDATE ips 
                                    SET status = 'available',
                                        device_type = 'Other',
                                        mac_address = NULL,
                                        hostname = NULL,
                                        control_number = NULL,
                                        location = NULL,
                                        om_name = NULL,
                                        department = NULL,
                                        description = NULL,
                                        remarks = NULL,
                                        last_seen = NOW()
                                    WHERE control_number = ? AND id != ?
                                ");
                                $rel_stmt->execute([$control_number, $target_ip_id]);

                                logAudit($pdo, 'reconcile_update', "Synced IP Inventory ($target_ip) to match Computer Inventory for $control_number", 'reconciliation', null);
                                $success_msg = "IP Inventory ($target_ip) updated successfully for $control_number.";
                            } else {
                                $error_msg = "IP address $target_ip does not exist in the 2,032 IP inventory pool. No rows were added.";
                            }
                        } else {
                            // Computer has DHCP, empty, or unassigned IP -> release any IP row held by this control number
                            $rel_stmt = $pdo->prepare("
                                UPDATE ips 
                                SET status = 'available',
                                    device_type = 'Other',
                                    mac_address = NULL,
                                    hostname = NULL,
                                    control_number = NULL,
                                    location = NULL,
                                    om_name = NULL,
                                    department = NULL,
                                    description = NULL,
                                    remarks = NULL,
                                    last_seen = NOW()
                                WHERE control_number = ?
                            ");
                            $rel_stmt->execute([$control_number]);

                            logAudit($pdo, 'reconcile_update', "Released IP Inventory records for $control_number (computer IP is DHCP/unassigned)", 'reconciliation', null);
                            $success_msg = "IP record released to Available for $control_number (Computer IP: " . ($target_ip ?: 'None') . ").";
                        }
                    } else {
                        $error_msg = "Source data missing in Computer Inventory for $control_number.";
                    }
                } catch (Exception $e) {
                    $error_msg = hsnmSafeError($e, 'Error updating IP Inventory');
                }
            }
        }
    } 
    
    // --- ACTIONS FOR IDENTITY CONFLICT VIEW ---
    elseif ($view === 'conflict') {
        if ($_POST['action'] === 'set_ip_owner') {
             // "Set IP Owner" -> Assign this existing IP to the Computer's Control Number
             $target_ip_id = (int)($_POST['ip_id'] ?? 0);
             $new_control_number = trim($_POST['new_control_number'] ?? '');
             
             if ($target_ip_id && $new_control_number) {
                 try {
                     // 1. Fetch IP record
                     $ip_stmt = $pdo->prepare("SELECT id, ip_address FROM ips WHERE id = ?");
                     $ip_stmt->execute([$target_ip_id]);
                     $ip_row = $ip_stmt->fetch(PDO::FETCH_ASSOC);

                     // 2. Fetch Computer record
                     $comp_stmt = $pdo->prepare("SELECT id, end_user, department, mac_address FROM computers WHERE control_number = ? LIMIT 1");
                     $comp_stmt->execute([$new_control_number]);
                     $comp_row = $comp_stmt->fetch(PDO::FETCH_ASSOC);

                     if ($ip_row && $comp_row) {
                         $clean_mac = strtoupper(str_replace(':', '-', trim($comp_row['mac_address'] ?? '')));

                         // 3. Update the existing IP record
                         $update = $pdo->prepare("
                             UPDATE ips 
                             SET control_number = :ctrl,
                                 om_name = :om,
                                 department = :dept,
                                 mac_address = CASE WHEN :mac != '' THEN :mac ELSE mac_address END,
                                 status = 'active',
                                 device_type = 'Workstation',
                                 last_seen = NOW() 
                             WHERE id = :id
                         ");
                         $update->execute([
                             ':ctrl' => $new_control_number,
                             ':om'   => $comp_row['end_user'],
                             ':dept' => $comp_row['department'],
                             ':mac'  => $clean_mac,
                             ':id'   => $target_ip_id,
                         ]);

                         // 4. Release any other IP row previously held by this control number
                         $rel_stmt = $pdo->prepare("
                             UPDATE ips 
                             SET status = 'available',
                                 device_type = 'Other',
                                 mac_address = NULL,
                                 hostname = NULL,
                                 control_number = NULL,
                                 location = NULL,
                                 om_name = NULL,
                                 department = NULL,
                                 description = NULL,
                                 remarks = NULL,
                                 last_seen = NOW() 
                             WHERE control_number = ? AND id != ?
                         ");
                         $rel_stmt->execute([$new_control_number, $target_ip_id]);

                         // 5. Update Computer Inventory to point to this IP
                         $comp_up = $pdo->prepare("UPDATE computers SET ip_address = ? WHERE control_number = ?");
                         $comp_up->execute([$ip_row['ip_address'], $new_control_number]);
                         syncComputerToAsset($pdo, $comp_row['id']);

                         logAudit($pdo, 'reconcile_identity_conflict', "Assigned IP {$ip_row['ip_address']} (ID: $target_ip_id) to $new_control_number and set status to Active", 'reconciliation', null);
                         $success_msg = "IP {$ip_row['ip_address']} ownership transferred to $new_control_number and status set to Active.";
                     } else {
                         $error_msg = "Record not found in IP or Computer Inventory.";
                     }
                 } catch (Exception $e) {
                     $error_msg = hsnmSafeError($e, 'Error updating IP ownership');
                 }
             }
        } elseif ($_POST['action'] === 'update_comp_cn') {
            // "Update Computer CN" -> Update Computer Inventory's Control # to match IP's
            $target_comp_id = (int)($_POST['comp_id'] ?? 0);
            $new_control_number = trim($_POST['new_control_number'] ?? '');
            $ip_id = (int)($_POST['ip_id'] ?? 0);
            
            if ($target_comp_id && $new_control_number) {
                try {
                    // Update computer control number
                    $update = $pdo->prepare("UPDATE computers SET control_number = ? WHERE id = ?");
                    $update->execute([$new_control_number, $target_comp_id]);
                    syncComputerToAsset($pdo, $target_comp_id);
                    
                    // Also update IP status to active if IP ID is provided
                    if ($ip_id) {
                        $update_ip = $pdo->prepare("UPDATE ips SET status = 'active', device_type = 'Workstation', last_seen = NOW() WHERE id = ?");
                        $update_ip->execute([$ip_id]);
                    }
                    
                    logAudit($pdo, 'reconcile_identity_conflict', "Updated Computer ID $target_comp_id Control # to $new_control_number and set IP status to Active", 'reconciliation', null);
                    $success_msg = "Computer Control Number updated to $new_control_number and IP status set to Active.";
                } catch (Exception $e) {
                    $error_msg = hsnmSafeError($e, 'Error updating Computer Control Number');
                }
            }
        } elseif ($_POST['action'] === 'transfer_comp_to_ip') {
            // "Transfer Computer Data to IP" -> Full Update of existing IP record
            $comp_id = (int)($_POST['comp_id'] ?? 0);
            $ip_id = (int)($_POST['ip_id'] ?? 0);

            if ($comp_id && $ip_id) {
                try {
                    // Fetch source computer data
                    $stmt_src = $pdo->prepare("SELECT id, control_number, end_user, department, mac_address FROM computers WHERE id = ?");
                    $stmt_src->execute([$comp_id]);
                    $comp_data = $stmt_src->fetch(PDO::FETCH_ASSOC);

                    // Fetch IP row
                    $stmt_ip = $pdo->prepare("SELECT id, ip_address FROM ips WHERE id = ?");
                    $stmt_ip->execute([$ip_id]);
                    $ip_data = $stmt_ip->fetch(PDO::FETCH_ASSOC);

                    if ($comp_data && $ip_data) {
                        $clean_mac = strtoupper(str_replace(':', '-', trim($comp_data['mac_address'] ?? '')));

                        // 1. Update the existing IP row
                        $update = $pdo->prepare("
                            UPDATE ips 
                            SET 
                                control_number = :ctrl, 
                                om_name = :om, 
                                department = :dept, 
                                mac_address = CASE WHEN :mac != '' THEN :mac ELSE mac_address END, 
                                status = 'active', 
                                device_type = 'Workstation',
                                last_seen = NOW() 
                            WHERE id = :id
                        ");
                        $update->execute([
                            ':ctrl' => $comp_data['control_number'],
                            ':om'   => $comp_data['end_user'],
                            ':dept' => $comp_data['department'],
                            ':mac'  => $clean_mac,
                            ':id'   => $ip_id
                        ]);

                        // 2. Release any other IP row holding this control number
                        $rel_stmt = $pdo->prepare("
                            UPDATE ips 
                            SET status = 'available',
                                device_type = 'Other',
                                mac_address = NULL,
                                hostname = NULL,
                                control_number = NULL,
                                location = NULL,
                                om_name = NULL,
                                department = NULL,
                                description = NULL,
                                remarks = NULL,
                                last_seen = NOW() 
                            WHERE control_number = ? AND id != ?
                        ");
                        $rel_stmt->execute([$comp_data['control_number'], $ip_id]);

                        // 3. Update computer's IP address to this IP
                        $comp_up = $pdo->prepare("UPDATE computers SET ip_address = ? WHERE id = ?");
                        $comp_up->execute([$ip_data['ip_address'], $comp_id]);
                        syncComputerToAsset($pdo, $comp_id);

                        logAudit($pdo, 'reconcile_transfer', "Transferred Computer Data ({$comp_data['control_number']}) to IP {$ip_data['ip_address']} (ID: $ip_id)", 'reconciliation', null);
                        $success_msg = "Successfully transferred Computer data ({$comp_data['control_number']}) to IP {$ip_data['ip_address']}.";
                    } else {
                        $error_msg = "Computer or IP record not found.";
                    }
                } catch (Exception $e) {
                    $error_msg = hsnmSafeError($e, 'Error transferring data');
                }
            }
        }
    }
    } // end CSRF check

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

// --- DATA FETCHING ---
// Pagination Defaults
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 25;
if ($limit < 1) $limit = 25;
$offset = ($page - 1) * $limit;

// Search Params
$params = [];
$search_condition = "";

if ($search) {
    if ($view === 'mismatch') {
        // Search in Mismatches: Control #, User, IPs, MACs
        $search_condition = "AND (
            c.control_number ILIKE ? OR 
            c.end_user ILIKE ? OR 
            i.ip_address ILIKE ? OR 
            c.ip_address ILIKE ? OR
            i.mac_address ILIKE ? OR
            c.mac_address ILIKE ?
        )";
        $term = "%$search%";
        $params = array_fill(0, 6, $term); // 6 placeholders
    } elseif ($view === 'conflict') {
        // Search in Conflicts: IP CN, Comp CN, User, IPs, MACs
        $search_condition = "AND (
            i.control_number ILIKE ? OR 
            c.control_number ILIKE ? OR 
            c.end_user ILIKE ? OR 
            i.ip_address ILIKE ? OR 
            c.ip_address ILIKE ? OR
            i.mac_address ILIKE ? OR
            c.mac_address ILIKE ?
        )";
        $term = "%$search%";
        $params = array_fill(0, 7, $term); // 7 placeholders
    }
}

if ($view === 'mismatch') {
    // 1. Data Mismatches (Same CN, Diff Data)
    // Normalize MAC separators (colon vs dash) so format differences are not flagged as real mismatches.
    // Also exclude empty/null control numbers to prevent a cartesian join against all unassigned IPS rows.
    // IMPORTANT: Only flag as mismatch when BOTH sides have a real non-empty value that differs.
    // Records where one side has no IP/MAC recorded are NOT mismatches — they are simply unlinked.
    $where_condition = "
        c.control_number != '' AND c.control_number IS NOT NULL
        AND (
            (
                c.ip_address IS NOT NULL AND TRIM(c.ip_address) != ''
                AND i.ip_address IS NOT NULL AND TRIM(i.ip_address) != ''
                AND TRIM(c.ip_address) != TRIM(i.ip_address)
                AND c.ip_address NOT ILIKE '%DHCP%' AND i.ip_address NOT ILIKE '%DHCP%'
            )
            OR (
                c.mac_address IS NOT NULL AND TRIM(c.mac_address) != ''
                AND i.mac_address IS NOT NULL AND TRIM(i.mac_address) != ''
                AND REPLACE(TRIM(UPPER(c.mac_address)), ':', '-') !=
                    REPLACE(TRIM(UPPER(i.mac_address)), ':', '-')
            )
        )";
    
    $base_sql = "FROM computers c INNER JOIN ips i ON c.control_number = i.control_number WHERE $where_condition $search_condition";
    
    $count_sql = "SELECT COUNT(*) $base_sql";
    
    $sql = "
    SELECT 
        c.id as comp_id, i.id as ip_id,
        c.control_number, c.end_user, c.department,
        i.ip_address as ip_inv_ip, i.mac_address as ip_inv_mac,
        c.ip_address as comp_inv_ip, c.mac_address as comp_inv_mac
    $base_sql
    ORDER BY c.control_number ASC
    LIMIT $limit OFFSET $offset";

} elseif ($view === 'conflict') {
    // 2. Identity Conflicts (Diff CN, Same Data)
    // Detect conflicts when either IP or MAC address is in use by different control numbers.
    // Both control numbers must be non-empty to avoid matching unassigned/blank rows.
    $where_condition = "
        i.control_number != c.control_number
        AND c.control_number != '' AND c.control_number IS NOT NULL
        AND i.control_number != '' AND i.control_number IS NOT NULL
        AND (
            (i.ip_address = c.ip_address AND i.ip_address != '' AND i.ip_address IS NOT NULL
             AND c.ip_address NOT ILIKE '%DHCP%' AND i.ip_address NOT ILIKE '%DHCP%')
            OR
            (i.mac_address = c.mac_address AND i.mac_address != '' AND i.mac_address IS NOT NULL)
        )
    ";
    
    $base_sql = "FROM computers c INNER JOIN ips i ON (i.ip_address = c.ip_address OR i.mac_address = c.mac_address) WHERE $where_condition $search_condition";
    
    $count_sql = "SELECT COUNT(*) $base_sql";
    
    $sql = "
    SELECT 
        i.id as ip_id, c.id as comp_id,
        i.control_number as ip_cn,
        c.control_number as comp_cn,
        c.end_user as comp_user,
        
        i.ip_address as ip_inv_ip,
        i.mac_address as ip_inv_mac,
        c.ip_address as comp_inv_ip,
        c.mac_address as comp_inv_mac
    $base_sql
    ORDER BY i.ip_address ASC
    LIMIT $limit OFFSET $offset";
}

// Execute Count Query
$stmt_count = $pdo->prepare($count_sql);
$stmt_count->execute($params);
$total_items = $stmt_count->fetchColumn();
$total_pages = ceil($total_items / $limit);

// Execute Main Query
$stmt = $pdo->prepare($sql);
$stmt->execute($params); // Fetch needs same params
$discrepancies = $stmt->fetchAll();

// --- RENDER START ---

// If AJAX, only render the table container content
if ($is_ajax) {
    ob_start();
} else {
    $page_title = "Data Reconciliation";
    require_once '../../includes/header.php';
    require_once '../../includes/sidebar.php';
}
?>

<?php if (!$is_ajax): ?>
<div class="p-gutter-md lg:p-gutter-lg flex-1 overflow-y-auto custom-scrollbar space-y-gutter-lg">
    <header class="flex flex-col md:flex-row md:items-end justify-between gap-gutter-md">
        <div class="flex flex-col gap-1">
            <span class="text-label-sm uppercase tracking-wider text-light-primary dark:text-dark-primary font-semibold">Network Audit</span>
            <h1 class="font-headline text-headline-md text-light-on-background dark:text-dark-on-background">Compare &amp; Sync</h1>
            <p class="font-body text-body-md text-light-outline dark:text-dark-outline">Resolve IP and MAC discrepancies between IP Inventory and Computer Inventory.</p>
        </div>
        <div class="flex items-center gap-gutter-sm flex-wrap">
            <div class="relative">
                <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-light-outline dark:text-dark-outline text-[18px]">search</span>
                <input type="text"
                       id="liveSearchInput"
                       placeholder="Search live..."
                       value="<?= htmlspecialchars($search) ?>"
                       class="pl-9 pr-3.5 py-2 bg-light-surface-container-lowest dark:bg-dark-surface-container-lowest border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface rounded text-body-md focus:outline-none focus:border-light-primary dark:focus:border-dark-primary w-64 placeholder:text-light-outline dark:placeholder:text-dark-outline transition-colors">
            </div>
            <button type="button" onclick="if(window.refreshHsnmWorkspace){refreshHsnmWorkspace();}else{location.reload();}"
                class="inline-flex items-center justify-center gap-1.5 rounded px-3.5 py-2 bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high transition-colors text-label-md">
                <span class="material-symbols-outlined text-[18px]">refresh</span> Refresh
            </button>
        </div>
    </header>

    <div id="ajax-toast" class="hidden rounded px-4 py-2.5 text-sm font-medium flex items-center justify-between gap-3 border"></div>

    <!-- View Tabs -->
    <div class="flex gap-gutter-sm flex-wrap">
        <a href="?view=mismatch" class="<?= $view === 'mismatch' ? $active_tab : $inactive_tab ?> <?= $tab_class ?>">
            Data Mismatches
        </a>
        <a href="?view=conflict" class="<?= $view === 'conflict' ? $active_tab : $inactive_tab ?> <?= $tab_class ?>">
            Identity Conflicts
        </a>
    </div>

    <?php if ($success_msg): ?>
        <div class="bg-emerald-500/15 border border-emerald-500/30 text-light-primary dark:text-dark-primary px-4 py-3 rounded text-body-md font-medium flex items-center gap-3">
            <span class="material-symbols-outlined">check_circle</span><?= htmlspecialchars($success_msg) ?>
        </div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="bg-light-error-container/60 dark:bg-dark-error-container/40 border border-light-error/30 dark:border-dark-error/30 text-light-on-error-container dark:text-dark-error px-4 py-3 rounded text-body-md font-medium flex items-center gap-3">
            <span class="material-symbols-outlined">error</span><?= htmlspecialchars($error_msg) ?>
        </div>
    <?php endif; ?>

    <div id="reconciliation-container" data-hsnm-refresh="reconciliation-workspace" class="bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant rounded-md overflow-hidden transition-opacity duration-200">
<?php endif; // End non-AJAX wrapper ?>

        <!-- CONTENT TO RELOAD VIA AJAX -->
        <div class="px-5 py-3.5 border-b border-light-outline-variant dark:border-dark-outline-variant flex items-center justify-between">
            <h3 class="text-title-sm text-light-on-surface dark:text-dark-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-amber-500">warning</span>
                <?= $view === 'mismatch' ? 'Data Mismatches' : 'Identity Conflicts' ?> Found: <span class="font-mono text-light-primary dark:text-dark-primary"><?= $total_items ?></span>
            </h3>
        </div>
        
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse">
                <!-- HEADERS BASED ON VIEW -->
                <thead>
                    <tr class="bg-light-surface-container dark:bg-dark-surface-container border-b border-light-outline-variant dark:border-dark-outline-variant text-[11px] font-semibold uppercase tracking-wider text-light-on-surface-variant dark:text-dark-on-surface-variant">
                        <?php if ($view === 'mismatch'): ?>
                            <th class="px-4 py-3">Device Info</th>
                            <th class="px-4 py-3 text-light-primary dark:text-dark-primary bg-emerald-500/5 border-l border-r border-light-outline-variant/60 dark:border-dark-outline-variant/60">IP Inventory Data</th>
                            <th class="px-4 py-3 text-sky-600 dark:text-sky-400 bg-sky-500/5 border-r border-light-outline-variant/60 dark:border-dark-outline-variant/60">Computer Inventory Data</th>
                        <?php else: ?>
                            <th class="px-4 py-3">IP Inventory Data</th>
                            <th class="px-4 py-3 text-light-primary dark:text-dark-primary bg-emerald-500/5 border-l border-r border-light-outline-variant/60 dark:border-dark-outline-variant/60">IP Owner (IP Inv)</th>
                            <th class="px-4 py-3 text-sky-600 dark:text-sky-400 bg-sky-500/5 border-r border-light-outline-variant/60 dark:border-dark-outline-variant/60">Reported Owner (Comp Inv)</th>
                        <?php endif; ?>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>

                <!-- BODY BASED ON VIEW -->
                <tbody class="divide-y divide-light-outline-variant/40 dark:divide-dark-outline-variant/40 text-body-sm">
                    <?php if (empty($discrepancies)): ?>
                        <tr>
                            <td colspan="4" class="px-6 py-12 text-center text-light-outline dark:text-dark-outline">
                                <span class="material-symbols-outlined text-4xl mb-2 opacity-60">search_off</span>
                                <p>No discrepancies found matching your search.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($discrepancies as $row): ?>
                            <tr class="hover:bg-light-surface-container-high/40 dark:hover:bg-dark-surface-container-high/40 transition-colors">
                            
                            <?php if ($view === 'mismatch'): ?>
                                <?php 
                                    $ip_diff = trim($row['ip_inv_ip']) !== trim($row['comp_inv_ip']);
                                    // Normalize MAC separators (colon vs dash) before highlighting
                                    $mac_diff = str_replace(':', '-', trim($row['ip_inv_mac'])) !== str_replace(':', '-', trim($row['comp_inv_mac']));
                                ?>
                                <td class="px-4 py-3.5 align-top">
                                    <div class="font-semibold text-light-on-surface dark:text-dark-on-surface text-body-md font-mono"><?= htmlspecialchars($row['control_number']) ?></div>
                                    <div class="text-body-sm text-light-outline dark:text-dark-outline mt-0.5"><?= htmlspecialchars($row['end_user']) ?></div>
                                </td>
                                
                                <td class="px-4 py-3.5 align-top bg-emerald-500/5 border-l border-r border-light-outline-variant/40 dark:border-dark-outline-variant/40">
                                    <div class="flex flex-col gap-1">
                                        <div class="flex items-center gap-2 text-xs">
                                            <span class="text-light-outline dark:text-dark-outline w-8">IP:</span>
                                            <span class="font-mono <?= $ip_diff ? 'text-amber-600 dark:text-amber-400 font-semibold' : 'text-light-on-surface dark:text-dark-on-surface' ?>">
                                                <?= htmlspecialchars($row['ip_inv_ip'] ?: '--') ?>
                                            </span>
                                        </div>
                                        <div class="flex items-center gap-2 text-xs">
                                            <span class="text-light-outline dark:text-dark-outline w-8">MAC:</span>
                                            <span class="font-mono <?= $mac_diff ? 'text-amber-600 dark:text-amber-400 font-semibold' : 'text-light-on-surface dark:text-dark-on-surface' ?>">
                                                <?= htmlspecialchars($row['ip_inv_mac'] ?: '--') ?>
                                            </span>
                                        </div>
                                    </div>
                                </td>
                                
                                <td class="px-4 py-3.5 align-top bg-sky-500/5 border-r border-light-outline-variant/40 dark:border-dark-outline-variant/40">
                                    <div class="flex flex-col gap-1">
                                        <div class="flex items-center gap-2 text-xs">
                                            <span class="text-light-outline dark:text-dark-outline w-8">IP:</span>
                                            <span class="font-mono <?= $ip_diff ? 'text-amber-600 dark:text-amber-400 font-semibold' : 'text-light-on-surface dark:text-dark-on-surface' ?>">
                                                <?= htmlspecialchars($row['comp_inv_ip'] ?: '--') ?>
                                            </span>
                                        </div>
                                        <div class="flex items-center gap-2 text-xs">
                                            <span class="text-light-outline dark:text-dark-outline w-8">MAC:</span>
                                            <span class="font-mono <?= $mac_diff ? 'text-amber-600 dark:text-amber-400 font-semibold' : 'text-light-on-surface dark:text-dark-on-surface' ?>">
                                                <?= htmlspecialchars($row['comp_inv_mac'] ?: '--') ?>
                                            </span>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 text-right align-middle">
                                    <div class="flex flex-col gap-1.5 items-end">
                                        <form method="POST" data-ajax-form data-ajax-confirm="Update COMPUTER INVENTORY with data from IP Inventory?">
                                            <?= getCsrfInput() ?>
                                            <input type="hidden" name="action" value="retain_ip">
                                            <input type="hidden" name="control_number" value="<?= htmlspecialchars($row['control_number']) ?>">
                                            <input type="hidden" name="ip_id" value="<?= htmlspecialchars($row['ip_id'] ?? '') ?>">
                                            <input type="hidden" name="comp_id" value="<?= htmlspecialchars($row['comp_id'] ?? '') ?>">
                                            <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded bg-emerald-500/15 hover:bg-light-primary-container text-light-primary dark:text-dark-primary hover:text-light-on-primary-container transition-colors text-xs font-semibold border border-emerald-500/25">
                                                <span class="material-symbols-outlined text-[15px]">arrow_forward</span> Use IP Data
                                            </button>
                                        </form>
                                        
                                        <form method="POST" data-ajax-form data-ajax-confirm="Update IP INVENTORY with data from Computer Inventory?">
                                            <?= getCsrfInput() ?>
                                            <input type="hidden" name="action" value="retain_computer">
                                            <input type="hidden" name="control_number" value="<?= htmlspecialchars($row['control_number']) ?>">
                                            <input type="hidden" name="ip_id" value="<?= htmlspecialchars($row['ip_id'] ?? '') ?>">
                                            <input type="hidden" name="comp_id" value="<?= htmlspecialchars($row['comp_id'] ?? '') ?>">
                                            <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded bg-sky-500/15 hover:bg-sky-600 text-sky-600 dark:text-sky-400 hover:text-white transition-colors text-xs font-semibold border border-sky-500/25">
                                                <span class="material-symbols-outlined text-[15px]">arrow_back</span> Use Comp Data
                                            </button>
                                        </form>
                                    </div>
                                </td>

                            <?php else: // CONFLICT VIEW ?>
                                <?php 
                                    // Check which identifiers match
                                    $ip_match = (trim($row['ip_inv_ip']) === trim($row['comp_inv_ip']) && !empty(trim($row['ip_inv_ip'])));
                                    $mac_match = (trim($row['ip_inv_mac']) === trim($row['comp_inv_mac']) && !empty(trim($row['ip_inv_mac'])));
                                ?>
                                <td class="px-4 py-3.5 align-top">
                                    <div class="flex flex-col gap-1">
                                        <div class="flex items-center gap-2 text-xs">
                                            <span class="text-light-outline dark:text-dark-outline w-8">IP:</span>
                                            <span class="font-mono <?= $ip_match ? 'text-amber-600 dark:text-amber-400 font-semibold' : 'text-light-on-surface dark:text-dark-on-surface' ?>">
                                                <?= htmlspecialchars($row['ip_inv_ip'] ?: '--') ?>
                                            </span>
                                        </div>
                                        <div class="flex items-center gap-2 text-xs">
                                            <span class="text-light-outline dark:text-dark-outline w-8">MAC:</span>
                                            <span class="font-mono <?= $mac_match ? 'text-amber-600 dark:text-amber-400 font-semibold' : 'text-light-on-surface dark:text-dark-on-surface' ?>">
                                                <?= htmlspecialchars($row['ip_inv_mac'] ?: '--') ?>
                                            </span>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 align-top bg-emerald-500/5 border-l border-r border-light-outline-variant/40 dark:border-dark-outline-variant/40">
                                    <div class="font-mono font-semibold text-light-error dark:text-dark-error text-body-md"><?= htmlspecialchars($row['ip_cn']) ?></div>
                                    <div class="text-[11px] text-light-outline dark:text-dark-outline italic">Current IP Owner</div>
                                </td>

                                <td class="px-4 py-3.5 align-top bg-sky-500/5 border-r border-light-outline-variant/40 dark:border-dark-outline-variant/40">
                                    <div class="flex flex-col gap-1">
                                        <div class="font-mono font-semibold text-light-primary dark:text-dark-primary text-body-md mb-0.5"><?= htmlspecialchars($row['comp_cn']) ?></div>
                                        <div class="text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant mb-1.5"><?= htmlspecialchars($row['comp_user']) ?></div>
                                        <div class="flex items-center gap-2 text-xs">
                                            <span class="text-light-outline dark:text-dark-outline w-8">IP:</span>
                                            <span class="font-mono <?= $ip_match ? 'text-amber-600 dark:text-amber-400 font-semibold' : 'text-light-on-surface dark:text-dark-on-surface' ?>">
                                                <?= htmlspecialchars($row['comp_inv_ip'] ?: '--') ?>
                                            </span>
                                        </div>
                                        <div class="flex items-center gap-2 text-xs">
                                            <span class="text-light-outline dark:text-dark-outline w-8">MAC:</span>
                                            <span class="font-mono <?= $mac_match ? 'text-amber-600 dark:text-amber-400 font-semibold' : 'text-light-on-surface dark:text-dark-on-surface' ?>">
                                                <?= htmlspecialchars($row['comp_inv_mac'] ?: '--') ?>
                                            </span>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 text-right align-middle">
                                    <div class="flex flex-col gap-1.5 items-end">
                                        <form method="POST" data-ajax-form data-ajax-confirm="Change IP Inventory owner to <?= htmlspecialchars($row['comp_cn']) ?>?">
                                            <?= getCsrfInput() ?>
                                            <input type="hidden" name="action" value="set_ip_owner">
                                            <input type="hidden" name="ip_id" value="<?= htmlspecialchars($row['ip_id']) ?>">
                                            <input type="hidden" name="comp_id" value="<?= htmlspecialchars($row['comp_id']) ?>">
                                            <input type="hidden" name="new_control_number" value="<?= htmlspecialchars($row['comp_cn']) ?>">
                                            <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded bg-emerald-500/15 hover:bg-light-primary-container text-light-primary dark:text-dark-primary hover:text-light-on-primary-container transition-colors text-xs font-semibold border border-emerald-500/25" title="Transfer IP to <?= htmlspecialchars($row['comp_cn']) ?>">
                                                <span class="material-symbols-outlined text-[15px]">sync_alt</span> IP Owner to <?= htmlspecialchars($row['comp_cn']) ?>
                                            </button>
                                        </form>
                                        
                                        <form method="POST" data-ajax-form data-ajax-confirm="Fully overwrite IP Inventory data with Computer Inventory data (CN, User, Dept, MAC)?">
                                            <?= getCsrfInput() ?>
                                            <input type="hidden" name="action" value="transfer_comp_to_ip">
                                            <input type="hidden" name="comp_id" value="<?= htmlspecialchars($row['comp_id']) ?>">
                                            <input type="hidden" name="ip_id" value="<?= htmlspecialchars($row['ip_id']) ?>">
                                            <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded bg-indigo-500/15 hover:bg-indigo-600 text-indigo-600 dark:text-indigo-400 hover:text-white transition-colors text-xs font-semibold border border-indigo-500/25" title="Overwrite IP Data with Comp Data">
                                                <span class="material-symbols-outlined text-[15px]">file_copy</span> Sync Data to IP
                                            </button>
                                        </form>

                                        <form method="POST" data-ajax-form data-ajax-confirm="Change Computer Inventory CN to <?= htmlspecialchars($row['ip_cn']) ?>? This is rare.">
                                            <?= getCsrfInput() ?>
                                            <input type="hidden" name="action" value="update_comp_cn">
                                            <input type="hidden" name="comp_id" value="<?= htmlspecialchars($row['comp_id']) ?>">
                                            <input type="hidden" name="ip_id" value="<?= htmlspecialchars($row['ip_id']) ?>">
                                            <input type="hidden" name="new_control_number" value="<?= htmlspecialchars($row['ip_cn']) ?>">
                                            <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded bg-sky-500/15 hover:bg-sky-600 text-sky-600 dark:text-sky-400 hover:text-white transition-colors text-xs font-semibold border border-sky-500/25 opacity-75 hover:opacity-100">
                                                <span class="material-symbols-outlined text-[15px]">edit_note</span> Update Comp CN
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            <?php endif; ?>
                            
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Bottom Pagination -->
        <?php if ($total_pages > 1): ?>
            <div class="px-5 py-3.5 border-t border-light-outline-variant dark:border-dark-outline-variant flex items-center justify-between bg-light-surface-container-low dark:bg-dark-surface-container-low">
                <div class="text-body-sm text-light-outline dark:text-dark-outline">
                    Showing <span class="font-semibold text-light-on-surface dark:text-dark-on-surface"><?= $offset + 1 ?></span> to <span
                        class="font-semibold text-light-on-surface dark:text-dark-on-surface"><?= min($offset + $limit, $total_items) ?></span> of <span
                        class="font-semibold text-light-on-surface dark:text-dark-on-surface"><?= $total_items ?></span> results
                </div>
                <div class="flex items-center gap-1.5">
                    <?php 
                        $base_link = "?view=$view&limit=$limit";
                        if ($search) $base_link .= "&search=" . urlencode($search);
                    ?>
                    <a href="<?= $base_link ?>&page=1"
                        class="p-1.5 hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high text-light-on-surface-variant dark:text-dark-on-surface-variant rounded transition-colors <?= $page <= 1 ? 'pointer-events-none opacity-40' : '' ?>"
                        title="First Page">
                        <span class="material-symbols-outlined text-[18px]">first_page</span>
                    </a>
                    <a href="<?= $base_link ?>&page=<?= max(1, $page - 1) ?>"
                        class="p-1.5 hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high text-light-on-surface-variant dark:text-dark-on-surface-variant rounded transition-colors <?= $page <= 1 ? 'pointer-events-none opacity-40' : '' ?>">
                        <span class="material-symbols-outlined text-[18px]">chevron_left</span>
                    </a>
                    <a href="<?= $base_link ?>&page=<?= min($total_pages, $page + 1) ?>"
                        class="p-1.5 hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high text-light-on-surface-variant dark:text-dark-on-surface-variant rounded transition-colors <?= $page >= $total_pages ? 'pointer-events-none opacity-40' : '' ?>">
                        <span class="material-symbols-outlined text-[18px]">chevron_right</span>
                    </a>
                    <a href="<?= $base_link ?>&page=<?= $total_pages ?>"
                        class="p-1.5 hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high text-light-on-surface-variant dark:text-dark-on-surface-variant rounded transition-colors <?= $page >= $total_pages ? 'pointer-events-none opacity-40' : '' ?>"
                        title="Last Page">
                        <span class="material-symbols-outlined text-[18px]">last_page</span>
                    </a>
                </div>
            </div>
        <?php endif; ?>

<?php if ($is_ajax): ?>
<?php 
    $content = ob_get_clean(); 
    echo $content;
    exit; // Stop further output
?>
<?php else: ?>
    </div> <!-- End #reconciliation-container -->
</div>
<script>
    // Live Search Logic
    const searchInput = document.getElementById('liveSearchInput');
    const container = document.getElementById('reconciliation-container');
    let debounceTimer;

    if (searchInput) {
        searchInput.addEventListener('input', function(e) {
            const searchTerm = e.target.value;
            
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => {
                fetchResults(searchTerm);
            }, 300); // 300ms debounce
        });
    }

    function fetchResults(term) {
        // Add opacity to indicate loading
        container.classList.add('opacity-50');
        
        // Construct URL
        const currentUrl = new URL(window.location.href);
        currentUrl.searchParams.set('search', term);
        currentUrl.searchParams.set('page', '1'); // Reset to page 1 on search
        currentUrl.searchParams.set('ajax', '1'); // Request partial content

        fetch(currentUrl)
            .then(response => response.text())
            .then(html => {
                container.innerHTML = html;
                container.classList.remove('opacity-50');
                
                // Update Browser URL (optional, for bookmarking/history) without reloading
                const displayUrl = new URL(window.location.href);
                if (term) {
                    displayUrl.searchParams.set('search', term);
                } else {
                    displayUrl.searchParams.delete('search');
                }
                displayUrl.searchParams.set('page', '1');
                window.history.pushState({}, '', displayUrl);
                
                // Re-bind pagination links to use AJAX if we want fully SPA-like behavior, 
                // OR simpler: just let them be normal links (pagination will trigger full reload or we can intercept them too)
                // For now, let's intercept pagination clicks inside the container to keep it "live"
                attachPaginationListeners();
            })
            .catch(err => {
                console.error('Search failed', err);
                container.classList.remove('opacity-50');
            });
    }

    function attachPaginationListeners() {
        // This function would find all <a> tags in the pagination and make them fetch via AJAX
        // For simplicity in this iteration, we permit full reload on pagination click 
        // to ensure state is clean, OR we can implement it. 
        // Given "Live Search" requirement usually focuses on the typing part.
        // Let's stick to simple typing updates first.
        
        // Note: The backend updates the hrefs in the pagination HTML, so clicking them works (full reload).
        // That is acceptable MVP.
    }
</script>

<?php require_once '../../includes/footer.php'; ?>
<?php endif; ?>