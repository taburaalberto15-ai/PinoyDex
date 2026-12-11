<?php
// =====================================================
// PINOYDEX ADMIN - COMPLETE SNAKE MANAGEMENT
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . '/../config/database.php';

// =====================================================
// HELPER FUNCTIONS
// =====================================================

function h($value): string {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function lookupExists(PDO $conn, string $table, string $column, int $id): bool {

    $allowed = [
        'snake_categories' => 'category_id',
        'habitats' => 'habitat_id',
        'conservation_status' => 'conservation_id'
    ];

    if (!isset($allowed[$table]) || $allowed[$table] !== $column) {
        return false;
    }

    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM `$table`
        WHERE `$column` = ?
    ");

    $stmt->execute([$id]);

    return (int)$stmt->fetchColumn() > 0;
}

function uploadSnakeImage($file, string $uploadDir, array $allowedTypes): array {

    if (!$file || !isset($file['error'])) {
        throw new RuntimeException("Snake image is required.");
    }

    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        throw new RuntimeException("Please select a snake image.");
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException(
            "Image upload failed. Please select a valid image."
        );
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException(
            "Image must not exceed 5MB."
        );
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException("Invalid image upload.");
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);

    if (!$finfo) {
        throw new RuntimeException(
            "Unable to validate the uploaded image."
        );
    }

    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!isset($allowedTypes[$mime])) {
        throw new RuntimeException(
            "Only JPG, PNG, and WEBP images are allowed."
        );
    }

    if (!is_dir($uploadDir)) {
        if (!mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            throw new RuntimeException(
                "Cannot create uploads/snakes folder."
            );
        }
    }

    $filename = bin2hex(random_bytes(16))
        . '.' . $allowedTypes[$mime];

    $destination = $uploadDir . $filename;
    $relativePath = 'uploads/snakes/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException(
            "Failed to save uploaded image."
        );
    }

    return [
        'path' => $relativePath,
        'absolute' => $destination
    ];
}

function removeSnakeImageFiles(array $paths): void {

    $uploadDirectory = dirname(__DIR__) . '/uploads/snakes/';

    foreach ($paths as $path) {

        $path = str_replace('\\', '/', (string)$path);

        if (strpos($path, 'uploads/snakes/') !== 0) {
            continue;
        }

        $filename = basename($path);

        if ($filename === '' || $filename === '.' || $filename === '..') {
            continue;
        }

        $fullPath = $uploadDirectory . $filename;

        if (is_file($fullPath)) {
            unlink($fullPath);
        }
    }
}

// =====================================================
// CSRF TOKEN
// =====================================================

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$message = '';
$error = '';

$uploadDir = __DIR__ . '/../uploads/snakes/';

$allowedTypes = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp'
];

// =====================================================
// LOAD DROPDOWN DATA
// =====================================================

$categories = [];
$habitats = [];
$conservationStatuses = [];

try {

    $categories = $conn->query("
        SELECT category_id, category_name
        FROM snake_categories
        ORDER BY category_name
    ")->fetchAll(PDO::FETCH_ASSOC);

    $habitats = $conn->query("
        SELECT habitat_id, habitat_name
        FROM habitats
        ORDER BY habitat_name
    ")->fetchAll(PDO::FETCH_ASSOC);

    $conservationStatuses = $conn->query("
        SELECT conservation_id, status_name
        FROM conservation_status
        ORDER BY status_name
    ")->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    $error = "Unable to load category, habitat, or conservation options.";
}

// =====================================================
// HANDLE POST ACTIONS
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['csrf_token'], $submittedToken)
    ) {

        $error = "Invalid security token. Please refresh the page.";

    } else {

        $action = $_POST['action'] ?? '';

        // =============================================
        // ADD SNAKE
        // =============================================

        if ($action === 'add') {

            $commonName = trim($_POST['common_name'] ?? '');
            $scientificName = trim($_POST['scientific_name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $venomous = $_POST['venomous'] ?? '';
            $distribution = trim($_POST['distribution'] ?? '');

            $categoryId = (int)($_POST['category_id'] ?? 0);

            $habitatId = ($_POST['habitat_id'] ?? '') !== ''
                ? (int)$_POST['habitat_id']
                : null;

            $conservationId = ($_POST['conservation_id'] ?? '') !== ''
                ? (int)$_POST['conservation_id']
                : null;

            $uploadedFile = null;

            try {

                if (
                    $commonName === '' ||
                    $scientificName === '' ||
                    !in_array($venomous, ['Yes', 'No'], true)
                ) {
                    throw new RuntimeException(
                        "Please complete all required fields."
                    );
                }

                if (
                    $categoryId <= 0 ||
                    !lookupExists(
                        $conn,
                        'snake_categories',
                        'category_id',
                        $categoryId
                    )
                ) {
                    throw new RuntimeException(
                        "Please select a valid snake category."
                    );
                }

                if (
                    $habitatId !== null &&
                    ($habitatId <= 0 ||
                    !lookupExists(
                        $conn,
                        'habitats',
                        'habitat_id',
                        $habitatId
                    ))
                ) {
                    throw new RuntimeException(
                        "Please select a valid habitat."
                    );
                }

                if (
                    $conservationId !== null &&
                    ($conservationId <= 0 ||
                    !lookupExists(
                        $conn,
                        'conservation_status',
                        'conservation_id',
                        $conservationId
                    ))
                ) {
                    throw new RuntimeException(
                        "Please select a valid conservation status."
                    );
                }

                // IMAGE REQUIRED
                $uploadedFile = uploadSnakeImage(
                    $_FILES['snake_image'] ?? null,
                    $uploadDir,
                    $allowedTypes
                );

                $conn->beginTransaction();

                $stmt = $conn->prepare("
                    INSERT INTO snakes (
                        common_name,
                        scientific_name,
                        description,
                        venomous,
                        habitat_id,
                        category_id,
                        conservation_id,
                        distribution
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $commonName,
                    $scientificName,
                    $description,
                    $venomous,
                    $habitatId,
                    $categoryId,
                    $conservationId,
                    $distribution
                ]);

                $snakeId = (int)$conn->lastInsertId();

                $imageStmt = $conn->prepare("
                    INSERT INTO snake_images (
                        snake_id,
                        image_path
                    )
                    VALUES (?, ?)
                ");

                $imageStmt->execute([
                    $snakeId,
                    $uploadedFile['path']
                ]);

                $conn->commit();

                $message = "Snake successfully added with image and classification!";

            } catch (Throwable $e) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                if (
                    $uploadedFile &&
                    is_file($uploadedFile['absolute'])
                ) {
                    unlink($uploadedFile['absolute']);
                }

                $error = $e instanceof RuntimeException
                    ? $e->getMessage()
                    : "Unable to add snake. Please check the database.";
            }
        }

        // =============================================
        // UPDATE SNAKE
        // =============================================

        elseif ($action === 'update') {

            $snakeId = (int)($_POST['snake_id'] ?? 0);

            $commonName = trim($_POST['common_name'] ?? '');
            $scientificName = trim($_POST['scientific_name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $venomous = $_POST['venomous'] ?? '';
            $distribution = trim($_POST['distribution'] ?? '');

            $categoryId = (int)($_POST['category_id'] ?? 0);

            $habitatId = ($_POST['habitat_id'] ?? '') !== ''
                ? (int)$_POST['habitat_id']
                : null;

            $conservationId = ($_POST['conservation_id'] ?? '') !== ''
                ? (int)$_POST['conservation_id']
                : null;

            $uploadedFile = null;
            $oldPaths = [];

            try {

                if (
                    $snakeId <= 0 ||
                    $commonName === '' ||
                    $scientificName === '' ||
                    !in_array($venomous, ['Yes', 'No'], true)
                ) {
                    throw new RuntimeException(
                        "Please complete all required fields."
                    );
                }

                if (
                    $categoryId <= 0 ||
                    !lookupExists(
                        $conn,
                        'snake_categories',
                        'category_id',
                        $categoryId
                    )
                ) {
                    throw new RuntimeException(
                        "Please select a valid snake category."
                    );
                }

                if (
                    $habitatId !== null &&
                    ($habitatId <= 0 ||
                    !lookupExists(
                        $conn,
                        'habitats',
                        'habitat_id',
                        $habitatId
                    ))
                ) {
                    throw new RuntimeException(
                        "Please select a valid habitat."
                    );
                }

                if (
                    $conservationId !== null &&
                    ($conservationId <= 0 ||
                    !lookupExists(
                        $conn,
                        'conservation_status',
                        'conservation_id',
                        $conservationId
                    ))
                ) {
                    throw new RuntimeException(
                        "Please select a valid conservation status."
                    );
                }

                $check = $conn->prepare("
                    SELECT snake_id
                    FROM snakes
                    WHERE snake_id = ?
                ");

                $check->execute([$snakeId]);

                if (!$check->fetch()) {
                    throw new RuntimeException(
                        "Snake record not found."
                    );
                }

                // CHECK NEW IMAGE
                $newImage = isset($_FILES['snake_image']) &&
                    ($_FILES['snake_image']['error'] ?? UPLOAD_ERR_NO_FILE)
                    !== UPLOAD_ERR_NO_FILE;

                if ($newImage) {

                    $uploadedFile = uploadSnakeImage(
                        $_FILES['snake_image'],
                        $uploadDir,
                        $allowedTypes
                    );

                    $oldStmt = $conn->prepare("
                        SELECT image_path
                        FROM snake_images
                        WHERE snake_id = ?
                    ");

                    $oldStmt->execute([$snakeId]);

                    $oldPaths = $oldStmt->fetchAll(PDO::FETCH_COLUMN);
                }

                $conn->beginTransaction();

                // UPDATE DETAILS AND CLASSIFICATIONS
                $stmt = $conn->prepare("
                    UPDATE snakes
                    SET
                        common_name = ?,
                        scientific_name = ?,
                        description = ?,
                        venomous = ?,
                        habitat_id = ?,
                        category_id = ?,
                        conservation_id = ?,
                        distribution = ?
                    WHERE snake_id = ?
                ");

                $stmt->execute([
                    $commonName,
                    $scientificName,
                    $description,
                    $venomous,
                    $habitatId,
                    $categoryId,
                    $conservationId,
                    $distribution,
                    $snakeId
                ]);

                // REPLACE IMAGE WHEN A NEW FILE IS UPLOADED
                if ($uploadedFile) {

                    $deleteOldImages = $conn->prepare("
                        DELETE FROM snake_images
                        WHERE snake_id = ?
                    ");

                    $deleteOldImages->execute([$snakeId]);

                    $imageStmt = $conn->prepare("
                        INSERT INTO snake_images (
                            snake_id,
                            image_path
                        )
                        VALUES (?, ?)
                    ");

                    $imageStmt->execute([
                        $snakeId,
                        $uploadedFile['path']
                    ]);
                }

                $conn->commit();

                if ($uploadedFile) {
                    removeSnakeImageFiles($oldPaths);
                }

                $message = "Snake information successfully updated!";

            } catch (Throwable $e) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                if (
                    $uploadedFile &&
                    is_file($uploadedFile['absolute'])
                ) {
                    unlink($uploadedFile['absolute']);
                }

                $error = $e instanceof RuntimeException
                    ? $e->getMessage()
                    : "Unable to update snake information.";
            }
        }

        // =============================================
        // DELETE SNAKE
        // =============================================

        elseif ($action === 'delete') {

            $snakeId = (int)($_POST['snake_id'] ?? 0);

            $imagePaths = [];

            try {

                if ($snakeId <= 0) {
                    throw new RuntimeException(
                        "Invalid snake record."
                    );
                }

                $stmt = $conn->prepare("
                    SELECT image_path
                    FROM snake_images
                    WHERE snake_id = ?
                ");

                $stmt->execute([$snakeId]);

                $imagePaths = $stmt->fetchAll(PDO::FETCH_COLUMN);

                $conn->beginTransaction();

                $deleteImages = $conn->prepare("
                    DELETE FROM snake_images
                    WHERE snake_id = ?
                ");

                $deleteImages->execute([$snakeId]);

                $delete = $conn->prepare("
                    DELETE FROM snakes
                    WHERE snake_id = ?
                ");

                $delete->execute([$snakeId]);

                if ($delete->rowCount() === 0) {
                    throw new RuntimeException(
                        "Snake record not found."
                    );
                }

                $conn->commit();

                removeSnakeImageFiles($imagePaths);

                $message = "Snake record successfully deleted!";

            } catch (Throwable $e) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                $error = $e instanceof RuntimeException
                    ? $e->getMessage()
                    : "Unable to delete snake record.";
            }
        }
    }
}

// =====================================================
// GET EDIT RECORD
// =====================================================

$editSnake = null;

if (isset($_GET['edit'])) {

    $editId = (int)$_GET['edit'];

    if ($editId > 0) {

        $stmt = $conn->prepare("
            SELECT
                s.*,
                (
                    SELECT image_path
                    FROM snake_images
                    WHERE snake_id = s.snake_id
                    ORDER BY image_id DESC
                    LIMIT 1
                ) AS image_path
            FROM snakes s
            WHERE s.snake_id = ?
        ");

        $stmt->execute([$editId]);

        $editSnake = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$editSnake) {
            $error = "Snake record not found.";
        }

    } else {
        $error = "Invalid snake record.";
    }
}

// =====================================================
// SEARCH AND LOAD SNAKE RECORDS
// =====================================================

$search = trim($_GET['search'] ?? '');

$snakes = [];
$totalSnakes = 0;

try {

    $sql = "
        SELECT
            s.*,
            c.category_name,
            h.habitat_name,
            cs.status_name,
            (
                SELECT image_path
                FROM snake_images
                WHERE snake_id = s.snake_id
                ORDER BY image_id DESC
                LIMIT 1
            ) AS image_path
        FROM snakes s

        LEFT JOIN snake_categories c
            ON s.category_id = c.category_id

        LEFT JOIN habitats h
            ON s.habitat_id = h.habitat_id

        LEFT JOIN conservation_status cs
            ON s.conservation_id = cs.conservation_id
    ";

    if ($search !== '') {
        $sql .= "
            WHERE s.common_name LIKE :common_search
            OR s.scientific_name LIKE :scientific_search
            OR c.category_name LIKE :category_search
        ";
    }

    $sql .= " ORDER BY s.snake_id DESC";

    $stmt = $conn->prepare($sql);

    if ($search !== '') {

        $keyword = "%{$search}%";

        $stmt->execute([
            'common_search' => $keyword,
            'scientific_search' => $keyword,
            'category_search' => $keyword
        ]);

    } else {

        $stmt->execute();
    }

    $snakes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalSnakes = (int)$conn->query("
        SELECT COUNT(*)
        FROM snakes
    ")->fetchColumn();

} catch (Throwable $e) {

    if ($error === '') {
        $error = "Unable to load snake records. Please check your database.";
    }
}

$editMode = is_array($editSnake);

$adminName = $_SESSION['admin_username']
    ?? $_SESSION['username']
    ?? 'Administrator';

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Snakes | PinoyDex Admin</title>
    <link rel="stylesheet" href="/assets/theme.css?v=1">

    <!-- POPPINS FONT -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>

        :root {
            --green-dark: #123326;
            --green: #246b4a;
            --green-mid: #2f7d57;
            --green-soft: #e7f3eb;
            --gold: #d4a84f;
            --cream: #f4f6f2;
            --text: #26352d;
            --muted: #7a8880;
            --border: #e6ebe6;
            --red: #c0453d;
            --red-soft: #fcebea;
            --blue: #2563a6;
            --blue-soft: #e8f1ff;
            --shadow: 0 1px 2px rgba(18,51,38,.04), 0 10px 30px rgba(18,51,38,.06);
            --shadow-hover: 0 2px 4px rgba(18,51,38,.05), 0 18px 40px rgba(18,51,38,.11);
            --ease: cubic-bezier(.2,.8,.2,1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        html { scroll-behavior: smooth; }

        body {
            background: var(--cream);
            color: var(--text);
            font-size: 13px;
            line-height: 1.6;
        }

        a { text-decoration: none; color: inherit; }

        :focus-visible {
            outline: 3px solid rgba(36,107,74,.4);
            outline-offset: 2px;
        }

        /* ================= SIDEBAR ================= */

        .sidebar {
            width: 260px;
            height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            overflow-y: auto;
            padding: 26px 16px;
            background:
                radial-gradient(circle at 0% 0%, rgba(46,139,87,.28), transparent 45%),
                var(--green-dark);
            color: white;
            z-index: 100;
            display: flex;
            flex-direction: column;
            animation: slideRight .7s var(--ease) both;
        }

        @keyframes slideRight {
            from { opacity: 0; transform: translateX(-30px); }
            to   { opacity: 1; transform: none; }
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0 10px 26px;
            border-bottom: 1px solid rgba(255,255,255,.1);
        }

        .brand-icon {
            width: 44px;
            height: 44px;
            border-radius: 13px;
            background: linear-gradient(135deg, #e2bd6a, var(--gold));
            display: grid;
            place-items: center;
            font-size: 23px;
            box-shadow: 0 6px 16px rgba(212,168,79,.35);
            animation: sway 5s ease-in-out infinite;
        }

        @keyframes sway {
            0%, 100% { transform: rotate(-7deg); }
            50%      { transform: rotate(7deg); }
        }

        .brand h2 { font-size: 20px; font-weight: 700; line-height: 1.2; }

        .brand small {
            display: block;
            color: #a9c3b3;
            font-size: 9px;
            letter-spacing: 1.2px;
            margin-top: 2px;
        }

        .nav-title {
            color: #86a593;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            margin: 24px 12px 10px;
        }

        .nav-link {
            position: relative;
            display: flex;
            align-items: center;
            gap: 12px;
            color: #cfddd4;
            padding: 12px 14px;
            margin-bottom: 4px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 500;
            transition: background .25s, color .25s, transform .25s var(--ease);
        }

        .nav-link:hover {
            background: rgba(255,255,255,.09);
            color: white;
            transform: translateX(4px);
        }

        .nav-link.active {
            background: rgba(255,255,255,.14);
            color: white;
            font-weight: 600;
        }

        .nav-link.active::before {
            content: "";
            position: absolute;
            left: -16px;
            top: 20%;
            height: 60%;
            width: 4px;
            border-radius: 0 4px 4px 0;
            background: var(--gold);
            animation: grow .6s .4s var(--ease) both;
        }

        @keyframes grow {
            from { transform: scaleY(0); }
            to   { transform: scaleY(1); }
        }

        .nav-link.logout { color: #ffc5be; }

        .sidebar-bottom {
            margin-top: auto;
            padding-top: 20px;
            border-top: 1px solid rgba(255,255,255,.1);
        }

        .admin-mini {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 12px 8px 4px;
        }

        .avatar {
            position: relative;
            width: 38px;
            height: 38px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            background: var(--gold);
            color: var(--green-dark);
            font-weight: 800;
        }

        .avatar::after {
            content: "";
            position: absolute;
            right: -1px;
            bottom: -1px;
            width: 11px;
            height: 11px;
            border-radius: 50%;
            background: #3ddc84;
            border: 2px solid var(--green-dark);
            animation: ping 2.2s infinite;
        }

        @keyframes ping {
            0%   { box-shadow: 0 0 0 0 rgba(61,220,132,.6); }
            70%  { box-shadow: 0 0 0 8px rgba(61,220,132,0); }
            100% { box-shadow: 0 0 0 0 rgba(61,220,132,0); }
        }

        .admin-mini strong { font-size: 13px; display: block; line-height: 1.3; }
        .admin-mini small { color: #a9c3b3; font-size: 11px; }

        /* ================= MAIN ================= */

        .main {
            width: calc(100% - 260px);
            min-height: 100vh;
            margin-left: 260px;
            padding: 0 36px 30px;
        }

        .content-header {
            position: sticky;
            top: 0;
            z-index: 20;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            padding: 24px 0 18px;
            margin-bottom: 8px;
            background: linear-gradient(var(--cream) 78%, rgba(244,246,242,0));
        }

        .content-header h1 {
            color: var(--green-dark);
            font-size: 25px;
            font-weight: 700;
            line-height: 1.25;
        }

        .welcome { color: var(--muted); font-size: 12px; }

        .header-left { display: flex; align-items: center; gap: 12px; }

        .menu-toggle {
            display: none;
            border: 1px solid var(--border);
            background: white;
            border-radius: 10px;
            width: 42px;
            height: 42px;
            font-size: 18px;
            cursor: pointer;
        }

        .admin-label {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: white;
            border: 1px solid var(--border);
            box-shadow: var(--shadow);
            color: var(--green);
            padding: 9px 15px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            white-space: nowrap;
        }

        .admin-label i {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #2fb36a;
            animation: ping 2s infinite;
        }

        /* ================= MOTION ================= */

        .rise {
            opacity: 0;
            transform: translateY(18px);
            animation: rise .7s var(--ease) forwards;
            animation-delay: calc(var(--i, 0) * 80ms + 120ms);
        }

        @keyframes rise { to { opacity: 1; transform: none; } }

        /* ================= ALERTS ================= */

        .alert-success,
        .alert-error {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px 16px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-size: 12.5px;
            font-weight: 500;
            transition: opacity .4s, transform .4s, margin .4s, padding .4s, max-height .4s;
            max-height: 120px;
        }

        .alert-success {
            color: #1f6b43;
            background: #e7f5eb;
            border: 1px solid #cce8d5;
        }

        .alert-error {
            color: #a8362e;
            background: #fff0ef;
            border: 1px solid #f5d2cf;
            animation: shake .5s cubic-bezier(.36,.07,.19,.97) both;
        }

        @keyframes shake {
            10%, 90% { transform: translateX(-2px); }
            20%, 80% { transform: translateX(4px); }
            30%, 50%, 70% { transform: translateX(-6px); }
            40%, 60% { transform: translateX(6px); }
        }

        .alert-icon {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            flex-shrink: 0;
            font-size: 13px;
            font-weight: 700;
            color: white;
            background: #2fb36a;
        }

        .alert-error .alert-icon { background: var(--red); }

        .alert-text { flex: 1; }

        .alert-close {
            border: none;
            background: transparent;
            color: inherit;
            font-size: 18px;
            line-height: 1;
            cursor: pointer;
            opacity: .55;
            transition: opacity .2s;
        }

        .alert-close:hover { opacity: 1; }

        .alert-hide {
            opacity: 0;
            transform: translateY(-8px);
            max-height: 0 !important;
            padding-top: 0 !important;
            padding-bottom: 0 !important;
            margin-bottom: 0 !important;
            overflow: hidden;
        }

        /* ================= PANELS ================= */

        .panel {
            background: white;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 26px;
            margin-bottom: 24px;
            box-shadow: var(--shadow);
        }

        .panel-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 14px;
            margin-bottom: 22px;
        }

        .panel h2 {
            color: var(--green-dark);
            font-size: 17px;
            font-weight: 700;
            line-height: 1.3;
        }

        .panel-head .welcome { margin-top: 3px; }

        .mode-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            white-space: nowrap;
            background: var(--green-soft);
            color: var(--green);
        }

        .mode-badge.editing { background: var(--blue-soft); color: var(--blue); }

        .panel.editing {
            border-color: #cfe0f5;
            box-shadow: 0 0 0 4px rgba(37,99,166,.07), var(--shadow);
        }

        /* ================= FORM ================= */

        .form-section {
            grid-column: 1 / -1;
            display: flex;
            align-items: center;
            gap: 12px;
            color: var(--green);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .6px;
            text-transform: uppercase;
            margin-top: 6px;
        }

        .form-section::after {
            content: "";
            flex: 1;
            height: 1px;
            background: var(--border);
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .form-group.full { grid-column: 1 / -1; }

        .form-group label {
            display: block;
            color: #344b3b;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 7px;
        }

        .req { color: var(--red); }

        .form-control {
            width: 100%;
            padding: 11px 14px;
            border: 1px solid #dce5df;
            border-radius: 10px;
            background: #fbfcfb;
            color: var(--text);
            font-size: 12.5px;
            transition: border-color .25s, box-shadow .25s, background .25s;
        }

        .form-control:hover { border-color: #c4d3c9; }

        .form-control:focus {
            outline: none;
            background: white;
            border-color: #39875c;
            box-shadow: 0 0 0 4px rgba(57,135,92,.12);
        }

        textarea.form-control { min-height: 110px; resize: vertical; }

        .form-group:focus-within > label { color: var(--green); }

        /* ================= UPLOAD ================= */

        .upload-box {
            position: relative;
            display: flex;
            align-items: center;
            gap: 22px;
            flex-wrap: wrap;
            border: 2px dashed #b9d5c2;
            border-radius: 14px;
            padding: 22px;
            background: #f8fbf9;
            transition: border-color .25s, background .25s, transform .25s var(--ease);
        }

        .upload-box.dragover {
            border-color: var(--green-mid);
            background: #eef8f1;
            transform: scale(1.01);
        }

        .upload-icon {
            width: 54px;
            height: 54px;
            border-radius: 15px;
            display: grid;
            place-items: center;
            background: var(--green-soft);
            font-size: 26px;
            flex-shrink: 0;
            transition: transform .4s var(--ease);
        }

        .upload-box.dragover .upload-icon { transform: translateY(-6px) scale(1.1); }

        .upload-info { flex: 1; min-width: 220px; }

        .upload-info strong { color: #285940; font-size: 13px; display: block; }

        .upload-info .welcome { margin-bottom: 10px; }

        .upload-info input { background: white; }

        .upload-error {
            display: none;
            margin-top: 8px;
            color: var(--red);
            font-size: 11.5px;
            font-weight: 500;
        }

        .upload-error.show { display: block; animation: shake .45s both; }

        .preview-block { display: flex; gap: 14px; flex-wrap: wrap; width: 100%; }

        .preview-item figcaption {
            font-size: 10.5px;
            color: var(--muted);
            margin-top: 6px;
        }

        .preview-image {
            width: 190px;
            height: 135px;
            object-fit: cover;
            border-radius: 12px;
            border: 1px solid var(--border);
            box-shadow: var(--shadow);
        }

        .preview-image.pop { animation: pop .5s var(--ease) both; }

        @keyframes pop {
            from { opacity: 0; transform: scale(.85); }
            to   { opacity: 1; transform: none; }
        }

        /* ================= BUTTONS ================= */

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            min-height: 40px;
            padding: 9px 18px;
            border: 1px solid transparent;
            border-radius: 10px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            position: relative;
            overflow: hidden;
            transition: transform .25s var(--ease), box-shadow .25s, background .25s;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 18px rgba(20,50,35,.13);
        }

        .btn:active { transform: translateY(0); }

        .btn-primary { background: var(--green); color: white; }
        .btn-primary:hover { background: var(--green-mid); }

        .btn-primary::after {
            content: "";
            position: absolute;
            top: 0;
            left: -80%;
            width: 50%;
            height: 100%;
            background: linear-gradient(100deg, transparent, rgba(255,255,255,.28), transparent);
            transform: skewX(-20deg);
        }

        .btn-primary:hover::after { left: 130%; transition: left .7s ease; }

        .btn-cancel { background: #edf2ee; color: #405b49; border-color: #dce6df; }
        .btn-edit { background: var(--blue-soft); color: var(--blue); border-color: #d5e5fb; }
        .btn-delete { background: var(--red-soft); color: var(--red); border-color: #f5d8d5; }
        .btn-danger { background: var(--red); color: white; }
        .btn-search { background: var(--green-dark); color: white; }

        .btn-sm { min-height: 33px; padding: 6px 12px; font-size: 11px; }

        .btn .spinner {
            display: none;
            width: 16px;
            height: 16px;
            border: 2.5px solid rgba(255,255,255,.35);
            border-top-color: white;
            border-radius: 50%;
            animation: spin .7s linear infinite;
        }

        .btn.loading { pointer-events: none; opacity: .9; }
        .btn.loading .spinner { display: inline-block; }

        @keyframes spin { to { transform: rotate(360deg); } }

        .form-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 24px;
            padding-top: 22px;
            border-top: 1px solid var(--border);
        }

        /* ================= TOOLBAR ================= */

        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }

        .search-form {
            display: flex;
            gap: 8px;
            max-width: 480px;
            width: 100%;
        }

        .search-field { position: relative; flex: 1; min-width: 0; }

        .search-field .form-control { padding-left: 38px; padding-right: 36px; }

        .search-field .s-icon {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 13px;
            opacity: .55;
            pointer-events: none;
        }

        .search-clear {
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            background: #edf2ee;
            color: #5a6d61;
            font-size: 13px;
            transition: background .2s;
        }

        .search-clear:hover { background: #dfe8e1; }

        .chips { display: flex; gap: 8px; flex-wrap: wrap; }

        .chip {
            border: 1px solid var(--border);
            background: white;
            color: #52665a;
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 11.5px;
            font-weight: 600;
            cursor: pointer;
            transition: all .25s var(--ease);
        }

        .chip:hover { border-color: var(--green); color: var(--green); }

        .chip.active {
            background: var(--green);
            border-color: var(--green);
            color: white;
        }

        .record-count { color: var(--muted); font-size: 12px; }
        .record-count strong { color: var(--green-dark); font-variant-numeric: tabular-nums; }

        .result-note {
            display: flex;
            align-items: center;
            gap: 10px;
            background: var(--green-soft);
            color: var(--green);
            border-radius: 10px;
            padding: 9px 14px;
            font-size: 12px;
            margin-bottom: 16px;
        }

        /* ================= TABLE ================= */

        .table-wrapper { width: 100%; overflow-x: auto; }

        table { width: 100%; border-collapse: collapse; min-width: 860px; }

        thead { background: #f2f7f3; }

        th {
            color: #45614e;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: .6px;
            text-align: left;
            text-transform: uppercase;
            padding: 14px 12px;
            white-space: nowrap;
        }

        th:first-child { border-radius: 10px 0 0 10px; }
        th:last-child { border-radius: 0 10px 10px 0; }

        td {
            padding: 13px 12px;
            border-bottom: 1px solid #edf1ee;
            color: #425448;
            font-size: 12px;
            vertical-align: middle;
        }

        tbody tr { transition: background .2s; }
        tbody tr:hover { background: #f8fbf9; }
        tbody tr:last-child td { border-bottom: none; }

        tbody tr.row-in {
            opacity: 0;
            transform: translateX(-12px);
            animation: rowIn .55s var(--ease) forwards;
            animation-delay: calc(var(--r, 0) * 45ms + 300ms);
        }

        @keyframes rowIn { to { opacity: 1; transform: none; } }

        tbody tr.hidden-row { display: none; }

        .snake-img {
            width: 76px;
            height: 62px;
            object-fit: cover;
            border-radius: 10px;
            border: 1px solid var(--border);
            transition: transform .35s var(--ease), box-shadow .35s;
        }

        tbody tr:hover .snake-img {
            transform: scale(1.08);
            box-shadow: 0 8px 18px rgba(20,50,35,.15);
        }

        .no-image {
            width: 76px;
            height: 62px;
            display: grid;
            place-items: center;
            background: #edf3ef;
            color: #84958a;
            border-radius: 10px;
            font-size: 10px;
        }

        .snake-name { color: var(--green-dark); font-weight: 600; font-size: 12.5px; }

        .scientific { font-style: italic; color: var(--muted); }

        .tag {
            display: inline-block;
            color: #45614e;
            background: #edf5ef;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 500;
        }

        .tag.empty { background: transparent; color: #a1aaa3; padding-left: 0; }

        .status-yes,
        .status-no {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 11px;
            border-radius: 20px;
            font-size: 10.5px;
            font-weight: 600;
            white-space: nowrap;
        }

        .status-yes::before,
        .status-no::before {
            content: "";
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        .status-yes { background: var(--red-soft); color: #b74640; }
        .status-no { background: var(--green-soft); color: #28744d; }

        .action-buttons { display: flex; align-items: center; gap: 7px; }
        .action-buttons form { margin: 0; }

        .empty-state { text-align: center; padding: 40px 15px; color: var(--muted); }

        .empty-icon {
            font-size: 40px;
            margin-bottom: 12px;
            display: inline-block;
            animation: float 3.5s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0); }
            50%      { transform: translateY(-7px); }
        }

        .empty-state strong { display: block; color: #294d37; margin-bottom: 5px; font-size: 14px; }

        #filterEmpty { display: none; }

        .main-footer {
            margin-top: 25px;
            text-align: center;
            color: #a1aaa3;
            font-size: 11px;
        }

        /* ================= DELETE MODAL ================= */

        .modal-backdrop {
            position: fixed;
            inset: 0;
            z-index: 300;
            display: grid;
            place-items: center;
            padding: 20px;
            background: rgba(10,30,20,.5);
            backdrop-filter: blur(3px);
            opacity: 0;
            visibility: hidden;
            transition: opacity .25s, visibility .25s;
        }

        .modal-backdrop.open { opacity: 1; visibility: visible; }

        .modal {
            width: 100%;
            max-width: 410px;
            background: white;
            border-radius: 18px;
            padding: 28px;
            text-align: center;
            box-shadow: 0 30px 80px rgba(0,0,0,.3);
            transform: translateY(20px) scale(.94);
            transition: transform .35s var(--ease);
        }

        .modal-backdrop.open .modal { transform: none; }

        .modal-icon {
            width: 62px;
            height: 62px;
            margin: 0 auto 16px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            background: var(--red-soft);
            font-size: 28px;
        }

        .modal h3 { color: var(--green-dark); font-size: 17px; margin-bottom: 8px; }

        .modal p { color: var(--muted); font-size: 12.5px; margin-bottom: 22px; }

        .modal p strong { color: var(--text); }

        .modal-actions { display: flex; gap: 10px; justify-content: center; }

        .modal-actions .btn { flex: 1; }

        /* ================= RESPONSIVE ================= */

        @media (max-width: 900px) {
            .menu-toggle { display: block; }

            .sidebar {
                transform: translateX(-105%);
                transition: transform .4s var(--ease);
                animation: none;
            }

            .sidebar.open { transform: none; box-shadow: 0 0 60px rgba(0,0,0,.35); }

            .main { width: 100%; margin-left: 0; padding: 0 20px 26px; }
        }

        @media (max-width: 600px) {
            .form-grid { grid-template-columns: 1fr; }
            .form-group.full { grid-column: auto; }
            .panel { padding: 18px; }
            .content-header h1 { font-size: 21px; }
            .admin-label { display: none; }
            .search-form { max-width: 100%; }
            .panel-head { flex-direction: column; }
            .preview-image { width: 100%; height: 170px; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
                animation-delay: 0ms !important;
                transition-duration: .01ms !important;
            }
            .rise, tbody tr.row-in { opacity: 1; transform: none; }
        }

    </style>

</head>

<body>

<!-- SIDEBAR -->

<aside class="sidebar" id="sidebar">

    <div class="brand">
        <div class="brand-icon">🐍</div>
        <div>
            <h2>PinoyDex</h2>
            <small>ADMIN CONTROL CENTER</small>
        </div>
    </div>

    <div class="nav-title">Main Menu</div>

    <a href="dashboard.php" class="nav-link">
        <span>▦</span> Dashboard
    </a>

    <a href="snakes.php" class="nav-link active">
        <span>🐍</span> Manage Snakes
    </a>

    <div class="nav-title">Website</div>

    <a href="../index.php" class="nav-link" target="_blank" rel="noopener">
        <span>⌂</span> Visit Website
    </a>

    <a href="../snakes.php" class="nav-link" target="_blank" rel="noopener">
        <span>☷</span> Snake Directory
    </a>

    <div class="sidebar-bottom">

        <a href="logout.php" class="nav-link logout">
            <span>↪</span> Logout
        </a>

        <div class="admin-mini">
            <div class="avatar"><?= h(strtoupper(substr($adminName, 0, 1))) ?></div>
            <div>
                <strong><?= h($adminName) ?></strong>
                <small>Administrator</small>
            </div>
        </div>

    </div>

</aside>

<!-- MAIN CONTENT -->

<main class="main">

    <div class="content-header">

        <div class="header-left">
            <button class="menu-toggle" id="menuToggle" type="button" aria-label="Open menu">☰</button>

            <div>
                <h1>Manage Snakes</h1>
                <p class="welcome">
                    Add, edit, search, and manage Philippine snake records.
                </p>
            </div>
        </div>

        <div class="admin-label">
            <i></i> Administrator
        </div>

    </div>

    <!-- ALERTS -->

    <?php if ($message): ?>

        <div class="alert-success" data-autohide="6000" role="status">
            <span class="alert-icon">✓</span>
            <span class="alert-text"><?= h($message) ?></span>
            <button type="button" class="alert-close" aria-label="Dismiss">×</button>
        </div>

    <?php endif; ?>

    <?php if ($error): ?>

        <div class="alert-error" role="alert">
            <span class="alert-icon">!</span>
            <span class="alert-text"><?= h($error) ?></span>
            <button type="button" class="alert-close" aria-label="Dismiss">×</button>
        </div>

    <?php endif; ?>

    <!-- ADD / EDIT FORM -->

    <section class="panel rise <?= $editMode ? 'editing' : '' ?>" id="snake-form" style="--i:0">

        <div class="panel-head">

            <div>
                <h2>
                    <?= $editMode ? 'Edit Snake Information' : 'Add New Snake' ?>
                </h2>

                <p class="welcome">
                    <?= $editMode
                        ? 'Update snake information and classifications.'
                        : 'Enter snake information, classifications, and upload its image.'
                    ?>
                </p>
            </div>

            <span class="mode-badge <?= $editMode ? 'editing' : '' ?>">
                <?= $editMode
                    ? '✎ Editing: ' . h($editSnake['common_name'])
                    : '＋ New record'
                ?>
            </span>

        </div>

        <form method="POST" enctype="multipart/form-data" id="snakeForm">

            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">

            <input
                type="hidden"
                name="action"
                value="<?= $editMode ? 'update' : 'add' ?>"
            >

            <?php if ($editMode): ?>

                <input
                    type="hidden"
                    name="snake_id"
                    value="<?= (int)$editSnake['snake_id'] ?>"
                >

            <?php endif; ?>

            <div class="form-grid">

                <div class="form-section">Basic information</div>

                <!-- COMMON NAME -->

                <div class="form-group">

                    <label for="common_name">Common Name <span class="req">*</span></label>

                    <input
                        type="text"
                        id="common_name"
                        name="common_name"
                        class="form-control"
                        placeholder="Example: Philippine Cobra"
                        maxlength="100"
                        value="<?= $editMode ? h($editSnake['common_name']) : '' ?>"
                        required
                    >

                </div>

                <!-- SCIENTIFIC NAME -->

                <div class="form-group">

                    <label for="scientific_name">Scientific Name <span class="req">*</span></label>

                    <input
                        type="text"
                        id="scientific_name"
                        name="scientific_name"
                        class="form-control"
                        placeholder="Example: Naja philippinensis"
                        maxlength="150"
                        value="<?= $editMode ? h($editSnake['scientific_name']) : '' ?>"
                        required
                    >

                </div>

                <!-- VENOMOUS -->

                <div class="form-group">

                    <label for="venomous">Venomous Status <span class="req">*</span></label>

                    <select id="venomous" name="venomous" class="form-control" required>

                        <option value="">Select Status</option>

                        <option
                            value="Yes"
                            <?= $editMode && $editSnake['venomous'] === 'Yes' ? 'selected' : '' ?>
                        >
                            Venomous
                        </option>

                        <option
                            value="No"
                            <?= $editMode && $editSnake['venomous'] === 'No' ? 'selected' : '' ?>
                        >
                            Non-Venomous
                        </option>

                    </select>

                </div>

                <!-- DISTRIBUTION -->

                <div class="form-group">

                    <label for="distribution">Distribution</label>

                    <input
                        type="text"
                        id="distribution"
                        name="distribution"
                        class="form-control"
                        placeholder="Example: Philippines"
                        value="<?= $editMode ? h($editSnake['distribution']) : '' ?>"
                    >

                </div>

                <div class="form-section">Classification</div>

                <!-- CATEGORY -->

                <div class="form-group">

                    <label for="category_id">Snake Category <span class="req">*</span></label>

                    <select id="category_id" name="category_id" class="form-control" required>

                        <option value="">Select Category</option>

                        <?php foreach ($categories as $category): ?>

                            <option
                                value="<?= (int)$category['category_id'] ?>"
                                <?= $editMode &&
                                    (int)$editSnake['category_id'] === (int)$category['category_id']
                                    ? 'selected'
                                    : ''
                                ?>
                            >
                                <?= h($category['category_name']) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <!-- HABITAT -->

                <div class="form-group">

                    <label for="habitat_id">Natural Habitat</label>

                    <select id="habitat_id" name="habitat_id" class="form-control">

                        <option value="">Select Habitat (Optional)</option>

                        <?php foreach ($habitats as $habitat): ?>

                            <option
                                value="<?= (int)$habitat['habitat_id'] ?>"
                                <?= $editMode &&
                                    (int)$editSnake['habitat_id'] === (int)$habitat['habitat_id']
                                    ? 'selected'
                                    : ''
                                ?>
                            >
                                <?= h($habitat['habitat_name']) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <!-- CONSERVATION STATUS -->

                <div class="form-group">

                    <label for="conservation_id">Conservation Status</label>

                    <select id="conservation_id" name="conservation_id" class="form-control">

                        <option value="">Select Status (Optional)</option>

                        <?php foreach ($conservationStatuses as $status): ?>

                            <option
                                value="<?= (int)$status['conservation_id'] ?>"
                                <?= $editMode &&
                                    (int)$editSnake['conservation_id'] === (int)$status['conservation_id']
                                    ? 'selected'
                                    : ''
                                ?>
                            >
                                <?= h($status['status_name']) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-section">Details &amp; photo</div>

                <!-- DESCRIPTION -->

                <div class="form-group full">

                    <label for="description">Description</label>

                    <textarea
                        id="description"
                        name="description"
                        class="form-control"
                        placeholder="Enter snake description..."
                    ><?= $editMode ? h($editSnake['description']) : '' ?></textarea>

                </div>

                <!-- IMAGE UPLOAD -->

                <div class="form-group full">

                    <label for="snake_image">
                        Snake Image
                        <?= $editMode
                            ? '(Optional - upload to replace current image)'
                            : '<span class="req">* Required</span>'
                        ?>
                    </label>

                    <div class="upload-box" id="uploadBox">

                        <div class="upload-icon">📷</div>

                        <div class="upload-info">

                            <strong>Drag &amp; drop an image here, or choose a file</strong>

                            <p class="welcome">
                                JPG, PNG, or WEBP. Maximum file size: 5MB.
                            </p>

                            <input
                                type="file"
                                name="snake_image"
                                id="snake_image"
                                accept="image/jpeg,image/png,image/webp"
                                class="form-control"
                                <?= !$editMode ? 'required' : '' ?>
                            >

                            <div class="upload-error" id="uploadError" role="alert"></div>

                        </div>

                        <div class="preview-block">

                            <?php if ($editMode && !empty($editSnake['image_path'])): ?>

                                <figure class="preview-item">
                                    <img
                                        src="../<?= h($editSnake['image_path']) ?>"
                                        class="preview-image"
                                        alt="Current snake image"
                                    >
                                    <figcaption>Current image</figcaption>
                                </figure>

                            <?php endif; ?>

                            <figure class="preview-item" id="newPreviewItem" style="display:none;">
                                <img
                                    id="imagePreview"
                                    class="preview-image"
                                    alt="New image preview"
                                >
                                <figcaption id="previewCaption">New image</figcaption>
                            </figure>

                        </div>

                    </div>

                </div>

            </div>

            <!-- FORM ACTIONS -->

            <div class="form-actions">

                <?php if ($editMode): ?>

                    <button type="submit" class="btn btn-primary" id="submitBtn">
                        <span class="spinner"></span>
                        <span class="btn-label">✓ Save Changes</span>
                    </button>

                    <a href="snakes.php" class="btn btn-cancel">
                        ✕ Cancel
                    </a>

                <?php else: ?>

                    <button type="submit" class="btn btn-primary" id="submitBtn">
                        <span class="spinner"></span>
                        <span class="btn-label">＋ Add Snake</span>
                    </button>

                    <button type="reset" class="btn btn-cancel">
                        ↻ Clear Form
                    </button>

                <?php endif; ?>

            </div>

        </form>

    </section>

    <!-- SNAKE RECORDS -->

    <section class="panel rise" style="--i:1">

        <div class="panel-head">
            <div>
                <h2>Snake Records</h2>
                <p class="welcome">Browse, filter, edit, or remove existing records.</p>
            </div>
        </div>

        <div class="toolbar">

            <form method="GET" action="snakes.php" class="search-form">

                <div class="search-field">

                    <span class="s-icon">🔍</span>

                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        placeholder="Search name, scientific name, or category..."
                        value="<?= h($search) ?>"
                        aria-label="Search snakes"
                    >

                    <?php if ($search !== ''): ?>
                        <a href="snakes.php" class="search-clear" title="Clear search" aria-label="Clear search">×</a>
                    <?php endif; ?>

                </div>

                <button type="submit" class="btn btn-search">
                    Search
                </button>

            </form>

            <div class="record-count">
                Showing <strong id="shownCount"><?= count($snakes) ?></strong>
                of <strong><?= (int)$totalSnakes ?></strong> records
            </div>

        </div>

        <?php if ($search !== ''): ?>
            <div class="result-note">
                🔎 Results for “<strong><?= h($search) ?></strong>”
            </div>
        <?php endif; ?>

        <?php if (!empty($snakes)): ?>
            <div class="chips" id="chips" style="margin-bottom:16px;">
                <button type="button" class="chip active" data-filter="all">All</button>
                <button type="button" class="chip" data-filter="Yes">Venomous</button>
                <button type="button" class="chip" data-filter="No">Non-Venomous</button>
            </div>
        <?php endif; ?>

        <div class="table-wrapper">

            <table id="snakeTable">

                <thead>

                    <tr>
                        <th>Image</th>
                        <th>Common Name</th>
                        <th>Scientific Name</th>
                        <th>Category</th>
                        <th>Habitat</th>
                        <th>Conservation</th>
                        <th>Venom Status</th>
                        <th>Actions</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($snakes as $index => $snake): ?>

                        <tr
                            class="row-in"
                            style="--r:<?= min($index, 12) ?>"
                            data-venom="<?= h($snake['venomous']) ?>"
                        >

                            <td>

                                <?php if (!empty($snake['image_path'])): ?>

                                    <img
                                        src="../<?= h($snake['image_path']) ?>"
                                        class="snake-img"
                                        alt="<?= h($snake['common_name']) ?>"
                                        loading="lazy"
                                    >

                                <?php else: ?>

                                    <div class="no-image">
                                        No Image
                                    </div>

                                <?php endif; ?>

                            </td>

                            <td>
                                <span class="snake-name"><?= h($snake['common_name']) ?></span>
                            </td>

                            <td>
                                <span class="scientific"><?= h($snake['scientific_name']) ?></span>
                            </td>

                            <td>
                                <span class="tag <?= $snake['category_name'] ? '' : 'empty' ?>">
                                    <?= h($snake['category_name'] ?: 'Not assigned') ?>
                                </span>
                            </td>

                            <td>
                                <span class="tag <?= $snake['habitat_name'] ? '' : 'empty' ?>">
                                    <?= h($snake['habitat_name'] ?: 'Not assigned') ?>
                                </span>
                            </td>

                            <td>
                                <span class="tag <?= $snake['status_name'] ? '' : 'empty' ?>">
                                    <?= h($snake['status_name'] ?: 'Not assigned') ?>
                                </span>
                            </td>

                            <td>

                                <?php if ($snake['venomous'] === 'Yes'): ?>

                                    <span class="status-yes">
                                        Venomous
                                    </span>

                                <?php else: ?>

                                    <span class="status-no">
                                        Non-Venomous
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <div class="action-buttons">

                                    <a
                                        href="snakes.php?edit=<?= (int)$snake['snake_id'] ?>#snake-form"
                                        class="btn btn-edit btn-sm"
                                    >
                                        ✎ Edit
                                    </a>

                                    <form
                                        method="POST"
                                        action="snakes.php"
                                        class="delete-form"
                                        data-name="<?= h($snake['common_name']) ?>"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= h($csrfToken) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="delete"
                                        >

                                        <input
                                            type="hidden"
                                            name="snake_id"
                                            value="<?= (int)$snake['snake_id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn btn-delete btn-sm"
                                        >
                                            🗑 Delete
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (empty($snakes)): ?>

                        <tr>

                            <td colspan="8">

                                <div class="empty-state">

                                    <div class="empty-icon">🐍</div>

                                    <strong>No Snake Records Found</strong>

                                    <p>
                                        <?= $search
                                            ? 'Try another search keyword.'
                                            : 'Add your first snake record using the form above.'
                                        ?>
                                    </p>

                                </div>

                            </td>

                        </tr>

                    <?php endif; ?>

                    <tr id="filterEmpty">
                        <td colspan="8">
                            <div class="empty-state">
                                <div class="empty-icon">🔍</div>
                                <strong>No matching records</strong>
                                <p>No snakes match this filter.</p>
                            </div>
                        </td>
                    </tr>

                </tbody>

            </table>

        </div>

    </section>

    <p class="main-footer">
        © <?= date('Y') ?> PinoyDex. Philippine Snakes Information System.
    </p>

</main>

<!-- DELETE CONFIRMATION -->

<div class="modal-backdrop" id="deleteModal" aria-hidden="true">

    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="deleteTitle">

        <div class="modal-icon">🗑</div>

        <h3 id="deleteTitle">Delete this snake?</h3>

        <p>
            <strong id="deleteName">This record</strong> and its images will be
            permanently removed. This action cannot be undone.
        </p>

        <div class="modal-actions">
            <button type="button" class="btn btn-cancel" id="deleteCancel">Cancel</button>
            <button type="button" class="btn btn-danger" id="deleteConfirm">Delete</button>
        </div>

    </div>

</div>

<script>

// ---------- Mobile menu ----------
(function () {
    const sidebar = document.getElementById('sidebar');
    const btn = document.getElementById('menuToggle');

    btn.addEventListener('click', function (e) {
        e.stopPropagation();
        sidebar.classList.toggle('open');
    });

    document.addEventListener('click', function (e) {
        if (!sidebar.contains(e.target)) sidebar.classList.remove('open');
    });
})();

// ---------- Dismissible / auto-hiding alerts ----------
document.querySelectorAll('.alert-success, .alert-error').forEach(function (box) {

    function dismiss() {
        box.classList.add('alert-hide');
        setTimeout(function () { box.remove(); }, 450);
    }

    box.querySelector('.alert-close').addEventListener('click', dismiss);

    const delay = parseInt(box.dataset.autohide, 10);
    if (delay) setTimeout(dismiss, delay);
});

// ---------- Image upload: preview, validation, drag & drop ----------
const imageInput = document.getElementById('snake_image');
const imagePreview = document.getElementById('imagePreview');
const previewItem = document.getElementById('newPreviewItem');
const previewCaption = document.getElementById('previewCaption');
const uploadBox = document.getElementById('uploadBox');
const uploadError = document.getElementById('uploadError');
const snakeForm = document.getElementById('snakeForm');

let previewUrl = null;

function resetPreview() {
    if (previewUrl) {
        URL.revokeObjectURL(previewUrl);
        previewUrl = null;
    }
    previewItem.style.display = 'none';
    imagePreview.removeAttribute('src');
    imagePreview.classList.remove('pop');
}

function showUploadError(text) {
    uploadError.textContent = text;
    uploadError.classList.remove('show');
    void uploadError.offsetWidth;
    uploadError.classList.add('show');
}

function handleFile() {

    const file = imageInput.files[0];

    uploadError.classList.remove('show');
    resetPreview();

    if (!file) return;

    const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];

    if (!allowedTypes.includes(file.type)) {
        showUploadError('Only JPG, PNG, and WEBP images are allowed.');
        imageInput.value = '';
        return;
    }

    if (file.size > 5 * 1024 * 1024) {
        showUploadError('Image must not exceed 5MB.');
        imageInput.value = '';
        return;
    }

    previewUrl = URL.createObjectURL(file);

    imagePreview.src = previewUrl;
    previewItem.style.display = 'block';
    previewCaption.textContent = 'New image · ' + (file.size / 1024 / 1024).toFixed(2) + ' MB';

    void imagePreview.offsetWidth;
    imagePreview.classList.add('pop');
}

imageInput.addEventListener('change', handleFile);

['dragenter', 'dragover'].forEach(function (evt) {
    uploadBox.addEventListener(evt, function (e) {
        e.preventDefault();
        uploadBox.classList.add('dragover');
    });
});

['dragleave', 'drop'].forEach(function (evt) {
    uploadBox.addEventListener(evt, function (e) {
        e.preventDefault();
        uploadBox.classList.remove('dragover');
    });
});

uploadBox.addEventListener('drop', function (e) {
    if (e.dataTransfer && e.dataTransfer.files.length) {
        imageInput.files = e.dataTransfer.files;
        handleFile();
    }
});

snakeForm.addEventListener('reset', function () {
    uploadError.classList.remove('show');
    resetPreview();
});

// ---------- Loading state on save ----------
snakeForm.addEventListener('submit', function () {
    if (snakeForm.checkValidity()) {
        document.getElementById('submitBtn').classList.add('loading');
    }
});

// ---------- Venomous filter chips ----------
(function () {
    const chips = document.querySelectorAll('.chip');
    if (!chips.length) return;

    const rows = document.querySelectorAll('#snakeTable tbody tr[data-venom]');
    const shown = document.getElementById('shownCount');
    const emptyRow = document.getElementById('filterEmpty');

    chips.forEach(function (chip) {
        chip.addEventListener('click', function () {

            chips.forEach(function (c) { c.classList.remove('active'); });
            chip.classList.add('active');

            const filter = chip.dataset.filter;
            let count = 0;

            rows.forEach(function (row) {
                const match = filter === 'all' || row.dataset.venom === filter;
                row.classList.toggle('hidden-row', !match);
                if (match) count++;
            });

            shown.textContent = count;
            emptyRow.style.display = count === 0 ? 'table-row' : 'none';
        });
    });
})();

// ---------- Delete confirmation modal ----------
(function () {
    const modal = document.getElementById('deleteModal');
    const nameEl = document.getElementById('deleteName');
    const cancel = document.getElementById('deleteCancel');
    const confirmBtn = document.getElementById('deleteConfirm');

    let pendingForm = null;

    function open(form) {
        pendingForm = form;
        nameEl.textContent = form.dataset.name || 'This record';
        modal.classList.add('open');
        modal.setAttribute('aria-hidden', 'false');
        cancel.focus();
    }

    function close() {
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
        pendingForm = null;
    }

    document.querySelectorAll('.delete-form').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            open(form);
        });
    });

    cancel.addEventListener('click', close);

    modal.addEventListener('click', function (e) {
        if (e.target === modal) close();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal.classList.contains('open')) close();
    });

    confirmBtn.addEventListener('click', function () {
        if (pendingForm) {
            confirmBtn.classList.add('loading');
            pendingForm.submit();
        }
    });
})();

</script>
<script src="live-snakes.js"></script>
</body>
</body>
</html>