<?php

declare(strict_types=1);

namespace OziCrawler\Extraction;

class ExtractionService
{
    public function __construct(
        private readonly HtmlFetcher $fetcher,
        private readonly DomParser $parser,
        private readonly SelectorEngine $engine
    ) {}

    public function fetchHtml(string $url, array $opts = []): string
    {
        return $this->fetcher->fetch($url, $opts);
    }

    public function extractList(string $html, string $itemSelector, string $linkSelector): array
    {
        $crawler = $this->parser->parse($html);
        
        $items = $crawler->filter($itemSelector);
        if ($items->count() === 0) {
            return [];
        }

        return $items->each(function ($node) use ($linkSelector) {
            return $this->engine->extract($node, $linkSelector);
        });
    }

    public function extractSingle(string $html, array $fieldsConfig, ?string $url = null): RawItem
    {
        $crawler = $this->parser->parse($html, $url);
        $fields = [];

        foreach ($fieldsConfig as $field => $selector) {
            // Check if selector is a string or array (for multiple)
            $isMultiple = str_ends_with($field, 's') || str_contains($field, 'images') || str_contains($field, 'tags') || str_contains($field, 'categories');
            
            $fields[$field] = $this->engine->extract($crawler, $selector, $isMultiple);
        }

        return new RawItem($fields, $url ?: '', $html);
    }

    public function testSelector(string $url, array $config): array
    {
        $html = $this->fetchHtml($url, $config['fetch_opts'] ?? []);
        
        if ($config['mode'] === 'list') {
            $urls = $this->extractList($html, $config['item_selector'], $config['link_selector']);
            return [
                'urls' => $urls,
                'raw_html_snippet' => mb_substr($html, 0, 1000)
            ];
        }

        $rawItem = $this->extractSingle($html, $config['selectors'], $url);
        return [
            'fields' => $rawItem->fields,
            'raw_html_snippet' => mb_substr($html, 0, 1000)
        ];
    }
}
