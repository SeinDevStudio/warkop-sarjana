<?php
declare(strict_types=1);

/**
 * Single-entrypoint router untuk Vercel Serverless (vercel-php).
 * Mengarahkan seluruh rute halaman dan API ke file PHP terkait.
 */
$root = dirname(__DIR__);
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$uriPath = '/' . ltrim($uriPath, '/');

$routeMap = [
    '/' => $root . '/index.php',
    '/index.php' => $root . '/index.php',
    '/qr-meja.php' => $root . '/qr-meja.php',
    '/api/auth.php' => $root . '/api/auth.php',
    '/api/menu.php' => $root . '/api/menu.php',
    '/api/orders.php' => $root . '/api/orders.php',
    '/api/reports.php' => $root . '/api/reports.php',
    '/staff/login.php' => $root . '/staff/login.php',
    '/staff/kasir.php' => $root . '/staff/kasir.php',
    '/staff/owner.php' => $root . '/staff/owner.php',
];

if (!isset($routeMap[$uriPath])) {
    http_response_code(404);
    echo '404 Not Found';
    exit;
}

$target = $routeMap[$uriPath];
$_SERVER['SCRIPT_NAME'] = $uriPath;
if (!str_starts_with($uriPath, '/api/')) {
    header('Content-Type: text/html; charset=utf-8');
}
chdir(dirname($target));
require $target;
