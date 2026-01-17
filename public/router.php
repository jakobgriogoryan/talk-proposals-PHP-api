<?php

declare(strict_types=1);

// Router script for PHP built-in server
// Use: php -S localhost:8000 router.php

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// Serve static files if they exist
// Check multiple paths for nested assets structure
$staticFiles = [
    __DIR__ . $uri,                              // Direct path
    __DIR__ . '/assets' . $uri,                  // For /assets/file -> assets/assets/file
];

// Special handling for /assets/* requests - check nested assets/assets/ folder
// When requesting /assets/file.js, check public/assets/assets/file.js
if (str_starts_with($uri, '/assets/')) {
    $filePart = substr($uri, 7); // Remove '/assets' prefix, leaves '/file.js'
    $nestedPath = __DIR__ . '/assets/assets' . $filePart;
    array_unshift($staticFiles, $nestedPath);
}

foreach ($staticFiles as $file) {
    if ($file !== __DIR__ . '/' && file_exists($file) && is_file($file)) {
        // Set MIME type
        $extension = pathinfo($file, PATHINFO_EXTENSION);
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
        
        // Serve the file directly
        readfile($file);
        exit;
    }
}

// Route everything else to index.php
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/index.php';
