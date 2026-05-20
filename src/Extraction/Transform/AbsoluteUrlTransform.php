<?php

declare(strict_types=1);

namespace OziCrawler\Extraction\Transform;

class AbsoluteUrlTransform implements TransformInterface
{
    public function transform(mixed $value, array $options = []): mixed
    {
        if (is_array($value)) {
            return array_map(fn($v) => $this->transform($v, $options), $value);
        }

        if (!is_string($value) || empty($value)) {
            return $value;
        }

        $base = $options['base'] ?? null;
        if (!$base) {
            return $value;
        }

        if (str_starts_with($value, 'http')) {
            return $value;
        }

        if (str_starts_with($value, '//')) {
            $scheme = parse_url($base, PHP_URL_SCHEME) ?: 'http';
            return $scheme . ':' . $value;
        }

        return $this->rel2abs($value, $base);
    }

    private function rel2abs(string $rel, string $base): string
    {
        if (parse_url($rel, PHP_URL_SCHEME) != '') return $rel;
        if ($rel[0] == '#' || $rel[0] == '?') return $base . $rel;
        extract(parse_url($base));
        $path = preg_replace('#/[^/]*$#', '', $path);
        if ($rel[0] == '/') $path = '';
        $abs = "$host$path/$rel";
        $re = array('#(/\.?/)#', '#/(?!\.\.)[^/]+/\.\./#');
        for ($n = 1; $n > 0; $abs = preg_replace($re, '/', $abs, -1, $n)) {}
        $scheme = isset($scheme) ? $scheme . '://' : '';
        return $scheme . $abs;
    }
}
