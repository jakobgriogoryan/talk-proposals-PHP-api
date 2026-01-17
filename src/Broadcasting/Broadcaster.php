<?php

declare(strict_types=1);

namespace App\Broadcasting;

use App\Config\Config;
use Pusher\Pusher;
use Pusher\PusherException;

/**
 * Broadcasting service using Pusher.
 */
final class Broadcaster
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
     * Broadcast an event to channels.
     *
     * @param array<string> $channels
     * @param string $event
     * @param array<mixed> $data
     */
    public function broadcast(array $channels, string $event, array $data): void
    {
        if (!$this->pusher) {
            return;
        }

        foreach ($channels as $channel) {
            try {
                $this->pusher->trigger($channel, $event, $data);
            } catch (PusherException $e) {
                // Log error but don't fail the request
                error_log('Broadcasting failed: ' . $e->getMessage());
            }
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
            $auth = $this->pusher->authorizeChannel($channelName, $socketId);
            return $auth;
        } catch (PusherException $e) {
            return ['status' => 403];
        }
    }
}
