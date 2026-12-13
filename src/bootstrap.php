<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * bootstrap.php
 * Loaded at the top of every page. Sets up configuration, error handling,
 * a hardened session, class autoloading and helper functions.
 *
 * Everything in /src lives OUTSIDE the web root (/public), so none of these
 * files can be opened directly in a browser.
 */

declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

// ---------------------------------------------------------------------
// Configuration: environment variables (Render) with an optional local file.
// ---------------------------------------------------------------------
$localConfig = APP_ROOT . '/config.local.php';
if (is_file($localConfig)) {
    require $localConfig;   // only calls putenv(); never committed to git
}

/** Read an environment variable, falling back to a default when unset or empty. */
function env(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    // Ignore spaces pasted around a value in the hosting dashboard.
    $value = $value === false ? '' : trim($value);
    return $value === '' ? $default : $value;
}

define('APP_ENV', env('APP_ENV', 'production'));
define('IS_DEV', APP_ENV === 'development');

// Show errors only while developing; in production log them and show a friendly page.
ini_set('display_errors', IS_DEV ? '1' : '0');
error_reporting(E_ALL);
date_default_timezone_set('Africa/Accra');

// ---------------------------------------------------------------------
// Autoload classes from /src/classes (class Foo => classes/Foo.php).
// ---------------------------------------------------------------------
spl_autoload_register(function (string $class): void {
    $file = APP_ROOT . '/src/classes/' . basename(str_replace('\\', '/', $class)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require APP_ROOT . '/src/helpers.php';

// Command-line scripts (bin/install.php) need config + classes only.
if (PHP_SAPI === 'cli') {
    return;
}

// ---------------------------------------------------------------------
// Security headers sent on every response.
// ---------------------------------------------------------------------
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
// Outside sources allowed: Three.js + Leaflet (jsDelivr CDN), map tiles and address search (OpenStreetMap),
// fonts (Google Fonts), and Paystack's payment page. Still no inline scripts or inline styles.
header("Content-Security-Policy: default-src 'self'; "
    . "img-src 'self' data: blob: https://*.tile.openstreetmap.org; "
    . "style-src 'self' https://cdn.jsdelivr.net https://fonts.googleapis.com; "
    . "font-src 'self' https://fonts.gstatic.com; "
    . "script-src 'self' https://cdn.jsdelivr.net; "
    . "connect-src 'self' https://nominatim.openstreetmap.org; "
    . "form-action 'self' https://checkout.paystack.com; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");

// ---------------------------------------------------------------------
// Session: HttpOnly, SameSite=Lax, Secure when served over HTTPS.
// ---------------------------------------------------------------------
session_name('sk_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => is_https(),
    'httponly' => true,
    'samesite' => 'Lax',
]);
ini_set('session.use_strict_mode', '1');
session_start();

// Friendly error page for anything unexpected (details only in the log).
set_exception_handler(function (Throwable $e): void {
    error_log('[Skyden] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    if (IS_DEV) {
        echo '<pre>' . htmlspecialchars((string) $e) . '</pre>';
        return;
    }
    require APP_ROOT . '/templates/error.php';
});
