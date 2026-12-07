<?php
/**
 * Light / dark mode switch that works without JavaScript: saves the choice in
 * a cookie and goes back to the page. (With JavaScript, app.js switches
 * instantly and sets the same cookie.)
 */
require dirname(__DIR__) . '/src/bootstrap.php';

$theme = $_GET['set'] ?? '';
if (in_array($theme, ['light', 'dark'], true)) {
    setcookie('theme', $theme, ['expires' => time() + 31536000, 'path' => '/', 'secure' => is_https(), 'httponly' => false, 'samesite' => 'Lax']);
} elseif ($theme === 'auto') {   // follow the phone or computer setting again
    setcookie('theme', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => is_https(), 'httponly' => false, 'samesite' => 'Lax']);
}
redirect(safe_return_path($_GET['return'] ?? null));
