
<?php
require_once __DIR__ . '/config/database.php';

/* ==========================================
   PINOYDEX - PUBLIC SNAKE DIRECTORY
   FOREST GREEN & EMERALD THEME
========================================== */

if (!function_exists('e')) {
    function e($value): string {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

function pageUrl(int $page, string $search, string $filter): string {
    return 'snakes.php?' . http_build_query([
        'search' => $search,
        'filter' => $filter,
        'page' => $page
    ]);
}

function snakeImageUrl($path): string {
    $path = str_replace('\\', '/', trim((string)($path ?? '')));

    if ($path === '') {
        return '';
    }

    $path = ltrim($path, '/');

    if (str_starts_with($path, 'PinoyDex/')) {
        $path = substr($path, strlen('PinoyDex/'));
    }

    if (
        !str_starts_with($path, 'uploads/snakes/') ||
        str_contains($path, '..')
    ) {
        return '';
    }

    return '/PinoyDex/' . $path;
}

/* ==========================================
   SEARCH AND FILTER
========================================== */

$search = trim($_GET['search'] ?? '');
$search = mb_substr($search, 0, 150);

$filter = $_GET['filter'] ?? 'all';

$allowedFilters = ['all', 'venomous', 'non-venomous'];

if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'all';
}

/* ==========================================
   PAGINATION
========================================== */

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 9;

$totalRecords = 0;
$totalPages = 1;
$snakes = [];

$totalAll = 0;
$totalVenomous = 0;
$totalNonVenomous = 0;

$databaseError = false;

/* ==========================================
   DATABASE
========================================== */

try {
    $conditions = [];
    $parameters = [];

    if ($filter === 'venomous') {
        $conditions[] = "s.venomous = :venomous";
        $parameters['venomous'] = 'Yes';
    } elseif ($filter === 'non-venomous') {
        $conditions[] = "s.venomous = :non_venomous";
        $parameters['non_venomous'] = 'No';
    }

    if ($search !== '') {
        $conditions[] = "(
            s.common_name LIKE :common_search
            OR s.scientific_name LIKE :scientific_search
            OR c.category_name LIKE :category_search
            OR h.habitat_name LIKE :habitat_search
            OR cs.status_name LIKE :status_search
            OR s.distribution LIKE :distribution_search
        )";

        $keyword = '%' . $search . '%';

        $parameters['common_search'] = $keyword;
        $parameters['scientific_search'] = $keyword;
        $parameters['category_search'] = $keyword;
        $parameters['habitat_search'] = $keyword;
        $parameters['status_search'] = $keyword;
        $parameters['distribution_search'] = $keyword;
    }

    $where = '';

    if ($conditions) {
        $where = ' WHERE ' . implode(' AND ', $conditions);
    }

    $fromSql = "
        FROM snakes s
        LEFT JOIN snake_categories c
            ON s.category_id = c.category_id
        LEFT JOIN habitats h
            ON s.habitat_id = h.habitat_id
        LEFT JOIN conservation_status cs
            ON s.conservation_id = cs.conservation_id
    ";

    /* COUNT */

    $countStmt = $conn->prepare("
        SELECT COUNT(*)
        $fromSql
        $where
    ");

    $countStmt->execute($parameters);
    $totalRecords = (int)$countStmt->fetchColumn();

    /* PAGE CALCULATION */

    $totalPages = max(1, (int)ceil($totalRecords / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    /* FETCH SNAKES */

    $sql = "
        SELECT
            s.snake_id,
            s.common_name,
            s.scientific_name,
            s.description,
            s.venomous,
            s.distribution,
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
        $fromSql
        $where
        ORDER BY s.snake_id DESC
        LIMIT $perPage OFFSET $offset
    ";

    $stmt = $conn->prepare($sql);
    $stmt->execute($parameters);
    $snakes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* STATISTICS */

    $stats = $conn->query("
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(venomous = 'Yes'), 0) AS venomous,
            COALESCE(SUM(venomous = 'No'), 0) AS non_venomous
        FROM snakes
    ")->fetch(PDO::FETCH_ASSOC);

    $totalAll = (int)$stats['total'];
    $totalVenomous = (int)$stats['venomous'];
    $totalNonVenomous = (int)$stats['non_venomous'];

} catch (Throwable $ex) {
    error_log('PinoyDex Directory Error: ' . $ex->getMessage());
    $databaseError = true;
}

/* PAGINATION WINDOW */

$startPage = max(1, $page - 2);
$endPage = min($totalPages, $page + 2);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description"
        content="Explore Philippine snake species, habitats, distribution, venom information, and conservation status with PinoyDex.">

    <title>Snake Directory | PinoyDex</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --forest: #123B2B;
            --forest-dark: #0B291E;
            --forest-light: #1C503A;
            --emerald: #16865A;
            --emerald-dark: #106B47;
            --mint: #8ED5A8;
            --mint-soft: #E5F5EA;
            --cream: #F7F8F2;
            --white: #FFFFFF;
            --text: #30483A;
            --muted: #75877B;
            --border: #DFE9E0;
            --danger: #B9443C;
            --danger-bg: #FCEAE7;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        html {
            scroll-behavior: smooth;
            scroll-padding-top: 100px;
        }

        body {
            background: var(--cream);
            color: var(--forest);
            line-height: 1.7;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        button, input {
            font: inherit;
        }

        .navbar {
            min-height: 76px;
            padding: 14px 7%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            background: var(--forest);
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: 0 4px 18px rgba(11, 41, 30, .15);
        }

        .logo {
            color: var(--white);
            font-size: 25px;
            font-weight: 800;
        }

        .logo span {
            color: var(--mint);
        }

        .nav-links {
            display: flex;
            align-items: center;
            justify-content: center;
            flex-wrap: wrap;
            gap: 22px;
        }

        .nav-links a {
            color: #E2EEE5;
            font-size: 11px;
            font-weight: 600;
            transition: .2s;
        }

        .nav-links a:hover {
            color: var(--mint);
        }

        .nav-admin {
            background: var(--emerald);
            padding: 9px 16px;
            border-radius: 7px;
            color: var(--white) !important;
        }

        .nav-admin:hover {
            background: var(--emerald-dark);
        }

        .hero {
            padding: 75px 8%;
            color: var(--white);
            background:
                radial-gradient(circle at 85% 20%, rgba(142,213,168,.19), transparent 30%),
                linear-gradient(120deg, var(--forest-dark), var(--forest-light), var(--emerald-dark));
        }

        .hero-content {
            max-width: 850px;
        }

        .hero-tag {
            color: var(--mint);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 2px;
        }

        .hero h1 {
            margin: 13px 0;
            font-size: clamp(30px, 5vw, 45px);
            font-weight: 800;
            line-height: 1.2;
        }

        .hero p {
            max-width: 700px;
            color: #E1EEE4;
            font-size: 12px;
            line-height: 1.9;
        }

        .stats {
            max-width: 1000px;
            margin: -28px auto 35px;
            padding: 0 20px;
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 17px;
            position: relative;
            z-index: 2;
        }

        .stat-card {
            padding: 21px;
            text-align: center;
            background: var(--white);
            border: 1px solid var(--border);
            border-radius: 13px;
            box-shadow: 0 5px 20px rgba(18,59,43,.07);
        }

        .stat-number {
            color: var(--emerald);
            font-size: 27px;
            font-weight: 800;
        }

        .stat-label {
            color: var(--muted);
            font-size: 10px;
            font-weight: 600;
        }

        .container {
            max-width: 1250px;
            margin: auto;
            padding: 42px 25px;
        }

        .heading {
            text-align: center;
            margin-bottom: 30px;
        }

        .heading h2 {
            color: var(--forest);
            font-size: 27px;
            font-weight: 800;
        }

        .heading p {
            color: var(--muted);
            font-size: 12px;
        }

        .search-area {
            max-width: 950px;
            margin: 0 auto 25px;
        }

        .search-form {
            display: flex;
            gap: 10px;
            margin-bottom: 18px;
        }

        .search-input {
            flex: 1;
            min-width: 0;
            padding: 13px 16px;
            border: 1px solid var(--border);
            border-radius: 9px;
            background: var(--white);
            color: var(--forest);
            font-size: 12px;
            outline: none;
        }

        .search-input:focus {
            border-color: var(--emerald);
            box-shadow: 0 0 0 3px rgba(22,134,90,.12);
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 11px 18px;
            border: 1px solid transparent;
            border-radius: 8px;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            transition: .2s;
        }

        .btn:hover {
            transform: translateY(-2px);
        }

        .btn-primary, .btn-search {
            background: var(--emerald);
            color: var(--white);
        }

        .btn-primary:hover, .btn-search:hover {
            background: var(--emerald-dark);
        }

        .btn-details {
            display: inline-flex;
            width: 100%;
            margin-top: 15px;
            padding: 11px 15px;
            border-radius: 8px;
            background: var(--emerald);
            color: var(--white);
            font-size: 10px;
            font-weight: 700;
            justify-content: center;
            transition: .2s;
        }

        .btn-details:hover {
            background: var(--emerald-dark);
            transform: translateY(-2px);
        }

        .filters {
            display: flex;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }

        .filter-link {
            padding: 8px 16px;
            border: 1px solid var(--border);
            border-radius: 25px;
            color: var(--forest);
            background: var(--white);
            font-size: 10px;
            font-weight: 600;
            transition: .2s;
        }

        .filter-link:hover, .filter-link.active {
            background: var(--emerald);
            border-color: var(--emerald);
            color: var(--white);
        }

        .result-info {
            margin: 23px 0;
            color: var(--muted);
            font-size: 11px;
        }

        .result-info strong {
            color: var(--forest);
        }

        .snake-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 23px;
        }

        .snake-card {
            overflow: hidden;
            background: var(--white);
            border: 1px solid var(--border);
            border-radius: 14px;
            box-shadow: 0 4px 16px rgba(18,59,43,.05);
            transition: transform .25s, box-shadow .25s;
        }

        .snake-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 28px rgba(18,59,43,.12);
        }

        .image-wrap {
            width: 100%;
            height: 220px;
            position: relative;
            overflow: hidden;
            background: #E5EFE7;
        }

        .snake-image {
            width: 100%;
            height: 100%;
            display: block;
            object-fit: cover;
            transition: transform .35s;
        }

        .snake-card:hover .snake-image {
            transform: scale(1.04);
        }

        .image-placeholder {
            width: 100%;
            height: 100%;
            display: grid;
            place-items: center;
            color: var(--emerald);
            background: linear-gradient(135deg, #E4F1E6, #D2E9D8);
            font-size: 58px;
        }

        .snake-info {
            padding: 20px;
        }

        .snake-info h3 {
            color: var(--forest);
            font-size: 16px;
            font-weight: 700;
            line-height: 1.5;
        }

        .scientific {
            color: var(--muted);
            font-size: 11px;
            font-style: italic;
            margin: 3px 0 13px;
        }

        .description {
            color: var(--text);
            font-size: 11px;
            line-height: 1.9;
            margin-top: 7px;
            overflow-wrap: anywhere;
        }

        .badge {
            display: inline-block;
            padding: 5px 10px;
            margin: 0 4px 9px 0;
            border-radius: 20px;
            font-size: 9px;
            font-weight: 700;
        }

        .badge-yes {
            color: var(--danger);
            background: var(--danger-bg);
        }

        .badge-no {
            color: #176B49;
            background: var(--mint-soft);
        }

        .badge-category {
            color: #355D47;
            background: #E8F0E9;
        }

        .snake-details {
            margin-top: 14px;
            padding-top: 13px;
            border-top: 1px solid var(--border);
            color: var(--text);
            font-size: 11px;
        }

        .snake-details summary {
            color: var(--emerald-dark);
            font-weight: 700;
            cursor: pointer;
        }

        .snake-details p {
            margin-top: 10px;
            line-height: 1.7;
            overflow-wrap: anywhere;
        }

        .snake-details strong {
            color: var(--forest);
        }

        .empty-state, .error-state {
            margin: 20px auto;
            padding: 40px 20px;
            border-radius: 13px;
            text-align: center;
        }

        .empty-state {
            background: var(--white);
            border: 1px solid var(--border);
            color: var(--muted);
        }

        .empty-state h3 {
            color: var(--forest);
            font-size: 18px;
            margin-bottom: 8px;
        }

        .empty-state p, .error-state p {
            font-size: 11px;
        }

        .error-state {
            background: #FCEAE7;
            border: 1px solid #F0C8C1;
            color: #A94339;
        }

        .error-state h3 {
            font-size: 17px;
            margin-bottom: 8px;
        }

        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 35px;
        }

        .pagination a, .pagination span {
            min-width: 38px;
            padding: 8px 12px;
            border: 1px solid var(--border);
            border-radius: 7px;
            background: var(--white);
            color: var(--forest);
            font-size: 10px;
            font-weight: 600;
            text-align: center;
            transition: .2s;
        }

        .pagination a:hover, .pagination .current {
            background: var(--emerald);
            border-color: var(--emerald);
            color: var(--white);
        }

        .back-home {
            text-align: center;
            margin-top: 40px;
        }

        footer {
            padding: 32px 7%;
            background: var(--forest-dark);
            color: #DCE9DF;
            text-align: center;
            font-size: 11px;
        }

        footer strong {
            color: var(--white);
        }

        footer a {
            color: var(--mint);
            transition: .2s;
        }

        footer a:hover {
            color: #D7A943;
        }

        .footer-links {
            margin-top: 13px;
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 20px;
        }

        @media (max-width: 900px) {
            .snake-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .navbar {
                justify-content: center;
            }
        }

        @media (max-width: 600px) {
            .navbar {
                justify-content: center;
                padding: 14px;
            }

            .nav-links {
                gap: 12px;
            }

            .nav-links a {
                font-size: 10px;
            }

            .hero {
                padding: 50px 7%;
            }

            .container {
                padding: 35px 16px;
            }

            .stats {
                grid-template-columns: 1fr;
                margin-top: 20px;
            }

            .snake-grid {
                grid-template-columns: 1fr;
            }

            .search-form {
                flex-direction: column;
            }

            .search-form .btn {
                width: 100%;
            }

            .heading h2 {
                font-size: 23px;
            }

            .image-wrap {
                height: 230px;
            }
        }
    </style>
</head>

<body>

<header class="navbar">
    <a href="index.php" class="logo">🐍 Pinoy<span>Dex</span></a>

    <nav class="nav-links">
        <a href="index.php">Home</a>
        <a href="snakes.php">Snake Directory</a>
        <a href="conservation.php">Conservation</a>
        <a href="index.php#about">About</a>
        <a href="admin/login.php" class="nav-admin">Admin Login</a>
    </nav>
</header>

<section class="hero">
    <div class="hero-content">
        <span class="hero-tag">PHILIPPINE WILDLIFE DATABASE</span>

        <h1>Philippine Snake Directory</h1>

        <p>
            Explore and discover Philippine snake species.
            Learn about their scientific classification, natural habitats,
            distribution, conservation status, and venom information
            through the PinoyDex database.
        </p>
    </div>
</section>

<section class="stats">
    <div class="stat-card">
        <div class="stat-number"><?= $totalAll ?></div>
        <div class="stat-label">Total Species Records</div>
    </div>

    <div class="stat-card">
        <div class="stat-number"><?= $totalVenomous ?></div>
        <div class="stat-label">Venomous Records</div>
    </div>

    <div class="stat-card">
        <div class="stat-number"><?= $totalNonVenomous ?></div>
        <div class="stat-label">Non-Venomous Records</div>
    </div>
</section>

<main class="container">

    <div class="heading">
        <h2>🐍 Explore Snake Species</h2>
        <p>Discover Philippine snake records from the PinoyDex database.</p>
    </div>

    <?php if ($databaseError): ?>

        <div class="error-state">
            <h3>Unable to Load Snake Directory</h3>
            <p>Please try again later or contact the system administrator.</p>
        </div>

    <?php else: ?>

        <div class="search-area">
            <form method="GET" action="snakes.php" class="search-form">

                <input type="hidden" name="filter" value="<?= e($filter) ?>">

                <input
                    type="search"
                    name="search"
                    class="search-input"
                    placeholder="Search snake name, scientific name, category, or habitat..."
                    value="<?= e($search) ?>"
                    aria-label="Search snake records"
                >

                <button type="submit" class="btn btn-search">
                    🔍 Search Species
                </button>
            </form>

            <div class="filters">
                <a href="<?= e(pageUrl(1, $search, 'all')) ?>"
                   class="filter-link <?= $filter === 'all' ? 'active' : '' ?>">
                    All Species
                </a>

                <a href="<?= e(pageUrl(1, $search, 'venomous')) ?>"
                   class="filter-link <?= $filter === 'venomous' ? 'active' : '' ?>">
                    ☠️ Venomous
                </a>

                <a href="<?= e(pageUrl(1, $search, 'non-venomous')) ?>"
                   class="filter-link <?= $filter === 'non-venomous' ? 'active' : '' ?>">
                    🌿 Non-Venomous
                </a>
            </div>
        </div>

        <div class="result-info">
            Showing <strong><?= count($snakes) ?></strong>
            of <strong><?= $totalRecords ?></strong> matching records.

            <?php if ($search !== ''): ?>
                Search: <strong><?= e($search) ?></strong>
            <?php endif; ?>
        </div>

        <?php if (!empty($snakes)): ?>

            <div class="snake-grid">

                <?php foreach ($snakes as $snake): ?>

                    <?php
                        $imageUrl = snakeImageUrl($snake['image_path'] ?? '');
                        $snakeId = (int)$snake['snake_id'];
                    ?>

                    <article class="snake-card">

                        <div class="image-wrap">

                            <?php if ($imageUrl !== ''): ?>

                                <img
                                    src="<?= e($imageUrl) ?>"
                                    class="snake-image"
                                    alt="<?= e($snake['common_name']) ?>"
                                    loading="lazy"
                                    onerror="this.style.display='none';this.nextElementSibling.style.display='grid';"
                                >

                                <div class="image-placeholder"
                                     style="display:none;"
                                     role="img"
                                     aria-label="Snake image unavailable">
                                    🐍
                                </div>

                            <?php else: ?>

                                <div class="image-placeholder"
                                     role="img"
                                     aria-label="No snake image available">
                                    🐍
                                </div>

                            <?php endif; ?>

                        </div>

                        <div class="snake-info">

                            <h3><?= e($snake['common_name']) ?></h3>

                            <p class="scientific">
                                <?= e($snake['scientific_name']) ?>
                            </p>

                            <?php if ($snake['venomous'] === 'Yes'): ?>
                                <span class="badge badge-yes">☠️ VENOMOUS</span>
                            <?php else: ?>
                                <span class="badge badge-no">🌿 NON-VENOMOUS</span>
                            <?php endif; ?>

                            <?php if (!empty($snake['category_name'])): ?>
                                <div>
                                    <span class="badge badge-category">
                                        <?= e($snake['category_name']) ?>
                                    </span>
                                </div>
                            <?php endif; ?>

                            <p class="description">
                                <?= e(
                                    $snake['description']
                                    ?: 'No description available yet.'
                                ) ?>
                            </p>

                            <details class="snake-details">
                                <summary>View More Information</summary>

                                <p>
                                    <strong>Scientific Name:</strong>
                                    <i><?= e($snake['scientific_name']) ?></i>
                                </p>

                                <p>
                                    <strong>Category:</strong>
                                    <?= e($snake['category_name'] ?: 'Not assigned') ?>
                                </p>

                                <p>
                                    <strong>Natural Habitat:</strong>
                                    <?= e($snake['habitat_name'] ?: 'Not yet specified') ?>
                                </p>

                                <p>
                                    <strong>Distribution:</strong>
                                    <?= e($snake['distribution'] ?: 'Not specified') ?>
                                </p>

                                <p>
                                    <strong>Conservation Status:</strong>
                                    <?= e($snake['status_name'] ?: 'Not yet verified') ?>
                                </p>

                                <p>
                                    <strong>Venom Status:</strong>
                                    <?= $snake['venomous'] === 'Yes' ? 'Venomous' : 'Non-Venomous' ?>
                                </p>

                                <p>
                                    <strong>Record ID:</strong>
                                    <?= $snakeId ?>
                                </p>
                            </details>

                            <!-- VIEW FULL DETAILS BUTTON -->
                            <a
                                href="snake-details.php?id=<?= $snakeId ?>"
                                class="btn-details"
                            >
                                View Full Details →
                            </a>

                        </div>
                    </article>

                <?php endforeach; ?>

            </div>

            <?php if ($totalPages > 1): ?>

                <div class="pagination">

                    <?php if ($page > 1): ?>
                        <a href="<?= e(pageUrl($page - 1, $search, $filter)) ?>">
                            ← Previous
                        </a>
                    <?php endif; ?>

                    <?php if ($startPage > 1): ?>
                        <a href="<?= e(pageUrl(1, $search, $filter)) ?>">1</a>

                        <?php if ($startPage > 2): ?>
                            <span>...</span>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                        <?php if ($i === $page): ?>
                            <span class="current"><?= $i ?></span>
                        <?php else: ?>
                            <a href="<?= e(pageUrl($i, $search, $filter)) ?>">
                                <?= $i ?>
                            </a>
                        <?php endif; ?>

                    <?php endfor; ?>

                    <?php if ($endPage < $totalPages): ?>

                        <?php if ($endPage < $totalPages - 1): ?>
                            <span>...</span>
                        <?php endif; ?>

                        <a href="<?= e(pageUrl($totalPages, $search, $filter)) ?>">
                            <?= $totalPages ?>
                        </a>
                    <?php endif; ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="<?= e(pageUrl($page + 1, $search, $filter)) ?>">
                            Next →
                        </a>
                    <?php endif; ?>

                </div>

            <?php endif; ?>

        <?php else: ?>

            <div class="empty-state">
                <h3>No Snake Records Found</h3>
                <p>Try another search keyword or select a different filter.</p>
                <br>
                <a href="snakes.php" class="btn btn-primary">
                    View All Species
                </a>
            </div>

        <?php endif; ?>

    <?php endif; ?>

    <div class="back-home">
        <a href="index.php" class="btn btn-primary">
            ← Back to Homepage
        </a>
    </div>

</main>

<footer>
    <p>
        © <?= date('Y') ?>
        <strong>PinoyDex</strong> |
        Philippine Snakes Information System
    </p>

    <div class="footer-links">
        <a href="index.php">Home</a>
        <a href="snakes.php">Snake Directory</a>
        <a href="conservation.php">Conservation</a>
        <a href="index.php#about">About</a>
        <a href="admin/login.php">Admin Login</a>
    </div>
</footer>

</body>
</html>
