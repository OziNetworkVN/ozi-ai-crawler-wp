<?php

declare(strict_types=1);

namespace OziCrawler\Rewrite\Provider;

use OziCrawler\Rewrite\AiResult;
use OziCrawler\Rewrite\ModelProfile;

/**
 * AI provider interface per docs/08-ai-rewrite-engine.md §8.4.
 *
 * All providers must return AiResult with parsed JSON (or jsonValid=false +
 * errorCode). Plaintext API key is passed in (decrypted by KeyPoolService).
 */
interface AiProvider
{
    public function id(): string;

    public function callJson(
        ModelProfile $model,
        string $apiKey,
        ?object $proxy,
        string $systemPrompt,
        string $userPrompt,
        array $jsonSchema
    ): AiResult;
}
