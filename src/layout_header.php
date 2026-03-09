<?php
// Included at top of every manager-facing page
// Sets page title via $pageTitle variable before including
$pageTitle = $pageTitle ?? Config::APP_NAME;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?> — <?= Config::APP_NAME ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background: #111 url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" width="60" height="60"><rect width="60" height="60" fill="%23111"/><path d="M0 0L60 60M-30 0L60 90M0-30L90 60" stroke="%23161616" stroke-width="8"/></svg>') repeat;
            background-size: 120px 120px;
            font-family: Roboto, sans-serif; color: #f0f0f0; min-height: 100vh;
        }
        nav {
            background: #1a1a1a; border-bottom: 3px solid #d50000;
            padding: 0 30px; display: flex; align-items: center;
            justify-content: space-between; height: 56px;
            position: sticky; top: 0; z-index: 100;
            box-shadow: 0 2px 12px rgba(0,0,0,0.6);
        }
        .nav-brand { color: #fff; font-size: 18px; font-weight: 700; letter-spacing: 2px; }
        .nav-brand span { color: #d50000; }
        .nav-links { display: flex; gap: 6px; align-items: center; }
        .nav-links a {
            color: #aaa; text-decoration: none; padding: 7px 14px;
            border-radius: 5px; font-size: 13px; transition: .2s;
        }
        .nav-links a:hover, .nav-links a.active { background: #d50000; color: #fff; }
        .nav-user { color: #888; font-size: 13px; }
        .page { max-width: 1200px; margin: 0 auto; padding: 30px 20px; }
        .card {
            background: #1a1a1a; border: 1px solid #333;
            border-left: 4px solid #d50000; border-radius: 8px;
            padding: 24px; margin-bottom: 24px;
            box-shadow: 0 0 18px rgba(0,0,0,0.5);
        }
        .card h2 { font-size: 18px; color: #fff; margin-bottom: 18px;
            border-bottom: 1px solid #333; padding-bottom: 10px; }
        .gr-input, textarea, select {
            width: 100%; background: #111; border: 1px solid #444;
            border-radius: 6px; padding: 10px 12px; color: #eee;
            font-size: 14px; margin-top: 5px; margin-bottom: 14px;
        }
        .gr-input:focus, textarea:focus, select:focus {
            border-color: #d50000; outline: none;
            box-shadow: 0 0 8px rgba(213,0,0,0.3);
        }
        label { display: block; color: #aaa; font-size: 13px; margin-top: 10px; }
        .btn { padding: 9px 20px; border: none; border-radius: 6px;
            cursor: pointer; font-size: 14px; font-weight: 600; transition: .2s; }
        .btn-primary { background: #d50000; color: #fff; }
        .btn-primary:hover { background: #ff1a1a; }
        .btn-secondary { background: #333; color: #eee; }
        .btn-secondary:hover { background: #444; }
        .btn-danger { background: #7a0000; color: #fff; }
        .btn-danger:hover { background: #a00000; }
        .btn-sm { padding: 5px 12px; font-size: 12px; }
        .gr-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; }
        .gr-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .gr-grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { background: #222; color: #aaa; padding: 10px 12px;
            text-align: left; border-bottom: 2px solid #333; font-size: 12px; text-transform: uppercase; }
        td { padding: 10px 12px; border-bottom: 1px solid #2a2a2a; color: #ddd; }
        tr:hover td { background: #222; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 20px; font-size: 11px; font-weight: 600; }
        .badge-green { background: rgba(0,200,100,0.15); color: #00c864; }
        .badge-red { background: rgba(213,0,0,0.15); color: #ff6b6b; }
        .badge-blue { background: rgba(0,100,255,0.15); color: #6ba3ff; }
        .alert { padding: 12px 16px; border-radius: 6px; margin-bottom: 20px; font-size: 14px; }
        .alert-success { background: rgba(0,200,100,0.1); border: 1px solid #00c864; color: #00c864; }
        .alert-error { background: rgba(213,0,0,0.1); border: 1px solid #d50000; color: #ff6b6b; }
        .checkbox-label { display: flex; align-items: center; gap: 8px;
            margin-bottom: 10px; font-size: 14px; color: #ccc; cursor: pointer; }
        .checkbox-label input { transform: scale(1.2); accent-color: #d50000; }
    </style>
</head>
<body>
<nav>
    <div class="nav-brand">FIXED OPS <span>TRACKER</span></div>
    <div class="nav-links">
        <?php if (!Auth::isAdmin()): ?>
            <a href="/board.php" <?= (basename($_SERVER['PHP_SELF']) === 'board.php') ? 'class="active"' : '' ?>>Board</a>
            <a href="/advisors.php" <?= (basename($_SERVER['PHP_SELF']) === 'advisors.php') ? 'class="active"' : '' ?>>Advisors</a>
            <a href="/settings.php" <?= (basename($_SERVER['PHP_SELF']) === 'settings.php') ? 'class="active"' : '' ?>>Settings</a>
        <?php else: ?>
            <a href="/admin/" <?= (strpos($_SERVER['PHP_SELF'], '/admin/') !== false) ? 'class="active"' : '' ?>>Dealers</a>
            <a href="/admin/users.php" <?= (basename($_SERVER['PHP_SELF']) === 'users.php') ? 'class="active"' : '' ?>>Users</a>
        <?php endif; ?>
        <a href="/logout.php">Sign Out</a>
    </div>
    <div class="nav-user"><?= htmlspecialchars(Auth::userName()) ?></div>
</nav>
<div class="page">
