<?php
declare(strict_types=1);
require __DIR__ . '/../bootstrap.php';
Auth::requireAdmin();

$db  = Database::getInstance();
$dr  = new DealerRepository($db);
$ur  = new UserRepository($db);
$msg = '';
$msgType = 'success';

$dealerId = (int)($_GET['id'] ?? 0);
$isNew    = ($dealerId === 0 || ($_GET['action'] ?? '') === 'new');
$dealer   = $dealerId ? $dr->getById($dealerId) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_dealer') {
        $name   = trim($_POST['name']   ?? '');
        $slug   = trim($_POST['slug']   ?? '');
        $active = (int)($_POST['active'] ?? 1);

        if ($name === '') {
            $msg = 'Dealer name is required.';
            $msgType = 'error';
        } elseif ($isNew) {
            $newId = $dr->create($name, $slug);
            header('Location: dealers.php?id=' . $newId . '&saved=1');
            exit;
        } else {
            $dr->update($dealerId, $name, $slug, $active);
            $msg = 'Dealer updated.';
            $dealer = $dr->getById($dealerId);
        }
    }

    if ($action === 'add_manager') {
        $name     = trim($_POST['mgr_name']     ?? '');
        $email    = trim($_POST['mgr_email']    ?? '');
        $password = trim($_POST['mgr_password'] ?? '');

        if ($name && $email && $password) {
            if ($ur->emailExists($email)) {
                $msg = 'A user with that email already exists.';
                $msgType = 'error';
            } else {
                $ur->create($dealerId, 'manager', $name, $email, $password);
                $msg = "Service Manager {$name} created.";
            }
        } else {
            $msg = 'Name, email, and password are required.';
            $msgType = 'error';
        }
    }
}

if (isset($_GET['saved'])) {
    $msg = 'Dealer created successfully.';
    $dealer = $dr->getById($dealerId);
}

$managers    = $dealerId ? $ur->getByDealer($dealerId) : [];
$displayToken = $dealerId ? $dr->getDisplayToken($dealerId) : '';
$displayUrl   = $displayToken ? Config::APP_URL . '/display.php?token=' . $displayToken : '';

$pageTitle = $isNew ? 'Admin — New Dealer' : 'Admin — Edit Dealer';
require __DIR__ . '/../src/layout_header.php';
?>

<div style="margin-bottom:20px">
    <a href="index.php" style="color:#888;text-decoration:none;font-size:13px">← Back to Dealers</a>
</div>

<?php if ($msg): ?>
    <div class="alert alert-<?= $msgType ?>"><?= htmlspecialchars($msg) ?></div>
<?php endif; ?>

<!-- ── Dealer Info ────────────────────────────────────────────────────────── -->
<div class="card">
    <h2><?= $isNew ? 'New Dealer' : 'Edit Dealer' ?></h2>
    <form method="post" action="dealers.php<?= $dealerId ? '?id=' . $dealerId : '' ?>">
        <input type="hidden" name="action" value="save_dealer">
        <div class="gr-grid-2">
            <div>
                <label>Dealer Name *</label>
                <input class="gr-input" type="text" name="name"
                    value="<?= htmlspecialchars($dealer['name'] ?? '') ?>" required>
            </div>
            <div>
                <label>URL Slug</label>
                <input class="gr-input" type="text" name="slug"
                    value="<?= htmlspecialchars($dealer['slug'] ?? '') ?>"
                    placeholder="auto-generated from name">
            </div>
        </div>
        <?php if (!$isNew): ?>
        <div style="margin-top:8px">
            <label class="checkbox-label">
                <input type="checkbox" name="active" value="1"
                    <?= ($dealer['active'] ?? 1) ? 'checked' : '' ?>>
                Active
            </label>
        </div>
        <?php endif; ?>
        <button class="btn btn-primary" type="submit" style="margin-top:10px">
            <?= $isNew ? 'Create Dealer' : 'Save Changes' ?>
        </button>
    </form>
</div>

<?php if (!$isNew && $dealerId): ?>

<!-- ── Display URL ────────────────────────────────────────────────────────── -->
<?php if ($displayUrl): ?>
<div class="card">
    <h2>TV Display URL</h2>
    <input class="gr-input" type="text" value="<?= htmlspecialchars($displayUrl) ?>" readonly>
</div>
<?php endif; ?>

<!-- ── Service Managers ───────────────────────────────────────────────────── -->
<div class="card">
    <h2>Service Managers</h2>

    <form method="post" action="dealers.php?id=<?= $dealerId ?>" style="margin-bottom:24px">
        <input type="hidden" name="action" value="add_manager">
        <h3 style="color:#aaa;font-size:14px;margin-bottom:12px">Add Service Manager</h3>
        <div class="gr-grid-3">
            <div>
                <label>Full Name *</label>
                <input class="gr-input" type="text" name="mgr_name" placeholder="e.g. Scott Michael" required>
            </div>
            <div>
                <label>Email *</label>
                <input class="gr-input" type="email" name="mgr_email" placeholder="scott@dealer.com" required>
            </div>
            <div>
                <label>Password *</label>
                <input class="gr-input" type="text" name="mgr_password" placeholder="Temp password" required>
            </div>
        </div>
        <button class="btn btn-primary" type="submit">Add Service Manager</button>
    </form>

    <?php if (!empty($managers)): ?>
    <table>
        <thead>
            <tr><th>Name</th><th>Email</th><th>Status</th><th>Last Login</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($managers as $mgr): ?>
            <tr>
                <td><?= htmlspecialchars($mgr['name']) ?></td>
                <td><?= htmlspecialchars($mgr['email']) ?></td>
                <td>
                    <?php if ($mgr['active']): ?>
                        <span class="badge badge-green">Active</span>
                    <?php else: ?>
                        <span class="badge badge-red">Inactive</span>
                    <?php endif; ?>
                </td>
                <td style="color:#888;font-size:12px">
                    <?= $mgr['last_login'] ? date('M j, Y g:i a', strtotime($mgr['last_login'])) : 'Never' ?>
                </td>
                <td>
                    <a href="users.php?id=<?= $mgr['id'] ?>" class="btn btn-secondary btn-sm">Edit</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
        <p style="color:#888">No service managers yet.</p>
    <?php endif; ?>
</div>

<?php endif; ?>

<?php require __DIR__ . '/../src/layout_footer.php'; ?>
