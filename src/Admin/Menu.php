<?php

declare(strict_types=1);

namespace OziCrawler\Admin;

use OziCrawler\Admin\Controller\DashboardController;
use OziCrawler\Admin\Controller\DraftsController;
use OziCrawler\Admin\Controller\KeysController;
use OziCrawler\Admin\Controller\LabController;
use OziCrawler\Admin\Controller\LogsController;
use OziCrawler\Admin\Controller\MaintenanceController;
use OziCrawler\Admin\Controller\MediaController;
use OziCrawler\Admin\Controller\ModelsController;
use OziCrawler\Admin\Controller\OnboardingController;
use OziCrawler\Admin\Controller\PromptsController;
use OziCrawler\Admin\Controller\ProxiesController;
use OziCrawler\Admin\Controller\PublishingController;
use OziCrawler\Admin\Controller\QueueController;
use OziCrawler\Admin\Controller\SettingsController;
use OziCrawler\Admin\Controller\SourcesController;
use OziCrawler\Container;
use OziCrawler\Security\Capabilities;

final class Menu
{
    private const SLUG = 'ozicrawler';

    public function __construct(private Container $container) {}

    public function register(): void
    {
        $cap = Capabilities::MANAGE;

        add_menu_page(
            __('OziCrawler', 'ozicrawler'),
            __('OziCrawler', 'ozicrawler'),
            $cap,
            self::SLUG,
            [$this->container->get(DashboardController::class), 'render'],
            'dashicons-rss',
            30
        );

        $this->sub('dashboard',   __('Dashboard', 'ozicrawler'),        DashboardController::class, 'render', self::SLUG);
        $this->sub('sources',     __('Sources', 'ozicrawler'),          SourcesController::class, 'render');
        $this->sub('lab',         __('Extraction Lab', 'ozicrawler'),   LabController::class, 'render');
        $this->sub('prompts',     __('Prompt Profiles', 'ozicrawler'),  PromptsController::class, 'render');
        $this->sub('models',      __('Model Profiles', 'ozicrawler'),   ModelsController::class, 'render');
        $this->sub('keys',        __('API Keys', 'ozicrawler'),         KeysController::class, 'render');
        $this->sub('proxies',     __('Proxies', 'ozicrawler'),          ProxiesController::class, 'render');
        $this->sub('queue',       __('Queue', 'ozicrawler'),            QueueController::class, 'render');
        $this->sub('drafts',      __('Drafts', 'ozicrawler'),           DraftsController::class, 'render');
        $this->sub('logs',        __('Logs', 'ozicrawler'),             LogsController::class, 'render');
        $this->sub('publishing',  __('Publishing', 'ozicrawler'),       PublishingController::class, 'render');
        $this->sub('media',       __('Media', 'ozicrawler'),            MediaController::class, 'render');
        $this->sub('maintenance', __('Maintenance', 'ozicrawler'),      MaintenanceController::class, 'render');
        $this->sub('settings',    __('Settings', 'ozicrawler'),         SettingsController::class, 'render');

        // Hidden: onboarding (linked via notice)
        add_submenu_page(
            null,
            __('Onboarding', 'ozicrawler'),
            __('Onboarding', 'ozicrawler'),
            $cap,
            self::SLUG . '-onboarding',
            [$this->container->get(OnboardingController::class), 'render']
        );
    }

    private function sub(string $slug, string $title, string $controllerClass, string $method, string $parent = self::SLUG): void
    {
        add_submenu_page(
            $parent,
            $title,
            $title,
            Capabilities::MANAGE,
            self::SLUG . '-' . $slug,
            [$this->container->get($controllerClass), $method]
        );
    }
}
