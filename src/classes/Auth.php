<?php
/**
 * Auth
 * Registration, sign-in, sign-out and page guards.
 *
 * "One door" rule: registering never signs you in. New users are sent to the
 * login page, and every protected page checks the session through requireLogin()
 * or requireAdmin().
 */

declare(strict_types=1);

final class Auth
{
    private const MAX_ATTEMPTS_PER_EMAIL = 5;   // within the window below
    private const MAX_ATTEMPTS_PER_IP = 20;
    private const WINDOW_MINUTES = 15;

    private static ?array $user = null;

    /** The signed-in user row, or null. */
    public static function user(): ?array
    {
        if (self::$user === null && isset($_SESSION['user_id'])) {
            self::$user = Database::one('SELECT id, full_name, business_name, email, phone, role FROM users WHERE id = ?', [$_SESSION['user_id']]);
            if (self::$user === null) {
                unset($_SESSION['user_id']);   // account was removed
            }
        }
        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isAdmin(): bool
    {
        return (self::user()['role'] ?? '') === 'admin';
    }

    public static function emailExists(string $email): bool
    {
        return (bool) Database::value('SELECT 1 FROM users WHERE email = ?', [$email]);
    }

    /** Create a customer account. Returns the new user id. */
    public static function register(array $data): int
    {
        Database::run(
            'INSERT INTO users (full_name, business_name, email, phone, password_hash, role) VALUES (?, ?, ?, ?, ?, "customer")',
            [$data['full_name'], $data['business_name'] ?? null, $data['email'], $data['phone'], password_hash($data['password'], PASSWORD_DEFAULT)]
        );
        return (int) Database::pdo()->lastInsertId();
    }

    /** Too many recent failed attempts for this email or this IP address? */
    public static function isThrottled(string $email): bool
    {
        $since = gmdate('Y-m-d H:i:s', time() - self::WINDOW_MINUTES * 60);
        $byEmail = (int) Database::value('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at > ?', [$email, $since]);
        $byIp = (int) Database::value('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > ?', [self::ip(), $since]);
        return $byEmail >= self::MAX_ATTEMPTS_PER_EMAIL || $byIp >= self::MAX_ATTEMPTS_PER_IP;
    }

    /**
     * Check the email + password. On success the session id is replaced
     * (stops session fixation) and the guest cart is merged into the account.
     */
    public static function attempt(string $email, string $password): bool
    {
        $user = Database::one('SELECT id, password_hash FROM users WHERE email = ?', [$email]);
        // password_verify runs even for unknown emails' dummy hash, so timing doesn't reveal which emails exist.
        $hash = $user['password_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuJ0Qs9oHnU4lFOQ7S7j3m3BqWzYp6Yq6';
        if (!password_verify($password, $hash) || $user === null) {
            Database::run('INSERT INTO login_attempts (email, ip) VALUES (?, ?)', [$email, self::ip()]);
            return false;
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            Database::run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        Database::run('DELETE FROM login_attempts WHERE email = ?', [$email]);

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        self::$user = null;
        Cart::mergeGuestCart((int) $user['id']);
        return true;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax']);
        }
        session_destroy();
    }

    /** Send guests to the login page, remembering where they wanted to go. */
    public static function requireLogin(?string $message = null): array
    {
        $user = self::user();
        if ($user === null) {
            flash('info', $message ?? 'Please log in to continue.');
            redirect('/login.php', ['return' => current_path()]);
        }
        return $user;
    }

    /** Admin pages: must be signed in AND have the admin role. */
    public static function requireAdmin(): array
    {
        $user = self::requireLogin('Please log in with the owner account.');
        if ($user['role'] !== 'admin') {
            http_response_code(403);
            flash('error', 'That page is only for the store owner.');
            redirect('/index.php');
        }
        return $user;
    }

    private static function ip(): string
    {
        // Render puts the visitor's address first in X-Forwarded-For.
        $forwarded = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')[0];
        $ip = filter_var(trim($forwarded), FILTER_VALIDATE_IP) ?: ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        return substr($ip, 0, 45);
    }
}
