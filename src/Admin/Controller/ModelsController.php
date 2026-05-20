<?php

declare(strict_types=1);

namespace OziCrawler\Admin\Controller;

/**
 * Admin Model Profiles Controller
 */
class ModelsController
{
    /**
     * Render the model profiles page
     */
    public function render(): void
    {
        $view_path = dirname(__DIR__) . '/View/models.php';
        if (file_exists($view_path)) {
            require_once $view_path;
        } else {
            echo '<div class="wrap"><h1>' . __('Model Profiles', 'ozicrawler') . '</h1><p>Work in progress.</p></div>';
        }
    }
}
