<?php

declare(strict_types=1);

namespace OziCrawler\Support;

/**
 * Bridge between dev (unscoped vendor) and release (Strauss-scoped vendor).
 *
 * Strauss is configured with `update_call_sites: false`, so src/ keeps the
 * original unscoped class names (e.g. `Opis\JsonSchema\Validator`). In the
 * release build, vendor packages live under `OziCrawler\Vendor\*`, so we
 * register aliases that map the unscoped name → scoped class. In dev, where
 * the unscoped class already exists, registration is a no-op.
 */
final class VendorAliases
{
    /** @var array<string, string> unscoped => scoped */
    private const ALIASES = [
        'Opis\JsonSchema\Validator' => 'OziCrawler\Vendor\Opis\JsonSchema\Validator',
        'Symfony\Component\DomCrawler\Crawler' => 'OziCrawler\Vendor\Symfony\Component\DomCrawler\Crawler',
    ];

    public static function register(): void
    {
        foreach (self::ALIASES as $unscoped => $scoped) {
            if (!class_exists($unscoped, false) && class_exists($scoped, true)) {
                class_alias($scoped, $unscoped);
            }
        }
    }
}
