<?php
require_once 'config.php';

$error = '';
$success = '';
$mode = $_GET['mode'] ?? 'login'; // login, register, forgot
if (!in_array($mode, ['login', 'register', 'forgot'], true)) {
    $mode = 'login';
}

$selectedFacility = $_POST['facility'] ?? ($_GET['facility'] ?? 'main');
$enteredUsername = $_POST['username'] ?? '';
$enteredFullName = $_POST['fullName'] ?? ($_POST['full_name'] ?? '');
$enteredDept = $_POST['department'] ?? '';
$enteredIdentifier = $_POST['identifier'] ?? '';
$reqRole = $_POST['role'] ?? 'viewer';
if (!in_array($reqRole, ['viewer', 'editor', 'admin'], true)) {
    $reqRole = 'viewer';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // CSRF verification for all POST requests
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error = "Security validation failed. Please refresh the page and try again.";
    } elseif ($action === 'login') {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $facility = $_POST['facility'] ?? 'main';
        $clientIp = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

        if ($username !== '' && $password !== '') {
            if (!$pdo) {
                $error = "Authentication service is temporarily unavailable. Please try again shortly.";
            } else {
                try {
                    // Brute-force / rate-limit check: max 5 failed attempts per IP or username in 15 minutes
                    $rlStmt = $pdo->prepare("
                        SELECT COUNT(*) FROM audit_logs
                        WHERE action_type = 'login_failed'
                          AND (ip_address = ? OR LOWER(details) = LOWER(?))
                          AND created_at >= NOW() - INTERVAL '15 minutes'
                    ");
                    $rlKey = "Failed login for username: " . $username;
                    $rlStmt->execute([$clientIp, $rlKey]);
                    $recentFailures = (int)$rlStmt->fetchColumn();

                    if ($recentFailures >= 5) {
                        $error = "Too many failed sign-in attempts. Please wait 15 minutes before trying again.";
                    } else {
                        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND is_active = true LIMIT 1");
                        $stmt->execute([$username]);
                        $user = $stmt->fetch();

                        if ($user && password_verify($password, $user['password'])) {
                            session_regenerate_id(true); // Prevent Session Fixation
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // Rotate CSRF token post-auth
                            $_SESSION['user_id'] = $user['id'];
                            $_SESSION['username'] = $user['username'];
                            $_SESSION['full_name'] = $user['full_name'] ?? $user['username'];
                            $_SESSION['role'] = $user['role'];
                            $_SESSION['module_access'] = $user['module_access']; // JSON string from DB
                            $_SESSION['facility'] = $facility;

                            $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
                            logAudit($pdo, 'user_login', "User $username logged in (Facility: $facility)", 'user', $user['id']);

                            $redirectMap = [
                                'jasmc-st'    => ['mod' => 'jasmc_st',    'path' => BASE_URL . '/modules/jasmc_st/'],
                                'jasmc-vt'    => ['mod' => 'jasmc_vt',    'path' => BASE_URL . '/modules/jasmc_vt/'],
                                'doh-jbl-cmc' => ['mod' => 'doh_jbl_cmc', 'path' => BASE_URL . '/modules/doh_jbl_cmc/'],
                            ];
                            $targetUrl = BASE_URL . '/index';
                            if (isset($redirectMap[$facility]) && canAccessModule($redirectMap[$facility]['mod'])) {
                                $targetUrl = $redirectMap[$facility]['path'];
                            }

                            header("Location: " . $targetUrl);
                            exit;
                        } else {
                            logAudit($pdo, 'login_failed', $rlKey, 'user', $user ? $user['id'] : null);
                            $error = "Invalid credentials or account is inactive.";
                        }
                    }
                } catch (Exception $e) {
                    error_log("[HSNM] Login error: " . $e->getMessage());
                    $error = "Authentication error. Please try again later.";
                }
            }
        } else {
            $error = "Please enter your username and password.";
        }
    } elseif ($action === 'register') {
        $mode = 'register';
        $full_name = trim($_POST['fullName'] ?? ($_POST['full_name'] ?? ''));
        $username = trim($_POST['username'] ?? '');
        $facility = trim($_POST['facility'] ?? 'main');
        $requested_role = trim($_POST['role'] ?? 'viewer');
        if (!in_array($requested_role, ['viewer', 'editor', 'admin'], true)) {
            $requested_role = 'viewer';
        }
        $department = trim($_POST['department'] ?? '');
        $clientIp = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

        if ($full_name === '' || $username === '' || $department === '') {
            $error = "Full Name, Preferred Username, and Department / Unit are required.";
        } elseif (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
            $error = "Username must be 3–50 characters and contain only letters, numbers, dots, hyphens, or underscores.";
        } elseif (!$pdo) {
            $error = "Service is temporarily unavailable. Please try again later.";
        } else {
            try {
                // Rate limit registration submissions per IP
                $regRl = $pdo->prepare("SELECT COUNT(*) FROM audit_logs WHERE action_type = 'access_request' AND ip_address = ? AND created_at >= NOW() - INTERVAL '15 minutes'");
                $regRl->execute([$clientIp]);
                if ((int)$regRl->fetchColumn() >= 5) {
                    $error = "Too many approval requests from your network. Please wait 15 minutes.";
                } else {
                    $pdo->exec("
                        CREATE TABLE IF NOT EXISTS access_requests (
                            id SERIAL PRIMARY KEY,
                            full_name VARCHAR(100) NOT NULL,
                            username VARCHAR(50) NOT NULL,
                            facility VARCHAR(50) DEFAULT 'main',
                            requested_role VARCHAR(50) DEFAULT 'viewer',
                            department VARCHAR(120),
                            status VARCHAR(20) DEFAULT 'Pending',
                            assigned_facility VARCHAR(50),
                            assigned_role VARCHAR(20),
                            reviewed_by VARCHAR(50),
                            review_note TEXT,
                            reviewed_at TIMESTAMP,
                            created_user_id INTEGER,
                            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                        )
                    ");

                    $chkUser = $pdo->prepare("SELECT COUNT(*) FROM users WHERE LOWER(username) = LOWER(?)");
                    $chkUser->execute([$username]);
                    $chkPending = $pdo->prepare("SELECT COUNT(*) FROM access_requests WHERE LOWER(username) = LOWER(?) AND status = 'Pending'");
                    $chkPending->execute([$username]);

                    if ((int)$chkUser->fetchColumn() > 0 || (int)$chkPending->fetchColumn() > 0) {
                        $error = "Username is unavailable or already pending supervisor review. Please choose another username.";
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO access_requests (full_name, username, facility, requested_role, department) VALUES (?, ?, ?, ?, ?)");
                        $stmt->execute([$full_name, $username, $facility, $requested_role, $department]);
                        $reqId = (int)$pdo->lastInsertId();

                        logAudit(
                            $pdo,
                            'access_request',
                            "Approval request #SA-" . str_pad((string)$reqId, 4, '0', STR_PAD_LEFT) . " | User: $username ($full_name) | Facility: $facility | Role: $requested_role | Dept: $department",
                            'user',
                            $reqId ?: null
                        );

                        $success = "Request #SA-" . str_pad((string)$reqId, 4, '0', STR_PAD_LEFT) . " queued for " . $username . ". Await supervisor approval.";
                        $enteredUsername = '';
                        $enteredFullName = '';
                        $enteredDept = '';
                        $reqRole = 'viewer';
                    }
                }
            } catch (Exception $e) {
                error_log("[HSNM] Registration error: " . $e->getMessage());
                $error = "Unable to submit approval request at this time.";
            }
        }
    } elseif ($action === 'forgot') {
        $mode = 'forgot';
        $identifier = trim($_POST['identifier'] ?? ($_POST['username'] ?? ''));
        $facility = trim($_POST['facility'] ?? 'main');
        $clientIp = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

        if ($identifier === '') {
            $error = "Please enter your username or registered IHOMS email.";
        } else {
            $throttled = false;
            if ($pdo) {
                try {
                    $fpRl = $pdo->prepare("SELECT COUNT(*) FROM audit_logs WHERE action_type = 'password_reset_request' AND ip_address = ? AND created_at >= NOW() - INTERVAL '15 minutes'");
                    $fpRl->execute([$clientIp]);
                    if ((int)$fpRl->fetchColumn() >= 5) {
                        $throttled = true;
                    } else {
                        $stmt = $pdo->prepare("SELECT id, username FROM users WHERE username = ? OR email = ? LIMIT 1");
                        $stmt->execute([$identifier, $identifier]);
                        $matched = $stmt->fetch();
                        $targetId = $matched ? $matched['id'] : null;
                        $detail = "Password reset requested for '$identifier' (Facility: $facility)" . ($matched ? " [matched user: {$matched['username']}]" : " [no active match]");
                        logAudit($pdo, 'password_reset_request', $detail, 'user', $targetId);
                    }
                } catch (Exception $e) {
                    // Do not expose internal lookup errors on password recovery
                }
            }
            if ($throttled) {
                $error = "Too many password recovery requests. Please wait 15 minutes before trying again.";
            } else {
                $success = "Reset request logged. If an active account matches, your IHOMS supervisor or Support Desk (Ext. 132) can complete credential recovery.";
                $enteredIdentifier = '';
            }
        }
    }
}

// Live left-panel telemetry metrics (safe fallback if DB is offline)
$appVersion = 'v1.16.0';
$devicesCount = 0;
$apTotal = 0;
$apOnline = 0;
$pmHealth = 100;
$pmAudited = 0;

if ($pdo) {
    $appVersion = getAppVersion($pdo);
    $safeQuery = static function (string $sql, $default = 0) use ($pdo) {
        try {
            $val = $pdo->query($sql)->fetchColumn();
            return $val !== false && $val !== null ? $val : $default;
        } catch (Exception $e) {
            return $default;
        }
    };

    $compMain = (int)$safeQuery("SELECT COUNT(*) FROM computers WHERE deleted_at IS NULL", -1);
    if ($compMain < 0) {
        $compMain = (int)$safeQuery("SELECT COUNT(*) FROM computers", 0);
    }
    $compSat1 = (int)$safeQuery("SELECT COUNT(*) FROM computers_jasmc_st", 0);
    $compSat2 = (int)$safeQuery("SELECT COUNT(*) FROM computers_jasmc_vt", 0);
    $compSat3 = (int)$safeQuery("SELECT COUNT(*) FROM computers_doh_jbl_cmc", 0);
    $apTotal  = (int)$safeQuery("SELECT COUNT(*) FROM routers", 0);
    $apOnline = (int)$safeQuery("SELECT COUNT(*) FROM routers WHERE status = 'Online'", 0);
    $swTotal  = (int)$safeQuery("SELECT COUNT(*) FROM switches", 0);
    $prTotal  = (int)$safeQuery("SELECT COUNT(*) FROM printers", 0);
    $tvTotal  = (int)$safeQuery("SELECT COUNT(*) FROM queueing_tvs", 0);

    $devicesCount = $compMain + $compSat1 + $compSat2 + $compSat3 + $apTotal + $swTotal + $prTotal + $tvTotal;
    $pmAudited    = (int)$safeQuery("SELECT COUNT(*) FROM maintenance", 0);
    $pmHealth     = $pmAudited > 0
        ? (int)$safeQuery("SELECT COALESCE(ROUND(AVG(performance_score)), 100) FROM maintenance", 100)
        : 100;
}

$pageTitleMap = [
    'login'    => 'Sign In — ' . APP_NAME . ' Network Management',
    'register' => 'Request Supervisor Approval — ' . APP_NAME . ' Network Management',
    'forgot'   => 'Forgot Password — ' . APP_NAME . ' Network Management',
];
$pageTitle = $pageTitleMap[$mode] ?? $pageTitleMap['login'];
?>
<!DOCTYPE html>
<html lang="en" class="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= BASE_URL ?>/assets/favicon.svg">
    <script>
        (function () {
            try {
                if (localStorage.getItem('theme') === 'light') {
                    document.documentElement.classList.remove('dark');
                }
            } catch (e) {}
        })();
    </script>
    <!-- Tailwind CSS (Offline / Local Intranet) -->
    <script src="<?= BASE_URL ?>/assets/js/tailwind.js"></script>
    <!-- Local Fonts (Inter & Material Symbols Outlined) -->
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/fonts.css">
    <script id="tailwind-config">
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        'light-primary': '#006C49',
                        'light-on-primary': '#FFFFFF',
                        'light-primary-container': '#10B981',
                        'light-on-primary-container': '#00422B',
                        'light-secondary': '#376850',
                        'light-on-secondary': '#FFFFFF',
                        'light-secondary-container': '#B7EBCE',
                        'light-on-secondary-container': '#3C6C54',
                        'light-tertiary': '#A43A3A',
                        'light-on-tertiary': '#FFFFFF',
                        'light-tertiary-container': '#FC7C78',
                        'light-on-tertiary-container': '#711419',
                        'light-error': '#BA1A1A',
                        'light-on-error': '#FFFFFF',
                        'light-error-container': '#FFDAD6',
                        'light-on-error-container': '#93000A',
                        'light-background': '#F8F9FF',
                        'light-on-background': '#151C26',
                        'light-surface': '#F8F9FF',
                        'light-surface-dim': '#D4DAE8',
                        'light-surface-bright': '#F8F9FF',
                        'light-surface-container-lowest': '#FFFFFF',
                        'light-surface-container-low': '#EFF4FF',
                        'light-surface-container': '#E7EEFD',
                        'light-surface-container-high': '#E2E8F7',
                        'light-surface-container-highest': '#DCE3F1',
                        'light-on-surface': '#151C26',
                        'light-surface-variant': '#D7E6DB',
                        'light-on-surface-variant': '#3C4A42',
                        'light-outline': '#6C7A71',
                        'light-outline-variant': '#BBCABF',
                        'light-inverse-surface': '#2A313C',
                        'light-inverse-on-surface': '#EBF1FF',
                        'light-inverse-primary': '#4EDEA3',
                        'dark-primary': '#4EDEA3',
                        'dark-on-primary': '#003824',
                        'dark-primary-container': '#10B981',
                        'dark-on-primary-container': '#00422B',
                        'dark-secondary': '#9ED2B5',
                        'dark-on-secondary': '#013824',
                        'dark-secondary-container': '#21523C',
                        'dark-on-secondary-container': '#91C4A8',
                        'dark-tertiary': '#FFB3AF',
                        'dark-on-tertiary': '#650911',
                        'dark-tertiary-container': '#FC7C78',
                        'dark-on-tertiary-container': '#711419',
                        'dark-error': '#FFB4AB',
                        'dark-on-error': '#690005',
                        'dark-error-container': '#93000A',
                        'dark-on-error-container': '#FFDAD6',
                        'dark-background': '#0D141E',
                        'dark-on-background': '#DCE3F1',
                        'dark-surface': '#0D141E',
                        'dark-surface-dim': '#0D141E',
                        'dark-surface-bright': '#333A45',
                        'dark-surface-container-lowest': '#080F18',
                        'dark-surface-container-low': '#151C26',
                        'dark-surface-container': '#19202A',
                        'dark-surface-container-high': '#232A35',
                        'dark-surface-container-highest': '#2E3540',
                        'dark-on-surface': '#DCE3F1',
                        'dark-surface-variant': '#3C4A42',
                        'dark-on-surface-variant': '#BBCABF',
                        'dark-outline': '#86948A',
                        'dark-outline-variant': '#3C4A42',
                        'dark-inverse-surface': '#DCE3F1',
                        'dark-inverse-on-surface': '#2A313C',
                        'dark-inverse-primary': '#006C49',
                    },
                    borderRadius: {
                        'sm': '4px',
                        'DEFAULT': '8px',
                        'md': '12px',
                        'lg': '16px',
                        'xl': '24px',
                        'full': '9999px',
                    },
                    spacing: {
                        'gutter-xs': '4px',
                        'gutter-sm': '8px',
                        'gutter-md': '16px',
                        'gutter-lg': '24px',
                        'gutter-xl': '32px',
                        'section': '40px',
                        'page-margin': '24px',
                    },
                    fontFamily: {
                        'display': ['Inter', 'sans-serif'],
                        'headline': ['Inter', 'sans-serif'],
                        'title': ['Inter', 'sans-serif'],
                        'body': ['Inter', 'sans-serif'],
                        'label': ['Inter', 'sans-serif'],
                        'mono': ['ui-monospace', 'SFMono-Regular', 'Menlo', 'Monaco', 'Consolas', 'monospace'],
                    },
                    fontSize: {
                        'display-lg': ['36px', { lineHeight: '44px', letterSpacing: '-0.5px', fontWeight: '700' }],
                        'display-lg-mobile': ['28px', { lineHeight: '36px', letterSpacing: '-0.25px', fontWeight: '700' }],
                        'headline-md': ['24px', { lineHeight: '32px', letterSpacing: '-0.2px', fontWeight: '600' }],
                        'title-md': ['18px', { lineHeight: '24px', letterSpacing: '0px', fontWeight: '600' }],
                        'title-sm': ['15px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '600' }],
                        'body-md': ['14px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '400' }],
                        'body-sm': ['12px', { lineHeight: '16px', letterSpacing: '0.1px', fontWeight: '400' }],
                        'label-lg': ['14px', { lineHeight: '20px', letterSpacing: '0.1px', fontWeight: '600' }],
                        'label-md': ['13px', { lineHeight: '18px', letterSpacing: '0.1px', fontWeight: '500' }],
                        'label-sm': ['12px', { lineHeight: '16px', letterSpacing: '0.2px', fontWeight: '500' }],
                        'mono-md': ['14px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '400' }],
                    },
                    transitionDuration: {
                        'state-change': '100ms',
                        'surface-enter': '200ms',
                        'surface-exit': '150ms',
                    },
                },
            },
        };
    </script>
    <style>
        .material-symbols-outlined {
            display: inline-block;
            width: 1em;
            height: 1em;
            line-height: 1 !important;
            box-sizing: content-box;
            overflow: hidden;
            white-space: nowrap;
            direction: ltr;
            vertical-align: middle;
        }
    </style>
</head>

<body class="bg-light-background dark:bg-dark-background text-light-on-background dark:text-dark-on-background font-body antialiased">

    <main class="min-h-screen w-full grid grid-cols-1 lg:grid-cols-12">

        <!-- Left 7 Columns: Network Operations / Context Showcase -->
        <?php
        $leftAriaLabel = match ($mode) {
            'register' => 'Approval workflow information',
            'forgot'   => 'Credential recovery information',
            default    => 'Network operations overview',
        };
        ?>
        <section aria-label="<?= $leftAriaLabel ?>" class="lg:col-span-7 bg-light-surface-container-low dark:bg-dark-surface-container-low border-b lg:border-b-0 lg:border-r border-light-outline-variant dark:border-dark-outline-variant p-gutter-xl flex flex-col justify-between gap-gutter-xl">
            <!-- Top Brand Row -->
            <div class="flex items-center justify-between gap-gutter-sm">
                <div class="flex items-center gap-gutter-sm">
                    <div class="w-10 h-10 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant flex items-center justify-center text-light-primary dark:text-dark-primary">
                        <span class="material-symbols-outlined text-headline-md" aria-hidden="true">hub</span>
                    </div>
                    <div class="flex flex-col">
                        <span class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface"><?= APP_NAME ?></span>
                        <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Hardware Software &amp; Network Management</span>
                    </div>
                </div>
                <span class="px-2.5 py-1 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant font-mono text-body-sm text-light-primary dark:text-dark-primary">
                    <?= htmlspecialchars($appVersion) ?>
                </span>
            </div>

            <!-- Center Hero & Telemetry Cards -->
            <?php if ($mode === 'register'): ?>
                <div class="flex flex-col gap-gutter-lg max-w-xl">
                    <div class="flex flex-col gap-gutter-sm">
                        <span class="font-label text-label-sm text-light-primary dark:text-dark-primary uppercase">IHOMS Access Governance</span>
                        <h1 class="font-headline text-display-lg text-light-on-surface dark:text-dark-on-surface text-balance">
                            Supervised workspace onboarding.
                        </h1>
                        <p class="font-body text-body-md text-light-on-surface-variant dark:text-dark-on-surface-variant text-pretty">
                            New IHOMS accounts are reviewed by a network supervisor before credentials are activated for router, switch, and asset access across JBLMGH and satellite facilities.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-gutter-md">
                        <div class="rounded-md bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-sm text-light-outline dark:text-dark-outline">Typical Review</span>
                            <span class="font-headline text-headline-md tabular-nums text-light-primary dark:text-dark-primary">&lt; 2h</span>
                            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Approval queue</span>
                        </div>
                        <div class="rounded-md bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-sm text-light-outline dark:text-dark-outline">Authority</span>
                            <span class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Supervisor</span>
                            <span class="font-body text-body-sm text-light-primary dark:text-dark-primary">IHOMS NetOps</span>
                        </div>
                        <div class="rounded-md bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-sm text-light-outline dark:text-dark-outline">Audit Logging</span>
                            <span class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Enabled</span>
                            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">All requests tracked</span>
                        </div>
                    </div>
                </div>
            <?php elseif ($mode === 'forgot'): ?>
                <div class="flex flex-col gap-gutter-lg max-w-xl">
                    <div class="flex flex-col gap-gutter-sm">
                        <span class="font-label text-label-sm text-light-primary dark:text-dark-primary uppercase">IHOMS Credential Recovery</span>
                        <h1 class="font-headline text-display-lg text-light-on-surface dark:text-dark-on-surface text-balance">
                            Account &amp; credential recovery.
                        </h1>
                        <p class="font-body text-body-md text-light-on-surface-variant dark:text-dark-on-surface-variant text-pretty">
                            Generate a time-limited password reset token or notify your facility IHOMS supervisor to re-issue console access.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-gutter-md">
                        <div class="rounded-md bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-sm text-light-outline dark:text-dark-outline">Reset Token</span>
                            <span class="font-headline text-headline-md tabular-nums text-light-primary dark:text-dark-primary">15 min</span>
                            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Auto-expiring link</span>
                        </div>
                        <div class="rounded-md bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-sm text-light-outline dark:text-dark-outline">Support Desk</span>
                            <span class="font-mono text-title-md text-light-on-surface dark:text-dark-on-surface">Ext. 132</span>
                            <span class="font-body text-body-sm text-light-primary dark:text-dark-primary">Direct escalation</span>
                        </div>
                        <div class="rounded-md bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-sm text-light-outline dark:text-dark-outline">Audit Trail</span>
                            <span class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">Logged</span>
                            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Verified events</span>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="flex flex-col gap-gutter-lg max-w-xl">
                    <div class="flex flex-col gap-gutter-sm">
                        <span class="font-label text-label-sm text-light-primary dark:text-dark-primary uppercase">IHOMS Command Workspace</span>
                        <h1 class="font-headline text-display-lg text-light-on-surface dark:text-dark-on-surface text-balance">
                            Every router, switch, and workstation in one console.
                        </h1>
                        <p class="font-body text-body-md text-light-on-surface-variant dark:text-dark-on-surface-variant text-pretty">
                            Centralized DHCP lease auditing, wireless access point provisioning, and satellite facility monitoring across JBLMGH and extension stations.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-gutter-md">
                        <div class="rounded-md bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-sm text-light-outline dark:text-dark-outline">Devices</span>
                            <span class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($devicesCount) ?></span>
                            <span class="font-body text-body-sm text-light-primary dark:text-dark-primary">4 facilities</span>
                        </div>
                        <div class="rounded-md bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-sm text-light-outline dark:text-dark-outline">Access Points</span>
                            <span class="font-headline text-headline-md tabular-nums text-light-on-surface dark:text-dark-on-surface"><?= number_format($apTotal) ?></span>
                            <span class="font-body text-body-sm text-light-primary dark:text-dark-primary"><?= number_format($apOnline) ?> online now</span>
                        </div>
                        <div class="rounded-md bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant p-gutter-md flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-sm text-light-outline dark:text-dark-outline">PM Health</span>
                            <span class="font-headline text-headline-md tabular-nums text-light-primary dark:text-dark-primary"><?= $pmHealth ?>%</span>
                            <span class="font-body text-body-sm text-light-outline dark:text-dark-outline"><?= number_format($pmAudited) ?> audited</span>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Bottom Security Footer -->
            <div class="flex flex-wrap items-center justify-between gap-gutter-sm pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant">
                <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">&copy; <?= date('Y') ?> IHOMS-MIKE. All rights reserved.</span>
                <span class="font-mono text-body-sm text-light-outline dark:text-dark-outline">IHOMS Support &middot; Ext. 132</span>
            </div>
        </section>

        <!-- Right 5 Columns: Dedicated Auth / Recovery / Request Form Column -->
        <?php
        $rightHeadingId = match ($mode) {
            'register' => 'request-heading',
            'forgot'   => 'reset-heading',
            default    => 'command-signin-heading',
        };
        $inputCls = 'w-full px-3.5 py-2.5 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-outline dark:placeholder:text-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary';
        $selectCls = 'w-full px-3.5 py-2.5 rounded bg-light-surface-container dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant font-body text-body-md text-light-on-surface dark:text-dark-on-surface focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary cursor-pointer';
        $btnCls = 'w-full inline-flex items-center justify-center gap-gutter-xs px-gutter-lg py-2.5 rounded bg-light-primary-container dark:bg-dark-primary-container text-light-on-primary-container dark:text-dark-on-primary-container hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-light-primary dark:focus-visible:ring-dark-primary transition-opacity duration-state-change cursor-pointer';
        $formMaxW = $mode === 'register' ? 'max-w-md' : 'max-w-sm';
        ?>
        <section aria-labelledby="<?= $rightHeadingId ?>" class="lg:col-span-5 p-gutter-xl flex flex-col justify-center">
            <div class="w-full <?= $formMaxW ?> mx-auto flex flex-col gap-gutter-lg">

                <?php if ($mode === 'register'): ?>
                    <div class="flex flex-col gap-gutter-xs">
                        <h2 id="request-heading" class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">Request Access</h2>
                        <p class="font-body text-body-md text-light-on-surface-variant dark:text-dark-on-surface-variant">
                            Submit your details for supervisor review and facility assignment.
                        </p>
                    </div>
                <?php elseif ($mode === 'forgot'): ?>
                    <div class="flex flex-col gap-gutter-xs">
                        <h2 id="reset-heading" class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">Forgot Password</h2>
                        <p class="font-body text-body-md text-light-on-surface-variant dark:text-dark-on-surface-variant">
                            Enter your username or registered IHOMS email to receive reset instructions.
                        </p>
                    </div>
                <?php else: ?>
                    <div class="flex flex-col gap-gutter-xs">
                        <h2 id="command-signin-heading" class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">Operator Sign In</h2>
                        <p class="font-body text-body-md text-light-on-surface-variant dark:text-dark-on-surface-variant">
                            Authenticate with your assigned IHOMS credentials.
                        </p>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div role="alert" class="flex items-center gap-gutter-sm px-3.5 py-2.5 rounded bg-light-error-container/60 dark:bg-dark-error-container/40 border border-light-error/40 dark:border-dark-error/40 text-light-on-error-container dark:text-dark-error">
                        <span class="material-symbols-outlined text-title-md shrink-0" aria-hidden="true">error</span>
                        <span class="font-body text-body-sm"><?= htmlspecialchars($error) ?></span>
                    </div>
                <?php elseif (!$pdo): ?>
                    <div role="alert" class="flex items-center gap-gutter-sm px-3.5 py-2.5 rounded bg-light-error-container/60 dark:bg-dark-error-container/40 border border-light-error/40 dark:border-dark-error/40 text-light-on-error-container dark:text-dark-error">
                        <span class="material-symbols-outlined text-title-md shrink-0" aria-hidden="true">database</span>
                        <span class="font-body text-body-sm">Database service is currently unavailable. Please contact your administrator.</span>
                    </div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div role="status" aria-live="polite" class="flex items-center gap-gutter-sm px-3.5 py-2.5 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-primary dark:border-dark-primary">
                        <span class="material-symbols-outlined text-title-md text-light-primary dark:text-dark-primary shrink-0" aria-hidden="true">check_circle</span>
                        <span class="font-body text-body-sm text-light-on-surface dark:text-dark-on-surface"><?= htmlspecialchars($success) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($mode === 'login'): ?>
                    <!-- Sign In Form -->
                    <form method="POST" class="flex flex-col gap-gutter-md">
                        <input type="hidden" name="action" value="login">
                        <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">

                        <label class="flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Username</span>
                            <input type="text" name="username" required autofocus autocomplete="username" value="<?= htmlspecialchars($enteredUsername) ?>" placeholder="e.g. operator01" class="<?= $inputCls ?>">
                        </label>

                        <div class="flex flex-col gap-gutter-xs">
                            <div class="flex items-center justify-between">
                                <label for="cmd-password" class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Password</label>
                                <a href="?mode=forgot" class="font-label text-label-sm text-light-primary dark:text-dark-primary hover:underline">Forgot Password?</a>
                            </div>
                            <div class="relative flex items-center">
                                <input id="cmd-password" type="password" name="password" required autocomplete="current-password" placeholder="Enter your password" class="<?= $inputCls ?> pr-10">
                                <button id="cmd-toggle-pw" type="button" aria-label="Toggle password visibility" class="absolute right-1.5 inline-flex items-center justify-center w-8 h-8 rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high cursor-pointer">
                                    <span class="material-symbols-outlined text-title-md" aria-hidden="true">visibility</span>
                                </button>
                            </div>
                        </div>

                        <label class="flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Default Facility</span>
                            <select name="facility" class="<?= $selectCls ?>">
                                <option value="main" <?= $selectedFacility === 'main' ? 'selected' : '' ?>>Main Facility (JBLMGH)</option>
                                <option value="jasmc-st" <?= $selectedFacility === 'jasmc-st' ? 'selected' : '' ?>>JASMC — Sto. Tomas</option>
                                <option value="jasmc-vt" <?= $selectedFacility === 'jasmc-vt' ? 'selected' : '' ?>>JASMC — Victoria Tarlac</option>
                                <option value="doh-jbl-cmc" <?= $selectedFacility === 'doh-jbl-cmc' ? 'selected' : '' ?>>DOH-JBL Children&#39;s Medical</option>
                            </select>
                        </label>

                        <button type="submit" class="<?= $btnCls ?>">
                            <span class="material-symbols-outlined text-title-md" aria-hidden="true">login</span>
                            <span class="font-label text-label-lg">Sign In to Console</span>
                        </button>
                    </form>

                    <div class="pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant flex items-center justify-between gap-gutter-sm">
                        <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">No account yet?</span>
                        <a href="?mode=register" class="font-label text-label-md text-light-primary dark:text-dark-primary hover:underline">Request Approval</a>
                    </div>

                <?php elseif ($mode === 'register'): ?>
                    <!-- Request Supervisor Approval Form -->
                    <form id="request-access-form" method="POST" class="flex flex-col gap-gutter-md">
                        <input type="hidden" name="action" value="register">
                        <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-gutter-md">
                            <label class="flex flex-col gap-gutter-xs">
                                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Full Name</span>
                                <input type="text" name="fullName" required autofocus value="<?= htmlspecialchars($enteredFullName) ?>" placeholder="e.g. Maria Santos" class="<?= $inputCls ?>">
                            </label>

                            <label class="flex flex-col gap-gutter-xs">
                                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Preferred Username</span>
                                <input type="text" name="username" required value="<?= htmlspecialchars($enteredUsername) ?>" placeholder="e.g. msantos" class="<?= $inputCls ?>">
                            </label>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-gutter-md">
                            <label class="flex flex-col gap-gutter-xs">
                                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Assigned Facility</span>
                                <select name="facility" class="<?= $selectCls ?>">
                                    <option value="main" <?= $selectedFacility === 'main' ? 'selected' : '' ?>>Main Facility (JBLMGH)</option>
                                    <option value="jasmc-st" <?= $selectedFacility === 'jasmc-st' ? 'selected' : '' ?>>JASMC — Sto. Tomas</option>
                                    <option value="jasmc-vt" <?= $selectedFacility === 'jasmc-vt' ? 'selected' : '' ?>>JASMC — Victoria Tarlac</option>
                                    <option value="doh-jbl-cmc" <?= $selectedFacility === 'doh-jbl-cmc' ? 'selected' : '' ?>>DOH-JBL Children&#39;s Medical</option>
                                </select>
                            </label>

                            <label class="flex flex-col gap-gutter-xs">
                                <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Requested Role</span>
                                <select name="role" class="<?= $selectCls ?>">
                                    <option value="viewer" <?= $reqRole === 'viewer' ? 'selected' : '' ?>>Viewer</option>
                                    <option value="editor" <?= $reqRole === 'editor' ? 'selected' : '' ?>>Editor</option>
                                    <option value="admin" <?= $reqRole === 'admin' ? 'selected' : '' ?>>Admin</option>
                                </select>
                            </label>
                        </div>

                        <label class="flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Department / Unit</span>
                            <input type="text" name="department" required value="<?= htmlspecialchars($enteredDept) ?>" placeholder="e.g. IHOMS Network Operations" class="<?= $inputCls ?>">
                        </label>

                        <button type="submit" class="<?= $btnCls ?>">
                            <span class="material-symbols-outlined text-title-md" aria-hidden="true">how_to_reg</span>
                            <span class="font-label text-label-lg">Submit Approval Request</span>
                        </button>
                    </form>

                    <div class="pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant flex items-center justify-between gap-gutter-sm">
                        <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Already approved?</span>
                        <a href="?mode=login" class="font-label text-label-md text-light-primary dark:text-dark-primary hover:underline">Back to Sign In</a>
                    </div>

                <?php else: // forgot password ?>
                    <!-- Forgot Password Form -->
                    <form id="forgot-password-form" method="POST" class="flex flex-col gap-gutter-md">
                        <input type="hidden" name="action" value="forgot">
                        <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">

                        <label class="flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Workspace Facility</span>
                            <select name="facility" class="<?= $selectCls ?>">
                                <option value="main" <?= $selectedFacility === 'main' ? 'selected' : '' ?>>Main Facility (JBLMGH)</option>
                                <option value="jasmc-st" <?= $selectedFacility === 'jasmc-st' ? 'selected' : '' ?>>JASMC — Sto. Tomas</option>
                                <option value="jasmc-vt" <?= $selectedFacility === 'jasmc-vt' ? 'selected' : '' ?>>JASMC — Victoria Tarlac</option>
                                <option value="doh-jbl-cmc" <?= $selectedFacility === 'doh-jbl-cmc' ? 'selected' : '' ?>>DOH-JBL Children&#39;s Medical</option>
                            </select>
                        </label>

                        <label class="flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-md text-light-on-surface-variant dark:text-dark-on-surface-variant">Username or IHOMS Email</span>
                            <input type="text" name="identifier" required autofocus value="<?= htmlspecialchars($enteredIdentifier) ?>" placeholder="e.g. operator01 or operator01@ihoms.local" class="<?= $inputCls ?>">
                        </label>

                        <button type="submit" class="<?= $btnCls ?>">
                            <span class="material-symbols-outlined text-title-md" aria-hidden="true">mail</span>
                            <span class="font-label text-label-lg">Send Reset Instructions</span>
                        </button>
                    </form>

                    <div class="pt-gutter-md border-t border-light-outline-variant dark:border-dark-outline-variant flex items-center justify-between gap-gutter-sm">
                        <span class="font-body text-body-sm text-light-outline dark:text-dark-outline">Remembered your credentials?</span>
                        <a href="?mode=login" class="font-label text-label-md text-light-primary dark:text-dark-primary hover:underline">Back to Sign In</a>
                    </div>
                <?php endif; ?>

            </div>
        </section>

    </main>

    <script>
        (function () {
            var pwInput = document.getElementById('cmd-password');
            var toggleBtn = document.getElementById('cmd-toggle-pw');
            if (toggleBtn && pwInput) {
                toggleBtn.addEventListener('click', function () {
                    var isPw = pwInput.type === 'password';
                    pwInput.type = isPw ? 'text' : 'password';
                    var icon = toggleBtn.querySelector('.material-symbols-outlined');
                    if (icon) icon.textContent = isPw ? 'visibility_off' : 'visibility';
                });
            }
        })();
    </script>

</body>

</html>
