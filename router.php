<?php
declare(strict_types=1);

/**
 * Local development router for PHP built-in server (`php -S 127.0.0.1:8080 router.php`).
 * Mirrors Apache .htaccess security rules by blocking access to private directories and files.
 */

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$normalized = '/' . ltrim($uri, '/');

$blockedPrefixes = [
    '/config/',
    '/includes/',
    '/database/',
    '/storage/',
    '/tests/',
];

foreach ($blockedPrefixes as $prefix) {
    if (str_starts_with($normalized, $prefix) || rtrim($normalized, '/') === rtrim($prefix, '/')) {
        http_response_code(403);
        exit('403 Forbidden');
    }
}

if (preg_match('/(\.env|\.sql|\.log|\.md|router\.php|\.htaccess)$/i', $normalized)) {
    http_response_code(403);
    exit('403 Forbidden');
}

// Security headers matching .htaccess
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');

$filePath = __DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
if ($normalized !== '/' && is_file($filePath)) {
    return false;
}

if ($normalized === '/' || is_dir($filePath)) {
    $indexFile = rtrim($filePath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'index.php';
    if (is_file($indexFile)) {
        require $indexFile;
        return true;
    }
}

http_response_code(404);
exit('404 Not Found');
