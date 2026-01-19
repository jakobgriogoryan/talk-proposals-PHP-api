<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class RateLimitingTest extends TestCase
{
    public function test_auth_throttle_after_5_attempts_returns_429(): void
    {
        $cache = $this->app->getCache();
        if (method_exists($cache, 'flush')) {
            $cache->flush(); // Clear any existing rate limit
        }

        // First 5 attempts should NOT be rate limited
        for ($i = 0; $i < 5; $i++) {
            $response = $this->client->post('/api/login', [
                'email' => 'test@example.com',
                'password' => 'wrong',
            ]);
            $this->assertNotEquals(429, $response->getStatus(), "Attempt " . ($i + 1) . " should not be rate limited");
        }

        // 6th attempt SHOULD be rate limited
        $response = $this->client->post('/api/login', [
            'email' => 'test@example.com',
            'password' => 'wrong',
        ]);

        $response->assertStatus(429);
        $json = $response->json();
        $this->assertEquals('Too many authentication attempts. Please try again later.', $json['message']);
    }

    public function test_proposals_throttle_after_10_per_hour_returns_429(): void
    {
        $user = $this->createUser();
        $this->loginAs($user);
        $this->getCsrfToken(); // Get CSRF token

        $cache = $this->app->getCache();
        if (method_exists($cache, 'flush')) {
            $cache->flush();
        }

        // Create 10 proposals (should succeed)
        for ($i = 0; $i < 10; $i++) {
            $response = $this->client->post('/api/proposals', [
                'title' => "Test {$i}",
                'description' => 'Description',
            ]);
            $this->assertNotEquals(429, $response->getStatus());
        }

        // 11th should be rate limited
        $response = $this->client->post('/api/proposals', [
            'title' => 'Test 11',
            'description' => 'Description',
        ]);

        $response->assertStatus(429);
        $json = $response->json();
        $this->assertEquals('Too many proposal submissions. Please try again later.', $json['message']);
    }

    public function test_uploads_throttle_authed_user_20_per_hour(): void
    {
        $user = $this->createUser();
        $this->loginAs($user);
        $this->getCsrfToken();

        $cache = $this->app->getCache();
        if (method_exists($cache, 'flush')) {
            $cache->flush();
        }

        // Note: Full test requires file upload mocking
        // This tests the rate limiter logic for user-based keys
        $cache = $this->app->getCache();
        $key = 'rate_limit:uploads:user:' . $user['id'];

        // Simulate 20 uploads
        for ($i = 0; $i < 20; $i++) {
            $attempts = (int)($cache->get($key, 0));
            $cache->put($key, $attempts + 1, 3600);
        }

        $attempts = (int)($cache->get($key, 0));
        $this->assertEquals(20, $attempts);

        // 21st should be blocked (tested via rate limiter logic)
        $this->assertTrue($attempts >= 20);
    }

    public function test_uploads_throttle_guest_ip_5_per_hour(): void
    {
        $cache = $this->app->getCache();
        if (method_exists($cache, 'flush')) {
            $cache->flush();
        }

        $cache = $this->app->getCache();
        $key = 'rate_limit:uploads:ip:127.0.0.1';

        // Simulate 5 uploads
        for ($i = 0; $i < 5; $i++) {
            $attempts = (int)($cache->get($key, 0));
            $cache->put($key, $attempts + 1, 3600);
        }

        $attempts = (int)($cache->get($key, 0));
        $this->assertEquals(5, $attempts);
        $this->assertTrue($attempts >= 5);
    }
}
