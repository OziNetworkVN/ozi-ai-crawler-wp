<?php

declare(strict_types=1);

namespace OziCrawler\Admin;

use OziCrawler\Security\Capabilities;
use OziCrawler\Security\Encryption;

/**
 * Admin notices per docs/16 + docs/18 §18.6.
 * - Persistent red banner when OZC_ENCRYPTION_KEY missing.
 * - Persistent yellow banner before legal accept (Phase 3 wizard).
 */
final class Notices
{
    public function register(): void
    {
        add_action('admin_notices', [$this, 'render']);
    }

    public function render(): void
    {
        if (!Capabilities::userCan()) {
            return;
        }

        if (!Encryption::isAvailable()) {
            $sample = 'define(\'OZC_ENCRYPTION_KEY\', \'' . Encryption::generateKey() . '\');';
            printf(
                '<div class="notice notice-error"><p><strong>%s</strong> %s</p><p><code style="word-break:break-all;">%s</code></p></div>',
                esc_html__('OziCrawler:', 'ozicrawler'),
                esc_html__('OZC_ENCRYPTION_KEY is missing in wp-config.php — API key and proxy storage is disabled. Add this line to wp-config.php and reload:', 'ozicrawler'),
                esc_html($sample)
            );
        }

        if (!get_option('ozc_legal_accepted_at')) {
            $url = admin_url('admin.php?page=ozicrawler-onboarding');
            printf(
                '<div class="notice notice-warning"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
                esc_html__('OziCrawler:', 'ozicrawler'),
                esc_html__('First-time setup required.', 'ozicrawler'),
                esc_url($url),
                esc_html__('Open onboarding →', 'ozicrawler')
            );
        }
    }
}
