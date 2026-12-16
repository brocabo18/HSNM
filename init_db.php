<?php
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('Forbidden'); }
/**
 * init_db.php — Run once at container startup (called from start.sh)
 * Initializes the PostgreSQL schema using postgres_schema.sql.
 * Safe to run multiple times: all DDL uses IF NOT EXISTS, INSERTs use ON CONFLICT DO NOTHING.
 */

$dbUrl = getenv('DATABASE_URL');
if (!$dbUrl) {
    echo "[init_db] DATABASE_URL not set — skipping schema init.\n";
    exit(0);
}

$parts = parse_url($dbUrl);
$ssl_param = ($parts['host'] === 'localhost' || $parts['host'] === '127.0.0.1') ? '' : ';sslmode=require';

$options_param = '';
if (strpos($parts['host'], '.neon.tech') !== false) {
    $endpoint_id = explode('.', $parts['host'])[0];
    $options_param = ";options='endpoint=$endpoint_id'";
}

$dsn   = sprintf(
    'pgsql:host=%s;port=%s;dbname=%s%s%s;connect_timeout=10',
    $parts['host'],
    $parts['port'] ?? 5432,
    ltrim($parts['path'], '/'),
    $ssl_param,
    $options_param
);

$retries = 5;
$pdo = null;
for ($i = 1; $i <= $retries; $i++) {
    try {
        $pdo = new PDO($dsn, $parts['user'], $parts['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        
        // Ensure we are operating in the public schema (required for some connection pools like Neon)
        $pdo->exec("SET search_path TO public;");
        
        echo "[init_db] Connected to PostgreSQL.\n";
        break;
    } catch (PDOException $e) {
        echo "[init_db] Attempt $i/$retries failed: " . $e->getMessage() . "\n";
        if ($i < $retries) sleep(3);
    }
}

if (!$pdo) {
    echo "[init_db] Could not connect to database after $retries attempts. Skipping schema init.\n";
    exit(1);
}

$schemaFile = __DIR__ . '/postgres_schema.sql';
if (!file_exists($schemaFile)) {
    echo "[init_db] Schema file not found: $schemaFile\n";
    exit(1);
}

$sql = file_get_contents($schemaFile);

try {
    $pdo->exec($sql);
    echo "[init_db] Schema initialization complete.\n";
} catch (PDOException $e) {
    // Non-fatal: tables may already exist
    echo "[init_db] Schema warning: " . $e->getMessage() . "\n";
}

// Also run additional tables if they exist
$additionalFile = __DIR__ . '/database/additional_tables.sql';
if (file_exists($additionalFile)) {
    try {
        $pdo->exec(file_get_contents($additionalFile));
        echo "[init_db] Additional tables applied.\n";
    } catch (PDOException $e) {
        echo "[init_db] Additional tables warning: " . $e->getMessage() . "\n";
    }
}

// Seed initial admin user ONLY when users table is empty (never use a static default hash)
try {
    $userCount = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($userCount === 0) {
        $initPass = getenv('ADMIN_INITIAL_PASSWORD') ?: ('HSNM-' . bin2hex(random_bytes(8)) . '!A');
        $initHash = password_hash($initPass, PASSWORD_DEFAULT);
        $insAdmin = $pdo->prepare("INSERT INTO users (username, password, full_name, role, is_active) VALUES ('admin', ?, 'System Administrator', 'admin', true) ON CONFLICT (username) DO NOTHING");
        $insAdmin->execute([$initHash]);
        if (!getenv('ADMIN_INITIAL_PASSWORD')) {
            echo "[init_db] Provisioned initial 'admin' account with one-time generated password: {$initPass}\n";
        } else {
            echo "[init_db] Provisioned initial 'admin' account from ADMIN_INITIAL_PASSWORD.\n";
        }
    }
} catch (PDOException $e) {
    echo "[init_db] Admin bootstrap warning: " . $e->getMessage() . "\n";
}

echo "[init_db] Done.\n";
exit(0);
