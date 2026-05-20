<?php

declare(strict_types=1);

namespace OziCrawler\Support;

class Str
{
    public static function slug(string $title, string $separator = '-'): string
    {
        $slug = mb_strtolower($title);
        $slug = preg_replace('/[^a-z0-9\s-]/', '', $slug);
        $slug = preg_replace('/[\s-]+/', $separator, $slug);
        return trim($slug, $separator);
    }

    /** Alias for slug() — kept for backwards-compat with SourceService. */
    public static function slugify(string $title, string $separator = '-'): string
    {
        return self::slug($title, $separator);
    }

    public static function random(int $length = 16): string
    {
        return bin2hex(random_bytes($length / 2));
    }

    public static function contains(string $haystack, string|array $needles): bool
    {
        foreach ((array) $needles as $needle) {
            if ($needle !== '' && mb_strpos($haystack, $needle) !== false) {
                return true;
            }
        }
        return false;
    }
}
