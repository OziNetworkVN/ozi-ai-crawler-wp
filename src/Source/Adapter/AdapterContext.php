<?php

declare(strict_types=1);

namespace OziCrawler\Source\Adapter;

use OziCrawler\Source\SourceConfig;

final class AdapterContext
{
    public function __construct(
        public readonly SourceConfig $config,
        public readonly mixed $httpClient = null
    ) {}
}
