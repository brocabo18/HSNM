<?php
ob_start();
// api/index.php
// Vercel Single-Lambda Router with strict route allowlist

$request_uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = ltrim($request_uri, '/');

if ($path === '' || $path === 'api' || $path === 'api/index.php') {
    $path = 'index.php';
}

// Block dotfiles, traversal segments, and sensitive directories immediately
if (
    strpos($path, '..') !== false
    || preg_match('#(^|/)\.#', $path)
    || preg_match('#^(database|logs|scripts|IP-Address-Inventory|Network-Switch-Inventory|Router-Inventory)(/|$)#i', $path)
) {
    http_response_code(403);
    echo "403 Forbidden";
    exit;
}

$base_dir = realpath(__DIR__ . '/..');
if (!$base_dir) {
    http_response_code(500);
    exit;
}

// Handle extensionless URLs (like /login -> login.php) and Directory Indexes (like /modules/routers -> /modules/routers/index.php)
if (!preg_match('/\.php$/i', $path)) {
    if (is_file($base_dir . '/' . $path . '.php')) {
        $path .= '.php';
    } elseif (is_dir($base_dir . '/' . $path) && is_file($base_dir . '/' . rtrim($path, '/') . '/index.php')) {
        $path = rtrim($path, '/') . '/index.php';
    }
}

$target_file = realpath($base_dir . '/' . $path);
$base_prefix = rtrim($base_dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

if (!$target_file || strpos($target_file, $base_prefix) !== 0 || !is_file($target_file)) {
    http_response_code(404);
    echo "404 Not Found";
    exit;
}

$rel_path = str_replace('\\', '/', substr($target_file, strlen($base_prefix)));
$ext = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));

// Only serve static files from /assets/ or /includes/*.js|*.css
if ($ext !== 'php') {
    $is_allowed_static = (strpos($rel_path, 'assets/') === 0)
        || (strpos($rel_path, 'includes/') === 0 && in_array($ext, ['js', 'css'], true));
    if (!$is_allowed_static) {
        http_response_code(403);
        echo "403 Forbidden";
        exit;
    }
    $mime_map = [
        'css'   => 'text/css',
        'js'    => 'application/javascript',
        'svg'   => 'image/svg+xml',
        'png'   => 'image/png',
        'jpg'   => 'image/jpeg',
        'jpeg'  => 'image/jpeg',
        'gif'   => 'image/gif',
        'woff'  => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf'   => 'font/ttf',
        'ico'   => 'image/x-icon',
    ];
    $mime = $mime_map[$ext] ?? 'application/octet-stream';
    header("Content-Type: " . $mime);
    readfile($target_file);
    exit;
}

// Strict PHP endpoint allowlist (blocks partials _*.php and all root migration/diagnostic scripts)
$allowed_root_php = [
    'index.php',
    'login.php',
    'logout.php',
    'health.php',
    'sync_neon.php',
    'run_computers_to_assets_sync.php',
];

$is_allowed_module_php = (bool)preg_match(
    '#^modules/[a-zA-Z0-9_-]+/(index|print|print_form|normalize_ms_office|sync_office_backfill)\.php$#',
    $rel_path
);

if (!in_array($rel_path, $allowed_root_php, true) && !$is_allowed_module_php) {
    http_response_code(403);
    echo "403 Forbidden";
    exit;
}

chdir(dirname($target_file));
$_SERVER['SCRIPT_FILENAME'] = $target_file;
$_SERVER['SCRIPT_NAME'] = '/' . $rel_path;
$_SERVER['PHP_SELF'] = '/' . $rel_path;

require $target_file;
