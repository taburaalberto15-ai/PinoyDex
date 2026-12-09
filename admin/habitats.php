
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . '/../config/database.php';

function h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

$formName = '';
$formDescription = '';
$editingHabitat = null;
$editingId = 0;

$search = trim($_GET['search'] ?? '');

if (strlen($search) > 100) {
    $search = substr($search, 0, 100);
}

/* =========================================
   HANDLE ADD, UPDATE AND DELETE
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)) {

        $errors[] = "Invalid request. Please refresh the page.";

    } else {

        $action = $_POST['action'] ?? '';

        try {

            /* ADD OR UPDATE */
            if ($action === 'add' || $action === 'update') {

                $formName = trim($_POST['habitat_name'] ?? '');
                $formDescription = trim($_POST['description'] ?? '');
                $editingId = (int)($_POST['habitat_id'] ?? 0);

                if ($formName === '') {
                    $errors[] = "Habitat name is required.";
                }

                if (mb_strlen($formName, 'UTF-8') > 100) {
                    $errors[] = "Habitat name must not exceed 100 characters.";
                }

                if ($action === 'update' && $editingId <= 0) {
                    $errors[] = "Invalid habitat ID.";
                }

                /* CHECK DUPLICATE */
                if (!$errors) {

                    $sql = "
                        SELECT COUNT(*)
                        FROM habitats
                        WHERE habitat_name = :name
                    ";

                    $params = [':name' => $formName];

                    if ($action === 'update') {
                        $sql .= " AND habitat_id != :id";
                        $params[':id'] = $editingId;
                    }

                    $check = $conn->prepare($sql);
                    $check->execute($params);

                    if ((int)$check->fetchColumn() > 0) {
                        $errors[] = "This habitat already exists.";
                    }
                }

                /* SAVE */
                if (!$errors) {

                    if ($action === 'add') {

                        $stmt = $conn->prepare("
                            INSERT INTO habitats
                                (habitat_name, description)
                            VALUES
                                (:name, :description)
                        ");

                        $stmt->execute([
                            ':name' => $formName,
                            ':description' => $formDescription
                        ]);

                        $_SESSION['flash'] = "Habitat successfully added.";

                    } else {

                        $check = $conn->prepare("
                            SELECT habitat_id
                            FROM habitats
                            WHERE habitat_id = :id
                        ");

                        $check->execute([':id' => $editingId]);

                        if (!$check->fetchColumn()) {
                            throw new Exception("Habitat not found.");
                        }

                        $stmt = $conn->prepare("
                            UPDATE habitats
                            SET habitat_name = :name,
                                description = :description
                            WHERE habitat_id = :id
                        ");

                        $stmt->execute([
                            ':name' => $formName,
                            ':description' => $formDescription,
                            ':id' => $editingId
                        ]);

                        $_SESSION['flash'] = "Habitat successfully updated.";
                    }

                    header("Location: habitats.php");
                    exit;
                }

                /* PRESERVE FORM AFTER VALIDATION ERROR */
                if ($action === 'update') {
                    $editingHabitat = [
                        'habitat_id' => $editingId,
                        'habitat_name' => $formName,
                        'description' => $formDescription
                    ];
                }

            /* DELETE */
            } elseif ($action === 'delete') {

                $habitatId = (int)($_POST['habitat_id'] ?? 0);

                if ($habitatId <= 0) {
                    throw new Exception("Invalid habitat ID.");
                }

                $check = $conn->prepare("
                    SELECT COUNT(*)
                    FROM snakes
                    WHERE habitat_id = :id
                ");

                $check->execute([':id' => $habitatId]);

                $usedCount = (int)$check->fetchColumn();

                if ($usedCount > 0) {

                    $errors[] = "This habitat cannot be deleted because it is assigned to {$usedCount} snake record(s).";

                } else {

                    $stmt = $conn->prepare("
                        DELETE FROM habitats
                        WHERE habitat_id = :id
                    ");

                    $stmt->execute([':id' => $habitatId]);

                    $_SESSION['flash'] = $stmt->rowCount() > 0
                        ? "Habitat successfully deleted."
                        : "Habitat not found or already deleted.";

                    header("Location: habitats.php");
                    exit;
                }

            } else {
                $errors[] = "Invalid form action.";
            }

        } catch (Throwable $error) {

            error_log("PinoyDex habitat error: " . $error->getMessage());

            $errors[] = "Something went wrong while processing your request. Please try again.";
        }
    }
}

/* =========================================
   LOAD HABITAT FOR EDITING
========================================= */

if ($editingHabitat === null &&
    $_SERVER['REQUEST_METHOD'] !== 'POST' &&
    isset($_GET['edit'])) {

    $editId = (int)$_GET['edit'];

    if ($editId > 0) {

        try {

            $stmt = $conn->prepare("
                SELECT habitat_id, habitat_name, description
                FROM habitats
                WHERE habitat_id = :id
            ");

            $stmt->execute([':id' => $editId]);

            $editingHabitat = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($editingHabitat) {
                $editingId = (int)$editingHabitat['habitat_id'];
                $formName = $editingHabitat['habitat_name'];
                $formDescription = $editingHabitat['description'] ?? '';
            } else {
                $errors[] = "Habitat not found.";
            }

        } catch (Throwable $error) {
            error_log("PinoyDex habitat edit error: " . $error->getMessage());
            $errors[] = "Unable to load the selected habitat.";
        }
    }
}

/* =========================================
   LOAD STATISTICS AND HABITATS
========================================= */

$habitats = [];
$totalHabitats = 0;
$totalAssigned = 0;
$unassignedHabitats = 0;
$loadError = false;

try {

    $stmt = $conn->query("
        SELECT COUNT(*)
        FROM habitats
    ");
    $totalHabitats = (int)$stmt->fetchColumn();

    $stmt = $conn->query("
        SELECT COUNT(*)
        FROM snakes
        WHERE habitat_id IS NOT NULL
    ");
    $totalAssigned = (int)$stmt->fetchColumn();

    $stmt = $conn->query("
        SELECT COUNT(*)
        FROM habitats h
        WHERE NOT EXISTS (
            SELECT 1
            FROM snakes s
            WHERE s.habitat_id = h.habitat_id
        )
    ");
    $unassignedHabitats = (int)$stmt->fetchColumn();

    $sql = "
        SELECT
            h.habitat_id,
            h.habitat_name,
            h.description,
            h.created_at,
            (
                SELECT COUNT(*)
                FROM snakes s
                WHERE s.habitat_id = h.habitat_id
            ) AS snake_count
        FROM habitats h
    ";

    $params = [];

    if ($search !== '') {
        $sql .= "
            WHERE h.habitat_name LIKE :search
               OR h.description LIKE :search
        ";

        $params[':search'] = '%' . $search . '%';
    }

    $sql .= " ORDER BY h.habitat_id DESC";

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);

    $habitats = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $error) {

    error_log("PinoyDex habitat loading error: " . $error->getMessage());
    $loadError = true;
}

?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Habitat Management | PinoyDex Admin</title>

<style>
:root {
    --forest: #123b2b;
    --forest-dark: #0b291e;
    --forest-light: #1d563d;
    --emerald: #16865a;
    --mint: #8ed5a8;
    --background: #f4f7f4;
    --text: #26382d;
    --muted: #718078;
    --border: #e3ebe5;
    --danger: #c94343;
    --danger-bg: #fff0f0;
    --success: #16804f;
    --success-bg: #e9f7ee;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: "Segoe UI", Arial, sans-serif;
    background: var(--background);
    color: var(--text);
    min-height: 100vh;
}

a {
    text-decoration: none;
}

/* SIDEBAR */

.sidebar {
    position: fixed;
    top: 0;
    left: 0;
    width: 255px;
    height: 100vh;
    padding: 28px 17px;
    background: var(--forest-dark);
    color: white;
    overflow-y: auto;
    z-index: 100;
}

.brand {
    font-size: 25px;
    font-weight: 800;
    padding: 0 12px 35px;
}

.brand span {
    color: var(--mint);
}

.menu-title {
    color: #91aa99;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 1.5px;
    text-transform: uppercase;
    padding: 17px 12px 10px;
}

.sidebar a {
    display: block;
    padding: 13px 14px;
    margin: 4px 0;
    color: #d4e2d8;
    border-radius: 9px;
    font-size: 14px;
    font-weight: 600;
    transition: .2s;
}

.sidebar a:hover,
.sidebar a.active {
    background: var(--forest-light);
    color: white;
}

.sidebar a.active {
    border-left: 4px solid var(--mint);
}

/* MAIN */

.main {
    margin-left: 255px;
    padding: 35px;
    min-height: 100vh;
    width: calc(100% - 255px);
}

.topbar {
    margin-bottom: 28px;
}

.topbar h1 {
    color: var(--forest);
    font-size: 29px;
    margin-bottom: 7px;
}

.topbar p {
    color: var(--muted);
    font-size: 14px;
}

/* MESSAGES */

.message {
    padding: 14px 18px;
    border-radius: 10px;
    margin-bottom: 16px;
    font-size: 14px;
    font-weight: 600;
}

.message.success {
    background: var(--success-bg);
    color: var(--success);
    border: 1px solid #c9e8d4;
}

.message.error {
    background: var(--danger-bg);
    color: var(--danger);
    border: 1px solid #f1d0d0;
}

/* STATISTICS */

.stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card {
    padding: 24px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    box-shadow: 0 5px 18px rgba(18,59,43,.04);
}

.stat-card p {
    color: var(--muted);
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 9px;
}

.stat-card h2 {
    color: var(--forest);
    font-size: 31px;
}

/* CONTENT */

.content-grid {
    display: grid;
    grid-template-columns: minmax(280px, .8fr) minmax(0, 1.7fr);
    gap: 22px;
    align-items: start;
}

.panel {
    min-width: 0;
    padding: 25px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    box-shadow: 0 5px 18px rgba(18,59,43,.04);
}

.panel h2 {
    color: var(--forest);
    font-size: 19px;
    margin-bottom: 22px;
}

/* FORM */

label {
    display: block;
    color: var(--forest);
    font-size: 13px;
    font-weight: 700;
    margin: 17px 0 8px;
}

.form-control {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid #dce6de;
    border-radius: 9px;
    outline: none;
    background: #fbfdfb;
    color: var(--text);
    font: inherit;
    font-size: 14px;
    transition: .2s;
}

.form-control:focus {
    border-color: var(--emerald);
    box-shadow: 0 0 0 3px rgba(22,134,90,.10);
}

textarea.form-control {
    min-height: 145px;
    resize: vertical;
}

.save-btn {
    display: block;
    width: 100%;
    margin-top: 20px;
    padding: 13px 18px;
    background: var(--emerald);
    color: white;
    border: none;
    border-radius: 9px;
    font-size: 14px;
    font-weight: 800;
    cursor: pointer;
    transition: .2s;
}

.save-btn:hover {
    background: var(--forest);
}

.cancel {
    display: block;
    margin-top: 13px;
    text-align: center;
    color: var(--muted);
    font-size: 13px;
    font-weight: 700;
}

.cancel:hover {
    color: var(--danger);
}

/* SEARCH */

.search-form {
    display: flex;
    gap: 9px;
    margin-bottom: 20px;
}

.search-form input {
    flex: 1;
    min-width: 0;
}

.search-btn,
.clear-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 11px 15px;
    border: none;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}

.search-btn {
    background: var(--forest);
    color: white;
}

.search-btn:hover {
    background: var(--emerald);
}

.clear-btn {
    background: #edf3ee;
    color: var(--forest);
}

/* TABLE */

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 550px;
}

thead {
    background: #edf5ef;
}

th {
    padding: 14px 12px;
    color: var(--forest);
    text-align: left;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: .5px;
}

td {
    padding: 15px 12px;
    border-bottom: 1px solid #edf1ed;
    vertical-align: middle;
    font-size: 13px;
}

tbody tr:hover {
    background: #fbfdfb;
}

.habitat-name {
    color: var(--forest);
    font-weight: 800;
    font-size: 14px;
}

.habitat-description {
    display: block;
    max-width: 260px;
    margin-top: 5px;
    color: var(--muted);
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.count-badge {
    display: inline-block;
    min-width: 32px;
    padding: 6px 10px;
    text-align: center;
    background: #eaf5ed;
    color: var(--forest);
    border-radius: 7px;
    font-weight: 800;
}

.actions {
    display: flex;
    align-items: center;
    gap: 7px;
}

.edit-btn,
.delete-btn {
    padding: 8px 11px;
    border: none;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
}

.edit-btn {
    background: #e8f2eb;
    color: var(--forest);
}

.delete-btn {
    background: var(--danger-bg);
    color: var(--danger);
}

.edit-btn:hover {
    background: var(--mint);
}

.delete-btn:hover {
    background: #f8dada;
}

.actions form {
    margin: 0;
}

.empty {
    padding: 35px;
    text-align: center;
    color: var(--muted);
}

.table-error {
    padding: 25px;
    background: var(--danger-bg);
    border-radius: 10px;
    color: var(--danger);
}

/* RESPONSIVE */

@media (max-width: 1100px) {
    .content-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 850px) {
    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
        padding: 17px;
    }

    .brand {
        padding: 0 10px 15px;
    }

    .menu-title {
        padding-top: 12px;
    }

    .sidebar a {
        display: inline-block;
        margin: 3px;
        padding: 10px;
        font-size: 12px;
    }

    .main {
        width: 100%;
        margin-left: 0;
        padding: 22px;
    }

    .stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 520px) {
    .main {
        padding: 15px;
    }

    .topbar h1 {
        font-size: 23px;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .panel {
        padding: 18px;
    }

    .search-form {
        flex-wrap: wrap;
    }

    .search-form input {
        flex-basis: 100%;
    }
}
</style>

</head>

<body>

<aside class="sidebar">

    <div class="brand">🐍 Pinoy<span>Dex</span></div>

    <div class="menu-title">Main Menu</div>

    <a href="dashboard.php">🏠 Dashboard</a>
    <a href="snakes.php">🐍 Manage Snakes</a>
    <a href="categories.php">📚 Categories</a>
    <a href="habitats.php" class="active">🌿 Habitats</a>
    <a href="conservation.php">🛡️ Conservation Status</a>

    <div class="menu-title">Website</div>

    <a href="../index.php">🌐 Visit Website</a>
    <a href="../snakes.php">📖 Snake Directory</a>
    <a href="../conservation.php">🌱 Conservation Page</a>

    <div class="menu-title">Account</div>

    <a href="logout.php">🚪 Logout</a>

</aside>

<main class="main">

    <header class="topbar">
        <h1>Habitat Management</h1>
        <p>Manage the natural environments of Philippine snakes.</p>
    </header>

    <?php if ($flash): ?>
        <div class="message success">
            <?= h($flash) ?>
        </div>
    <?php endif; ?>

    <?php foreach ($errors as $error): ?>
        <div class="message error">
            <?= h($error) ?>
        </div>
    <?php endforeach; ?>

    <section class="stats">

        <div class="stat-card">
            <p>Total Habitats</p>
            <h2><?= $totalHabitats ?></h2>
        </div>

        <div class="stat-card">
            <p>Snakes with Assigned Habitats</p>
            <h2><?= $totalAssigned ?></h2>
        </div>

        <div class="stat-card">
            <p>Habitats Without Snake Records</p>
            <h2><?= $unassignedHabitats ?></h2>
        </div>

    </section>

    <section class="content-grid">

        <!-- HABITAT FORM -->

        <div class="panel">

            <h2>
                <?= $editingHabitat
                    ? '✏️ Edit Habitat'
                    : '➕ Add New Habitat' ?>
            </h2>

            <form method="POST" action="habitats.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= h($_SESSION['csrf_token']) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="<?= $editingHabitat ? 'update' : 'add' ?>"
                >

                <?php if ($editingHabitat): ?>

                    <input
                        type="hidden"
                        name="habitat_id"
                        value="<?= (int)$editingId ?>"
                    >

                <?php endif; ?>

                <label for="habitat_name">
                    Habitat Name *
                </label>

                <input
                    class="form-control"
                    type="text"
                    id="habitat_name"
                    name="habitat_name"
                    maxlength="100"
                    placeholder="Example: Tropical Rainforest"
                    value="<?= h($formName) ?>"
                    required
                >

                <label for="description">
                    Description
                </label>

                <textarea
                    class="form-control"
                    id="description"
                    name="description"
                    placeholder="Enter a short habitat description..."
                ><?= h($formDescription) ?></textarea>

                <button type="submit" class="save-btn">
                    <?= $editingHabitat
                        ? 'Update Habitat'
                        : 'Save Habitat' ?>
                </button>

                <?php if ($editingHabitat): ?>

                    <a href="habitats.php" class="cancel">
                        Cancel Editing
                    </a>

                <?php endif; ?>

            </form>

        </div>

        <!-- HABITAT TABLE -->

        <div class="panel">

            <h2>🌿 Philippine Snake Habitats</h2>

            <form method="GET" action="habitats.php" class="search-form">

                <input
                    class="form-control"
                    type="text"
                    name="search"
                    maxlength="100"
                    placeholder="Search habitat name or description..."
                    value="<?= h($search) ?>"
                >

                <button type="submit" class="search-btn">
                    Search
                </button>

                <?php if ($search !== ''): ?>

                    <a href="habitats.php" class="clear-btn">
                        Clear
                    </a>

                <?php endif; ?>

            </form>

            <?php if ($loadError): ?>

                <div class="table-error">
                    Unable to load habitats. Please check the database connection.
                </div>

            <?php else: ?>

                <div class="table-wrap">

                    <table>

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Habitat</th>
                                <th>Snakes</th>
                                <th>Actions</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (empty($habitats)): ?>

                            <tr>
                                <td colspan="4" class="empty">
                                    <?= $search !== ''
                                        ? 'No matching habitats found.'
                                        : 'No habitats have been added yet.' ?>
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($habitats as $habitat): ?>

                                <tr>

                                    <td>
                                        #<?= (int)$habitat['habitat_id'] ?>
                                    </td>

                                    <td>

                                        <span class="habitat-name">
                                            <?= h($habitat['habitat_name']) ?>
                                        </span>

                                        <span class="habitat-description">
                                            <?= h(
                                                $habitat['description']
                                                ?: 'No description available.'
                                            ) ?>
                                        </span>

                                    </td>

                                    <td>
                                        <span class="count-badge">
                                            <?= (int)$habitat['snake_count'] ?>
                                        </span>
                                    </td>

                                    <td>

                                        <div class="actions">

                                            <a
                                                class="edit-btn"
                                                href="habitats.php?edit=<?= (int)$habitat['habitat_id'] ?>"
                                            >
                                                Edit
                                            </a>

                                            <form
                                                method="POST"
                                                action="habitats.php"
                                                onsubmit="return confirm('Are you sure you want to delete this habitat? Habitats assigned to snake records cannot be deleted.');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= h($_SESSION['csrf_token']) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value="delete"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="habitat_id"
                                                    value="<?= (int)$habitat['habitat_id'] ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="delete-btn"
                                                >
                                                    Delete
                                                </button>

                                            </form>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </div>

    </section>

</main>

</body>
</html>
                                