<?php

declare(strict_types=1);

namespace OziCrawler\Extraction;

use OziCrawler\Routing\HttpClient;
use OziCrawler\Routing\HttpRequest;

/**
 * HTTP fetcher for crawl/extraction. Routes through the SSRF-aware HttpClient
 * (no direct wp_remote_get) so all outbound traffic respects DNS pinning + IP
 * blocklist (§18.8) and TLS verification.
 */
final class HtmlFetcher
{
    public function __construct(private HttpClient $http) {}

    public function fetch(string $url, array $options = []): string
    {
        $headers = $options['headers'] ?? [];
        if (!empty($options['user_agent'])) {
            $headers['User-Agent'] = $options['user_agent'];
        } elseif (!isset($headers['User-Agent'])) {
            $headers['User-Agent'] = 'OziCrawlerWP/1.0';
        }

        $request = new HttpRequest($url, 'GET', $headers, null);
        $response = $this->http->send($request, [
            'timeout' => (int) ($options['timeout'] ?? 30),
            'proxy'   => $options['proxy'] ?? null,
        ]);

        if ($response->hasError()) {
            throw new \RuntimeException('Fetch failed: ' . ($response->errorMessage() ?? 'unknown'));
        }
        if (!$response->isSuccess()) {
            throw new \RuntimeException(sprintf('Fetch HTTP %d for %s', $response->status, $url));
        }
        return $response->body;
    }
}
