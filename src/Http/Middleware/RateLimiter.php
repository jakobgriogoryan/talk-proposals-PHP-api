<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Bootstrap\App;
use App\Cache\CacheManager;
use App\Config\Config;
use App\Http\Middleware\Middleware;
use App\Http\Request;
use App\Http\Response;

final class RateLimiter implements Middleware
{
    private string $limiter;

    public function __construct(string $limiter)
    {
        $this->limiter = $limiter;
    }

    public function handle(Request $request, callable $next): Response
    {
        $app = App::getInstance();
        $config = $app->getConfig();
        $cache = $app->getCache();

        $key = $this->getKey($request);
        $limit = $this->getLimitForRequest($request, $config);
        $decayMinutes = $this->getDecayMinutes($config);

        $attempts = (int)($cache->get($key, 0));
        
        if ($attempts >= $limit) {
            $message = match ($this->limiter) {
                'auth' => 'Too many authentication attempts. Please try again later.',
                'proposals' => 'Too many proposal submissions. Please try again later.',
                'uploads' => 'Too many file uploads. Please try again later.',
                default => 'Too many requests. Please try again later.',
            };
            
            return Response::error($message, 429);
        }

        $cache->put($key, $attempts + 1, $decayMinutes * 60);

        return $next($request);
    }

    private function getKey(Request $request): string
    {
        return match ($this->limiter) {
            'auth' => 'rate_limit:auth:' . $request->ip(),
            'proposals' => $request->user() 
                ? 'rate_limit:proposals:user:' . $request->user()->id
                : 'rate_limit:proposals:ip:' . $request->ip(),
            'uploads' => $request->user()
                ? 'rate_limit:uploads:user:' . $request->user()->id
                : 'rate_limit:uploads:ip:' . $request->ip(),
            default => 'rate_limit:default:' . $request->ip(),
        };
    }

    private function getLimit(Config $config): int
    {
        return match ($this->limiter) {
            'auth' => $config->get('rate_limit.auth_attempts', 5),
            'proposals' => $config->get('rate_limit.proposals_per_hour', 10),
            'uploads' => $config->get('rate_limit.uploads_per_hour_user', 20), // Will be overridden in getKey() logic
            default => 60,
        };
    }

    private function getLimitForRequest(Request $request, Config $config): int
    {
        if ($this->limiter === 'uploads') {
            return $request->user()
                ? $config->get('rate_limit.uploads_per_hour_user', 20)
                : $config->get('rate_limit.uploads_per_hour_ip', 5);
        }
        return $this->getLimit($config);
    }

    private function getDecayMinutes(Config $config): int
    {
        return match ($this->limiter) {
            'auth' => $config->get('rate_limit.auth_decay_minutes', 1),
            'proposals' => $config->get('rate_limit.proposals_decay_minutes', 60),
            'uploads' => $config->get('rate_limit.uploads_decay_minutes', 60),
            default => 1,
        };
    }
}
