<?php

declare(strict_types=1);

namespace OziCrawler\Extraction\Transform;

class RegexReplaceTransform implements TransformInterface
{
    public function transform(mixed $value, array $options = []): mixed
    {
        if (is_array($value)) {
            return array_map(fn($v) => $this->transform($v, $options), $value);
        }

        if (!is_string($value)) {
            return $value;
        }

        $pattern = $options['pattern'] ?? null;
        $replace = $options['replace'] ?? '';

        if (!$pattern) {
            return $value;
        }

        return preg_replace($pattern, $replace, $value);
    }
}
