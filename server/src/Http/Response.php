<?php

declare(strict_types=1);

namespace App\Http;

final class Response
{
    /** @param array<mixed>|null $body */
    public function __construct(
        public readonly int $status,
        public readonly ?array $body,
    ) {
    }

    /** @param array<mixed> $body */
    public static function json(array $body, int $status = 200): self
    {
        return new self($status, $body);
    }

    public static function error(int $status, string $code, string $message): self
    {
        return new self($status, ['error' => $code, 'message' => $message]);
    }

    public static function noContent(): self
    {
        return new self(204, null);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header('Cache-Control: no-store');
        if ($this->body === null) {
            return;
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($this->body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }
}
