<?php

declare(strict_types=1);

namespace OziCrawler\Security;

/**
 * Nonce helpers per docs/18-security-capability-nonce.md §18.2.
 *
 * - Admin form: action 'ozc_admin_form'
 * - AJAX: action 'ozc_ajax_<endpoint>'
 * - REST: native X-WP-Nonce (action 'wp_rest') — verified by WP automatically
 *   when permission_callback uses cookie auth. We additionally enforce explicit
 *   nonce on every mutating REST request for defense-in-depth.
 */
final class Nonce
{
    public const ADMIN_ACTION = 'ozc_admin_form';
    public const REST_ACTION  = 'wp_rest';

    public static function fieldName(): string
    {
        return '_ozc_nonce';
    }

    public static function adminField(): void
    {
        wp_nonce_field(self::ADMIN_ACTION, self::fieldName());
    }

    public static function verifyAdmin(): bool
    {
        $value = $_REQUEST[self::fieldName()] ?? '';
        return is_string($value) && wp_verify_nonce($value, self::ADMIN_ACTION) !== false;
    }

    public static function ajaxAction(string $endpoint): string
    {
        return 'ozc_ajax_' . $endpoint;
    }

    public static function verifyAjax(string $endpoint): bool
    {
        return check_ajax_referer(self::ajaxAction($endpoint), self::fieldName(), false) !== false;
    }

    /**
     * Verify REST nonce. Returns true on valid, false otherwise.
     * Called from REST permission_callback / pre-callback chain.
     */
    public static function verifyRest(\WP_REST_Request $request): bool
    {
        $nonce = $request->get_header('X-WP-Nonce');
        if (!$nonce) {
            $nonce = (string) $request->get_param('_wpnonce');
        }
        return is_string($nonce) && $nonce !== '' && wp_verify_nonce($nonce, self::REST_ACTION) !== false;
    }
}
