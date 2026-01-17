<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Bootstrap\App;

$app = App::getInstance();
$db = $app->getDatabase();

// Create admin user
$password = password_hash('admin123', PASSWORD_BCRYPT);
$db->query(
    "INSERT INTO users (name, email, password, role, created_at, updated_at) 
     VALUES (?, ?, ?, 'admin', NOW(), NOW())
     ON DUPLICATE KEY UPDATE email = email",
    ['Admin User', 'admin@talkproposals.local', $password]
);

echo "Admin user seeded: admin@talkproposals.local / admin123\n";
