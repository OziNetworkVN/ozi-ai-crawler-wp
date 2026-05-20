<?php

declare(strict_types=1);

namespace OziCrawler\Queue;

use OziCrawler\Container;

class QueueBootstrapper
{
    public const GROUP = 'ozicrawler';

    public function __construct(protected Container $container) {}

    public function register(): void
    {
        // Register Job Handlers
        add_action('ozc/heartbeat', [$this->container->get(Heartbeat::class), 'handle']);
        add_action('ozc/crawl/source', [$this->container->get(CrawlJobHandler::class), 'handle'], 10, 1);
        add_action('ozc/crawl/extract_item', [$this->container->get(ExtractJobHandler::class), 'handle'], 10, 1);
        add_action('ozc/rewrite/job', [$this->container->get(RewriteJobHandler::class), 'handle'], 10, 1);
        add_action('ozc/publish/job', [$this->container->get(PublishJobHandler::class), 'handle'], 10, 1);
        add_action('ozc/media/job', [$this->container->get(MediaJobHandler::class), 'handle'], 10, 1);
        add_action('ozc/cleanup/daily', [$this->container->get(CleanupJobHandler::class), 'handleDaily']);
        add_action('ozc/cleanup/hourly', [$this->container->get(CleanupJobHandler::class), 'handleHourly']);

        // Worker concurrency overrides
        add_filter('action_scheduler_queue_runner_concurrent_batches', [$this, 'getConcurrentBatches']);
        add_filter('action_scheduler_queue_runner_batch_size', [$this, 'getBatchSize']);
        add_filter('action_scheduler_queue_runner_time_limit', [$this, 'getTimeLimit']);
    }

    public static function onActivation(): void
    {
        if (!function_exists('as_has_scheduled_action')) {
            return;
        }

        if (!as_has_scheduled_action('ozc/heartbeat', [], self::GROUP)) {
            as_schedule_recurring_action(time(), 60, 'ozc/heartbeat', [], self::GROUP);
        }

        if (!as_has_scheduled_action('ozc/cleanup/daily', [], self::GROUP)) {
            as_schedule_recurring_action(strtotime('tomorrow 03:00'), DAY_IN_SECONDS, 'ozc/cleanup/daily', [], self::GROUP);
        }

        if (!as_has_scheduled_action('ozc/cleanup/hourly', [], self::GROUP)) {
            as_schedule_recurring_action(time(), HOUR_IN_SECONDS, 'ozc/cleanup/hourly', [], self::GROUP);
        }
    }

    public static function onDeactivation(): void
    {
        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions(null, [], self::GROUP);
        }
    }

    public function getConcurrentBatches(): int
    {
        return 1; // Default for 1 vCPU 1GB, can be made configurable later
    }

    public function getBatchSize(): int
    {
        return 10;
    }

    public function getTimeLimit(): int
    {
        return 30;
    }
}
