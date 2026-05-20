<?php

declare(strict_types=1);

namespace OziCrawler\Extraction\Transform;

use OziCrawler\Support\Time;

class ParseDateTransform implements TransformInterface
{
    public function transform(mixed $value, array $options = []): mixed
    {
        if (!is_string($value) || empty($value)) {
            return $value;
        }

        try {
            $date = Time::fromString($value);
            return Time::format($date);
        } catch (\Exception $e) {
            return $value;
        }
    }
}
