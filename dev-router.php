<?php
/**
 * dev-router.php: for running the app on your own computer only (never uploaded):
 *
 *     php -S localhost:8000 dev-router.php
 *
 * then open http://localhost:8000/. PHP's built-in server ignores .htaccess, so this does
 * what the .htaccess files do on the live site: the site root serves frontend/, the API is
 * backend/index.php, and nothing else (such as backend/.env) is ever served.
 */

$path = rawurldecode((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH));

if ($path === '/backend/index.php') {
    $_SERVER['SCRIPT_NAME'] = '/backend/index.php'; // the session cookie's path comes from this
    require __DIR__ . '/backend/index.php';
    return true;
}

if ($path === '/index.php' || $path === '/networth.php') { // old page addresses
    header('Location: ' . ($path === '/index.php' ? '/' : '/networth.html'), true, 301);
    return true;
}

if (strncmp($path, '/frontend/', 10) === 0) {
    $path = substr($path, 9);
}
$root = realpath(__DIR__ . '/frontend');
$file = realpath($root . $path);
if ($file !== false && is_dir($file)) {
    $file = realpath($file . '/index.html');
}
if ($file === false || !is_file($file) || strncmp($file, $root . DIRECTORY_SEPARATOR, strlen($root) + 1) !== 0) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found';
    return true;
}

$types = [
    'html' => 'text/html; charset=utf-8',
    'js'   => 'text/javascript; charset=utf-8',
    'css'  => 'text/css; charset=utf-8',
    'png'  => 'image/png',
    'svg'  => 'image/svg+xml',
    'ico'  => 'image/x-icon',
];
header('Content-Type: ' . ($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-cache');
if (substr($file, -5) === '.html') {
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'");
}
readfile($file);
return true;
