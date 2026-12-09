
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

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Snakes | PinoyDex Admin</title>
    <link rel="stylesheet" href="/PinoyDex/assets/theme.css?v=1">
    <!-- POPPINS FONT -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        body {
            background: #f4f7f5;
            color: #263a2e;
            font-size: 13px;
            line-height: 1.6;
        }

        a {
            text-decoration: none;
        }

        /* LAYOUT */

        .layout {
            min-height: 100vh;
        }

        .sidebar {
            width: 255px;
            height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            overflow-y: auto;
            padding: 25px 17px;
            background: #173f2e;
            color: white;
            z-index: 100;
        }

        .brand {
            font-size: 25px;
            font-weight: 800;
            color: white;
            padding: 5px 12px 30px;
        }

        .brand span {
            color: #83d5a2;
        }

        .nav-title {
            color: #9bb7a5;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            margin: 23px 12px 10px;
        }

        .nav-link {
            display: block;
            color: #d9e8de;
            padding: 12px 14px;
            margin: 5px 0;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
            transition: .2s;
        }

        .nav-link:hover,
        .nav-link.active {
            background: #347b53;
            color: white;
        }

        .nav-link.logout {
            color: #ffc5be;
        }

        /* MAIN */

        .main {
            width: calc(100% - 255px);
            min-height: 100vh;
            margin-left: 255px;
            padding: 32px;
        }

        .content-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .content-header h1 {
            color: #173f2e;
            font-size: 25px;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .welcome {
            color: #78877e;
            font-size: 12px;
        }

        .admin-label {
            background: #e5f3e9;
            color: #247448;
            padding: 9px 14px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
        }

        /* ALERTS */

        .alert-success,
        .alert-error {
            padding: 14px 17px;
            border-radius: 9px;
            margin-bottom: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .alert-success {
            color: #247448;
            background: #e7f5eb;
            border: 1px solid #cce8d5;
        }

        .alert-error {
            color: #b33a32;
            background: #fff0ef;
            border: 1px solid #f5d2cf;
        }

        /* PANELS */

        .panel {
            background: white;
            border: 1px solid #e7eee9;
            border-radius: 14px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 4px 16px rgba(25, 65, 42, .045);
        }

        .panel h2 {
            color: #214b35;
            font-size: 18px;
            font-weight: 700;
            margin-bottom: 14px;
        }

        /* FORM */

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .form-group.full {
            grid-column: 1 / -1;
        }

        .form-group label {
            display: block;
            color: #344b3b;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 7px;
        }

        .form-control {
            width: 100%;
            padding: 11px 13px;
            border: 1px solid #dce5df;
            border-radius: 8px;
            background: white;
            color: #263a2e;
            font-size: 12px;
        }

        .form-control:focus {
            outline: none;
            border-color: #39875c;
            box-shadow: 0 0 0 3px rgba(57, 135, 92, .12);
        }

        textarea.form-control {
            min-height: 110px;
            resize: vertical;
        }

        /* UPLOAD */

        .upload-box {
            border: 2px dashed #b9d5c2;
            border-radius: 12px;
            padding: 22px;
            background: #f8fbf9;
        }

        .upload-box strong {
            color: #285940;
            font-size: 13px;
        }

        .upload-box input {
            margin-top: 12px;
        }

        .preview-image {
            width: 180px;
            height: 130px;
            object-fit: cover;
            border-radius: 10px;
            margin-top: 15px;
            border: 1px solid #dce5df;
        }

        /* BUTTONS */

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            min-height: 38px;
            padding: 9px 15px;
            border: 1px solid transparent;
            border-radius: 8px;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            transition: .2s;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(20, 50, 35, .1);
        }

        .btn-primary {
            background: #176b45;
            color: white;
        }

        .btn-cancel {
            background: #edf2ee;
            color: #405b49;
            border-color: #dce6df;
        }

        .btn-edit {
            background: #e8f1ff;
            color: #2563a6;
            border-color: #d5e5fb;
        }

        .btn-delete {
            background: #fff0ef;
            color: #bd3e36;
            border-color: #f5d8d5;
        }

        .btn-search {
            background: #256b83;
            color: white;
        }

        .btn-sm {
            min-height: 32px;
            padding: 6px 10px;
            font-size: 10px;
        }

        .form-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 22px;
        }

        /* TOOLBAR */

        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        .search-form {
            display: flex;
            gap: 8px;
            max-width: 470px;
            width: 100%;
        }

        .search-form input {
            flex: 1;
            min-width: 0;
        }

        .record-count {
            color: #718078;
            font-size: 12px;
        }

        /* TABLE */

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            background: #f2f7f3;
        }

        th {
            color: #45614e;
            font-size: 10px;
            font-weight: 800;
            text-align: left;
            text-transform: uppercase;
            padding: 14px 11px;
            white-space: nowrap;
        }

        td {
            padding: 13px 11px;
            border-bottom: 1px solid #edf1ee;
            color: #425448;
            font-size: 11px;
            vertical-align: middle;
        }

        tbody tr:hover {
            background: #f9fcfa;
        }

        .snake-img {
            width: 75px;
            height: 65px;
            object-fit: cover;
            border-radius: 8px;
            border: 1px solid #e3ebe5;
        }

        .no-image {
            width: 75px;
            height: 65px;
            display: grid;
            place-items: center;
            background: #edf3ef;
            color: #84958a;
            border-radius: 8px;
            font-size: 10px;
        }

        /* STATUS */

        .status-yes,
        .status-no {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 9px;
            font-weight: 700;
        }

        .status-yes {
            background: #fff0ed;
            color: #c34a3c;
        }

        .status-no {
            background: #e7f5eb;
            color: #247448;
        }

        .category-label,
        .detail-label {
            display: inline-block;
            color: #45614e;
            background: #edf5ef;
            padding: 5px 8px;
            border-radius: 6px;
            font-size: 9px;
            font-weight: 600;
        }

        /* ACTIONS */

        .action-buttons {
            display: flex;
            align-items: center;
            gap: 7px;
            flex-wrap: wrap;
        }

        .action-buttons form {
            margin: 0;
        }

        /* EMPTY STATE */

        .empty-state {
            text-align: center;
            padding: 35px 15px;
            color: #78867e;
        }

        .empty-icon {
            font-size: 38px;
            margin-bottom: 12px;
        }

        .empty-state strong {
            display: block;
            color: #294d37;
            margin-bottom: 5px;
        }

        /* FOOTER */

        .main-footer {
            margin-top: 25px;
            text-align: center;
            color: #78877e;
            font-size: 11px;
        }

        /* RESPONSIVE */

        @media(max-width: 1100px) {
            .table-wrapper {
                overflow-x: auto;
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
                width: 100%;
                height: auto;
                position: relative;
                padding: 17px;
            }

            .brand {
                padding-bottom: 12px;
            }

            .nav-title {
                margin-top: 13px;
            }

            .main {
                width: 100%;
                margin-left: 0;
                padding: 17px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-group.full {
                grid-column: auto;
            }

            .panel {
                padding: 17px;
            }

            .content-header h1 {
                font-size: 22px;
            }

            .search-form {
                max-width: 100%;
            }

            .action-buttons {
                min-width: 145px;
            }
        }

    </style>

</head>

<body>

<div class="layout">

    <!-- SIDEBAR -->

    <aside class="sidebar">

        <div class="brand">
            🐍 Pinoy<span>Dex</span>
        </div>

        <div class="nav-title">Main Menu</div>

        <a href="dashboard.php" class="nav-link">
            🏠 Dashboard
        </a>

        <a href="snakes.php" class="nav-link active">
            🐍 Manage Snakes
        </a>

        <div class="nav-title">Website</div>

        <a href="../index.php" class="nav-link" target="_blank">
            🌐 Visit Website
        </a>

        <a href="../snakes.php" class="nav-link" target="_blank">
            📚 Snake Directory
        </a>

        <div class="nav-title">Account</div>

        <a href="logout.php" class="nav-link logout">
            🚪 Logout
        </a>

    </aside>

    <!-- MAIN CONTENT -->

    <main class="main">

        <div class="content-header">

            <div>
                <h1>🐍 Manage Snakes</h1>

                <p class="welcome">
                    Add, edit, search, and manage Philippine snake records.
                </p>
            </div>

            <div class="admin-label">
                ● Administrator
            </div>

        </div>

        <!-- ALERTS -->

        <?php if ($message): ?>

            <div class="alert-success">
                ✓ <?= h($message) ?>
            </div>

        <?php endif; ?>

        <?php if ($error): ?>

            <div class="alert-error">
                ⚠ <?= h($error) ?>
            </div>

        <?php endif; ?>

        <!-- ADD / EDIT FORM -->

        <section class="panel" id="snake-form">

            <h2>
                <?= $editMode ? '✎ Edit Snake Information' : '＋ Add New Snake' ?>
            </h2>

            <p class="welcome" style="margin-bottom:20px;">

                <?= $editMode
                    ? 'Update snake information and classifications.'
                    : 'Enter snake information, classifications, and upload its image.'
                ?>

            </p>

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

                    <!-- COMMON NAME -->

                    <div class="form-group">

                        <label>Common Name *</label>

                        <input
                            type="text"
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

                        <label>Scientific Name *</label>

                        <input
                            type="text"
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

                        <label>Venomous Status *</label>

                        <select name="venomous" class="form-control" required>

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

                    <!-- CATEGORY -->

                    <div class="form-group">

                        <label>Snake Category *</label>

                        <select name="category_id" class="form-control" required>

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

                        <label>Natural Habitat</label>

                        <select name="habitat_id" class="form-control">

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

                        <label>Conservation Status</label>

                        <select name="conservation_id" class="form-control">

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

                    <!-- DISTRIBUTION -->

                    <div class="form-group">

                        <label>Distribution</label>

                        <input
                            type="text"
                            name="distribution"
                            class="form-control"
                            placeholder="Example: Philippines"
                            value="<?= $editMode ? h($editSnake['distribution']) : '' ?>"
                        >

                    </div>

                    <!-- DESCRIPTION -->

                    <div class="form-group full">

                        <label>Description</label>

                        <textarea
                            name="description"
                            class="form-control"
                            placeholder="Enter snake description..."
                        ><?= $editMode ? h($editSnake['description']) : '' ?></textarea>

                    </div>

                    <!-- IMAGE UPLOAD -->

                    <div class="form-group full">

                        <label>
                            Snake Image
                            <?= $editMode
                                ? '(Optional - upload to replace current image)'
                                : '* Required'
                            ?>
                        </label>

                        <div class="upload-box">

                            <strong>📷 Upload Snake Image</strong>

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

                            <?php if ($editMode && !empty($editSnake['image_path'])): ?>

                                <p class="welcome" style="margin-top:15px;">
                                    Current Image:
                                </p>

                                <img
                                    src="../<?= h($editSnake['image_path']) ?>"
                                    class="preview-image"
                                    alt="Current snake image"
                                >

                            <?php endif; ?>

                            <img
                                id="imagePreview"
                                class="preview-image"
                                alt="New image preview"
                                style="display:none;"
                            >

                        </div>

                    </div>

                </div>

                <!-- FORM ACTIONS -->

                <div class="form-actions">

                    <?php if ($editMode): ?>

                        <button type="submit" class="btn btn-primary">
                            ✓ Save Changes
                        </button>

                        <a href="snakes.php" class="btn btn-cancel">
                            ✕ Cancel
                        </a>

                    <?php else: ?>

                        <button type="submit" class="btn btn-primary">
                            ＋ Add Snake
                        </button>

                        <button type="reset" class="btn btn-cancel">
                            ↻ Clear Form
                        </button>

                    <?php endif; ?>

                </div>

            </form>

        </section>

        <!-- SNAKE RECORDS -->

        <section class="panel">

            <h2>📚 Snake Records</h2>

            <div class="toolbar">

                <form method="GET" action="snakes.php" class="search-form">

                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        placeholder="Search name, scientific name, or category..."
                        value="<?= h($search) ?>"
                    >

                    <button type="submit" class="btn btn-search">
                        🔍 Search
                    </button>

                </form>

                <div class="record-count">
                    Total Records: <strong><?= (int)$totalSnakes ?></strong>
                </div>

            </div>

            <div class="table-wrapper">

                <table>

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

                        <?php foreach ($snakes as $snake): ?>

                            <tr>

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
                                    <strong><?= h($snake['common_name']) ?></strong>
                                </td>

                                <td>
                                    <i><?= h($snake['scientific_name']) ?></i>
                                </td>

                                <td>
                                    <?= h($snake['category_name'] ?: 'Not assigned') ?>
                                </td>

                                <td>
                                    <?= h($snake['habitat_name'] ?: 'Not assigned') ?>
                                </td>

                                <td>
                                    <?= h($snake['status_name'] ?: 'Not assigned') ?>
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
                                            onsubmit="return confirm('Are you sure you want to delete this snake and its images?');"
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

                    </tbody>

                </table>

            </div>

        </section>

        <p class="main-footer">
            © <?= date('Y') ?> PinoyDex. Philippine Snakes Information System.
        </p>

    </main>

</div>

<!-- IMAGE PREVIEW -->

<script>

const imageInput = document.getElementById('snake_image');
const imagePreview = document.getElementById('imagePreview');
const snakeForm = document.getElementById('snakeForm');

let previewUrl = null;

imageInput.addEventListener('change', function () {

    const file = this.files[0];

    if (previewUrl) {
        URL.revokeObjectURL(previewUrl);
        previewUrl = null;
    }

    if (!file) {
        imagePreview.style.display = 'none';
        imagePreview.removeAttribute('src');
        return;
    }

    const allowedTypes = [
        'image/jpeg',
        'image/png',
        'image/webp'
    ];

    if (!allowedTypes.includes(file.type)) {

        alert('Only JPG, PNG, and WEBP images are allowed.');

        this.value = '';

        imagePreview.style.display = 'none';

        return;
    }

    if (file.size > 5 * 1024 * 1024) {

        alert('Image must not exceed 5MB.');

        this.value = '';

        imagePreview.style.display = 'none';

        return;
    }

    previewUrl = URL.createObjectURL(file);

    imagePreview.src = previewUrl;
    imagePreview.style.display = 'block';

});

snakeForm.addEventListener('reset', function () {

    imagePreview.style.display = 'none';
    imagePreview.removeAttribute('src');

    if (previewUrl) {
        URL.revokeObjectURL(previewUrl);
        previewUrl = null;
    }

});

</script>

</body>
</html>
