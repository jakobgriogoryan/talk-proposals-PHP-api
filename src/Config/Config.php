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
        $this->config = [
            'app' => [
                'name' => $_ENV['APP_NAME'] ?? 'Talk Proposals',
                'env' => $_ENV['APP_ENV'] ?? 'local',
                'debug' => filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'key' => $_ENV['APP_KEY'] ?? '',
            ],
            'database' => [
                'connection' => $_ENV['DB_CONNECTION'] ?? 'mysql',
                'host' => $_ENV['DB_HOST'] ?? '127.0.0.1',
                'port' => (int) ($_ENV['DB_PORT'] ?? 3306),
                'database' => $_ENV['DB_DATABASE'] ?? 'talk_proposals',
                'username' => $_ENV['DB_USERNAME'] ?? 'root',
                'password' => $_ENV['DB_PASSWORD'] ?? '',
            ],
            'session' => [
                'driver' => $_ENV['SESSION_DRIVER'] ?? 'database',
                'lifetime' => (int) ($_ENV['SESSION_LIFETIME'] ?? 120),
                'cookie' => $_ENV['SESSION_COOKIE'] ?? 'talk-proposals-session',
                'path' => $_ENV['SESSION_PATH'] ?? '/',
                'domain' => $_ENV['SESSION_DOMAIN'] ?? null,
                'secure' => $_ENV['SESSION_SECURE_COOKIE'] === 'true',
                'http_only' => filter_var($_ENV['SESSION_HTTP_ONLY'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'same_site' => $_ENV['SESSION_SAME_SITE'] ?? 'lax',
            ],
            'cache' => [
                'driver' => $_ENV['CACHE_DRIVER'] ?? 'file',
                'redis' => [
                    'host' => $_ENV['REDIS_HOST'] ?? '127.0.0.1',
                    'password' => $_ENV['REDIS_PASSWORD'] ?? null,
                    'port' => (int) ($_ENV['REDIS_PORT'] ?? 6379),
                ],
            ],
            'queue' => [
                'connection' => $_ENV['QUEUE_CONNECTION'] ?? 'database',
            ],
            'pusher' => [
                'app_id' => $_ENV['PUSHER_APP_ID'] ?? '',
                'app_key' => $_ENV['PUSHER_APP_KEY'] ?? '',
                'app_secret' => $_ENV['PUSHER_APP_SECRET'] ?? '',
                'cluster' => $_ENV['PUSHER_APP_CLUSTER'] ?? 'mt1',
                'host' => $_ENV['PUSHER_HOST'] ?? null,
                'port' => (int) ($_ENV['PUSHER_PORT'] ?? 443),
                'scheme' => $_ENV['PUSHER_SCHEME'] ?? 'https',
            ],
            'algolia' => [
                'app_id' => $_ENV['ALGOLIA_APP_ID'] ?? '',
                'secret' => $_ENV['ALGOLIA_SECRET'] ?? '',
                'search_key' => $_ENV['ALGOLIA_SEARCH_KEY'] ?? '',
            ],
            'mail' => [
                'mailer' => $_ENV['MAIL_MAILER'] ?? 'smtp',
                'host' => $_ENV['MAIL_HOST'] ?? 'smtp.mailtrap.io',
                'port' => (int) ($_ENV['MAIL_PORT'] ?? 2525),
                'username' => $_ENV['MAIL_USERNAME'] ?? '',
                'password' => $_ENV['MAIL_PASSWORD'] ?? '',
                'encryption' => $_ENV['MAIL_ENCRYPTION'] ?? 'tls',
                'from_address' => $_ENV['MAIL_FROM_ADDRESS'] ?? 'noreply@talkproposals.local',
                'from_name' => $_ENV['MAIL_FROM_NAME'] ?? 'Talk Proposals',
            ],
            'rate_limit' => [
                'auth_attempts' => (int) ($_ENV['RATE_LIMIT_AUTH_ATTEMPTS'] ?? 5),
                'auth_decay_minutes' => (int) ($_ENV['RATE_LIMIT_AUTH_DECAY_MINUTES'] ?? 1),
                'proposals_per_hour' => (int) ($_ENV['RATE_LIMIT_PROPOSALS_PER_HOUR'] ?? 10),
                'proposals_decay_minutes' => (int) ($_ENV['RATE_LIMIT_PROPOSALS_DECAY_MINUTES'] ?? 60),
                'uploads_per_hour_user' => (int) ($_ENV['RATE_LIMIT_UPLOADS_PER_HOUR_USER'] ?? 20),
                'uploads_per_hour_ip' => (int) ($_ENV['RATE_LIMIT_UPLOADS_PER_HOUR_IP'] ?? 5),
                'uploads_decay_minutes' => (int) ($_ENV['RATE_LIMIT_UPLOADS_DECAY_MINUTES'] ?? 60),
            ],
            'file_storage' => [
                'quota_per_user_mb' => (int) ($_ENV['FILE_STORAGE_QUOTA_PER_USER_MB'] ?? 100),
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
