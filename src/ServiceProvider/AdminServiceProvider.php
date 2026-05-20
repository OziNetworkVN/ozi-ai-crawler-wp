<?php

declare(strict_types=1);

namespace OziCrawler\ServiceProvider;

use OziCrawler\Admin\AdminBootstrap;
use OziCrawler\Admin\Assets;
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
use OziCrawler\Admin\Menu;
use OziCrawler\Admin\Notices;
use OziCrawler\Container;
use OziCrawler\Db\Database;
use OziCrawler\Model\ModelService;
use OziCrawler\Observability\AuditService;
use OziCrawler\Observability\HealthService;
use OziCrawler\Prompt\PromptService;
use OziCrawler\Settings\Settings;

final class AdminServiceProvider implements ServiceProviderInterface
{
    public function __construct(protected Container $container) {}

    public function register(): void
    {
        $c = $this->container;

        $c->singleton(Assets::class, fn() => new Assets());
        $c->singleton(Notices::class, fn() => new Notices());
        $c->singleton(Menu::class, fn($c) => new Menu($c));

        // Simple controllers (no deps)
        $c->singleton(DashboardController::class, fn($c) => new DashboardController(
            $c->get(Database::class),
            $c->get(HealthService::class),
            $c->get(PromptService::class),
            $c->get(ModelService::class)
        ));
        $c->singleton(SourcesController::class, fn() => new SourcesController());
        $c->singleton(PromptsController::class, fn() => new PromptsController());
        $c->singleton(ModelsController::class, fn() => new ModelsController());
        $c->singleton(SettingsController::class, fn() => new SettingsController());
        $c->singleton(LabController::class, fn() => new LabController());

        // Service-aware controllers
        $c->singleton(KeysController::class,        fn($c) => new KeysController($c->get(Database::class)));
        $c->singleton(ProxiesController::class,     fn($c) => new ProxiesController($c->get(Database::class)));
        $c->singleton(QueueController::class,       fn($c) => new QueueController($c->get(Database::class)));
        $c->singleton(DraftsController::class,      fn($c) => new DraftsController($c->get(Database::class)));
        $c->singleton(LogsController::class,        fn($c) => new LogsController($c->get(Database::class)));
        $c->singleton(MaintenanceController::class, fn($c) => new MaintenanceController($c->get(HealthService::class)));
        $c->singleton(PublishingController::class,  fn($c) => new PublishingController(
            $c->get(Settings::class),
            $c->get(AuditService::class)
        ));
        $c->singleton(MediaController::class,       fn($c) => new MediaController(
            $c->get(Settings::class),
            $c->get(Database::class),
            $c->get(AuditService::class)
        ));
        $c->singleton(OnboardingController::class,  fn($c) => new OnboardingController(
            $c->get(AuditService::class)
        ));

        $c->singleton(AdminBootstrap::class, fn($c) => new AdminBootstrap(
            $c,
            $c->get(Menu::class),
            $c->get(Assets::class),
            $c->get(Notices::class)
        ));

        $c->get(AdminBootstrap::class)->register();
    }
}
