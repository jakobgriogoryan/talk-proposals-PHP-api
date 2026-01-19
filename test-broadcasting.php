<?php

/**
 * Broadcasting Test Script
 * 
 * Tests broadcasting by manually publishing events to channels
 * 
 * Usage: php test-broadcasting.php [channel] [event] [proposal_id]
 * Example: php test-broadcasting.php private-user.2 .ProposalStatusChanged 13
 */

require __DIR__ . '/vendor/autoload.php';

use App\Bootstrap\App;
use App\Broadcasting\Broadcaster;

// Load environment variables
$envFile = __DIR__ . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) {
            continue;
        }
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $value = trim($value, '"\'');
            $_ENV[trim($key)] = $value;
            putenv(trim($key) . '=' . $value);
        }
    }
}

$app = App::getInstance();
$broadcaster = $app->getBroadcaster();

if (!$broadcaster) {
    echo "❌ Broadcasting not configured. Check Pusher credentials in .env\n";
    exit(1);
}

// Parse command line arguments
$channel = $argv[1] ?? 'private-user.2';
$event = $argv[2] ?? '.ProposalStatusChanged';
$proposalId = (int)($argv[3] ?? 13);

echo "=== Broadcasting Test ===\n";
echo "Channel: {$channel}\n";
echo "Event: {$event}\n";
echo "Proposal ID: {$proposalId}\n";
echo str_repeat('-', 50) . "\n";

// Test data matching actual event structure
$testData = [
    'proposal_id' => $proposalId,
    'new_status' => 'approved',
    'old_status' => 'pending',
    'proposal' => [
        'id' => $proposalId,
        'user_id' => 2,
        'title' => 'Test Proposal',
        'description' => 'Test description',
        'file_path' => '/proposals/' . $proposalId . '/download',
        'status' => 'approved',
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
        'user' => [
            'id' => 2,
            'name' => 'Speaker 1',
            'email' => 'speaker1@example.com',
            'role' => 'speaker',
        ],
        'tags' => [],
        'reviews_count' => 0,
    ],
    'message' => "Proposal 'Test Proposal' status changed from pending to approved",
];

echo "Publishing event...\n";

try {
    $broadcaster->safeBroadcast(
        [$channel],
        $event,
        $testData,
        1, // admin user ID
        $proposalId
    );
    
    echo "✅ Event published successfully!\n";
    echo "\nCheck your frontend/browser console to see if the event was received.\n";
    echo "\nIf testing multiple channels, run:\n";
    echo "  php test-broadcasting.php private-user.2 .ProposalStatusChanged 13\n";
    echo "  php test-broadcasting.php private-proposals.13 .ProposalStatusChanged 13\n";
    echo "  php test-broadcasting.php private-proposals .ProposalStatusChanged 13\n";
    
} catch (\Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
