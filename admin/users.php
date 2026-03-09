<?php
declare(strict_types=1);
require __DIR__ . '/../bootstrap.php';
Auth::requireAdmin();

$db  = Database::getInstance();
$ur  = new UserRepository($db);
$msg = '';
$msgType = 'success';

$userId = (int)($_GET['id'] ?? 0);
$user   = $userId ? $ur->getById($userId) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);

    switch ($action) {
        case 'update_user':
            $name  = trim($_POST['name']  ?? '');
            $email = trim($_POST['email'] ?? '');
            if ($name && $email) {
                if ($ur->emailExists($email, $id)) {
                    $msg = 'That email is already in use.';
                    $msgType = 'error';
                } else {
                    $ur->update($id, $name, $email);
                    $msg = 'User updated.';
                    $user = $ur->getById($id);
                }
            }
            break;

        case 'reset_password':
            $password = trim($_POST['password'] ?? '');
            $confirm  = trim($_POST['confirm']  ?? '');
            if (strlen($password) < 6) {
                $msg = 'Password must be at least 6 characters.';
                $msgType = 'error';
            } elseif ($password !== $confirm) {
                $msg = 'Passwords do not match.';
                $msgType = 'error';
            } else {
                $ur->updatePassword($id, $password);
                $msg = 'Password updated.';
            }
            break;

        case 'toggle_user':
            $active = (int)($_POST['active'] ?? 0);
            $ur->setActive($id, $active);
            $msg = $active ? 'User activated.' : 'User deactivated.';
            $user = $ur->getById($id);
            break;
    }
}

// List mode (all users or filtered by dealer)
$dealerFilter = (int)($_GET['dealer_id'] ?? 0);
$users = $dealerFilter
    ? $ur->getByDealer($dealerFilter)
    : $ur->getAll();

$pageTitle = $user ? 'Admin — Edit User' : 'Admin — Users';
require __DIR__ . '/../src/layout_header.php';
?>

<div style="margin-bottom:20px">
    <a href="index.php" style="color:#888;text-decoration:none;font-size:13px">← Back to Dealers</a>
</div>

<?php if ($msg): ?>
    <div class="alert alert-<?= $msgType ?>"><?= htmlspecialchars($msg) ?></div>
<?php endif; ?>

<?php if ($user): ?>
<!-- ── Edit User ──────────────────────────────────────────────────────────── -->
<div class="card">
    <h2>Edit User — <?= htmlspecialchars($user['name']) ?></h2>
    <form method="post" action="users.php?id=<?= $userId ?>">
        <input type="hidden" name="action" value="update_user">
        <input type="hidden" name="id" value="<?= $userId ?>">
        <div class="gr-grid-2">
            <div>
                <label>Full Name</label>
                <input class="gr-input" type="text" name="name" value="<?= htmlspecialchars($user['name']) ?>" required>
            </div>
            <div>
                <label>Email</label>
                <input class="gr-input" type="email" name="email" value="<?= htmlspecialchars($user['email']) ?>" required>
            </div>
        </div>
        <button class="btn btn-primary" type="submit">Save</button>
        <form method="post" action="users.php?id=<?= $userId ?>" style="display:inline;margin-left:10px">
            <input type="hidden" name="action" value="toggle_user">
            <input type="hidden" name="id" value="<?= $userId ?>">
            <input type="hidden" name="active" value="<?= $user['active'] ? '0' : '1' ?>">
            <button class="btn <?= $user['active'] ? 'btn-danger' : 'btn-primary' ?>" type="submit">
                <?= $user['active'] ? 'Deactivate' : 'Activate' ?>
            </button>
        </form>
    </form>
</div>

<div class="card">
    <h2>Reset Password</h2>
    <form method="post" action="users.php?id=<?= $userId ?>">
        <input type="hidden" name="action" value="reset_password">
        <input type="hidden" name="id" value="<?= $userId ?>">
        <div class="gr-grid-2">
            <div>
                <label>New Password</label>
                <input class="gr-input" type="password" name="password" required>
            </div>
            <div>
                <label>Confirm Password</label>
                <input class="gr-input" type="password" name="confirm" required>
            </div>
        </div>
        <button class="btn btn-primary" type="submit">Update Password</button>
    </form>
</div>

<?php else: ?>
<!-- ── User List ──────────────────────────────────────────────────────────── -->
<div class="card">
    <h2>All Users</h2>
    <table>
        <thead>
            <tr><th>Name</th><th>Email</th><th>Dealer</th><th>Role</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td><?= htmlspecialchars($u['name']) ?></td>
                <td><?= htmlspecialchars($u['email']) ?></td>
                <td><?= htmlspecialchars($u['dealer_name'] ?? '—') ?></td>
                <td><span class="badge badge-blue"><?= htmlspecialchars($u['role']) ?></span></td>
                <td>
                    <?php if ($u['active']): ?>
                        <span class="badge badge-green">Active</span>
                    <?php else: ?>
                        <span class="badge badge-red">Inactive</span>
                    <?php endif; ?>
                </td>
                <td>
                    <a href="users.php?id=<?= $u['id'] ?>" class="btn btn-secondary btn-sm">Edit</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../src/layout_footer.php'; ?>
