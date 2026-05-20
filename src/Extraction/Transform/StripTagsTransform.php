<?php

declare(strict_types=1);

namespace OziCrawler\Extraction\Transform;

class StripTagsTransform implements TransformInterface
{
    public function transform(mixed $value, array $options = []): mixed
    {
        if (is_array($value)) {
            return array_map(fn($v) => $this->transform($v, $options), $value);
        }

        if (!is_string($value)) {
            return $value;
        }

        $allow = $options['allow'] ?? ($options['value'] ?? null);

        return strip_tags($value, $allow);
    }
}
