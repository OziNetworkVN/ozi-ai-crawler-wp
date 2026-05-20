<?php

declare(strict_types=1);

namespace OziCrawler\Routing;

final class HttpResponse
{
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
        public readonly array $meta = []
    ) {}

    public function isSuccess(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function header(string $name): ?string
    {
        $lower = strtolower($name);
        foreach ($this->headers as $k => $v) {
            if (strtolower((string) $k) === $lower) {
                return is_array($v) ? (string) reset($v) : (string) $v;
            }
        }
        return null;
    }

    public function retryAfterSeconds(): ?int
    {
        $ra = $this->header('Retry-After');
        if ($ra === null) return null;
        if (ctype_digit($ra)) return (int) $ra;
        $ts = strtotime($ra);
        if ($ts === false) return null;
        return max(0, $ts - time());
    }

    public function hasError(): bool
    {
        return isset($this->meta['error']);
    }

    public function errorMessage(): ?string
    {
        return $this->meta['error'] ?? null;
    }
}
