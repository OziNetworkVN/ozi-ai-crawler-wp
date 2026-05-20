<?php

declare(strict_types=1);

namespace OziCrawler\Rest;

use OziCrawler\Security\Capabilities;
use OziCrawler\Security\Encryption;
use OziCrawler\Security\Nonce;
use WP_Error;
use WP_REST_Request;

/**
 * Centralised REST permission helpers per §18.1, §18.2, §18.6.
 *
 * - Capability check: manage_ozicrawler.
 * - Nonce check (X-WP-Nonce wp_rest) for mutating methods.
 * - Encryption kill-switch: routes tagged requireEncryption() return 503
 *   when OZC_ENCRYPTION_KEY is missing.
 */
final class Guard
{
    public static function permissionRead(): callable
    {
        return static fn(WP_REST_Request $req) => self::check($req, false, false);
    }

    public static function permissionWrite(): callable
    {
        return static fn(WP_REST_Request $req) => self::check($req, true, false);
    }

    /** For Keys/Proxies endpoints — require encryption key present. */
    public static function permissionEncrypted(bool $mutating = false): callable
    {
        return static fn(WP_REST_Request $req) => self::check($req, $mutating, true);
    }

    private static function check(WP_REST_Request $req, bool $mutating, bool $needEncryption): bool|WP_Error
    {
        if (!Capabilities::userCan()) {
            return new WP_Error('ozc_forbidden', 'Insufficient capability', ['status' => 403]);
        }

        if ($mutating && !Nonce::verifyRest($req)) {
            return new WP_Error('ozc_invalid_nonce', 'Invalid or missing nonce', ['status' => 403]);
        }

        if ($needEncryption && !Encryption::isAvailable()) {
            return new WP_Error(
                'ozc_encryption_key_missing',
                'OZC_ENCRYPTION_KEY must be defined in wp-config.php to manage API keys or proxies.',
                ['status' => 503]
            );
        }

        return true;
    }
}
