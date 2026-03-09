<?php
/**
 * Fixed Ops Tracker — First-Time Setup
 * ─────────────────────────────────
 * Run this ONCE to create your admin account.
 * DELETE THIS FILE immediately after use.
 */
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$msg     = '';
$success = false;

// Block if admin already exists
$db           = Database::getInstance();
$adminExists  = $db->fetchOne("SELECT id FROM `Users` WHERE `role` = 'admin' LIMIT 1");

if ($adminExists) {
    die('<h2 style="font-family:Arial;color:red;padding:40px">
        Setup already complete. Delete setup.php from your server.
    </h2>');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = trim($_POST['name']     ?? '');
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirm  = trim($_POST['confirm']  ?? '');

    if (!$name || !$email || !$password) {
        $msg = 'All fields are required.';
    } elseif ($password !== $confirm) {
        $msg = 'Passwords do not match.';
    } elseif (strlen($password) < 8) {
        $msg = 'Password must be at least 8 characters.';
    } else {
        $db->execute(
            "INSERT INTO `Users` (`dealer_id`, `role`, `name`, `email`, `password_hash`, `active`, `created_at`)
             VALUES (0, 'admin', ?, ?, ?, 1, NOW())",
            [$name, strtolower($email), Auth::hashPassword($password)]
        );
        $success = true;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Fixed Ops Tracker Setup</title>
    <style>
        body { background:#111; font-family:Arial; display:flex; align-items:center; justify-content:center; min-height:100vh; margin:0; }
        .box { background:#1a1a1a; border-left:5px solid #d50000; border-radius:8px; padding:40px; width:420px; color:#eee; }
        h2 { color:#fff; margin-bottom:6px; }
        p { color:#888; font-size:13px; margin-bottom:24px; }
        label { display:block; color:#aaa; font-size:13px; margin:14px 0 4px; }
        input { width:100%; padding:10px; background:#111; border:1px solid #444; border-radius:5px; color:#eee; font-size:14px; box-sizing:border-box; }
        input:focus { border-color:#d50000; outline:none; }
        .btn { width:100%; margin-top:22px; padding:12px; background:#d50000; border:none; border-radius:6px; color:#fff; font-size:16px; font-weight:700; cursor:pointer; }
        .error { background:rgba(213,0,0,.15); border:1px solid #d50000; color:#ff6b6b; padding:10px; border-radius:5px; margin-top:16px; font-size:13px; }
        .success { background:rgba(0,200,100,.1); border:1px solid #00c864; color:#00c864; padding:16px; border-radius:5px; margin-top:16px; }
    </style>
</head>
<body>
<div class="box">
    <h2>Fixed Ops Tracker Setup</h2>
    <p>Create your admin account. Delete this file immediately after.</p>

    <?php if ($success): ?>
        <div class="success">
            <strong>✓ Admin account created!</strong><br><br>
            You can now <a href="login.php" style="color:#00c864">sign in</a>.<br><br>
            <strong style="color:#ff6b6b">⚠ Delete setup.php from your server now.</strong>
        </div>
    <?php else: ?>
        <?php if ($msg): ?><div class="error"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
        <form method="post">
            <label>Your Name</label>
            <input type="text" name="name" value="<?= htmlspecialchars($_POST['name'] ?? 'Noel Hanback') ?>" required>
            <label>Email</label>
            <input type="email" name="email" value="<?= htmlspecialchars($_POST['email'] ?? 'noel.hanback@gmail.com') ?>" required>
            <label>Password (min 8 chars)</label>
            <input type="password" name="password" required>
            <label>Confirm Password</label>
            <input type="password" name="confirm" required>
            <button class="btn" type="submit">Create Admin Account</button>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
