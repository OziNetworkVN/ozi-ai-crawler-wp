<?php

declare(strict_types=1);

namespace OziCrawler\Extraction\Transform;

use OziCrawler\Vendor\Symfony\Component\DomCrawler\Crawler;

class StripSelectorTransform implements TransformInterface
{
    public function transform(mixed $value, array $options = []): mixed
    {
        if (!is_string($value) || empty($value)) {
            return $value;
        }

        $selector = $options['value'] ?? null;
        if (!$selector) {
            return $value;
        }

        $crawler = new Crawler($value);
        try {
            $nodes = $crawler->filter($selector);
            if ($nodes->count() > 0) {
                foreach ($nodes as $node) {
                    $node->parentNode->removeChild($node);
                }
                return $crawler->html();
            }
        } catch (\Exception $e) {
            // Ignore invalid selector
        }

        return $value;
    }
}
