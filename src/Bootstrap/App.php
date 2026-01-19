<?php

declare(strict_types=1);

namespace App\Bootstrap;

use App\Config\Config;
use App\Database\Database;
use App\Session\Session;
use App\Cache\CacheManager;
use App\Queue\QueueManager;
use App\Broadcasting\Broadcaster;

/**
 * Application bootstrap and service container.
 */
final class App
{
    private static ?self $instance = null;
    private Config $config;
    private Database $db;
    private Session $session;
    private CacheManager $cache;
    private QueueManager $queue;
    private ?Broadcaster $broadcaster = null;

    private function __construct()
    {
        $this->loadConfig();
        $this->initializeServices();
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public static function reset(): void
    {
        self::$instance = null;
    }

    public function setBroadcaster(?Broadcaster $broadcaster): void
    {
        $this->broadcaster = $broadcaster;
    }

    private function loadConfig(): void
    {
        $this->config = new Config();
    }

    private function initializeServices(): void
    {
        $this->db = new Database($this->config);
        $this->session = new Session($this->config, $this->db);
        $this->cache = new CacheManager($this->config);
        $this->queue = new QueueManager($this->config, $this->db);
        
        if ($this->config->get('pusher.app_id')) {
            $this->broadcaster = new Broadcaster($this->config);
        }
    }

    public function getConfig(): Config
    {
        return $this->config;
    }

    public function getDatabase(): Database
    {
        return $this->db;
    }

    public function getSession(): Session
    {
        return $this->session;
    }

    public function getCache(): CacheManager
    {
        return $this->cache;
    }

    public function getQueue(): QueueManager
    {
        return $this->queue;
    }

    public function getBroadcaster(): ?Broadcaster
    {
        return $this->broadcaster;
    }
}
