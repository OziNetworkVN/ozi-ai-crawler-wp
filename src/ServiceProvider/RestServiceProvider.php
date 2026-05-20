<?php

declare(strict_types=1);

namespace OziCrawler\ServiceProvider;

use OziCrawler\Container;
use OziCrawler\Db\Database;
use OziCrawler\Draft\DraftService;
use OziCrawler\Extraction\ExtractionService;
use OziCrawler\Observability\AuditService;
use OziCrawler\Observability\HealthService;
use OziCrawler\Publish\PublisherService;
use OziCrawler\Queue\CleanupJobHandler;
use OziCrawler\Rest\Controller\DraftRest;
use OziCrawler\Rest\Controller\HealthRest;
use OziCrawler\Rest\Controller\KeyRest;
use OziCrawler\Rest\Controller\LabRest;
use OziCrawler\Rest\Controller\LogRest;
use OziCrawler\Rest\Controller\MaintenanceRest;
use OziCrawler\Rest\Controller\ModelRest;
use OziCrawler\Rest\Controller\PromptRest;
use OziCrawler\Rest\Controller\ProxyRest;
use OziCrawler\Rest\Controller\QueueRest;
use OziCrawler\Rest\Controller\RouteRest;
use OziCrawler\Rest\Controller\SettingsRest;
use OziCrawler\Rest\Controller\SourceRest;
use OziCrawler\Rest\Controller\StatsRest;
use OziCrawler\Rest\RestBootstrap;
use OziCrawler\Rest\RouteRegistrar;
use OziCrawler\Model\ModelService;
use OziCrawler\Prompt\PromptService;
use OziCrawler\Security\Encryption;
use OziCrawler\Settings\Settings;
use OziCrawler\Source\SourceService;

final class RestServiceProvider implements ServiceProviderInterface
{
    public function __construct(protected Container $container) {}

    public function register(): void
    {
        $c = $this->container;

        $c->singleton(RouteRegistrar::class, fn($c) => new RouteRegistrar($c));

        $c->singleton(SourceRest::class, fn($c) => new SourceRest(
            $c->get(SourceService::class),
            $c->get(AuditService::class)
        ));
        $c->singleton(PromptRest::class, fn($c) => new PromptRest(
            $c->get(PromptService::class),
            $c->get(AuditService::class)
        ));
        $c->singleton(ModelRest::class, fn($c) => new ModelRest(
            $c->get(ModelService::class),
            $c->get(AuditService::class)
        ));
        $c->singleton(SettingsRest::class, fn($c) => new SettingsRest(
            $c->get(Settings::class),
            $c->get(AuditService::class)
        ));

        $c->singleton(KeyRest::class, fn($c) => new KeyRest(
            $c->get(Database::class),
            $c->get(Encryption::class),
            $c->get(AuditService::class)
        ));
        $c->singleton(ProxyRest::class, fn($c) => new ProxyRest(
            $c->get(Database::class),
            $c->get(Encryption::class),
            $c->get(AuditService::class)
        ));
        $c->singleton(HealthRest::class, fn($c) => new HealthRest($c->get(HealthService::class)));
        $c->singleton(MaintenanceRest::class, fn($c) => new MaintenanceRest(
            $c->get(CleanupJobHandler::class),
            $c->get(Database::class),
            $c->get(AuditService::class)
        ));

        $c->singleton(LabRest::class, fn($c) => new LabRest($c->get(ExtractionService::class)));
        $c->singleton(DraftRest::class, fn($c) => new DraftRest(
            $c->get(Database::class),
            $c->get(DraftService::class),
            $c->get(PublisherService::class),
            $c->get(AuditService::class)
        ));
        $c->singleton(RouteRest::class, fn($c) => new RouteRest(
            $c->get(Database::class),
            $c->get(AuditService::class)
        ));
        $c->singleton(QueueRest::class, fn($c) => new QueueRest(
            $c->get(Database::class),
            $c->get(AuditService::class)
        ));
        $c->singleton(LogRest::class, fn($c) => new LogRest($c->get(Database::class)));
        $c->singleton(StatsRest::class, fn($c) => new StatsRest($c->get(Database::class)));

        $c->singleton(RestBootstrap::class, fn($c) => new RestBootstrap($c->get(RouteRegistrar::class)));

        $c->get(RestBootstrap::class)->register();
    }
}
