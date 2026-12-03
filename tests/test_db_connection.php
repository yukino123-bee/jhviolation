<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once dirname(__DIR__) . '/config/database.php';

$pdo = get_db();
$stmt = $pdo->query('SELECT DATABASE() AS db_name, VERSION() AS db_version, NOW() AS server_time');
$row = $stmt->fetch();

echo "PDO Connection OK\n";
echo "Database: " . $row['db_name'] . "\n";
echo "Server:   " . $row['db_version'] . "\n";
echo "Time:     " . $row['server_time'] . "\n";
