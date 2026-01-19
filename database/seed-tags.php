<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Bootstrap\App;
use App\Repositories\TagRepository;

$app = App::getInstance();
$db = $app->getDatabase();

echo "Seeding tags...\n";

$db->beginTransaction();

try {
    $tagRepo = new TagRepository($db);

    $tagNames = [
        'Laravel', 'PHP', 'Vue.js', 'JavaScript', 'TypeScript',
        'React', 'Node.js', 'API Design', 'REST', 'GraphQL',
        'Testing', 'PHPUnit', 'Jest', 'E2E Testing',
        'DevOps', 'Docker', 'Kubernetes', 'CI/CD', 'GitHub Actions',
        'Frontend', 'Backend', 'Full-Stack',
        'Database', 'MySQL', 'PostgreSQL', 'Redis',
        'Security', 'Authentication', 'Authorization',
        'Performance', 'Optimization', 'Caching',
        'Architecture', 'Design Patterns', 'SOLID',
        'Microservices', 'Serverless', 'Cloud',
        'Agile', 'Scrum', 'Project Management',
        'Machine Learning', 'AI', 'Data Science',
    ];

    $created = 0;
    $existing = 0;

    foreach ($tagNames as $tagName) {
        $existingTag = $tagRepo->findByName($tagName);
        if ($existingTag) {
            $existing++;
        } else {
            $tagRepo->firstOrCreate($tagName);
            $created++;
            echo "  Created tag: $tagName\n";
        }
    }

    $db->commit();
    
    echo "\n✅ Tags seeded successfully!\n";
    echo "Created: $created, Already existed: $existing\n";

} catch (\Exception $e) {
    $db->rollBack();
    echo "❌ Error seeding tags: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
