<?php

declare(strict_types=1);

namespace OziCrawler\Extraction;

final class RawItem
{
    public function __construct(
        public readonly array $fields,
        public readonly string $sourceUrl,
        public readonly ?string $html = null
    ) {}
}
