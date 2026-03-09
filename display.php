<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$token = trim($_GET['token'] ?? '');

if ($token === '') {
    http_response_code(404);
    die('No display token provided.');
}

$sr    = new SettingsRepository(Database::getInstance());
$cache = $sr->getHtmlCacheByToken($token);

if ($cache['table'] === '') {
    die('No board data found for this display. Generate the board first.');
}

if (($_GET['RANK'] ?? '') === '1'): ?>
<html><body><img src="rank.png"></body></html>
<?php exit; endif; ?>
<!DOCTYPE HTML>
<html>
<head>
<title>Fixed Ops Tracker — Live Board</title>
<meta http-equiv="Content-Type" content="text/html; charset=iso-8859-1">
<style>
html * { font-size:12px !important; font-family:Arial !important; overflow:hidden; }
table * { border-collapse:collapse; }
th, td { border:1px solid black; border-collapse:collapse; text-align:center; }
#wrap { width:50em; max-width:94%; margin:0 auto; background-color:#fff; }
#css-table { display:table; margin:1em auto; position:relative; width:50em; max-width:100%; border:1px solid black; border-collapse:collapse; }
td:nth-child(even) { background-color:#D3D3D3; }
</style>
<script>document.documentElement.requestFullscreen();</script>
</head>
<body>
<div class="single-img">
    <?= $cache['header'] ?>
    <table style="height:100%!important;border-collapse:collapse!important;">
        <tr style="font-weight:bold;border-collapse:collapse!important;">
            <td width="1%">Name</td>
            <td>Potential<br>Commission</td>
            <td>LPC</td>
            <td>Hrs/RO</td>
            <td>$/RO</td>
            <td>CP Sales</td>
            <td>CP Track</td>
            <td>CP Labor</td>
            <td>CP Labor<br>Track</td>
            <td>Warr Sales</td>
            <td>Warr Track</td>
            <td>CP<br>ROs</td>
            <td>CP RO<br>Track</td>
            <td>ELR</td>
            <td>Alignments</td>
            <td>Zak</td>
            <td>CXi</td>
            <td>Disc.</td>
            <td>Tires</td>
        </tr>
        <?= $cache['table'] ?>
    </table>
</div>
</body>
</html>
