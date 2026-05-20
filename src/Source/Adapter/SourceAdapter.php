<?php

declare(strict_types=1);

namespace OziCrawler\Source\Adapter;

use OziCrawler\Extraction\RawItem;
use OziCrawler\Extraction\SelectorMap;

interface SourceAdapter
{
    public function id(): string;
    public function label(): string;
    public function modes(): array;
    public function fetchList(AdapterContext $ctx, int $page = 1): ListResult;
    public function fetchDetail(string $url, AdapterContext $ctx): RawItem;
    public function defaultSelectors(): SelectorMap;
}
