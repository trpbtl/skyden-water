<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Adds the brands in bin/new_brands.php to an existing database, once per CATALOG_VERSION.
 * A brand that already exists (by name) is left alone. No stock is added: a new product shows
 * as out of stock until the owner receives stock in Admin. Runs on every Render start-up.
 *
 *   php bin/sync_catalog.php
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$brands = require __DIR__ . '/new_brands.php';
$pdo = Database::pdo();
if (!$pdo->query("SHOW TABLES LIKE 'settings'")->fetchColumn()) {
    exit(0);
}
$current = (int) ($pdo->query('SELECT v FROM settings WHERE k = "catalog_version"')->fetchColumn() ?: 0);
if ($current >= CATALOG_VERSION) {
    echo "Brands are up to date.\n";
    exit(0);
}

$exists = $pdo->prepare('SELECT 1 FROM brands WHERE name = ?');
$pdo->beginTransaction();
try {
    foreach ($brands as $b) {
        $exists->execute([$b['brand']]);
        if ($exists->fetchColumn()) {
            continue;
        }
        $pdo->prepare('INSERT INTO brands (name, description, color) VALUES (?, ?, ?)')->execute([$b['brand'], $b['description'], $b['color']]);
        $brandId = (int) $pdo->lastInsertId();
        $imageId = null;
        $photo = APP_ROOT . '/sql/images/' . $b['photo'];
        if (is_file($photo)) {
            $pdo->prepare('INSERT INTO images (mime, data) VALUES ("image/webp", ?)')->execute([file_get_contents($photo)]);
            $imageId = (int) $pdo->lastInsertId();
        }
        $pdo->prepare('INSERT INTO products (brand_id, name, description, image_id) VALUES (?, ?, ?, ?)')->execute([$brandId, $b['product'], $b['about'], $imageId]);
        $productId = (int) $pdo->lastInsertId();
        $addPack = $pdo->prepare('INSERT INTO product_variants (product_id, bottle_ml, pack_qty, price, low_stock_threshold) VALUES (?, ?, ?, ?, ?)');
        foreach ($b['packs'] as [$ml, $qty, $price, $low]) {
            $addPack->execute([$productId, $ml, $qty, $price, $low]);
        }
        echo "Added {$b['brand']}.\n";
    }
    $pdo->prepare('INSERT INTO settings (k, v) VALUES ("catalog_version", ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([(string) CATALOG_VERSION]);
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}
