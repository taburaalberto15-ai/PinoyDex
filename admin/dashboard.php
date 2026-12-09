
        <?php

        // =====================================================
        // PINOYDEX ADMIN DASHBOARD
        // MIDNIGHT OCEAN THEME
        // =====================================================

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // ADMIN AUTHENTICATION
        if (!isset($_SESSION['admin_id'])) {
            header("Location: login.php");
            exit;
        }

        require_once __DIR__ . '/../config/database.php';

        // =====================================================
        // HELPER
        // =====================================================

        function h($value): string {
            return htmlspecialchars(
                (string)($value ?? ''),
                ENT_QUOTES,
                'UTF-8'
            );
        }

        $adminName = $_SESSION['admin_username']
            ?? $_SESSION['username']
            ?? 'Administrator';

        $databaseError = false;

        // DEFAULT STATISTICS
        $total = 0;
        $venomous = 0;
        $nonVenomous = 0;
        $totalCategories = 0;
        $totalHabitats = 0;
        $totalConservation = 0;
        $totalImages = 0;

        $snakes = [];

        try {

            // =================================================
            // SNAKE STATISTICS
            // =================================================

            $stats = $conn->query("
                SELECT
                    COUNT(*) AS total,
                    COALESCE(SUM(venomous = 'Yes'), 0) AS venomous,
                    COALESCE(SUM(venomous = 'No'), 0) AS non_venomous
                FROM snakes
            ")->fetch(PDO::FETCH_ASSOC);

            $total = (int)$stats['total'];
            $venomous = (int)$stats['venomous'];
            $nonVenomous = (int)$stats['non_venomous'];

            // =================================================
            // CATEGORY COUNT
            // =================================================

            $totalCategories = (int)$conn->query("
                SELECT COUNT(*)
                FROM snake_categories
            ")->fetchColumn();

            // =================================================
            // HABITAT COUNT
            // =================================================

            $totalHabitats = (int)$conn->query("
                SELECT COUNT(*)
                FROM habitats
            ")->fetchColumn();

            // =================================================
            // CONSERVATION COUNT
            // =================================================

            $totalConservation = (int)$conn->query("
                SELECT COUNT(*)
                FROM conservation_status
            ")->fetchColumn();

            // =================================================
            // IMAGE COUNT
            // =================================================

            $totalImages = (int)$conn->query("
                SELECT COUNT(DISTINCT snake_id)
                FROM snake_images
            ")->fetchColumn();

            // =================================================
            // RECENTLY ADDED SNAKES
            // =================================================

            $stmt = $conn->query("
                SELECT
                    s.snake_id,
                    s.common_name,
                    s.scientific_name,
                    s.venomous,
                    s.created_at,
                    c.category_name,
                    h.habitat_name,
                    cs.status_name,

                    (
                        SELECT si.image_path
                        FROM snake_images si
                        WHERE si.snake_id = s.snake_id
                        ORDER BY si.image_id DESC
                        LIMIT 1
                    ) AS image_path

                FROM snakes s

                LEFT JOIN snake_categories c
                    ON s.category_id = c.category_id

                LEFT JOIN habitats h
                    ON s.habitat_id = h.habitat_id

                LEFT JOIN conservation_status cs
                    ON s.conservation_id = cs.conservation_id

                ORDER BY s.snake_id DESC

                LIMIT 5
            ");

            $snakes = $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (Throwable $e) {

            $databaseError = true;
        }

        ?>

        <!DOCTYPE html>
        <html lang="en">

        <head>

            <meta charset="UTF-8">

            <meta name="viewport" content="width=device-width, initial-scale=1.0">

            <title>Admin Dashboard | PinoyDex</title>
            <link rel="stylesheet" href="/PinoyDex/assets/theme.css?v=1">
            <meta
                name="description"
                content="PinoyDex administrator dashboard for managing Philippine snake information."
            >

            <!-- GOOGLE FONT: POPPINS -->

            <link rel="preconnect" href="https://fonts.googleapis.com">
            <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

            <link
                href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap"
                rel="stylesheet"
            >

            <style>

                /* =========================================
                PINOYDEX MIDNIGHT OCEAN THEME
                ========================================= */

                :root {
                    --navy: #142B3A;
                    --navy-light: #203F50;

                    --teal: #1F7A78;
                    --teal-dark: #176461;

                    --seafoam: #55B8A5;

                    --sand: #F5F1E8;
                    --gold: #E9B44C;
                    --coral: #D96C5F;

                    --white: #FFFFFF;

                    --text: #344B55;
                    --muted: #71838A;

                    --border: #DCE5E1;

                    --soft-blue: #EAF0F5;
                    --soft-teal: #E1F3EF;
                    --soft-coral: #FCE8E4;
                    --soft-gold: #F8F0DD;
                }

                /* =========================================
                RESET
                ========================================= */

                * {
                    margin: 0;
                    padding: 0;
                    box-sizing: border-box;
                    font-family: 'Poppins', sans-serif;
                }

                html {
                    scroll-behavior: smooth;
                }

                body {
                    background: var(--sand);
                    color: var(--navy);
                    font-size: 13px;
                    line-height: 1.7;
                }

                a {
                    text-decoration: none;
                }

                button,
                input,
                select {
                    font-family: inherit;
                }

                /* =========================================
                MAIN LAYOUT
                ========================================= */

                .layout {
                    min-height: 100vh;
                }

                /* =========================================
                SIDEBAR
                ========================================= */

                .sidebar {
                    width: 255px;
                    height: 100vh;

                    position: fixed;
                    top: 0;
                    left: 0;

                    overflow-y: auto;

                    padding: 25px 17px;

                    background: var(--navy);
                    color: var(--white);

                    z-index: 100;
                }

                .brand {
                    font-size: 25px;
                    font-weight: 800;
                    color: var(--white);

                    padding: 5px 12px 30px;

                    letter-spacing: -.7px;
                }

                .brand span {
                    color: var(--seafoam);
                }

                .nav-title {
                    color: #9BB7C0;

                    font-size: 10px;
                    font-weight: 700;

                    letter-spacing: 1.5px;
                    text-transform: uppercase;

                    margin: 23px 12px 10px;
                }

                .nav-link {
                    display: flex;
                    align-items: center;
                    gap: 10px;

                    color: #DCE6EB;

                    padding: 12px 14px;
                    margin: 5px 0;

                    border-radius: 8px;

                    font-size: 12px;
                    font-weight: 600;

                    transition: .2s ease;
                }

                .nav-link:hover {
                    background: var(--navy-light);
                    color: var(--seafoam);
                }

                .nav-link.active {
                    background: var(--teal);
                    color: var(--white);
                }

                .nav-link.logout {
                    color: #F2B9B2;
                }

                .nav-link.logout:hover {
                    background: #583C40;
                    color: var(--white);
                }

                /* SIDEBAR FOOTER */

                .sidebar-footer {
                    margin-top: 35px;
                    padding: 14px 12px;

                    border-top: 1px solid rgba(255,255,255,.1);

                    color: #9BB7C0;
                    font-size: 10px;
                }

                /* =========================================
                MAIN CONTENT
                ========================================= */

                .main {
                    width: calc(100% - 255px);
                    min-height: 100vh;

                    margin-left: 255px;
                    padding: 32px;
                }

                /* =========================================
                TOPBAR
                ========================================= */

                .topbar {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;

                    flex-wrap: wrap;
                    gap: 15px;

                    margin-bottom: 28px;
                }

                .topbar h1 {
                    color: var(--navy);
                    font-size: 27px;
                    font-weight: 800;
                    letter-spacing: -.5px;

                    margin-bottom: 5px;
                }

                .welcome {
                    color: var(--muted);
                    font-size: 12px;
                }

                .admin-label {
                    display: inline-flex;
                    align-items: center;
                    gap: 7px;

                    background: var(--soft-teal);
                    color: var(--teal-dark);

                    padding: 9px 14px;

                    border-radius: 20px;

                    font-size: 11px;
                    font-weight: 700;
                }

                .admin-dot {
                    width: 7px;
                    height: 7px;

                    display: inline-block;

                    background: var(--seafoam);
                    border-radius: 50%;
                }

                /* =========================================
                ERROR MESSAGE
                ========================================= */

                .alert-error {
                    padding: 15px 18px;
                    margin-bottom: 22px;

                    background: var(--soft-coral);
                    border: 1px solid #F0C8C1;
                    border-radius: 9px;

                    color: #A94339;

                    font-size: 12px;
                    font-weight: 600;
                }

                /* =========================================
                STATISTICS
                ========================================= */

                .stats {
                    display: grid;
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                    gap: 18px;

                    margin-bottom: 25px;
                }

                .stat-card {
                    position: relative;

                    background: var(--white);

                    border: 1px solid var(--border);
                    border-radius: 13px;

                    padding: 21px;

                    box-shadow: 0 4px 15px rgba(20, 43, 58, .045);

                    transition: .2s ease;
                }

                .stat-card:hover {
                    transform: translateY(-3px);

                    box-shadow: 0 8px 20px rgba(20, 43, 58, .09);
                }

                .stat-icon {
                    width: 43px;
                    height: 43px;

                    display: grid;
                    place-items: center;

                    border-radius: 10px;

                    font-size: 20px;

                    margin-bottom: 15px;
                }

                .icon-teal {
                    background: var(--soft-teal);
                }

                .icon-coral {
                    background: var(--soft-coral);
                }

                .icon-gold {
                    background: var(--soft-gold);
                }

                .icon-blue {
                    background: var(--soft-blue);
                }

                .stat-card h2 {
                    color: var(--navy);

                    font-size: 29px;
                    font-weight: 800;

                    line-height: 1.2;
                    margin-bottom: 6px;
                }

                .stat-card p {
                    color: var(--muted);

                    font-size: 11px;
                    font-weight: 600;
                }

                /* =========================================
                PANELS
                ========================================= */

                .panel {
                    background: var(--white);

                    border: 1px solid var(--border);
                    border-radius: 13px;

                    padding: 24px;

                    margin-bottom: 25px;

                    box-shadow: 0 4px 15px rgba(20, 43, 58, .045);
                }

                .panel-heading {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    flex-wrap: wrap;
                    gap: 12px;

                    margin-bottom: 20px;
                }

                .panel h2 {
                    color: var(--navy);

                    font-size: 17px;
                    font-weight: 700;
                }

                .panel-subtitle {
                    color: var(--muted);
                    font-size: 11px;
                    margin-top: 4px;
                }

                /* =========================================
                MANAGEMENT ACTION CARDS
                ========================================= */

                .actions {
                    display: grid;
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                    gap: 15px;
                }

                .action-card {
                    display: block;

                    padding: 21px;

                    background: #FAFCFB;

                    border: 1px solid var(--border);
                    border-radius: 11px;

                    color: var(--navy);

                    transition: .2s ease;
                }

                .action-card:hover {
                    background: var(--white);

                    border-color: var(--seafoam);

                    transform: translateY(-3px);

                    box-shadow: 0 7px 18px rgba(20, 43, 58, .07);
                }

                .action-icon {
                    width: 43px;
                    height: 43px;

                    display: grid;
                    place-items: center;

                    background: var(--soft-teal);

                    border-radius: 10px;

                    font-size: 20px;

                    margin-bottom: 13px;
                }

                .action-card strong {
                    display: block;

                    color: var(--navy);

                    font-size: 12px;
                    font-weight: 700;

                    margin-bottom: 5px;
                }

                .action-card small {
                    display: block;

                    color: var(--muted);

                    font-size: 10px;
                    line-height: 1.7;
                }

                .action-arrow {
                    display: block;
                    margin-top: 12px;

                    color: var(--teal);

                    font-size: 10px;
                    font-weight: 700;
                }

                /* =========================================
                DATABASE OVERVIEW
                ========================================= */

                .overview-grid {
                    display: grid;
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                    gap: 13px;
                }

                .overview-item {
                    display: flex;
                    align-items: center;
                    gap: 12px;

                    padding: 15px;

                    background: #FAFCFB;

                    border: 1px solid var(--border);
                    border-radius: 9px;
                }

                .overview-icon {
                    width: 38px;
                    height: 38px;

                    display: grid;
                    place-items: center;

                    background: var(--soft-blue);

                    border-radius: 9px;

                    font-size: 17px;

                    flex-shrink: 0;
                }

                .overview-item strong {
                    display: block;

                    color: var(--navy);

                    font-size: 17px;
                    font-weight: 800;
                }

                .overview-item span {
                    color: var(--muted);
                    font-size: 10px;
                }

                /* =========================================
                TABLE
                ========================================= */

                .table-wrapper {
                    width: 100%;
                    overflow-x: auto;
                }

                table {
                    width: 100%;
                    border-collapse: collapse;
                    min-width: 620px;
                }

                thead {
                    background: #F1F5F4;
                }

                th {
                    padding: 14px 12px;

                    color: #526A73;

                    font-size: 10px;
                    font-weight: 700;

                    text-align: left;
                    text-transform: uppercase;

                    letter-spacing: .4px;
                    white-space: nowrap;
                }

                td {
                    padding: 14px 12px;

                    color: var(--text);

                    font-size: 11px;

                    border-bottom: 1px solid #EDF1EE;

                    vertical-align: middle;
                }

                tbody tr {
                    transition: .15s ease;
                }

                tbody tr:hover {
                    background: #F8FBFA;
                }

                .snake-id {
                    color: var(--muted);
                    font-weight: 700;
                }

                .snake-name {
                    color: var(--navy);
                    font-weight: 700;
                }

                .scientific-name {
                    color: var(--muted);
                    font-style: italic;
                    font-size: 10px;
                }

                /* =========================================
                STATUS BADGES
                ========================================= */

                .badge {
                    display: inline-block;

                    padding: 5px 9px;

                    border-radius: 20px;

                    font-size: 9px;
                    font-weight: 700;
                    white-space: nowrap;
                }

                .badge-yes {
                    background: var(--soft-coral);
                    color: #B84D42;
                }

                .badge-no {
                    background: var(--soft-teal);
                    color: #17675D;
                }

                .badge-category {
                    background: var(--soft-blue);
                    color: #35566A;
                }

                /* =========================================
                TABLE BUTTONS
                ========================================= */

                .btn {
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;

                    gap: 7px;

                    padding: 9px 14px;

                    border: 1px solid transparent;
                    border-radius: 8px;

                    font-size: 10px;
                    font-weight: 700;

                    cursor: pointer;

                    transition: .2s;
                }

                .btn-primary {
                    background: var(--teal);
                    color: var(--white);
                }

                .btn-primary:hover {
                    background: var(--teal-dark);
                    transform: translateY(-2px);
                }

                .btn-outline {
                    background: var(--white);
                    border-color: var(--border);
                    color: var(--navy);
                }

                .btn-outline:hover {
                    background: var(--soft-teal);
                    border-color: var(--seafoam);
                }

                /* =========================================
                EMPTY STATE
                ========================================= */

                .empty-state {
                    text-align: center;
                    padding: 38px 15px;
                    color: var(--muted);
                }

                .empty-icon {
                    font-size: 35px;
                    margin-bottom: 10px;
                }

                .empty-state strong {
                    display: block;
                    color: var(--navy);
                    font-size: 12px;
                    margin-bottom: 5px;
                }

                .empty-state p {
                    font-size: 10px;
                }

                /* =========================================
                FOOTER
                ========================================= */

                .footer {
                    margin-top: 25px;
                    padding: 20px;

                    color: var(--muted);

                    text-align: center;

                    font-size: 10px;
                }

                /* =========================================
                RESPONSIVE DESIGN
                ========================================= */

                @media(max-width: 1100px) {

                    .stats {
                        grid-template-columns: repeat(2, minmax(0, 1fr));
                    }

                    .actions {
                        grid-template-columns: repeat(2, minmax(0, 1fr));
                    }

                    .overview-grid {
                        grid-template-columns: repeat(2, minmax(0, 1fr));
                    }
                }

                @media(max-width: 850px) {

                    .sidebar {
                        width: 215px;
                    }

                    .main {
                        width: calc(100% - 215px);
                        margin-left: 215px;
                        padding: 22px;
                    }
                }

                @media(max-width: 600px) {

                    .sidebar {
                        position: relative;

                        width: 100%;
                        height: auto;

                        padding: 17px;
                    }

                    .brand {
                        padding-bottom: 12px;
                    }

                    .nav-title {
                        margin-top: 13px;
                    }

                    .layout {
                        display: block;
                    }

                    .main {
                        width: 100%;
                        margin-left: 0;
                        padding: 17px;
                    }

                    .topbar h1 {
                        font-size: 22px;
                    }

                    .stats {
                        grid-template-columns: 1fr 1fr;
                        gap: 10px;
                    }

                    .stat-card {
                        padding: 15px;
                    }

                    .stat-card h2 {
                        font-size: 24px;
                    }

                    .actions,
                    .overview-grid {
                        grid-template-columns: 1fr;
                    }

                    .panel {
                        padding: 17px;
                    }

                    .panel h2 {
                        font-size: 15px;
                    }

                }

                @media(max-width: 370px) {

                    .stats {
                        grid-template-columns: 1fr;
                    }

                }

            </style>

        </head>

        <body>

        <div class="layout">

            <!-- =====================================
                SIDEBAR
            ====================================== -->

            <aside class="sidebar">

                <div class="brand">
                    🐍 Pinoy<span>Dex</span>
                </div>

            <div class="nav-title">
            Main Menu
        </div>

        <a href="dashboard.php" class="nav-link active">
            <span>🏠</span>
            Dashboard
        </a>

        <a href="snakes.php" class="nav-link">
            <span>🐍</span>
            Manage Snakes
        </a>

        <a href="conservation.php" class="nav-link">
            <span>🌿</span>
            Conservation Management
        </a>

        <a href="categories.php" class="nav-link">
            <span>🗂️</span>
            Manage Categories
        </a>

        <a href="habitats.php" class="nav-link">
            <span>🌳</span>
            Manage Habitats
        </a>
        <!-- CONSERVATION MANAGEMENT -->

    <a href="conservation.php" class="action-card">

        <div class="action-icon">
            🌿
        </div>

        <strong>
            Conservation Management
        </strong>

        <small>
            Add, edit, delete, and manage conservation statuses.
        </small>

        <span class="action-arrow">
            Open Management →
        </span>

    </a>

    <!-- CATEGORIES MANAGEMENT -->

    <a href="categories.php" class="action-card">

        <div class="action-icon">
            🗂️
        </div>

        <strong>
            Manage Categories
        </strong>

        <small>
            Organize and manage Philippine snake categories.
        </small>

        <span class="action-arrow">
            Open Management →
        </span>

    </a>

    <!-- HABITATS MANAGEMENT -->

    <a href="habitats.php" class="action-card">

        <div class="action-icon">
            🌳
        </div>

        <strong>
            Manage Habitats
        </strong>

        <small>
            Manage the natural habitats of Philippine snakes.
        </small>

        <span class="action-arrow">
            Open Management →
        </span>

    </a>

        <div class="nav-title">
            Website
        </div>

                <a
                    href="../index.php"
                    class="nav-link"
                    target="_blank"
                    rel="noopener"
                >
                    <span>🌐</span>
                    Visit Website
                </a>

                <a
                    href="../snakes.php"
                    class="nav-link"
                    target="_blank"
                    rel="noopener"
                >
                    <span>📚</span>
                    Snake Directory
                </a>

                <div class="nav-title">
                    Account
                </div>

                <a href="logout.php" class="nav-link logout">
                    <span>🚪</span>
                    Logout
                </a>

                <div class="sidebar-footer">
                    PinoyDex Admin System<br>
                    Philippine Wildlife Database
                </div>

            </aside>

            <!-- =====================================
                MAIN CONTENT
            ====================================== -->

            <main class="main">

                <!-- TOPBAR -->

                <header class="topbar">

                    <div>

                        <h1>Admin Dashboard</h1>

                        <p class="welcome">
                            Welcome back,
                            <strong><?= h($adminName) ?></strong>!
                            Manage your Philippine snake database.
                        </p>

                    </div>

                    <div class="admin-label">
                        <span class="admin-dot"></span>
                        Administrator
                    </div>

                </header>

                <!-- DATABASE ERROR -->

                <?php if ($databaseError): ?>

                    <div class="alert-error">
                        Unable to load dashboard information.
                        Please check your database connection and table structure.
                    </div>

                <?php endif; ?>

                <!-- =====================================
                    MAIN STATISTICS
                ====================================== -->

                <section class="stats">

                    <!-- TOTAL SNAKES -->

                    <div class="stat-card">

                        <div class="stat-icon icon-teal">
                            🐍
                        </div>

                        <h2>
                            <?= $total ?>
                        </h2>

                        <p>
                            Total Snake Records
                        </p>

                    </div>

                    <!-- VENOMOUS -->

                    <div class="stat-card">

                        <div class="stat-icon icon-coral">
                            ⚠️
                        </div>

                        <h2>
                            <?= $venomous ?>
                        </h2>

                        <p>
                            Venomous Snakes
                        </p>

                    </div>

                    <!-- NON-VENOMOUS -->

                    <div class="stat-card">

                        <div class="stat-icon icon-teal">
                            🌿
                        </div>

                        <h2>
                            <?= $nonVenomous ?>
                        </h2>

                        <p>
                            Non-Venomous Snakes
                        </p>

                    </div>

                </section>

                <!-- =====================================
                    MANAGEMENT CENTER
                ====================================== -->

                <section class="panel">

                    <div class="panel-heading">

                        <div>

                            <h2>
                                Management Center
                            </h2>

                            <p class="panel-subtitle">
                                Manage your website and snake information.
                            </p>

                        </div>

                    </div>

                    <div class="actions">

                        <!-- MANAGE SNAKES -->

                        <a href="snakes.php" class="action-card">

                            <div class="action-icon">
                                🐍
                            </div>

                            <strong>
                                Manage Snakes
                            </strong>

                            <small>
                                Add, edit, delete, and manage snake information and images.
                            </small>

                            <span class="action-arrow">
                                Open Management →
                            </span>

                        </a>

                        <!-- PUBLIC DIRECTORY -->

                        <a
                            href="../snakes.php"
                            target="_blank"
                            rel="noopener"
                            class="action-card"
                        >

                            <div class="action-icon">
                                📚
                            </div>

                            <strong>
                                Public Directory
                            </strong>

                            <small>
                                View Philippine snake species and their information.
                            </small>

                            <span class="action-arrow">
                                Open Directory →
                            </span>

                        </a>

                        <!-- WEBSITE -->

                        <a
                            href="../index.php"
                            target="_blank"
                            rel="noopener"
                            class="action-card"
                        >

                            <div class="action-icon">
                                🌐
                            </div>

                            <strong>
                                Visit Website
                            </strong>

                            <small>
                                Open the PinoyDex public homepage.
                            </small>

                            <span class="action-arrow">
                                Visit Homepage →
                            </span>

                        </a>

                    </div>

                </section>

                <!-- =====================================
                    DATABASE OVERVIEW
                ====================================== -->

                <section class="panel">

                    <div class="panel-heading">

                        <div>

                            <h2>
                                Database Overview
                            </h2>

                            <p class="panel-subtitle">
                                Summary of your existing PinoyDex database tables.
                            </p>

                        </div>

                    </div>

                    <div class="overview-grid">

                        <!-- CATEGORY -->

                        <div class="overview-item">

                            <div class="overview-icon">
                                🗂️
                            </div>

                            <div>

                                <strong>
                                    <?= $totalCategories ?>
                                </strong>

                                <span>
                                    Snake Categories
                                </span>

                            </div>

                        </div>

                        <!-- HABITAT -->

                        <div class="overview-item">

                            <div class="overview-icon">
                                🌳
                            </div>

                            <div>

                                <strong>
                                    <?= $totalHabitats ?>
                                </strong>

                                <span>
                                    Natural Habitats
                                </span>

                            </div>

                        </div>

                        <!-- CONSERVATION -->

                        <div class="overview-item">

                            <div class="overview-icon">
                                🛡️
                            </div>

                            <div>

                                <strong>
                                    <?= $totalConservation ?>
                                </strong>

                                <span>
                                    Conservation Options
                                </span>

                            </div>

                        </div>

                        <!-- IMAGES -->

                        <div class="overview-item">

                            <div class="overview-icon">
                                🖼️
                            </div>

                            <div>

                                <strong>
                                    <?= $totalImages ?>
                                </strong>

                                <span>
                                    Snakes With Images
                                </span>

                            </div>

                        </div>

                    </div>

                </section>

                <!-- =====================================
                    RECENTLY ADDED SNAKES
                ====================================== -->

                <section class="panel">

                    <div class="panel-heading">

                        <div>

                            <h2>
                                Recently Added Snakes
                            </h2>

                            <p class="panel-subtitle">
                                Latest five snake records in the database.
                            </p>

                        </div>

                        <a href="snakes.php" class="btn btn-outline">
                            View All Records →
                        </a>

                    </div>

                    <div class="table-wrapper">

                        <table>

                            <thead>

                                <tr>
                                    <th>ID</th>
                                    <th>Common Name</th>
                                    <th>Scientific Name</th>
                                    <th>Category</th>
                                    <th>Venom Status</th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($snakes as $snake): ?>

                                    <tr>

                                        <td class="snake-id">
                                            #<?= (int)$snake['snake_id'] ?>
                                        </td>

                                        <td class="snake-name">
                                            <?= h($snake['common_name']) ?>
                                        </td>

                                        <td class="scientific-name">
                                            <i>
                                                <?= h($snake['scientific_name']) ?>
                                            </i>
                                        </td>

                                        <td>

                                            <?php if (!empty($snake['category_name'])): ?>

                                                <span class="badge badge-category">
                                                    <?= h($snake['category_name']) ?>
                                                </span>

                                            <?php else: ?>

                                                <span class="welcome">
                                                    Not assigned
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                        <td>

                                            <?php if ($snake['venomous'] === 'Yes'): ?>

                                                <span class="badge badge-yes">
                                                    Venomous
                                                </span>

                                            <?php else: ?>

                                                <span class="badge badge-no">
                                                    Non-Venomous
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                                <?php if (empty($snakes)): ?>

                                    <tr>

                                        <td colspan="5">

                                            <div class="empty-state">

                                                <div class="empty-icon">
                                                    🐍
                                                </div>

                                                <strong>
                                                    No Snake Records Available
                                                </strong>

                                                <p>
                                                    Start by adding your first snake record.
                                                </p>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                    <br>

                    <a href="snakes.php" class="btn btn-primary">
                        Manage All Snakes →
                    </a>

                </section>

                <!-- =====================================
                    FOOTER
                ====================================== -->

                <footer class="footer">

                    © <?= date('Y') ?>
                    <strong>PinoyDex</strong>.
                    Philippine Snakes Information System.

                </footer>

            </main>

        </div>

        </body>
        </html>
