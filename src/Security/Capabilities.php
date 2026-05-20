<?php

declare(strict_types=1);

namespace OziCrawler\Security;

/**
 * Plugin capability management.
 *
 * Spec: docs/18-security-capability-nonce.md §18.1
 *  - Capability: manage_ozicrawler
 *  - Granted to administrator on activation.
 *  - NOT removed on deactivation (preserve across re-activate).
 *  - Removed on uninstall.
 */
final class Capabilities
{
    public const MANAGE = 'manage_ozicrawler';

    public static function addOnActivation(): void
    {
        $role = get_role('administrator');
        if ($role && !$role->has_cap(self::MANAGE)) {
            $role->add_cap(self::MANAGE);
        }
    }

    public static function removeOnUninstall(): void
    {
        foreach (wp_roles()->roles as $name => $_def) {
            $role = get_role($name);
            if ($role && $role->has_cap(self::MANAGE)) {
                $role->remove_cap(self::MANAGE);
            }
        }
    }

    public static function userCan(): bool
    {
        return function_exists('current_user_can') && current_user_can(self::MANAGE);
    }
}
