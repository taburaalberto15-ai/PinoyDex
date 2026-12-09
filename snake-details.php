
<?php
require_once __DIR__ . '/config/database.php';

/* ==========================================
   PINOYDEX - INDIVIDUAL SNAKE DETAILS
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

function getSnakeImageUrl($path): string {
    $path = trim((string)($path ?? ''));
    $path = str_replace('\\', '/', $path);
    $path = ltrim($path, '/');

    if (str_starts_with($path, 'PinoyDex/')) {
        $path = substr($path, 9);
    }

    if (
        $path === '' ||
        !str_starts_with($path, 'uploads/snakes/') ||
        str_contains($path, '..')
    ) {
        return '';
    }

    return '/PinoyDex/' . $path;
}

/* GET SNAKE ID */

$snakeId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$snake = null;
$databaseError = false;

if (!$snakeId || $snakeId < 1) {
    http_response_code(404);
} else {
    try {

        $stmt = $conn->prepare("
            SELECT
                s.snake_id,
                s.common_name,
                s.scientific_name,
                s.description,
                s.venomous,
                s.distribution,
                s.created_at,

                c.category_name,
                h.habitat_name,
                cs.status_name,
                cs.description AS conservation_description,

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

            WHERE s.snake_id = :snake_id
            LIMIT 1
        ");

        $stmt->execute([
            'snake_id' => $snakeId
        ]);

        $snake = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$snake) {
            http_response_code(404);
        }

    } catch (Throwable $ex) {

        error_log('PinoyDex Snake Details Error: ' . $ex->getMessage());
        $databaseError = true;
        http_response_code(500);
    }
}

$imageUrl = $snake
    ? getSnakeImageUrl($snake['image_path'] ?? '')
    : '';

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<meta
    name="description"
    content="Detailed information about Philippine snake species in the PinoyDex wildlife database."
>

<title>
    <?= $snake
        ? e($snake['common_name']) . ' | PinoyDex'
        : 'Snake Details | PinoyDex'
    ?>
</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link
    href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap"
    rel="stylesheet"
>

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

body {
    background: var(--cream);
    color: var(--forest);
    line-height: 1.7;
}

a {
    text-decoration: none;
    color: inherit;
}

/* NAVIGATION */

.navbar {
    min-height: 76px;
    padding: 14px 7%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    background: var(--forest);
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
    flex-wrap: wrap;
    gap: 22px;
}

.nav-links a {
    color: #E2EEE5;
    font-size: 11px;
    font-weight: 600;
}

.nav-links a:hover {
    color: var(--mint);
}

/* HERO */

.hero {
    padding: 55px 8%;
    color: var(--white);
    background: linear-gradient(
        120deg,
        var(--forest-dark),
        var(--forest-light),
        var(--emerald-dark)
    );
}

.hero small {
    color: var(--mint);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 2px;
}

.hero h1 {
    margin-top: 10px;
    font-size: clamp(28px, 5vw, 40px);
    line-height: 1.25;
    font-weight: 800;
}

.hero p {
    margin-top: 10px;
    color: #E1EEE4;
    font-size: 12px;
}

/* CONTENT */

.container {
    max-width: 1100px;
    margin: auto;
    padding: 45px 22px;
}

.back-link {
    display: inline-block;
    margin-bottom: 22px;
    color: var(--emerald-dark);
    font-size: 12px;
    font-weight: 700;
}

.back-link:hover {
    text-decoration: underline;
}

.details-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    gap: 28px;
    align-items: start;
}

.main-image,
.no-image {
    width: 100%;
    height: 390px;
    border-radius: 15px;
    overflow: hidden;
    background: #E5EFE7;
    border: 1px solid var(--border);
}

.main-image {
    display: block;
    object-fit: cover;
}

.no-image {
    display: grid;
    place-items: center;
    font-size: 85px;
    color: var(--emerald);
}

.info-card {
    padding: 27px;
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 15px;
    box-shadow: 0 5px 20px rgba(18, 59, 43, .06);
}

.info-card h2 {
    font-size: 26px;
    line-height: 1.3;
    color: var(--forest);
}

.scientific {
    color: var(--muted);
    font-size: 13px;
    font-style: italic;
    margin: 7px 0 17px;
}

.badge {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 20px;
    margin: 0 5px 12px 0;
    font-size: 10px;
    font-weight: 700;
}

.badge-yes {
    background: var(--danger-bg);
    color: var(--danger);
}

.badge-no {
    background: var(--mint-soft);
    color: #176B49;
}

.badge-category {
    background: #E8F0E9;
    color: #355D47;
}

.info-row {
    padding: 13px 0;
    border-bottom: 1px solid var(--border);
}

.info-row:last-child {
    border-bottom: none;
}

.info-label {
    display: block;
    color: var(--muted);
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .6px;
}

.info-value {
    display: block;
    margin-top: 3px;
    color: var(--text);
    font-size: 12px;
    overflow-wrap: anywhere;
}

/* DESCRIPTION */

.description-card {
    margin-top: 25px;
    padding: 27px;
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 15px;
}

.description-card h3 {
    margin-bottom: 12px;
    color: var(--forest);
    font-size: 18px;
}

.description-card p {
    color: var(--text);
    font-size: 12px;
    line-height: 2;
    white-space: pre-line;
}

/* BUTTONS */

.actions {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 25px;
}

.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 11px 18px;
    border-radius: 8px;
    font-size: 11px;
    font-weight: 700;
    transition: .2s;
}

.btn-primary {
    background: var(--emerald);
    color: var(--white);
}

.btn-primary:hover {
    background: var(--emerald-dark);
}

.btn-outline {
    border: 1px solid var(--emerald);
    color: var(--emerald-dark);
    background: var(--white);
}

.btn-outline:hover {
    background: var(--mint-soft);
}

/* STATES */

.state-card {
    max-width: 650px;
    margin: 30px auto;
    padding: 40px 25px;
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 15px;
    text-align: center;
}

.state-card h2 {
    margin-bottom: 10px;
    font-size: 21px;
}

.state-card p {
    color: var(--muted);
    font-size: 12px;
    margin-bottom: 20px;
}

.error-text {
    color: var(--danger);
}

/* FOOTER */

footer {
    margin-top: 30px;
    padding: 30px 7%;
    background: var(--forest-dark);
    color: #DCE9DF;
    text-align: center;
    font-size: 11px;
}

footer strong {
    color: var(--white);
}

@media(max-width: 750px) {

    .navbar {
        justify-content: center;
    }

    .nav-links {
        justify-content: center;
        gap: 13px;
    }

    .details-layout {
        grid-template-columns: 1fr;
    }

    .main-image,
    .no-image {
        height: 290px;
    }

    .info-card,
    .description-card {
        padding: 20px;
    }
}

</style>

</head>

<body>

<header class="navbar">

    <a href="index.php" class="logo">
        🐍 Pinoy<span>Dex</span>
    </a>

    <nav class="nav-links">
        <a href="index.php">Home</a>
        <a href="snakes.php">Snake Directory</a>
        <a href="conservation.php">Conservation</a>
        <a href="index.php#about">About</a>
    </nav>

</header>

<section class="hero">

    <small>PHILIPPINE WILDLIFE DATABASE</small>

    <h1>Snake Species Information</h1>

    <p>
        Learn more about the species recorded in the PinoyDex database.
    </p>

</section>

<main class="container">

    <a href="snakes.php" class="back-link">
        ← Back to Snake Directory
    </a>

    <?php if ($databaseError): ?>

        <div class="state-card">

            <h2 class="error-text">
                Unable to Load Snake Information
            </h2>

            <p>
                Please try again later.
            </p>

            <a href="snakes.php" class="btn btn-primary">
                Return to Directory
            </a>

        </div>

    <?php elseif (!$snake): ?>

        <div class="state-card">

            <h2>Snake Record Not Found</h2>

            <p>
                The requested snake record does not exist or may have been removed.
            </p>

            <a href="snakes.php" class="btn btn-primary">
                Return to Snake Directory
            </a>

        </div>

    <?php else: ?>

        <div class="details-layout">

            <!-- IMAGE -->

            <div>

                <?php if ($imageUrl !== ''): ?>

                    <img
                        src="<?= e($imageUrl) ?>"
                        alt="<?= e($snake['common_name']) ?>"
                        class="main-image"
                        onerror="this.style.display='none';this.nextElementSibling.style.display='grid';"
                    >

                    <div class="no-image" style="display:none;">
                        🐍
                    </div>

                <?php else: ?>

                    <div class="no-image">
                        🐍
                    </div>

                <?php endif; ?>

            </div>

            <!-- BASIC INFORMATION -->

            <section class="info-card">

                <h2>
                    <?= e($snake['common_name']) ?>
                </h2>

                <p class="scientific">
                    <?= e($snake['scientific_name']) ?>
                </p>

                <?php if ($snake['venomous'] === 'Yes'): ?>

                    <span class="badge badge-yes">
                        ☠️ VENOMOUS
                    </span>

                <?php else: ?>

                    <span class="badge badge-no">
                        🌿 NON-VENOMOUS
                    </span>

                <?php endif; ?>

                <?php if (!empty($snake['category_name'])): ?>

                    <span class="badge badge-category">
                        <?= e($snake['category_name']) ?>
                    </span>

                <?php endif; ?>

                <div class="info-row">

                    <span class="info-label">
                        Scientific Name
                    </span>

                    <span class="info-value">
                        <i><?= e($snake['scientific_name']) ?></i>
                    </span>

                </div>

                <div class="info-row">

                    <span class="info-label">
                        Category
                    </span>

                    <span class="info-value">
                        <?= e($snake['category_name'] ?: 'Not assigned') ?>
                    </span>

                </div>

                <div class="info-row">

                    <span class="info-label">
                        Natural Habitat
                    </span>

                    <span class="info-value">
                        <?= e($snake['habitat_name'] ?: 'Not specified') ?>
                    </span>

                </div>

                <div class="info-row">

                    <span class="info-label">
                        Distribution
                    </span>

                    <span class="info-value">
                        <?= e($snake['distribution'] ?: 'Not specified') ?>
                    </span>

                </div>

                <div class="info-row">

                    <span class="info-label">
                        Conservation Status
                    </span>

                    <span class="info-value">
                        <?= e($snake['status_name'] ?: 'Not yet verified') ?>
                    </span>

                </div>

                <div class="info-row">

                    <span class="info-label">
                        Record ID
                    </span>

                    <span class="info-value">
                        #<?= (int)$snake['snake_id'] ?>
                    </span>

                </div>

            </section>

        </div>

        <!-- DESCRIPTION -->

        <section class="description-card">

            <h3>About This Species</h3>

            <p><?= e(
                $snake['description'] ?: 'No species description has been added yet.'
            ) ?></p>

        </section>

        <!-- CONSERVATION INFORMATION -->

        <section class="description-card">

            <h3>Conservation Information</h3>

            <p>
                <strong>Status:</strong>
                <?= e($snake['status_name'] ?: 'Not yet verified') ?>
            </p>

            <p>
                <?= e(
                    $snake['conservation_description']
                    ?: 'No additional conservation information is currently available.'
                ) ?>
            </p>

        </section>

        <div class="actions">

            <a href="snakes.php" class="btn btn-primary">
                ← Back to Directory
            </a>

            <a href="conservation.php" class="btn btn-outline">
                Learn About Conservation
            </a>

        </div>

    <?php endif; ?>

</main>

<footer>

    <p>
        © <?= date('Y') ?>
        <strong>PinoyDex</strong> |
        Philippine Snakes Information System
    </p>

</footer>

</body>
</html>
