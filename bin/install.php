<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Creates the database tables, sample data and the two demo accounts.
 *
 *   php bin/install.php            install (fails if tables already exist)
 *   php bin/install.php --if-empty install only when the database is empty (used on Render start-up)
 *   php bin/install.php --fresh    DROP everything and reinstall (local testing only)
 *
 * Account passwords come from ADMIN_PASSWORD / DEMO_PASSWORD, with defaults
 * that are documented in README.md for marking.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$args = array_slice($argv, 1);
$pdo = Database::pdo();
$hasTables = (bool) $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();

if ($hasTables && in_array('--if-empty', $args, true)) {
    echo "Database already installed. Nothing to do.\n";
    exit(0);
}
if ($hasTables && in_array('--fresh', $args, true)) {
    if (APP_ENV !== 'development') {
        fwrite(STDERR, "--fresh is only allowed when APP_ENV=development.\n");
        exit(1);
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $pdo->exec('DROP TABLE `' . str_replace('`', '', $table) . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    echo "Dropped existing tables.\n";
} elseif ($hasTables) {
    fwrite(STDERR, "Tables already exist. Use --fresh (development only) to reinstall.\n");
    exit(1);
}

/** Run every statement in a .sql file (statements end with ";" at the end of a line). */
function run_sql_file(PDO $pdo, string $file): void
{
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($file));
    foreach (preg_split('/;\s*$/m', $sql) as $statement) {
        if (trim($statement) !== '') {
            $pdo->exec($statement);
        }
    }
}

run_sql_file($pdo, APP_ROOT . '/sql/schema.sql');
echo "Tables created.\n";
run_sql_file($pdo, APP_ROOT . '/sql/seed.sql');
echo "Sample shops, brands, products and stock added.\n";

// Product photos (official brand bottle shots, see sql/images/SOURCES.md).
// Stored in the database like owner uploads, so they survive Render redeploys.
$photos = require __DIR__ . '/photos.php';
$addImage = $pdo->prepare('INSERT INTO images (mime, data) VALUES ("image/webp", ?)');
$linkImage = $pdo->prepare('UPDATE products p JOIN brands b ON b.id = p.brand_id SET p.image_id = ? WHERE b.name = ?');
foreach ($photos as $file => $brand) {
    $path = APP_ROOT . '/sql/images/' . $file;
    if (is_file($path)) {
        $addImage->execute([file_get_contents($path)]);
        $linkImage->execute([(int) $pdo->lastInsertId(), $brand]);
    }
}
$pdo->prepare('INSERT INTO settings (k, v) VALUES ("photos_version", ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([(string) PHOTOS_VERSION]);
require __DIR__ . '/new_brands.php';   // the seed already has these brands
$pdo->prepare('INSERT INTO settings (k, v) VALUES ("catalog_version", ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([(string) CATALOG_VERSION]);
echo "Product photos added.
";

$adminEmail = env('ADMIN_EMAIL', 'admin@skyden.com');
$adminPass = env('ADMIN_PASSWORD', 'Skyden@2026');
$demoPass = env('DEMO_PASSWORD', 'Customer@2026');

$insert = $pdo->prepare('INSERT INTO users (full_name, business_name, email, phone, password_hash, role) VALUES (?, ?, ?, ?, ?, ?)');
$insert->execute(['Store Owner', 'Skyden', $adminEmail, '233240000001', password_hash($adminPass, PASSWORD_DEFAULT), 'admin']);
$insert->execute(['Ama Mensah', 'Ama Provisions', 'ama.demo@gmail.com', '233244123456', password_hash($demoPass, PASSWORD_DEFAULT), 'customer']);

echo "Admin account: $adminEmail\n";
echo "Demo customer: ama.demo@gmail.com\n";
echo "Done.\n";
