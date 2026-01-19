<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

echo "=== Talk Proposals Seeder ===\n\n";

// Run individual seeders in order
echo "1. Seeding users...\n";
require __DIR__ . '/seed-users.php';
echo "\n";

echo "2. Seeding tags...\n";
require __DIR__ . '/seed-tags.php';
echo "\n";

// Run dummy data seed (includes proposals and reviews)
echo "3. Seeding dummy data...\n";
require __DIR__ . '/seed-dummy.php';

echo "\n=== Seeding Complete ===\n";
echo "All seeders have been executed successfully!\n";
echo "\nTip: Run 'composer db:seed:proposals' to add more proposals for pagination testing.\n";
