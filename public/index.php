<?php

declare(strict_types=1);

// Define base path
define('BASE_PATH', dirname(__DIR__));

// Autoload
require_once BASE_PATH . '/vendor/autoload.php';

// Bootstrap application
$app = \App\Bootstrap\App::getInstance();

// Start session
$app->getSession()->start();

// Initialize router and load routes
$router = new \App\Http\Router();
require_once BASE_PATH . '/routes/api.php';
require_once BASE_PATH . '/routes/web.php';

// Create request
$request = new \App\Http\Request();

// Handle CSRF cookie endpoint separately (before API routes)
$path = $request->getPath();
if ($path === '/sanctum/csrf-cookie') {
    $session = $app->getSession();
    $token = bin2hex(random_bytes(32));
    $session->set('_token', $token);
    $session->save();
    
    $cookieName = 'XSRF-TOKEN';
    $cookieValue = urlencode($token);
    setcookie($cookieName, $cookieValue, [
        'expires' => time() + (120 * 60),
        'path' => '/',
        'domain' => $app->getConfig()->get('session.domain'),
        'secure' => $app->getConfig()->get('session.secure', false),
        'httponly' => false,
        'samesite' => $app->getConfig()->get('session.same_site', 'lax'),
    ]);
    
    http_response_code(204);
    exit;
}

// Handle API routes
if (str_starts_with($path, '/api')) {
    $response = $router->dispatch($request);
    $response->send();
    exit;
}

// Serve static files if they exist (JS, CSS, images, etc.)
// Check both /public/path and /public/assets/path (for nested assets folder)
$requestedFile = null;

// First, try direct path
$directPath = BASE_PATH . '/public' . $path;
if (file_exists($directPath) && is_file($directPath)) {
    $requestedFile = $directPath;
}

// If not found and path starts with /assets/, try nested assets/assets/ path
if (!$requestedFile && str_starts_with($path, '/assets/')) {
    $nestedPath = BASE_PATH . '/public/assets' . $path;
    if (file_exists($nestedPath) && is_file($nestedPath)) {
        $requestedFile = $nestedPath;
    }
}

if ($path !== '/' && $requestedFile !== null) {
    // Set appropriate MIME types
    $extension = pathinfo($requestedFile, PATHINFO_EXTENSION);
    $mimeTypes = [
        'js' => 'application/javascript',
        'mjs' => 'application/javascript',
        'css' => 'text/css',
        'html' => 'text/html',
        'json' => 'application/json',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'eot' => 'application/vnd.ms-fontobject',
    ];
    
    $mimeType = $mimeTypes[strtolower($extension)] ?? 'application/octet-stream';
    header('Content-Type: ' . $mimeType);
    
    // Serve the file
    readfile($requestedFile);
    exit;
}

// Serve SPA for all other routes
$spaPath = BASE_PATH . '/public/assets/index.html';
if (file_exists($spaPath)) {
    header('Content-Type: text/html');
    readfile($spaPath);
} else {
    http_response_code(404);
    echo 'SPA not found. Please build the frontend and place it in public/assets/';
}
