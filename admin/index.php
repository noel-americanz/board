<?php
declare(strict_types=1);
require __DIR__ . '/../bootstrap.php';
Auth::requireAdmin();

$db  = Database::getInstance();
$dr  = new DealerRepository($db);
$ur  = new UserRepository($db);
$msg = '';

$action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    switch ($action) {
        case 'toggle_dealer':
            $id     = (int)($_POST['dealer_id'] ?? 0);
            $active = (int)($_POST['active']    ?? 0);
            if ($id) {
                $active ? $dr->activate($id) : $dr->deactivate($id);
                $msg = $active ? 'Dealer activated.' : 'Dealer deactivated.';
            }
            break;
    }
}

$dealers = $dr->getAll();
$pageTitle = 'Admin — Dealers';
require __DIR__ . '/../src/layout_header.php';
?>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px">
    <h1 style="color:#fff;font-size:22px">Dealer Management</h1>
    <a href="dealers.php?action=new" class="btn btn-primary">+ Add Dealer</a>
</div>

<?php if ($msg): ?>
    <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
<?php endif; ?>

<div class="card">
    <h2>All Dealers (<?= count($dealers) ?>)</h2>
    <?php if (empty($dealers)): ?>
        <p style="color:#888">No dealers yet. Add your first dealer to get started.</p>
    <?php else: ?>
    <table>
        <thead>
            <tr>
                <th>Dealer Name</th>
                <th>Slug</th>
                <th>Managers</th>
                <th>Advisors</th>
                <th>Status</th>
                <th>Created</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($dealers as $d): ?>
            <tr>
                <td><strong><?= htmlspecialchars($d['name']) ?></strong></td>
                <td style="color:#888;font-size:12px"><?= htmlspecialchars($d['slug']) ?></td>
                <td><?= (int)$d['manager_count'] ?></td>
                <td><?= (int)$d['advisor_count'] ?></td>
                <td>
                    <?php if ($d['active']): ?>
                        <span class="badge badge-green">Active</span>
                    <?php else: ?>
                        <span class="badge badge-red">Inactive</span>
                    <?php endif; ?>
                </td>
                <td style="color:#888;font-size:12px">
                    <?= date('M j, Y', strtotime($d['created_at'])) ?>
                </td>
                <td>
                    <a href="dealers.php?id=<?= $d['id'] ?>" class="btn btn-secondary btn-sm">Edit</a>
                    <a href="users.php?dealer_id=<?= $d['id'] ?>" class="btn btn-secondary btn-sm">Users</a>
                    <form method="post" style="display:inline">
                        <input type="hidden" name="action" value="toggle_dealer">
                        <input type="hidden" name="dealer_id" value="<?= $d['id'] ?>">
                        <input type="hidden" name="active" value="<?= $d['active'] ? '0' : '1' ?>">
                        <button class="btn btn-sm <?= $d['active'] ? 'btn-danger' : 'btn-primary' ?>" type="submit">
                            <?= $d['active'] ? 'Deactivate' : 'Activate' ?>
                        </button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../src/layout_footer.php'; ?>
