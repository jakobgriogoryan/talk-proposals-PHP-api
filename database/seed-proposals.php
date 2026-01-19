<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Bootstrap\App;
use App\Repositories\ProposalRepository;
use App\Repositories\UserRepository;
use App\Repositories\TagRepository;

$app = App::getInstance();
$db = $app->getDatabase();

// Get count from command line argument (default: 50)
$count = isset($argv[1]) && is_numeric($argv[1]) ? (int)$argv[1] : 50;

echo "Seeding $count proposals...\n";

$db->beginTransaction();

try {
    $userRepo = new UserRepository($db);
    $proposalRepo = new ProposalRepository($db);
    $tagRepo = new TagRepository($db);

    // Get or create speakers (if they don't exist, create some)
    $speakers = [];
    for ($i = 1; $i <= 10; $i++) {
        $email = "speaker{$i}@example.com";
        $existing = $userRepo->findByEmail($email);
        if ($existing) {
            $speakers[] = $existing;
        } else {
            $speakers[] = $userRepo->create([
                'name' => "Speaker $i",
                'email' => $email,
                'password' => password_hash('password123', PASSWORD_BCRYPT),
                'role' => 'speaker',
            ]);
        }
    }

    // Get all tags (use large perPage to get all tags)
    $tagsResult = $tagRepo->all(1000, 1);
    $allTags = $tagsResult['data'] ?? [];
    
    if (empty($allTags)) {
        // Create default tags if none exist
        $tagNames = ['Laravel', 'PHP', 'Vue.js', 'JavaScript', 'API Design', 'Testing', 'DevOps', 'Frontend', 'Backend', 'Database'];
        foreach ($tagNames as $tagName) {
            $tagRepo->firstOrCreate($tagName);
        }
        // Fetch again after creating
        $tagsResult = $tagRepo->all(1000, 1);
        $allTags = $tagsResult['data'] ?? [];
    }

    $statuses = ['pending', 'approved', 'rejected'];
    
    // Proposal title templates for variety
    $titleTemplates = [
        'Advanced %s Patterns',
        'Mastering %s Development',
        '%s Best Practices',
        'Introduction to %s',
        'Deep Dive into %s',
        '%s for Beginners',
        'Professional %s Development',
        '%s Architecture Patterns',
        'Modern %s Techniques',
        'Building with %s',
        '%s Performance Optimization',
        '%s Security Essentials',
        '%s Testing Strategies',
        '%s Deployment Guide',
        'Advanced %s Concepts',
        'Getting Started with %s',
        '%s for Production',
        '%s Troubleshooting Guide',
        '%s Integration Patterns',
        '%s Advanced Topics',
    ];

    $topics = ['Laravel', 'PHP', 'Vue.js', 'JavaScript', 'API Design', 'Testing', 'DevOps', 'Frontend', 'Backend', 'Database', 'REST', 'GraphQL', 'Microservices', 'Docker', 'Kubernetes', 'CI/CD', 'React', 'TypeScript', 'Python', 'Node.js'];

    $descriptions = [
        "This comprehensive talk covers key concepts and practical implementations.",
        "We'll explore advanced techniques and real-world examples.",
        "Perfect for developers looking to enhance their skills.",
        "Learn industry best practices and proven strategies.",
        "Join us for an in-depth discussion on modern approaches.",
        "A practical guide to building production-ready applications.",
        "Discover powerful tools and frameworks that make development easier.",
        "From basics to advanced topics, we cover it all.",
        "Hands-on examples and code walkthroughs included.",
        "Real-world case studies and lessons learned.",
    ];

    $created = 0;
    for ($i = 0; $i < $count; $i++) {
        // Random speaker
        $speaker = $speakers[array_rand($speakers)];
        
        // Random status (weighted: more pending/approved than rejected)
        $statusWeights = ['pending' => 40, 'approved' => 40, 'rejected' => 20];
        $rand = rand(1, 100);
        $status = 'pending';
        $cumulative = 0;
        foreach ($statusWeights as $s => $weight) {
            $cumulative += $weight;
            if ($rand <= $cumulative) {
                $status = $s;
                break;
            }
        }

        // Generate varied title
        $template = $titleTemplates[array_rand($titleTemplates)];
        $topic = $topics[array_rand($topics)];
        $title = sprintf($template, $topic);
        
        // Add number to avoid exact duplicates
        if ($i > 0) {
            $title .= " ($i)";
        }

        // Random description
        $description = $descriptions[array_rand($descriptions)] . " " . 
                      $descriptions[array_rand($descriptions)];

        // Random tags (2-5 tags)
        $numTags = rand(2, min(5, count($allTags)));
        $selectedTags = array_rand($allTags, $numTags);
        if (!is_array($selectedTags)) {
            $selectedTags = [$selectedTags];
        }
        $tagNames = [];
        foreach ($selectedTags as $index) {
            $tagNames[] = $allTags[$index]->name;
        }

        $proposalRepo->create([
            'user_id' => $speaker->id,
            'title' => $title,
            'description' => $description,
            'status' => $status,
            'tags' => $tagNames,
        ]);

        $created++;
        
        if ($created % 10 === 0) {
            echo "  Created $created proposals...\n";
        }
    }

    $db->commit();
    
    echo "\n✅ Successfully created $created proposals!\n";
    echo "Status distribution: Random (weighted: ~40% pending, ~40% approved, ~20% rejected)\n";

} catch (\Exception $e) {
    $db->rollBack();
    echo "❌ Error seeding proposals: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
