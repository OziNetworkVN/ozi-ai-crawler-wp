<?php

declare(strict_types=1);

namespace OziCrawler\Routing;

interface HttpClient
{
    public function send(HttpRequest $request, array $options = []): HttpResponse;
}
