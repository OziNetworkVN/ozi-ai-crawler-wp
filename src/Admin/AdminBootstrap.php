<?php

declare(strict_types=1);

namespace OziCrawler\Admin;

use OziCrawler\Container;

final class AdminBootstrap
{
    public function __construct(
        private Container $container,
        private Menu $menu,
        private Assets $assets,
        private Notices $notices
    ) {}

    public function register(): void
    {
        if (!is_admin()) {
            return;
        }

        add_action('admin_menu', [$this->menu, 'register']);
        add_action('admin_enqueue_scripts', [$this->assets, 'register']);
        $this->notices->register();
    }
}
