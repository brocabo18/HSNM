<?php
session_start();
require_once 'config.php';

$error = '';
$success = '';
$mode = $_GET['mode'] ?? 'login'; // login, register, forgot

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF verification for all POST requests
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error = "Security validation failed. Please refresh the page and try again.";
    } elseif ($_POST['action'] === 'login') {
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';

        if ($username && $password) {
            if (!$pdo) {
                $error = "Database is unavailable. " . (defined('DB_ERROR') ? DB_ERROR : '');
            } else {
            try {
                $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND is_active = true LIMIT 1");
                $stmt->execute([$username]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password'])) {
                    session_regenerate_id(true); // Prevent Session Fixation
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['module_access'] = $user['module_access']; // JSON string from DB

                    $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
                    logAudit($pdo, 'user_login', "User $username logged in", 'user', $user['id']);

                    header("Location: " . BASE_URL . "/index");
                    exit;
                } else {
                    $error = "Invalid credentials or account is inactive.";
                }
            } catch (Exception $e) {
                $error = "System error: " . $e->getMessage();
            }
            }
        } else {
            $error = "Please enter username and password";
        }
    } elseif ($_POST['action'] === 'register') {
        $username = $_POST['username'] ?? '';
        $email = $_POST['email'] ?? '';
        $full_name = $_POST['full_name'] ?? '';
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if ($username && $password && $email) {
            if ($password !== $confirm) {
                $error = "Passwords do not match.";
            } else {
                try {
                    $hashed = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("INSERT INTO users (username, password, email, full_name, role) VALUES (?, ?, ?, ?, 'viewer')");
                    $stmt->execute([$username, $hashed, $email, $full_name]);
                    $success = "Registration successful! You can now login.";
                    $mode = 'login';
                } catch (Exception $e) {
                    $error = "Username or email already exists.";
                }
            }
        } else {
            $error = "All fields are required.";
        }
    } elseif ($_POST['action'] === 'forgot') {
        // Simplified: Admin will need to reset password in Settings
        $username = $_POST['username'] ?? '';
        if ($username) {
            $success = "Password reset request received. Please contact your administrator.";
        } else {
            $error = "Please enter your username.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars(ucfirst($mode)) ?> - <?= APP_NAME ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= BASE_URL ?>/assets/favicon.svg">
    <script>
        if (localStorage.getItem('theme') === 'light') {
            document.documentElement.classList.remove('dark');
        }
    </script>
    <!-- Tailwind CSS (Offline / Local Intranet) -->
    <script src="<?= BASE_URL ?>/assets/js/tailwind.js"></script>
    <!-- Local Fonts (Inter & Material Symbols Outlined) -->
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/fonts.css">
    <script>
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
                        'light-secondary-container': '#B7EBCE',
                        'light-error': '#BA1A1A',
                        'light-error-container': '#FFDAD6',
                        'light-on-error-container': '#93000A',
                        'light-background': '#F8F9FF',
                        'light-on-background': '#151C26',
                        'light-surface': '#F8F9FF',
                        'light-surface-container-lowest': '#FFFFFF',
                        'light-surface-container-low': '#EFF4FF',
                        'light-surface-container': '#E7EEFD',
                        'light-surface-container-high': '#E2E8F7',
                        'light-on-surface': '#151C26',
                        'light-on-surface-variant': '#3C4A42',
                        'light-outline': '#6C7A71',
                        'light-outline-variant': '#BBCABF',
                        'dark-primary': '#4EDEA3',
                        'dark-on-primary': '#003824',
                        'dark-primary-container': '#10B981',
                        'dark-on-primary-container': '#00422B',
                        'dark-error': '#FFB4AB',
                        'dark-error-container': '#93000A',
                        'dark-on-error-container': '#FFDAD6',
                        'dark-background': '#0D141E',
                        'dark-on-background': '#DCE3F1',
                        'dark-surface': '#0D141E',
                        'dark-surface-container-lowest': '#080F18',
                        'dark-surface-container-low': '#151C26',
                        'dark-surface-container': '#19202A',
                        'dark-surface-container-high': '#232A35',
                        'dark-on-surface': '#DCE3F1',
                        'dark-on-surface-variant': '#BBCABF',
                        'dark-outline': '#86948A',
                        'dark-outline-variant': '#3C4A42',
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
                    },
                    fontFamily: {
                        'display': ['Inter', 'sans-serif'],
                        'headline': ['Inter', 'sans-serif'],
                        'title': ['Inter', 'sans-serif'],
                        'body': ['Inter', 'sans-serif'],
                        'label': ['Inter', 'sans-serif'],
                        'mono': ['ui-monospace', 'SFMono-Regular', 'Menlo', 'Monaco', 'Consolas', 'monospace'],
                    }
                }
            }
        }
    </script>
</head>

<body class="bg-light-background dark:bg-dark-background text-light-on-background dark:text-dark-on-background font-body antialiased flex items-center justify-center min-h-screen p-gutter-md">

    <div class="w-full max-w-md">
        <div class="text-center mb-8">
            <div class="inline-flex items-center justify-center w-12 h-12 rounded-lg bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant text-light-primary dark:text-dark-primary mb-4">
                <span class="material-symbols-outlined text-[24px]">hub</span>
            </div>
            <h1 class="font-headline text-[24px] leading-8 font-bold tracking-tight text-light-on-surface dark:text-dark-on-surface"><?= APP_NAME ?></h1>
            <p class="text-[13px] text-light-outline dark:text-dark-outline mt-1.5">
                <?php if ($mode === 'register'): ?>
                    Create a new account
                <?php elseif ($mode === 'forgot'): ?>
                    Reset your password
                <?php else: ?>
                    Sign in to access the unified network management workspace
                <?php endif; ?>
            </p>
        </div>

        <div class="bg-light-surface-container-low dark:bg-dark-surface-container-low border border-light-outline-variant dark:border-dark-outline-variant rounded-md p-6 sm:p-8 shadow-sm">
            <?php if ($error): ?>
                <div class="mb-5 px-3.5 py-2.5 rounded bg-light-error-container/60 dark:bg-dark-error-container/40 border border-light-error/30 dark:border-dark-error/30 text-light-on-error-container dark:text-dark-error text-xs font-semibold flex items-center gap-2">
                    <span class="material-symbols-outlined text-[16px] shrink-0">error</span>
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
            <?php elseif (!$pdo): ?>
                <div class="mb-5 px-3.5 py-2.5 rounded bg-light-error-container/60 dark:bg-dark-error-container/40 border border-light-error/30 dark:border-dark-error/30 text-light-on-error-container dark:text-dark-error text-xs font-semibold flex items-center gap-2">
                    <span class="material-symbols-outlined text-[16px] shrink-0">database</span>
                    <span>Database is offline: <?= defined('DB_ERROR') ? htmlspecialchars(DB_ERROR) : 'Unknown error' ?></span>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="mb-5 px-3.5 py-2.5 rounded bg-emerald-500/15 border border-emerald-500/30 text-light-primary dark:text-dark-primary text-xs font-semibold flex items-center gap-2">
                    <span class="material-symbols-outlined text-[16px] shrink-0">check_circle</span>
                    <span><?= htmlspecialchars($success) ?></span>
                </div>
            <?php endif; ?>

            <?php
            $inputCls = 'w-full bg-light-surface-container-lowest dark:bg-dark-surface-container-lowest border border-light-outline-variant dark:border-dark-outline-variant rounded px-3.5 py-2.5 text-sm text-light-on-surface dark:text-dark-on-surface placeholder-light-outline dark:placeholder-dark-outline focus:outline-none focus:border-light-primary dark:focus:border-dark-primary focus:ring-1 focus:ring-light-primary dark:focus:ring-dark-primary transition-colors';
            $labelCls = 'block text-xs font-medium text-light-on-surface-variant dark:text-dark-on-surface-variant mb-1.5';
            $btnCls   = 'w-full bg-light-primary-container hover:opacity-90 text-light-on-primary-container font-semibold text-sm py-2.5 px-4 rounded transition-opacity flex items-center justify-center gap-2';
            ?>

            <?php if ($mode === 'login'): ?>
                <!-- Login Form -->
                <form method="POST" class="space-y-4">
                    <input type="hidden" name="action" value="login">
                    <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                    <div>
                        <label class="<?= $labelCls ?>">Username</label>
                        <input type="text" name="username" required autofocus class="<?= $inputCls ?>" placeholder="Enter your username">
                    </div>
                    <div>
                        <label class="<?= $labelCls ?>">Password</label>
                        <div class="relative">
                            <input type="password" name="password" required class="<?= $inputCls ?> pr-10" placeholder="Enter your password">
                            <button type="button" data-toggle-password class="absolute right-2.5 top-1/2 -translate-y-1/2 text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface" title="Toggle password visibility">
                                <span class="material-symbols-outlined text-[18px]">visibility</span>
                            </button>
                        </div>
                    </div>
                    <button type="submit" class="<?= $btnCls ?>">
                        <span class="material-symbols-outlined text-[18px]">login</span>
                        Sign In
                    </button>
                </form>

                <div class="mt-5 pt-4 border-t border-light-outline-variant dark:border-dark-outline-variant flex items-center justify-between text-xs">
                    <a href="?mode=forgot" class="text-light-outline dark:text-dark-outline hover:text-light-primary dark:hover:text-dark-primary transition-colors">Forgot Password?</a>
                    <a href="?mode=register" class="text-light-primary dark:text-dark-primary hover:underline font-semibold">Create Account</a>
                </div>

            <?php elseif ($mode === 'register'): ?>
                <!-- Registration Form -->
                <form method="POST" class="space-y-3.5">
                    <input type="hidden" name="action" value="register">
                    <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                    <div>
                        <label class="<?= $labelCls ?>">Username</label>
                        <input type="text" name="username" required autofocus class="<?= $inputCls ?>">
                    </div>
                    <div>
                        <label class="<?= $labelCls ?>">Email</label>
                        <input type="email" name="email" required class="<?= $inputCls ?>">
                    </div>
                    <div>
                        <label class="<?= $labelCls ?>">Full Name</label>
                        <input type="text" name="full_name" class="<?= $inputCls ?>">
                    </div>
                    <div>
                        <label class="<?= $labelCls ?>">Password</label>
                        <div class="relative">
                            <input type="password" name="password" required class="<?= $inputCls ?> pr-10">
                            <button type="button" data-toggle-password class="absolute right-2.5 top-1/2 -translate-y-1/2 text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface" title="Toggle password visibility">
                                <span class="material-symbols-outlined text-[18px]">visibility</span>
                            </button>
                        </div>
                    </div>
                    <div>
                        <label class="<?= $labelCls ?>">Confirm Password</label>
                        <div class="relative">
                            <input type="password" name="confirm_password" required class="<?= $inputCls ?> pr-10">
                            <button type="button" data-toggle-password class="absolute right-2.5 top-1/2 -translate-y-1/2 text-light-outline dark:text-dark-outline hover:text-light-on-surface dark:hover:text-dark-on-surface" title="Toggle password visibility">
                                <span class="material-symbols-outlined text-[18px]">visibility</span>
                            </button>
                        </div>
                    </div>
                    <button type="submit" class="<?= $btnCls ?> mt-2">
                        <span class="material-symbols-outlined text-[18px]">person_add</span>
                        Create Account
                    </button>
                </form>

                <div class="mt-5 pt-4 border-t border-light-outline-variant dark:border-dark-outline-variant text-center text-xs">
                    <a href="?mode=login" class="text-light-outline dark:text-dark-outline hover:text-light-primary dark:hover:text-dark-primary transition-colors">Already have an account? <span class="font-semibold text-light-primary dark:text-dark-primary">Sign In</span></a>
                </div>

            <?php else: // forgot password ?>
                <!-- Forgot Password Form -->
                <form method="POST" class="space-y-4">
                    <input type="hidden" name="action" value="forgot">
                    <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                    <div>
                        <label class="<?= $labelCls ?>">Username</label>
                        <input type="text" name="username" required autofocus class="<?= $inputCls ?>" placeholder="Enter your username">
                    </div>
                    <p class="text-xs text-light-outline dark:text-dark-outline">Please contact your system administrator to reset your password.</p>
                    <button type="submit" class="<?= $btnCls ?>">
                        <span class="material-symbols-outlined text-[18px]">lock_reset</span>
                        Request Reset
                    </button>
                </form>

                <div class="mt-5 pt-4 border-t border-light-outline-variant dark:border-dark-outline-variant text-center text-xs">
                    <a href="?mode=login" class="text-light-outline dark:text-dark-outline hover:text-light-primary dark:hover:text-dark-primary transition-colors">Back to <span class="font-semibold text-light-primary dark:text-dark-primary">Sign In</span></a>
                </div>
            <?php endif; ?>
        </div>

        <p class="text-center text-xs text-light-outline dark:text-dark-outline mt-6 flex items-center justify-center gap-2">
            <span>&copy; <?= date('Y') ?> IHOMS-MIKE. All rights reserved.</span>
            <span class="px-2 py-0.5 rounded text-[11px] font-mono bg-light-surface-container-low dark:bg-dark-surface-container-low text-light-on-surface-variant dark:text-dark-on-surface-variant border border-light-outline-variant dark:border-dark-outline-variant">
                <?= $pdo ? getAppVersion($pdo) : 'v1.16.0' ?>
            </span>
        </p>
    </div>

    <script>
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-toggle-password]');
            if (!btn) return;
            var wrap = btn.parentElement;
            var input = wrap ? wrap.querySelector('input') : null;
            if (!input) return;
            var isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            var icon = btn.querySelector('.material-symbols-outlined');
            if (icon) icon.textContent = isHidden ? 'visibility_off' : 'visibility';
        });
    </script>
</body>

</html>