<?php

declare(strict_types=1);

namespace OziCrawler\Source;

use DateTimeImmutable;

final class Source
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $slug,
        public readonly string $adapterId,
        public readonly SourceConfig $config,
        public readonly string $status = 'paused',
        public readonly int $crawlIntervalSeconds = 3600,
        public readonly ?array $rateCaps = null,
        public readonly ?DateTimeImmutable $lastRunAt = null,
        public readonly ?DateTimeImmutable $nextRunAt = null,
        public readonly int $healthScore = 100,
        public readonly ?string $lastError = null,
        public readonly ?int $blogId = null,
        public readonly ?int $defaultPromptProfileId = null,
        public readonly ?int $defaultModelProfileId = null,
        public readonly ?DateTimeImmutable $createdAt = null,
        public readonly ?DateTimeImmutable $updatedAt = null
    ) {}
}
