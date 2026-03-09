<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

Auth::start();

// Already logged in → redirect
if (Auth::isLoggedIn()) {
    $dest = Auth::isAdmin() ? '/admin/' : '/board.php';
    header('Location: ' . Config::APP_URL . $dest);
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } elseif (!Auth::attempt($email, $password)) {
        $error = 'Invalid email or password.';
    } else {
        $dest = Auth::isAdmin() ? '/admin/' : '/board.php';
        header('Location: ' . Config::APP_URL . $dest);
        exit;
    }
}

$errParam = $_GET['err'] ?? '';
if ($errParam === 'session') $error = 'Your session has expired. Please log in again.';
if ($errParam === 'unauthorized') $error = 'You do not have permission to access that page.';
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — <?= Config::APP_NAME ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background: #111 url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" width="60" height="60"><rect width="60" height="60" fill="%23111"/><path d="M0 0L60 60M-30 0L60 90M0-30L90 60" stroke="%23161616" stroke-width="8"/></svg>') repeat;
            background-size: 120px 120px;
            font-family: Roboto, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .login-box {
            background: #1a1a1a;
            border: 1px solid #333;
            border-left: 5px solid #d50000;
            border-radius: 8px;
            padding: 40px;
            width: 400px;
            box-shadow: 0 0 40px rgba(0,0,0,0.8);
        }
        .logo { text-align: center; margin-bottom: 28px; }
        .logo h1 { color: #fff; font-size: 28px; letter-spacing: 2px; }
        .logo span { color: #d50000; }
        .logo p { color: #888; font-size: 13px; margin-top: 4px; }
        label { display: block; color: #aaa; font-size: 13px; margin-bottom: 6px; margin-top: 18px; }
        input[type=email], input[type=password] {
            width: 100%; padding: 11px 14px;
            background: #111; border: 1px solid #444;
            border-radius: 6px; color: #eee; font-size: 15px;
        }
        input:focus { border-color: #d50000; outline: none; box-shadow: 0 0 8px rgba(213,0,0,0.3); }
        .btn {
            width: 100%; margin-top: 26px; padding: 13px;
            background: #d50000; border: none; border-radius: 6px;
            color: #fff; font-size: 16px; font-weight: 700;
            cursor: pointer; letter-spacing: 1px; transition: .2s;
        }
        .btn:hover { background: #ff1a1a; box-shadow: 0 0 16px rgba(255,0,0,0.4); }
        .error {
            background: rgba(213,0,0,0.15); border: 1px solid #d50000;
            color: #ff6b6b; padding: 10px 14px; border-radius: 6px;
            font-size: 13px; margin-top: 18px;
        }
    </style>
</head>
<body>
<div class="login-box">
    <div class="logo">
        <h1>FIXED OPS <span>TRACKER</span></h1>
        <p>Service Performance Dashboard</p>
    </div>

    <?php if ($error): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" action="login.php">
        <label>Email Address</label>
        <input type="email" name="email" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" autofocus required>

        <label>Password</label>
        <input type="password" name="password" required>

        <button class="btn" type="submit">SIGN IN</button>
    </form>
</div>
</body>
</html>
