<?php

declare(strict_types=1);

namespace OziCrawler\Rewrite;

/**
 * AI provider response DTO per docs/08-ai-rewrite-engine.md §8.4.
 */
final class AiResult
{
    public function __construct(
        public readonly string $rawText,
        public readonly array $parsedJson,
        public readonly bool $jsonValid,
        public readonly int $httpStatus,
        public readonly float $durationMs,
        public readonly ?string $errorCode = null,
        public readonly ?string $errorMessage = null,
        public readonly ?int $retryAfterSeconds = null,
        public readonly int $promptChars = 0,
        public readonly int $responseChars = 0
    ) {}

    public static function error(string $code, string $message, int $status = 0, ?int $retryAfter = null): self
    {
        return new self(
            rawText: '',
            parsedJson: [],
            jsonValid: false,
            httpStatus: $status,
            durationMs: 0.0,
            errorCode: $code,
            errorMessage: $message,
            retryAfterSeconds: $retryAfter
        );
    }
}
