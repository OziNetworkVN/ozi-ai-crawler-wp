<?php

declare(strict_types=1);

namespace OziCrawler\Extraction\Transform;

class TrimTransform implements TransformInterface
{
    public function transform(mixed $value, array $options = []): mixed
    {
        if (is_array($value)) {
            return array_map([$this, 'transform'], $value);
        }

        return is_string($value) ? trim($value) : $value;
    }
}
