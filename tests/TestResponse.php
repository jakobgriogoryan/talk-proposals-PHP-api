<?php

declare(strict_types=1);

namespace Tests;

class TestResponse
{
    public function __construct(
        private int $status,
        private string $body,
        private array $headers = [],
        private array $cookies = []
    ) {
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function json(): array
    {
        $decoded = json_decode($this->body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException('Invalid JSON response: ' . json_last_error_msg());
        }
        return $decoded ?? [];
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function assertStatus(int $expected): self
    {
        if ($this->status !== $expected) {
            throw new \RuntimeException("Expected status {$expected}, got {$this->status}. Body: {$this->body}");
        }
        return $this;
    }

    public function assertJson(array $expected): self
    {
        $actual = $this->json();
        if ($actual !== $expected) {
            throw new \RuntimeException("JSON mismatch. Expected: " . json_encode($expected) . ", Got: " . json_encode($actual));
        }
        return $this;
    }

    public function assertJsonHasKey(string $key): self
    {
        $data = $this->json();
        if (!array_key_exists($key, $data)) {
            throw new \RuntimeException("JSON missing key: {$key}");
        }
        return $this;
    }

    public function getCookie(string $name): ?string
    {
        return $this->cookies[$name] ?? null;
    }

    public function assertCookie(string $name, ?string $value = null): self
    {
        if (!isset($this->cookies[$name])) {
            throw new \RuntimeException("Cookie {$name} not set");
        }
        if ($value !== null && $this->cookies[$name] !== $value) {
            throw new \RuntimeException("Cookie {$name} value mismatch. Expected: {$value}, Got: {$this->cookies[$name]}");
        }
        return $this;
    }
}
