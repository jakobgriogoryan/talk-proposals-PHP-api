<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Bootstrap\App;
use App\Repositories\UserRepository;
use App\Repositories\ProposalRepository;
use App\Repositories\TagRepository;
use App\Repositories\ReviewRepository;

$app = App::getInstance();
$db = $app->getDatabase();

echo "Seeding dummy data...\n";

$db->beginTransaction();

try {
    $userRepo = new UserRepository($db);
    $proposalRepo = new ProposalRepository($db);
    $tagRepo = new TagRepository($db);
    $reviewRepo = new ReviewRepository($db);

    // Create dummy users (skip if already exist)
    echo "Creating users...\n";
    $speakers = [];
    for ($i = 1; $i <= 5; $i++) {
        $email = "speaker{$i}@example.com";
        $existing = $userRepo->findByEmail($email);
        if ($existing) {
            $speakers[] = $existing;
            echo "  User already exists: $email\n";
        } else {
            $speakers[] = $userRepo->create([
                'name' => "Speaker $i",
                'email' => $email,
                'password' => password_hash('password123', PASSWORD_BCRYPT),
                'role' => 'speaker',
            ]);
            echo "  Created $email (password: password123)\n";
        }
    }

    $reviewers = [];
    for ($i = 1; $i <= 3; $i++) {
        $email = "reviewer{$i}@example.com";
        $existing = $userRepo->findByEmail($email);
        if ($existing) {
            $reviewers[] = $existing;
            echo "  User already exists: $email\n";
        } else {
            $reviewers[] = $userRepo->create([
                'name' => "Reviewer $i",
                'email' => $email,
                'password' => password_hash('password123', PASSWORD_BCRYPT),
                'role' => 'reviewer',
            ]);
            echo "  Created $email (password: password123)\n";
        }
    }

    // Create tags
    echo "\nCreating tags...\n";
    $tagNames = ['Laravel', 'PHP', 'Vue.js', 'JavaScript', 'API Design', 'Testing', 'DevOps', 'Frontend', 'Backend', 'Database'];
    $tags = [];
    foreach ($tagNames as $tagName) {
        $existing = $tagRepo->findByName($tagName);
        if ($existing) {
            $tags[] = $existing;
            echo "  Tag already exists: $tagName\n";
        } else {
            $tags[] = $tagRepo->firstOrCreate($tagName);
            echo "  Created tag: $tagName\n";
        }
    }

    // Create proposals
    echo "\nCreating proposals...\n";
    $proposalTitles = [
        'Building Modern APIs with Laravel',
        'Vue.js Best Practices',
        'Introduction to PHP 8.2',
        'Database Optimization Techniques',
        'Testing Strategies for Web Applications',
        'DevOps Workflows',
        'RESTful API Design Patterns',
        'Frontend State Management',
        'Microservices Architecture',
        'Security Best Practices',
        'Performance Optimization',
        'CI/CD Pipelines',
    ];

    $proposals = [];
    foreach ($proposalTitles as $index => $title) {
        $statuses = ['pending', 'approved', 'rejected'];
        $status = $statuses[array_rand($statuses)];
        
        // Distribute proposals among speakers
        $speaker = $speakers[$index % count($speakers)];

        $proposals[] = $proposalRepo->create([
            'user_id' => $speaker->id,
            'title' => $title,
            'description' => "This is a comprehensive talk about $title. We'll cover key concepts, best practices, and real-world examples. Perfect for developers looking to expand their knowledge in this area.",
            'status' => $status,
            'tags' => array_slice($tagNames, 0, rand(2, 4)),
        ]);
        echo "  Created proposal: $title (Status: $status, Speaker: {$speaker->email})\n";
    }

    // Create reviews for approved proposals
    echo "\nCreating reviews...\n";
    foreach ($proposals as $proposal) {
        if ($proposal->status === 'approved') {
            // Each approved proposal gets 2-4 reviews
            $reviewCount = rand(2, 4);
            $selectedReviewers = array_rand($reviewers, min($reviewCount, count($reviewers)));
            if (!is_array($selectedReviewers)) {
                $selectedReviewers = [$selectedReviewers];
            }

            foreach ($selectedReviewers as $reviewerIndex) {
                $reviewer = $reviewers[$reviewerIndex];
                $ratings = [3, 4, 5, 10];
                $rating = $ratings[array_rand($ratings)];
                
                $comments = [
                    'Great proposal! Very informative.',
                    'Excellent content, well structured.',
                    'Good topic, would love to attend.',
                    'Outstanding proposal with clear objectives.',
                    'Very relevant and timely topic.',
                    'Well written and comprehensive.',
                ];
                $comment = $comments[array_rand($comments)];

                try {
                    $reviewRepo->create([
                        'proposal_id' => $proposal->id,
                        'reviewer_id' => $reviewer->id,
                        'rating' => $rating,
                        'comment' => $comment,
                    ]);
                    echo "  Created review for '{$proposal->title}' by {$reviewer->email} (Rating: $rating)\n";
                } catch (\Exception $e) {
                    // Skip duplicate reviews
                }
            }
        }
    }

    $db->commit();
    
    echo "\n✅ Dummy data seeded successfully!\n\n";
    echo "Test Accounts:\n";
    echo "==============\n";
    echo "Speakers (password: password123):\n";
    foreach ($speakers as $speaker) {
        echo "  - {$speaker->email}\n";
    }
    echo "\nReviewers (password: password123):\n";
    foreach ($reviewers as $reviewer) {
        echo "  - {$reviewer->email}\n";
    }
    echo "\nAdmin (password: admin123):\n";
    echo "  - admin@talkproposals.local\n";
    echo "\n";

} catch (\Exception $e) {
    $db->rollBack();
    echo "❌ Error seeding dummy data: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
