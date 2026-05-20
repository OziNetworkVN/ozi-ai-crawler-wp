<?php

declare(strict_types=1);

namespace OziCrawler\Support;

class Json
{
    public static function encode(mixed $value, int $flags = 0): string
    {
        $flags |= JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        return json_encode($value, $flags);
    }

    public static function decode(string $json, bool $assoc = true): mixed
    {
        return json_decode($json, $assoc);
    }

    public static function isValid(string $json): bool
    {
        json_decode($json);
        return json_last_error() === JSON_ERROR_NONE;
    }
}
