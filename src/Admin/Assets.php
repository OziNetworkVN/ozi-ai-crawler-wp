<?php

declare(strict_types=1);

namespace OziCrawler\Admin;

final class Assets
{
    public function register(): void
    {
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'ozicrawler') === false) {
            return;
        }

        $url   = plugin_dir_url(\OziCrawler\Plugin::file());
        $ver   = (string) (defined('OZICRAWLER_VERSION') ? OZICRAWLER_VERSION : '1.0.0');

        // Alpine.js — bundled locally if present, else CDN fallback.
        $alpineLocal = \OziCrawler\Plugin::dir() . 'assets/admin/js/alpine.min.js';
        if (file_exists($alpineLocal)) {
            wp_enqueue_script('alpinejs', $url . 'assets/admin/js/alpine.min.js', [], '3.13.0', true);
        } else {
            wp_enqueue_script('alpinejs', 'https://unpkg.com/alpinejs@3.13.0/dist/cdn.min.js', [], '3.13.0', true);
        }
        // Defer attribute so Alpine inits after DOM ready
        add_filter('script_loader_tag', function ($tag, $handle) {
            if ($handle === 'alpinejs' && strpos($tag, ' defer') === false) {
                return str_replace(' src=', ' defer src=', $tag);
            }
            return $tag;
        }, 10, 2);

        wp_enqueue_style(
            'ozicrawler-admin',
            $url . 'assets/admin/css/admin.css',
            [],
            $ver
        );

        wp_enqueue_script(
            'ozicrawler-admin',
            $url . 'assets/admin/js/admin.js',
            ['wp-i18n'],
            $ver,
            true
        );

        wp_localize_script('ozicrawler-admin', 'ozcAdmin', [
            'restUrl'   => esc_url_raw(rest_url('ozicrawler/v1/')),
            'nonce'     => wp_create_nonce('wp_rest'),
            'adminUrl'  => admin_url('admin.php'),
            'page'      => isset($_GET['page']) ? sanitize_text_field((string) $_GET['page']) : '',
            'i18n'      => [
                'confirmDelete' => __('Are you sure you want to delete this item?', 'ozicrawler'),
                'saved'         => __('Saved.', 'ozicrawler'),
                'error'         => __('Error.', 'ozicrawler'),
                'testing'       => __('Testing...', 'ozicrawler'),
            ],
        ]);

        if ($this->isEditorNeeded($screen->id)) {
            wp_enqueue_code_editor(['type' => 'application/json']);
            wp_enqueue_script('wp-theme-plugin-editor');
            wp_enqueue_style('wp-codemirror');
        }
    }

    private function isEditorNeeded(string $screenId): bool
    {
        $pages = ['sources', 'lab', 'prompts', 'models', 'settings'];
        foreach ($pages as $page) {
            if (strpos($screenId, 'ozicrawler-' . $page) !== false) {
                return true;
            }
        }
        return false;
    }
}
