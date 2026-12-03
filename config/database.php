<?php
declare(strict_types=1);

require_once __DIR__ . '/app.php';

/**
 * Shared PDO database connection singleton.
 * Enforces real prepared statements and safe error handling.
 */
function get_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host    = env_val('DB_HOST', '127.0.0.1');
    $port    = env_val('DB_PORT', '3306');
    $dbName  = env_val('DB_NAME', 'jhcsc_violation_alert');
    $user    = env_val('DB_USER', 'jhcsc_app');
    $pass    = env_val('DB_PASS', '');
    $charset = env_val('DB_CHARSET', 'utf8mb4');

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $host, $port, $dbName, $charset);

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, $user, $pass, $options);
        return $pdo;
    } catch (PDOException $e) {
        error_log('[DB_CONNECTION_ERROR] ' . $e->getMessage());
        if (PHP_SAPI === 'cli') {
            throw new RuntimeException('Database connection failed. Check storage/logs/php_errors.log.');
        }
        http_response_code(503);
        exit('The system is temporarily unable to connect to the database. Please contact the administrator.');
    }
}
