<?php
/*
 * AI declaration: AI-assisted about 70% · done independently by me (Eyram Awoye) about 30%.
 * AI-assisted: drafted with Claude.
 * Mine: the database changes it makes; testing.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Small, safe changes to an existing database's tables (new columns), so the live store
 * gets them without reinstalling. Each step checks first, so running it again does nothing.
 * Runs on every Render start-up (docker/start.sh).
 *
 *   php bin/migrate.php
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$pdo = Database::pdo();
if (!$pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn()) {
    exit(0);   // not installed yet: install.php creates the tables from schema.sql
}

$column = fn (string $name) => (bool) Database::value(
    'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = "users" AND COLUMN_NAME = ?', [$name]);

// 1. Staff role and per-person privileges (Admin -> Team & access).
$roleType = (string) Database::value('SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = "users" AND COLUMN_NAME = "role"');
if (!str_contains($roleType, "'staff'")) {
    $pdo->exec("ALTER TABLE users MODIFY role ENUM('customer','admin','staff') NOT NULL DEFAULT 'customer'");
    echo "Added the staff role.\n";
}
if (!$column('permissions')) {
    $pdo->exec('ALTER TABLE users ADD COLUMN permissions VARCHAR(255) NULL AFTER role');
    echo "Added users.permissions.\n";
}

// 2. "Continue with Google".
if (!$column('google_sub')) {
    $pdo->exec('ALTER TABLE users ADD COLUMN google_sub VARCHAR(64) NULL AFTER permissions');
    $pdo->exec('ALTER TABLE users ADD UNIQUE INDEX users_google_sub (google_sub)');
    echo "Added users.google_sub.\n";
}

echo "Database tables are up to date.\n";
