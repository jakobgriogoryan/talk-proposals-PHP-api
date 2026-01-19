<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    public function test_speaker_can_only_see_own_proposals(): void
    {
        $speaker1 = $this->createUser(['role' => 'speaker', 'email' => 'speaker1@example.com']);
        $speaker2 = $this->createUser(['role' => 'speaker', 'email' => 'speaker2@example.com']);

        $this->createProposal(['user_id' => $speaker1['id'], 'title' => 'Speaker 1 Proposal']);
        $this->createProposal(['user_id' => $speaker2['id'], 'title' => 'Speaker 2 Proposal']);

        $this->loginAs($speaker1);

        $response = $this->client->get('/api/proposals');
        $response->assertStatus(200);

        $json = $response->json();
        $proposals = $json['data']['proposals'] ?? [];
        
        $this->assertCount(1, $proposals);
        $this->assertEquals('Speaker 1 Proposal', $proposals[0]['title']);
    }

    public function test_speaker_forbidden_to_view_another_speaker_proposal(): void
    {
        $speaker1 = $this->createUser(['role' => 'speaker', 'email' => 'speaker1@example.com']);
        $speaker2 = $this->createUser(['role' => 'speaker', 'email' => 'speaker2@example.com']);

        $proposal = $this->createProposal(['user_id' => $speaker2['id']]);

        $this->loginAs($speaker1);

        $response = $this->client->get("/api/proposals/{$proposal['id']}");
        $response->assertStatus(403);
    }

    public function test_reviewer_can_see_all_proposals_via_review_route(): void
    {
        $speaker1 = $this->createUser(['role' => 'speaker']);
        $speaker2 = $this->createUser(['role' => 'speaker']);
        $reviewer = $this->createUser(['role' => 'reviewer']);

        $this->createProposal(['user_id' => $speaker1['id']]);
        $this->createProposal(['user_id' => $speaker2['id']]);

        $this->loginAs($reviewer);

        $response = $this->client->get('/api/review/proposals');
        $response->assertStatus(200);

        $json = $response->json();
        $proposals = $json['data']['proposals'] ?? [];
        
        $this->assertGreaterThanOrEqual(2, count($proposals));
    }

    public function test_admin_can_update_proposal_status(): void
    {
        $admin = $this->createUser(['role' => 'admin']);
        $proposal = $this->createProposal(['status' => 'pending']);

        $this->loginAs($admin);
        $this->getCsrfToken();

        $response = $this->client->patch("/api/admin/proposals/{$proposal['id']}/status", [
            'status' => 'approved',
        ]);

        $response->assertStatus(200);
        $json = $response->json();
        $this->assertEquals('approved', $json['data']['proposal']['status']);
    }

    public function test_non_admin_cannot_update_proposal_status(): void
    {
        $speaker = $this->createUser(['role' => 'speaker']);
        $proposal = $this->createProposal(['user_id' => $speaker['id']]);

        $this->loginAs($speaker);
        $token = $this->getCsrfToken();

        $response = $this->client->patch("/api/admin/proposals/{$proposal['id']}/status", [
            'status' => 'approved',
        ], [
            'X-XSRF-TOKEN: ' . urlencode($token),
        ]);

        $response->assertStatus(403);
    }

    public function test_download_authorization_owner_allowed(): void
    {
        $speaker = $this->createUser(['role' => 'speaker']);
        $proposal = $this->createProposal(['user_id' => $speaker['id']]);

        $this->loginAs($speaker);

        $response = $this->client->get("/api/proposals/{$proposal['id']}/download");
        // May return 404 if file doesn't exist, but not 403
        $this->assertNotEquals(403, $response->getStatus());
    }

    public function test_download_authorization_reviewer_allowed(): void
    {
        $speaker = $this->createUser(['role' => 'speaker']);
        $reviewer = $this->createUser(['role' => 'reviewer']);
        $proposal = $this->createProposal(['user_id' => $speaker['id']]);

        $this->loginAs($reviewer);

        $response = $this->client->get("/api/proposals/{$proposal['id']}/download");
        // May return 404 if file doesn't exist, but not 403
        $this->assertNotEquals(403, $response->getStatus());
    }

    public function test_download_authorization_other_speaker_denied(): void
    {
        $speaker1 = $this->createUser(['role' => 'speaker']);
        $speaker2 = $this->createUser(['role' => 'speaker']);
        $proposal = $this->createProposal(['user_id' => $speaker1['id']]);

        $this->loginAs($speaker2);

        $response = $this->client->get("/api/proposals/{$proposal['id']}/download");
        $response->assertStatus(403);
    }
}
