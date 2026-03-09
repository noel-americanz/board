<?php
declare(strict_types=1);

final class Config
{
    // ── Database ──────────────────────────────────────────────────
    public const DB_HOST = 'localhost';
    public const DB_USER = 'uv2r0foi02ili';
    public const DB_PASS = 'u88bsfjywb81';
    public const DB_NAME = 'db8ycrevfmbqdf';

    // ── App ───────────────────────────────────────────────────────
    public const APP_NAME    = 'Fixed Ops Tracker';
    public const APP_URL     = 'https://noelh38.sg-host.com';
    public const ADMIN_EMAIL = 'noel.hanback@gmail.com';

    // ── Session ───────────────────────────────────────────────────
    public const SESSION_NAME    = 'lc_session';
    public const SESSION_TIMEOUT = 3600; // 1 hour

    // ── SMTP ──────────────────────────────────────────────────────
    public const SMTP_HOST      = 'mail.menucommander.com';
    public const SMTP_USER      = 'email@menucommander.com';
    public const SMTP_PASS      = 'sendemail1202';
    public const SMTP_PORT      = 465;
    public const SMTP_FROM      = 'email@menucommander.com';
    public const SMTP_FROM_NAME = 'LaneCommander';

    // ── Paths ─────────────────────────────────────────────────────
    public const UPLOAD_DIR = __DIR__ . '/../uploads/';
    public const XML_EXPORT = __DIR__ . '/../exports/';

    // ── Commission ────────────────────────────────────────────────
    public const COMMISSION_WARRANTY_RATE   = 0.03;
    public const COMMISSION_BASE_MULTIPLIER = 4;
    public const COMMISSION_POTENTIAL_CP    = 0.10;
    public const COMMISSION_OLD_RATE        = 0.065;
    public const LABOR_TRACK_TARGET         = 40000;
    public const ELR_THRESHOLD             = 110;
    public const LABOR_BONUS_THRESHOLD     = 30000;
    public const MPI_THRESHOLD            = 90;
    public const CXI_GREEN_THRESHOLD      = 4.6;

    // ── Tire op-codes ─────────────────────────────────────────────
    public const TIRE_OPCODES = [
        'MB1'  => 1, 'MB2' => 2, 'MB3' => 3,
        'B3G1' => 1, 'MB4' => 4, 'FR'  => 1,
    ];

    // ── Name fixups in RAP data ───────────────────────────────────
    public const NAME_REPLACEMENTS = [
        'PANTOJA C' => 'PANTOJA_CASTILLO',
    ];
}
