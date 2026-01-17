<?php

declare(strict_types=1);

namespace App\Cache;

use App\Config\Config;
use Redis;
use RuntimeException;

/**
 * Cache manager with Redis and file fallback.
 */
final class CacheManager
{
    private mixed $driver;
    private string $driverType;

    public function __construct(Config $config)
    {
        $this->driverType = $config->get('cache.driver', 'file');
        
        if ($this->driverType === 'redis') {
            $this->initRedis($config);
        } else {
            $this->initFile($config);
        }
    }

    private function initRedis(Config $config): void
    {
        if (!extension_loaded('redis')) {
            throw new RuntimeException('Redis extension not loaded');
        }

        $redis = new Redis();
        $host = $config->get('cache.redis.host', '127.0.0.1');
        $port = $config->get('cache.redis.port', 6379);
        $password = $config->get('cache.redis.password');

        if (!$redis->connect($host, $port)) {
            throw new RuntimeException('Failed to connect to Redis');
        }

        if ($password !== null) {
            $redis->auth($password);
        }

        $this->driver = $redis;
    }

    private function initFile(Config $config): void
    {
        $cachePath = dirname(__DIR__, 2) . '/storage/framework/cache';
        if (!is_dir($cachePath)) {
            mkdir($cachePath, 0755, true);
        }
        $this->driver = $cachePath;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if ($this->driverType === 'redis') {
            $value = $this->driver->get($key);
            return $value !== false ? unserialize($value) : $default;
        }

        $file = $this->getCacheFile($key);
        if (!file_exists($file)) {
            return $default;
        }

        $data = json_decode(file_get_contents($file), true);
        if ($data === null || $data['expires'] < time()) {
            @unlink($file);
            return $default;
        }

        return unserialize($data['value']);
    }

    public function put(string $key, mixed $value, int $ttl = 3600): bool
    {
        if ($this->driverType === 'redis') {
            return $this->driver->setex($key, $ttl, serialize($value));
        }

        $file = $this->getCacheFile($key);
        $data = [
            'value' => serialize($value),
            'expires' => time() + $ttl,
        ];
        return file_put_contents($file, json_encode($data)) !== false;
    }

    public function remember(string $key, callable $callback, int $ttl = 3600): mixed
    {
        $value = $this->get($key);
        if ($value !== null) {
            return $value;
        }

        $value = $callback();
        $this->put($key, $value, $ttl);
        return $value;
    }

    public function forget(string $key): bool
    {
        if ($this->driverType === 'redis') {
            return $this->driver->del($key) > 0;
        }

        $file = $this->getCacheFile($key);
        if (file_exists($file)) {
            return @unlink($file);
        }
        return true;
    }

    private function getCacheFile(string $key): string
    {
        $hash = md5($key);
        return $this->driver . '/' . substr($hash, 0, 2) . '/' . substr($hash, 2, 2) . '/' . $hash . '.json';
    }
}
