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
        } elseif ($this->driverType === 'array') {
            $this->driver = []; // In-memory array storage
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
        
        if ($this->driverType === 'array') {
            if (!isset($this->driver[$key])) {
                return $default;
            }
            $data = $this->driver[$key];
            if (!isset($data['expires']) || $data['expires'] < time()) {
                unset($this->driver[$key]);
                return $default;
            }
            return $data['value'];
        }

        $file = $this->getCacheFile($key);
        if (!file_exists($file)) {
            return $default;
        }

        $content = file_get_contents($file);
        $data = json_decode($content, true);
        if ($data === null || !isset($data['expires']) || $data['expires'] < time()) {
            @unlink($file);
            return $default;
        }

        // Handle both base64-encoded and raw serialized data (for backward compatibility)
        $serialized = $data['value'] ?? '';
        if (isset($data['base64']) && $data['base64']) {
            $serialized = base64_decode($serialized);
        }
        
        $unserialized = @unserialize($serialized);
        return $unserialized !== false ? $unserialized : $default;
    }

    public function put(string $key, mixed $value, int $ttl = 3600): bool
    {
        if ($this->driverType === 'redis') {
            return $this->driver->setex($key, $ttl, serialize($value));
        }
        
        if ($this->driverType === 'array') {
            $this->driver[$key] = [
                'value' => $value,
                'expires' => time() + $ttl,
            ];
            return true;
        }

        $file = $this->getCacheFile($key);
        $serialized = serialize($value);
        // Base64 encode to avoid JSON encoding issues with binary serialized data
        $data = [
            'value' => base64_encode($serialized),
            'base64' => true,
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
        
        if ($this->driverType === 'array') {
            if (isset($this->driver[$key])) {
                unset($this->driver[$key]);
                return true;
            }
            return true;
        }

        $file = $this->getCacheFile($key);
        if (file_exists($file)) {
            return @unlink($file);
        }
        return true;
    }

    public function flush(): void
    {
        if ($this->driverType === 'redis') {
            $this->driver->flushDB();
            return;
        }
        
        if ($this->driverType === 'array') {
            $this->driver = [];
            return;
        }

        if ($this->driverType === 'file') {
            $cacheDir = $this->driver;
            if (is_dir($cacheDir)) {
                $this->deleteDirectory($cacheDir);
                mkdir($cacheDir, 0755, true);
            }
            return;
        }
    }

    private function deleteDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    private function getCacheFile(string $key): string
    {
        $hash = md5($key);
        $cacheDir = dirname(__DIR__, 2) . '/storage/framework/cache';
        $subDir1 = substr($hash, 0, 2);
        $subDir2 = substr($hash, 2, 2);
        $dirPath = $cacheDir . '/' . $subDir1 . '/' . $subDir2;
        
        // Ensure directory exists
        if (!is_dir($dirPath)) {
            mkdir($dirPath, 0755, true);
        }
        
        return $dirPath . '/' . $hash . '.json';
    }
}
