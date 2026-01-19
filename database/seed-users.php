<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Bootstrap\App;
use App\Repositories\UserRepository;

$app = App::getInstance();
$db = $app->getDatabase();

echo "Seeding users...\n";

$db->beginTransaction();

try {
    $userRepo = new UserRepository($db);

    // Create admin if not exists
    $adminEmail = 'admin@talkproposals.local';
    $existingAdmin = $userRepo->findByEmail($adminEmail);
    if (!$existingAdmin) {
        $userRepo->create([
            'name' => 'Admin User',
            'email' => $adminEmail,
            'password' => password_hash('admin123', PASSWORD_BCRYPT),
            'role' => 'admin',
        ]);
        echo "  Created admin: $adminEmail (password: admin123)\n";
    } else {
        echo "  Admin already exists: $adminEmail\n";
    }

    // Create speakers
    echo "\nCreating speakers...\n";
    $speakers = [];
    for ($i = 1; $i <= 10; $i++) {
        $email = "speaker{$i}@example.com";
        $existing = $userRepo->findByEmail($email);
        if ($existing) {
            $speakers[] = $existing;
            echo "  Speaker already exists: $email\n";
        } else {
            $speakers[] = $userRepo->create([
                'name' => "Speaker $i",
                'email' => $email,
                'password' => password_hash('password123', PASSWORD_BCRYPT),
                'role' => 'speaker',
            ]);
            echo "  Created speaker: $email (password: password123)\n";
        }
    }

    // Create reviewers
    echo "\nCreating reviewers...\n";
    $reviewers = [];
    for ($i = 1; $i <= 5; $i++) {
        $email = "reviewer{$i}@example.com";
        $existing = $userRepo->findByEmail($email);
        if ($existing) {
            $reviewers[] = $existing;
            echo "  Reviewer already exists: $email\n";
        } else {
            $reviewers[] = $userRepo->create([
                'name' => "Reviewer $i",
                'email' => $email,
                'password' => password_hash('password123', PASSWORD_BCRYPT),
                'role' => 'reviewer',
            ]);
            echo "  Created reviewer: $email (password: password123)\n";
        }
    }

    $db->commit();
    
    echo "\n✅ Users seeded successfully!\n";
    echo "Total: 1 admin, " . count($speakers) . " speakers, " . count($reviewers) . " reviewers\n";

} catch (\Exception $e) {
    $db->rollBack();
    echo "❌ Error seeding users: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
