<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class InvariantsTest extends TestCase
{
    public function test_duplicate_review_blocked_with_422_and_exact_message(): void
    {
        $speaker = $this->createUser(['role' => 'speaker']);
        $reviewer = $this->createUser(['role' => 'reviewer', 'email' => 'reviewer@example.com']);
        $proposal = $this->createProposal(['user_id' => $speaker['id']]);

        $this->loginAs($reviewer);
        $token = $this->getCsrfToken();

        // Create first review
        $response1 = $this->client->post("/api/proposals/{$proposal['id']}/reviews", [
            'rating' => 5,
            'comment' => 'First review',
        ], [
            'X-XSRF-TOKEN: ' . urlencode($token),
        ]);

        $response1->assertStatus(201);

        // Attempt duplicate review
        $response2 = $this->client->post("/api/proposals/{$proposal['id']}/reviews", [
            'rating' => 4,
            'comment' => 'Second review',
        ], [
            'X-XSRF-TOKEN: ' . urlencode($token),
        ]);

        $response2->assertStatus(422);
        $json = $response2->json();
        $this->assertEquals('error', $json['status']);
        $this->assertEquals('You have already reviewed this proposal', $json['message']);
    }

    public function test_rating_options_endpoint_returns_exact_values(): void
    {
        $user = $this->createUser();
        $this->loginAs($user);

        $response = $this->client->get('/api/reviews/rating-options');
        $response->assertStatus(200);

        $json = $response->json();
        $ratings = $json['data']['ratings'] ?? [];

        $expectedValues = [1, 2, 3, 4, 5, 10];
        $actualValues = array_column($ratings, 'value');
        
        $this->assertEquals($expectedValues, $actualValues);
        $this->assertCount(6, $ratings);

        // Verify each has a label
        foreach ($ratings as $rating) {
            $this->assertArrayHasKey('value', $rating);
            $this->assertArrayHasKey('label', $rating);
            $this->assertNotEmpty($rating['label']);
        }
    }

    public function test_top_rated_query_constraints(): void
    {
        // Create proposals with different statuses and ratings
        $speaker1 = $this->createUser(['role' => 'speaker', 'email' => 'speaker1@test.com']);
        $speaker2 = $this->createUser(['role' => 'speaker', 'email' => 'speaker2@test.com']);
        $reviewer1 = $this->createUser(['role' => 'reviewer', 'email' => 'reviewer1@test.com']);
        $reviewer2 = $this->createUser(['role' => 'reviewer', 'email' => 'reviewer2@test.com']);

        // Proposal 1: approved, avg 4.5, 2 reviews (should appear)
        $proposal1 = $this->createProposal(['user_id' => $speaker1['id'], 'status' => 'approved']);
        $this->createReview(['proposal_id' => $proposal1['id'], 'reviewer_id' => $reviewer1['id'], 'rating' => 4]);
        $this->createReview(['proposal_id' => $proposal1['id'], 'reviewer_id' => $reviewer2['id'], 'rating' => 5]);

        // Proposal 2: approved, avg 5.0, 2 reviews (should appear, higher than proposal1)
        $proposal2 = $this->createProposal(['user_id' => $speaker2['id'], 'status' => 'approved']);
        $this->createReview(['proposal_id' => $proposal2['id'], 'reviewer_id' => $reviewer1['id'], 'rating' => 5]);
        $this->createReview(['proposal_id' => $proposal2['id'], 'reviewer_id' => $reviewer2['id'], 'rating' => 5]);

        // Proposal 3: pending (should NOT appear)
        $proposal3 = $this->createProposal(['user_id' => $speaker1['id'], 'status' => 'pending']);
        $this->createReview(['proposal_id' => $proposal3['id'], 'reviewer_id' => $reviewer1['id'], 'rating' => 5]);

        // Proposal 4: approved, avg 3.5 (should NOT appear - below 4.0)
        $proposal4 = $this->createProposal(['user_id' => $speaker2['id'], 'status' => 'approved']);
        $this->createReview(['proposal_id' => $proposal4['id'], 'reviewer_id' => $reviewer1['id'], 'rating' => 3]);
        $this->createReview(['proposal_id' => $proposal4['id'], 'reviewer_id' => $reviewer2['id'], 'rating' => 4]);

        // Proposal 5: approved, avg 4.0, 1 review (should appear, same avg as proposal1 but fewer reviews)
        $proposal5 = $this->createProposal(['user_id' => $speaker1['id'], 'status' => 'approved']);
        $this->createReview(['proposal_id' => $proposal5['id'], 'reviewer_id' => $reviewer1['id'], 'rating' => 4]);

        $user = $this->createUser();
        $this->loginAs($user);

        $response = $this->client->get('/api/proposals/top-rated');
        $response->assertStatus(200);

        $json = $response->json();
        $proposals = $json['data']['proposals'] ?? [];

        // Should have 3 proposals: proposal2 (5.0), proposal1 (4.5), proposal5 (4.0)
        $this->assertCount(3, $proposals);

        // Verify ordering: proposal2 first (highest avg), then proposal1, then proposal5
        $this->assertEquals($proposal2['id'], $proposals[0]['id']);
        $this->assertEquals($proposal1['id'], $proposals[1]['id']);
        $this->assertEquals($proposal5['id'], $proposals[2]['id']);

        // Verify all have avg >= 4
        foreach ($proposals as $proposal) {
            $this->assertGreaterThanOrEqual(4.0, $proposal['avg_rating']);
            $this->assertGreaterThan(0, $proposal['reviews_count']);
        }

        // Verify none are pending
        foreach ($proposals as $proposal) {
            $this->assertEquals('approved', $proposal['status']);
        }
    }
}
