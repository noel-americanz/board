<?php
declare(strict_types=1);

/**
 * Handles authentication, sessions, and role-based access.
 *
 * Roles:
 *   admin   → Noel / super admin, access to /admin/
 *   manager → Service manager at a dealer, access to board.php
 */
final class Auth
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_name(Config::SESSION_NAME);
            session_start();
        }
    }

    // ── Login / Logout ────────────────────────────────────────────

    public static function attempt(string $email, string $password): bool
    {
        self::start();
        $db   = Database::getInstance();
        $user = $db->fetchOne(
            'SELECT * FROM `Users` WHERE `email` = ? AND `active` = 1',
            [Helpers::normalizeEmail($email)]
        );

        if (!$user || !password_verify($password, $user['password_hash'])) {
            return false;
        }

        // Regenerate session ID on login to prevent fixation
        session_regenerate_id(true);

        $_SESSION['user_id']   = $user['id'];
        $_SESSION['dealer_id'] = $user['dealer_id'];
        $_SESSION['role']      = $user['role'];
        $_SESSION['name']      = $user['name'];
        $_SESSION['email']     = $user['email'];
        $_SESSION['logged_in_at'] = time();

        // Update last login timestamp
        $db->execute(
            'UPDATE `Users` SET `last_login` = NOW() WHERE `id` = ?',
            [$user['id']]
        );

        return true;
    }

    public static function logout(): void
    {
        self::start();
        $_SESSION = [];
        session_destroy();
        header('Location: ' . Config::APP_URL . '/login.php');
        exit;
    }

    // ── Checks ────────────────────────────────────────────────────

    public static function isLoggedIn(): bool
    {
        self::start();

        if (empty($_SESSION['user_id'])) {
            return false;
        }

        // Timeout check
        $elapsed = time() - (int)($_SESSION['logged_in_at'] ?? 0);
        if ($elapsed > Config::SESSION_TIMEOUT) {
            self::logout();
        }

        // Refresh timeout on activity
        $_SESSION['logged_in_at'] = time();
        return true;
    }

    public static function isAdmin(): bool
    {
        return self::isLoggedIn() && ($_SESSION['role'] ?? '') === 'admin';
    }

    public static function isManager(): bool
    {
        return self::isLoggedIn() && in_array($_SESSION['role'] ?? '', ['manager', 'admin'], true);
    }

    // ── Guards ────────────────────────────────────────────────────

    /** Redirect to login if not authenticated */
    public static function requireLogin(): void
    {
        if (!self::isLoggedIn()) {
            header('Location: ' . Config::APP_URL . '/login.php?err=session');
            exit;
        }
    }

    /** Redirect to dashboard if not admin */
    public static function requireAdmin(): void
    {
        self::requireLogin();
        if (!self::isAdmin()) {
            header('Location: ' . Config::APP_URL . '/board.php?err=unauthorized');
            exit;
        }
    }

    // ── Getters ───────────────────────────────────────────────────

    public static function userId(): int
    {
        return (int)($_SESSION['user_id'] ?? 0);
    }

    public static function dealerId(): int
    {
        return (int)($_SESSION['dealer_id'] ?? 0);
    }

    public static function role(): string
    {
        return (string)($_SESSION['role'] ?? '');
    }

    public static function userName(): string
    {
        return (string)($_SESSION['name'] ?? '');
    }

    // ── Password utilities ────────────────────────────────────────

    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    /** Generate a secure random token (for display URLs, password resets) */
    public static function generateToken(int $length = 32): string
    {
        return bin2hex(random_bytes($length));
    }
}
