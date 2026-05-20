<?php

declare(strict_types=1);

namespace OziCrawler\Extraction;

use Symfony\Component\DomCrawler\Crawler;

class SelectorEngine
{
    public function __construct(?DomParser $parser = null)
    {
        // DomParser optional — only stored if caller depends on it.
    }

    /**
     * Extract data from a Crawler instance using a selector string.
     *
     * @param Crawler $crawler
     * @param string $selectorString (e.g., "h1.title || h1", "img@src")
     * @param bool $multiple Whether to return an array of all matches or just the first.
     * @return string|array|null
     */
    public function extract(Crawler $crawler, string $selectorString, bool $multiple = false): string|array|null
    {
        $selectors = array_map('trim', explode('||', $selectorString));

        foreach ($selectors as $selector) {
            $result = $this->runSelector($crawler, $selector, $multiple);
            if ($result !== null && (!is_array($result) || !empty($result))) {
                return $result;
            }
        }

        return $multiple ? [] : null;
    }

    protected function runSelector(Crawler $crawler, string $selector, bool $multiple): string|array|null
    {
        $attr = null;
        if (str_contains($selector, '@')) {
            [$selector, $attr] = explode('@', $selector, 2);
        }

        try {
            $filtered = $selector === '' ? $crawler : $crawler->filter($selector);
        } catch (\Exception $e) {
            // Log or handle invalid selector
            return null;
        }

        if ($filtered->count() === 0) {
            return null;
        }

        if ($multiple) {
            return $filtered->each(function (Crawler $node) use ($attr) {
                return $this->getNodeValue($node, $attr);
            });
        }

        return $this->getNodeValue($filtered->first(), $attr);
    }

    protected function getNodeValue(Crawler $node, ?string $attr): ?string
    {
        if ($attr) {
            if ($attr === 'html') {
                return $node->html();
            }
            if ($attr === 'text') {
                return $node->text();
            }
            return $node->attr($attr);
        }

        // Default to text if no attribute specified
        // But if it's content_html we might want HTML. 
        // However, the selector engine is generic. 
        // Usually, for content we use @html in selector if we want HTML.
        return $node->text();
    }
}
