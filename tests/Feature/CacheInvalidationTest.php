<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;
use App\Helpers\CacheHelper;

class CacheInvalidationTest extends TestCase
{
    public function test_when_review_created_proposal_and_top_rated_cache_invalidated(): void
    {
        $reviewer = $this->createUser(['role' => 'reviewer']);
        $proposal = $this->createProposal(['status' => 'approved']);

        // Warm caches
        $cache = $this->app->getCache();
        $proposalKey = CacheHelper::proposalKey($proposal['id']);
        $topRatedKey = CacheHelper::topRatedKey(10);

        $cache->put($proposalKey, 'cached_proposal_data', 3600);
        $cache->put($topRatedKey, 'cached_top_rated_data', 3600);

        $this->assertNotNull($cache->get($proposalKey));
        $this->assertNotNull($cache->get($topRatedKey));

        // Create review
        $this->loginAs($reviewer);
        $token = $this->getCsrfToken();

        $response = $this->client->post("/api/proposals/{$proposal['id']}/reviews", [
            'rating' => 5,
            'comment' => 'Great',
        ], [
            'X-XSRF-TOKEN: ' . urlencode($token),
        ]);

        $response->assertStatus(201);

        // Verify caches are invalidated (not present)
        $this->assertNull($cache->get($proposalKey));
        $this->assertNull($cache->get($topRatedKey));
    }

    public function test_when_status_changes_proposal_and_top_rated_cache_invalidated(): void
    {
        $admin = $this->createUser(['role' => 'admin']);
        $proposal = $this->createProposal(['status' => 'pending']);

        // Warm caches
        $cache = $this->app->getCache();
        $proposalKey = CacheHelper::proposalKey($proposal['id']);
        $topRatedKey = CacheHelper::topRatedKey(10);

        $cache->put($proposalKey, 'cached_proposal_data', 3600);
        $cache->put($topRatedKey, 'cached_top_rated_data', 3600);

        $this->assertNotNull($cache->get($proposalKey));
        $this->assertNotNull($cache->get($topRatedKey));

        // Change status
        $this->loginAs($admin);
        $token = $this->getCsrfToken();

        $response = $this->client->patch("/api/admin/proposals/{$proposal['id']}/status", [
            'status' => 'approved',
        ], [
            'X-XSRF-TOKEN: ' . urlencode($token),
        ]);

        $response->assertStatus(200);

        // Verify caches are invalidated
        $this->assertNull($cache->get($proposalKey));
        $this->assertNull($cache->get($topRatedKey));
    }
}
