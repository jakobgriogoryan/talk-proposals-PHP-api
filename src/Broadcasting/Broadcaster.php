<?php

declare(strict_types=1);

namespace App\Broadcasting;

use App\Config\Config;
use Pusher\Pusher;
use Pusher\PusherException;

/**
 * Broadcasting service using Pusher.
 */
class Broadcaster
{
    private ?Pusher $pusher = null;

    public function __construct(Config $config)
    {
        $appId = $config->get('pusher.app_id');
        $appKey = $config->get('pusher.app_key');
        $appSecret = $config->get('pusher.app_secret');
        $cluster = $config->get('pusher.cluster', 'mt1');
        $host = $config->get('pusher.host');
        $port = $config->get('pusher.port', 443);
        $scheme = $config->get('pusher.scheme', 'https');

        if ($appId && $appKey && $appSecret) {
            $options = [
                'cluster' => $cluster,
                'useTLS' => $scheme === 'https',
            ];

            if ($host) {
                $options['host'] = $host;
                $options['port'] = $port;
            }

            try {
                $this->pusher = new Pusher($appKey, $appSecret, $appId, $options);
            } catch (PusherException $e) {
                // Pusher initialization failed, will be null
            }
        }
    }

    /**
     * Broadcast an event to channels (non-blocking).
     * Errors are logged but never thrown to prevent breaking HTTP responses.
     *
     * @param array<string> $channels
     * @param string $event
     * @param array<mixed> $data
     * @param array<string, mixed> $context Optional context for logging (user_id, proposal_id, etc.)
     */
    public function broadcast(array $channels, string $event, array $data, array $context = []): void
    {
        if (!$this->pusher) {
            return;
        }

        foreach ($channels as $channel) {
            try {
                $this->pusher->trigger($channel, $event, $data);
            } catch (PusherException $e) {
                // Build log context (never log secrets)
                $logContext = array_filter([
                    'channel' => $channel,
                    'event' => $event,
                    'error' => $e->getMessage(),
                ] + $context, function ($key) {
                    return !in_array($key, ['password', 'token', 'secret', 'api_key'], true);
                }, ARRAY_FILTER_USE_KEY);
                
                error_log('Broadcasting failed: ' . json_encode($logContext));
            }
        }
    }

    /**
     * Safe broadcast wrapper with structured logging context.
     * Convenience method for controllers to include user/proposal context.
     * Catches all exceptions to ensure broadcasting failures never break HTTP responses.
     *
     * @param array<string> $channels
     * @param string $event
     * @param array<mixed> $payload
     * @param int|null $userId Optional user ID for logging context
     * @param int|null $proposalId Optional proposal ID for logging context
     */
    public function safeBroadcast(array $channels, string $event, array $payload, ?int $userId = null, ?int $proposalId = null): void
    {
        try {
            $context = array_filter([
                'user_id' => $userId,
                'proposal_id' => $proposalId,
            ], fn($value) => $value !== null);
            
            $this->broadcast($channels, $event, $payload, $context);
        } catch (\Throwable $e) {
            // Catch any exception (including RuntimeException from test doubles)
            // Never let broadcasting errors break HTTP responses
            try {
                $logContext = array_filter([
                    'channels' => $channels,
                    'event' => $event,
                    'user_id' => $userId,
                    'proposal_id' => $proposalId,
                    'error' => $e->getMessage(),
                ], fn($key, $value) => !in_array($key, ['password', 'token', 'secret', 'api_key'], true) && $value !== null, ARRAY_FILTER_USE_BOTH);
                
                error_log('Broadcasting failed (safeBroadcast): ' . json_encode($logContext));
            } catch (\Throwable $logError) {
                // Even if error_log() fails, never propagate the exception
                // This ensures broadcasting failures never break HTTP responses
            }
            // Silently swallow the broadcasting exception - HTTP response must succeed
        }
    }

    /**
     * Authorize a channel subscription.
     *
     * @param string $socketId
     * @param string $channelName
     * @return array<string, mixed>
     */
    public function authorize(string $socketId, string $channelName): array
    {
        if (!$this->pusher) {
            return ['status' => 403];
        }

        try {
            // Pusher SDK's authorizeChannel returns a string (auth signature)
            // But Laravel Echo expects an array with 'auth' key
            $authString = $this->pusher->authorizeChannel($channelName, $socketId);
            
            // For private channels, return auth as string
            // For presence channels (if used later), return array with auth and channel_data
            return ['auth' => $authString];
        } catch (PusherException $e) {
            error_log('Pusher authorization failed: ' . $e->getMessage());
            return ['status' => 403];
        }
    }
}
