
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
$editingId = 0;
$search = trim($_GET['search'] ?? '');

if (strlen($search) > 100) {
    $search = substr($search, 0, 100);
}

/* =========================================
   HANDLE FORM SUBMISSIONS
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

                $formName = trim($_POST['status_name'] ?? '');
                $formDescription = trim($_POST['description'] ?? '');
                $editingId = (int)($_POST['conservation_id'] ?? 0);

                if ($formName === '') {
                    $errors[] = "Conservation status name is required.";
                }

                if (mb_strlen($formName, 'UTF-8') > 100) {
                    $errors[] = "Status name must not exceed 100 characters.";
                }

                if ($action === 'update' && $editingId <= 0) {
                    $errors[] = "Invalid conservation status ID.";
                }

                /* CHECK DUPLICATE NAME */
                if (!$errors) {

                    $sql = "
                        SELECT COUNT(*)
                        FROM conservation_status
                        WHERE status_name = :name
                    ";

                    $params = [':name' => $formName];

                    if ($action === 'update') {
                        $sql .= " AND conservation_id != :id";
                        $params[':id'] = $editingId;
                    }

                    $check = $conn->prepare($sql);
                    $check->execute($params);

                    if ((int)$check->fetchColumn() > 0) {
                        $errors[] = "This conservation status already exists.";
                    }
                }

                /* SAVE */
                if (!$errors) {

                    if ($action === 'add') {

                        $stmt = $conn->prepare("
                            INSERT INTO conservation_status
                                (status_name, description)
                            VALUES
                                (:name, :description)
                        ");

                        $stmt->execute([
                            ':name' => $formName,
                            ':description' => $formDescription
                        ]);

                        $_SESSION['flash'] = "Conservation status successfully added.";

                    } else {

                        $check = $conn->prepare("
                            SELECT conservation_id
                            FROM conservation_status
                            WHERE conservation_id = :id
                        ");

                        $check->execute([':id' => $editingId]);

                        if (!$check->fetchColumn()) {
                            throw new Exception("Conservation status not found.");
                        }

                        $stmt = $conn->prepare("
                            UPDATE conservation_status
                            SET status_name = :name,
                                description = :description
                            WHERE conservation_id = :id
                        ");

                        $stmt->execute([
                            ':name' => $formName,
                            ':description' => $formDescription,
                            ':id' => $editingId
                        ]);

                        $_SESSION['flash'] = "Conservation status successfully updated.";
                    }

                    header("Location: conservation.php");
                    exit;
                }

            /* DELETE */
            } elseif ($action === 'delete') {

                $statusId = (int)($_POST['conservation_id'] ?? 0);

                if ($statusId <= 0) {
                    throw new Exception("Invalid conservation status ID.");
                }

                $check = $conn->prepare("
                    SELECT COUNT(*)
                    FROM snakes
                    WHERE conservation_id = :id
                ");

                $check->execute([':id' => $statusId]);

                $usedCount = (int)$check->fetchColumn();

                if ($usedCount > 0) {

                    $errors[] = "This status cannot be deleted because it is assigned to {$usedCount} snake record(s).";

                } else {

                    $stmt = $conn->prepare("
                        DELETE FROM conservation_status
                        WHERE conservation_id = :id
                    ");

                    $stmt->execute([':id' => $statusId]);

                    if ($stmt->rowCount() > 0) {
                        $_SESSION['flash'] = "Conservation status successfully deleted.";
                    } else {
                        $_SESSION['flash'] = "No conservation status was deleted.";
                    }

                    header("Location: conservation.php");
                    exit;
                }

            } else {
                $errors[] = "Invalid form action.";
            }

        } catch (Throwable $error) {
            error_log("PinoyDex conservation error: " . $error->getMessage());
            $errors[] = "Something went wrong while processing your request. Please try again.";
        }
    }
}

/* =========================================
   LOAD EDIT DATA
========================================= */

$editingStatus = null;

if ($editingId > 0 && $_SERVER['REQUEST_METHOD'] === 'POST') {

    $editingStatus = [
        'conservation_id' => $editingId,
        'status_name' => $formName,
        'description' => $formDescription
    ];

} elseif (isset($_GET['edit'])) {

    $editId = (int)$_GET['edit'];

    if ($editId > 0) {

        $stmt = $conn->prepare("
            SELECT conservation_id, status_name, description
            FROM conservation_status
            WHERE conservation_id = :id
        ");

        $stmt->execute([':id' => $editId]);
        $editingStatus = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($editingStatus) {
            $editingId = (int)$editingStatus['conservation_id'];
            $formName = $editingStatus['status_name'];
            $formDescription = $editingStatus['description'] ?? '';
        } else {
            $errors[] = "Conservation status not found.";
        }
    }
}

/* =========================================
   LOAD CONSERVATION STATUSES
========================================= */

$statuses = [];
$totalStatuses = 0;
$totalAssigned = 0;
$unassignedStatuses = 0;
$loadError = false;

try {

    $sql = "
        SELECT
            c.conservation_id,
            c.status_name,
            c.description,
            c.created_at,
            (
                SELECT COUNT(*)
                FROM snakes s
                WHERE s.conservation_id = c.conservation_id
            ) AS snake_count
        FROM conservation_status c
    ";

    $params = [];

    if ($search !== '') {
        $sql .= "
            WHERE c.status_name LIKE :search
               OR c.description LIKE :search
        ";

        $params[':search'] = '%' . $search . '%';
    }

    $sql .= " ORDER BY c.conservation_id DESC";

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $statuses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($statuses as $status) {
        $count = (int)$status['snake_count'];
        $totalAssigned += $count;

        if ($count === 0) {
            $unassignedStatuses++;
        }
    }

    $totalStatuses = count($statuses);

} catch (Throwable $error) {
    error_log("PinoyDex conservation loading error: " . $error->getMessage());
    $loadError = true;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Conservation Management | PinoyDex Admin</title>

<style>
:root {
    --forest: #123b2b;
    --forest-dark: #0b291e;
    --forest-light: #1d563d;
    --emerald: #16865a;
    --mint: #8ed5a8;
    --background: #f4f7f4;
    --white: #ffffff;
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

input[type="text"],
textarea {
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

input[type="text"]:focus,
textarea:focus {
    border-color: var(--emerald);
    box-shadow: 0 0 0 3px rgba(22,134,90,.10);
}

textarea {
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
    transform: translateY(-1px);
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

.status-name {
    color: var(--forest);
    font-weight: 800;
    font-size: 14px;
}

.status-description {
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
    <a href="habitats.php">🌿 Habitats</a>
    <a href="conservation.php" class="active">🛡️ Conservation Status</a>

    <div class="menu-title">Website</div>
    <a href="../index.php">🌐 Visit Website</a>
    <a href="../snakes.php">📖 Snake Directory</a>
    <a href="../conservation.php">🌱 Conservation Page</a>

    <div class="menu-title">Account</div>
    <a href="logout.php">🚪 Logout</a>

</aside>

<main class="main">

    <header class="topbar">
        <h1>Conservation Status Management</h1>
        <p>Manage conservation classifications recorded in the PinoyDex database.</p>
    </header>

    <?php if ($flash): ?>
        <div class="message success"><?= h($flash) ?></div>
    <?php endif; ?>

    <?php foreach ($errors as $error): ?>
        <div class="message error"><?= h($error) ?></div>
    <?php endforeach; ?>

    <section class="stats">

        <div class="stat-card">
            <p>Conservation Statuses</p>
            <h2><?= $totalStatuses ?></h2>
        </div>

        <div class="stat-card">
            <p>Snakes with Assigned Status</p>
            <h2><?= $totalAssigned ?></h2>
        </div>

        <div class="stat-card">
            <p>Statuses Without Snake Records</p>
            <h2><?= $unassignedStatuses ?></h2>
        </div>

    </section>

    <section class="content-grid">

        <!-- ADD / EDIT FORM -->

        <div class="panel">

            <h2>
                <?= $editingStatus ? '✏️ Edit Conservation Status' : '➕ Add New Status' ?>
            </h2>

            <form method="POST" action="conservation.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= h($_SESSION['csrf_token']) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="<?= $editingStatus ? 'update' : 'add' ?>"
                >

                <?php if ($editingStatus): ?>
                    <input
                        type="hidden"
                        name="conservation_id"
                        value="<?= (int)$editingId ?>"
                    >
                <?php endif; ?>

                <label for="status_name">Conservation Status Name *</label>

                <input
                    type="text"
                    id="status_name"
                    name="status_name"
                    maxlength="100"
                    placeholder="Example: Vulnerable (VU)"
                    value="<?= h($formName) ?>"
                    required
                >

                <label for="description">Description</label>

                <textarea
                    id="description"
                    name="description"
                    placeholder="Enter the description of this conservation status..."
                ><?= h($formDescription) ?></textarea>

                <button type="submit" class="save-btn">
                    <?= $editingStatus ? 'Update Conservation Status' : 'Save Conservation Status' ?>
                </button>

                <?php if ($editingStatus): ?>
                    <a href="conservation.php" class="cancel">
                        Cancel Editing
                    </a>
                <?php endif; ?>

            </form>

        </div>

        <!-- STATUS TABLE -->

        <div class="panel">

            <h2>🛡️ Conservation Status List</h2>

            <form method="GET" action="conservation.php" class="search-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search status name or description..."
                    value="<?= h($search) ?>"
                >

                <button type="submit" class="search-btn">
                    Search
                </button>

                <?php if ($search !== ''): ?>
                    <a href="conservation.php" class="clear-btn">
                        Clear
                    </a>
                <?php endif; ?>

            </form>

            <?php if ($loadError): ?>

                <div class="table-error">
                    Unable to load conservation statuses. Check your database connection.
                </div>

            <?php else: ?>

                <div class="table-wrap">

                    <table>

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Conservation Status</th>
                                <th>Snakes</th>
                                <th>Actions</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (empty($statuses)): ?>

                            <tr>
                                <td colspan="4" class="empty">
                                    <?= $search !== ''
                                        ? 'No matching conservation statuses found.'
                                        : 'No conservation statuses have been added yet.' ?>
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($statuses as $status): ?>

                                <tr>

                                    <td>
                                        #<?= (int)$status['conservation_id'] ?>
                                    </td>

                                    <td>
                                        <span class="status-name">
                                            <?= h($status['status_name']) ?>
                                        </span>

                                        <span class="status-description">
                                            <?= h($status['description'] ?: 'No description available.') ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="count-badge">
                                            <?= (int)$status['snake_count'] ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="actions">

                                            <a
                                                class="edit-btn"
                                                href="conservation.php?edit=<?= (int)$status['conservation_id'] ?>"
                                            >
                                                Edit
                                            </a>

                                            <form
                                                method="POST"
                                                action="conservation.php"
                                                onsubmit="return confirm('Are you sure you want to delete this conservation status?');"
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
                                                    name="conservation_id"
                                                    value="<?= (int)$status['conservation_id'] ?>"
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
