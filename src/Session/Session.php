<?php

declare(strict_types=1);

namespace App\Session;

use App\Config\Config;
use App\Database\Database;

/**
 * Session manager with database driver support.
 */
final class Session
{
    private array $data = [];
    private bool $started = false;
    private string $id;

    public function __construct(Config $config, Database $db)
    {
        $this->config = $config;
        $this->db = $db;
        $this->id = $this->getCookieId();
    }

    public function start(): void
    {
        if ($this->started) {
            return;
        }

        $driver = $this->config->get('session.driver', 'database');
        
        if ($driver === 'database') {
            $this->loadFromDatabase();
        } else {
            $this->loadFromCookie();
        }

                // Auto-generate CSRF token if missing (for first request)
        if (!isset($this->data['_token'])) {
            $this->data['_token'] = bin2hex(random_bytes(32));
        }

        $this->started = true;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function regenerate(): void
    {
        $this->id = bin2hex(random_bytes(32));
        $this->save();
        $this->setCookie();
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $this->ensureStarted();
        return $this->data[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->ensureStarted();
        $this->data[$key] = $value;
    }

    public function has(string $key): bool
    {
        $this->ensureStarted();
        return isset($this->data[$key]);
    }

    public function remove(string $key): void
    {
        $this->ensureStarted();
        unset($this->data[$key]);
    }

    public function flush(): void
    {
        $this->ensureStarted();
        $this->data = [];
    }

    public function all(): array
    {
        $this->ensureStarted();
        return $this->data;
    }

    public function save(): void
    {
        if (!$this->started) {
            return;
        }

        $driver = $this->config->get('session.driver', 'database');
        
        if ($driver === 'database') {
            $this->saveToDatabase();
        }

        $this->setCookie();
    }

    public function destroy(): void
    {
        $this->flush();
        $driver = $this->config->get('session.driver', 'database');
        
        if ($driver === 'database') {
            $this->db->query('DELETE FROM sessions WHERE id = ?', [$this->id]);
        }

        $this->deleteCookie();
    }

    private function ensureStarted(): void
    {
        if (!$this->started) {
            $this->start();
        }
    }

    private function getCookieId(): string
    {
        $cookieName = $this->config->get('session.cookie', 'talk-proposals-session');
        
        if (isset($_COOKIE[$cookieName])) {
            return $_COOKIE[$cookieName];
        }

        return bin2hex(random_bytes(32));
    }

    private function loadFromDatabase(): void
    {
        $stmt = $this->db->query(
            'SELECT payload, last_activity FROM sessions WHERE id = ?',
            [$this->id]
        );
        
        $row = $stmt->fetch();
        $lifetime = $this->config->get('session.lifetime', 120) * 60;

        if ($row && (time() - (int)$row['last_activity']) < $lifetime) {
            $payload = json_decode($row['payload'], true) ?? [];
            $this->data = $payload;
        } else {
            $this->data = [];
            if ($row) {
                $this->db->query('DELETE FROM sessions WHERE id = ?', [$this->id]);
            }
        }
    }

    private function loadFromCookie(): void
    {
        $cookieName = $this->config->get('session.cookie', 'talk-proposals-session');
        
        if (isset($_COOKIE[$cookieName])) {
            $data = json_decode(base64_decode($_COOKIE[$cookieName]), true) ?? [];
            $this->data = $data;
        }
    }

    private function saveToDatabase(): void
    {
        $payload = json_encode($this->data);
        $lastActivity = time();

        $this->db->query(
            'INSERT INTO sessions (id, user_id, ip_address, user_agent, payload, last_activity) 
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE 
                payload = VALUES(payload),
                last_activity = VALUES(last_activity)',
            [
                $this->id,
                $this->get('user_id'),
                $_SERVER['REMOTE_ADDR'] ?? null,
                $_SERVER['HTTP_USER_AGENT'] ?? null,
                $payload,
                $lastActivity,
            ]
        );
    }

    private function setCookie(): void
    {
        $cookieName = $this->config->get('session.cookie', 'talk-proposals-session');
        $lifetime = $this->config->get('session.lifetime', 120) * 60;
        $path = $this->config->get('session.path', '/');
        $domain = $this->config->get('session.domain');
        $secure = $this->config->get('session.secure', false);
        $httpOnly = $this->config->get('session.http_only', true);
        $sameSite = $this->config->get('session.same_site', 'lax');

        setcookie(
            $cookieName,
            $this->id,
            [
                'expires' => time() + $lifetime,
                'path' => $path,
                'domain' => $domain,
                'secure' => $secure,
                'httponly' => $httpOnly,
                'samesite' => $sameSite,
            ]
        );
    }

    private function deleteCookie(): void
    {
        $cookieName = $this->config->get('session.cookie', 'talk-proposals-session');
        $path = $this->config->get('session.path', '/');
        $domain = $this->config->get('session.domain');
        
        setcookie($cookieName, '', time() - 3600, $path, $domain);
    }

    private Config $config;
    private Database $db;
}
