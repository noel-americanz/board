<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
Auth::requireLogin();

$db       = Database::getInstance();
$sr       = new SettingsRepository($db);
$ar       = new AdvisorRepository($db);
$dr       = new DealerRepository($db);
$psr      = new PayStructureRepository($db);
$ocr      = new OpCodesRepository($db);
$cr       = new CommodityRepository($db);
$ctr      = new CommodityTierRepository($db);
$ur       = new UserRepository($db);
$dealerId = Auth::dealerId();

// ── POST: process the board ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['RAP'])) {

    $settings      = $sr->getBoardSettings($dealerId);
    $advisorMap    = $ar->getAsMap($dealerId);
    $excludedNames = $ar->getExcludedNames($dealerId);
    $pay           = $psr->get($dealerId);
    $opCodes       = $ocr->get($dealerId);
    $commodityItems   = !empty($pay['commodities_enabled']) ? $cr->getAll($dealerId) : [];
    $commodityTiers   = !empty($pay['commodities_enabled']) ? $ctr->getAll($dealerId) : [];
    $knownEmpNumbers  = $ar->getKnownEmpNumbers($dealerId);

    // Upload CXI
    $cxiData = ['advisors' => [], 'storeCxiScore' => 0.0];
    if (!empty($_FILES['CXI']['tmp_name'])) {
        $cxiPath = Config::UPLOAD_DIR . $dealerId . '_cxi.csv';
        if (move_uploaded_file($_FILES['CXI']['tmp_name'], $cxiPath)) {
            $cxiData = CxiProcessor::process($cxiPath);
        }
    }

    // Upload MPI
    $mpiData = [];
    if (!empty($_FILES['MPI']['tmp_name'])) {
        $mpiPath = Config::UPLOAD_DIR . $dealerId . '_mpi.csv';
        if (move_uploaded_file($_FILES['MPI']['tmp_name'], $mpiPath)) {
            $raw     = MpiProcessor::process($mpiPath);
            $mpiData = MpiProcessor::colorize($raw);
        }
    }


    // Commodity file — read into POST text for BoardBuilder
    if (!empty($pay['commodities_enabled']) && !empty($_FILES['COMMODITIES']['tmp_name'])) {
        $commPath = Config::UPLOAD_DIR . $dealerId . '_commodities.txt';
        if (move_uploaded_file($_FILES['COMMODITIES']['tmp_name'], $commPath)) {
            $_POST['COMMODITIES'] = file_get_contents($commPath);
        }
    }

    // Build board — pass dealer_id so it uses the right advisor data
    $builder = new BoardBuilder(
        $settings, $_POST, $cxiData, $mpiData,
        $advisorMap, $excludedNames, $pay, $opCodes,
        $commodityItems, $knownEmpNumbers, $commodityTiers, $dealerId
    );
    $builder->build();

    $tableHtml  = $builder->getTableHtml();
    $headerHtml = $builder->getHeaderHtml();
    $emailHtml  = $builder->getEmailHtml();

    // Save to DB
    $sr->saveHtmlCache($dealerId, $tableHtml, $headerHtml, $builder->getStoreFontColor());

    // XML export
    XmlExporter::export($builder->getBoardTotals(), Config::XML_EXPORT . $dealerId . '_board.xml');

    // Email — auto-collect from advisors, managers, GMs
    if (isset($_POST['EMAIL']) && $_POST['EMAIL'] === '1') {
        $bcc = array_merge(
            $ar->getEmails($dealerId),
            $ur->getManagerEmails($dealerId),
            $dr->getGmEmails($dealerId)
        );
        // Extra recipients entered on the form
        if (!empty($_POST['EMAILS'])) {
            $bcc = array_merge($bcc, array_filter(array_map('trim', explode(',', $_POST['EMAILS']))));
        }
        $bcc = array_values(array_unique(array_filter($bcc)));
        try {
            EmailSender::send($emailHtml, $bcc);
        } catch (Exception $e) {
            error_log('Board email failed: ' . $e->getMessage());
        }
    }

    // Paysheet
    if (($_POST['PAYSHEET'] ?? '') === '1') {
        echo '<!DOCTYPE html><html><body style="background:#fff;font-family:Arial;padding:20px">';
        echo '<h3>Commission Pay Sheet</h3>';
        echo '<table cellpadding="12" border="1" style="border-collapse:collapse">';
        echo '<tr><th>Advisor</th><th>Total Sales</th><th>CP Sales</th><th>Warranty Sales</th><th>Old Commission</th><th>New Commission</th></tr>';
        echo $builder->getPayTableHtml();
        echo '</table><br>';
        echo 'Total commission = ' . Helpers::formatMoney($builder->getTotalCommission());
        echo '</body></html>';
        exit;
    }

    // Redirect to live display
    header('Location: display.php?token=' . urlencode($dr->getDisplayToken($dealerId)));
    exit;
}

// ── GET: show the input form ──────────────────────────────────────────────────
$settings        = $sr->getBoardSettings($dealerId);
$dealer          = $dr->getById($dealerId);
$displayToken    = $dr->getDisplayToken($dealerId);
$pay             = $psr->get($dealerId);
$commodityItems  = !empty($pay['commodities_enabled']) ? $cr->getAll($dealerId) : [];
$commodityTiers  = !empty($pay['commodities_enabled']) ? $ctr->getAll($dealerId) : [];

// Show error modal if POST but empty RAP
$showError = ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST['RAP']));

$pageTitle = 'Generate Board';
require __DIR__ . '/src/layout_header.php';
?>

<?php if ($showError): ?>
<div id="errModal" style="position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.75);display:flex;align-items:center;justify-content:center;z-index:999">
    <div style="background:#1a1a1a;border-left:5px solid #d50000;border-radius:8px;padding:40px;width:400px;text-align:center">
        <div style="color:#d50000;font-size:20px;margin-bottom:12px">⚠ Required Field Missing</div>
        <p style="color:#ccc">Please paste the RAP report data before generating the board.</p>
        <button class="btn btn-primary" style="margin-top:20px;width:100%" onclick="document.getElementById('errModal').style.display='none'">Close</button>
    </div>
</div>
<?php endif; ?>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
    <h1 style="color:#fff;font-size:22px">
        <?= htmlspecialchars($dealer['name'] ?? 'Board') ?>
        <span style="color:#888;font-size:14px;font-weight:normal;margin-left:10px">Generate Board</span>
    </h1>
    <?php if ($displayToken): ?>
    <a href="display.php?token=<?= urlencode($displayToken) ?>" target="_blank" class="btn btn-secondary">
        View Live Board →
    </a>
    <?php endif; ?>
</div>

<form method="post" action="board.php" enctype="multipart/form-data">

    <div class="card">
        <h2>RAP Report <span style="color:#d50000">*</span></h2>
        <textarea name="RAP" rows="6" placeholder="Paste CDK RAP report text here..."></textarea>
    </div>

    <div class="card">
        <h2>Upload Files</h2>
        <div class="gr-grid-2">
            <div>
                <label>CXI File (CSV)</label>
                <input type="file" name="CXI" accept=".csv">
            </div>
            <div>
                <label>MPI File (CSV)</label>
                <input type="file" name="MPI" accept=".csv">
            </div>
            <?php if (!empty($pay['commodities_enabled'])): ?>
            <div>
                <label>Commodities File</label>
                <input type="file" name="COMMODITIES">
                <p style="color:#666;font-size:12px;margin-top:4px">
                    Tracking: <?= implode(', ', array_column($commodityItems, 'name')) ?>
                </p>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <h2>Additional Data</h2>
        <label>Alignment &amp; Tire Op Code History</label>
        <textarea name="ALIGNTIRES" rows="4" placeholder="Paste op code history..."></textarea>
        <label>ZAK Menu Presentation</label>
        <textarea name="ZAK" rows="4" placeholder="Paste ZAK report..."></textarea>
        <label>Advisor Sales Summary – CP (NUM)</label>
        <textarea name="NUM" rows="5" placeholder="Paste CP advisor summary..."></textarea>
        <label>Warranty Numbers</label>
        <textarea name="WTNUM" rows="3" placeholder="Paste warranty numbers..."></textarea>
    </div>

    <div class="card">
        <h2>Board Details</h2>
        <div class="gr-grid-3">
            <div>
                <label>Current Gross ($)</label>
                <input class="gr-input" type="text" name="STOREPROJECTEDGROSS" placeholder="e.g. 450000">
            </div>
            <div>
                <label>Store CSI Score</label>
                <input class="gr-input" type="text" name="STORECSI">
            </div>
            <div>
                <label>Survey Count</label>
                <input class="gr-input" type="text" name="STORECOUNT">
            </div>
        </div>
        <label>Motivational Quote (for email)</label>
        <textarea name="QUOTE" rows="2" placeholder="Optional quote..."></textarea>
    </div>

    <div class="card">
        <h2>Options</h2>
        <div class="gr-grid">
            <label class="checkbox-label">
                <input type="checkbox" name="EMAIL" value="1"> Send Daily Email
            </label>
            <label class="checkbox-label">
                <input type="checkbox" name="PAYSHEET" value="1"> Generate Pay Sheet
            </label>
            <label class="checkbox-label">
                <input type="checkbox" name="NOCOLOR" value="1"> Freeze Rank Colors
            </label>
        </div>
        <label style="margin-top:12px">Additional Recipients (optional)</label>
        <input class="gr-input" type="text" name="EMAILS"
            placeholder="extra@email.com, another@email.com">
        <p style="color:#666;font-size:12px;margin-top:4px">Advisors, managers, and GMs are emailed automatically.</p>
    </div>

    <div class="card" style="text-align:center">
        <button class="btn btn-primary" type="submit"
            style="padding:14px 60px;font-size:18px;letter-spacing:1px">
            GENERATE BOARD
        </button>
    </div>

</form>

<?php require __DIR__ . '/src/layout_footer.php'; ?>
