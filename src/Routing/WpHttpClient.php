<?php

declare(strict_types=1);

namespace OziCrawler\Routing;

use OziCrawler\Security\PinnedHost;
use OziCrawler\Security\Ssrf;
use OziCrawler\Security\SsrfBlocked;

final class WpHttpClient implements HttpClient
{
    /**
     * Outbound HTTP with SSRF defence (§18.8): resolve hostname → check IPs →
     * pin IP + Host header to defeat DNS rebinding. Redirects are followed
     * manually so each hop is re-validated.
     */
    public function send(HttpRequest $request, array $options = []): HttpResponse
    {
        $allowInternal = (bool) ($options['allow_internal_hosts'] ?? false);
        $maxRedirects  = (int) ($options['max_redirects'] ?? 5);

        $url = $request->url;
        $body = $request->body;
        $headers = $request->headers;
        $method = $request->method;

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            try {
                $pinned = Ssrf::pin($url, $allowInternal);
            } catch (SsrfBlocked $e) {
                return new HttpResponse(0, [], '', ['error' => 'ssrf_blocked:' . $e->getMessage()]);
            }

            $response = $this->dispatch($method, $url, $pinned, $headers, $body, $options);

            if ($response->status >= 300 && $response->status < 400 && $hop < $maxRedirects) {
                $loc = $this->locationHeader($response->headers);
                if ($loc) {
                    $url = $this->absoluteUrl($url, $loc);
                    // Per HTTP spec, 301/302/303 typically change to GET, body dropped
                    if (in_array($response->status, [301, 302, 303], true)) {
                        $method = 'GET';
                        $body = null;
                    }
                    continue;
                }
            }

            return $response;
        }

        return new HttpResponse(0, [], '', ['error' => 'too_many_redirects']);
    }

    private function dispatch(
        string $method,
        string $url,
        PinnedHost $pinned,
        array $headers,
        ?string $body,
        array $options
    ): HttpResponse {
        $args = [
            'method'      => $method,
            'headers'     => $headers,
            'body'        => $body,
            'timeout'     => (int) ($options['timeout'] ?? 30),
            'redirection' => 0, // we handle redirects manually
            'sslverify'   => true, // §18.8 — never disable globally
            'ozc_outbound' => true,
        ];

        $proxy = $options['proxy'] ?? null;

        // Pin IP via curl CURLOPT_RESOLVE so the kernel TCP socket goes to the
        // exact IP we validated, but TLS SNI + Host header use original hostname.
        $resolve = $pinned->curlResolveEntry();
        $cb = static function ($handle) use ($resolve, $proxy): void {
            curl_setopt($handle, CURLOPT_RESOLVE, [$resolve]);
            if ($proxy && is_object($proxy)) {
                curl_setopt($handle, CURLOPT_PROXY, $proxy->host . ':' . $proxy->port);
                if (!empty($proxy->username)) {
                    curl_setopt($handle, CURLOPT_PROXYUSERPWD, $proxy->username . ':' . ($proxy->password ?? ''));
                }
            }
        };
        add_action('http_api_curl', $cb, 10, 1);

        try {
            $response = wp_remote_request($url, $args);
        } finally {
            remove_action('http_api_curl', $cb, 10);
        }

        if (is_wp_error($response)) {
            return new HttpResponse(0, [], '', ['error' => $response->get_error_message()]);
        }

        $status  = (int) wp_remote_retrieve_response_code($response);
        $headers = $this->normaliseHeaders(wp_remote_retrieve_headers($response));
        $body    = (string) wp_remote_retrieve_body($response);

        return new HttpResponse($status, $headers, $body);
    }

    private function normaliseHeaders(mixed $h): array
    {
        if (is_object($h) && method_exists($h, 'getAll')) {
            return $h->getAll();
        }
        if (is_array($h)) {
            return $h;
        }
        return [];
    }

    private function locationHeader(array $headers): ?string
    {
        foreach ($headers as $k => $v) {
            if (strtolower((string) $k) === 'location') {
                return is_array($v) ? (string) reset($v) : (string) $v;
            }
        }
        return null;
    }

    private function absoluteUrl(string $base, string $location): string
    {
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $b = wp_parse_url($base);
        $scheme = $b['scheme'] ?? 'https';
        $host = $b['host'] ?? '';
        $port = isset($b['port']) ? ':' . $b['port'] : '';
        if (str_starts_with($location, '/')) {
            return sprintf('%s://%s%s%s', $scheme, $host, $port, $location);
        }
        $path = $b['path'] ?? '/';
        $dir = preg_replace('#/[^/]*$#', '/', $path) ?? '/';
        return sprintf('%s://%s%s%s%s', $scheme, $host, $port, $dir, $location);
    }
}
