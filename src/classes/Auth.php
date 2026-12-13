<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: the staff privileges part (PERMISSIONS, requirePermission, loginAs, Google sign-up) was drafted with Claude; the rest is debugging help.
 * Mine: login rules, roles and which pages each privilege opens.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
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

    /**
     * What a staff member can be allowed to do. The owner (role "admin") can do everything,
     * and only the owner can open Team & access. Each admin page asks for one of these keys.
     */
    public const PERMISSIONS = [
        'overview' => ['Sales overview', 'Revenue, orders and charts on the Overview page'],
        'orders'   => ['Orders', 'See and update orders, assign riders, take phone orders'],
        'stock'    => ['Stock', 'Receive stock, write off batches, low-stock alerts'],
        'catalog'  => ['Products and brands', 'Add and edit products, pack sizes, prices and photos'],
        'delivery' => ['Shops and riders', 'Shop details and map positions, tricycle riders'],
        'settings' => ['Settings', 'Store name, delivery prices, WhatsApp numbers, busy switch'],
    ];

    /** Admin pages in menu order, with the permission each one needs (null = owner only). */
    public const ADMIN_PAGES = [
        'index.php' => 'overview', 'orders.php' => 'orders', 'alerts.php' => 'stock', 'new-order.php' => 'orders',
        'stock.php' => 'stock', 'products.php' => 'catalog', 'brands.php' => 'catalog', 'shops.php' => 'delivery',
        'riders.php' => 'delivery', 'settings.php' => 'settings', 'team.php' => null,
    ];

    private static ?array $user = null;

    /** The signed-in user row, or null. */
    public static function user(): ?array
    {
        if (self::$user === null && isset($_SESSION['user_id'])) {
            self::$user = Database::one('SELECT id, full_name, business_name, email, phone, role, permissions, google_sub FROM users WHERE id = ?', [$_SESSION['user_id']]);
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

    /** Owner or staff: may open the admin area at all. */
    public static function isTeam(): bool
    {
        return in_array(self::user()['role'] ?? '', ['admin', 'staff'], true);
    }

    /** The permission keys a staff member has (owners have them all). */
    public static function permissions(?array $user = null): array
    {
        $user ??= self::user();
        if (($user['role'] ?? '') === 'admin') {
            return array_keys(self::PERMISSIONS);
        }
        if (($user['role'] ?? '') !== 'staff') {
            return [];
        }
        return array_values(array_intersect(array_keys(self::PERMISSIONS), explode(',', (string) $user['permissions'])));
    }

    /** May the signed-in person do this? A null permission means owner only. */
    public static function can(?string $permission): bool
    {
        return $permission === null ? self::isAdmin() : in_array($permission, self::permissions(), true);
    }

    /** First admin page this person may open (where team members land after logging in). */
    public static function adminHome(): ?string
    {
        foreach (self::ADMIN_PAGES as $page => $perm) {
            if (self::can($perm)) {
                return '/admin/' . $page;
            }
        }
        return null;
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
        self::loginAs((int) $user['id']);
        return true;
    }

    /**
     * Start a signed-in session for this account (after a correct password, or after Google
     * confirmed who the person is). The session id is replaced, which stops session fixation.
     */
    public static function loginAs(int $userId): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        self::$user = null;
        Cart::mergeGuestCart($userId);
    }

    /** Create a customer account for someone who continued with Google (no password: they sign in with Google). */
    public static function registerWithGoogle(array $data, string $googleSub): int
    {
        Database::run(
            'INSERT INTO users (full_name, business_name, email, phone, password_hash, role, google_sub) VALUES (?, ?, ?, ?, ?, "customer", ?)',
            [$data['full_name'], $data['business_name'] ?? null, $data['email'], $data['phone'], password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $googleSub]
        );
        return (int) Database::pdo()->lastInsertId();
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

    /** Owner-only pages (Team & access): must be signed in AND have the admin role. */
    public static function requireAdmin(): array
    {
        return self::requirePermission(null);
    }

    /**
     * Admin pages: must be signed in as the owner, or as staff with this permission.
     * The role and permissions are read from the database on every request, so a change
     * on Team & access takes effect on the person's next click.
     */
    public static function requirePermission(?string $permission): array
    {
        $user = self::requireLogin('Please log in with your team account.');
        if (!self::can($permission)) {
            http_response_code(403);
            $home = self::adminHome();
            flash('error', $home ? 'Your account does not have access to that page. Ask the owner if you need it.' : 'That page is only for the store team.');
            redirect($home ?? '/index.php');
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
