<?php

declare(strict_types=1);

namespace Tests;

use App\Bootstrap\App;
use App\Database\Database;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;
use PDO;

abstract class TestCase extends PHPUnitTestCase
{
    protected App $app;
    protected Database $db;
    protected TestHttpClient $client;

    protected function setUp(): void
    {
        // Clear any existing cookies
        $_COOKIE = [];
        
        App::reset();
        $this->app = App::getInstance();
        $this->db = $this->app->getDatabase();
        
        $this->runMigrations();
        $this->db->query('SET FOREIGN_KEY_CHECKS = 0');
        $this->truncateTables();
        $this->db->query('SET FOREIGN_KEY_CHECKS = 1');
        
        // Clear cache if flush method exists (file/redis drivers)
        $cache = $this->app->getCache();
        if (method_exists($cache, 'flush')) {
            $cache->flush();
        } else {
            // For array driver (testing), clear rate limit keys manually
            // Rate limit keys pattern: rate_limit:*
            $this->clearRateLimitCache($cache);
        }
        
        $this->app->getSession()->destroy();
        
        $this->client = new TestHttpClient($this->app);
    }
    
    private function clearRateLimitCache($cache): void
    {
        // Clear rate limit cache to prevent accumulation across tests
        // For array driver (used in tests), we can't iterate keys, but cache is in-memory
        // so it will be cleared when CacheManager is recreated
        // For file/redis drivers, flush() should handle this
        // This method exists for potential future improvements
    }

    protected function tearDown(): void
    {
        $cache = $this->app->getCache();
        if (method_exists($cache, 'flush')) {
            $cache->flush();
        }
        $this->app->getSession()->destroy();
    }

    private function runMigrations(): void
    {
        $migrationsPath = BASE_PATH . '/database/migrations';
        $files = glob($migrationsPath . '/*.php');
        sort($files);

        foreach ($files as $file) {
            $migration = require $file;
            $sql = $migration['up'] ?? '';
            if ($sql) {
                $this->db->query($sql);
            }
        }
    }

    private function truncateTables(): void
    {
        $tables = [
            'failed_jobs',
            'jobs',
            'reviews',
            'proposal_tag',
            'proposals',
            'tags',
            'sessions',
            'users',
        ];

        foreach ($tables as $table) {
            try {
                $this->db->query("TRUNCATE TABLE `{$table}`");
            } catch (\Exception $e) {
                // Table might not exist yet, ignore
            }
        }
    }

    protected function createUser(array $attributes = []): array
    {
        static $counter = 0;
        $counter++;
        
        $data = array_merge([
            'name' => 'Test User ' . $counter,
            'email' => 'test' . $counter . '@example.com',
            'password' => password_hash('password123', PASSWORD_BCRYPT),
            'role' => 'speaker',
        ], $attributes);

        $stmt = $this->db->query(
            'INSERT INTO users (name, email, password, role, created_at, updated_at) 
             VALUES (?, ?, ?, ?, NOW(), NOW())',
            [$data['name'], $data['email'], $data['password'], $data['role']]
        );

        $id = (int)$this->db->getPdo()->lastInsertId();

        return array_merge($data, ['id' => $id]);
    }

    protected function createProposal(array $attributes = []): array
    {
        // Ensure user_id is set
        if (!isset($attributes['user_id'])) {
            $user = $this->createUser(['email' => 'proposal_user_' . uniqid() . '@test.com']);
            $attributes['user_id'] = $user['id'];
        }
        // Note: We skip user existence check in tests - foreign key constraints will catch invalid user_id

        $data = array_merge([
            'user_id' => $attributes['user_id'],
            'title' => 'Test Proposal',
            'description' => 'Test Description',
            'status' => 'pending',
        ], $attributes);

        $stmt = $this->db->query(
            'INSERT INTO proposals (user_id, title, description, status, created_at, updated_at) 
             VALUES (?, ?, ?, ?, NOW(), NOW())',
            [$data['user_id'], $data['title'], $data['description'], $data['status']]
        );

        $id = (int)$this->db->getPdo()->lastInsertId();

        return array_merge($data, ['id' => $id]);
    }

    protected function createReview(array $attributes = []): array
    {
        if (!isset($attributes['proposal_id'])) {
            $proposal = $this->createProposal();
            $attributes['proposal_id'] = $proposal['id'];
        }
        if (!isset($attributes['reviewer_id'])) {
            $reviewer = $this->createUser(['role' => 'reviewer']);
            $attributes['reviewer_id'] = $reviewer['id'];
        }

        $data = array_merge([
            'proposal_id' => $attributes['proposal_id'],
            'reviewer_id' => $attributes['reviewer_id'],
            'rating' => 5,
            'comment' => 'Great proposal',
        ], $attributes);

        $stmt = $this->db->query(
            'INSERT INTO reviews (proposal_id, reviewer_id, rating, comment, created_at, updated_at) 
             VALUES (?, ?, ?, ?, NOW(), NOW())',
            [$data['proposal_id'], $data['reviewer_id'], $data['rating'], $data['comment']]
        );

        $id = (int)$this->db->getPdo()->lastInsertId();

        return array_merge($data, ['id' => $id]);
    }

    protected function assertResponseShape(array $response, string $status, ?string $message = null): void
    {
        $this->assertIsArray($response);
        $this->assertArrayHasKey('status', $response);
        $this->assertEquals($status, $response['status']);
        
        if ($message !== null) {
            $this->assertArrayHasKey('message', $response);
            $this->assertEquals($message, $response['message']);
        }
    }

    protected function assertValidationErrors(array $response): void
    {
        $this->assertArrayHasKey('message', $response);
        $this->assertEquals('The given data was invalid.', $response['message']);
        $this->assertArrayHasKey('errors', $response);
        $this->assertIsArray($response['errors']);
    }

    protected function loginAs(array $user): void
    {
        // Make login request - TestHttpClient automatically captures session cookie
        $response = $this->client->post('/api/login', [
            'email' => $user['email'],
            'password' => 'password123',
        ]);
        
        // Verify login succeeded
        if ($response->getStatus() !== 200) {
            throw new \RuntimeException('Login failed: ' . json_encode($response->json()));
        }
        
        // Session cookie is automatically captured by TestHttpClient
        // No need to manually set it - it's already in $this->client->cookies
    }

    protected function getCsrfToken(): string
    {
        $response = $this->client->get('/sanctum/csrf-cookie');
        $token = $response->getCookie('XSRF-TOKEN');
        if (!$token) {
            throw new \RuntimeException('CSRF token not found in cookie');
        }
        return urldecode($token);
    }
}
