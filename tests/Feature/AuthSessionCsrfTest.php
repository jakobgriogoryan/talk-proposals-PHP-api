<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class AuthSessionCsrfTest extends TestCase
{
    public function test_register_auto_authenticates(): void
    {
        $response = $this->client->post('/api/register', [
            'name' => 'New User',
            'email' => 'new@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'speaker',
        ]);

        $response->assertStatus(201);
        
        // Session cookie should be set (session is automatically captured by TestHttpClient)
        $sessionCookie = $response->getCookie('talk-proposals-session');
        $this->assertNotNull($sessionCookie);

        // Should be able to access authenticated endpoint (cookie is already set by TestHttpClient)
        $userResponse = $this->client->get('/api/user');
        $userResponse->assertStatus(200);
        
        $userJson = $userResponse->json();
        $this->assertEquals('new@example.com', $userJson['data']['user']['email']);
    }

    public function test_login_regenerates_session_id(): void
    {
        $user = $this->createUser();

        // Get initial session (from register or any request)
        $initialSessionId = $this->app->getSession()->getId();

        $response = $this->client->post('/api/login', [
            'email' => $user['email'],
            'password' => 'password123',
        ]);

        $response->assertStatus(200);
        
        // Session ID should have changed after login
        $newSessionId = $this->app->getSession()->getId();
        $this->assertNotEquals($initialSessionId, $newSessionId);
    }

    public function test_csrf_cookie_endpoint_sets_xsrf_token(): void
    {
        $response = $this->client->get('/sanctum/csrf-cookie');
        
        $response->assertStatus(204);
        
        $token = $response->getCookie('XSRF-TOKEN');
        $this->assertNotNull($token);
        $this->assertNotEmpty($token);
    }

    public function test_post_without_csrf_returns_419(): void
    {
        $user = $this->createUser();
        $this->loginAs($user);

        $response = $this->client->post('/api/tags', [
            'name' => 'Test Tag',
        ]);

        $response->assertStatus(419);
        $json = $response->json();
        $this->assertEquals('error', $json['status']);
        $this->assertStringContainsString('CSRF', $json['message']);
    }

    public function test_post_with_valid_csrf_succeeds(): void
    {
        $user = $this->createUser();
        $this->loginAs($user);

        $token = $this->getCsrfToken();
        
        $response = $this->client->post('/api/tags', [
            'name' => 'Test Tag',
        ], [
            'X-XSRF-TOKEN: ' . urlencode($token),
        ]);

        // Should succeed (201 or 200 depending on implementation)
        $this->assertContains($response->getStatus(), [200, 201]);
    }

    public function test_delete_without_csrf_returns_419(): void
    {
        $user = $this->createUser();
        $proposal = $this->createProposal(['user_id' => $user['id']]);
        $this->loginAs($user);

        $response = $this->client->delete("/api/proposals/{$proposal['id']}");
        $response->assertStatus(419);
    }
}
