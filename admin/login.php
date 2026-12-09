
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

$error = '';

// Generate CSRF token
if (empty($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

// LOGIN PROCESS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        empty($csrfToken) ||
        !hash_equals($_SESSION['login_csrf'], $csrfToken)
    ) {
        $error = "Invalid request. Please refresh the page.";

    } elseif ($username === '' || $password === '') {
        $error = "Please enter your username and password.";

    } else {
        try {
            $stmt = $conn->prepare(
                "SELECT * FROM admins WHERE username = ? LIMIT 1"
            );

            $stmt->execute([$username]);
            $admin = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($admin && password_verify($password, $admin['password'])) {

                session_regenerate_id(true);

                $_SESSION['admin_id'] = $admin['admin_id'];
                $_SESSION['admin_username'] = $admin['username'];

                unset($_SESSION['login_csrf']);

                header("Location: dashboard.php");
                exit;

            } else {
                $error = "Invalid username or password.";
            }

        } catch (PDOException $e) {
            error_log("Admin Login Error: " . $e->getMessage());
            $error = "Unable to process login. Please try again.";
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
:root {
    --green: #123b2b;
    --green-dark: #0b291e;
    --emerald: #2e8b57;
    --mint: #8ed5a8;
    --text: #24372c;
    --muted: #718077;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    font-family: "Segoe UI", Arial, sans-serif;
    background: #f1f6f2;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 30px;
}

.login-wrapper {
    width: 100%;
    max-width: 1050px;
    min-height: 610px;
    display: grid;
    grid-template-columns: 1fr 1fr;
    background: white;
    border-radius: 25px;
    overflow: hidden;
    box-shadow: 0 25px 70px rgba(11,41,30,.13);
}

.login-visual {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    padding: 45px;
    color: white;
    background:
        linear-gradient(145deg, rgba(8,39,25,.94), rgba(18,59,43,.84)),
        url("/PinoyDex/images/philippine-forest.jpg") center/cover no-repeat;
    background-color: var(--green-dark);
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 25px;
    font-weight: 800;
}

.brand-icon {
    width: 45px;
    height: 45px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(255,255,255,.12);
    border: 1px solid rgba(255,255,255,.2);
    border-radius: 13px;
    font-size: 24px;
}

.visual-content {
    max-width: 420px;
}

.visual-label {
    color: var(--mint);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 3px;
    margin-bottom: 18px;
}

.visual-content h1 {
    font-size: clamp(36px, 4vw, 51px);
    line-height: 1.12;
    margin-bottom: 22px;
}

.visual-content p {
    color: #d3e5d8;
    font-size: 15px;
    line-height: 1.9;
}

.visual-footer {
    color: #b8d0bf;
    font-size: 12px;
}

.login-panel {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 55px 50px;
}

.login-form-container {
    width: 100%;
    max-width: 390px;
}

.welcome-label {
    color: var(--emerald);
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 2px;
    margin-bottom: 12px;
}

.login-form-container h2 {
    color: var(--green);
    font-size: 34px;
    margin-bottom: 12px;
}

.login-description {
    color: var(--muted);
    font-size: 14px;
    line-height: 1.7;
    margin-bottom: 35px;
}

.error-message {
    display: flex;
    gap: 10px;
    background: #fff0f0;
    color: #b42318;
    border: 1px solid #ffd4d4;
    border-radius: 10px;
    padding: 13px 15px;
    font-size: 13px;
    margin-bottom: 22px;
}

.form-group {
    margin-bottom: 22px;
}

.form-group label {
    display: block;
    color: var(--text);
    font-size: 13px;
    font-weight: 700;
    margin-bottom: 9px;
}

.input-wrapper {
    position: relative;
}

.form-control {
    width: 100%;
    height: 52px;
    padding: 0 15px;
    background: #f8faf8;
    border: 1px solid #dce6de;
    border-radius: 10px;
    outline: none;
    color: var(--text);
    font-size: 14px;
    transition: .25s;
}

.form-control:focus {
    background: white;
    border-color: var(--emerald);
    box-shadow: 0 0 0 4px rgba(46,139,87,.10);
}

.password-input {
    padding-right: 65px;
}

.toggle-password {
    position: absolute;
    top: 50%;
    right: 14px;
    transform: translateY(-50%);
    border: none;
    background: transparent;
    color: var(--emerald);
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
}

.login-button {
    width: 100%;
    height: 53px;
    margin-top: 8px;
    border: none;
    border-radius: 10px;
    background: var(--green);
    color: white;
    font-size: 14px;
    font-weight: 800;
    cursor: pointer;
    transition: .3s;
}

.login-button:hover {
    background: var(--emerald);
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(46,139,87,.20);
}

.security-note {
    text-align: center;
    margin-top: 25px;
    color: var(--muted);
    font-size: 12px;
}

.back-home {
    display: block;
    text-align: center;
    margin-top: 25px;
    color: var(--emerald);
    font-size: 13px;
    font-weight: 700;
    text-decoration: none;
}

.back-home:hover {
    color: var(--green-dark);
}

@media(max-width:800px) {
    body {
        padding: 18px;
    }

    .login-wrapper {
        max-width: 500px;
        grid-template-columns: 1fr;
    }

    .login-visual {
        min-height: 230px;
        padding: 25px;
    }

    .visual-content {
        margin-top: 40px;
    }

    .visual-content h1 {
        font-size: 32px;
    }

    .visual-footer {
        margin-top: 30px;
    }

    .login-panel {
        padding: 40px 28px;
    }
}

@media(max-width:400px) {
    .login-form-container h2 {
        font-size: 29px;
    }

    .login-panel {
        padding: 35px 20px;
    }
}
</style>
</head>

<body>

<div class="login-wrapper">

    <section class="login-visual">

        <div class="brand">
            <div class="brand-icon">🐍</div>
            <span>PinoyDex</span>
        </div>

        <div class="visual-content">
            <div class="visual-label">ADMINISTRATION PORTAL</div>

            <h1>
                Manage.<br>
                Protect.<br>
                Preserve.
            </h1>

            <p>
                Welcome to the PinoyDex Administration Portal.
                Manage Philippine snake records and help promote
                wildlife knowledge and conservation.
            </p>
        </div>

        <div class="visual-footer">
            Philippine Snake Information Directory
        </div>

    </section>

    <main class="login-panel">

        <div class="login-form-container">

            <div class="welcome-label">ADMIN ACCESS</div>

            <h2>Welcome Back</h2>

            <p class="login-description">
                Sign in to access your PinoyDex administration dashboard.
            </p>

            <?php if ($error !== ''): ?>
                <div class="error-message">
                    <span>⚠</span>
                    <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php">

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
                        class="form-control"
                        placeholder="Enter your username"
                        autocomplete="username"
                        required
                        autofocus
                        value="<?= htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="password">Password</label>

                    <div class="input-wrapper">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control password-input"
                            placeholder="Enter your password"
                            autocomplete="current-password"
                            required
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            onclick="togglePassword()"
                            id="toggleButton"
                        >
                            Show
                        </button>
                    </div>
                </div>

                <button type="submit" class="login-button">
                    Sign In to Dashboard →
                </button>

            </form>

            <div class="security-note">
                🔒 Secure Administrator Access
            </div>

            <a href="/PinoyDex/index.php" class="back-home">
                ← Back to Homepage
            </a>

        </div>

    </main>

</div>

<script>
function togglePassword() {
    const password = document.getElementById('password');
    const button = document.getElementById('toggleButton');

    if (password.type === 'password') {
        password.type = 'text';
        button.textContent = 'Hide';
    } else {
        password.type = 'password';
        button.textContent = 'Show';
    }
}
</script>

</body>
</html>
