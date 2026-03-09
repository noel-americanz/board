<?php
/**
 * RAP Report Parser - Joe Myers Toyota
 * Step 1: Header Extraction
 */

$headers = [];
$rawData = '';
$headerLine = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['rap_data'])) {
    $rawData = $_POST['rap_data'];
    $lines = explode("\n", $rawData);

    // Find the header line - contains "SA-NO"
    foreach ($lines as $line) {
        if (strpos($line, 'SA-NO') !== false) {
            $headerLine = trim($line);
            // Split on 2+ spaces to get column headers
            $headers = preg_split('/\s{2,}/', $headerLine);
            // Clean up any dots from formatting
            $headers = array_map(function($h) {
                return rtrim($h, '.');
            }, $headers);
            break;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>RAP Report Parser</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Tahoma, sans-serif; background: #1a1a2e; color: #e0e0e0; padding: 30px; }
        h1 { color: #00b4d8; margin-bottom: 5px; font-size: 1.5rem; }
        .subtitle { color: #888; margin-bottom: 20px; font-size: 0.85rem; }
        form { margin-bottom: 30px; }
        textarea {
            width: 100%; height: 250px; background: #16213e; color: #00ff88;
            border: 1px solid #0f3460; border-radius: 6px; padding: 12px;
            font-family: 'Courier New', monospace; font-size: 12px; resize: vertical;
        }
        textarea:focus { outline: none; border-color: #00b4d8; }
        button {
            margin-top: 10px; padding: 10px 24px; background: #00b4d8; color: #1a1a2e;
            border: none; border-radius: 6px; font-weight: bold; font-size: 0.95rem; cursor: pointer;
        }
        button:hover { background: #0096c7; }
        .results { background: #16213e; border: 1px solid #0f3460; border-radius: 6px; padding: 20px; }
        .results h2 { color: #00b4d8; margin-bottom: 15px; font-size: 1.1rem; }
        .raw-header { background: #0d1b2a; padding: 10px; border-radius: 4px; font-family: monospace; font-size: 12px; color: #00ff88; margin-bottom: 15px; overflow-x: auto; white-space: nowrap; }
        table { border-collapse: collapse; width: 100%; }
        th { background: #0f3460; padding: 8px 12px; text-align: left; font-size: 0.8rem; color: #00b4d8; }
        td { padding: 8px 12px; border-bottom: 1px solid #1a1a3e; font-size: 0.85rem; }
        tr:hover td { background: #1a1a3e; }
        .idx { color: #666; }
    </style>
</head>
<body>

<h1>RAP Report Parser</h1>
<p class="subtitle">Joe Myers Toyota &mdash; Service Advisor Performance Data</p>

<form method="POST">
    <textarea name="rap_data" placeholder="Paste RAP report data here..."><?= htmlspecialchars($rawData) ?></textarea>
    <br>
    <button type="submit">Parse Headers</button>
</form>

<?php if (!empty($headers)): ?>
<div class="results">
    <h2>Raw Header Line</h2>
    <div class="raw-header"><?= htmlspecialchars($headerLine) ?></div>

    <h2>Extracted Headers (<?= count($headers) ?>)</h2>
    <table>
        <tr><th>#</th><th>Header</th><th>Length</th></tr>
        <?php foreach ($headers as $i => $h): ?>
        <tr>
            <td class="idx"><?= $i ?></td>
            <td><?= htmlspecialchars($h) ?></td>
            <td class="idx"><?= strlen($h) ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
</div>
<?php elseif ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
<div class="results">
    <h2 style="color: #ff6b6b;">No header line found</h2>
    <p>Could not find a line containing "SA-NO" in the pasted data.</p>
</div>
<?php endif; ?>

</body>
</html>
