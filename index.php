
<?php
require_once __DIR__ . '/config/database.php';

/* =========================================
   PINOYDEX - HOMEPAGE
   FOREST GREEN & EMERALD THEME
========================================= */

/* SAFE OUTPUT FUNCTION */
if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

/* SEARCH AND FILTER */
$search = trim($_GET['search'] ?? '');
$filter = $_GET['filter'] ?? 'all';

$allowedFilters = ['all', 'venomous', 'non-venomous'];

if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'all';
}

/* DEFAULT VALUES */
$snakes = [];
$totalSnakes = 0;
$venomousCount = 0;
$nonVenomousCount = 0;
$dbError = '';

try {

    /* DATABASE STATISTICS */
    $totalSnakes = (int)$conn
        ->query("SELECT COUNT(*) FROM snakes")
        ->fetchColumn();

    $venomousCount = (int)$conn
        ->query("SELECT COUNT(*) FROM snakes WHERE venomous = 'Yes'")
        ->fetchColumn();

    $nonVenomousCount = (int)$conn
        ->query("SELECT COUNT(*) FROM snakes WHERE venomous = 'No'")
        ->fetchColumn();

    /* SNAKE RECORDS */
    $sql = "
        SELECT
            s.snake_id,
            s.common_name,
            s.scientific_name,
            s.description,
            s.venomous,
            s.distribution,
            (
                SELECT si.image_path
                FROM snake_images si
                WHERE si.snake_id = s.snake_id
                ORDER BY si.image_id DESC
                LIMIT 1
            ) AS image_path
        FROM snakes s
        WHERE 1 = 1
    ";

    $params = [];

    /* SEARCH */
    if ($search !== '') {

        $sql .= "
            AND (
                s.common_name LIKE :search1
                OR s.scientific_name LIKE :search2
                OR s.distribution LIKE :search3
            )
        ";

        $keyword = '%' . $search . '%';

        $params[':search1'] = $keyword;
        $params[':search2'] = $keyword;
        $params[':search3'] = $keyword;
    }

    /* FILTER */
    if ($filter === 'venomous') {
        $sql .= " AND s.venomous = 'Yes'";
    } elseif ($filter === 'non-venomous') {
        $sql .= " AND s.venomous = 'No'";
    }

    $sql .= " ORDER BY s.snake_id DESC";

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);

    $snakes = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $ex) {

    error_log('PinoyDex database error: ' . $ex->getMessage());

    $dbError = 'Unable to load snake records. Please check your database connection and tables.';
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description"
          content="Explore Philippine snakes, their characteristics, habitats, distribution, and venomous status through PinoyDex.">

    <meta name="theme-color" content="#123b2b">

    <title>PinoyDex | Philippine Snake Directory</title>

    <!-- GOOGLE FONTS -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap"
          rel="stylesheet">

    <style>

    /* =========================================
       GLOBAL
    ========================================= */

    :root {
        --green: #123b2b;
        --green-dark: #0b291e;
        --green-light: #1d563d;
        --emerald: #2e8b57;
        --mint: #8ed5a8;
        --white: #ffffff;
        --text: #26382e;
        --muted: #718077;
        --background: #f4f8f4;
    }

    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }

    html {
        scroll-behavior: smooth;
        scroll-padding-top: 100px;
    }

    body {
        font-family: 'Poppins', sans-serif;
        color: var(--text);
        background: var(--background);
        line-height: 1.7;
    }

    a {
        text-decoration: none;
    }

    /* =========================================
       NAVIGATION
    ========================================= */

    .navbar {
        position: sticky;
        top: 0;
        z-index: 1000;
        width: 100%;
        padding: 15px 7%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        background: rgba(255,255,255,.97);
        backdrop-filter: blur(15px);
        box-shadow: 0 3px 20px rgba(11,41,30,.07);
    }

    .logo {
        color: var(--green);
        font-size: 25px;
        font-weight: 800;
        white-space: nowrap;
    }

    .logo span {
        color: var(--emerald);
    }

    .nav-links {
        display: flex;
        align-items: center;
        gap: 24px;
    }

    .nav-links a {
        color: #53645a;
        font-size: 12px;
        font-weight: 600;
        transition: .25s;
    }

    .nav-links a:hover {
        color: var(--emerald);
    }

    .nav-admin {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: var(--green);
        color: white;
        padding: 11px 20px;
        border-radius: 9px;
        font-size: 12px;
        font-weight: 700;
        transition: .25s;
        white-space: nowrap;
    }

    .nav-admin:hover {
        background: var(--emerald);
        transform: translateY(-2px);
    }

    /* =========================================
       HERO
    ========================================= */

    .hero {
        min-height: 560px;
        padding: 100px 9%;
        display: flex;
        align-items: center;
        color: white;

        background:
            linear-gradient(
                90deg,
                rgba(5,30,19,.95),
                rgba(11,57,37,.72)
            ),
            url('/PinoyDex/images/philippine-forest.jpg')
            center/cover no-repeat;

        background-color: var(--green-dark);
    }

    .hero-content {
        max-width: 720px;
    }

    .tag {
        display: inline-block;
        padding: 8px 15px;
        margin-bottom: 22px;
        border: 1px solid rgba(142,213,168,.45);
        border-radius: 30px;
        color: var(--mint);
        font-size: 10px;
        font-weight: 800;
        letter-spacing: 2px;
    }

    .hero h1 {
        font-size: clamp(36px, 5vw, 58px);
        line-height: 1.2;
        margin-bottom: 23px;
    }

    .hero p {
        max-width: 650px;
        color: #d4e5d9;
        font-size: 15px;
        line-height: 1.9;
    }

    .hero-buttons {
        display: flex;
        flex-wrap: wrap;
        gap: 14px;
        margin-top: 32px;
    }

    .btn {
        display: inline-flex;
        justify-content: center;
        align-items: center;
        padding: 13px 23px;
        border-radius: 9px;
        font-family: inherit;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        transition: .25s;
    }

    .btn-light {
        background: var(--mint);
        color: var(--green-dark);
    }

    .btn-light:hover {
        background: white;
        transform: translateY(-2px);
    }

    .btn-outline {
        border: 1px solid rgba(255,255,255,.6);
        color: white;
    }

    .btn-outline:hover {
        background: white;
        color: var(--green);
    }

    /* =========================================
       STATISTICS
    ========================================= */

    .stats {
        position: relative;
        z-index: 2;
        max-width: 1050px;
        margin: -45px auto 35px;
        padding: 0 20px;
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 18px;
    }

    .stat-card {
        padding: 28px 15px;
        text-align: center;
        background: white;
        border: 1px solid #e5eee6;
        border-radius: 15px;
        box-shadow: 0 12px 30px rgba(11,41,30,.07);
    }

    .stat-number {
        display: block;
        color: var(--green);
        font-size: 34px;
        font-weight: 800;
    }

    .stat-label {
        color: var(--muted);
        font-size: 12px;
        font-weight: 600;
    }

    /* =========================================
       GENERAL SECTIONS
    ========================================= */

    .section {
        padding: 85px 8%;
    }

    .section-heading {
        text-align: center;
        max-width: 650px;
        margin: 0 auto 40px;
    }

    .section-heading h2 {
        color: var(--green);
        font-size: clamp(25px, 3vw, 35px);
        margin-bottom: 10px;
    }

    .section-heading p {
        color: var(--muted);
        font-size: 13px;
    }

    /* =========================================
       SEARCH AND FILTER
    ========================================= */

    .explore-section {
        background: white;
    }

    .explore-tools {
        max-width: 950px;
        margin: 0 auto 35px;
    }

    .search-form {
        display: flex;
        gap: 10px;
        margin-bottom: 18px;
    }

    .search-input {
        flex: 1;
        min-width: 0;
        height: 48px;
        padding: 0 16px;
        border: 1px solid #dce7dd;
        border-radius: 9px;
        outline: none;
        font-family: inherit;
        font-size: 12px;
    }

    .search-input:focus {
        border-color: var(--emerald);
        box-shadow: 0 0 0 3px rgba(46,139,87,.09);
    }

    .search-button {
        border: none;
        background: var(--green);
        color: white;
    }

    .search-button:hover {
        background: var(--emerald);
    }

    .filter-menu {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
    }

    .filter-link {
        padding: 9px 17px;
        border: 1px solid #dce7dd;
        border-radius: 30px;
        color: #607067;
        font-size: 11px;
        font-weight: 600;
        transition: .25s;
    }

    .filter-link:hover,
    .filter-link.active {
        background: var(--green);
        border-color: var(--green);
        color: white;
    }

    /* =========================================
       SNAKE CARDS
    ========================================= */

    .snake-grid {
        max-width: 1100px;
        margin: auto;
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 25px;
    }

    .snake-card {
        overflow: hidden;
        background: white;
        border: 1px solid #e7eee8;
        border-radius: 15px;
        box-shadow: 0 8px 25px rgba(11,41,30,.06);
        transition: .3s;
    }

    .snake-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 15px 35px rgba(11,41,30,.12);
    }

    .snake-image,
    .image-placeholder {
        width: 100%;
        height: 220px;
        object-fit: cover;
    }

    .image-placeholder {
        display: flex;
        align-items: center;
        justify-content: center;
        background: #eaf3eb;
        color: var(--emerald);
        font-size: 55px;
    }

    .snake-info {
        padding: 22px;
    }

    .snake-info h3 {
        color: var(--green);
        font-size: 18px;
        line-height: 1.4;
        margin-bottom: 3px;
    }

    .scientific-name {
        display: block;
        color: var(--muted);
        font-size: 11px;
        font-style: italic;
        margin-bottom: 13px;
    }

    .snake-status {
        display: inline-block;
        padding: 5px 11px;
        border-radius: 30px;
        font-size: 10px;
        font-weight: 700;
        margin-bottom: 13px;
    }

    .venomous {
        background: #fff0ed;
        color: #c43d2e;
    }

    .non-venomous {
        background: #e8f7ed;
        color: #24814b;
    }

    .snake-description {
        color: #65736a;
        font-size: 12px;
        line-height: 1.8;
        margin-bottom: 16px;
        overflow-wrap: anywhere;
    }

    .snake-details {
        border-top: 1px solid #e9eee9;
        padding-top: 12px;
    }

    .snake-details summary {
        color: var(--emerald);
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
    }

    .snake-extra-info {
        padding-top: 13px;
    }

    .snake-extra-info p {
        margin-bottom: 9px;
        color: #66746a;
        font-size: 11px;
        overflow-wrap: anywhere;
    }

    .snake-extra-info strong {
        color: var(--green);
    }

    /* =========================================
       EMPTY AND ERROR STATES
    ========================================= */

    .empty-state,
    .database-error {
        grid-column: 1 / -1;
        padding: 45px 20px;
        text-align: center;
        background: #f5f9f5;
        border-radius: 14px;
    }

    .empty-state h3 {
        color: var(--green);
        margin-bottom: 8px;
    }

    .empty-state p {
        color: var(--muted);
        font-size: 13px;
    }

    .database-error {
        color: #b42318;
        background: #fff0f0;
        font-size: 13px;
    }

    /* =========================================
       FEATURES
    ========================================= */

    .features {
        background: #f2f7f2;
    }

    .feature-grid {
        max-width: 1100px;
        margin: auto;
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 22px;
    }

    .feature-card {
        padding: 32px 25px;
        background: white;
        border: 1px solid #e5eee6;
        border-radius: 15px;
        text-align: center;
        transition: .3s;
    }

    .feature-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 12px 28px rgba(11,41,30,.08);
    }

    .feature-icon {
        width: 65px;
        height: 65px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin: 0 auto 18px;
        background: #e9f5eb;
        border-radius: 18px;
        font-size: 29px;
    }

    .feature-card h3 {
        color: var(--green);
        font-size: 17px;
        margin-bottom: 12px;
    }

    .feature-card p {
        color: var(--muted);
        font-size: 12px;
        line-height: 1.9;
    }

    /* =========================================
       ABOUT
    ========================================= */

    .information-section {
        background: white;
    }

    .information-box {
        max-width: 900px;
        margin: auto;
        padding: 35px;
        background: #f5f9f5;
        border-left: 5px solid var(--emerald);
        border-radius: 12px;
    }

    .information-box h3 {
        color: var(--green);
        font-size: 18px;
        margin-bottom: 12px;
    }

    .information-box p {
        color: #637168;
        font-size: 13px;
        line-height: 2;
        margin-bottom: 20px;
    }

    .information-box p:last-child {
        margin-bottom: 0;
    }

    /* =========================================
       FOOTER
    ========================================= */

    footer {
        padding: 55px 8% 20px;
        background: var(--green-dark);
        color: white;
    }

    .footer-content {
        max-width: 1100px;
        margin: auto;
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 50px;
        padding-bottom: 35px;
    }

    .footer-brand h3 {
        font-size: 23px;
        margin-bottom: 12px;
    }

    .footer-brand p {
        max-width: 450px;
        color: #b8cfc0;
        font-size: 12px;
        line-height: 1.9;
    }

    .footer-links h4 {
        margin-bottom: 15px;
        font-size: 14px;
    }

    .footer-links a {
        display: block;
        width: fit-content;
        margin-bottom: 9px;
        color: #b8cfc0;
        font-size: 12px;
        transition: .2s;
    }

    .footer-links a:hover {
        color: var(--mint);
    }

    .footer-bottom {
        padding-top: 20px;
        border-top: 1px solid rgba(255,255,255,.13);
        text-align: center;
        color: #a7c0ae;
        font-size: 11px;
    }

    /* =========================================
       RESPONSIVE DESIGN
    ========================================= */

    @media(max-width: 850px) {

        .navbar {
            padding: 14px 5%;
            flex-wrap: wrap;
            gap: 14px;
        }

        .nav-links {
            order: 3;
            width: 100%;
            justify-content: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .feature-grid {
            grid-template-columns: 1fr;
        }
    }

    @media(max-width: 600px) {

        .hero {
            min-height: 480px;
            padding: 75px 7%;
        }

        .stats {
            grid-template-columns: 1fr;
            margin-top: -25px;
        }

        .stat-card {
            padding: 19px;
        }

        .section {
            padding: 60px 6%;
        }

        .search-form {
            flex-direction: column;
        }

        .search-button {
            width: 100%;
        }

        .filter-menu {
            justify-content: center;
        }

        .footer-content {
            grid-template-columns: 1fr;
            gap: 30px;
        }

        .information-box {
            padding: 24px;
        }

    }

    </style>

</head>

<body>

<!-- =========================================
     NAVIGATION
========================================= -->

<header class="navbar">

    <a href="/PinoyDex/index.php" class="logo">
        🐍 Pinoy<span>Dex</span>
    </a>

    <nav class="nav-links">

        <a href="/PinoyDex/index.php#explore">
            Explore Snakes
        </a>

        <a href="/PinoyDex/index.php#features">
            Features
        </a>

        <a href="/PinoyDex/snakes.php">
            Directory
        </a>

        <a href="/PinoyDex/conservation.php">
            Conservation
        </a>

        <a href="/PinoyDex/index.php#about">
            About
        </a>

    </nav>

    <a href="/PinoyDex/admin/login.php" class="nav-admin">
        Admin Login
    </a>

</header>


<!-- =========================================
     HERO
========================================= -->

<section class="hero">

    <div class="hero-content">

        <span class="tag">
            PHILIPPINE WILDLIFE DATABASE
        </span>

        <h1>
            Discover the World of Philippine Snakes
        </h1>

        <p>
            Explore the fascinating world of snakes found in the Philippines.
            Learn about their species, characteristics, habitats, distribution,
            and venomous status through the PinoyDex database.
        </p>

        <div class="hero-buttons">

            <a href="#explore" class="btn btn-light">
                Explore Snakes →
            </a>

            <a href="#about" class="btn btn-outline">
                Learn More
            </a>

        </div>

    </div>

</section>


<!-- =========================================
     STATISTICS
========================================= -->

<section class="stats">

    <div class="stat-card">

        <span class="stat-number">
            <?= number_format($totalSnakes) ?>
        </span>

        <span class="stat-label">
            Total Snake Records
        </span>

    </div>

    <div class="stat-card">

        <span class="stat-number">
            <?= number_format($venomousCount) ?>
        </span>

        <span class="stat-label">
            Venomous Snakes
        </span>

    </div>

    <div class="stat-card">

        <span class="stat-number">
            <?= number_format($nonVenomousCount) ?>
        </span>

        <span class="stat-label">
            Non-Venomous Snakes
        </span>

    </div>

</section>


<!-- =========================================
     EXPLORE SNAKES
========================================= -->

<section class="section explore-section" id="explore">

    <div class="section-heading">

        <h2>Explore Philippine Snakes</h2>

        <p>
            Discover and learn about different snake species recorded
            in the Philippines.
        </p>

    </div>

    <!-- SEARCH -->

    <div class="explore-tools">

        <form
            action="/PinoyDex/index.php"
            method="GET"
            class="search-form"
        >

            <input
                type="text"
                name="search"
                class="search-input"
                placeholder="Search common name, scientific name, or location..."
                value="<?= e($search) ?>"
            >

            <input
                type="hidden"
                name="filter"
                value="<?= e($filter) ?>"
            >

            <button type="submit" class="btn search-button">
                Search
            </button>

        </form>

        <!-- FILTERS -->

        <div class="filter-menu">

            <a
                href="/PinoyDex/index.php?filter=all#explore"
                class="filter-link <?= $filter === 'all' ? 'active' : '' ?>"
            >
                All Snakes
            </a>

            <a
                href="/PinoyDex/index.php?filter=venomous#explore"
                class="filter-link <?= $filter === 'venomous' ? 'active' : '' ?>"
            >
                Venomous
            </a>

            <a
                href="/PinoyDex/index.php?filter=non-venomous#explore"
                class="filter-link <?= $filter === 'non-venomous' ? 'active' : '' ?>"
            >
                Non-Venomous
            </a>

        </div>

    </div>

    <!-- DATABASE ERROR -->

    <?php if ($dbError !== ''): ?>

        <div class="database-error">
            <?= e($dbError) ?>
        </div>

    <?php else: ?>

        <div class="snake-grid">

            <?php if (count($snakes) > 0): ?>

                <?php foreach ($snakes as $snake): ?>

                    <?php

                    $imagePath = trim(
                        (string)($snake['image_path'] ?? '')
                    );

                    $imageUrl = '';

                    if (
                        $imagePath !== '' &&
                        strpos($imagePath, 'uploads/snakes/') === 0
                    ) {
                        $imageUrl = '/PinoyDex/' . $imagePath;
                    }

                    $description = trim(
                        (string)($snake['description'] ?? '')
                    );

                    $shortDescription = $description;

                    if (strlen($shortDescription) > 150) {
                        $shortDescription = substr(
                            $shortDescription,
                            0,
                            150
                        ) . '...';
                    }

                    ?>

                    <article class="snake-card">

                        <!-- SNAKE IMAGE -->

                        <?php if ($imageUrl !== ''): ?>

                            <img
                                src="<?= e($imageUrl) ?>"
                                alt="<?= e($snake['common_name']) ?>"
                                class="snake-image"
                                loading="lazy"
                                onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                            >

                            <div
                                class="image-placeholder"
                                style="display:none;"
                            >
                                🐍
                            </div>

                        <?php else: ?>

                            <div class="image-placeholder">
                                🐍
                            </div>

                        <?php endif; ?>

                        <!-- SNAKE INFORMATION -->

                        <div class="snake-info">

                            <h3>
                                <?= e($snake['common_name']) ?>
                            </h3>

                            <span class="scientific-name">
                                <?= e($snake['scientific_name']) ?>
                            </span>

                            <!-- VENOMOUS STATUS -->

                            <?php if ($snake['venomous'] === 'Yes'): ?>

                                <span class="snake-status venomous">
                                    Venomous
                                </span>

                            <?php else: ?>

                                <span class="snake-status non-venomous">
                                    Non-Venomous
                                </span>

                            <?php endif; ?>

                            <!-- DESCRIPTION -->

                            <p class="snake-description">
                                <?= e(
                                    $shortDescription !== ''
                                    ? $shortDescription
                                    : 'No description available yet.'
                                ) ?>
                            </p>

                            <!-- MORE INFORMATION -->

                            <details class="snake-details">

                                <summary>
                                    View More Information →
                                </summary>

                                <div class="snake-extra-info">

                                    <p>
                                        <strong>Scientific Name:</strong>
                                        <?= e($snake['scientific_name']) ?>
                                    </p>

                                    <p>
                                        <strong>Venomous Status:</strong>
                                        <?= e($snake['venomous']) ?>
                                    </p>

                                    <p>
                                        <strong>Distribution:</strong>
                                        <?= e(
                                            $snake['distribution'] ?: 'Not specified'
                                        ) ?>
                                    </p>

                                    <p>
                                        <strong>Description:</strong>
                                        <?= e(
                                            $description ?: 'No description available.'
                                        ) ?>
                                    </p>

                                </div>

                            </details>

                        </div>

                    </article>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="empty-state">

                    <h3>No Snake Records Found</h3>

                    <p>

                        <?php if ($search !== ''): ?>

                            No results matched your search.
                            Try another keyword.

                        <?php else: ?>

                            There are currently no snake records
                            in this category.

                        <?php endif; ?>

                    </p>

                    <br>

                    <a
                        href="/PinoyDex/index.php"
                        class="btn btn-light"
                    >
                        View All Snakes
                    </a>

                </div>

            <?php endif; ?>

        </div>

    <?php endif; ?>

</section>


<!-- =========================================
     FEATURES
========================================= -->

<section class="section features" id="features">

    <div class="section-heading">

        <h2>Discover What PinoyDex Offers</h2>

        <p>
            A simple platform for exploring and understanding
            Philippine snake species.
        </p>

    </div>

    <div class="feature-grid">

        <div class="feature-card">

            <div class="feature-icon">
                🐍
            </div>

            <h3>Snake Database</h3>

            <p>
                Explore recorded Philippine snake species with their
                common names, scientific names, descriptions,
                and other information.
            </p>

        </div>

        <div class="feature-card">

            <div class="feature-icon">
                🌿
            </div>

            <h3>Habitat and Distribution</h3>

            <p>
                Learn about the distribution and natural environments
                associated with different Philippine snake species.
            </p>

        </div>

        <div class="feature-card">

            <div class="feature-icon">
                🛡️
            </div>

            <h3>Snake Awareness</h3>

            <p>
                Understand the differences between venomous and
                non-venomous snakes and learn to appreciate
                wildlife safely.
            </p>

        </div>

    </div>

</section>


<!-- =========================================
     ABOUT
========================================= -->

<section class="section information-section" id="about">

    <div class="section-heading">

        <h2>About PinoyDex</h2>

        <p>
            Learn more about our Philippine snake information platform.
        </p>

    </div>

    <div class="information-box">

        <h3>What is PinoyDex?</h3>

        <p>
            PinoyDex is an informational website dedicated to documenting
            and presenting information about snakes found in the Philippines.
            It provides a centralized directory where visitors can explore
            snake species and learn about their characteristics.
        </p>

        <p>
            The platform aims to promote wildlife awareness, responsible
            learning, and appreciation of the country's biodiversity.
        </p>

        <h3>Safety Reminder</h3>

        <p>
            Never attempt to touch, capture, or handle an unfamiliar snake.
            Maintain a safe distance and contact qualified wildlife
            authorities when assistance is needed.
        </p>

    </div>

</section>


<!-- =========================================
     FOOTER
========================================= -->

<footer>

    <div class="footer-content">

        <div class="footer-brand">

            <h3>🐍 PinoyDex</h3>

            <p>
                Philippine Snake Information Directory.
                Explore, learn, and appreciate the diversity
                of Philippine snake species.
            </p>

        </div>

        <div class="footer-links">

            <h4>Quick Links</h4>

            <a href="/PinoyDex/index.php">
                Home
            </a>

            <a href="/PinoyDex/snakes.php">
                Snake Directory
            </a>

            <a href="/PinoyDex/conservation.php">
                Conservation
            </a>

            <a href="/PinoyDex/index.php#features">
                Features
            </a>

            <a href="/PinoyDex/index.php#about">
                About
            </a>

            <a href="/PinoyDex/admin/login.php">
                Admin Login
            </a>

        </div>

    </div>

    <div class="footer-bottom">

        &copy; <?= date('Y') ?> PinoyDex. All Rights Reserved.

    </div>

</footer>

</body>
</html>
