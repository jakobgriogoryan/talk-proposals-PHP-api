<?php

declare(strict_types=1);

namespace App\Config;

/**
 * Configuration manager.
 */
final class Config
{
    private array $config = [];

    public function __construct()
    {
        $this->loadEnv();
        $this->loadDefaults();
    }

    private function loadEnv(): void
    {
        $envPath = dirname(__DIR__, 2) . '/.env';
        if (!file_exists($envPath)) {
            return;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            if (strpos(trim($line), '#') === 0) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value, ' "\'');
            $_ENV[$key] = $value;
        }
    }

    private function loadDefaults(): void
    {
        // Helper to get env var (checks getenv() first for PHPUnit compatibility, then $_ENV)
        $getEnv = function (string $key, mixed $default = null): mixed {
            $value = getenv($key);
            if ($value !== false) {
                return $value;
            }
            return $_ENV[$key] ?? $default;
        };

        $this->config = [
            'app' => [
                'name' => $getEnv('APP_NAME', 'Talk Proposals'),
                'env' => $getEnv('APP_ENV', 'local'),
                'debug' => filter_var($getEnv('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN),
                'key' => $getEnv('APP_KEY', ''),
            ],
            'database' => [
                'connection' => $getEnv('DB_CONNECTION', 'mysql'),
                'host' => $getEnv('DB_HOST', '127.0.0.1'),
                'port' => (int) $getEnv('DB_PORT', 3306),
                'database' => $getEnv('DB_DATABASE', 'talk_proposals'),
                'username' => $getEnv('DB_USERNAME', 'root'),
                'password' => $getEnv('DB_PASSWORD', ''),
            ],
            'session' => [
                'driver' => $getEnv('SESSION_DRIVER', 'database'),
                'lifetime' => (int) $getEnv('SESSION_LIFETIME', 120),
                'cookie' => $getEnv('SESSION_COOKIE', 'talk-proposals-session'),
                'path' => $getEnv('SESSION_PATH', '/'),
                'domain' => $getEnv('SESSION_DOMAIN', null),
                'secure' => $getEnv('SESSION_SECURE_COOKIE', 'false') === 'true',
                'http_only' => filter_var($getEnv('SESSION_HTTP_ONLY', 'true'), FILTER_VALIDATE_BOOLEAN),
                'same_site' => $getEnv('SESSION_SAME_SITE', 'lax'),
            ],
            'cache' => [
                'driver' => $getEnv('CACHE_DRIVER', 'file'),
                'redis' => [
                    'host' => $getEnv('REDIS_HOST', '127.0.0.1'),
                    'password' => $getEnv('REDIS_PASSWORD', null),
                    'port' => (int) $getEnv('REDIS_PORT', 6379),
                ],
            ],
            'queue' => [
                'connection' => $getEnv('QUEUE_CONNECTION', 'database'),
            ],
            'pusher' => [
                'app_id' => $getEnv('PUSHER_APP_ID', ''),
                'app_key' => $getEnv('PUSHER_APP_KEY', ''),
                'app_secret' => $getEnv('PUSHER_APP_SECRET', ''),
                'cluster' => $getEnv('PUSHER_APP_CLUSTER', 'mt1'),
                'host' => $getEnv('PUSHER_HOST', null),
                'port' => (int) $getEnv('PUSHER_PORT', 443),
                'scheme' => $getEnv('PUSHER_SCHEME', 'https'),
            ],
            'algolia' => [
                'app_id' => $getEnv('ALGOLIA_APP_ID', ''),
                'secret' => $getEnv('ALGOLIA_SECRET', ''),
                'search_key' => $getEnv('ALGOLIA_SEARCH_KEY', ''),
            ],
            'mail' => [
                'mailer' => $getEnv('MAIL_MAILER', 'smtp'),
                'host' => $getEnv('MAIL_HOST', 'smtp.mailtrap.io'),
                'port' => (int) $getEnv('MAIL_PORT', 2525),
                'username' => $getEnv('MAIL_USERNAME', ''),
                'password' => $getEnv('MAIL_PASSWORD', ''),
                'encryption' => $getEnv('MAIL_ENCRYPTION', 'tls'),
                'from_address' => $getEnv('MAIL_FROM_ADDRESS', 'noreply@talkproposals.local'),
                'from_name' => $getEnv('MAIL_FROM_NAME', 'Talk Proposals'),
            ],
            'rate_limit' => [
                'auth_attempts' => (int) $getEnv('RATE_LIMIT_AUTH_ATTEMPTS', 5),
                'auth_decay_minutes' => (int) $getEnv('RATE_LIMIT_AUTH_DECAY_MINUTES', 1),
                'proposals_per_hour' => (int) $getEnv('RATE_LIMIT_PROPOSALS_PER_HOUR', 10),
                'proposals_decay_minutes' => (int) $getEnv('RATE_LIMIT_PROPOSALS_DECAY_MINUTES', 60),
                'uploads_per_hour_user' => (int) $getEnv('RATE_LIMIT_UPLOADS_PER_HOUR_USER', 20),
                'uploads_per_hour_ip' => (int) $getEnv('RATE_LIMIT_UPLOADS_PER_HOUR_IP', 5),
                'uploads_decay_minutes' => (int) $getEnv('RATE_LIMIT_UPLOADS_DECAY_MINUTES', 60),
            ],
            'file_storage' => [
                'quota_per_user_mb' => (int) $getEnv('FILE_STORAGE_QUOTA_PER_USER_MB', 100),
            ],
        ];
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $keys = explode('.', $key);
        $value = $this->config;

        foreach ($keys as $k) {
            if (!isset($value[$k])) {
                return $default;
            }
            $value = $value[$k];
        }

        return $value;
    }

    public function all(): array
    {
        return $this->config;
    }
}
