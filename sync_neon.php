<?php
/**
 * HSNM Two-Way Database Sync (Local <-> Neon.tech / Railway)
 */

require_once __DIR__ . '/config.php';

// Ensure authenticated ADMIN session + CSRF on all requests (including AJAX POST test/sync)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['test', 'sync'], true)) {
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Session expired. Please refresh the page and log in again.']);
        exit;
    }
    if (($_SESSION['role'] ?? '') !== 'admin') {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Administrator privileges required.']);
        exit;
    }
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Security validation failed. Please refresh the page and try again.']);
        exit;
    }
} else {
    requireLogin();
    if (($_SESSION['role'] ?? '') !== 'admin') {
        $folderName = basename(__DIR__);
        $base = (getenv('APP_ENV') === 'production' || (getenv('RAILWAY_ENVIRONMENT') !== false && getenv('RAILWAY_ENVIRONMENT') !== '')) ? '' : '/' . rawurlencode($folderName);
        header("Location: " . ($base ?: '/'));
        exit;
    }
}

// Helper to create remote PDO connection with auto-retry
function createRemotePdo($neonUrl) {
    $dbUrl = parse_url(trim($neonUrl));
    if (!$dbUrl || empty($dbUrl['host'])) {
        throw new Exception("Invalid connection URL format. Expected: postgresql://user:password@hostname:5432/dbname");
    }

    $host = $dbUrl['host'];
    $port = $dbUrl['port'] ?? 5432;
    $db   = ltrim($dbUrl['path'] ?? 'neondb', '/');
    $user = isset($dbUrl['user']) ? urldecode($dbUrl['user']) : '';
    $pass = isset($dbUrl['pass']) ? urldecode($dbUrl['pass']) : '';

    $attempts = [];
    $attempts[] = "pgsql:host=$host;port=$port;dbname=$db;sslmode=require";

    if (strpos($host, '.neon.tech') !== false) {
        $endpoint_id = explode('.', $host)[0];
        $endpoint_id = str_replace('-pooler', '', $endpoint_id);
        $attempts[] = "pgsql:host=$host;port=$port;dbname=$db;sslmode=require;options='endpoint=$endpoint_id'";
    }

    $lastEx = null;
    foreach ($attempts as $dsn) {
        try {
            $remotePdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => true,
                PDO::ATTR_TIMEOUT            => 30
            ]);
            $remotePdo->exec("SET search_path TO public;");
            return $remotePdo;
        } catch (Exception $e) {
            $lastEx = $e;
        }
    }
    throw $lastEx;
}

// All tables to synchronize in dependency order
$tables_config = [
    'settings'               => ['pk' => 'id', 'ts' => 'updated_at',  'match' => 'setting_key'],
    'users'                  => ['pk' => 'id', 'ts' => 'updated_at',  'match' => 'username'],
    'subnets'                => ['pk' => 'id', 'ts' => 'created_at'],
    'ips'                    => ['pk' => 'id', 'ts' => 'last_seen',   'match' => 'ip_address'],
    'routers'                => ['pk' => 'id', 'ts' => 'last_seen'],
    'switches'               => ['pk' => 'id', 'ts' => 'updated_at',  'match' => 'switch_id'],
    'computers'              => ['pk' => 'id', 'ts' => 'updated_at'],
    'computers_jasmc_st'     => ['pk' => 'id', 'ts' => 'created_at',  'match' => 'control_number'],
    'computers_jasmc_vt'     => ['pk' => 'id', 'ts' => 'created_at',  'match' => 'control_number'],
    'computers_doh_jbl_cmc' => ['pk' => 'id', 'ts' => 'created_at',  'match' => 'control_number'],
    'ips_jasmc_st'           => ['pk' => 'id', 'ts' => 'last_seen',   'match' => 'ip_address'],
    'ips_jasmc_vt'           => ['pk' => 'id', 'ts' => 'last_seen',   'match' => 'ip_address'],
    'ips_doh_jbl_cmc'       => ['pk' => 'id', 'ts' => 'last_seen',   'match' => 'ip_address'],
    'pabx_directory'         => ['pk' => 'id', 'ts' => 'updated_at',  'match' => 'local_number'],
    'office_licenses'        => ['pk' => 'id', 'ts' => 'created_at'],
    'ics_inventory'          => ['pk' => 'id', 'ts' => 'updated_at'],
    'printers'               => ['pk' => 'id', 'ts' => 'updated_at',  'match' => 'printer_no'],
    'queueing_tvs'           => ['pk' => 'id', 'ts' => 'updated_at'],
    'ihoms_links'            => ['pk' => 'id', 'ts' => 'updated_at'],
    'firewall_status'        => ['pk' => 'id', 'ts' => 'updated_at',  'match' => 'control_number'],
    'assets'                 => ['pk' => 'id', 'ts' => 'updated_at',  'match' => 'control_id'],
    'maintenance'            => ['pk' => 'id', 'ts' => 'updated_at'],
    'audit_logs'             => ['pk' => 'id', 'ts' => 'created_at'],
    'changelog'              => ['pk' => 'id', 'ts' => 'change_date']
];

// ── Handle AJAX Test Connection ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'test') {
    header('Content-Type: application/json');
    $neonUrl = $_POST['neon_url'] ?? '';

    if (empty($neonUrl)) {
        echo json_encode(['success' => false, 'error' => 'Remote connection string is required.']);
        exit;
    }

    try {
        $remotePdo = createRemotePdo($neonUrl);
        $stmt = $remotePdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema='public' AND table_type='BASE TABLE'");
        $remoteTables = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $stmtLocal = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema='public' AND table_type='BASE TABLE'");
        $localTables = $stmtLocal->fetchAll(PDO::FETCH_COLUMN);

        $summary = [];
        foreach ($tables_config as $table => $cfg) {
            $hasLocal = in_array($table, $localTables);
            $hasRemote = in_array($table, $remoteTables);
            $lCount = $hasLocal ? (int)$pdo->query("SELECT COUNT(*) FROM \"$table\"")->fetchColumn() : null;
            $rCount = $hasRemote ? (int)$remotePdo->query("SELECT COUNT(*) FROM \"$table\"")->fetchColumn() : null;

            $summary[] = [
                'table'      => $table,
                'has_local'  => $hasLocal,
                'has_remote' => $hasRemote,
                'local_cnt'  => $lCount,
                'remote_cnt' => $rCount,
            ];
        }

        echo json_encode([
            'success' => true,
            'message' => 'Connected to Remote DB successfully! Found ' . count($remoteTables) . ' remote tables.',
            'summary' => $summary
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => 'Connection failed: ' . $e->getMessage()]);
    }
    exit;
}

// ── Handle AJAX Sync request ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'sync') {
    // Increase limits for large sync operations over SSL
    @set_time_limit(300);
    @ini_set('memory_limit', '512M');

    // Capture any stray output (PHP warnings/notices) so they don't corrupt JSON
    ob_start();

    // Shutdown handler: if PHP dies mid-sync, still return valid JSON
    register_shutdown_function(function() {
        $err = error_get_last();
        if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
            ob_end_clean();
            if (!headers_sent()) {
                header('Content-Type: application/json');
            }
            echo json_encode([
                'success' => false,
                'error'   => 'PHP Fatal Error: ' . $err['message'] . ' in ' . basename($err['file']) . ' line ' . $err['line']
            ]);
        }
    });

    header('Content-Type: application/json');
    $neonUrl = $_POST['neon_url'] ?? '';
    $allowDeletes = !empty($_POST['allow_deletes']);

    if (empty($neonUrl)) {
        ob_end_clean();
        echo json_encode(['success' => false, 'error' => 'Remote connection string is required.']);
        exit;
    }

    try {
        $remotePdo = createRemotePdo($neonUrl);
    } catch (Exception $e) {
        ob_end_clean();
        echo json_encode(['success' => false, 'error' => 'Connection to Remote DB failed: ' . $e->getMessage()]);
        exit;
    }

    $logs = [];
    $logs[] = "✅ Connected to Local and Remote databases successfully.";
    if (!$allowDeletes) {
        $logs[] = "🛡️ <b>Safe Mode Active:</b> Record deletions are disabled. Inserts and updates will proceed.";
    }

    // Temporarily bypass foreign key triggers during sync if supported
    try { $remotePdo->exec("SET session_replication_role = 'replica';"); } catch (Exception $e) {}
    try { $pdo->exec("SET session_replication_role = 'replica';"); } catch (Exception $e) {}

    // Get list of existing tables in remote DB
    $remoteTablesStmt = $remotePdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema='public' AND table_type='BASE TABLE'");
    $remoteExistingTables = $remoteTablesStmt->fetchAll(PDO::FETCH_COLUMN);

    // Get list of existing tables in local DB
    $localTablesStmt = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema='public' AND table_type='BASE TABLE'");
    $localExistingTables = $localTablesStmt->fetchAll(PDO::FETCH_COLUMN);

    foreach ($tables_config as $table => $config) {
        $pk = $config['pk'];
        $ts = $config['ts'];

        if (!in_array($table, $localExistingTables)) {
            continue; // Table doesn't exist locally
        }

        if (!in_array($table, $remoteExistingTables)) {
            $logs[] = "⚠️ <b>$table</b> does not exist in Remote Neon DB. Please execute the corresponding SQL schema in Neon SQL Editor. Skipped.";
            continue;
        }

        try {
            // Retrieve column metadata and data types for both local and remote
            $localColsStmt = $pdo->prepare("SELECT column_name, data_type FROM information_schema.columns WHERE table_schema='public' AND table_name=?");
            $localColsStmt->execute([$table]);
            $localColTypes = $localColsStmt->fetchAll(PDO::FETCH_KEY_PAIR);
            $localCols = array_keys($localColTypes);

            $remoteColsStmt = $remotePdo->prepare("SELECT column_name, data_type FROM information_schema.columns WHERE table_schema='public' AND table_name=?");
            $remoteColsStmt->execute([$table]);
            $remoteColTypes = $remoteColsStmt->fetchAll(PDO::FETCH_KEY_PAIR);
            $remoteCols = array_keys($remoteColTypes);

            $commonCols = array_values(array_intersect($localCols, $remoteCols));

            if (empty($commonCols) || !in_array($pk, $commonCols)) {
                $logs[] = "❌ <b>$table</b>: Primary key <code>$pk</code> not found in both databases. Skipped.";
                continue;
            }

            // Sanitizer to convert boolean, date, numeric empty strings properly for PostgreSQL
            $formatVal = function($val, $col, $targetColTypes) {
                $type = $targetColTypes[$col] ?? 'text';

                if ($type === 'boolean') {
                    if ($val === null || $val === '') {
                        return null;
                    }
                    if ($val === true || $val === 't' || $val === 'true' || $val === 1 || $val === '1' || $val === 'Y' || $val === 'y') {
                        return 'true';
                    }
                    return 'false';
                }

                if (in_array($type, ['integer', 'bigint', 'smallint', 'numeric', 'decimal', 'real', 'double precision', 'date', 'timestamp without time zone', 'timestamp with time zone'])) {
                    if ($val === '' || $val === null) {
                        return null;
                    }
                }

                return $val;
            };

            $matchCol = $config['match'] ?? $pk;
            if (!in_array($matchCol, $commonCols)) {
                $matchCol = $pk;
            }

            $colList = implode(', ', array_map(fn($c) => "\"$c\"", $commonCols));

            $localRows = $pdo->query("SELECT $colList FROM \"$table\"")->fetchAll();
            $remoteRows = $remotePdo->query("SELECT $colList FROM \"$table\"")->fetchAll();

            // Function to generate unique matching key for a row
            $getRowKey = function($row) use ($matchCol, $pk) {
                if ($matchCol !== $pk && isset($row[$matchCol]) && $row[$matchCol] !== null) {
                    $v = trim((string)$row[$matchCol]);
                    if ($v !== '') {
                        return 'm:' . mb_strtolower($v);
                    }
                }
                return 'id:' . $row[$pk];
            };

            $localMap = [];
            $localPks = [];
            foreach ($localRows as $row) {
                $localMap[$getRowKey($row)] = $row;
                $localPks[$row[$pk]] = true;
            }

            $remoteMap = [];
            $remotePks = [];
            foreach ($remoteRows as $row) {
                $remoteMap[$getRowKey($row)] = $row;
                $remotePks[$row[$pk]] = true;
            }

            $insertedRemote = 0;
            $updatedRemote  = 0;
            $deletedRemote  = 0;
            $insertedLocal  = 0;
            $updatedLocal   = 0;
            $deletedLocal   = 0;

            $maxLocalId = empty($localPks) ? 0 : max(array_keys($localPks));
            $maxRemoteId = empty($remotePks) ? 0 : max(array_keys($remotePks));

            // Columns to update/insert without PK
            $updateCols = array_values(array_filter($commonCols, fn($c) => $c !== $pk));
            $updateSetSql = implode(', ', array_map(fn($c) => "\"$c\" = ?", $updateCols));

            // Prepared statements
            $placeholdersFull = implode(', ', array_fill(0, count($commonCols), '?'));
            $remoteInsertFull = $remotePdo->prepare("INSERT INTO \"$table\" ($colList) VALUES ($placeholdersFull)");
            $localInsertFull  = $pdo->prepare("INSERT INTO \"$table\" ($colList) VALUES ($placeholdersFull)");

            $remoteInsertNoPk = null;
            $localInsertNoPk  = null;
            if (!empty($updateCols)) {
                $colListNoPk = implode(', ', array_map(fn($c) => "\"$c\"", $updateCols));
                $placeholdersNoPk = implode(', ', array_fill(0, count($updateCols), '?'));
                $remoteInsertNoPk = $remotePdo->prepare("INSERT INTO \"$table\" ($colListNoPk) VALUES ($placeholdersNoPk)");
                $localInsertNoPk  = $pdo->prepare("INSERT INTO \"$table\" ($colListNoPk) VALUES ($placeholdersNoPk)");
            }

            $remoteUpdateStmt = !empty($updateCols) ? $remotePdo->prepare("UPDATE \"$table\" SET $updateSetSql WHERE \"$pk\" = ?") : null;
            $localUpdateStmt  = !empty($updateCols) ? $pdo->prepare("UPDATE \"$table\" SET $updateSetSql WHERE \"$pk\" = ?") : null;

            // Safe insert executor with fallback
            $execInsert = function($targetPdo, $targetInsertFull, $targetInsertNoPk, $row, &$targetPks, &$insertedCount, $targetColTypes) use ($commonCols, $updateCols, $formatVal, $pk) {
                // Determine if we can include PK
                $canIncludePk = !isset($targetPks[$row[$pk]]);
                $values = [];
                if ($canIncludePk || !$targetInsertNoPk) {
                    foreach ($commonCols as $c) {
                        $values[] = $formatVal($row[$c], $c, $targetColTypes);
                    }
                    try {
                        $targetInsertFull->execute($values);
                        $insertedCount++;
                        $targetPks[$row[$pk]] = true;
                        return;
                    } catch (PDOException $e) {
                        if ($e->getCode() == '23505' && $targetInsertNoPk) {
                            // Primary key collided, try inserting without PK to auto-generate sequence ID
                            $valsNoPk = [];
                            foreach ($updateCols as $c) {
                                $valsNoPk[] = $formatVal($row[$c], $c, $targetColTypes);
                            }
                            $targetInsertNoPk->execute($valsNoPk);
                            $insertedCount++;
                            return;
                        }
                        throw $e;
                    }
                } else {
                    // PK is already occupied by a different record, omit PK
                    foreach ($updateCols as $c) {
                        $values[] = $formatVal($row[$c], $c, $targetColTypes);
                    }
                    $targetInsertNoPk->execute($values);
                    $insertedCount++;
                }
            };

            // 1. Sync Local -> Remote
            foreach ($localMap as $key => $localRow) {
                if (!isset($remoteMap[$key])) {
                    if ($allowDeletes && $matchCol === $pk && $localRow[$pk] <= $maxRemoteId) {
                        // Deleted remotely
                        $stmt = $pdo->prepare("DELETE FROM \"$table\" WHERE \"$pk\" = ?");
                        $stmt->execute([$localRow[$pk]]);
                        $deletedLocal++;
                    } else {
                        // Insert into remote
                        $execInsert($remotePdo, $remoteInsertFull, $remoteInsertNoPk, $localRow, $remotePks, $insertedRemote, $remoteColTypes);
                    }
                } else {
                    $remoteRow = $remoteMap[$key];
                    if ($remoteUpdateStmt) {
                        $shouldUpdate = false;
                        if (in_array($ts, $commonCols)) {
                            $localTs  = strtotime($localRow[$ts] ?? '1970-01-01');
                            $remoteTs = strtotime($remoteRow[$ts] ?? '1970-01-01');

                            if ($localTs > $remoteTs) {
                                $shouldUpdate = true;
                            } elseif ($localTs === $remoteTs) {
                                foreach ($updateCols as $c) {
                                    if ((string)($localRow[$c] ?? '') !== (string)($remoteRow[$c] ?? '')) {
                                        $shouldUpdate = true;
                                        break;
                                    }
                                }
                            }
                        } else {
                            foreach ($updateCols as $c) {
                                if ((string)($localRow[$c] ?? '') !== (string)($remoteRow[$c] ?? '')) {
                                    $shouldUpdate = true;
                                    break;
                                }
                            }
                        }

                        if ($shouldUpdate) {
                            $uParams = [];
                            foreach ($updateCols as $c) {
                                $uParams[] = $formatVal($localRow[$c], $c, $remoteColTypes);
                            }
                            $uParams[] = $remoteRow[$pk]; // Target's own PK!
                            $remoteUpdateStmt->execute($uParams);
                            $updatedRemote++;
                        }
                    }
                }
            }

            // 2. Sync Remote -> Local
            foreach ($remoteMap as $key => $remoteRow) {
                if (!isset($localMap[$key])) {
                    if ($allowDeletes && $matchCol === $pk && $remoteRow[$pk] <= $maxLocalId) {
                        // Deleted locally
                        $stmt = $remotePdo->prepare("DELETE FROM \"$table\" WHERE \"$pk\" = ?");
                        $stmt->execute([$remoteRow[$pk]]);
                        $deletedRemote++;
                    } else {
                        // Insert into local
                        $execInsert($pdo, $localInsertFull, $localInsertNoPk, $remoteRow, $localPks, $insertedLocal, $localColTypes);
                    }
                } else {
                    $localRow = $localMap[$key];
                    if ($localUpdateStmt) {
                        $shouldUpdate = false;
                        if (in_array($ts, $commonCols)) {
                            $localTs  = strtotime($localRow[$ts] ?? '1970-01-01');
                            $remoteTs = strtotime($remoteRow[$ts] ?? '1970-01-01');

                            if ($remoteTs > $localTs) {
                                $shouldUpdate = true;
                            }
                        }

                        if ($shouldUpdate) {
                            $uParams = [];
                            foreach ($updateCols as $c) {
                                $uParams[] = $formatVal($remoteRow[$c], $c, $localColTypes);
                            }
                            $uParams[] = $localRow[$pk]; // Target's own PK!
                            $localUpdateStmt->execute($uParams);
                            $updatedLocal++;
                        }
                    }
                }
            }

            // 3. Reset PostgreSQL sequences
            try {
                $pdo->exec("SELECT setval(pg_get_serial_sequence('$table', '$pk'), coalesce(max($pk),0) + 1, false) FROM \"$table\";");
                $remotePdo->exec("SELECT setval(pg_get_serial_sequence('$table', '$pk'), coalesce(max($pk),0) + 1, false) FROM \"$table\";");
            } catch (Exception $e) {}

            $diffLog = [];
            if ($insertedRemote > 0) $diffLog[] = "+$insertedRemote inserted into Neon";
            if ($updatedRemote > 0)  $diffLog[] = "~$updatedRemote updated in Neon";
            if ($deletedRemote > 0)  $diffLog[] = "-$deletedRemote deleted in Neon";
            if ($insertedLocal > 0)  $diffLog[] = "+$insertedLocal inserted into Local";
            if ($updatedLocal > 0)   $diffLog[] = "~$updatedLocal updated in Local";
            if ($deletedLocal > 0)   $diffLog[] = "-$deletedLocal deleted in Local";

            $summaryStr = empty($diffLog) ? "Already in sync" : implode(', ', $diffLog);
            $logs[] = "➡️ <b>$table</b>: $summaryStr";

        } catch (Exception $e) {
            $logs[] = "❌ <b>$table</b> Error: " . $e->getMessage();
        }
    }

    // Restore standard constraint triggers
    try { $remotePdo->exec("SET session_replication_role = 'origin';"); } catch (Exception $e) {}
    try { $pdo->exec("SET session_replication_role = 'origin';"); } catch (Exception $e) {}

    $logs[] = "🎉 Sync completed!";
    ob_end_clean(); // discard any stray PHP warnings before sending JSON
    echo json_encode(['success' => true, 'logs' => $logs]);
    exit;
}

$page_title = "Data Sync";
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>
<style>
    .logs-container { font-family: monospace; font-size: 12.5px; line-height: 1.7; }
    .log-entry { margin-bottom: 6px; padding-bottom: 6px; border-bottom: 1px solid rgba(51, 65, 85, 0.35); }
    .log-entry:last-child { border-bottom: none; margin-bottom: 0; padding-bottom: 0; }
    table.status-table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 12px; }
    table.status-table th { text-align: left; padding: 6px 8px; background: #1e293b; color: #94a3b8; border-bottom: 1px solid #334155; }
    table.status-table td { padding: 6px 8px; border-bottom: 1px solid #1e293b; }
</style>

<div class="p-gutter-md lg:p-gutter-lg flex-1 overflow-y-auto custom-scrollbar space-y-gutter-lg">
<div class="max-w-4xl mx-auto">

    <!-- Page Header -->
    <header class="pb-gutter-md flex flex-col gap-3 border-b border-light-outline-variant/60 dark:border-dark-outline-variant/60">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-3">
                <span class="material-symbols-outlined text-3xl text-sky-500">sync</span>
                <div>
                    <h1 class="text-xl font-extrabold text-light-on-surface dark:text-dark-on-surface">HSNM Database Sync</h1>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Local PostgreSQL &harr; Neon Cloud</p>
                </div>
            </div>
            <div class="flex items-center gap-2 flex-wrap">
                <a href="<?= BASE_URL ?>/modules/computers/"
                   class="flex items-center gap-1.5 px-4 py-2 rounded text-xs font-bold bg-light-surface-container-high dark:bg-dark-surface-container-high hover:opacity-90 text-light-on-surface dark:text-dark-on-surface border border-light-outline-variant dark:border-dark-outline-variant transition">
                    <span class="material-symbols-outlined text-[15px]">arrow_back</span> Back to App
                </a>
            </div>
        </div>
    </header>

    <div class="bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant rounded-md p-6 shadow-sm space-y-5">
        <div class="px-4 py-3 rounded bg-emerald-500/10 border border-emerald-500/30 text-emerald-700 dark:text-emerald-300 text-xs flex items-center justify-between flex-wrap gap-2">
            <div>
                <strong>🏠 Local Database:</strong>
                <code class="font-mono font-bold"><?= htmlspecialchars(DB_NAME) ?></code> on
                <code class="font-mono"><?= htmlspecialchars(DB_HOST) ?>:<?= DB_PORT ?></code>
            </div>
            <span class="text-[11px] font-semibold uppercase tracking-wider text-emerald-600 dark:text-emerald-400">PostgreSQL Source</span>
        </div>

        <div>
            <label for="neon_url" class="block text-xs font-semibold text-light-on-surface-variant dark:text-dark-on-surface-variant uppercase mb-1.5">Remote Neon Database Connection String</label>
            <div class="relative">
                <input type="password" id="neon_url" value="" placeholder="postgresql://user:password@ep-xxxx-pooler.ap-southeast-1.aws.neon.tech/neondb?sslmode=require" autocomplete="off"
                       class="w-full px-3.5 py-2.5 pr-10 bg-light-surface-container-lowest dark:bg-dark-surface-container-lowest border border-light-outline-variant dark:border-dark-outline-variant rounded text-light-on-surface dark:text-dark-on-surface font-mono text-xs focus:outline-none focus:border-light-primary dark:focus:border-dark-primary">
                <button type="button" data-toggle-password class="absolute right-2.5 top-1/2 -translate-y-1/2 text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface" title="Toggle visibility">
                    <span class="material-symbols-outlined text-[18px]">visibility</span>
                </button>
            </div>
            <p class="text-[11px] text-light-outline dark:text-dark-outline mt-1.5">
                💡 Find this in your <strong>Neon Console</strong> &gt; <strong>Dashboard</strong> &gt; <strong>Connection Details</strong> (choose <strong>Pooled connection</strong>).
            </p>
        </div>

        <label for="allow_deletes" class="flex items-center gap-2.5 text-xs text-slate-600 dark:text-slate-300 cursor-pointer select-none">
            <input type="checkbox" id="allow_deletes" class="w-4 h-4 rounded accent-sky-500">
            <span>
                Enable Bi-Directional Deletion Sync
                <span class="text-slate-400">(Leave unchecked for Safe Additive Mode: inserts and updates only)</span>
            </span>
        </label>

        <div class="flex flex-col sm:flex-row gap-3">
            <button id="testBtn" onclick="testConnection()"
                    class="flex-1 flex items-center justify-center gap-2 px-4 py-2.5 rounded text-sm font-bold bg-light-surface-container-high dark:bg-dark-surface-container-high hover:opacity-90 text-light-on-surface dark:text-dark-on-surface border border-light-outline-variant dark:border-dark-outline-variant transition disabled:opacity-50 disabled:cursor-not-allowed">
                🔍 Test Connection
            </button>
            <button id="syncBtn" onclick="startSync()"
                    class="flex-[2] flex items-center justify-center gap-2 px-4 py-2.5 rounded text-sm font-bold bg-sky-500 hover:bg-sky-600 text-white shadow transition disabled:opacity-50 disabled:cursor-not-allowed">
                ⚡ Run Two-Way Sync
            </button>
        </div>

        <div class="logs-container bg-[#0b0f19] text-slate-200 border border-slate-800 rounded p-4 min-h-[250px] max-h-[480px] overflow-y-auto" id="logsContainer">
            <div class="text-slate-400">Ready to sync. Paste your Neon connection string above, click <strong>Test Connection</strong> to check parity, or click <strong>Run Two-Way Sync</strong>.</div>
        </div>
    </div>

</div>
</div>

    <script>
        const CSRF_TOKEN = <?= json_encode(generateCsrfToken()) ?>;

        function appendLog(html) {
            const container = document.getElementById('logsContainer');
            const entry = document.createElement('div');
            entry.className = 'log-entry';
            entry.innerHTML = html;
            container.appendChild(entry);
            container.scrollTop = container.scrollHeight;
        }

        async function testConnection() {
            const neonUrl = document.getElementById('neon_url').value.trim();
            if (!neonUrl) {
                alert("Please enter a valid remote connection URL.");
                return;
            }

            const testBtn = document.getElementById('testBtn');
            const syncBtn = document.getElementById('syncBtn');
            const logsContainer = document.getElementById('logsContainer');

            testBtn.disabled = true;
            syncBtn.disabled = true;
            logsContainer.innerHTML = '';
            appendLog('⏳ Testing connection to Remote Neon DB...');

            try {
                const formData = new FormData();
                formData.append('action', 'test');
                formData.append('csrf_token', CSRF_TOKEN);
                formData.append('neon_url', neonUrl);

                const res = await fetch('sync_neon.php', { method: 'POST', body: formData });
                const data = await res.json();

                if (data.success) {
                    appendLog(`<span style="color: #34d399; font-weight: bold;">${data.message}</span>`);
                    let tableHtml = '<table class="status-table"><thead><tr><th>Table</th><th>Local Rows</th><th>Neon Rows</th><th>Status</th></tr></thead><tbody>';
                    
                    data.summary.forEach(row => {
                        let statusBadge = '';
                        if (!row.has_remote) {
                            statusBadge = '<span style="color:#f87171; font-weight:bold;">MISSING IN NEON</span>';
                        } else if (row.local_cnt === row.remote_cnt) {
                            statusBadge = '<span style="color:#34d399;">IN PARITY</span>';
                        } else {
                            statusBadge = '<span style="color:#fbbf24; font-weight:bold;">DIFF (NEEDS SYNC)</span>';
                        }

                        tableHtml += `<tr>
                            <td><strong>${row.table}</strong></td>
                            <td style="color:#38bdf8;">${row.has_local ? row.local_cnt : 'N/A'}</td>
                            <td style="color:#a7f3d0;">${row.has_remote ? row.remote_cnt : 'N/A'}</td>
                            <td>${statusBadge}</td>
                        </tr>`;
                    });
                    tableHtml += '</tbody></table>';
                    appendLog(tableHtml);
                } else {
                    appendLog(`<span style="color: #f87171; font-weight:bold;">❌ ${data.error}</span>`);
                }
            } catch (err) {
                appendLog(`<span style="color: #f87171;">Network Error: ${err.message}</span>`);
            } finally {
                testBtn.disabled = false;
                syncBtn.disabled = false;
            }
        }

        async function startSync() {
            const neonUrl = document.getElementById('neon_url').value.trim();
            if (!neonUrl) {
                alert("Please enter a valid remote connection URL.");
                return;
            }

            const testBtn = document.getElementById('testBtn');
            const syncBtn = document.getElementById('syncBtn');
            const allowDeletes = document.getElementById('allow_deletes').checked;
            const logsContainer = document.getElementById('logsContainer');

            testBtn.disabled = true;
            syncBtn.disabled = true;
            syncBtn.innerText = 'Syncing...';
            logsContainer.innerHTML = '';
            appendLog('⏳ Starting synchronization process...');

            try {
                const formData = new FormData();
                formData.append('action', 'sync');
                formData.append('csrf_token', CSRF_TOKEN);
                formData.append('neon_url', neonUrl);
                if (allowDeletes) {
                    formData.append('allow_deletes', '1');
                }

                const res = await fetch('sync_neon.php', { method: 'POST', body: formData });
                const data = await res.json();

                if (data.success) {
                    data.logs.forEach(log => appendLog(log));
                } else {
                    appendLog(`<span style="color: #f87171; font-weight:bold;">❌ Error: ${data.error}</span>`);
                }
            } catch (err) {
                appendLog(`<span style="color: #f87171;">Network Error: ${err.message}</span>`);
            } finally {
                testBtn.disabled = false;
                syncBtn.disabled = false;
                syncBtn.innerText = '⚡ Run Two-Way Sync';
            }
        }
    </script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
