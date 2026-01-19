<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;
use Tests\Fakes\FakeBroadcaster;

class BroadcastingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        
        // Inject fake broadcaster
        $fakeBroadcaster = new FakeBroadcaster();
        $this->app->setBroadcaster($fakeBroadcaster);
    }

    public function test_when_proposal_created_broadcaster_called_with_correct_channels_and_event(): void
    {
        $speaker = $this->createUser(['role' => 'speaker']);
        $this->loginAs($speaker);
        $token = $this->getCsrfToken();

        $response = $this->client->post('/api/proposals', [
            'title' => 'Test Proposal',
            'description' => 'Test Description',
        ], [
            'X-XSRF-TOKEN: ' . urlencode($token),
        ]);

        $response->assertStatus(201);

        /** @var FakeBroadcaster $broadcaster */
        $broadcaster = $this->app->getBroadcaster();
        
        $this->assertInstanceOf(FakeBroadcaster::class, $broadcaster);
        $this->assertTrue($broadcaster->hasBroadcast('.proposal.submitted'));

        $lastBroadcast = $broadcaster->getLastBroadcast();
        $this->assertNotNull($lastBroadcast);
        
        // Verify channels
        $this->assertContains('private-proposals', $lastBroadcast['channels']);
        $this->assertStringContainsString('private-user.' . $speaker['id'], implode(',', $lastBroadcast['channels']));

        // Verify event name
        $this->assertEquals('.proposal.submitted', $lastBroadcast['event']);

        // Verify payload has proposal data
        $this->assertArrayHasKey('proposal', $lastBroadcast['data']);
        $this->assertEquals('Test Proposal', $lastBroadcast['data']['proposal']['title']);
    }

    public function test_when_review_created_proposal_reviewed_broadcast_emitted(): void
    {
        $reviewer = $this->createUser(['role' => 'reviewer']);
        $proposal = $this->createProposal();

        $this->loginAs($reviewer);
        $token = $this->getCsrfToken();

        /** @var FakeBroadcaster $broadcaster */
        $broadcaster = $this->app->getBroadcaster();
        $broadcaster->clear();

        $response = $this->client->post("/api/proposals/{$proposal['id']}/reviews", [
            'rating' => 5,
            'comment' => 'Great proposal',
        ], [
            'X-XSRF-TOKEN: ' . urlencode($token),
        ]);

        $response->assertStatus(201);

        $this->assertTrue($broadcaster->hasBroadcast('.proposal.reviewed'));

        $lastBroadcast = $broadcaster->getLastBroadcast();
        $this->assertNotNull($lastBroadcast);
        $this->assertEquals('.proposal.reviewed', $lastBroadcast['event']);
    }

    public function test_when_status_changes_proposal_status_changed_broadcast_emitted(): void
    {
        $admin = $this->createUser(['role' => 'admin']);
        $proposal = $this->createProposal(['status' => 'pending']);

        $this->loginAs($admin);
        $token = $this->getCsrfToken();

        /** @var FakeBroadcaster $broadcaster */
        $broadcaster = $this->app->getBroadcaster();
        $broadcaster->clear();

        $response = $this->client->patch("/api/admin/proposals/{$proposal['id']}/status", [
            'status' => 'approved',
        ], [
            'X-XSRF-TOKEN: ' . urlencode($token),
        ]);

        $response->assertStatus(200);

        $this->assertTrue($broadcaster->hasBroadcast('.ProposalStatusChanged'));

        $lastBroadcast = $broadcaster->getLastBroadcast();
        $this->assertNotNull($lastBroadcast);
        $this->assertEquals('.ProposalStatusChanged', $lastBroadcast['event']);

        // Verify payload has status change info
        $this->assertEquals('approved', $lastBroadcast['data']['new_status']);
        $this->assertEquals('pending', $lastBroadcast['data']['old_status']);
    }

    // ==================== Authorization Tests ====================

    public function test_broadcasting_auth_unauthorized_returns_401(): void
    {
        $response = $this->client->post('/api/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-proposals',
        ]);

        $response->assertStatus(401);
    }

    public function test_broadcasting_auth_missing_params_returns_422(): void
    {
        $user = $this->createUser(['role' => 'speaker']);
        $this->loginAs($user);

        $response = $this->client->post('/api/broadcasting/auth', [
            'socket_id' => '123.456',
            // Missing channel_name
        ]);

        $response->assertStatus(422);
    }

    public function test_broadcasting_auth_proposals_channel_allowed_for_authenticated_users(): void
    {
        $speaker = $this->createUser(['role' => 'speaker']);
        $this->loginAs($speaker);

        $response = $this->client->post('/api/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-proposals',
        ]);

        $response->assertStatus(200);
        $json = $response->json();
        $this->assertArrayHasKey('auth', $json);
    }

    public function test_broadcasting_auth_user_channel_allowed_only_for_owner(): void
    {
        $speaker1 = $this->createUser(['role' => 'speaker', 'email' => 'speaker1@example.com']);
        $speaker2 = $this->createUser(['role' => 'speaker', 'email' => 'speaker2@example.com']);

        // Speaker1 can access own channel
        $this->loginAs($speaker1);
        $response = $this->client->post('/api/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-user.' . $speaker1['id'],
        ]);
        $response->assertStatus(200);

        // Speaker1 cannot access speaker2's channel
        $response = $this->client->post('/api/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-user.' . $speaker2['id'],
        ]);
        $response->assertStatus(403);
    }

    public function test_broadcasting_auth_proposals_id_channel_allowed_for_owner_admin_reviewer(): void
    {
        $speaker = $this->createUser(['role' => 'speaker']);
        $admin = $this->createUser(['role' => 'admin']);
        $reviewer = $this->createUser(['role' => 'reviewer']);
        $otherSpeaker = $this->createUser(['role' => 'speaker', 'email' => 'other@example.com']);

        $proposal = $this->createProposal(['user_id' => $speaker['id']]);

        // Owner can access
        $this->loginAs($speaker);
        $response = $this->client->post('/api/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-proposals.' . $proposal['id'],
        ]);
        $response->assertStatus(200);

        // Admin can access
        $this->loginAs($admin);
        $response = $this->client->post('/api/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-proposals.' . $proposal['id'],
        ]);
        $response->assertStatus(200);

        // Reviewer can access
        $this->loginAs($reviewer);
        $response = $this->client->post('/api/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-proposals.' . $proposal['id'],
        ]);
        $response->assertStatus(200);

        // Other speaker cannot access
        $this->loginAs($otherSpeaker);
        $response = $this->client->post('/api/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-proposals.' . $proposal['id'],
        ]);
        $response->assertStatus(403);
    }

    public function test_broadcasting_auth_invalid_proposal_returns_403(): void
    {
        $user = $this->createUser(['role' => 'speaker']);
        $this->loginAs($user);

        $response = $this->client->post('/api/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-proposals.99999', // Non-existent proposal
        ]);

        $response->assertStatus(403);
    }

    // ==================== Payload Contract Tests ====================

    public function test_proposal_submitted_payload_matches_laravel_contract(): void
    {
        $speaker = $this->createUser(['role' => 'speaker']);
        $this->loginAs($speaker);
        $token = $this->getCsrfToken();

        $response = $this->client->post('/api/proposals', [
            'title' => 'Test Proposal',
            'description' => 'Test Description',
        ], [
            'X-XSRF-TOKEN: ' . urlencode($token),
        ]);

        $response->assertStatus(201);

        /** @var FakeBroadcaster $broadcaster */
        $broadcaster = $this->app->getBroadcaster();
        $lastBroadcast = $broadcaster->getLastBroadcast();

        // Verify payload structure matches Laravel ProposalSubmitted::broadcastWith
        $this->assertArrayHasKey('proposal', $lastBroadcast['data']);
        $this->assertArrayHasKey('message', $lastBroadcast['data']);
        $this->assertArrayHasKey('id', $lastBroadcast['data']['proposal']);
        $this->assertArrayHasKey('title', $lastBroadcast['data']['proposal']);
        $this->assertArrayHasKey('status', $lastBroadcast['data']['proposal']);
        $this->assertArrayHasKey('user', $lastBroadcast['data']['proposal']);
        $this->assertArrayHasKey('id', $lastBroadcast['data']['proposal']['user']);
        $this->assertArrayHasKey('name', $lastBroadcast['data']['proposal']['user']);
    }

    public function test_proposal_reviewed_payload_matches_laravel_contract(): void
    {
        $reviewer = $this->createUser(['role' => 'reviewer']);
        $proposal = $this->createProposal();

        $this->loginAs($reviewer);
        $token = $this->getCsrfToken();

        /** @var FakeBroadcaster $broadcaster */
        $broadcaster = $this->app->getBroadcaster();
        $broadcaster->clear();

        $response = $this->client->post("/api/proposals/{$proposal['id']}/reviews", [
            'rating' => 5,
            'comment' => 'Great proposal',
        ], [
            'X-XSRF-TOKEN: ' . urlencode($token),
        ]);

        $response->assertStatus(201);

        $lastBroadcast = $broadcaster->getLastBroadcast();

        // Verify payload structure matches Laravel ProposalReviewed::broadcastWith
        $this->assertArrayHasKey('proposal', $lastBroadcast['data']);
        $this->assertArrayHasKey('review', $lastBroadcast['data']);
        $this->assertArrayHasKey('message', $lastBroadcast['data']);
        $this->assertArrayHasKey('id', $lastBroadcast['data']['proposal']);
        $this->assertArrayHasKey('title', $lastBroadcast['data']['proposal']);
        $this->assertArrayHasKey('id', $lastBroadcast['data']['review']);
        $this->assertArrayHasKey('rating', $lastBroadcast['data']['review']);
        $this->assertArrayHasKey('reviewer', $lastBroadcast['data']['review']);
        $this->assertArrayHasKey('id', $lastBroadcast['data']['review']['reviewer']);
        $this->assertArrayHasKey('name', $lastBroadcast['data']['review']['reviewer']);
    }

    public function test_proposal_status_changed_payload_matches_laravel_contract(): void
    {
        $admin = $this->createUser(['role' => 'admin']);
        $proposal = $this->createProposal(['status' => 'pending']);

        $this->loginAs($admin);
        $token = $this->getCsrfToken();

        /** @var FakeBroadcaster $broadcaster */
        $broadcaster = $this->app->getBroadcaster();
        $broadcaster->clear();

        $response = $this->client->patch("/api/admin/proposals/{$proposal['id']}/status", [
            'status' => 'approved',
        ], [
            'X-XSRF-TOKEN: ' . urlencode($token),
        ]);

        $response->assertStatus(200);

        $lastBroadcast = $broadcaster->getLastBroadcast();

        // Verify payload structure matches Laravel ProposalStatusChanged::broadcastWith
        $this->assertArrayHasKey('proposal_id', $lastBroadcast['data']);
        $this->assertArrayHasKey('new_status', $lastBroadcast['data']);
        $this->assertArrayHasKey('old_status', $lastBroadcast['data']);
        $this->assertArrayHasKey('proposal', $lastBroadcast['data']);
        $this->assertArrayHasKey('message', $lastBroadcast['data']);
        $this->assertEquals('approved', $lastBroadcast['data']['new_status']);
        $this->assertEquals('pending', $lastBroadcast['data']['old_status']);
    }

    public function test_broadcasting_failure_does_not_break_http_response(): void
    {
        // Create a broadcaster that extends Broadcaster directly (not FakeBroadcaster)
        // This tests that safeBroadcast's try/catch prevents exceptions from breaking HTTP responses
        $failingBroadcaster = new class extends \App\Broadcasting\Broadcaster {
            public function __construct()
            {
                // Don't call parent - we don't need Pusher config
            }
            
            public function broadcast(array $channels, string $event, array $data, array $context = []): void
            {
                // Throw exception to simulate Pusher failure in broadcast()
                // safeBroadcast() should catch this in its try/catch and not propagate it
                throw new \RuntimeException('Pusher connection failed');
            }
        };

        // Replace with failing broadcaster
        // Since safeBroadcast() (from parent Broadcaster) has try/catch, it should catch and not break response
        $this->app->setBroadcaster($failingBroadcaster);

        $speaker = $this->createUser(['role' => 'speaker']);
        $this->loginAs($speaker);
        $token = $this->getCsrfToken();

        // This should still succeed even if broadcasting fails
        $response = $this->client->post('/api/proposals', [
            'title' => 'Test Proposal',
            'description' => 'Test Description',
        ], [
            'X-XSRF-TOKEN: ' . urlencode($token),
        ]);

        // HTTP response should still be successful (broadcasting errors are non-blocking)
        $response->assertStatus(201);
    }
}
