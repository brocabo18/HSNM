<?php
// Detect HTTPS accurately behind reverse proxies (Railway, Vercel, Render, Cloudflare)
function hsnmIsHttps(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    return false;
}

// Security Headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");
header("Referrer-Policy: strict-origin-when-cross-origin");
header("Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=()");
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; font-src 'self' data:; img-src 'self' data: blob:; connect-src 'self'; frame-ancestors 'none'; object-src 'none'; base-uri 'self'; form-action 'self'");
if (hsnmIsHttps()) {
    header("Strict-Transport-Security: max-age=31536000; includeSubDomains");
}
/**
 * Hardware Network Management - Central Configuration
 */

// Load local .env / .env.local variables into getenv() if not already set in process env
foreach (['.env', '.env.local'] as $_hsnmEnvFileName) {
    $_hsnmEnvPath = __DIR__ . '/' . $_hsnmEnvFileName;
    if (is_file($_hsnmEnvPath) && is_readable($_hsnmEnvPath)) {
        foreach (file($_hsnmEnvPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $_hsnmLine) {
            $_hsnmLine = trim($_hsnmLine);
            if ($_hsnmLine === '' || $_hsnmLine[0] === '#' || strpos($_hsnmLine, '=') === false) {
                continue;
            }
            [$_hsnmKey, $_hsnmVal] = explode('=', $_hsnmLine, 2);
            $_hsnmKey = trim($_hsnmKey);
            $_hsnmVal = trim($_hsnmVal, " \t\n\r\0\x0B\"'");
            if ($_hsnmKey !== '' && getenv($_hsnmKey) === false) {
                putenv("$_hsnmKey=$_hsnmVal");
                $_ENV[$_hsnmKey] = $_hsnmVal;
            }
        }
    }
}
unset($_hsnmEnvFileName, $_hsnmEnvPath, $_hsnmLine, $_hsnmKey, $_hsnmVal);

// Database Credentials — read from environment variables (.env / .env.local / host env)
$env_db_url = getenv('DATABASE_URL') ?: (getenv('POSTGRES_URL') ?: getenv('POSTGRES_URL_NON_POOLING'));

if ($env_db_url) {
    $dbUrl = parse_url($env_db_url);
    define('DB_HOST', $dbUrl['host']);
    define('DB_PORT', $dbUrl['port'] ?? 5432);
    define('DB_NAME', ltrim($dbUrl['path'], '/'));
    define('DB_USER', isset($dbUrl['user']) ? urldecode($dbUrl['user']) : '');
    define('DB_PASS', isset($dbUrl['pass']) ? urldecode($dbUrl['pass']) : '');
} else {
    define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
    define('DB_PORT', getenv('DB_PORT') ?: 5432);
    define('DB_NAME', getenv('DB_NAME') ?: 'unified_network_inventory');
    define('DB_USER', getenv('DB_USER') ?: 'postgres');
    define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
}

// Application Settings
define('APP_NAME', 'HSNM');

// On Railway (production) the app is served from the root, so BASE_URL = ''
// Locally under XAMPP it runs in /HSNM/, so BASE_URL = '/HSNM'
if (!defined('BASE_URL')) {
    // getenv() returns false (bool) when variable is not set at all
    $isProduction = (
        getenv('APP_ENV') === 'production' || 
        (getenv('RAILWAY_ENVIRONMENT') !== false && getenv('RAILWAY_ENVIRONMENT') !== '') ||
        getenv('RENDER') === 'true' ||
        getenv('VERCEL') === '1' ||
        isset($_SERVER['VERCEL']) || 
        isset($_ENV['VERCEL']) ||
        isset($_SERVER['HTTP_X_VERCEL_ID'])
    );
    if ($isProduction) {
        define('BASE_URL', '');
    } else {
        $folderName = basename(__DIR__);
        define('BASE_URL', '/' . rawurlencode($folderName));
    }
}

// Error Reporting (Disabled in production for security)
error_reporting(E_ALL);
ini_set('display_errors', 0);

// Database Connection
$pdo = null;
try {
    // Neon.tech and cloud providers require SSL, but local XAMPP usually doesn't.
    $ssl_param = (DB_HOST === 'localhost' || DB_HOST === '127.0.0.1') ? '' : ';sslmode=require';
    
    // Neon SNI workaround for older libpq versions (like XAMPP on Windows)
    $options_param = '';
    if (strpos(DB_HOST, '.neon.tech') !== false) {
        $endpoint_id = explode('.', DB_HOST)[0];
        // For PDO DSN, we use options='endpoint=ID' (not URL-encoded)
        $options_param = ";options='endpoint=$endpoint_id'";
    }

    $pdo = new PDO(
        // connect_timeout=5 ensures fast failure instead of 30s hang when DB unreachable
        "pgsql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . $ssl_param . $options_param . ";connect_timeout=5",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => true, // Required for Neon's PgBouncer transaction pooler
            PDO::ATTR_PERSISTENT         => false
        ]
    );

    // Ensure we are operating in the public schema (required for some connection pools like Neon)
    $pdo->exec("SET search_path TO public;");

} catch (PDOException $e) {
    // Don't die() — that kills PHP before Apache can respond to health checks
    // Instead serve a proper 503 so Railway health check gets a response
    $dbError = $e->getMessage();
    if (!defined('DB_ERROR')) define('DB_ERROR', $dbError);
    // Log the real error server-side
    error_log("Database Connection Error: " . $dbError);
}

// Session Management
// Security: Prevent browser caching of authenticated pages
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

if (session_status() === PHP_SESSION_NONE) {
    // Security: HttpOnly, proxy-aware Secure, and SameSite attributes
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => hsnmIsHttps(),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

/**
 * CSRF Protection
 */
function generateCsrfToken()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken($token)
{
    // Allow CLI scripts to bypass CSRF check
    if (php_sapi_name() === 'cli' || defined('TEST_MODE')) {
        return true;
    }

    return is_string($token)
        && $token !== ''
        && isset($_SESSION['csrf_token'])
        && is_string($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function getCsrfInput()
{
    $token = generateCsrfToken();
    return '<input type="hidden" name="csrf_token" value="' . $token . '">';
}

/**
 * Escape CSV field to prevent formula injection
 */
function escapeCsvField($field)
{
    if (empty($field))
        return '';
    $dangerous = ['=', '+', '-', '@'];
    if (in_array(substr($field, 0, 1), $dangerous)) {
        return "'" . $field;
    }
    return $field;
}

/**
 * Helper function to check login status
 */
function requireLogin()
{
    // Allow CLI scripts to bypass login check
    if (php_sapi_name() === 'cli' || defined('TEST_MODE')) {
        return;
    }

    if (!isset($_SESSION['user_id'])) {
        header("Location: " . BASE_URL . "/login");
        exit;
    }
}

function logAudit($pdo, $action, $details, $resource_type = 'system', $resource_id = null)
{
    try {
        $user_id = $_SESSION['user_id'] ?? null;
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

        $stmt = $pdo->prepare("INSERT INTO audit_logs (user_id, action_type, details, resource_type, resource_id, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
        $stmt->execute([$user_id, $action, $details, $resource_type, $resource_id, $ip]);
    } catch (Exception $e) {
        // Silent fail for logs
    }
}

/**
 * Parse and increment semantic patch version cleanly (e.g. "v1.15.6" or "1.15.6" -> "1.15.7").
 */
function hsnmIncrementPatchVersion(?string $lastVer): string
{
    $clean = ltrim(trim((string)$lastVer), "vV \t\r\n");
    if ($clean !== '' && preg_match('/^(\d+)\.(\d+)\.(\d+)/', $clean, $m)) {
        return $m[1] . '.' . $m[2] . '.' . ((int)$m[3] + 1);
    }
    return $clean !== '' ? ($clean . '.1') : '1.16.0';
}

/**
 * Fetch the latest formal version string stored in changelog (without leading 'v').
 */
function hsnmGetLatestVersion(PDO $pdo): ?string
{
    $stmt = $pdo->query("SELECT version FROM changelog WHERE version IS NOT NULL AND TRIM(version) != '' AND version NOT LIKE '%-scan%' ORDER BY id DESC LIMIT 1");
    $ver = $stmt ? trim((string)$stmt->fetchColumn()) : '';
    return $ver !== '' ? ltrim($ver, 'vV') : null;
}

/**
 * Scan core, module, and shared partial files for modifications and auto-bump patch version cleanly.
 */
function detectSystemChanges($pdo, bool $force = false): array
{
    static $ranThisRequest = false;
    if (!$pdo) return [];
    if ($ranThisRequest && !$force) return [];

    // Avoid scanning during AJAX/POST requests or rapid page hops unless forced (e.g. Changelog view)
    if (!$force) {
        if (PHP_SAPI === 'cli' || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') return [];
        if (isset($_GET['ajax']) || isset($_GET['ajax_search']) || isset($_GET['export'])) return [];
        if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['user_id'])) return [];
        if (!empty($_SESSION['hsnm_last_scan_ts']) && (time() - (int)$_SESSION['hsnm_last_scan_ts']) < 20) {
            return [];
        }
    }

    $ranThisRequest = true;
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['hsnm_last_scan_ts'] = time();
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS file_checksums (
            file_path  TEXT PRIMARY KEY,
            file_hash  TEXT NOT NULL,
            scanned_at TIMESTAMPTZ DEFAULT NOW()
        )
    ");

    $rawRoot = realpath(__DIR__);
    if (!$rawRoot) return [];
    $root = rtrim(str_replace('\\', '/', $rawRoot), '/');

    // Collect all tracked core, include, module, and partial files
    $track = [];
    foreach (['/config.php', '/index.php', '/login.php', '/sync_neon.php'] as $f) {
        if (is_file($root . $f)) $track[] = $root . $f;
    }
    foreach (array_merge(glob($root . '/includes/*.php') ?: [], glob($root . '/includes/*.js') ?: []) as $f) {
        if (is_file($f)) $track[] = $f;
    }
    foreach (glob($root . '/modules/*/*.php') ?: [] as $f) {
        if (is_file($f)) $track[] = $f;
    }
    $track = array_values(array_unique($track));

    $module_map = [
        'computers'           => 'Computer Inventory',
        'outsourced'          => 'Outsourced Computers',
        'jasmc_st'            => 'JASMC-ST (Sto. Tomas)',
        'jasmc_vt'            => 'JASMC-VT (Victoria Tarlac)',
        'doh_jbl_cmc'         => 'DOH-JBL-CMC',
        'assets'              => 'Asset Inventory',
        'maintenance'         => 'Preventive Maintenance',
        'ips'                 => 'IP Address Inventory',
        'ips_jasmc_st'        => 'IP Addresses (JASMC-ST)',
        'ips_jasmc_vt'        => 'IP Addresses (JASMC-VT)',
        'ips_doh_jbl_cmc'     => 'IP Addresses (DOH-JBL-CMC)',
        'ips_outsourced'      => 'IP Addresses (Outsourced)',
        'ips_dhcp'            => 'DHCP Computers',
        'firewall'            => 'Firewall Status',
        'office'              => 'MS Office Licenses',
        'printers'            => 'Printer Inventory',
        'routers'             => 'Router Inventory',
        'switches'            => 'Switch Inventory',
        'pabx'                => 'PABX Directory',
        'ics'                 => 'ICS Inventory',
        'ihoms_links'         => 'IS Links',
        'supervisor_approval' => 'Supervisor Approval',
        'trash'               => 'Trash',
        'changelog'           => 'Changelog',
        'reports'             => 'Reports',
        'queueing_tv'         => 'Queueing TV',
        'settings'            => 'Settings',
        'reconciliation'      => 'Reconciliation',
        'logs'                => 'Audit Logs',
        'audit_logs'          => 'Audit Logs',
    ];

    $is_baseline = ((int)$pdo->query("SELECT COUNT(*) FROM file_checksums")->fetchColumn() === 0);

    $upsert = $pdo->prepare("
        INSERT INTO file_checksums (file_path, file_hash, scanned_at)
        VALUES (?, ?, NOW())
        ON CONFLICT (file_path) DO UPDATE SET file_hash = EXCLUDED.file_hash, scanned_at = NOW()
    ");
    $get_hash    = $pdo->prepare("SELECT file_hash FROM file_checksums WHERE file_path = ?");
    $del_legacy  = $pdo->prepare("DELETE FROM file_checksums WHERE file_path = ?");

    $pendingChanges = [];

    foreach ($track as $abs) {
        if (!is_readable($abs)) continue;

        $absNorm = str_replace('\\', '/', $abs);
        $rel = strpos($absNorm, $root . '/') === 0
            ? substr($absNorm, strlen($root) + 1)
            : ltrim($absNorm, '/');
        $hash = md5_file($abs);
        if ($hash === false) continue;

        $parts = explode('/', $rel);
        $area  = 'System Core';
        $type  = 'enhancement';

        if (count($parts) >= 3 && $parts[0] === 'modules') {
            $mk   = $parts[1];
            $base = basename($rel);
            $area = $module_map[$mk] ?? ucwords(str_replace('_', ' ', $mk));
            if ($base !== 'index.php') {
                $area .= ' (' . pathinfo($base, PATHINFO_FILENAME) . ')';
            }
        } elseif ($parts[0] === 'config.php') {
            $area = 'System Configuration';
            $type = 'refactor';
        } elseif ($parts[0] === 'includes') {
            $area = 'System Core (' . basename($rel) . ')';
        } elseif (in_array($parts[0], ['index.php', 'login.php', 'sync_neon.php'], true)) {
            $area = 'System Core (' . $parts[0] . ')';
        }

        $get_hash->execute([$rel]);
        $row = $get_hash->fetch();

        // Migrate legacy Windows/absolute paths stored prior to normalization fix
        if (!$row && $absNorm !== $rel) {
            $get_hash->execute([$absNorm]);
            $legacyRow = $get_hash->fetch();
            if ($legacyRow) {
                $row = $legacyRow;
                $del_legacy->execute([$absNorm]);
                if ($legacyRow['file_hash'] === $hash) {
                    $upsert->execute([$rel, $hash]);
                    continue;
                }
            }
        }

        if (!$row) {
            $upsert->execute([$rel, $hash]);
            if ($is_baseline) continue;
            $pendingChanges[] = [
                'type'  => 'feature',
                'area'  => $area,
                'title' => "New Module/File Added: {$area}",
                'desc'  => "Added {$area}. File: {$rel}",
                'rel'   => $rel,
            ];
        } elseif ($row['file_hash'] !== $hash) {
            $upsert->execute([$rel, $hash]);
            $pendingChanges[] = [
                'type'  => $type,
                'area'  => $area,
                'title' => "Updated: {$area}",
                'desc'  => "Code changes detected in {$area}. File: {$rel}",
                'rel'   => $rel,
            ];
        }
    }

    if ($is_baseline || empty($pendingChanges)) {
        return [];
    }

    // Increment patch version once cleanly for this detected batch of system changes
    $next_version = hsnmIncrementPatchVersion(hsnmGetLatestVersion($pdo));
    $dup_check = $pdo->prepare("SELECT id FROM changelog WHERE title = ? AND module = ? AND change_date = CURRENT_DATE AND version = ? LIMIT 1");
    $ins_log   = $pdo->prepare("INSERT INTO changelog (version, change_type, module, title, description, change_date) VALUES (?, ?, ?, ?, ?, CURRENT_DATE)");

    $detected = [];

    if (count($pendingChanges) > 3) {
        $areas = array_values(array_unique(array_map(fn($c) => $c['area'], $pendingChanges)));
        $preview = implode(', ', array_slice($areas, 0, 8));
        if (count($areas) > 8) {
            $preview .= ', and ' . (count($areas) - 8) . ' more';
        }
        $title = 'Core System & Module Update';
        $desc  = 'Detected ' . count($pendingChanges) . ' updated core/module/partial file(s) across ' . $preview . '.';
        $dup_check->execute([$title, 'System Core', $next_version]);
        if (!$dup_check->fetch()) {
            $ins_log->execute([$next_version, 'enhancement', 'System Core', $title, $desc]);
            $detected[] = ['type' => 'enhancement', 'area' => 'System Core', 'title' => $title, 'version' => $next_version];
        }
    } else {
        foreach ($pendingChanges as $ch) {
            $dup_check->execute([$ch['title'], $ch['area'], $next_version]);
            if ($dup_check->fetch()) continue;
            $ins_log->execute([$next_version, $ch['type'], $ch['area'], $ch['title'], $ch['desc']]);
            $detected[] = ['type' => $ch['type'], 'area' => $ch['area'], 'title' => $ch['title'], 'version' => $next_version];
        }
    }

    return $detected;
}

/**
 * Auto-log a changelog entry from any module action.
 * Increments patch version automatically.
 */
function logChangelog($pdo, $change_type, $module, $title, $description = '')
{
    try {
        $last_ver = hsnmGetLatestVersion($pdo);
        $version  = hsnmIncrementPatchVersion($last_ver);

        // Skip duplicate title on same day
        $check = $pdo->prepare("SELECT id FROM changelog WHERE title = ? AND change_date = CURRENT_DATE");
        $check->execute([$title]);
        if ($check->fetch()) {
            return; // Silently skip
        }

        $stmt = $pdo->prepare("INSERT INTO changelog (version, change_date, change_type, module, title, description) VALUES (?, CURRENT_DATE, ?, ?, ?, ?)");
        $stmt->execute([$version, $change_type, $module, $title, $description]);
    } catch (Exception $e) {
        // Silent fail — changelog should never break main operations
    }
}

/**
 * Get the latest application version from changelog
 */
function getAppVersion($pdo)
{
    try {
        detectSystemChanges($pdo, false);
        $ver = hsnmGetLatestVersion($pdo);
        if (!empty($ver)) {
            return str_starts_with($ver, 'v') ? $ver : 'v' . $ver;
        }
        return 'v1.16.0'; // Fallback current version
    } catch (Exception $e) {
        return 'v1.16.0'; // Fallback version
    }
}

/**
 * Automatically synchronize a computer workstation record to the asset registry
 */
function syncComputerToAsset($pdo, $computer_id)
{
    if (!$computer_id) return;
    try {
        $stmt = $pdo->prepare("
            INSERT INTO assets (
                control_id, department, end_user, source, mr_ics,
                brand_model, serial_number, processor, memory, storage,
                monitor, monitor_sn, printer, printer_sn, ups_avr, ups_avr_sn,
                keyboard_mouse, os_version, os_licensed, ip_address, mac_address,
                ms_office, ms_office_licensed, antivirus, scan_date,
                status, remarks, encoded_by, created_at, updated_at
            )
            SELECT 
                COALESCE(NULLIF(TRIM(c.control_number), ''), 'JBL-TEMP-' || c.id) AS control_id,
                c.department,
                c.end_user,
                'Purchased' AS source,
                c.mr_par AS mr_ics,
                c.system_unit AS brand_model,
                c.system_unit_sn AS serial_number,
                c.processor,
                c.memory,
                c.storage,
                c.monitor,
                c.monitor_sn,
                c.printer,
                c.printer_sn,
                c.avr_ups AS ups_avr,
                c.avr_ups_sn AS ups_avr_sn,
                TRIM(CONCAT_WS(' / ', NULLIF(c.keyboard, ''), NULLIF(c.mouse, ''))) AS keyboard_mouse,
                c.os AS os_version,
                (c.license = 'Y') AS os_licensed,
                c.ip_address,
                c.mac_address,
                c.microsoft_office AS ms_office,
                (c.microsoft_office IS NOT NULL AND c.microsoft_office != '' AND c.microsoft_office NOT ILIKE '%N/A%') AS ms_office_licensed,
                CASE WHEN c.endpoint_secure ILIKE 'Y%' THEN 'Athena EPP' ELSE 'Windows Defender' END AS antivirus,
                c.remarks_date AS scan_date,
                CASE 
                    WHEN c.status = 'Condemned' THEN 'Retired'
                    WHEN c.status = 'Transferred' THEN 'Maintenance'
                    WHEN c.status = 'Maintenance' THEN 'Maintenance'
                    ELSE 'Active'
                END AS status,
                c.remarks,
                c.encoded_by,
                c.created_at,
                c.updated_at
            FROM computers c
            WHERE c.id = ?
            ON CONFLICT (control_id) DO UPDATE SET
                department = EXCLUDED.department,
                end_user = EXCLUDED.end_user,
                mr_ics = EXCLUDED.mr_ics,
                brand_model = EXCLUDED.brand_model,
                serial_number = EXCLUDED.serial_number,
                processor = EXCLUDED.processor,
                memory = EXCLUDED.memory,
                storage = EXCLUDED.storage,
                monitor = EXCLUDED.monitor,
                monitor_sn = EXCLUDED.monitor_sn,
                printer = EXCLUDED.printer,
                printer_sn = EXCLUDED.printer_sn,
                ups_avr = EXCLUDED.ups_avr,
                ups_avr_sn = EXCLUDED.ups_avr_sn,
                keyboard_mouse = EXCLUDED.keyboard_mouse,
                os_version = EXCLUDED.os_version,
                os_licensed = EXCLUDED.os_licensed,
                ip_address = EXCLUDED.ip_address,
                mac_address = EXCLUDED.mac_address,
                ms_office = EXCLUDED.ms_office,
                ms_office_licensed = EXCLUDED.ms_office_licensed,
                antivirus = EXCLUDED.antivirus,
                scan_date = EXCLUDED.scan_date,
                status = EXCLUDED.status,
                remarks = EXCLUDED.remarks,
                encoded_by = EXCLUDED.encoded_by,
                updated_at = NOW()
        ");
        $stmt->execute([$computer_id]);
    } catch (Exception $e) {
        error_log("syncComputerToAsset Error: " . $e->getMessage());
    }
}

/**
 * Automatically synchronize computer IP & MAC address to the IP Address module (ips table).
 * Ensures status is set to 'active', updates workstation details and location,
 * and releases any previous IP if changed.
 */
/**
 * Release an IP address in the IP module:
 * Status becomes 'available', type becomes 'Other', and all other attributes are set to blank/NULL.
 */
function releaseComputerIpInIpModule($pdo, $ip, $control_number = null)
{
    $clean_ip = trim((string)$ip);
    if (empty($clean_ip) || !filter_var($clean_ip, FILTER_VALIDATE_IP)) {
        return;
    }
    try {
        $stmt = $pdo->prepare("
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
            WHERE ip_address = ?
        ");
        $stmt->execute([$clean_ip]);
        $ctrl_txt = $control_number ? " for Control #: " . trim((string)$control_number) : "";
        logAudit($pdo, 'release_ip', "Released IP $clean_ip (status: available, type: Other, fields cleared)$ctrl_txt", 'ip');
    } catch (Exception $e) {
        error_log("releaseComputerIpInIpModule error for IP $clean_ip: " . $e->getMessage());
    }
}

/**
 * Automatically update or transfer IP Address data in the IP Address module (ips table):
 * - If IP address is changed:
 *   Transfers original data (MAC Address, HOSTNAME, CONTROL NUMBER, LOCATION, OM) to the new IP address.
 *   Sets new IP status to 'active' (device_type: Workstation).
 *   Resets the previous IP address so only its IP address remains, status = 'available', type = 'Other', and the rest blank/NULL.
 * - If MAC address is changed on the same IP address:
 *   Updates MAC address and ensures status is 'active'.
 */
function syncComputerIpToIpModule($pdo, $ip, $mac, $control_number, $location = '', $department = '', $old_ip = null)
{
    $clean_ip   = trim((string)$ip);
    $clean_mac  = strtoupper(str_replace(':', '-', trim((string)$mac)));
    $clean_ctrl = trim((string)$control_number);
    $clean_loc  = trim((string)$location);
    $clean_dept = trim((string)$department);
    $clean_old_ip = !empty($old_ip) ? trim((string)$old_ip) : '';

    // If old_ip wasn't explicitly passed, check if this control_number is currently assigned to an IP in `ips`
    if (empty($clean_old_ip) && !empty($clean_ctrl)) {
        try {
            $find_old_stmt = $pdo->prepare("SELECT ip_address FROM ips WHERE control_number = ? AND ip_address != ? LIMIT 1");
            $find_old_stmt->execute([$clean_ctrl, $clean_ip]);
            $found_old = $find_old_stmt->fetchColumn();
            if ($found_old && filter_var($found_old, FILTER_VALIDATE_IP)) {
                $clean_old_ip = $found_old;
            }
        } catch (Exception $e_find) {}
    }

    $orig_data = null;

    // ── 1. If previous IP existed and is different from new IP, transfer data and release old IP ──
    if (!empty($clean_old_ip) && $clean_old_ip !== $clean_ip && filter_var($clean_old_ip, FILTER_VALIDATE_IP)) {
        try {
            // Fetch original data of old IP from ips table before clearing
            $orig_stmt = $pdo->prepare("SELECT * FROM ips WHERE ip_address = ? LIMIT 1");
            $orig_stmt->execute([$clean_old_ip]);
            $orig_data = $orig_stmt->fetch(PDO::FETCH_ASSOC);

            // Release previous IP: only keep IP, status = 'available', type = 'Other', rest blank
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
                WHERE ip_address = ?
            ");
            $rel_stmt->execute([$clean_old_ip]);
            logAudit($pdo, 'release_ip', "Released previous IP $clean_old_ip (status: available, type: Other, fields cleared) transferred to $clean_ip for Control #: $clean_ctrl", 'ip');
        } catch (Exception $e_rel) {
            error_log("Failed to release old IP $clean_old_ip: " . $e_rel->getMessage());
        }
    }

    // Also check if any other IP in `ips` was holding this control_number
    if (!empty($clean_ctrl)) {
        try {
            $other_stmt = $pdo->prepare("SELECT * FROM ips WHERE control_number = ? AND ip_address != ?");
            $other_stmt->execute([$clean_ctrl, $clean_ip]);
            $other_ips = $other_stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($other_ips as $oip) {
                if (empty($orig_data)) {
                    $orig_data = $oip;
                }
                $pdo->prepare("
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
                    WHERE ip_address = ?
                ")->execute([$oip['ip_address']]);
                logAudit($pdo, 'release_ip', "Released conflicting previous IP {$oip['ip_address']} (status: available, type: Other, fields cleared) for Control #: $clean_ctrl", 'ip');
            }
        } catch (Exception $e_other) {}
    }

    // Only process valid IPv4/IPv6 addresses for the new IP
    if (empty($clean_ip) || !filter_var($clean_ip, FILTER_VALIDATE_IP)) {
        return;
    }

    // ── 2. Transfer original data to the new IP ──
    // MAC Address, HOSTNAME, CONTROL NUMBER, LOCATION, OM
    $trans_mac      = !empty($clean_mac) ? $clean_mac : ($orig_data['mac_address'] ?? '');
    $trans_hostname = !empty($orig_data['hostname']) ? $orig_data['hostname'] : '';
    $trans_ctrl     = !empty($clean_ctrl) ? $clean_ctrl : ($orig_data['control_number'] ?? '');
    $trans_loc      = !empty($clean_loc) ? $clean_loc : ($orig_data['location'] ?? '');
    $trans_om       = !empty($orig_data['om_name']) ? $orig_data['om_name'] : '';
    $trans_dept     = !empty($clean_dept) ? $clean_dept : ($orig_data['department'] ?? '');

    try {
        // ONLY update if this IP address exists in the pre-defined 2,032 IP pool!
        // NEVER insert new lines into the ips table.
        $check_stmt = $pdo->prepare("SELECT id FROM ips WHERE ip_address = ? LIMIT 1");
        $check_stmt->execute([$clean_ip]);
        $existing_ip_id = $check_stmt->fetchColumn();

        if ($existing_ip_id) {
            $update = $pdo->prepare("
                UPDATE ips SET
                    mac_address    = CASE WHEN :mac != '' THEN :mac ELSE ips.mac_address END,
                    hostname       = CASE WHEN :hostname != '' THEN :hostname ELSE ips.hostname END,
                    control_number = CASE WHEN :ctrl != '' THEN :ctrl ELSE ips.control_number END,
                    location       = CASE WHEN :loc != '' THEN :loc ELSE ips.location END,
                    om_name        = CASE WHEN :om_name != '' THEN :om_name ELSE ips.om_name END,
                    department     = CASE WHEN :dept != '' THEN :dept ELSE ips.department END,
                    status         = 'active',
                    device_type    = 'Workstation',
                    last_seen      = NOW()
                WHERE id = :id
            ");

            $update->execute([
                ':id'        => $existing_ip_id,
                ':mac'       => $trans_mac,
                ':hostname'  => $trans_hostname,
                ':ctrl'      => $trans_ctrl,
                ':loc'       => $trans_loc,
                ':om_name'   => $trans_om,
                ':dept'      => $trans_dept,
            ]);

            logAudit($pdo, 'sync_ip', "Updated existing IP $clean_ip (ID: $existing_ip_id, MAC: $trans_mac, Hostname: $trans_hostname, Ctrl: $trans_ctrl, Loc: $trans_loc, OM: $trans_om, Status: active, Type: Workstation)", 'ip');
        } else {
            // IP address does not exist in the 2,032 IP inventory pool: DO NOT insert!
            logAudit($pdo, 'sync_ip_skip', "IP $clean_ip not found in 2,032 IP pool for Control #: $clean_ctrl. Skipped inserting new line.", 'ip');
        }
    } catch (Exception $e) {
        error_log("syncComputerIpToIpModule error for IP $clean_ip: " . $e->getMessage());
    }
}

/**
 * Sync Satellite Computer IP to its corresponding Satellite IP Address Table
 * Satellite slug: 'jasmc_st', 'jasmc_vt', or 'doh_jbl_cmc'
 * Target table: ips_jasmc_st, ips_jasmc_vt, ips_doh_jbl_cmc
 */
function syncSatelliteComputerIpToIpModule($pdo, $satellite_slug, $ip, $mac, $control_number, $location = '', $department = '', $old_ip = null, $end_user = null)
{
    $table = "ips_" . $satellite_slug;
    $valid_tables = ['ips_jasmc_st', 'ips_jasmc_vt', 'ips_doh_jbl_cmc'];
    if (!in_array($table, $valid_tables)) {
        return;
    }

    $clean_ip   = trim((string)$ip);
    $clean_mac  = strtoupper(str_replace(':', '-', trim((string)$mac)));
    $clean_ctrl = trim((string)$control_number);
    $clean_loc  = trim((string)$location);
    $clean_dept = trim((string)$department);
    $clean_user = trim((string)$end_user);
    $clean_old_ip = !empty($old_ip) ? trim((string)$old_ip) : '';

    // If old_ip not explicitly passed, check if control_number has an existing IP in the satellite table
    if (empty($clean_old_ip) && !empty($clean_ctrl)) {
        try {
            $stmt = $pdo->prepare("SELECT ip_address FROM $table WHERE control_number = ? AND ip_address != ? LIMIT 1");
            $stmt->execute([$clean_ctrl, $clean_ip]);
            $found_old = $stmt->fetchColumn();
            if ($found_old && filter_var($found_old, FILTER_VALIDATE_IP)) {
                $clean_old_ip = $found_old;
            }
        } catch (Exception $e) {}
    }

    // 1. If old IP changed, release old IP in satellite table
    if (!empty($clean_old_ip) && $clean_old_ip !== $clean_ip && filter_var($clean_old_ip, FILTER_VALIDATE_IP)) {
        try {
            $rel = $pdo->prepare("
                UPDATE $table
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
                WHERE ip_address = ?
            ");
            $rel->execute([$clean_old_ip]);
            logAudit($pdo, 'release_satellite_ip', "[$satellite_slug] Released previous IP $clean_old_ip for Control #: $clean_ctrl", 'satellite_ip');
        } catch (Exception $e) {
            error_log("Failed to release old satellite IP $clean_old_ip: " . $e->getMessage());
        }
    }

    // Release any other row in this satellite holding the control_number
    if (!empty($clean_ctrl)) {
        try {
            $rel_other = $pdo->prepare("
                UPDATE $table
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
                WHERE control_number = ? AND ip_address != ?
            ");
            $rel_other->execute([$clean_ctrl, $clean_ip]);
        } catch (Exception $e) {}
    }

    if (empty($clean_ip) || !filter_var($clean_ip, FILTER_VALIDATE_IP)) {
        return;
    }

    // 2. Insert or update in satellite IP table
    try {
        $check = $pdo->prepare("SELECT id FROM $table WHERE ip_address = ? LIMIT 1");
        $check->execute([$clean_ip]);
        $existing_id = $check->fetchColumn();

        if ($existing_id) {
            $up = $pdo->prepare("
                UPDATE $table SET
                    mac_address    = CASE WHEN :mac != '' THEN :mac ELSE mac_address END,
                    control_number = CASE WHEN :ctrl != '' THEN :ctrl ELSE control_number END,
                    location       = CASE WHEN :loc != '' THEN :loc ELSE location END,
                    om_name        = CASE WHEN :om != '' THEN :om ELSE om_name END,
                    department     = CASE WHEN :dept != '' THEN :dept ELSE department END,
                    status         = 'active',
                    device_type    = 'Workstation',
                    last_seen      = NOW()
                WHERE id = :id
            ");
            $up->execute([
                ':id'   => $existing_id,
                ':mac'  => $clean_mac,
                ':ctrl' => $clean_ctrl,
                ':loc'  => $clean_loc,
                ':om'   => $clean_user,
                ':dept' => $clean_dept
            ]);
            logAudit($pdo, 'sync_satellite_ip', "[$satellite_slug] Updated existing IP $clean_ip for Control #: $clean_ctrl", 'satellite_ip');
        } else {
            $ins = $pdo->prepare("
                INSERT INTO $table (
                    ip_address, mac_address, control_number, location, om_name, department, status, device_type, last_seen
                ) VALUES (
                    :ip, :mac, :ctrl, :loc, :om, :dept, 'active', 'Workstation', NOW()
                )
            ");
            $ins->execute([
                ':ip'   => $clean_ip,
                ':mac'  => $clean_mac,
                ':ctrl' => $clean_ctrl,
                ':loc'  => $clean_loc,
                ':om'   => $clean_user,
                ':dept' => $clean_dept
            ]);
            logAudit($pdo, 'sync_satellite_ip', "[$satellite_slug] Inserted new IP $clean_ip for Control #: $clean_ctrl", 'satellite_ip');
        }
    } catch (Exception $e) {
        error_log("syncSatelliteComputerIpToIpModule error for IP $clean_ip in $table: " . $e->getMessage());
    }
}

/**
 * Release Satellite Computer IP
 */
function releaseSatelliteComputerIp($pdo, $satellite_slug, $control_number, $ip = null)
{
    $table = "ips_" . $satellite_slug;
    $valid_tables = ['ips_jasmc_st', 'ips_jasmc_vt', 'ips_doh_jbl_cmc'];
    if (!in_array($table, $valid_tables)) {
        return;
    }
    try {
        if (!empty($ip)) {
            $stmt = $pdo->prepare("UPDATE $table SET status = 'available', device_type = 'Other', mac_address = NULL, hostname = NULL, control_number = NULL, location = NULL, om_name = NULL, department = NULL, description = NULL, remarks = NULL, last_seen = NOW() WHERE ip_address = ?");
            $stmt->execute([$ip]);
        } elseif (!empty($control_number)) {
            $stmt = $pdo->prepare("UPDATE $table SET status = 'available', device_type = 'Other', mac_address = NULL, hostname = NULL, control_number = NULL, location = NULL, om_name = NULL, department = NULL, description = NULL, remarks = NULL, last_seen = NOW() WHERE control_number = ?");
            $stmt->execute([$control_number]);
        }
    } catch (Exception $e) {}
}

/**
 * Common Status Color Helpers
 */
// Routers & Switches
function getStatusColor($status)
{
    switch (strtolower($status)) {
        case 'active':
            return 'text-[#10b981]';
        case 'maintenance':
            return 'text-[#fbbf24]';
        case 'inactive':
            return 'text-slate-500';
        default:
            return 'text-slate-400';
    }
}
function getStatusDotClass($status)
{
    switch (strtolower($status)) {
        case 'active':
            return 'bg-[#10b981] shadow-lg shadow-[#10b981]/50';
        case 'maintenance':
            return 'bg-[#fbbf24] shadow-lg shadow-[#fbbf24]/50';
        case 'inactive':
            return 'bg-slate-500';
        default:
            return 'bg-slate-400';
    }
}

// Switches (Aliases for compatibility)
function getSwitchStatusColor($status)
{
    return getStatusColor($status);
}
function getSwitchStatusDotClass($status)
{
    return getStatusDotClass($status);
}

// IP Addresses
function getIpStatusColor($status)
{
    switch (strtolower($status)) {
        case 'active':
            return 'text-[#10b981]';
        case 'reserved':
            return 'text-blue-500';
        case 'offline':
            return 'text-slate-500';
        case 'available':
            return 'text-cyan-400';
        case 'conflict':
            return 'text-[#fa6238]'; // legacy fallback
        default:
            return 'text-slate-400';
    }
}
function getIpDotClass($status)
{
    switch (strtolower($status)) {
        case 'active':
            return 'bg-[#10b981] shadow-lg shadow-[#10b981]/50';
        case 'reserved':
            return 'bg-blue-500';
        case 'offline':
            return 'bg-slate-500';
        case 'available':
            return 'bg-cyan-400';
        case 'conflict':
            return 'bg-[#fa6238] animate-pulse'; // legacy fallback
        default:
            return 'bg-slate-400';
    }
}

/**
 * Check User Module Access (fail-closed for non-admin accounts, with sub-module inheritance)
 */
function canAccessModule($module)
{
    if (!isset($_SESSION['user_id'])) {
        return false;
    }

    $role = $_SESSION['role'] ?? 'viewer';

    // Role-gated system modules
    if ($module === 'settings') {
        return $role === 'admin';
    }
    if ($module === 'supervisor_approval') {
        return in_array($role, ['admin', 'supervisor'], true);
    }
    if ($module === 'trash') {
        if (!in_array($role, ['admin', 'editor'], true)) {
            return false;
        }
        if ($role === 'admin') {
            return true;
        }
    }
    if ($module === 'logs' && $role === 'viewer') {
        return false;
    }

    if ($role === 'admin') {
        return true;
    }

    if (!isset($_SESSION['module_access']) || $_SESSION['module_access'] === null || $_SESSION['module_access'] === '') {
        return false;
    }

    $allowed_modules = json_decode((string)$_SESSION['module_access'], true);
    if (!is_array($allowed_modules)) {
        return false;
    }

    if (in_array($module, $allowed_modules, true)) {
        return true;
    }

    // Sub-modules inherit access from their parent module in Settings
    $ip_submodules = ['ips_dhcp', 'ips_outsourced', 'ips_jasmc_st', 'ips_jasmc_vt', 'ips_doh_jbl_cmc'];
    if (in_array($module, $ip_submodules, true)) {
        return in_array('ips', $allowed_modules, true);
    }

    $computer_submodules = ['assets', 'maintenance', 'outsourced', 'jasmc_st', 'jasmc_vt', 'doh_jbl_cmc', 'trash'];
    if (in_array($module, $computer_submodules, true)) {
        return in_array('computers', $allowed_modules, true);
    }

    return false;
}

/**
 * Detect whether the current request expects a JSON response.
 */
function hsnmIsJsonRequest(): bool
{
    return isset($_GET['ajax'])
        || isset($_GET['ajax_ping'])
        || isset($_GET['ajax_search'])
        || isset($_POST['ajax'])
        || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (isset($_SERVER['HTTP_ACCEPT']) && stripos((string)$_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
}

/**
 * Deny request with 403 JSON or redirect to dashboard.
 */
function hsnmDenyAccess(string $message = 'Access denied. Insufficient permissions.'): void
{
    http_response_code(403);
    if (hsnmIsJsonRequest()) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'success' => false, 'error' => $message, 'message' => $message]);
        exit;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        die(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
    }
    header("Location: " . BASE_URL . "/index");
    exit;
}

/**
 * Enforce module access, optional role allowlist, and read-only restriction for 'viewer' accounts.
 */
function requireModuleAccess(string $module, ?array $allowedRoles = null, bool $blockViewerMutations = true): void
{
    if (php_sapi_name() === 'cli' || defined('TEST_MODE')) {
        return;
    }
    requireLogin();

    if ($allowedRoles !== null) {
        $role = $_SESSION['role'] ?? 'viewer';
        if (!in_array($role, $allowedRoles, true)) {
            hsnmDenyAccess('Access denied for your current role.');
        }
    }

    if (!canAccessModule($module)) {
        hsnmDenyAccess('You do not have access to this module.');
    }

    if ($blockViewerMutations && (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' || isset($_GET['ajax_ping']))) {
        requireRole(['admin', 'supervisor', 'editor'], 'Read-only viewer accounts cannot modify records or trigger active scans.');
    }
}

/**
 * Enforce role requirement on the current request (especially mutating POST actions or credential exports).
 */
function requireRole(array $allowedRoles, string $message = 'Read-only accounts cannot perform this action.'): void
{
    if (php_sapi_name() === 'cli' || defined('TEST_MODE')) {
        return;
    }
    requireLogin();
    $role = $_SESSION['role'] ?? 'viewer';
    if (!in_array($role, $allowedRoles, true)) {
        hsnmDenyAccess($message);
    }
}

/**
 * Validate HTTP/HTTPS URL to block javascript: / data: / vbscript: XSS URIs.
 */
function isValidHttpUrl(string $url): bool
{
    $trimmed = trim($url);
    if ($trimmed === '' || !preg_match('/^https?:\/\//i', $trimmed)) {
        return false;
    }
    return filter_var($trimmed, FILTER_VALIDATE_URL) !== false;
}

/**
 * Return safe escaped href attribute value (blocks javascript:/data: schemes even for legacy DB rows).
 */
function safeHref(?string $url): string
{
    $trimmed = trim((string)$url);
    if (!isValidHttpUrl($trimmed)) {
        return '#';
    }
    return htmlspecialchars($trimmed, ENT_QUOTES, 'UTF-8');
}

/**
 * Log internal exception server-side and return a generic user-safe message without SQL/PDO internals.
 */
function hsnmSafeError(Throwable $e, string $context = 'Operation failed'): string
{
    error_log("[HSNM] {$context}: " . $e->getMessage());
    return $context . '. Please check your input or contact the system administrator.';
}

/**
 * Validate password complexity for new/reset accounts.
 * Returns null if valid, or a human-readable requirement error string.
 */
function validatePasswordStrength(string $password): ?string
{
    if (strlen($password) < 10) {
        return 'Password must be at least 10 characters long.';
    }
    if (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9\W_]/', $password)) {
        return 'Password must include uppercase, lowercase, and at least one number or symbol.';
    }
    return null;
}

/**
 * Encode data safely for use inside an HTML-quoted onclick/attribute JS call.
 */
function hsnmJsonAttr($data): string
{
    $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
    return htmlspecialchars($json !== false ? $json : 'null', ENT_QUOTES, 'UTF-8');
}

/**
 * Built-in baseline list of hospital control number prefixes.
 */
function getBaseControlNumberPrefixes(): array
{
    return [
        'JBL-ACCT-PC','JBL-AHPS-PC','JBL-BAC-PC','JBL-BHO-PC','JBL-BILL-PC',
        'JBL-BUDG-PC','JBL-CAO-PC','JBL-CAS-PC','JBL-CHEMO-PC','JBL-CMC-PC',
        'JBL-COA-PC','JBL-COMPS-PC','JBL-CSR-PC','JBL-DCC-PC','JBL-DEN-PC',
        'JBL-DOTS-PC','JBL-EHWC-PC','JBL-EMD-PC','JBL-ENGR-PC','JBL-FIN-PC',
        'JBL-HEMS-PC','JBL-HIMS-PC','JBL-HKL-PC','JBL-HR-PC','JBL-ICC-PC',
        'JBL-IHO-PC','JBL-ISO-PC','JBL-LAB-PC','JBL-MCC-PC','JBL-MHU-PC',
        'JBL-MMU-PC','JBL-MPL-PC','JBL-MSW-PC','JBL-NDT-PC','JBL-OBM-PC',
        'JBL-OPD-PC','JBL-OPHTHA-PC','JBL-ORTHO-PC','JBL-OS-HS-PC','JBL-OS-RAD-PC',
        'JBL-OSM-PC','JBL-PACD-PC','JBL-PETRO-PC','JBL-PHAR-PC','JBL-PHU-PC',
        'JBL-PLAN-PC','JBL-PMR-PC','JBL-PROC-PC','JBL-PWARD-PC','JBL-RAD-PC',
        'JBL-RUM-PC','JBL-SURG-PC','JBL-TRAUMA-PC',
    ];
}

/**
 * Extract a clean uppercase control number prefix (e.g. "JBL-OS-OPH-PC003" -> "JBL-OS-OPH-PC").
 * Returns null if the input does not match a valid hyphenated prefix pattern.
 */
function extractControlNumberPrefix(string $value, bool $allowBarePrefix = false): ?string
{
    $cn = strtoupper(trim($value));
    if ($cn === '') {
        return null;
    }

    if (preg_match('/^(.*?)(\d+)$/', $cn, $m)) {
        $candidate = rtrim($m[1]);
    } elseif ($allowBarePrefix) {
        $candidate = $cn;
    } else {
        return null;
    }

    // Must be hyphenated alphanumeric prefix ending in a letter or hyphen (no spaces/punctuation)
    if (!preg_match('/^[A-Z0-9]+(?:-[A-Z0-9]+)+-?$/', $candidate)) {
        return null;
    }
    if (!preg_match('/[A-Z]/', $candidate)) {
        return null;
    }

    return $candidate;
}

/**
 * Return the full sorted list of control number prefixes by combining:
 * 1) Base built-in prefixes
 * 2) Persisted custom prefixes from settings ('control_number_prefixes')
 * 3) Prefixes auto-detected from active computers and pending_computers
 */
function getControlNumberPrefixes(PDO $pdo): array
{
    $map = [];
    foreach (getBaseControlNumberPrefixes() as $p) {
        $u = strtoupper(trim($p));
        if ($u !== '') {
            $map[$u] = true;
        }
    }

    // Saved custom prefixes in settings
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'control_number_prefixes' LIMIT 1");
        $stmt->execute();
        $json = $stmt->fetchColumn();
        if ($json) {
            $saved = json_decode($json, true);
            if (is_array($saved)) {
                foreach ($saved as $p) {
                    $pfx = extractControlNumberPrefix((string)$p, true);
                    if ($pfx !== null) {
                        $map[$pfx] = true;
                    }
                }
            }
        }
    } catch (Exception $e) {}

    // Auto-detect prefixes from active computers
    try {
        $stmt = $pdo->query("SELECT DISTINCT control_number FROM computers WHERE deleted_at IS NULL AND control_number IS NOT NULL AND TRIM(control_number) != ''");
        while ($cn = $stmt->fetchColumn()) {
            $pfx = extractControlNumberPrefix((string)$cn, false);
            if ($pfx !== null) {
                $map[$pfx] = true;
            }
        }
    } catch (Exception $e) {}

    // Auto-detect prefixes from pending_computers (Pending or Approved)
    try {
        $stmt = $pdo->query("SELECT DISTINCT control_number FROM pending_computers WHERE approval_status IN ('Pending', 'Approved') AND control_number IS NOT NULL AND TRIM(control_number) != ''");
        while ($cn = $stmt->fetchColumn()) {
            $pfx = extractControlNumberPrefix((string)$cn, false);
            if ($pfx !== null) {
                $map[$pfx] = true;
            }
        }
    } catch (Exception $e) {}

    $list = array_keys($map);
    sort($list, SORT_STRING);
    return $list;
}

/**
 * Detect prefix from a control number (or bare prefix) and persist it into settings
 * if not yet present in the prefix list. Returns the newly added prefix, or null.
 */
function registerControlNumberPrefixIfNew(PDO $pdo, string $value, bool $allowBarePrefix = false): ?string
{
    $pfx = extractControlNumberPrefix($value, $allowBarePrefix);
    if ($pfx === null) {
        return null;
    }

    $existing = getControlNumberPrefixes($pdo);
    if (in_array($pfx, $existing, true)) {
        return null;
    }

    // Load current custom list from settings, append, deduplicate, and upsert
    $custom = [];
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'control_number_prefixes' LIMIT 1");
        $stmt->execute();
        $json = $stmt->fetchColumn();
        if ($json) {
            $decoded = json_decode($json, true);
            if (is_array($decoded)) {
                $custom = $decoded;
            }
        }
    } catch (Exception $e) {}

    if (!in_array($pfx, $custom, true)) {
        $custom[] = $pfx;
        sort($custom, SORT_STRING);
        try {
            $upd = $pdo->prepare("
                INSERT INTO settings (setting_key, setting_value, description, updated_at)
                VALUES ('control_number_prefixes', ?, 'Auto-detected and custom computer control number prefixes', NOW())
                ON CONFLICT (setting_key) DO UPDATE
                    SET setting_value = EXCLUDED.setting_value,
                        updated_at = NOW()
            ");
            $upd->execute([json_encode(array_values(array_unique($custom)))]);
        } catch (Exception $e) {
            return null;
        }
    }

    return $pfx;
}

/**
 * Check for duplicate Control Number, IP Address, and MAC Address across BOTH
 * active computers (deleted_at IS NULL) and pending_computers (approval_status = 'Pending').
 * Returns array of human-readable duplicate error messages.
 */
function checkDuplicateComputerFields(
    PDO $pdo,
    string $control_number,
    string $ip = '',
    string $mac = '',
    int $exclude_computer_id = 0,
    int $exclude_pending_id = 0
): array {
    $dups = [];
    $cn_norm  = strtoupper(trim($control_number));
    $ip_trim  = trim($ip);
    $mac_norm = strtoupper(str_replace(':', '-', trim($mac)));

    // 1. Control Number (case-insensitive, trimmed)
    if ($cn_norm !== '') {
        $sql = "SELECT id, end_user, department FROM computers WHERE UPPER(TRIM(control_number)) = ? AND deleted_at IS NULL";
        $params = [$cn_norm];
        if ($exclude_computer_id > 0) {
            $sql .= " AND id != ?";
            $params[] = $exclude_computer_id;
        }
        $sql .= " LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if ($existing = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $who = trim((string)$existing['end_user']) !== '' ? $existing['end_user'] : ($existing['department'] ?? 'Inventory');
            $dups[] = "Control Number '$cn_norm' (already exists in Inventory — $who)";
        } else {
            // Also check pending_computers queue so the same control # cannot be submitted twice before approval
            try {
                $psql = "SELECT id, end_user, department, submitted_by_name FROM pending_computers WHERE UPPER(TRIM(control_number)) = ? AND approval_status = 'Pending'";
                $pparams = [$cn_norm];
                if ($exclude_pending_id > 0) {
                    $psql .= " AND id != ?";
                    $pparams[] = $exclude_pending_id;
                }
                $psql .= " LIMIT 1";
                $pstmt = $pdo->prepare($psql);
                $pstmt->execute($pparams);
                if ($pexisting = $pstmt->fetch(PDO::FETCH_ASSOC)) {
                    $who = trim((string)$pexisting['end_user']) !== '' ? $pexisting['end_user'] : ($pexisting['department'] ?? 'Pending Queue');
                    $by  = !empty($pexisting['submitted_by_name']) ? " — submitted by {$pexisting['submitted_by_name']}" : '';
                    $dups[] = "Control Number '$cn_norm' (already pending supervisor approval for $who$by)";
                }
            } catch (Exception $e) {}
        }
    }

    // 2. IP Address
    $ip_exempt = ['dhcp', 'obtain', 'wifi', 'n/a'];
    if ($ip_trim !== '' && !in_array(strtolower($ip_trim), $ip_exempt, true)) {
        $sql = "SELECT end_user, control_number FROM computers WHERE LOWER(TRIM(ip_address)) = LOWER(?) AND deleted_at IS NULL";
        $params = [$ip_trim];
        if ($exclude_computer_id > 0) {
            $sql .= " AND id != ?";
            $params[] = $exclude_computer_id;
        }
        $sql .= " LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if ($existing = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $ctx = $existing['end_user'] . " (Control #: " . $existing['control_number'] . ")";
            $dups[] = "IP Address '$ip_trim' (assigned to $ctx)";
        } else {
            try {
                $psql = "SELECT end_user, control_number FROM pending_computers WHERE LOWER(TRIM(ip_address)) = LOWER(?) AND approval_status = 'Pending'";
                $pparams = [$ip_trim];
                if ($exclude_pending_id > 0) {
                    $psql .= " AND id != ?";
                    $pparams[] = $exclude_pending_id;
                }
                $psql .= " LIMIT 1";
                $pstmt = $pdo->prepare($psql);
                $pstmt->execute($pparams);
                if ($pexisting = $pstmt->fetch(PDO::FETCH_ASSOC)) {
                    $ctx = $pexisting['end_user'] . " (Control #: " . $pexisting['control_number'] . ")";
                    $dups[] = "IP Address '$ip_trim' (pending approval for $ctx)";
                }
            } catch (Exception $e) {}
        }
    }

    // 3. MAC Address
    if ($mac_norm !== '') {
        $sql = "SELECT end_user, control_number FROM computers WHERE UPPER(REPLACE(TRIM(mac_address), ':', '-')) = ? AND deleted_at IS NULL";
        $params = [$mac_norm];
        if ($exclude_computer_id > 0) {
            $sql .= " AND id != ?";
            $params[] = $exclude_computer_id;
        }
        $sql .= " LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if ($existing = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $ctx = $existing['end_user'] . " (Control #: " . $existing['control_number'] . ")";
            $dups[] = "MAC Address '$mac_norm' (assigned to $ctx)";
        } else {
            try {
                $psql = "SELECT end_user, control_number FROM pending_computers WHERE UPPER(REPLACE(TRIM(mac_address), ':', '-')) = ? AND approval_status = 'Pending'";
                $pparams = [$mac_norm];
                if ($exclude_pending_id > 0) {
                    $psql .= " AND id != ?";
                    $pparams[] = $exclude_pending_id;
                }
                $psql .= " LIMIT 1";
                $pstmt = $pdo->prepare($psql);
                $pstmt->execute($pparams);
                if ($pexisting = $pstmt->fetch(PDO::FETCH_ASSOC)) {
                    $ctx = $pexisting['end_user'] . " (Control #: " . $pexisting['control_number'] . ")";
                    $dups[] = "MAC Address '$mac_norm' (pending approval for $ctx)";
                }
            } catch (Exception $e) {}
        }
    }

    return $dups;
}

/**
 * Analyze a control number prefix sequence across active `computers` and pending `pending_computers`.
 * Detects missing (skipped) control numbers between 1 and max(existing_max, typed_num - 1).
 */
function analyzeControlNumberSequence(
    PDO $pdo,
    string $prefix,
    ?int $typed_num = null,
    int $max_suggestions = 10,
    int $exclude_computer_id = 0
): array {
    $prefix = strtoupper(trim($prefix));
    $like_prefix = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $prefix);

    $sql = "SELECT control_number FROM computers WHERE control_number ILIKE ? AND deleted_at IS NULL";
    $params = [$like_prefix . '%'];
    if ($exclude_computer_id > 0) {
        $sql .= " AND id != ?";
        $params[] = $exclude_computer_id;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

    try {
        $pstmt = $pdo->prepare("SELECT control_number FROM pending_computers WHERE control_number ILIKE ? AND approval_status = 'Pending'");
        $pstmt->execute([$like_prefix . '%']);
        $rows = array_merge($rows, $pstmt->fetchAll(PDO::FETCH_COLUMN));
    } catch (Exception $e) {}

    $used_seq = [];
    $seq_max  = 0;
    $seq_pad  = 3;
    $seq_last = null;

    $max_any  = 0;
    $pad_any  = 3;
    $last_any = null;

    foreach ($rows as $cn) {
        $cn_trim = strtoupper(trim((string)$cn));
        if (strpos($cn_trim, $prefix) !== 0) {
            continue;
        }
        $after_prefix = substr($cn_trim, strlen($prefix));
        if (preg_match('/^(\d+)$/', $after_prefix, $dm)) {
            $num = (int)$dm[1];
            if ($num > 0) {
                $used_seq[$num] = true;
            }
            if ($num > $seq_max) {
                $seq_max  = $num;
                $seq_pad  = max(3, strlen($dm[1]));
                $seq_last = $cn_trim;
            }
        } elseif (preg_match('/(\d+)$/', $after_prefix, $dm)) {
            $num = (int)$dm[1];
            if ($num > $max_any) {
                $max_any  = $num;
                $pad_any  = max(3, strlen($dm[1]));
                $last_any = $cn_trim;
            }
        }
    }

    if ($seq_max > 0) {
        $max_num = $seq_max;
        $pad_len = $seq_pad;
        $last_cn = $seq_last;
        $next_cn = $prefix . str_pad((string)($max_num + 1), $pad_len, '0', STR_PAD_LEFT);
    } elseif ($max_any > 0) {
        $max_num = $max_any;
        $pad_len = $pad_any;
        $last_cn = $last_any;
        $next_num = str_pad((string)($max_num + 1), $pad_len, '0', STR_PAD_LEFT);
        $next_cn  = preg_replace('/\d+$/', $next_num, $last_cn);
    } else {
        $max_num = 0;
        $pad_len = 3;
        $last_cn = null;
        $next_cn = $prefix . '001';
    }

    $db_skipped = [];
    if ($seq_max > 1) {
        for ($i = 1; $i < $seq_max; $i++) {
            if (!isset($used_seq[$i])) {
                $db_skipped[] = $prefix . str_pad((string)$i, $pad_len, '0', STR_PAD_LEFT);
            }
        }
    }

    $typed_skipped = [];
    if ($typed_num !== null && $typed_num > ($max_num + 1) && $typed_num <= ($max_num + 500)) {
        $start = max(1, $max_num + 1);
        for ($i = $start; $i < $typed_num; $i++) {
            if (!isset($used_seq[$i])) {
                $typed_skipped[] = $prefix . str_pad((string)$i, $pad_len, '0', STR_PAD_LEFT);
            }
        }
    }

    // Prioritize numbers skipped by the user's current typed entry, then prior DB gaps
    $all_skipped = !empty($typed_skipped)
        ? array_values(array_unique(array_merge($typed_skipped, $db_skipped)))
        : $db_skipped;

    $total_skipped = count($all_skipped);
    $suggestions   = array_slice($all_skipped, 0, max(1, $max_suggestions));

    return [
        'prefix'              => $prefix,
        'last'                => $last_cn,
        'next'                => $next_cn,
        'max_num'             => $max_num,
        'pad_len'             => $pad_len,
        'skipped'             => $suggestions,
        'first_skipped'       => $suggestions[0] ?? null,
        'skipped_total'       => $total_skipped,
        'db_skipped_count'    => count($db_skipped),
        'typed_skipped_count' => count($typed_skipped),
    ];
}

/**
 * Split a control number into [prefix, digits_str] using non-greedy matching so
 * zero-padded prefixes like JBL-AHPS-PC002 split as ['JBL-AHPS-PC', '002'].
 */
function splitControlNumberPrefixAndDigits(string $cn): ?array
{
    $cn = strtoupper(trim($cn));
    if ($cn === '' || !preg_match('/^(.*?)(\d+)$/', $cn, $m)) {
        return null;
    }
    $pfx = rtrim($m[1]);
    if (!preg_match('/^[A-Z0-9]+(?:-[A-Z0-9]+)+-?$/', $pfx) || !preg_match('/[A-Z]/', $pfx)) {
        return null;
    }
    return [$pfx, $m[2]];
}

/**
 * Scan all computer control number prefixes across active & pending inventories
 * and return prefixes that have skipped (missing) sequential control numbers.
 */
function findAllSkippedControlNumbers(PDO $pdo, int $max_per_prefix = 8): array
{
    $rows = [];
    try {
        $stmt = $pdo->query("SELECT control_number FROM computers WHERE deleted_at IS NULL AND control_number IS NOT NULL AND TRIM(control_number) != ''");
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {}

    try {
        $pstmt = $pdo->query("SELECT control_number FROM pending_computers WHERE approval_status = 'Pending' AND control_number IS NOT NULL AND TRIM(control_number) != ''");
        $rows = array_merge($rows, $pstmt->fetchAll(PDO::FETCH_COLUMN));
    } catch (Exception $e) {}

    $groups = [];
    foreach ($rows as $raw) {
        $parts = splitControlNumberPrefixAndDigits((string)$raw);
        if ($parts === null) {
            continue;
        }
        [$pfx, $digits] = $parts;
        $num = (int)$digits;
        if ($num <= 0) {
            continue;
        }
        if (!isset($groups[$pfx])) {
            $groups[$pfx] = ['used' => [], 'max' => 0, 'pad' => 3, 'last' => null];
        }
        $groups[$pfx]['used'][$num] = true;
        if ($num > $groups[$pfx]['max']) {
            $groups[$pfx]['max']  = $num;
            $groups[$pfx]['pad']  = max(3, strlen($digits));
            $groups[$pfx]['last'] = strtoupper(trim((string)$raw));
        }
    }

    $results = [];
    foreach ($groups as $pfx => $info) {
        if ($info['max'] <= 1) {
            continue;
        }
        $skipped = [];
        for ($i = 1; $i < $info['max']; $i++) {
            if (!isset($info['used'][$i])) {
                $skipped[] = $pfx . str_pad((string)$i, $info['pad'], '0', STR_PAD_LEFT);
            }
        }
        if (!empty($skipped)) {
            $results[] = [
                'prefix'        => $pfx,
                'last'          => $info['last'],
                'next'          => $pfx . str_pad((string)($info['max'] + 1), $info['pad'], '0', STR_PAD_LEFT),
                'skipped'       => array_slice($skipped, 0, max(1, $max_per_prefix)),
                'skipped_total' => count($skipped),
            ];
        }
    }

    usort($results, fn($a, $b) => strcmp($a['prefix'], $b['prefix']));
    return $results;
}
?>