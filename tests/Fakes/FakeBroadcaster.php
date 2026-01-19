<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Broadcasting\Broadcaster;

class FakeBroadcaster extends Broadcaster
{
    public array $broadcasts = [];

    public function __construct()
    {
        // Don't call parent constructor - we don't need Pusher
        // This violates Liskov but is needed for testing
    }

    public function broadcast(array $channels, string $event, array $data, array $context = []): void
    {
        $this->broadcasts[] = [
            'channels' => $channels,
            'event' => $event,
            'data' => $data,
            'context' => $context,
        ];
    }

    public function safeBroadcast(array $channels, string $event, array $payload, ?int $userId = null, ?int $proposalId = null): void
    {
        $this->broadcast($channels, $event, $payload, array_filter([
            'user_id' => $userId,
            'proposal_id' => $proposalId,
        ], fn($value) => $value !== null));
    }

    public function authorize(string $socketId, string $channelName): array
    {
        return ['auth' => 'fake_auth_string_' . $socketId];
    }

    public function clear(): void
    {
        $this->broadcasts = [];
    }

    public function hasBroadcast(string $event, ?array $channels = null): bool
    {
        foreach ($this->broadcasts as $broadcast) {
            if ($broadcast['event'] === $event) {
                if ($channels === null || $broadcast['channels'] === $channels) {
                    return true;
                }
            }
        }
        return false;
    }

    public function getLastBroadcast(): ?array
    {
        return $this->broadcasts[count($this->broadcasts) - 1] ?? null;
    }
}
