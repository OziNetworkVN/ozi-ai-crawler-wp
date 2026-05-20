<?php

declare(strict_types=1);

namespace OziCrawler\Admin\Controller;

/**
 * Admin Dashboard Controller
 */
class DashboardController
{
    /**
     * Render the dashboard page
     */
    public function render(): void
    {
        // Simple view loading for now
        $view_path = dirname(__DIR__) . '/View/dashboard.php';
        if (file_exists($view_path)) {
            require_once $view_path;
        } else {
            echo '<div class="wrap"><h1>' . __('OziCrawler Dashboard', 'ozicrawler') . '</h1><p>Work in progress.</p></div>';
        }
    }
}
