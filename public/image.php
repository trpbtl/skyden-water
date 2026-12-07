<?php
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
