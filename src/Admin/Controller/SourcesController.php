<?php

declare(strict_types=1);

namespace OziCrawler\Admin\Controller;

/**
 * Admin Sources Controller
 */
class SourcesController
{
    /**
     * Render the sources list/edit page
     */
    public function render(): void
    {
        $this->loadView('sources');
    }

    /**
     * Render the extraction lab page
     */
    public function renderLab(): void
    {
        $this->loadView('lab');
    }

    /**
     * Render the mapping rules page
     */
    public function renderMapping(): void
    {
        $this->loadView('mapping');
    }

    /**
     * Helper to load a view
     */
    private function loadView(string $view): void
    {
        $view_path = dirname(__DIR__) . '/View/' . $view . '.php';
        if (file_exists($view_path)) {
            require_once $view_path;
        } else {
            echo '<div class="wrap"><h1>' . ucfirst($view) . '</h1><p>Work in progress.</p></div>';
        }
    }
}
