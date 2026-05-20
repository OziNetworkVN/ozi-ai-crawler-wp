<?php

declare(strict_types=1);

namespace OziCrawler\Extraction\Transform;

class MaxLengthTransform implements TransformInterface
{
    public function transform(mixed $value, array $options = []): mixed
    {
        if (is_array($value)) {
            return array_map(fn($v) => $this->transform($v, $options), $value);
        }

        if (!is_string($value)) {
            return $value;
        }

        $length = (int) ($options['value'] ?? $options['length'] ?? 0);
        if ($length <= 0) {
            return $value;
        }

        if (mb_strlen($value) <= $length) {
            return $value;
        }

        return mb_substr($value, 0, $length);
    }
}
