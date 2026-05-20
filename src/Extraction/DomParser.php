<?php

declare(strict_types=1);

namespace OziCrawler\Extraction;

use OziCrawler\Vendor\Symfony\Component\DomCrawler\Crawler;

class DomParser
{
    public function parse(string $html, ?string $url = null): Crawler
    {
        return new Crawler($html, $url);
    }
}
