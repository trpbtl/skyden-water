<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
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
