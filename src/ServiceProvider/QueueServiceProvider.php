<?php

declare(strict_types=1);

namespace OziCrawler\ServiceProvider;

use OziCrawler\Container;
use OziCrawler\Db\Database;
use OziCrawler\Dedupe\DedupeService;
use OziCrawler\Draft\DraftService;
use OziCrawler\Extraction\ExtractionService;
use OziCrawler\Mapping\MappingService;
use OziCrawler\Media\MediaService;
use OziCrawler\Observability\HealthService;
use OziCrawler\Observability\Logger;
use OziCrawler\Publish\PublisherService;
use OziCrawler\Publish\PublishJobRepository;
use OziCrawler\Queue\CleanupJobHandler;
use OziCrawler\Queue\CrawlJobHandler;
use OziCrawler\Queue\ExtractJobHandler;
use OziCrawler\Queue\Heartbeat;
use OziCrawler\Queue\MediaJobHandler;
use OziCrawler\Queue\PublishJobHandler;
use OziCrawler\Queue\QueueBootstrapper;
use OziCrawler\Queue\RewriteJobHandler;
use OziCrawler\Rewrite\RewriteService;
use OziCrawler\Source\Adapter\AdapterRegistry;
use OziCrawler\Source\SourceRepository;
use OziCrawler\Source\SourceService;

final class QueueServiceProvider implements ServiceProviderInterface
{
    public function __construct(protected Container $container) {}

    public function register(): void
    {
        $c = $this->container;

        $c->singleton(QueueBootstrapper::class, fn($c) => new QueueBootstrapper($c));

        $c->singleton(Heartbeat::class, fn($c) => new Heartbeat(
            $c->get(SourceRepository::class),
            $c->get(PublishJobRepository::class),
            $c->get(Database::class)
        ));

        $c->singleton(CrawlJobHandler::class, fn($c) => new CrawlJobHandler(
            $c->get(SourceService::class),
            $c->get(SourceRepository::class),
            $c->get(ExtractionService::class),
            $c->get(AdapterRegistry::class),
            $c->get(Database::class),
            $c->get(Logger::class)
        ));

        $c->singleton(ExtractJobHandler::class, fn($c) => new ExtractJobHandler(
            $c->get(ExtractionService::class),
            $c->get(MappingService::class),
            $c->get(DedupeService::class),
            $c->get(DraftService::class),
            $c->get(SourceRepository::class),
            $c->get(Database::class),
            $c->get(Logger::class)
        ));

        $c->singleton(RewriteJobHandler::class, fn($c) => new RewriteJobHandler(
            $c->get(RewriteService::class)
        ));

        $c->singleton(PublishJobHandler::class, fn($c) => new PublishJobHandler(
            $c->get(PublisherService::class),
            $c->get(Logger::class)
        ));

        $c->singleton(MediaJobHandler::class, fn($c) => new MediaJobHandler(
            $c->get(MediaService::class),
            $c->get(Logger::class)
        ));

        $c->singleton(CleanupJobHandler::class, fn($c) => new CleanupJobHandler(
            $c->get(HealthService::class),
            $c->get(Database::class),
            $c->get(Logger::class)
        ));
    }
}
