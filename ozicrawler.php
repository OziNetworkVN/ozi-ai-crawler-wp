<?php
/**
 * Plugin Name: OziCrawlerWP
 * Plugin URI:  https://github.com/ozicrawler/ozicrawlerwp
 * Description: Auto-crawl multi-source → mapping → draft → AI rewrite (JSON-strict) → schedule publish.
 * Version:     1.0.0
 * Author:      OziCrawler Team
 * Author URI:  https://ozicrawler.com
 * License:     GPL-2.0+
 * Text Domain: ozicrawler
 * Domain Path: /languages
 * Requires PHP: 8.1
 * Requires at least: 6.2
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('OZICRAWLER_FILE', __FILE__);
define('OZICRAWLER_VERSION', '1.0.0');

// Load Action Scheduler early so its highest-version selector picks the best
// bundled copy across all active plugins. Spec §23.8.4.
if (file_exists(__DIR__ . '/vendor/woocommerce/action-scheduler/action-scheduler.php')) {
    require_once __DIR__ . '/vendor/woocommerce/action-scheduler/action-scheduler.php';
}

if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

// Bootstrap after plugins_loaded so AS has finalised its version.
add_action('plugins_loaded', static function (): void {
    try {
        \OziCrawler\Plugin::boot(OZICRAWLER_FILE);
    } catch (\Throwable $e) {
        if (function_exists('error_log')) {
            error_log('OziCrawler boot failed: ' . $e->getMessage());
        }
        if (defined('WP_DEBUG') && WP_DEBUG && is_admin()) {
            add_action('admin_notices', static function () use ($e): void {
                printf(
                    '<div class="notice notice-error"><p><strong>OziCrawler:</strong> %s</p></div>',
                    esc_html($e->getMessage())
                );
            });
        }
    }
}, 20);

register_activation_hook(__FILE__, static function (): void {
    // Add capability immediately so admin can access settings even before first boot.
    if (class_exists(\OziCrawler\Security\Capabilities::class)) {
        \OziCrawler\Security\Capabilities::addOnActivation();
    }

    // Run migrations early.
    try {
        if (class_exists(\OziCrawler\Db\Migration\MigrationRunner::class)
            && class_exists(\OziCrawler\Db\Database::class)) {
            $runner = new \OziCrawler\Db\Migration\MigrationRunner(new \OziCrawler\Db\Database());
            $runner->run([
                new \OziCrawler\Db\Migration\V0001_InitSchema(),
            ]);
        }
    } catch (\Throwable $e) {
        if (function_exists('error_log')) {
            error_log('OziCrawler migration failed on activation: ' . $e->getMessage());
        }
    }

    // Schedule recurring AS actions.
    if (class_exists(\OziCrawler\Queue\QueueBootstrapper::class)) {
        \OziCrawler\Queue\QueueBootstrapper::onActivation();
    }
});

register_deactivation_hook(__FILE__, static function (): void {
    if (class_exists(\OziCrawler\Queue\QueueBootstrapper::class)) {
        \OziCrawler\Queue\QueueBootstrapper::onDeactivation();
    }
});
