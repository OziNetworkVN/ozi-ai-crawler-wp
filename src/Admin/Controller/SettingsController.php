<?php

declare(strict_types=1);

namespace OziCrawler\Admin\Controller;

/**
 * Admin Settings Controller
 */
class SettingsController
{
    /**
     * Render the settings page
     */
    public function render(): void
    {
        $view_path = dirname(__DIR__) . '/View/settings.php';
        if (file_exists($view_path)) {
            require_once $view_path;
        } else {
            echo '<div class="wrap"><h1>' . __('Settings', 'ozicrawler') . '</h1><p>Work in progress.</p></div>';
        }
    }
}
