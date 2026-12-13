<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * helpers.php
 * Small functions used across pages: escaping, redirects, flash messages,
 * form state (errors + old input), CSRF fields, money formatting and views.
 */

declare(strict_types=1);

/** Escape any value for safe HTML output. Use on EVERYTHING printed from user input or the database. */
function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** True when the request came over HTTPS (also behind Render's proxy). */
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/** Build a site URL from a path such as "/shop.php". */
function url(string $path = '/', array $query = []): string
{
    $base = rtrim((string) env('BASE_PATH', ''), '/');
    $qs = $query ? '?' . http_build_query($query) : '';
    return $base . '/' . ltrim($path, '/') . $qs;
}

/** Absolute URL (needed for Paystack callbacks and WhatsApp messages). */
function absolute_url(string $path = '/', array $query = []): string
{
    // trim(): a stray space pasted into the APP_URL setting would break
    // Paystack and Google callback addresses.
    $appUrl = env('APP_URL');
    $appUrl = $appUrl === null ? '' : trim((string) $appUrl);
    if ($appUrl === '') {
        $appUrl = (is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }
    return rtrim($appUrl, '/') . url($path, $query);
}

/** Redirect and stop. Used after every successful POST (Post/Redirect/Get) so a refresh never resubmits a form. */
function redirect(string $path, array $query = []): never
{
    header('Location: ' . url($path, $query));
    exit;
}

/**
 * Only allow redirects back to pages on this site (prevents "open redirect"
 * tricks like ?return=https://evil.example).
 */
function safe_return_path(?string $path, string $fallback = '/index.php'): string
{
    if ($path === null || $path === '' || !preg_match('#^/[A-Za-z0-9_\-./?=&%]*$#', $path) || str_starts_with($path, '//') || str_contains($path, '..')) {
        return $fallback;
    }
    // Never "return" to the login / register / logout pages (would loop).
    if (preg_match('#^/(login|register|logout)\.php#', $path)) {
        return $fallback;
    }
    return $path;
}

/** The current page's path + query, used as a "return to" target. */
function current_path(): string
{
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    $base = rtrim((string) env('BASE_PATH', ''), '/');
    if ($base !== '' && str_starts_with($uri, $base)) {
        $uri = substr($uri, strlen($base));
    }
    return safe_return_path($uri);
}

/** The page the user came from (same site only), used to send them back after a POST. */
function back_path(string $fallback = '/index.php'): string
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $parts = parse_url($ref);
    if (!$parts || !isset($parts['host'])) {
        return $fallback;
    }
    $refHost = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    if (strcasecmp($refHost, (string) ($_SERVER['HTTP_HOST'] ?? '')) !== 0) {
        return $fallback;   // came from another site: don't send them back there
    }
    $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
    $base = rtrim((string) env('BASE_PATH', ''), '/');
    if ($base !== '' && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base));
    }
    return safe_return_path($path, $fallback);
}

// ---------------------------------------------------------------------
// Flash messages: shown once on the next page, then removed.
// type is one of: success, error, info, warning
// ---------------------------------------------------------------------
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

// ---------------------------------------------------------------------
// Form state: after a failed POST we store the errors and the user's input
// in the session, redirect back, and refill the form from it.
// ---------------------------------------------------------------------
function keep_form_state(array $errors, array $input): void
{
    // Never keep passwords in the session.
    unset($input['password'], $input['password_confirm'], $input['csrf_token'], $input['once']);
    // Show the cleaned value (trimmed, single spaces) so the user sees what was actually read.
    array_walk_recursive($input, function (&$value, $key) {
        if (is_string($value) && !in_array($key, ['description', 'notes', 'delivery_address', 'address'], true)) {
            $value = Validator::cleanLine($value);
        }
    });
    $_SESSION['form_errors'] = $errors;
    $_SESSION['form_old'] = $input;
}

/** Load (and clear) form state once per request. */
function form_state(): array
{
    static $state = null;
    if ($state === null) {
        $state = ['errors' => $_SESSION['form_errors'] ?? [], 'old' => $_SESSION['form_old'] ?? []];
        unset($_SESSION['form_errors'], $_SESSION['form_old']);
    }
    return $state;
}

/** Previous value of a form field (already escaped for HTML). */
function old(string $field, mixed $default = ''): string
{
    $old = form_state()['old'];
    return h(is_scalar($old[$field] ?? null) ? $old[$field] : $default);
}

/** Error message for a field, or null. */
function field_error(string $field): ?string
{
    return form_state()['errors'][$field] ?? null;
}

/** Renders the error line under an input and the aria attributes for it. */
function error_html(string $field): string
{
    $msg = field_error($field);
    return '<p class="field-error" id="' . h($field) . '-error" data-error-for="' . h($field) . '">' . ($msg ? h($msg) : '') . '</p>';
}

/** Adds aria-invalid / class when the field has an error. */
function invalid_attr(string $field): string
{
    return field_error($field) ? ' aria-invalid="true" aria-describedby="' . h($field) . '-error"' : ' aria-describedby="' . h($field) . '-error"';
}

/** Hidden CSRF input for every POST form. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(Csrf::token()) . '">';
}

/** Format an amount in Ghana cedis. */
function money(float|string $amount): string
{
    return 'GH₵ ' . number_format((float) $amount, 2);
}

/** "500ml x 24" style label for a pack. */
function pack_label(int $bottleMl, int $packQty): string
{
    $size = $bottleMl >= 1000 ? rtrim(rtrim(number_format($bottleMl / 1000, 2), '0'), '.') . 'L' : $bottleMl . 'ml';
    return $size . ' × ' . $packQty;
}

/** Friendly date + time, e.g. "Mon 7 Dec, 3:45 PM". */
function nice_datetime(string $datetime): string
{
    return date('D j M, g:i A', strtotime($datetime));
}

function nice_date(string $date): string
{
    return date('j M Y', strtotime($date));
}

/** Show a phone number stored as 233XXXXXXXXX the local way: 024 000 0001. */
function local_phone(string $phone): string
{
    if (preg_match('/^233(\d{2})(\d{3})(\d{4})$/', $phone, $m)) {
        return '0' . $m[1] . ' ' . $m[2] . ' ' . $m[3];
    }
    return $phone;
}

/** Only accept POST for actions that change data. */
function require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit('Method not allowed');
    }
    Csrf::check();
}

/** Read a positive integer id from GET/POST; returns null when missing or not a whole number. */
function input_id(array $source, string $key): ?int
{
    $value = filter_var($source[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $value === false ? null : $value;
}

/** Render a template with variables, wrapped in the given layout. */
function view(string $template, array $data = [], string $layout = 'layout'): void
{
    extract($data, EXTR_SKIP);
    ob_start();
    require APP_ROOT . '/templates/' . $template . '.php';
    $content = ob_get_clean();
    require APP_ROOT . '/templates/' . $layout . '.php';
}

/** Current theme from the cookie: light, dark, or auto (follow the device). */
function current_theme(): string
{
    $theme = $_COOKIE['theme'] ?? 'auto';
    return in_array($theme, ['light', 'dark'], true) ? $theme : 'auto';
}

/** Placeholder picture of a water pack in the brand colour, used until the owner uploads a photo. */
function pack_svg(string $brand, string $color, string $label = ''): string
{
    $color = preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#0e7490';
    $bottles = '';
    for ($i = 0; $i < 4; $i++) {
        $x = 38 + $i * 34;
        $bottles .= '<rect x="' . ($x + 9) . '" y="34" width="10" height="10" rx="2" fill="' . $color . '"/>'
                  . '<rect x="' . $x . '" y="44" width="28" height="86" rx="9" fill="#ffffff" fill-opacity=".85" stroke="' . $color . '" stroke-width="2"/>'
                  . '<rect x="' . $x . '" y="74" width="28" height="22" fill="' . $color . '"/>';
    }
    return '<svg class="pack-svg" viewBox="0 0 220 170" role="img" aria-label="' . h($brand . ' ' . $label) . '" xmlns="http://www.w3.org/2000/svg">'
        . '<rect width="220" height="170" rx="14" fill="' . $color . '" fill-opacity=".12"/>'
        . $bottles
        . '<rect x="28" y="96" width="164" height="40" rx="6" fill="' . $color . '" fill-opacity=".25"/>'
        . '<text x="110" y="156" text-anchor="middle" font-family="system-ui,sans-serif" font-size="15" font-weight="700" fill="' . $color . '">' . h($brand) . '</text>'
        . '</svg>';
}

/** Wrap page HTML in a layout ("layout" for the shop, "admin_layout" for the dashboard). */
function render_page(string $layout, string $title, string $content): void
{
    require APP_ROOT . '/templates/' . $layout . '.php';
}

/** Secret signature so an order's tracking link can be shared without a login (e.g. in WhatsApp). */
function order_token(string $orderNo): string
{
    return substr(hash_hmac('sha256', $orderNo, (string) env('APP_SECRET', 'change-me-in-production')), 0, 16);
}

/** Public tracking link for an order. */
function tracking_url(string $orderNo): string
{
    return absolute_url('/order.php', ['no' => $orderNo, 't' => order_token($orderNo)]);
}

/** Small "not found" page. */
function not_found(string $message = 'We could not find that page.'): never
{
    http_response_code(404);
    ob_start(); ?>
    <section class="container narrow center-page">
      <h1>Not found</h1>
      <p><?= h($message) ?></p>
      <p><a class="btn" href="<?= h(url('/shop.php')) ?>">Go to the shop</a></p>
    </section>
    <?php render_page('layout', 'Not found', (string) ob_get_clean());
    exit;
}

/**
 * Extra CSS / JS for one page (e.g. the map library on checkout, Three.js on the home page).
 * Pages call page_asset() before render_page(); the layout prints them with page_assets_html().
 */
function page_asset(string $type, string $href, bool $module = false): void
{
    $GLOBALS['__page_assets'][] = [$type, $href, $module];
}

function page_assets_html(string $type): string
{
    $html = '';
    foreach ($GLOBALS['__page_assets'] ?? [] as [$t, $href, $module]) {
        if ($t !== $type) {
            continue;
        }
        $html .= $type === 'css'
            ? '<link rel="stylesheet" href="' . h($href) . '">' . "\n"
            : '<script src="' . h($href) . '"' . ($module ? ' type="module"' : ' defer') . '></script>' . "\n";
    }
    return $html;
}

/** URL of a file in public/ with its change time, so browsers fetch new versions after a deploy. */
function asset(string $path): string
{
    $file = APP_ROOT . '/public' . $path;
    return url($path) . (is_file($file) ? '?v=' . filemtime($file) : '');
}

/** Link to a stored product photo. The version makes browsers fetch photos again after bin/sync_photos.php updates them. */
function image_url(int $id): string
{
    $version = Settings::get('photos_version');
    return url('/image.php', $version !== '' ? ['id' => $id, 'v' => $version] : ['id' => $id]);
}

/** The store logo: the dark-blue version on light pages and the white one in dark mode (CSS shows one). */
function logo_html(int $height = 36): string
{
    $width = (int) round($height * 923 / 279);
    $name = h(Settings::get('store_name'));
    $img = fn (string $file, string $class) => '<img class="logo ' . $class . '" src="' . h(asset('/assets/img/' . $file)) . '" alt="' . $name . '" width="' . $width . '" height="' . $height . '">';
    return $img('logo.webp', 'logo-on-light') . $img('logo-dark.webp', 'logo-on-dark');
}

/** A brand's single-bottle picture (public/assets/img/bottles/<brand>.webp), or null if there is none. */
function brand_bottle_url(string $brand): ?string
{
    $path = '/assets/img/bottles/' . strtolower(preg_replace('/[^a-z]/i', '', $brand)) . '.webp';
    return is_file(APP_ROOT . '/public' . $path) ? asset($path) : null;
}
