
<?php
require_once __DIR__ . '/config/database.php';

/* =========================================
   PINOYDEX - CONSERVATION PAGE
   DATABASE CONNECTED
========================================= */

function e($value): string {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

$conservationStatuses = [];
$totalProtectedSnakes = 0;
$statusError = false;

try {
    $stmt = $conn->query("
        SELECT
            cs.conservation_id,
            cs.status_name,
            cs.description,
            COUNT(s.snake_id) AS snake_count
        FROM conservation_status cs
        LEFT JOIN snakes s
            ON s.conservation_id = cs.conservation_id
        GROUP BY
            cs.conservation_id,
            cs.status_name,
            cs.description
        ORDER BY cs.status_name ASC
    ");

    $conservationStatuses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($conservationStatuses as $status) {
        $totalProtectedSnakes += (int)$status['snake_count'];
    }

} catch (PDOException $error) {
    $statusError = true;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description" content="Learn about Philippine snake conservation, wildlife protection, conservation status, and habitat preservation through PinoyDex.">

    <title>Conservation | PinoyDex</title>

    <style>
        /* =========================================
           PINOYDEX - FOREST GREEN & EMERALD THEME
        ========================================= */

        :root {
            --green: #123b2b;
            --green-dark: #0b291e;
            --green-light: #1d563d;
            --emerald: #16865a;
            --emerald-dark: #106b47;
            --mint: #8ed5a8;
            --white: #ffffff;
            --background: #f5f8f5;
            --text: #26382d;
            --muted: #68766d;
            --border: #e1ebe3;
            --soft-green: #eaf5ed;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
            scroll-padding-top: 110px;
        }

        body {
            font-family: "Segoe UI", Arial, sans-serif;
            background: var(--background);
            color: var(--text);
            line-height: 1.7;
            overflow-x: hidden;
        }

        a {
            text-decoration: none;
        }

        /* =========================================
           NAVIGATION
        ========================================= */

        .floating-nav {
            position: fixed;
            top: 18px;
            left: 50%;
            transform: translateX(-50%);
            width: calc(100% - 50px);
            max-width: 1250px;
            min-height: 72px;
            padding: 12px 25px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 25px;
            background: rgba(18, 59, 43, 0.92);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            border: 1px solid rgba(255,255,255,0.18);
            border-radius: 20px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.16);
            z-index: 1000;
        }

        .nav-logo {
            display: flex;
            align-items: center;
            gap: 9px;
            color: white;
            font-size: 23px;
            font-weight: 800;
            white-space: nowrap;
        }

        .nav-links {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 25px;
        }

        .nav-links a {
            color: rgba(255,255,255,0.9);
            font-size: 14px;
            font-weight: 600;
            transition: 0.3s;
        }

        .nav-links a:hover,
        .nav-links a.active {
            color: var(--mint);
        }

        .nav-admin {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 11px 19px;
            background: var(--mint);
            color: var(--green);
            border-radius: 10px;
            font-size: 13px;
            font-weight: 800;
            white-space: nowrap;
            transition: 0.3s;
        }

        .nav-admin:hover {
            background: white;
            transform: translateY(-2px);
        }

        /* =========================================
           HERO
        ========================================= */

        .hero {
            min-height: 620px;
            display: flex;
            align-items: center;
            padding: 140px 8% 90px;
            background:
                linear-gradient(
                    90deg,
                    rgba(7,35,23,0.96),
                    rgba(10,48,31,0.76)
                ),
                url("/PinoyDex/images/philippine-forest.jpg")
                center/cover no-repeat,
                var(--green-dark);
            color: white;
        }

        .hero-content {
            max-width: 750px;
        }

        .hero-label {
            display: inline-block;
            color: var(--mint);
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 3px;
            margin-bottom: 20px;
        }

        .hero h1 {
            font-size: clamp(42px, 6vw, 72px);
            line-height: 1.08;
            letter-spacing: -2px;
            margin-bottom: 24px;
        }

        .hero p {
            max-width: 610px;
            color: #e0eee5;
            font-size: 17px;
            line-height: 1.9;
            margin-bottom: 30px;
        }

        .hero-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 14px 24px;
            background: var(--mint);
            color: var(--green-dark);
            border-radius: 10px;
            font-weight: 800;
            transition: 0.3s;
        }

        .hero-button:hover {
            background: white;
            transform: translateY(-3px);
        }

        /* =========================================
           GENERAL SECTIONS
        ========================================= */

        .container {
            width: 90%;
            max-width: 1150px;
            margin: auto;
        }

        .section {
            padding: 85px 0;
        }

        .section-heading {
            max-width: 750px;
            margin-bottom: 38px;
        }

        .section-label {
            display: block;
            color: var(--emerald);
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 2px;
            margin-bottom: 12px;
        }

        .section-heading h2 {
            color: var(--green);
            font-size: clamp(28px, 4vw, 38px);
            line-height: 1.25;
            margin-bottom: 15px;
        }

        .section-heading p {
            color: var(--muted);
            font-size: 16px;
            line-height: 1.9;
        }

        /* =========================================
           CARDS
        ========================================= */

        .card-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 24px;
        }

        .info-card {
            display: flex;
            flex-direction: column;
            background: white;
            padding: 32px;
            border: 1px solid var(--border);
            border-radius: 18px;
            box-shadow: 0 8px 25px rgba(18,59,43,0.06);
            transition: 0.3s;
        }

        .info-card:hover {
            transform: translateY(-7px);
            box-shadow: 0 16px 35px rgba(18,59,43,0.12);
        }

        .card-icon {
            width: 62px;
            height: 62px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--soft-green);
            border-radius: 16px;
            font-size: 30px;
            margin-bottom: 23px;
        }

        .info-card h3 {
            color: var(--green);
            font-size: 20px;
            margin-bottom: 12px;
        }

        .info-card p {
            color: var(--muted);
            font-size: 15px;
            line-height: 1.9;
        }

        /* =========================================
           DATABASE STATUS
        ========================================= */

        .status-section {
            background: #ffffff;
        }

        .status-card {
            min-height: 100%;
        }

        .status-count {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            width: fit-content;
            margin-top: 22px;
            padding: 8px 13px;
            background: var(--soft-green);
            color: var(--green);
            border-radius: 9px;
            font-size: 13px;
            font-weight: 800;
        }

        .status-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: fit-content;
            margin-top: 18px;
            color: var(--emerald);
            font-size: 13px;
            font-weight: 800;
        }

        .status-link:hover {
            color: var(--green-dark);
        }

        .total-status {
            margin-top: 30px;
            padding: 28px;
            background: #e6f3e9;
            border: 1px solid #cfe5d4;
            border-radius: 18px;
            text-align: center;
        }

        .total-status span {
            display: block;
            color: var(--muted);
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 1px;
            margin-bottom: 6px;
        }

        .total-status strong {
            color: var(--green);
            font-size: 42px;
            line-height: 1.2;
        }

        .empty-state,
        .error-state {
            padding: 30px;
            background: #ffffff;
            border: 1px solid var(--border);
            border-radius: 16px;
            color: var(--muted);
            text-align: center;
            grid-column: 1 / -1;
        }

        /* =========================================
           THREATS
        ========================================= */

        .threats-section {
            background: #edf4ee;
        }

        .threat-list {
            display: grid;
            gap: 18px;
        }

        .threat-item {
            display: flex;
            align-items: flex-start;
            gap: 22px;
            background: white;
            padding: 26px 30px;
            border: 1px solid var(--border);
            border-radius: 16px;
        }

        .threat-icon {
            flex: 0 0 55px;
            width: 55px;
            height: 55px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--soft-green);
            border-radius: 14px;
            font-size: 27px;
        }

        .threat-content {
            flex: 1;
        }

        .threat-content h3 {
            color: var(--green);
            font-size: 19px;
            margin-bottom: 7px;
        }

        .threat-content p {
            color: var(--muted);
            font-size: 15px;
            line-height: 1.8;
        }

        /* =========================================
           HOW TO HELP
        ========================================= */

        /* =========================================
           SAFETY REMINDER
        ========================================= */

        .safety-section {
            padding: 65px 0 85px;
        }

        .safety-box {
            display: flex;
            align-items: flex-start;
            gap: 25px;
            padding: 35px;
            background: #e6f3e9;
            border: 1px solid #cfe5d4;
            border-left: 6px solid var(--emerald);
            border-radius: 16px;
        }

        .safety-icon {
            flex: 0 0 65px;
            width: 65px;
            height: 65px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: white;
            border-radius: 15px;
            font-size: 32px;
        }

        .safety-content {
            flex: 1;
        }

        .safety-content h2 {
            color: var(--green);
            font-size: 25px;
            margin-bottom: 10px;
        }

        .safety-content p {
            color: #52675a;
            font-size: 15px;
            line-height: 1.9;
        }

        /* =========================================
           FOOTER
        ========================================= */

        .footer {
            background: var(--green-dark);
            color: white;
            padding: 55px 20px 25px;
            text-align: center;
        }

        .footer h2 {
            font-size: 25px;
            margin-bottom: 8px;
        }

        .footer-description {
            color: #c3d5c8;
            margin-bottom: 22px;
        }

        .footer-links {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 25px;
            margin-bottom: 30px;
        }

        .footer-links a {
            color: var(--mint);
            font-size: 14px;
            font-weight: 600;
        }

        .footer-links a:hover {
            color: white;
        }

        .footer-bottom {
            border-top: 1px solid rgba(255,255,255,0.13);
            padding-top: 22px;
            color: #aebfb3;
            font-size: 13px;
        }

        /* =========================================
           RESPONSIVE DESIGN
        ========================================= */

        @media (max-width: 900px) {
            .floating-nav {
                gap: 15px;
                padding: 12px 17px;
            }

            .nav-links {
                gap: 13px;
            }

            .nav-links a {
                font-size: 12px;
            }

            .card-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 650px) {
            html {
                scroll-padding-top: 160px;
            }

            .floating-nav {
                top: 10px;
                width: calc(100% - 20px);
                padding: 12px;
                flex-wrap: wrap;
                justify-content: center;
                gap: 12px;
                border-radius: 16px;
            }

            .nav-logo {
                font-size: 19px;
            }

            .nav-links {
                order: 3;
                width: 100%;
                flex-wrap: wrap;
                justify-content: center;
                gap: 12px 17px;
            }

            .nav-links a {
                font-size: 12px;
            }

            .nav-admin {
                padding: 9px 13px;
                font-size: 11px;
            }

            .hero {
                min-height: 570px;
                padding: 175px 7% 75px;
            }

            .hero h1 {
                font-size: 43px;
                letter-spacing: -1px;
            }

            .hero p {
                font-size: 15px;
            }

            .container {
                width: calc(100% - 36px);
            }

            .section {
                padding: 60px 0;
            }

            .card-grid {
                grid-template-columns: 1fr;
            }

            .info-card {
                padding: 25px;
            }

            .threat-item {
                padding: 20px;
                gap: 14px;
            }

            .threat-icon {
                flex-basis: 45px;
                width: 45px;
                height: 45px;
                font-size: 23px;
            }

            .safety-box {
                flex-direction: column;
                padding: 25px;
            }

            .footer-links {
                gap: 15px;
            }
        }
    </style>
</head>

<body>

<!-- =========================================
     NAVIGATION
========================================= -->

<nav class="floating-nav">

    <a href="/PinoyDex/index.php" class="nav-logo">
        🐍 PinoyDex
    </a>

    <div class="nav-links">
        <a href="/PinoyDex/index.php#explore">Explore Snakes</a>
        <a href="/PinoyDex/index.php#features">Features</a>
        <a href="/PinoyDex/conservation.php" class="active">Conservation</a>
        <a href="/PinoyDex/index.php#about">About</a>
    </div>

    <a href="/PinoyDex/admin/login.php" class="nav-admin">
        Admin Login
    </a>

</nav>

<!-- =========================================
     HERO
========================================= -->

<header class="hero">

    <div class="hero-content">

        <span class="hero-label">
            PROTECT PHILIPPINE WILDLIFE
        </span>

        <h1>
            Protect Snakes.<br>
            Protect Nature.
        </h1>

        <p>
            Understanding the importance of snakes helps promote
            wildlife conservation and a healthier natural environment.
            Discover why protecting Philippine snakes matters.
        </p>

        <a href="#why-conserve" class="hero-button">
            Discover Why It Matters →
        </a>

    </div>

</header>

<main>

    <!-- =====================================
         WHY CONSERVATION
    ====================================== -->

    <section class="section" id="why-conserve">

        <div class="container">

            <div class="section-heading">

                <span class="section-label">
                    WHY CONSERVATION MATTERS
                </span>

                <h2>Why Protect Philippine Snakes?</h2>

                <p>
                    Snakes are an important part of Philippine ecosystems.
                    They help maintain ecological balance, regulate
                    animal populations, and contribute to biodiversity.
                </p>

            </div>

            <div class="card-grid">

                <article class="info-card">
                    <div class="card-icon">🌿</div>
                    <h3>Ecological Balance</h3>
                    <p>
                        Snakes help regulate populations of rodents
                        and other animals, supporting the balance
                        of natural ecosystems.
                    </p>
                </article>

                <article class="info-card">
                    <div class="card-icon">🐍</div>
                    <h3>Biodiversity</h3>
                    <p>
                        Philippine snakes are part of the country's
                        rich wildlife and natural biodiversity.
                        Each species has an important ecological role.
                    </p>
                </article>

                <article class="info-card">
                    <div class="card-icon">🌏</div>
                    <h3>Healthy Habitats</h3>
                    <p>
                        Protecting forests, wetlands, and other
                        natural habitats helps wildlife survive
                        and maintain healthy ecosystems.
                    </p>
                </article>

            </div>

        </div>

    </section>

    <!-- =====================================
         DATABASE CONSERVATION STATUS
    ====================================== -->

    <section class="section status-section" id="conservation-status">

        <div class="container">

            <div class="section-heading">

                <span class="section-label">
                    PHILIPPINE SNAKE DATABASE
                </span>

                <h2>Conservation Status Overview</h2>

                <p>
                    Explore the conservation classifications recorded
                    in the PinoyDex database and see how many snake
                    records belong to each status.
                </p>

            </div>

            <div class="card-grid">

                <?php if ($statusError): ?>

                    <div class="error-state">
                        <h3>Unable to Load Conservation Data</h3>
                        <p>
                            Please check the database connection
                            and try again.
                        </p>
                    </div>

                <?php elseif (!empty($conservationStatuses)): ?>

                    <?php foreach ($conservationStatuses as $status): ?>

                        <article class="info-card status-card">

                            <div class="card-icon">🌿</div>

                            <h3>
                                <?= e($status['status_name']) ?>
                            </h3>

                            <p>
                                <?= e(
                                    $status['description']
                                    ?: 'No description available.'
                                ) ?>
                            </p>

                            <span class="status-count">
                                🐍 <?= (int)$status['snake_count'] ?>
                                Snake Record(s)
                            </span>

                            <a
                                href="/PinoyDex/snakes.php?search=<?= urlencode($status['status_name']) ?>"
                                class="status-link"
                            >
                                Explore Snake Directory →
                            </a>

                        </article>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="empty-state">
                        <h3>No Conservation Status Available</h3>
                        <p>
                            Conservation records will appear here
                            once they are added to the database.
                        </p>
                    </div>

                <?php endif; ?>

            </div>

            <div class="total-status">

                <span>
                    TOTAL SNAKE RECORDS WITH CONSERVATION STATUS
                </span>

                <strong>
                    <?= $totalProtectedSnakes ?>
                </strong>

            </div>

        </div>

    </section>

    <!-- =====================================
         THREATS
    ====================================== -->

    <section class="section threats-section" id="threats">

        <div class="container">

            <div class="section-heading">

                <span class="section-label">
                    THREATS TO WILDLIFE
                </span>

                <h2>Challenges Facing Snakes</h2>

                <p>
                    Several human activities and environmental changes
                    can threaten snake populations and the natural
                    habitats where they live.
                </p>

            </div>

            <div class="threat-list">

                <article class="threat-item">

                    <div class="threat-icon">🌳</div>

                    <div class="threat-content">
                        <h3>Habitat Destruction</h3>

                        <p>
                            Deforestation, land conversion, and
                            development can reduce natural habitats
                            available to snakes and other wildlife.
                        </p>
                    </div>

                </article>

                <article class="threat-item">

                    <div class="threat-icon">🚫</div>

                    <div class="threat-content">
                        <h3>Illegal Wildlife Trade</h3>

                        <p>
                            Illegal collection and trading of wildlife
                            can put pressure on vulnerable species
                            and affect their populations.
                        </p>
                    </div>

                </article>

                <article class="threat-item">

                    <div class="threat-icon">⚠️</div>

                    <div class="threat-content">
                        <h3>Fear and Misunderstanding</h3>

                        <p>
                            Misidentification and unnecessary killing
                            can harm snakes that play important roles
                            in maintaining ecological balance.
                        </p>
                    </div>

                </article>

            </div>

        </div>

    </section>

    <!-- =====================================
         HOW TO HELP
    ====================================== -->

    <section class="section" id="how-to-help">

        <div class="container">

            <div class="section-heading">

                <span class="section-label">
                    BE PART OF THE SOLUTION
                </span>

                <h2>How Can We Help?</h2>

                <p>
                    Everyone can contribute to wildlife conservation
                    through responsible actions, education,
                    and environmental awareness.
                </p>

            </div>

            <div class="card-grid">

                <article class="info-card">
                    <div class="card-icon">📚</div>
                    <h3>Learn and Educate</h3>
                    <p>
                        Learn to recognize local wildlife and share
                        accurate information about snakes.
                        Education helps reduce fear and misinformation.
                    </p>
                </article>

                <article class="info-card">
                    <div class="card-icon">🌱</div>
                    <h3>Protect Habitats</h3>
                    <p>
                        Support environmental programs and responsible
                        practices that protect forests and other
                        natural habitats.
                    </p>
                </article>

                <article class="info-card">
                    <div class="card-icon">🤝</div>
                    <h3>Report Responsibly</h3>
                    <p>
                        Contact qualified wildlife authorities when
                        a snake needs professional assistance.
                        Never attempt to handle it yourself.
                    </p>
                </article>

            </div>

        </div>

    </section>

    <!-- =====================================
         SAFETY REMINDER
    ====================================== -->

    <section class="safety-section" id="wildlife-safety">

        <div class="container">

            <div class="safety-box">

                <div class="safety-icon">🛡️</div>

                <div class="safety-content">

                    <h2>Wildlife Safety Reminder</h2>

                    <p>
                        Never touch, capture, or attempt to handle
                        an unfamiliar snake. Keep a safe distance
                        and contact qualified wildlife authorities
                        when assistance is needed.
                    </p>

                </div>

            </div>

        </div>

    </section>

</main>

<!-- =========================================
     FOOTER
========================================= -->

<footer class="footer">

    <h2>🐍 PinoyDex</h2>

    <p class="footer-description">
        Philippine Snake Information Directory
    </p>

    <div class="footer-links">

        <a href="/PinoyDex/index.php">Home</a>

        <a href="/PinoyDex/snakes.php">Snake Directory</a>

        <a href="/PinoyDex/conservation.php">Conservation</a>

        <a href="/PinoyDex/index.php#about">About</a>

        <a href="/PinoyDex/admin/login.php">Admin Login</a>

    </div>

    <div class="footer-bottom">
        &copy; <?= date('Y') ?> PinoyDex. All Rights Reserved.
    </div>

</footer>

</body>
</html>
