<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
Auth::requireLogin();

$db       = Database::getInstance();
$sr       = new SettingsRepository($db);
$dr       = new DealerRepository($db);
$psr      = new PayStructureRepository($db);
$ocr      = new OpCodesRepository($db);
$cr       = new CommodityRepository($db);
$ctr      = new CommodityTierRepository($db);
$dealerId = Auth::dealerId();
$msg      = '';
$msgType  = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_settings') {
        $sr->saveBoardSettings($dealerId, $_POST);
        $msg = 'Settings saved.';

    } elseif ($action === 'regen_token') {
        $dr->regenerateDisplayToken($dealerId);
        $msg = 'Display URL regenerated.';

    } elseif ($action === 'save_commodity_settings') {
        $psr->saveCommoditySettings($dealerId, $_POST);
        $msg = 'Commodity settings saved.';

    } elseif ($action === 'save_commodity_tiers') {
        $minGreens = $_POST['min_green'] ?? [];
        $bonuses   = $_POST['tier_bonus'] ?? [];
        $tiers = [];
        foreach ($minGreens as $i => $mg) {
            $mg  = (int)$mg;
            $bon = (float)($bonuses[$i] ?? 0);
            if ($mg > 0) {
                $tiers[] = ['min_green' => $mg, 'bonus_amount' => $bon];
            }
        }
        $ctr->saveAll($dealerId, $tiers);
        $msg = 'Commodity tiers saved.';

    } elseif ($action === 'save_commodity') {
        if (!empty($_POST['name']) && !empty($_POST['part_prefixes'])) {
            if (!empty($_POST['commodity_id'])) {
                $cr->update((int)$_POST['commodity_id'], $dealerId, $_POST);
                $msg = 'Commodity item updated.';
            } else {
                $cr->create($dealerId, $_POST);
                $msg = 'Commodity item added.';
            }
        }

    } elseif ($action === 'delete_commodity') {
        $cr->delete((int)($_POST['commodity_id'] ?? 0), $dealerId);
        $msg = 'Commodity item removed.';

    } elseif ($action === 'save_opcodes') {
        $alignOpcode = trim($_POST['align_opcode'] ?? '4WA');
        $tireCodes   = [];
        foreach (array_filter(array_map('trim', explode(',', $_POST['tire_opcodes_raw'] ?? ''))) as $entry) {
            if (preg_match('/^([A-Za-z0-9]+)\s*[=:]\s*(\d+)$/', $entry, $m)) {
                $tireCodes[strtoupper($m[1])] = (int)$m[2];
            }
        }
        if (empty($tireCodes)) {
            $tireCodes = $ocr->defaults()['tire_opcodes'];
        }
        $ocr->save($dealerId, $alignOpcode, $tireCodes);
        $msg = 'Op codes saved.';

    } elseif ($action === 'save_pay_structure') {
        $psr->save($dealerId, $_POST);
        $msg = 'Pay structure saved.';
    }

    // Reload after any save
    $pay            = $psr->get($dealerId);
    $opCodes        = $ocr->get($dealerId);
    $commodityItems = $cr->getAll($dealerId);
    $commodityTiers = $ctr->getAll($dealerId);
}

$settings    = $sr->getBoardSettings($dealerId);
$pay         = $psr->get($dealerId);
$opCodes       = $ocr->get($dealerId);
$commodityItems = $cr->getAll($dealerId);
$commodityTiers = $ctr->getAll($dealerId);
$token       = $dr->getDisplayToken($dealerId);
$displayUrl  = Config::APP_URL . '/display.php?token=' . $token;
$selected    = $settings['holidays'] ?? [];

$holidayOptions = [
    'new_years'      => "New Year's Day (Jan 1)",
    'mlk_day'        => 'MLK Day (3rd Mon, Jan)',
    'presidents_day' => "Presidents' Day (3rd Mon, Feb)",
    'memorial_day'   => 'Memorial Day (Last Mon, May)',
    'juneteenth'     => 'Juneteenth (Jun 19)',
    'fourth_july'    => 'Independence Day (Jul 4)',
    'labor_day'      => 'Labor Day (1st Mon, Sep)',
    'columbus_day'   => 'Columbus Day (2nd Mon, Oct)',
    'veterans_day'   => 'Veterans Day (Nov 11)',
    'thanksgiving'   => 'Thanksgiving (4th Thu, Nov)',
    'christmas'      => 'Christmas (Dec 25)',
];

$tireOpcodesRaw = implode(', ', array_map(
    fn($code, $qty) => "{$code}={$qty}",
    array_keys($opCodes['tire_opcodes']),
    array_values($opCodes['tire_opcodes'])
));
$pageTitle = 'Settings';
require __DIR__ . '/src/layout_header.php';
?>

<?php if ($msg): ?>
    <div class="alert alert-<?= $msgType ?>"><?= htmlspecialchars($msg) ?></div>
<?php endif; ?>

<!-- ── Display URL ────────────────────────────────────────────────────────── -->
<div class="card">
    <h2>TV Display URL</h2>
    <p style="color:#888;font-size:13px;margin-bottom:14px">
        Use this URL on any TV or browser to show the live board. No login required.
    </p>
    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
        <input class="gr-input" type="text" id="displayUrl"
            value="<?= htmlspecialchars($displayUrl) ?>"
            readonly style="margin:0;flex:1;min-width:300px">
        <button class="btn btn-secondary" onclick="copyUrl()">Copy</button>
        <form method="post" action="settings.php" style="margin:0">
            <input type="hidden" name="action" value="regen_token">
            <button class="btn btn-danger" type="submit"
                onclick="return confirm('This will break the existing TV URL. Continue?')">
                Regenerate
            </button>
        </form>
    </div>
</div>

<!-- ── Performance Minimums ───────────────────────────────────────────────── -->
<form method="post" action="settings.php">
    <input type="hidden" name="action" value="save_settings">

    <div class="card">
        <h2>Performance Minimums</h2>
        <div class="gr-grid">
            <div><label>CXI Minimum</label>
                <input class="gr-input" type="number" step="0.1" name="CXIMIN" value="<?= $settings['cxiMin'] ?>"></div>
            <div><label>RO Track Minimum</label>
                <input class="gr-input" type="number" name="RO_TRACK" value="<?= $settings['roTrackMin'] ?>"></div>
            <div><label>ELR Minimum</label>
                <input class="gr-input" type="number" name="ELR" value="<?= $settings['elrMin'] ?>"></div>
            <div><label>Alignment Minimum</label>
                <input class="gr-input" type="number" name="ALIGN" value="<?= $settings['alignMin'] ?>"></div>
            <div><label>HRS/RO Minimum</label>
                <input class="gr-input" type="number" step="0.1" name="HRSRO" value="<?= $settings['hrsRoMin'] ?>"></div>
            <div><label>ZAK Minimum (%)</label>
                <input class="gr-input" type="number" name="ZAK_MIN" value="<?= $settings['zakMin'] ?>"></div>
            <div><label>Tire Minimum</label>
                <input class="gr-input" type="number" name="TIRES" value="<?= $settings['tiresMin'] ?>"></div>
        </div>
    </div>

    <div class="card">
        <h2>Observed Holidays</h2>
        <p style="color:#888;font-size:13px;margin-bottom:14px">
            Selected holidays will not count as working days.
        </p>
        <div class="gr-grid">
        <?php foreach ($holidayOptions as $value => $label): ?>
            <label class="checkbox-label">
                <input type="checkbox" name="holidays[]" value="<?= $value ?>"
                    <?= in_array($value, $selected) ? 'checked' : '' ?>>
                <?= htmlspecialchars($label) ?>
            </label>
        <?php endforeach; ?>
        </div>
    </div>

    <div class="card" style="text-align:right">
        <button class="btn btn-primary" type="submit" style="padding:12px 36px;font-size:16px">
            Save Settings
        </button>
    </div>
</form>

</form>

<!-- ── Commodity Tracking ──────────────────────────────────────────────────── -->
<form method="post" action="settings.php">
    <input type="hidden" name="action" value="save_commodity_settings">
    <div class="card">
        <h2>Commodity Tracking</h2>
        <p style="color:#888;font-size:13px;margin-bottom:18px">
            When enabled, a commodity parts file can be uploaded during board generation
            and each tracked item will appear as a column on the board.
        </p>

        <label class="checkbox-label" style="margin-bottom:16px">
            <input type="checkbox" name="commodities_enabled" value="1"
                <?= !empty($pay['commodities_enabled']) ? 'checked' : '' ?>>
            Track Commodities
        </label>

        <div id="comm-options" style="<?= !empty($pay['commodities_enabled']) ? '' : 'display:none' ?>">
            <h3 style="color:#aaa;font-size:14px;margin:16px 0 10px;border-bottom:1px solid #333;padding-bottom:8px">Commission Pay Mode</h3>
            <div style="display:flex;flex-direction:column;gap:10px;margin-bottom:8px">
                <label style="display:flex;align-items:center;gap:8px;color:#ccc;font-size:13px;cursor:pointer">
                    <input type="radio" name="commodities_pay_mode" value="individual"
                        <?= ($pay['commodities_pay_mode'] ?? 'individual') === 'individual' ? 'checked' : '' ?>
                        onchange="toggleCommPayMode(this.value)">
                    Individual — each green category adds its own bonus amount
                </label>
                <label style="display:flex;align-items:center;gap:8px;color:#ccc;font-size:13px;cursor:pointer">
                    <input type="radio" name="commodities_pay_mode" value="tiered"
                        <?= ($pay['commodities_pay_mode'] ?? 'individual') === 'tiered' ? 'checked' : '' ?>
                        onchange="toggleCommPayMode(this.value)">
                    Tiered — bonus based on how many categories are green (e.g. 4 green = +1%, 5 = +1.5%)
                </label>
            </div>
        </div>
    </div>
    <div class="card" style="text-align:right">
        <button class="btn btn-primary" type="submit">Save Commodity Settings</button>
    </div>
</form>

<!-- ── Commodity Items ─────────────────────────────────────────────────────── -->
<?php if (!empty($pay['commodities_enabled'])): ?>
<div class="card">
    <h2>Commodity Items</h2>
    <p style="color:#888;font-size:13px;margin-bottom:16px">
        Define each part category to track. Use comma-separated part prefixes.
        The bonus amount is the commission % added if this item is green.
    </p>

    <?php if (!empty($commodityItems)): ?>
    <table style="font-size:13px;margin-bottom:20px">
        <thead>
            <tr>
                <th>Name</th><th>Prefixes</th><th>Mode</th>
                <th>Target / Min%</th><th id="comm-bonus-col-hdr">Bonus %</th><th></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($commodityItems as $ci): ?>
            <tr>
                <td><?= htmlspecialchars($ci['name']) ?></td>
                <td><code style="color:#aaa"><?= htmlspecialchars($ci['part_prefixes']) ?></code></td>
                <td><?= $ci['bonus_mode'] === 'percent' ? 'Percent' : 'Count' ?></td>
                <td>
                    <?= $ci['bonus_mode'] === 'percent'
                        ? $ci['min_percent'] . '%'
                        : $ci['monthly_target'] . ' units' ?>
                </td>
                <td class="comm-bonus-col">+<?= $ci['bonus_amount'] ?>%</td>

                <td style="display:flex;gap:6px">
                    <button class="btn btn-secondary"
                        onclick="editCommodity(<?= htmlspecialchars(json_encode($ci)) ?>)"
                        type="button" style="font-size:11px;padding:4px 10px">Edit</button>
                    <form method="post" action="settings.php" style="margin:0"
                        onsubmit="return confirm('Remove <?= htmlspecialchars($ci['name']) ?>?')">
                        <input type="hidden" name="action" value="delete_commodity">
                        <input type="hidden" name="commodity_id" value="<?= $ci['id'] ?>">
                        <button class="btn" type="submit"
                            style="font-size:11px;padding:4px 10px;background:#333;color:#f66">Remove</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <!-- Add / Edit form -->
    <form method="post" action="settings.php" id="comm-form">
        <input type="hidden" name="action" value="save_commodity">
        <input type="hidden" name="commodity_id" id="comm_id" value="">
        <h3 id="comm-form-title" style="color:#aaa;font-size:14px;margin-bottom:12px">Add New Item</h3>
        <div class="gr-grid-2">
            <div>
                <label>Name</label>
                <input class="gr-input" type="text" name="name" id="comm_name" placeholder="e.g. Cabin Air Filter" required>
            </div>
            <div>
                <label>Part Prefixes (comma-separated)</label>
                <input class="gr-input" type="text" name="part_prefixes" id="comm_prefixes"
                    placeholder="e.g. 87139,87139Z">
            </div>
            <div>
                <label>Bonus Mode</label>
                <select class="gr-input" name="bonus_mode" id="comm_mode" onchange="toggleMode(this.value)">
                    <option value="count">Count — target number of units</option>
                    <option value="percent">Percent — % of CP ROs</option>
                </select>
            </div>
            <div id="comm_count_wrap">
                <label>Monthly Target (units)</label>
                <input class="gr-input" type="number" name="monthly_target" id="comm_target" value="0" min="0">
            </div>
            <div id="comm_pct_wrap" style="display:none">
                <label>Minimum % of CP ROs</label>
                <input class="gr-input" type="number" step="0.1" name="min_percent" id="comm_minpct" value="0" min="0">
            </div>
            <div id="comm_bonus_wrap">
                <label>Per-Category Bonus (+%)</label>
                <input class="gr-input" type="number" step="0.25" name="bonus_amount" id="comm_bonus" value="0">
            </div>
        </div>
        <div style="margin-top:14px;display:flex;gap:10px">
            <button class="btn btn-primary" type="submit">Save Item</button>
            <button class="btn btn-secondary" type="button" onclick="resetCommForm()">Cancel / New</button>
        </div>
    </form>
</div>
<?php endif; ?>

<script>
document.querySelector('[name="commodities_enabled"]').addEventListener('change', function() {
    document.getElementById('comm-options').style.display = this.checked ? '' : 'none';
    // Hide tiers if commodities disabled
    if (!this.checked) {
        var tf = document.getElementById('tiers-form');
        if (tf) tf.style.display = 'none';
    } else {
        // Show tiers only if tiered mode is selected
        var mode = document.querySelector('[name="commodities_pay_mode"]:checked');
        if (mode && mode.value === 'tiered') {
            var tf = document.getElementById('tiers-form');
            if (tf) tf.style.display = '';
        }
    }
});
function toggleMode(val) {
    document.getElementById('comm_count_wrap').style.display = val === 'count' ? '' : 'none';
    document.getElementById('comm_pct_wrap').style.display   = val === 'percent' ? '' : 'none';
}
function editCommodity(ci) {
    document.getElementById('comm_id').value       = ci.id;
    document.getElementById('comm_name').value     = ci.name;
    document.getElementById('comm_prefixes').value = ci.part_prefixes;
    document.getElementById('comm_mode').value     = ci.bonus_mode;
    document.getElementById('comm_target').value   = ci.monthly_target;
    document.getElementById('comm_minpct').value   = ci.min_percent;
    document.getElementById('comm_bonus').value    = ci.bonus_amount;
    document.getElementById('comm-form-title').textContent = 'Edit: ' + ci.name;
    toggleMode(ci.bonus_mode);
    document.getElementById('comm-form').scrollIntoView({behavior:'smooth'});
}

function toggleCommPayMode(val) {
    var tiersForm = document.getElementById('tiers-form');
    if (tiersForm) tiersForm.style.display = val === 'tiered' ? '' : 'none';

    // Show/hide per-item bonus field and table column
    var bonusWrap = document.getElementById('comm_bonus_wrap');
    if (bonusWrap) bonusWrap.style.display = val === 'tiered' ? 'none' : '';

    var bonusHdr = document.getElementById('comm-bonus-col-hdr');
    if (bonusHdr) bonusHdr.style.display = val === 'tiered' ? 'none' : '';

    document.querySelectorAll('.comm-bonus-col').forEach(function(el) {
        el.style.display = val === 'tiered' ? 'none' : '';
    });
}

// Run on page load to reflect saved state
(function() {
    var mode = document.querySelector('[name="commodities_pay_mode"]:checked');
    if (mode) toggleCommPayMode(mode.value);
})();
function addTier() {
    var tbody = document.getElementById('tiers-body');
    var row = document.createElement('tr');
    row.className = 'tier-row';
    row.innerHTML = '<td style="padding:4px 12px 4px 0"><input class="gr-input" type="number" name="min_green[]" value="" min="1" style="width:80px"></td>' +
        '<td style="padding:4px 12px 4px 0"><input class="gr-input" type="number" name="tier_bonus[]" step="0.25" value="0" min="0" style="width:80px"></td>' +
        '<td><button type="button" onclick="removeTier(this)" style="background:#333;color:#f66;border:none;padding:4px 10px;border-radius:4px;cursor:pointer">✕</button></td>';
    tbody.appendChild(row);
}
function removeTier(btn) {
    btn.closest('tr').remove();
}

function resetCommForm() {
    document.getElementById('comm_id').value       = '';
    document.getElementById('comm_name').value     = '';
    document.getElementById('comm_prefixes').value = '';
    document.getElementById('comm_target').value   = '0';
    document.getElementById('comm_minpct').value   = '0';
    document.getElementById('comm_bonus').value    = '0';
    document.getElementById('comm_mode').value     = 'count';
    document.getElementById('comm-form-title').textContent = 'Add New Item';
    toggleMode('count');
}
</script>


<!-- ── Commodity Tiers ────────────────────────────────────────────────────── -->
<form method="post" action="settings.php" id="tiers-form"
      style="<?= (!empty($pay['commodities_enabled']) && ($pay['commodities_pay_mode'] ?? 'individual') === 'tiered') ? '' : 'display:none' ?>">
    <input type="hidden" name="action" value="save_commodity_tiers">
    <div class="card">
        <h2>Commodity Tiers</h2>
        <p style="color:#888;font-size:13px;margin-bottom:16px">
            Define how many green categories trigger each bonus level.
            The highest qualifying tier wins — only one tier pays per advisor.
        </p>
        <table style="font-size:13px;margin-bottom:16px">
            <thead>
                <tr>
                    <th style="text-align:left;padding:6px 12px 6px 0;color:#888">Min. Green Categories</th>
                    <th style="text-align:left;padding:6px 12px 6px 0;color:#888">Bonus %</th>
                    <th></th>
                </tr>
            </thead>
            <tbody id="tiers-body">
            <?php foreach ($commodityTiers as $t): ?>
            <tr class="tier-row">
                <td style="padding:4px 12px 4px 0">
                    <input class="gr-input" type="number" name="min_green[]"
                        value="<?= (int)$t['min_green'] ?>" min="1" style="width:80px">
                </td>
                <td style="padding:4px 12px 4px 0">
                    <input class="gr-input" type="number" name="tier_bonus[]" step="0.25"
                        value="<?= (float)$t['bonus_amount'] ?>" min="0" style="width:80px">
                </td>
                <td>
                    <button type="button" onclick="removeTier(this)"
                        style="background:#333;color:#f66;border:none;padding:4px 10px;border-radius:4px;cursor:pointer">✕</button>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <div style="display:flex;gap:10px">
            <button type="button" onclick="addTier()" class="btn btn-secondary">+ Add Tier</button>
            <button type="submit" class="btn btn-primary">Save Tiers</button>
        </div>
    </div>
</form>

<!-- ── Op Codes ──────────────────────────────────────────────────────────── -->
<form method="post" action="settings.php">
    <input type="hidden" name="action" value="save_opcodes">
    <div class="card">
        <h2>Op Codes</h2>
        <p style="color:#888;font-size:13px;margin-bottom:18px">
            Define which op-codes in the ALIGNTIRES report count as alignments and tires.
        </p>
        <div class="gr-grid-2">
            <div>
                <label>Alignment Op Code</label>
                <input class="gr-input" type="text" name="align_opcode"
                    value="<?= htmlspecialchars($opCodes['align_opcode']) ?>"
                    placeholder="e.g. 4WA" style="text-transform:uppercase">
                <p style="color:#666;font-size:12px;margin-top:4px">One op-code that counts as a single alignment.</p>
            </div>
            <div>
                <label>Tire Op Codes</label>
                <input class="gr-input" type="text" name="tire_opcodes_raw"
                    value="<?= htmlspecialchars($tireOpcodesRaw) ?>"
                    placeholder="MB1=1, MB2=2, MB3=3, MB4=4">
                <p style="color:#666;font-size:12px;margin-top:4px">
                    Comma-separated list of <code style="color:#aaa">CODE=quantity</code> pairs.<br>
                    e.g. <code style="color:#aaa">MB1=1, MB2=2, MB3=3, MB4=4</code>
                </p>
            </div>
        </div>
        <button class="btn btn-primary" type="submit" style="margin-top:8px">Save Op Codes</button>
    </div>
</form>

<!-- ── Pay Structure ──────────────────────────────────────────────────────── -->
<form method="post" action="settings.php">
    <input type="hidden" name="action" value="save_pay_structure">

    <div class="card">
        <h2>Pay Structure</h2>
        <p style="color:#888;font-size:13px;margin-bottom:18px">
            Configure how commission is calculated for advisors at this dealership.
            Toggle bonuses on/off and set each amount. Base rate is the starting multiplier % applied to CP sales.
        </p>

        <h3 style="color:#aaa;font-size:14px;margin-bottom:12px;border-bottom:1px solid #333;padding-bottom:8px">Base Rates</h3>
        <div class="gr-grid">
            <div>
                <label>Base Multiplier (%)</label>
                <input class="gr-input" type="number" step="0.25" name="base_rate" value="<?= $pay['base_rate'] ?? 4.00 ?>">
            </div>
            <div>
                <label>Warranty Commission (%)</label>
                <input class="gr-input" type="number" step="0.25" name="warranty_rate" value="<?= $pay['warranty_rate'] ?? 3.00 ?>">
            </div>
        </div>

        <h3 style="color:#aaa;font-size:14px;margin:20px 0 12px;border-bottom:1px solid #333;padding-bottom:8px">Thresholds</h3>
        <div class="gr-grid-2">
            <div>
                <label>ELR Threshold ($) — required for HRS/ELR bonus</label>
                <input class="gr-input" type="number" step="1" name="elr_threshold" value="<?= $pay['elr_threshold'] ?? 110 ?>">
            </div>
            <div>
                <label>CP Labor Threshold ($) — required for Labor bonus</label>
                <input class="gr-input" type="number" step="500" name="labor_threshold" value="<?= $pay['labor_threshold'] ?? 30000 ?>">
            </div>
        </div>

        <h3 style="color:#aaa;font-size:14px;margin:20px 0 12px;border-bottom:1px solid #333;padding-bottom:8px">Performance Bonuses</h3>

        <table style="font-size:13px">
            <thead>
                <tr>
                    <th style="width:30px">On</th>
                    <th>Bonus</th>
                    <th style="width:140px">Amount (+%)</th>
                    <th style="width:140px">Penalty (−%)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><input type="checkbox" name="mpi_enabled" value="1" <?= !empty($pay['mpi_enabled']) ? 'checked' : '' ?>></td>
                    <td>MPI (Multi-Point Inspection)</td>
                    <td><input class="gr-input" type="number" step="0.25" name="mpi_amount" value="<?= $pay['mpi_amount'] ?? 1.0 ?>" style="margin:0"></td>
                    <td style="color:#666">—</td>
                </tr>
                <tr>
                    <td><input type="checkbox" name="cxi_enabled" value="1" <?= !empty($pay['cxi_enabled']) ? 'checked' : '' ?>></td>
                    <td>CXI Score (bonus if green, penalty if red)</td>
                    <td><input class="gr-input" type="number" step="0.25" name="cxi_bonus" value="<?= $pay['cxi_bonus'] ?? 0.5 ?>" style="margin:0"></td>
                    <td><input class="gr-input" type="number" step="0.25" name="cxi_penalty" value="<?= $pay['cxi_penalty'] ?? 0.5 ?>" style="margin:0"></td>
                </tr>
                <tr>
                    <td><input type="checkbox" name="zak_enabled" value="1" <?= !empty($pay['zak_enabled']) ? 'checked' : '' ?>></td>
                    <td>ZAK Menu Penetration</td>
                    <td><input class="gr-input" type="number" step="0.25" name="zak_amount" value="<?= $pay['zak_amount'] ?? 1.0 ?>" style="margin:0"></td>
                    <td style="color:#666">—</td>
                </tr>
                <tr>
                    <td><input type="checkbox" name="tires_enabled" value="1" <?= !empty($pay['tires_enabled']) ? 'checked' : '' ?>></td>
                    <td>Tires</td>
                    <td><input class="gr-input" type="number" step="0.25" name="tires_amount" value="<?= $pay['tires_amount'] ?? 0.5 ?>" style="margin:0"></td>
                    <td style="color:#666">—</td>
                </tr>
                <tr>
                    <td><input type="checkbox" name="align_enabled" value="1" <?= !empty($pay['align_enabled']) ? 'checked' : '' ?>></td>
                    <td>Alignments</td>
                    <td><input class="gr-input" type="number" step="0.25" name="align_amount" value="<?= $pay['align_amount'] ?? 1.0 ?>" style="margin:0"></td>
                    <td style="color:#666">—</td>
                </tr>
                <tr>
                    <td><input type="checkbox" name="hrselr_enabled" value="1" <?= !empty($pay['hrselr_enabled']) ? 'checked' : '' ?>></td>
                    <td>HRS/RO + ELR above threshold</td>
                    <td><input class="gr-input" type="number" step="0.25" name="hrselr_amount" value="<?= $pay['hrselr_amount'] ?? 1.0 ?>" style="margin:0"></td>
                    <td style="color:#666">—</td>
                </tr>
                <tr>
                    <td><input type="checkbox" name="labor_enabled" value="1" <?= !empty($pay['labor_enabled']) ? 'checked' : '' ?>></td>
                    <td>CP Labor $ above threshold</td>
                    <td><input class="gr-input" type="number" step="0.25" name="labor_amount" value="<?= $pay['labor_amount'] ?? 1.0 ?>" style="margin:0"></td>
                    <td style="color:#666">—</td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="card" style="text-align:right">
        <button class="btn btn-primary" type="submit" style="padding:12px 36px;font-size:16px">
            Save Pay Structure
        </button>
    </div>
</form>

<script>
function copyUrl() {
    const el = document.getElementById('displayUrl');
    el.select();
    document.execCommand('copy');
    alert('Display URL copied to clipboard!');
}
</script>

<?php require __DIR__ . '/src/layout_footer.php'; ?>
