<?php

declare(strict_types=1);

namespace OziCrawler\Dedupe;

class UrlCanonicalizer
{
    /**
     * Normalize URL for hashing
     */
    public function canonicalize(string $url): string
    {
        $u = wp_parse_url($url);
        if (!$u) {
            return $url;
        }

        $scheme = strtolower($u['scheme'] ?? 'https');
        $host = strtolower($u['host'] ?? '');
        $port = $u['port'] ?? null;

        if (($scheme === 'http' && (int)$port === 80) || ($scheme === 'https' && (int)$port === 443)) {
            $port = null;
        }

        $path = $u['path'] ?? '/';
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        // Query: strip tracking params
        $strip = [
            'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content',
            'fbclid', 'gclid', 'msclkid', 'mc_cid', 'mc_eid', 'ref', 'ref_src',
            'igshid', 'yclid', '_ga', '_gl', '_branch_match_id'
        ];
        
        $query = [];
        if (!empty($u['query'])) {
            parse_str($u['query'], $q);
            foreach ($q as $k => $v) {
                if (in_array(strtolower((string)$k), $strip, true)) {
                    continue;
                }
                $query[$k] = $v;
            }
            ksort($query); // stable order
        }

        $qs = $query ? '?' . http_build_query($query) : '';
        $portStr = $port ? ":$port" : '';

        return "$scheme://$host$portStr$path$qs";
    }
}
