<?php

declare(strict_types=1);

namespace OziCrawler\Security;

/**
 * Centralised input sanitization helpers per §18.3.
 */
final class Sanitizer
{
    public static function text(mixed $v): string
    {
        return is_scalar($v) ? sanitize_text_field((string) $v) : '';
    }

    public static function textarea(mixed $v): string
    {
        return is_scalar($v) ? sanitize_textarea_field((string) $v) : '';
    }

    public static function url(mixed $v): string
    {
        return is_scalar($v) ? esc_url_raw((string) $v) : '';
    }

    public static function int(mixed $v): int
    {
        return absint($v);
    }

    public static function enum(mixed $v, array $allowed, string $default): string
    {
        $val = is_scalar($v) ? (string) $v : '';
        return in_array($val, $allowed, true) ? $val : $default;
    }

    public static function html(mixed $v): string
    {
        return is_scalar($v) ? wp_kses_post((string) $v) : '';
    }

    public static function slug(mixed $v): string
    {
        return is_scalar($v) ? sanitize_title((string) $v) : '';
    }

    /**
     * Decode + validate JSON, returns array or null.
     */
    public static function json(mixed $v): ?array
    {
        if (is_array($v)) {
            return $v;
        }
        if (!is_string($v) || $v === '') {
            return null;
        }
        $decoded = json_decode($v, true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Validate regex pattern compiles.
     */
    public static function regexCompiles(string $pattern): bool
    {
        set_error_handler(static fn() => null);
        $ok = @preg_match($pattern, '') !== false;
        restore_error_handler();
        return $ok;
    }
}
