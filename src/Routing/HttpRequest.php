<?php

declare(strict_types=1);

namespace OziCrawler\Routing;

class HttpRequest
{
    public function __construct(
        public readonly string $url,
        public readonly string $method = 'GET',
        public readonly array $headers = [],
        public readonly ?string $body = null,
    ) {}
}
