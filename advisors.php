<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
Auth::requireLogin();

$db         = Database::getInstance();
$ar         = new AdvisorRepository($db);
$dr         = new DealerRepository($db);
$dealerId   = Auth::dealerId();
$msg        = '';
$msgType    = 'success';

// ── Handle POST actions ───────────────────────────────────────────────────────
$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    switch ($action) {

        case 'add_advisor':
            $emp   = trim($_POST['emp_number']  ?? '');
            $first = trim($_POST['first_name']  ?? '');
            $last  = trim($_POST['last_name']   ?? '');
            $email = trim($_POST['email']       ?? '');
            if ($emp && $first && $last) {
                if ($ar->getByEmpNumber($dealerId, $emp)) {
                    $msg = 'An advisor with that employee number already exists.';
                    $msgType = 'error';
                } else {
                    $ar->create($dealerId, $emp, $first, $last, $email);
                    $msg = "Advisor {$first} {$last} added successfully.";
                }
            } else {
                $msg = 'Employee number, first name, and last name are required.';
                $msgType = 'error';
            }
            break;

        case 'edit_advisor':
            $id    = (int)($_POST['id']          ?? 0);
            $emp   = trim($_POST['emp_number']   ?? '');
            $first = trim($_POST['first_name']   ?? '');
            $last  = trim($_POST['last_name']    ?? '');
            $email = trim($_POST['email']        ?? '');
            if ($id && $emp && $first && $last) {
                $ar->update($id, $emp, $first, $last, $email);
                $msg = 'Advisor updated.';
            }
            break;

        case 'toggle_advisor':
            $id     = (int)($_POST['id']     ?? 0);
            $active = (int)($_POST['active'] ?? 0);
            if ($id) {
                $ar->setActive($id, $active);
                $msg = $active ? 'Advisor activated.' : 'Advisor deactivated.';
            }
            break;

        case 'add_gm':
            $name  = trim($_POST['gm_name']  ?? '');
            $email = trim($_POST['gm_email'] ?? '');
            if ($name && $email) {
                $dr->addGeneralManager($dealerId, $name, $email);
                $msg = "General Manager {$name} added.";
            } else {
                $msg = 'Name and email are required.';
                $msgType = 'error';
            }
            break;

        case 'edit_gm':
            $id    = (int)($_POST['id']       ?? 0);
            $name  = trim($_POST['gm_name']   ?? '');
            $email = trim($_POST['gm_email']  ?? '');
            if ($id && $name && $email) {
                $dr->updateGeneralManager($id, $name, $email);
                $msg = 'General Manager updated.';
            }
            break;

        case 'delete_gm':
            $id = (int)($_POST['id'] ?? 0);
            if ($id) {
                $dr->deleteGeneralManager($id);
                $msg = 'General Manager removed.';
            }
            break;
    }
}

$advisors = $ar->getByDealer($dealerId, false); // all, including inactive
$gms      = $dr->getGeneralManagers($dealerId);
$pageTitle = 'Advisors';
require __DIR__ . '/src/layout_header.php';
?>

<?php if ($msg): ?>
    <div class="alert alert-<?= $msgType ?>"><?= htmlspecialchars($msg) ?></div>
<?php endif; ?>

<!-- ── Add Advisor ─────────────────────────────────────────────────────────── -->
<div class="card">
    <h2>Add Advisor</h2>
    <form method="post" action="advisors.php">
        <input type="hidden" name="action" value="add_advisor">
        <div class="gr-grid">
            <div>
                <label>Employee Number *</label>
                <input class="gr-input" type="text" name="emp_number" placeholder="e.g. 50605" required>
            </div>
            <div>
                <label>First Name *</label>
                <input class="gr-input" type="text" name="first_name" placeholder="e.g. Daleon" required>
            </div>
            <div>
                <label>Last Name *</label>
                <input class="gr-input" type="text" name="last_name" placeholder="e.g. LEON" required>
            </div>
            <div>
                <label>Email</label>
                <input class="gr-input" type="email" name="email" placeholder="advisor@dealer.com">
            </div>
        </div>
        <button class="btn btn-primary" type="submit">Add Advisor</button>
    </form>
</div>

<!-- ── Advisor List ────────────────────────────────────────────────────────── -->
<div class="card">
    <h2>Advisor Roster</h2>
    <?php if (empty($advisors)): ?>
        <p style="color:#888">No advisors added yet.</p>
    <?php else: ?>
    <table>
        <thead>
            <tr>
                <th>Emp #</th><th>Name</th><th>Email</th><th>Status</th><th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($advisors as $adv): ?>
            <tr>
                <td><?= htmlspecialchars($adv['emp_number']) ?></td>
                <td><?= htmlspecialchars($adv['first_name'] . ' ' . $adv['last_name']) ?></td>
                <td><?= htmlspecialchars($adv['email'] ?? '') ?></td>
                <td>
                    <?php if ($adv['active']): ?>
                        <span class="badge badge-green">Active</span>
                    <?php else: ?>
                        <span class="badge badge-red">Inactive</span>
                    <?php endif; ?>
                </td>
                <td>
                    <button class="btn btn-secondary btn-sm"
                        onclick="openEditAdvisor(<?= htmlspecialchars(json_encode($adv)) ?>)">
                        Edit
                    </button>
                    <form method="post" action="advisors.php" style="display:inline">
                        <input type="hidden" name="action" value="toggle_advisor">
                        <input type="hidden" name="id" value="<?= $adv['id'] ?>">
                        <input type="hidden" name="active" value="<?= $adv['active'] ? '0' : '1' ?>">
                        <button class="btn btn-sm <?= $adv['active'] ? 'btn-danger' : 'btn-primary' ?>" type="submit">
                            <?= $adv['active'] ? 'Deactivate' : 'Activate' ?>
                        </button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<!-- ── General Managers ───────────────────────────────────────────────────── -->
<div class="card">
    <h2>General Managers</h2>
    <form method="post" action="advisors.php" style="margin-bottom:20px">
        <input type="hidden" name="action" value="add_gm">
        <div class="gr-grid-2">
            <div>
                <label>GM Name *</label>
                <input class="gr-input" type="text" name="gm_name" placeholder="e.g. John Smith" required>
            </div>
            <div>
                <label>GM Email *</label>
                <input class="gr-input" type="email" name="gm_email" placeholder="gm@dealer.com" required>
            </div>
        </div>
        <button class="btn btn-primary" type="submit">Add General Manager</button>
    </form>

    <?php if (!empty($gms)): ?>
    <table>
        <thead>
            <tr><th>Name</th><th>Email</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($gms as $gm): ?>
            <tr>
                <td><?= htmlspecialchars($gm['name']) ?></td>
                <td><?= htmlspecialchars($gm['email']) ?></td>
                <td>
                    <button class="btn btn-secondary btn-sm"
                        onclick="openEditGm(<?= htmlspecialchars(json_encode($gm)) ?>)">
                        Edit
                    </button>
                    <form method="post" action="advisors.php" style="display:inline">
                        <input type="hidden" name="action" value="delete_gm">
                        <input type="hidden" name="id" value="<?= $gm['id'] ?>">
                        <button class="btn btn-danger btn-sm" type="submit"
                            onclick="return confirm('Remove this General Manager?')">
                            Remove
                        </button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<!-- ── Edit Advisor Modal ─────────────────────────────────────────────────── -->
<div id="editAdvisorModal" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.75);z-index:1000;align-items:center;justify-content:center;">
    <div style="background:#1a1a1a;border-left:4px solid #d50000;border-radius:8px;padding:30px;width:500px;max-width:95%;">
        <h3 style="color:#fff;margin-bottom:20px">Edit Advisor</h3>
        <form method="post" action="advisors.php">
            <input type="hidden" name="action" value="edit_advisor">
            <input type="hidden" name="id" id="edit_id">
            <label>Employee Number</label>
            <input class="gr-input" type="text" name="emp_number" id="edit_emp" required>
            <label>First Name</label>
            <input class="gr-input" type="text" name="first_name" id="edit_first" required>
            <label>Last Name</label>
            <input class="gr-input" type="text" name="last_name" id="edit_last" required>
            <label>Email</label>
            <input class="gr-input" type="email" name="email" id="edit_email">

            <div style="display:flex;gap:10px;margin-top:16px">
                <button class="btn btn-primary" type="submit">Save Changes</button>
                <button class="btn btn-secondary" type="button" onclick="closeEditAdvisor()">Cancel</button>
            </div>
        </form>
    </div>
</div>

<!-- ── Edit GM Modal ──────────────────────────────────────────────────────── -->
<div id="editGmModal" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.75);z-index:1000;align-items:center;justify-content:center;">
    <div style="background:#1a1a1a;border-left:4px solid #d50000;border-radius:8px;padding:30px;width:420px;max-width:95%;">
        <h3 style="color:#fff;margin-bottom:20px">Edit General Manager</h3>
        <form method="post" action="advisors.php">
            <input type="hidden" name="action" value="edit_gm">
            <input type="hidden" name="id" id="edit_gm_id">
            <label>Name</label>
            <input class="gr-input" type="text" name="gm_name" id="edit_gm_name" required>
            <label>Email</label>
            <input class="gr-input" type="email" name="gm_email" id="edit_gm_email" required>
            <div style="display:flex;gap:10px;margin-top:16px">
                <button class="btn btn-primary" type="submit">Save</button>
                <button class="btn btn-secondary" type="button" onclick="closeEditGm()">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
function openEditAdvisor(data) {
    document.getElementById('edit_id').value           = data.id;
    document.getElementById('edit_emp').value          = data.emp_number;
    document.getElementById('edit_first').value        = data.first_name;
    document.getElementById('edit_last').value         = data.last_name;
    document.getElementById('edit_email').value        = data.email || '';
    document.getElementById('editAdvisorModal').style.display = 'flex';
}
function closeEditAdvisor() {
    document.getElementById('editAdvisorModal').style.display = 'none';
}
function openEditGm(data) {
    document.getElementById('edit_gm_id').value    = data.id;
    document.getElementById('edit_gm_name').value  = data.name;
    document.getElementById('edit_gm_email').value = data.email;
    document.getElementById('editGmModal').style.display = 'flex';
}
function closeEditGm() {
    document.getElementById('editGmModal').style.display = 'none';
}
</script>

<?php require __DIR__ . '/src/layout_footer.php'; ?>
