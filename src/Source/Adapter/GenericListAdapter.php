<?php

declare(strict_types=1);

namespace OziCrawler\Source\Adapter;

use OziCrawler\Extraction\RawItem;
use OziCrawler\Extraction\SelectorMap;

class GenericListAdapter implements SourceAdapter
{
    public function id(): string
    {
        return 'generic_list';
    }

    public function label(): string
    {
        return 'Generic List Adapter';
    }

    public function modes(): array
    {
        return ['list', 'detail'];
    }

    public function fetchList(AdapterContext $ctx, int $page = 1): ListResult
    {
        // Actual implementation will use ExtractionService to fetch and parse
        return new ListResult([], null);
    }

    public function fetchDetail(string $url, AdapterContext $ctx): RawItem
    {
        // Generic List Adapter usually also fetches details for items in the list
        return new RawItem([], $url);
    }

    public function defaultSelectors(): SelectorMap
    {
        return SelectorMap::fromArray([
            'list_url_pattern' => '',
            'list_item_selector' => '',
            'list_link_selector' => '',
        ]);
    }
}
