<?php
declare(strict_types=1);

ini_set('display_errors', '1');
error_reporting(E_ALL);

// ── PHPMailer ─────────────────────────────────────────────────────────────────
if (file_exists(__DIR__ . '/phpmailer/PHPMailer.php')) {
    require __DIR__ . '/phpmailer/Exception.php';
    require __DIR__ . '/phpmailer/PHPMailer.php';
    require __DIR__ . '/phpmailer/SMTP.php';
}

// ── Source classes ────────────────────────────────────────────────────────────
foreach ([
    'Config', 'Database', 'Auth', 'Helpers', 'WorkingDays',
    'Repository',
    'DealerRepository', 'UserRepository', 'AdvisorRepository',
    'SettingsRepository', 'PayStructureRepository', 'OpCodesRepository', 'CommodityRepository', 'CommodityParser', 'CommodityTierRepository', 'CxiProcessor', 'MpiProcessor',
    'RapParser', 'AlignTireParser', 'ElrCalculator', 'ZakParser',
    'CommissionCalculator', 'BoardBuilder', 'EmailSender', 'XmlExporter',
] as $class) {
    require_once __DIR__ . "/src/{$class}.php";
}
