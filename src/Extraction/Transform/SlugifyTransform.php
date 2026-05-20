<?php

declare(strict_types=1);

namespace OziCrawler\Extraction\Transform;

use OziCrawler\Support\Str;

class SlugifyTransform implements TransformInterface
{
    public function transform(mixed $value, array $options = []): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        return Str::slug($value);
    }
}
