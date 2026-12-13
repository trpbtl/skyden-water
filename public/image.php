<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/** Serves a product photo stored in the database. Cached by the browser for a week. */
require dirname(__DIR__) . '/src/bootstrap.php';

$id = input_id($_GET, 'id');
$image = $id ? Database::one('SELECT mime, data FROM images WHERE id = ?', [$id]) : null;
if ($image === null || !in_array($image['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $image['mime']);
header('Cache-Control: public, max-age=604800, immutable');
header('Content-Length: ' . strlen($image['data']));
echo $image['data'];
