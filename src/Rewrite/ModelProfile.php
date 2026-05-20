<?php

declare(strict_types=1);

namespace OziCrawler\Rewrite;

class ModelProfile
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $provider,
        public readonly ?string $endpoint,
        public readonly string $model,
        public readonly array $params,
        public readonly bool $supportsJsonMode,
        public readonly int $timeoutSeconds,
    ) {}
}
