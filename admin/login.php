
<?php
// ==========================================
// PINOYDEX ADMIN LOGIN
// XAMPP + RENDER + TIDB CLOUD
// ==========================================

// Detect HTTPS (including Render reverse proxy).
$isHttps = (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
    (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
);

// Start secure session before any HTML output.
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

// Determine project base path.
// Local: /PinoyDex
// Render: empty string
$basePath = rtrim(
    dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/login.php')),
    '/\\'
);

if ($basePath === '.' || $basePath === '/') {
    $basePath = '';
}

// Database connection.
require_once __DIR__ . '/../config/database.php';

$error = '';

// Create CSRF token.
if (empty($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

// Handle login form.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION['login_csrf'] ?? '', $csrfToken)
    ) {
        $error = 'Your session expired. Please refresh the page and try again.';

    } elseif ($username === '' || $password === '') {
        $error = 'Please enter your username and password.';

    } else {

        try {
            $stmt = $conn->prepare(
                "SELECT admin_id, username, password
                 FROM admins
                 WHERE username = ?
                 LIMIT 1"
            );

            $stmt->execute([$username]);
            $admin = $stmt->fetch(PDO::FETCH_ASSOC);

            $passwordValid = (
                $admin &&
                isset($admin['password']) &&
                is_string($admin['password']) &&
                password_verify($password, $admin['password'])
            );

            // Temporary diagnostic logs.
            // These do not log the password or password hash.
            if (!$admin) {
                error_log('PINOYDEX LOGIN: ADMIN NOT FOUND');

            } elseif (!isset($admin['password']) || !is_string($admin['password'])) {
                error_log('PINOYDEX LOGIN: INVALID PASSWORD FIELD');

            } elseif (!$passwordValid) {
                error_log('PINOYDEX LOGIN: PASSWORD VERIFY FAILED');

            } else {
                error_log('PINOYDEX LOGIN: PASSWORD VERIFY PASSED');
            }

            if ($passwordValid) {

                session_regenerate_id(true);

                $_SESSION['admin_id'] = $admin['admin_id'];
                $_SESSION['admin_username'] = $admin['username'];

                unset($_SESSION['login_csrf']);

                header('Location: ' . $basePath . '/admin/dashboard.php');
                exit;

            } else {
                $error = 'Invalid username or password.';
            }

        } catch (Throwable $e) {

            error_log('PINOYDEX LOGIN ERROR: ' . $e->getMessage());

            $error = 'Unable to process login. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login | PinoyDex</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            font-family: Arial, Helvetica, sans-serif;
            background:
                linear-gradient(rgba(5, 28, 20, .82), rgba(5, 28, 20, .88)),
                url("<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/images/philippine-forest.jpg")
                center/cover no-repeat,
                #102d22;
            color: #183629;
        }

        .login-container {
            width: 100%;
            max-width: 420px;
        }

        .login-card {
            background: #fff;
            padding: 38px 34px;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, .28);
        }

        .logo {
            width: 76px;
            height: 76px;
            margin: 0 auto 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 22px;
            background: #e8f5ec;
            font-size: 42px;
        }

        .heading {
            text-align: center;
            margin-bottom: 28px;
        }

        .heading h1 {
            color: #17442f;
            font-size: 27px;
            margin-bottom: 8px;
        }

        .heading p {
            color: #718078;
            font-size: 14px;
            line-height: 1.5;
        }

        .form-group {
            margin-bottom: 19px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: #294638;
            font-size: 13px;
            font-weight: 700;
        }

        input {
            width: 100%;
            height: 48px;
            padding: 0 14px;
            border: 1px solid #d8e3dc;
            border-radius: 10px;
            outline: none;
            font-size: 15px;
            color: #20392c;
            background: #fbfdfb;
        }

        input:focus {
            border-color: #34885b;
            box-shadow: 0 0 0 3px rgba(52, 136, 91, .12);
        }

        .password-wrap {
            position: relative;
        }

        .password-wrap input {
            padding-right: 65px;
        }

        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: #34885b;
            font-weight: 700;
            cursor: pointer;
        }

        .error-message {
            padding: 12px 14px;
            margin-bottom: 18px;
            border: 1px solid #f3c5c5;
            border-radius: 9px;
            background: #fff0f0;
            color: #a52c2c;
            font-size: 13px;
            line-height: 1.5;
        }

        .login-button {
            width: 100%;
            height: 49px;
            margin-top: 5px;
            border: none;
            border-radius: 10px;
            background: #1d6843;
            color: white;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            transition: .2s;
        }

        .login-button:hover {
            background: #145333;
            transform: translateY(-1px);
        }

        .footer {
            margin-top: 24px;
            text-align: center;
            color: #829087;
            font-size: 12px;
            line-height: 1.7;
        }

        .footer a {
            color: #28744b;
            text-decoration: none;
            font-weight: 700;
        }

        @media (max-width: 480px) {
            .login-card {
                padding: 30px 23px;
            }

            .heading h1 {
                font-size: 24px;
            }
        }
    </style>
</head>

<body>

<div class="login-container">
    <div class="login-card">

        <div class="logo">🐍</div>

        <div class="heading">
            <h1>PinoyDex Admin</h1>
            <p>Welcome back! Sign in to manage your Philippine snake database.</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="error-message">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="" autocomplete="on">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['login_csrf'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <div class="form-group">
                <label for="username">Username</label>
                <input
                    type="text"
                    id="username"
                    name="username"
                    placeholder="Enter your admin username"
                    value="<?= htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    autocomplete="username"
                    required
                    autofocus
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>

                <div class="password-wrap">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >

                    <button
                        type="button"
                        class="toggle-password"
                        id="togglePassword"
                    >Show</button>
                </div>
            </div>

            <button type="submit" class="login-button">
                Sign In
            </button>

        </form>

        <div class="footer">
            <p>Protected Admin Access</p>
            <p>
                <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/">
                    ← Back to PinoyDex Website
                </a>
            </p>
            <p>© <?= date('Y') ?> PinoyDex. All rights reserved.</p>
        </div>

    </div>
</div>

<script>
    const passwordInput = document.getElementById('password');
    const toggleButton = document.getElementById('togglePassword');

    toggleButton.addEventListener('click', function () {
        const isPassword = passwordInput.type === 'password';

        passwordInput.type = isPassword ? 'text' : 'password';
        toggleButton.textContent = isPassword ? 'Hide' : 'Show';
    });
</script>

</body>
</html>
