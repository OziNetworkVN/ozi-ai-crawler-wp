<?php

declare(strict_types=1);

namespace OziCrawler\Admin;

/**
 * Handles Admin Assets Enqueue
 */
class Assets
{
    /**
     * Register and enqueue admin assets
     */
    public function register(): void
    {
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'ozicrawler') === false) {
            return;
        }

        // Alpine.js from CDN for scaffolding (should be local in production)
        wp_enqueue_script('alpinejs', 'https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js', [], '3.13.0', true);

        wp_enqueue_style(
            'ozicrawler-admin',
            plugins_url('assets/admin/css/admin.css', \OziCrawler\Plugin::file()),
            [],
            '1.0.0'
        );

        wp_enqueue_script(
            'ozicrawler-admin',
            plugins_url('assets/admin/js/admin.js', \OziCrawler\Plugin::file()),
            ['alpinejs', 'jquery', 'wp-i18n'],
            '1.0.0',
            true
        );

        // Enqueue CodeMirror for specific pages if needed
        if ($this->is_editor_needed($screen->id)) {
            wp_enqueue_code_editor(['type' => 'application/json']);
        }
    }

    /**
     * Check if code editor is needed for current screen
     */
    private function is_editor_needed(string $screen_id): bool
    {
        $pages = ['sources', 'lab', 'prompts', 'models', 'settings'];
        foreach ($pages as $page) {
            if (strpos($screen_id, 'ozicrawler-' . $page) !== false) {
                return true;
            }
        }
        return false;
    }
}
