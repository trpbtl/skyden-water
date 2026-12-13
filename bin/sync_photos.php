<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: finding and preparing the product photos with Claude.
 * Mine: how photos reach the live site.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Copies updated product photos from sql/images into an existing database, once per
 * PHOTOS_VERSION (bin/photos.php). Runs on every Render start-up; does nothing when up to date.
 *
 *   php bin/sync_photos.php
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$photos = require __DIR__ . '/photos.php';
$pdo = Database::pdo();
if (!$pdo->query("SHOW TABLES LIKE 'settings'")->fetchColumn()) {
    exit(0);
}
$current = (int) ($pdo->query('SELECT v FROM settings WHERE k = "photos_version"')->fetchColumn() ?: 1);
if ($current >= PHOTOS_VERSION) {
    echo "Product photos are up to date.
";
    exit(0);
}

// The brand's photo is the image most of its products use.
$find = $pdo->prepare('SELECT p.image_id FROM products p JOIN brands b ON b.id = p.brand_id
    WHERE b.name = ? AND p.image_id IS NOT NULL GROUP BY p.image_id ORDER BY COUNT(*) DESC LIMIT 1');
$update = $pdo->prepare('UPDATE images SET mime = "image/webp", data = ? WHERE id = ?');
foreach ($photos as $file => $brand) {
    $path = APP_ROOT . '/sql/images/' . $file;
    $find->execute([$brand]);
    $imageId = $find->fetchColumn();
    if ($imageId && is_file($path)) {
        $update->execute([file_get_contents($path), (int) $imageId]);
        echo "Updated the $brand photo.
";
    }
}
$pdo->prepare('INSERT INTO settings (k, v) VALUES ("photos_version", ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([(string) PHOTOS_VERSION]);
