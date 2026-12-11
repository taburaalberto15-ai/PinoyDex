<?php
// ==========================================
// PINOYDEX ADMIN LOGIN
// Local XAMPP + Render + TiDB Cloud
// ==========================================

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
    );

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

// Detect project base path.
$basePath = rtrim(
    dirname(dirname($_SERVER['SCRIPT_NAME'])),
    '/\\'
);

// Database connection.

require_once __DIR__ . '/../config/database.php';

$error = '';

// Generate CSRF token.
if (empty($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

// ==========================================
// LOGIN PROCESS
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        empty($csrfToken) ||
        !hash_equals($_SESSION['login_csrf'], $csrfToken)
    ) {
        $error = 'Invalid request. Please refresh the page.';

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

            // Verify the submitted password against the saved hash.
            if (
                $admin &&
                isset($admin['password']) &&
                is_string($admin['password']) &&
                password_verify($password, $admin['password'])
            ) {

                session_regenerate_id(true);

                $_SESSION['admin_id'] = $admin['admin_id'];
                $_SESSION['admin_username'] = $admin['username'];

                // Remove login CSRF token after successful login.
                unset($_SESSION['login_csrf']);

                // Redirect to admin dashboard.
                header(
                    "Location: " . $basePath . "/admin/dashboard.php"
                );
                exit;

            } else {

            error_log('PINOYDEX CHECK: ' . (empty($admin) ? 'ADMIN NOT FOUND' : 'PASSWORD MISMATCH')
    . ' | DB=' . $conn->query('SELECT DATABASE()')->fetchColumn());
                $error = 'Invalid username or password.';
            }

        } catch (Throwable $e) {

            error_log('PinoyDex Admin Login Error: ' . $e->getMessage());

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

        /* ---------- Page load: the one orchestrated entrance ---------- */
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
            animation: cardIn .8s cubic-bezier(.2,.8,.2,1) both;
        }

        @keyframes cardIn {
            from { opacity: 0; transform: translateY(24px) scale(.985); }
            to   { opacity: 1; transform: none; }
        }

        /* ---------- Visual panel (live snake lives here) ---------- */
        .login-visual {
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 45px;
            color: white;
            background:
                linear-gradient(145deg, rgba(8,39,25,.94), rgba(18,59,43,.84)),
            url("<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/images/philippine-forest.jpg") center/cover no-repeat;
            background-color: var(--green-dark);
        }

        #snakeCanvas {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            z-index: 0;
            pointer-events: none;
        }

        .login-visual > *:not(canvas) {
            position: relative;
            z-index: 1;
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
            animation: iconSway 4s ease-in-out infinite;
        }

        @keyframes iconSway {
            0%, 100% { transform: rotate(-6deg); }
            50%      { transform: rotate(6deg); }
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

        /* Headline lines reveal one after another */
        .visual-content h1 .line {
            display: block;
            opacity: 0;
            transform: translateX(-22px);
            animation: lineIn .7s cubic-bezier(.2,.8,.2,1) forwards;
        }
        .visual-content h1 .line:nth-child(1) { animation-delay: .35s; }
        .visual-content h1 .line:nth-child(2) { animation-delay: .55s; }
        .visual-content h1 .line:nth-child(3) { animation-delay: .75s; }

        @keyframes lineIn {
            to { opacity: 1; transform: none; }
        }

        .visual-content p {
            color: #d3e5d8;
            font-size: 15px;
            line-height: 1.9;
            text-shadow: 0 1px 8px rgba(8,39,25,.6);
        }

        .visual-footer {
            color: #b8d0bf;
            font-size: 12px;
            display: flex;
            align-items: center;
            gap: 9px;
        }

        /* Live indicator */
        .live-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--mint);
            box-shadow: 0 0 0 0 rgba(142,213,168,.7);
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%   { box-shadow: 0 0 0 0 rgba(142,213,168,.6); }
            70%  { box-shadow: 0 0 0 10px rgba(142,213,168,0); }
            100% { box-shadow: 0 0 0 0 rgba(142,213,168,0); }
        }

        /* ---------- Form panel ---------- */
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
            animation: shake .5s cubic-bezier(.36,.07,.19,.97) both;
        }

        @keyframes shake {
            10%, 90% { transform: translateX(-2px); }
            20%, 80% { transform: translateX(4px); }
            30%, 50%, 70% { transform: translateX(-7px); }
            40%, 60% { transform: translateX(7px); }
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
            transition: color .25s;
        }

        .form-group:focus-within label {
            color: var(--emerald);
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
            border-radius: 6px;
            padding: 4px 6px;
        }

        .toggle-password:focus-visible,
        .login-button:focus-visible,
        .back-home:focus-visible {
            outline: 3px solid rgba(46,139,87,.45);
            outline-offset: 2px;
        }

        .caps-warning {
            display: none;
            margin-top: 8px;
            color: #b54708;
            font-size: 12px;
            font-weight: 600;
        }

        .caps-warning.show {
            display: block;
            animation: lineIn .3s ease both;
        }

        .login-button {
            position: relative;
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
            overflow: hidden;
            transition: .3s;
        }

        /* Light sweep on hover */
        .login-button::after {
            content: "";
            position: absolute;
            top: 0;
            left: -80%;
            width: 50%;
            height: 100%;
            background: linear-gradient(100deg, transparent, rgba(255,255,255,.25), transparent);
            transform: skewX(-20deg);
        }

        .login-button:hover {
            background: var(--emerald);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(46,139,87,.20);
        }

        .login-button:hover::after {
            left: 130%;
            transition: left .7s ease;
        }

        .login-button:active {
            transform: translateY(0);
        }

        /* Loading state after pressing Sign In */
        .login-button.loading {
            pointer-events: none;
            background: var(--emerald);
        }

        .login-button .spinner {
            display: none;
            width: 18px;
            height: 18px;
            margin: 0 auto;
            border: 2.5px solid rgba(255,255,255,.35);
            border-top-color: white;
            border-radius: 50%;
            animation: spin .7s linear infinite;
        }

        .login-button.loading .btn-text { display: none; }
        .login-button.loading .spinner  { display: block; }

        @keyframes spin {
            to { transform: rotate(360deg); }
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
            transition: .25s;
        }

        .back-home:hover {
            color: var(--green-dark);
            letter-spacing: .3px;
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
                min-height: 300px;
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

        /* Respect people who turn off motion */
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: .01ms !important;
            }
        }
        </style>
        </head>

        <body>

        <div class="login-wrapper">

            <section class="login-visual" id="visualPanel">

                <!-- Live animation: snake + fireflies -->
                <canvas id="snakeCanvas" aria-hidden="true"></canvas>

                <div class="brand">
                    <div class="brand-icon">🐍</div>
                    <span>PinoyDex</span>
                </div>

                <div class="visual-content">
                    <div class="visual-label">ADMINISTRATION PORTAL</div>

                    <h1>
                        <span class="line">Manage.</span>
                        <span class="line">Protect.</span>
                        <span class="line">Preserve.</span>
                    </h1>

                    <p>
                        Welcome to the PinoyDex Administration Portal.
                        Manage Philippine snake records and help promote
                        wildlife knowledge and conservation.
                    </p>
                </div>

                <div class="visual-footer">
                    <span class="live-dot"></span>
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
                        <div class="error-message" role="alert">
                            <span>⚠</span>
                            <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    <?php endif; ?>

                    <form method="POST"
            action="<?= htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8') ?>"
            id="loginForm">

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

                            <div class="caps-warning" id="capsWarning">Caps Lock is on.</div>
                        </div>

                        <button type="submit" class="login-button" id="loginButton">
                            <span class="btn-text">Sign In to Dashboard →</span>
                            <span class="spinner" aria-hidden="true"></span>
                        </button>

                    </form>

                    <div class="security-note">
                        🔒 Secure Administrator Access
                    </div>

                <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/" class="back-home">
            ← Back to Homepage
        </a>

                </div>

            </main>

        </div>

        <script>
        // ---------- Show / hide password ----------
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

        // ---------- Caps Lock warning ----------
        (function () {
            const pw = document.getElementById('password');
            const warn = document.getElementById('capsWarning');
            const check = function (e) {
                if (e.getModifierState) {
                    warn.classList.toggle('show', e.getModifierState('CapsLock'));
                }
            };
            pw.addEventListener('keydown', check);
            pw.addEventListener('keyup', check);
            pw.addEventListener('blur', function () { warn.classList.remove('show'); });
        })();

        // ---------- Loading state on submit ----------
        document.getElementById('loginForm').addEventListener('submit', function () {
            document.getElementById('loginButton').classList.add('loading');
        });

        // ---------- Live snake animation ----------
        (function () {
            const panel  = document.getElementById('visualPanel');
            const canvas = document.getElementById('snakeCanvas');
            const ctx    = canvas.getContext('2d');
            const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            let W = 0, H = 0, dpr = 1;
            let mouse = null;          // pointer position inside the panel
            let t = 0;                 // time
            let angle = 0;             // head heading
            let tongue = 0;            // tongue flick timer

            const SEGMENTS = 46;
            const SPACING  = 11;
            const body = [];           // body[0] = head

            // Fireflies
            const flies = [];

            function resize() {
                const r = panel.getBoundingClientRect();
                dpr = Math.min(window.devicePixelRatio || 1, 2);
                W = r.width;
                H = r.height;
                canvas.width  = W * dpr;
                canvas.height = H * dpr;
                ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

                if (!body.length) {
                    for (let i = 0; i < SEGMENTS; i++) {
                        body.push({ x: W * 0.5 - i * SPACING, y: H * 0.8 });
                    }
                }
                if (!flies.length) {
                    for (let i = 0; i < 26; i++) {
                        flies.push({
                            x: Math.random() * W,
                            y: Math.random() * H,
                            r: Math.random() * 1.8 + 0.6,
                            s: Math.random() * 0.25 + 0.05,
                            p: Math.random() * Math.PI * 2
                        });
                    }
                }
            }

            panel.addEventListener('pointermove', function (e) {
                const r = panel.getBoundingClientRect();
                mouse = { x: e.clientX - r.left, y: e.clientY - r.top };
            });
            panel.addEventListener('pointerleave', function () { mouse = null; });

            function target() {
                if (mouse) return mouse;
                // Wander around the panel when nobody is pointing
                return {
                    x: W * 0.5 + Math.cos(t * 0.45) * W * 0.34,
                    y: H * 0.5 + Math.sin(t * 0.7)  * H * 0.34
                };
            }

            function step(dt) {
                const head = body[0];
                const tg = target();
                const desired = Math.atan2(tg.y - head.y, tg.x - head.x);

                // Steer smoothly toward target, plus a side-to-side slither wobble
                let diff = desired - angle;
                while (diff >  Math.PI) diff -= Math.PI * 2;
                while (diff < -Math.PI) diff += Math.PI * 2;
                angle += diff * Math.min(1, dt * 2.6) + Math.sin(t * 5) * 0.045;

                const dist  = Math.hypot(tg.x - head.x, tg.y - head.y);
                const speed = Math.min(150, 40 + dist * 0.9);   // slows down near the target
                head.x += Math.cos(angle) * speed * dt;
                head.y += Math.sin(angle) * speed * dt;

                // Keep head inside the panel
                head.x = Math.max(10, Math.min(W - 10, head.x));
                head.y = Math.max(10, Math.min(H - 10, head.y));

                // Each segment follows the one in front
                for (let i = 1; i < body.length; i++) {
                    const prev = body[i - 1], cur = body[i];
                    const dx = prev.x - cur.x, dy = prev.y - cur.y;
                    const d = Math.hypot(dx, dy) || 1;
                    cur.x = prev.x - (dx / d) * SPACING;
                    cur.y = prev.y - (dy / d) * SPACING;
                }

                tongue -= dt;
                if (tongue < -2.2) tongue = 0.35;   // flick every couple of seconds
            }

            function drawFlies() {
                for (const f of flies) {
                    f.y -= f.s;
                    f.x += Math.sin(t * 0.6 + f.p) * 0.2;
                    if (f.y < -4) { f.y = H + 4; f.x = Math.random() * W; }
                    const a = 0.25 + 0.55 * (0.5 + 0.5 * Math.sin(t * 1.8 + f.p));
                    ctx.beginPath();
                    ctx.fillStyle = 'rgba(142,213,168,' + a.toFixed(3) + ')';
                    ctx.shadowColor = 'rgba(142,213,168,.9)';
                    ctx.shadowBlur = 8;
                    ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
                    ctx.fill();
                }
                ctx.shadowBlur = 0;
            }

            function drawSnake() {
                // Body: tail to head so the head sits on top
                for (let i = body.length - 1; i >= 0; i--) {
                    const p = body[i];
                    const k = i / (body.length - 1);                // 0 head -> 1 tail
                    const radius = 3 + (1 - Math.pow(k, 1.4)) * 8;  // tapered
                    const band = Math.floor(i / 3) % 2 === 0;

                    ctx.beginPath();
                    ctx.fillStyle = band
                        ? 'rgba(46,139,87,' + (0.95 - k * 0.45).toFixed(2) + ')'
                        : 'rgba(142,213,168,' + (0.9 - k * 0.5).toFixed(2) + ')';
                    ctx.shadowColor = 'rgba(142,213,168,.35)';
                    ctx.shadowBlur = 10;
                    ctx.arc(p.x, p.y, radius, 0, Math.PI * 2);
                    ctx.fill();
                }
                ctx.shadowBlur = 0;

                // Head details
                const h = body[0];
                const nx = Math.cos(angle), ny = Math.sin(angle);   // forward
                const sx = -ny, sy = nx;                            // sideways

                // Tongue flick
                if (tongue > 0) {
                    const len = 14 * Math.sin((tongue / 0.35) * Math.PI);
                    const bx = h.x + nx * 10, by = h.y + ny * 10;
                    const tx = bx + nx * len, ty = by + ny * len;
                    ctx.strokeStyle = '#ff6b6b';
                    ctx.lineWidth = 1.6;
                    ctx.lineCap = 'round';
                    ctx.beginPath();
                    ctx.moveTo(bx, by);
                    ctx.lineTo(tx, ty);
                    ctx.moveTo(tx, ty);
                    ctx.lineTo(tx + nx * 4 + sx * 3, ty + ny * 4 + sy * 3);
                    ctx.moveTo(tx, ty);
                    ctx.lineTo(tx + nx * 4 - sx * 3, ty + ny * 4 - sy * 3);
                    ctx.stroke();
                }

                // Eyes
                for (const side of [-1, 1]) {
                    const ex = h.x + nx * 3 + sx * 5 * side;
                    const ey = h.y + ny * 3 + sy * 5 * side;
                    ctx.beginPath();
                    ctx.fillStyle = '#fff6c9';
                    ctx.arc(ex, ey, 2.6, 0, Math.PI * 2);
                    ctx.fill();
                    ctx.beginPath();
                    ctx.fillStyle = '#0b291e';
                    ctx.arc(ex + nx * 0.8, ey + ny * 0.8, 1.2, 0, Math.PI * 2);
                    ctx.fill();
                }
            }

            let last = performance.now();
            function frame(now) {
                const dt = Math.min(0.05, (now - last) / 1000);
                last = now;
                t += dt;

                ctx.clearRect(0, 0, W, H);
                drawFlies();
                step(dt);
                drawSnake();

                requestAnimationFrame(frame);
            }

            resize();
            window.addEventListener('resize', resize);

            if (reduce) {
                // Static pose for people who prefer reduced motion
                for (let i = 0; i < 60; i++) step(0.05);
                drawFlies();
                drawSnake();
            } else {
                requestAnimationFrame(frame);
            }
        })();
        </script>

        </body>
        </html>