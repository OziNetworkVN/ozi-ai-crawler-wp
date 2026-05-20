<?php

declare(strict_types=1);

namespace OziCrawler\Rewrite;

/**
 * Mustache-lite template renderer per docs/08-ai-rewrite-engine.md §8.3.
 *
 * Supports tokens: {{title}}, {{content}}, {{categories}}, ..., {{custom.foo}}.
 * Strips <script>/<style>/<iframe> from HTML inputs (defense-in-depth against
 * prompt injection from crawled content).
 */
final class PromptRenderer
{
    private const MAX_CONTENT_CHARS = 30000;

    public function render(string $template, array $vars): string
    {
        $flat = $this->flatten($vars);

        // Pre-sanitize HTML-bearing tokens
        foreach ($flat as $k => $v) {
            if (in_array($k, ['content', 'content_html'], true) && is_string($v)) {
                $flat[$k] = $this->safeContent((string) $v);
            }
        }

        return (string) preg_replace_callback(
            '/\{\{\s*([a-zA-Z0-9_.]+)\s*\}\}/',
            static function ($m) use ($flat) {
                $key = $m[1];
                if (!array_key_exists($key, $flat)) {
                    return '';
                }
                $v = $flat[$key];
                if (is_array($v)) {
                    return implode(', ', array_map('strval', $v));
                }
                return (string) $v;
            },
            $template
        );
    }

    /**
     * Build canonical token map from a NormalizedItem-style payload.
     */
    public function buildTokens(array $normalized, array $customVars = []): array
    {
        $tokens = [
            'title'         => $normalized['title'] ?? '',
            'content'       => $normalized['content_html'] ?? ($normalized['content'] ?? ''),
            'content_text'  => $normalized['content_text'] ?? '',
            'language'      => $normalized['language'] ?? '',
            'categories'    => $normalized['categories'] ?? [],
            'tags'          => $normalized['tags'] ?? [],
            'source_url'    => $normalized['source_url'] ?? '',
            'source_domain' => $this->domain($normalized['source_url'] ?? ''),
            'author'        => $normalized['author'] ?? '',
            'published_at'  => $normalized['published_at'] ?? '',
            'site_name'     => function_exists('get_bloginfo') ? get_bloginfo('name') : '',
        ];
        foreach ($customVars as $k => $v) {
            $tokens['custom.' . $k] = $v;
        }
        return apply_filters('ozc_prompt_render_vars', $tokens, $normalized, $customVars);
    }

    private function safeContent(string $html): string
    {
        $html = (string) preg_replace('#<(script|style|iframe|object|embed|form)\b[^>]*>.*?</\1>#is', '', $html);
        $html = (string) preg_replace('#<(script|style|iframe|object|embed|form)\b[^>]*/?>#i', '', $html);
        if (mb_strlen($html) > self::MAX_CONTENT_CHARS) {
            $html = mb_substr($html, 0, self::MAX_CONTENT_CHARS);
            $lastP = strrpos($html, '</p>');
            if ($lastP !== false) {
                $html = substr($html, 0, $lastP + 4);
            }
        }
        return $html;
    }

    private function flatten(array $arr, string $prefix = ''): array
    {
        $out = [];
        foreach ($arr as $k => $v) {
            $key = $prefix === '' ? (string) $k : $prefix . '.' . $k;
            if (is_array($v) && !$this->isList($v)) {
                $out += $this->flatten($v, $key);
            } else {
                $out[$key] = $v;
            }
        }
        return $out;
    }

    private function isList(array $a): bool
    {
        if ($a === []) return true;
        return array_keys($a) === range(0, count($a) - 1);
    }

    private function domain(string $url): string
    {
        $h = wp_parse_url($url, PHP_URL_HOST);
        return is_string($h) ? $h : '';
    }
}
