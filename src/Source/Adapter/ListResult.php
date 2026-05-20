<?php

declare(strict_types=1);

namespace OziCrawler\Source\Adapter;

final class ListResult
{
    public function __construct(
        public readonly array $urls,
        public readonly ?int $nextPage = null
    ) {}
}
