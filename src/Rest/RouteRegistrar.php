<?php

declare(strict_types=1);

namespace OziCrawler\Rest;

use OziCrawler\Container;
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

final class RouteRegistrar
{
    private const NAMESPACE = 'ozicrawler/v1';

    public function __construct(private Container $container) {}

    public function registerRoutes(): void
    {
        $controllers = [
            SourceRest::class,
            PromptRest::class,
            ModelRest::class,
            SettingsRest::class,
            KeyRest::class,
            ProxyRest::class,
            HealthRest::class,
            MaintenanceRest::class,
            LabRest::class,
            DraftRest::class,
            RouteRest::class,
            QueueRest::class,
            LogRest::class,
            StatsRest::class,
        ];

        foreach ($controllers as $controllerClass) {
            $controller = $this->container->get($controllerClass);
            $controller->registerRoutes(self::NAMESPACE);
        }
    }
}
