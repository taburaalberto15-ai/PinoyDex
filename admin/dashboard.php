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

$basePath = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');

$adminId = (int) $_SESSION['admin_id'];
$adminName = $_SESSION['admin_username']
    ?? $_SESSION['username']
    ?? 'Administrator';

$stats = [
    'total' => 0,
    'venomous' => 0,
    'non_venomous' => 0,
    'categories' => 0,
    'habitats' => 0,
    'conservation' => 0,
    'images' => 0
];

$recentSnakes = [];
$activities = [];
$categoryLabels = [];
$categoryValues = [];

try {
    // Record dashboard visit
    $activity = $conn->prepare("
        INSERT INTO admin_activity_logs
        (admin_id, activity_type, description)
        VALUES (?, ?, ?)
    ");
    $activity->execute([
        $adminId,
        'Dashboard',
        'Visited the admin dashboard'
    ]);

    // Main statistics
    $stmt = $conn->query("
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(venomous = 'Yes'), 0) AS venomous,
            COALESCE(SUM(venomous = 'No'), 0) AS non_venomous
        FROM snakes
    ");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($result) {
        $stats['total'] = (int)$result['total'];
        $stats['venomous'] = (int)$result['venomous'];
        $stats['non_venomous'] = (int)$result['non_venomous'];
    }

    $stats['categories'] = (int)$conn
        ->query("SELECT COUNT(*) FROM snake_categories")
        ->fetchColumn();

    $stats['habitats'] = (int)$conn
        ->query("SELECT COUNT(*) FROM habitats")
        ->fetchColumn();

    $stats['conservation'] = (int)$conn
        ->query("SELECT COUNT(*) FROM conservation_status")
        ->fetchColumn();

    $stats['images'] = (int)$conn
        ->query("SELECT COUNT(DISTINCT snake_id) FROM snake_images")
        ->fetchColumn();

    // Recently added snakes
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
    $recentSnakes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Category chart data
    $stmt = $conn->query("
        SELECT
            c.category_name,
            COUNT(s.snake_id) AS total
        FROM snake_categories c
        LEFT JOIN snakes s ON c.category_id = s.category_id
        GROUP BY c.category_id, c.category_name
        ORDER BY total DESC
        LIMIT 6
    ");

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $categoryLabels[] = $row['category_name'];
        $categoryValues[] = (int)$row['total'];
    }

    // Recent activity
    $stmt = $conn->query("
        SELECT
            l.activity_type,
            l.description,
            l.created_at,
            a.username
        FROM admin_activity_logs l
        LEFT JOIN admins a ON l.admin_id = a.admin_id
        ORDER BY l.activity_id DESC
        LIMIT 8
    ");
    $activities = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Dashboard error: " . $e->getMessage());
}

$totalSnakes = $stats['total'];
$venomousPercent = $totalSnakes > 0
    ? round(($stats['venomous'] / $totalSnakes) * 100)
    : 0;

$nonVenomousPercent = $totalSnakes > 0
    ? round(($stats['non_venomous'] / $totalSnakes) * 100)
    : 0;

$imagePercent = $totalSnakes > 0
    ? round(($stats['images'] / $totalSnakes) * 100)
    : 0;

$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | PinoyDex Admin</title>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        :root {
            --green-dark: #123326;
            --green-deep: #0d281d;
            --green: #246b4a;
            --green-soft: #e7f3eb;
            --mint: #8ed5a8;
            --gold: #d4a84f;
            --cream: #f4f6f2;
            --white: #ffffff;
            --text: #26352d;
            --muted: #7a8880;
            --border: #e6ebe6;
            --red: #c85b55;
            --red-soft: #fcebea;
            --blue-soft: #e9f0f8;
            --gold-soft: #fbf2df;
            --shadow: 0 1px 2px rgba(18,51,38,.04), 0 10px 30px rgba(18,51,38,.06);
            --shadow-hover: 0 2px 4px rgba(18,51,38,.05), 0 18px 40px rgba(18,51,38,.11);
            --ease: cubic-bezier(.2,.8,.2,1);
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        html { scroll-behavior: smooth; }

        body {
            font-family: "Segoe UI", Arial, sans-serif;
            background: var(--cream);
            color: var(--text);
        }

        a { text-decoration: none; color: inherit; }

        :focus-visible {
            outline: 3px solid rgba(36,107,74,.4);
            outline-offset: 2px;
        }

        .layout { display: flex; min-height: 100vh; }

        /* ================= SIDEBAR ================= */
        .sidebar {
            width: 260px;
            background:
                radial-gradient(circle at 0% 0%, rgba(46,139,87,.28), transparent 45%),
                var(--green-dark);
            color: white;
            padding: 28px 16px;
            display: flex;
            flex-direction: column;
            flex-shrink: 0;
            position: sticky;
            top: 0;
            height: 100vh;
            overflow-y: auto;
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
            padding: 0 10px 28px;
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

        .brand h2 { font-size: 21px; letter-spacing: .3px; }

        .brand small {
            display: block;
            color: #a9c3b3;
            font-size: 10px;
            letter-spacing: 1.2px;
            margin-top: 3px;
        }

        .nav-label {
            color: #86a593;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1.5px;
            padding: 26px 12px 10px;
        }

        .nav-link {
            position: relative;
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 14px;
            border-radius: 10px;
            margin-bottom: 4px;
            color: #cfddd4;
            font-size: 14px;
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

        .nav-icon { width: 22px; text-align: center; font-size: 17px; }

        .sidebar-bottom {
            margin-top: auto;
            padding-top: 22px;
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

        /* online dot */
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

        .admin-mini strong { font-size: 13px; display: block; }
        .admin-mini small { color: #a9c3b3; font-size: 11px; }

        /* ================= MAIN ================= */
        .main {
            flex: 1;
            min-width: 0;
            padding: 0 36px 30px;
        }

        .topbar {
            position: sticky;
            top: 0;
            z-index: 20;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            padding: 22px 0 18px;
            margin-bottom: 8px;
            background: linear-gradient(var(--cream) 78%, rgba(244,246,242,0));
        }

        .topbar h1 { font-size: 26px; color: var(--green-dark); }

        .topbar p { color: var(--muted); font-size: 13px; margin-top: 5px; }

        .clock {
            display: flex;
            align-items: center;
            gap: 10px;
            background: white;
            padding: 10px 16px;
            border: 1px solid var(--border);
            border-radius: 12px;
            box-shadow: var(--shadow);
            font-size: 12px;
            color: var(--muted);
            white-space: nowrap;
        }

        .clock strong {
            display: block;
            color: var(--green-dark);
            font-size: 15px;
            font-variant-numeric: tabular-nums;
        }

        .live-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: var(--green);
            font-weight: 700;
            font-size: 11px;
        }

        .live-badge i {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #2fb36a;
            animation: ping 2s infinite;
        }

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

        /* Welcome banner with drifting shine */
        .welcome {
            position: relative;
            overflow: hidden;
            background: linear-gradient(115deg, #143a2a, #2a7050);
            color: white;
            padding: 28px 32px;
            border-radius: 18px;
            margin-bottom: 8px;
            box-shadow: var(--shadow);
        }

        .welcome::before {
            content: "";
            position: absolute;
            top: 0;
            left: -40%;
            width: 40%;
            height: 100%;
            background: linear-gradient(100deg, transparent, rgba(255,255,255,.10), transparent);
            transform: skewX(-18deg);
            animation: shine 7s ease-in-out infinite;
        }

        @keyframes shine {
            0%, 55%  { left: -45%; }
            100%     { left: 130%; }
        }

        .welcome::after {
            content: "🐍";
            position: absolute;
            right: 45px;
            top: 6px;
            font-size: 105px;
            opacity: .12;
            animation: float 6s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% { transform: rotate(-15deg) translateY(0); }
            50%      { transform: rotate(-9deg) translateY(10px); }
        }

        .welcome h2 { font-size: 23px; margin-bottom: 8px; position: relative; }
        .welcome p  { color: #d0e2d6; font-size: 13px; position: relative; }

        .section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 30px 0 15px;
        }

        .section-heading h2 { color: var(--green-dark); font-size: 17px; }
        .section-heading span { font-size: 12px; color: var(--muted); }

        .section-heading a span { color: var(--green); font-weight: 600; transition: letter-spacing .25s; }
        .section-heading a:hover span { letter-spacing: .4px; }

        /* ================= STATS ================= */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }

        .stat-card {
            position: relative;
            overflow: hidden;
            background: white;
            border: 1px solid var(--border);
            border-radius: 15px;
            padding: 20px;
            box-shadow: var(--shadow);
            transition: transform .35s var(--ease), box-shadow .35s var(--ease);
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-hover);
        }

        /* colored accent that grows on hover */
        .stat-card::after {
            content: "";
            position: absolute;
            left: 0;
            bottom: 0;
            height: 3px;
            width: 0;
            background: var(--accent, var(--green));
            transition: width .5s var(--ease);
        }

        .stat-card:hover::after { width: 100%; }

        .stat-card.red  { --accent: var(--red); }
        .stat-card.gold { --accent: var(--gold); }
        .stat-card.blue { --accent: #4a7fb5; }

        .stat-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 16px;
        }

        .stat-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: grid;
            place-items: center;
            font-size: 21px;
            transition: transform .4s var(--ease);
        }

        .stat-card:hover .stat-icon { transform: scale(1.12) rotate(-6deg); }

        .icon-green { background: var(--green-soft); }
        .icon-red   { background: var(--red-soft); }
        .icon-gold  { background: var(--gold-soft); }
        .icon-blue  { background: var(--blue-soft); }

        .pill {
            font-size: 10px;
            font-weight: 700;
            padding: 4px 8px;
            border-radius: 20px;
            background: var(--green-soft);
            color: var(--green);
        }

        .pill.red  { background: var(--red-soft); color: #b74640; }
        .pill.gold { background: var(--gold-soft); color: #9a7522; }
        .pill.blue { background: var(--blue-soft); color: #3d6a99; }

        .stat-label { color: var(--muted); font-size: 12px; }

        .stat-card h3 {
            color: var(--green-dark);
            font-size: 30px;
            margin-top: 5px;
            font-variant-numeric: tabular-nums;
        }

        .stat-card .subtext { font-size: 11px; color: var(--muted); margin-top: 7px; }

        .bar {
            height: 5px;
            border-radius: 5px;
            background: #eef2ee;
            margin-top: 12px;
            overflow: hidden;
        }

        .bar > div {
            height: 100%;
            width: 0;
            border-radius: 5px;
            background: var(--accent, var(--green));
            transition: width 1.3s .4s var(--ease);
        }

        /* ================= PANELS ================= */
        .content-grid {
            display: grid;
            grid-template-columns: 1fr 1.2fr;
            gap: 18px;
        }

        .panel {
            background: white;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 22px;
            box-shadow: var(--shadow);
            min-width: 0;
        }

        .panel h3 { color: var(--green-dark); font-size: 15px; margin-bottom: 5px; }

        .panel .panel-subtitle { font-size: 11px; color: var(--muted); margin-bottom: 20px; }

        .chart-wrap { position: relative; height: 255px; }

        .donut-center {
            position: absolute;
            top: 42%;
            left: 50%;
            transform: translate(-50%, -50%);
            text-align: center;
            pointer-events: none;
        }

        .donut-center strong {
            display: block;
            font-size: 28px;
            color: var(--green-dark);
            font-variant-numeric: tabular-nums;
        }

        .donut-center span { font-size: 11px; color: var(--muted); }

        .profile-panel {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 18px;
            background: #f8faf7;
            border: 1px solid var(--border);
            border-radius: 12px;
        }

        .profile-avatar {
            width: 58px;
            height: 58px;
            border-radius: 16px;
            background: linear-gradient(135deg, var(--green-dark), var(--green));
            color: white;
            display: grid;
            place-items: center;
            font-size: 24px;
            font-weight: 700;
        }

        .profile-info h4 { font-size: 15px; color: var(--green-dark); margin-bottom: 5px; }
        .profile-info p  { color: var(--muted); font-size: 12px; margin-top: 3px; }

        .profile-tag {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: var(--green-soft);
            color: var(--green);
            border-radius: 20px;
            padding: 4px 10px;
            font-size: 10px;
            font-weight: 700;
            margin-top: 8px;
        }

        .profile-tag i {
            width: 7px; height: 7px; border-radius: 50%;
            background: #2fb36a; animation: ping 2s infinite;
        }

        /* ================= TABLE ================= */
        .table-wrap { overflow-x: auto; }

        table { width: 100%; border-collapse: collapse; min-width: 600px; }

        th {
            color: var(--muted);
            font-size: 10px;
            letter-spacing: .7px;
            text-transform: uppercase;
            text-align: left;
            padding: 12px 10px;
            border-bottom: 1px solid var(--border);
        }

        td {
            padding: 13px 10px;
            border-bottom: 1px solid #f0f2ef;
            font-size: 12px;
            vertical-align: middle;
        }

        tbody tr { transition: background .2s; }
        tbody tr:hover { background: #f8fbf8; }
        tr:last-child td { border-bottom: none; }

        .snake-name { font-weight: 700; color: var(--green-dark); }

        .scientific { font-style: italic; color: var(--muted); font-size: 11px; margin-top: 3px; }

        .snake-thumb {
            width: 44px;
            height: 44px;
            object-fit: cover;
            border-radius: 10px;
            background: #edf1eb;
            transition: transform .3s var(--ease);
        }

        tbody tr:hover .snake-thumb { transform: scale(1.12); }

        .status {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
        }

        .status-yes { background: var(--red-soft); color: #b74640; }
        .status-no  { background: var(--green-soft); color: #28744d; }

        /* ================= ACTIVITY ================= */
        .activity-list { display: flex; flex-direction: column; }

        .activity-item {
            position: relative;
            display: flex;
            gap: 14px;
            padding: 13px 0;
        }

        /* timeline connector */
        .activity-item:not(:last-child)::before {
            content: "";
            position: absolute;
            left: 17px;
            top: 50px;
            bottom: -2px;
            width: 2px;
            background: #e9efe9;
        }

        .activity-icon {
            position: relative;
            z-index: 1;
            width: 36px;
            height: 36px;
            border-radius: 11px;
            background: var(--green-soft);
            display: grid;
            place-items: center;
            flex-shrink: 0;
        }

        .activity-item:first-child .activity-icon {
            animation: ping 2.4s infinite;
        }

        .activity-info { min-width: 0; }

        .activity-info strong { display: block; font-size: 12px; color: var(--green-dark); margin-bottom: 4px; }

        .activity-info p { font-size: 11px; color: var(--muted); overflow-wrap: anywhere; }

        .activity-info small { display: block; color: #a1aaa3; font-size: 10px; margin-top: 5px; }

        /* ================= QUICK ACTIONS ================= */
        .quick-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 14px;
        }

        .quick-link {
            display: block;
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 18px;
            background: white;
            box-shadow: var(--shadow);
            transition: transform .3s var(--ease), border-color .3s, box-shadow .3s var(--ease);
        }

        .quick-link:hover {
            border-color: var(--green);
            transform: translateY(-4px);
            box-shadow: var(--shadow-hover);
        }

        .quick-link span {
            display: inline-grid;
            place-items: center;
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: var(--green-soft);
            font-size: 22px;
            transition: transform .35s var(--ease);
        }

        .quick-link:hover span { transform: scale(1.12) rotate(-6deg); }

        .quick-link strong { display: block; font-size: 13px; color: var(--green-dark); margin-top: 12px; }

        .quick-link small { display: block; font-size: 11px; color: var(--muted); margin-top: 4px; }

        .empty-state { text-align: center; padding: 25px 10px; color: var(--muted); font-size: 12px; }

        .footer { text-align: center; color: #a1aaa3; font-size: 11px; padding: 30px 0 8px; }

        /* ================= MOTION ================= */
        /* Page-load sequence: items marked .rise appear in order */
        .rise {
            opacity: 0;
            transform: translateY(18px);
            animation: rise .7s var(--ease) forwards;
            animation-delay: calc(var(--i, 0) * 70ms + 150ms);
        }

        @keyframes rise {
            to { opacity: 1; transform: none; }
        }

        /* Lower sections reveal as you scroll to them */
        .reveal {
            opacity: 0;
            transform: translateY(22px);
            transition: opacity .7s var(--ease), transform .7s var(--ease);
        }

        .reveal.in { opacity: 1; transform: none; }

        /* ================= RESPONSIVE ================= */
        @media (max-width: 1100px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .content-grid { grid-template-columns: 1fr; }
        }

        @media (max-width: 800px) {
            .menu-toggle { display: block; }

            .sidebar {
                position: fixed;
                z-index: 50;
                left: 0;
                top: 0;
                transform: translateX(-105%);
                transition: transform .4s var(--ease);
                animation: none;
            }

            .sidebar.open { transform: none; box-shadow: 0 0 60px rgba(0,0,0,.35); }

            .main { padding: 0 18px 24px; }

            .clock .clock-date { display: none; }

            .topbar-left { display: flex; align-items: center; gap: 12px; }
        }

        @media (max-width: 520px) {
            .stats-grid { gap: 10px; }
            .stat-card { padding: 14px; }
            .stat-card h3 { font-size: 24px; }
            .topbar h1 { font-size: 21px; }
            .clock { display: none; }
            .welcome { padding: 22px; }
            .welcome::after { right: 10px; font-size: 75px; }
            .quick-grid { grid-template-columns: 1fr; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
                animation-delay: 0ms !important;
                transition-duration: .01ms !important;
            }
            .rise, .reveal { opacity: 1; transform: none; }
        }
    </style>
</head>

<body>

<div class="layout">

    <aside class="sidebar" id="sidebar">

        <div class="brand">
            <div class="brand-icon">🐍</div>
            <div class="brand-text">
                <h2>PinoyDex</h2>
                <small>ADMIN CONTROL CENTER</small>
            </div>
        </div>

        <div class="nav-label">MAIN MENU</div>

        <a href="<?= h($basePath) ?>/admin/dashboard.php" class="nav-link active">
            <span class="nav-icon">▦</span>
            <span class="nav-text">Dashboard</span>
        </a>

        <a href="<?= h($basePath) ?>/admin/snakes.php" class="nav-link">
            <span class="nav-icon">🐍</span>
            <span class="nav-text">Manage Snakes</span>
        </a>

        <a href="<?= h($basePath) ?>/admin/categories.php" class="nav-link">
            <span class="nav-icon">▤</span>
            <span class="nav-text">Categories</span>
        </a>

        <a href="<?= h($basePath) ?>/admin/habitats.php" class="nav-link">
            <span class="nav-icon">🌿</span>
            <span class="nav-text">Habitats</span>
        </a>

        <a href="<?= h($basePath) ?>/admin/conservation.php" class="nav-link">
            <span class="nav-icon">🌎</span>
            <span class="nav-text">Conservation</span>
        </a>

        <div class="nav-label">WEBSITE</div>

        <a href="<?= h($basePath) ?>/index.php" class="nav-link">
            <span class="nav-icon">⌂</span>
            <span class="nav-text">Visit Website</span>
        </a>

        <a href="<?= h($basePath) ?>/snakes.php" class="nav-link">
            <span class="nav-icon">☷</span>
            <span class="nav-text">Snake Directory</span>
        </a>

        <div class="sidebar-bottom">
            <a href="<?= h($basePath) ?>/admin/logout.php" class="nav-link">
                <span class="nav-icon">↪</span>
                <span class="nav-text">Logout</span>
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

    <main class="main">

        <header class="topbar">
            <div class="topbar-left">
                <button class="menu-toggle" id="menuToggle" aria-label="Open menu">☰</button>
                <div>
                    <h1>Dashboard Overview</h1>
                    <p>Monitor and manage your Philippine snake database.</p>
                </div>
            </div>

            <div class="clock">
                <div>
                    <strong id="clockTime">--:--:--</strong>
                    <span class="clock-date" id="clockDate"><?= date('F d, Y') ?></span>
                </div>
                <span class="live-badge"><i></i>LIVE</span>
            </div>
        </header>

        <section class="welcome rise" style="--i:0">
            <h2><?= h($greeting) ?>, <?= h($adminName) ?>! 👋</h2>
            <p>Here's what's happening in your PinoyDex system today.</p>
        </section>

        <div class="section-heading rise" style="--i:1">
            <h2>Database Overview</h2>
            <span>Live database statistics</span>
        </div>

        <section class="stats-grid">

            <div class="stat-card rise" style="--i:2">
                <div class="stat-top">
                    <div class="stat-icon icon-green">🐍</div>
                    <span class="pill">All species</span>
                </div>
                <div class="stat-label">Total Snake Records</div>
                <h3 data-count="<?= (int)$stats['total'] ?>">0</h3>
                <div class="subtext">Registered snake species</div>
            </div>

            <div class="stat-card red rise" style="--i:3">
                <div class="stat-top">
                    <div class="stat-icon icon-red">⚠️</div>
                    <span class="pill red"><?= $venomousPercent ?>%</span>
                </div>
                <div class="stat-label">Venomous Snakes</div>
                <h3 data-count="<?= (int)$stats['venomous'] ?>">0</h3>
                <div class="subtext"><?= $venomousPercent ?>% of all records</div>
                <div class="bar"><div data-width="<?= $venomousPercent ?>"></div></div>
            </div>

            <div class="stat-card rise" style="--i:4">
                <div class="stat-top">
                    <div class="stat-icon icon-green">🌿</div>
                    <span class="pill"><?= $nonVenomousPercent ?>%</span>
                </div>
                <div class="stat-label">Non-Venomous Snakes</div>
                <h3 data-count="<?= (int)$stats['non_venomous'] ?>">0</h3>
                <div class="subtext"><?= $nonVenomousPercent ?>% of all records</div>
                <div class="bar"><div data-width="<?= $nonVenomousPercent ?>"></div></div>
            </div>

            <div class="stat-card gold rise" style="--i:5">
                <div class="stat-top">
                    <div class="stat-icon icon-gold">🖼️</div>
                    <span class="pill gold"><?= $imagePercent ?>%</span>
                </div>
                <div class="stat-label">Snakes With Images</div>
                <h3 data-count="<?= (int)$stats['images'] ?>">0</h3>
                <div class="subtext">Records with uploaded images</div>
                <div class="bar"><div data-width="<?= $imagePercent ?>"></div></div>
            </div>

            <div class="stat-card blue rise" style="--i:6">
                <div class="stat-top">
                    <div class="stat-icon icon-blue">📚</div>
                </div>
                <div class="stat-label">Categories</div>
                <h3 data-count="<?= (int)$stats['categories'] ?>">0</h3>
                <div class="subtext">Available snake categories</div>
            </div>

            <div class="stat-card rise" style="--i:7">
                <div class="stat-top">
                    <div class="stat-icon icon-green">🏞️</div>
                </div>
                <div class="stat-label">Habitats</div>
                <h3 data-count="<?= (int)$stats['habitats'] ?>">0</h3>
                <div class="subtext">Recorded habitat types</div>
            </div>

            <div class="stat-card gold rise" style="--i:8">
                <div class="stat-top">
                    <div class="stat-icon icon-gold">🌏</div>
                </div>
                <div class="stat-label">Conservation Statuses</div>
                <h3 data-count="<?= (int)$stats['conservation'] ?>">0</h3>
                <div class="subtext">Available conservation labels</div>
            </div>

            <div class="stat-card blue rise" style="--i:9">
                <div class="stat-top">
                    <div class="stat-icon icon-blue">📊</div>
                    <span class="pill blue">Status</span>
                </div>
                <div class="stat-label">Database Coverage</div>
                <h3><?= $totalSnakes > 0 ? 'Active' : 'Empty' ?></h3>
                <div class="subtext">Snake database status</div>
            </div>

        </section>

        <div class="section-heading reveal">
            <h2>Analytics &amp; Reports</h2>
            <span>Visual database breakdown</span>
        </div>

        <section class="content-grid">

            <div class="panel reveal">
                <h3>Snake Classification</h3>
                <p class="panel-subtitle">Distribution of venomous and non-venomous records</p>

                <div class="chart-wrap">
                    <canvas id="snakeChart"></canvas>
                    <div class="donut-center">
                        <strong data-count="<?= (int)$stats['total'] ?>">0</strong>
                        <span>Total</span>
                    </div>
                </div>
            </div>

            <div class="panel reveal">
                <h3>Category Distribution</h3>
                <p class="panel-subtitle">Number of snakes registered in each category</p>

                <div class="chart-wrap">
                    <canvas id="categoryChart"></canvas>
                </div>
            </div>

        </section>

        <div class="section-heading reveal">
            <h2>Admin Profile</h2>
            <span>Current account information</span>
        </div>

        <section class="panel reveal">
            <h3>Account Details</h3>
            <p class="panel-subtitle">Information from your active administrator session</p>

            <div class="profile-panel">
                <div class="profile-avatar"><?= h(strtoupper(substr($adminName, 0, 1))) ?></div>

                <div class="profile-info">
                    <h4><?= h($adminName) ?></h4>
                    <p>Admin ID: #<?= $adminId ?></p>
                    <p>Account type: Administrator</p>
                    <span class="profile-tag"><i></i>ACTIVE SESSION</span>
                </div>
            </div>
        </section>

        <div class="section-heading reveal">
            <h2>Recently Added Snakes</h2>
            <a href="<?= h($basePath) ?>/admin/snakes.php"><span>Manage records →</span></a>
        </div>

        <section class="panel reveal">
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Image</th>
                            <th>Snake Information</th>
                            <th>Category</th>
                            <th>Habitat</th>
                            <th>Venomous</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php if (!empty($recentSnakes)): ?>
                        <?php foreach ($recentSnakes as $snake): ?>
                            <tr>
                                <td>
                                    <?php if (!empty($snake['image_path'])): ?>
                                        <img
                                            class="snake-thumb"
                                            src="<?= h($basePath . '/' . ltrim($snake['image_path'], '/')) ?>"
                                            alt="Snake image"
                                        >
                                    <?php else: ?>
                                        <div class="snake-thumb" style="display:grid;place-items:center">🐍</div>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <div class="snake-name"><?= h($snake['common_name']) ?></div>
                                    <div class="scientific"><?= h($snake['scientific_name']) ?></div>
                                </td>

                                <td><?= h($snake['category_name'] ?: 'Unassigned') ?></td>
                                <td><?= h($snake['habitat_name'] ?: 'Unassigned') ?></td>

                                <td>
                                    <?php if ($snake['venomous'] === 'Yes'): ?>
                                        <span class="status status-yes">Venomous</span>
                                    <?php else: ?>
                                        <span class="status status-no">Non-Venomous</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="empty-state">No snake records found.</td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="section-heading reveal">
            <h2>Recent Admin Activity</h2>
            <span>Latest recorded actions</span>
        </div>

        <section class="panel reveal">
            <div class="activity-list">

                <?php if (!empty($activities)): ?>
                    <?php foreach ($activities as $item): ?>
                        <div class="activity-item">
                            <div class="activity-icon">⚡</div>

                            <div class="activity-info">
                                <strong><?= h($item['activity_type']) ?></strong>
                                <p><?= h($item['description']) ?></p>
                                <small>
                                    By <?= h($item['username'] ?: 'Unknown admin') ?>
                                    · <?= h(date('M d, Y h:i A', strtotime($item['created_at']))) ?>
                                </small>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state">No activity has been recorded yet.</div>
                <?php endif; ?>

            </div>
        </section>

        <div class="section-heading reveal">
            <h2>Quick Actions</h2>
            <span>Frequently used management pages</span>
        </div>

        <section class="quick-grid reveal">

            <a href="<?= h($basePath) ?>/admin/snakes.php" class="quick-link">
                <span>🐍</span>
                <strong>Manage Snakes</strong>
                <small>Add, edit and delete records</small>
            </a>

            <a href="<?= h($basePath) ?>/admin/categories.php" class="quick-link">
                <span>📚</span>
                <strong>Categories</strong>
                <small>Manage snake classifications</small>
            </a>

            <a href="<?= h($basePath) ?>/admin/conservation.php" class="quick-link">
                <span>🌎</span>
                <strong>Conservation</strong>
                <small>Manage conservation statuses</small>
            </a>

        </section>

        <footer class="footer">
            © <?= date('Y') ?> PinoyDex · Philippine Snake Information System
        </footer>

    </main>
</div>

<script>
const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// ---------- Live clock ----------
(function () {
    const time = document.getElementById('clockTime');
    function tick() {
        time.textContent = new Date().toLocaleTimeString('en-PH', {
            hour: '2-digit', minute: '2-digit', second: '2-digit'
        });
    }
    tick();
    setInterval(tick, 1000);
})();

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

// ---------- Count-up numbers ----------
function countUp(el) {
    const end = parseInt(el.dataset.count, 10) || 0;
    if (reduceMotion || end === 0) { el.textContent = end.toLocaleString(); return; }
    const duration = 1400;
    const start = performance.now();
    function frame(now) {
        const p = Math.min(1, (now - start) / duration);
        const eased = 1 - Math.pow(1 - p, 4);
        el.textContent = Math.round(end * eased).toLocaleString();
        if (p < 1) requestAnimationFrame(frame);
    }
    requestAnimationFrame(frame);
}

window.addEventListener('load', function () {
    document.querySelectorAll('[data-count]').forEach(countUp);
    document.querySelectorAll('[data-width]').forEach(function (bar) {
        bar.style.width = bar.dataset.width + '%';
    });
});

// ---------- Scroll reveal for the lower sections ----------
(function () {
    const items = document.querySelectorAll('.reveal');
    if (!('IntersectionObserver' in window) || reduceMotion) {
        items.forEach(function (el) { el.classList.add('in'); });
        return;
    }
    const io = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting) {
                entry.target.classList.add('in');
                io.unobserve(entry.target);
            }
        });
    }, { threshold: 0.12 });
    items.forEach(function (el) { io.observe(el); });
})();

// ---------- Charts ----------
Chart.defaults.font.family = '"Segoe UI", Arial, sans-serif';
Chart.defaults.color = '#7a8880';

new Chart(document.getElementById('snakeChart'), {
    type: 'doughnut',
    data: {
        labels: ['Venomous', 'Non-Venomous'],
        datasets: [{
            data: [
                <?= (int)$stats['venomous'] ?>,
                <?= (int)$stats['non_venomous'] ?>
            ],
            backgroundColor: ['#c85b55', '#3c9567'],
            borderWidth: 0,
            hoverOffset: 8
        }]
    },
    options: {
        maintainAspectRatio: false,
        responsive: true,
        cutout: '70%',
        animation: reduceMotion ? false : {
            animateRotate: true,
            animateScale: true,
            duration: 1600,
            easing: 'easeOutQuart'
        },
        plugins: {
            legend: {
                position: 'bottom',
                labels: { usePointStyle: true, padding: 20 }
            }
        }
    }
});

const categoryLabels = <?= json_encode(
    $categoryLabels,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
) ?>;

const categoryValues = <?= json_encode($categoryValues) ?>;

new Chart(document.getElementById('categoryChart'), {
    type: 'bar',
    data: {
        labels: categoryLabels,
        datasets: [{
            label: 'Number of Snakes',
            data: categoryValues,
            backgroundColor: '#347b55',
            hoverBackgroundColor: '#246b4a',
            borderRadius: 8,
            maxBarThickness: 36
        }]
    },
    options: {
        maintainAspectRatio: false,
        responsive: true,
        animation: reduceMotion ? false : {
            duration: 1300,
            easing: 'easeOutQuart',
            delay: function (ctx) { return ctx.dataIndex * 120; }
        },
        plugins: { legend: { display: false } },
        scales: {
            y: {
                beginAtZero: true,
                ticks: { precision: 0 },
                grid: { color: '#edf0ec' },
                border: { display: false }
            },
            x: { grid: { display: false } }
        }
    }
});
</script>

</body>
</html>