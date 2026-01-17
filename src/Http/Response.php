<?php

declare(strict_types=1);

namespace App\Http;

/**
 * HTTP response builder.
 */
final class Response
{
    private int $status = 200;
    private array $headers = [];
    private mixed $body = null;

    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        $response = new self();
        $response->status = $status;
        $response->headers = array_merge(['Content-Type' => 'application/json'], $headers);
        $response->body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $response;
    }

    public static function success(string $message, array $data = [], int $status = 200): self
    {
        return self::json(['status' => 'success', 'message' => $message, 'data' => $data], $status);
    }

    public static function error(string $message, int $status = 500, array $data = []): self
    {
        return self::json(['status' => 'error', 'message' => $message, 'data' => $data], $status);
    }

    public static function validationError(array $errors): self
    {
        return self::json([
            'message' => 'The given data was invalid.',
            'errors' => $errors,
        ], 422);
    }

    public function header(string $key, string $value): self
    {
        $this->headers[$key] = $value;
        return $this;
    }

    public function send(): void
    {
        http_response_code($this->status);
        
        foreach ($this->headers as $key => $value) {
            header("$key: $value");
        }

        if ($this->body !== null) {
            echo $this->body;
        }
    }

    public function getStatus(): int
    {
        return $this->status;
    }
}
