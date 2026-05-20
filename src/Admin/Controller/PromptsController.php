<?php

declare(strict_types=1);

namespace OziCrawler\Admin\Controller;

/**
 * Admin Prompt Profiles Controller
 */
class PromptsController
{
    /**
     * Render the prompt profiles page
     */
    public function render(): void
    {
        $view_path = dirname(__DIR__) . '/View/prompts.php';
        if (file_exists($view_path)) {
            require_once $view_path;
        } else {
            echo '<div class="wrap"><h1>' . __('Prompt Profiles', 'ozicrawler') . '</h1><p>Work in progress.</p></div>';
        }
    }
}
