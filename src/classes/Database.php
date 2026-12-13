<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Database
 * One shared PDO connection. All queries in the app use prepared statements
 * through this connection, which blocks SQL injection.
 *
 * Aiven MySQL requires SSL: set DB_SSL_CA to the path of Aiven's ca.pem,
 * or DB_SSL_CA_CONTENT to the certificate text (handy on Render).
 */

declare(strict_types=1);

final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                env('DB_HOST', '127.0.0.1'),
                env('DB_PORT', '3306'),
                env('DB_NAME', 'skyden')
            );
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];
            $ca = self::caFile();
            if ($ca !== null) {
                // PHP 8.5 renamed the constants; support both.
                $caAttr = class_exists('Pdo\\Mysql') ? constant('Pdo\\Mysql::ATTR_SSL_CA') : PDO::MYSQL_ATTR_SSL_CA;
                $options[$caAttr] = $ca;
            }
            self::$pdo = new PDO($dsn, env('DB_USER', 'root'), env('DB_PASS', ''), $options);
            self::$pdo->exec("SET time_zone = '+00:00'"); // Ghana is UTC+0 all year
            // Aiven turns on ANSI mode by default; use standard strict MySQL rules instead.
            self::$pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
        }
        return self::$pdo;
    }

    /** Path to the CA certificate, writing it to a temp file if it was given as text. */
    private static function caFile(): ?string
    {
        $path = env('DB_SSL_CA');
        if ($path !== null && is_file($path)) {
            return $path;
        }
        $content = env('DB_SSL_CA_CONTENT');
        if ($content !== null) {
            $tmp = sys_get_temp_dir() . '/aiven-ca.pem';
            if (!is_file($tmp)) {
                file_put_contents($tmp, str_replace('\n', "\n", $content));
            }
            return $tmp;
        }
        return null;
    }

    /** Run a query with parameters and return the statement. */
    public static function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $value = self::run($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    /** Run several queries as one unit: all succeed, or none do. */
    public static function transaction(callable $work): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $work($pdo);
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
