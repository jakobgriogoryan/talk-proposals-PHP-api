<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Bootstrap\App;

$app = App::getInstance();
$db = $app->getDatabase();

$migrationsDir = __DIR__ . '/migrations';
$files = glob($migrationsDir . '/*.php');
sort($files);

foreach ($files as $file) {
    $migration = require $file;
    $basename = basename($file, '.php');
    
    echo "Running migration: $basename\n";
    
    try {
        $db->query($migration['up']);
        echo "  ✓ Success\n";
    } catch (Exception $e) {
        echo "  ✗ Error: " . $e->getMessage() . "\n";
        exit(1);
    }
}

echo "\nAll migrations completed successfully!\n";
