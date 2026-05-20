<?php

declare(strict_types=1);

namespace OziCrawler\Source\Adapter;

use OziCrawler\Extraction\RawItem;
use OziCrawler\Extraction\SelectorMap;

class GenericSingleAdapter implements SourceAdapter
{
    public function id(): string
    {
        return 'generic_single';
    }

    public function label(): string
    {
        return 'Generic Single Adapter';
    }

    public function modes(): array
    {
        return ['single'];
    }

    public function fetchList(AdapterContext $ctx, int $page = 1): ListResult
    {
        // Generic Single Adapter usually just takes one URL, so fetchList might just return that URL
        $url = $ctx->config->get('url');
        return new ListResult($url ? [$url] : [], null);
    }

    public function fetchDetail(string $url, AdapterContext $ctx): RawItem
    {
        // Actual implementation will use ExtractionService
        return new RawItem([], $url);
    }

    public function defaultSelectors(): SelectorMap
    {
        return SelectorMap::fromArray([
            'detail_selectors' => [],
            'transforms' => [],
        ]);
    }
}
