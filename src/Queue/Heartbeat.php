<?php

declare(strict_types=1);

namespace OziCrawler\Queue;

use OziCrawler\Db\Database;
use OziCrawler\Publish\PublishJobRepository;
use OziCrawler\Source\SourceRepository;

final class Heartbeat
{
    public function __construct(
        protected SourceRepository $sourceRepository,
        protected PublishJobRepository $publishJobRepository,
        protected Database $db
    ) {}

    public function handle(): void
    {
        $this->scheduleDueSources();
        $this->ensurePublishActionsScheduled();
        $this->recoverStuckJobs();
    }

    protected function scheduleDueSources(): void
    {
        if (!function_exists('as_has_scheduled_action')) {
            return;
        }
        $now = new \DateTimeImmutable();
        $dueSources = $this->sourceRepository->dueForRun($now);

        foreach ($dueSources as $source) {
            $args = ['source_id' => $source->id];
            if (!as_has_scheduled_action('ozc/crawl/source', $args, QueueBootstrapper::GROUP)) {
                as_enqueue_async_action('ozc/crawl/source', $args, QueueBootstrapper::GROUP);
            }
        }
    }

    protected function ensurePublishActionsScheduled(): void
    {
        if (!function_exists('as_has_scheduled_action')) {
            return;
        }
        $wpdb = $this->db->getWpdb();
        $table = $this->db->table('ozc_publish_jobs');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, draft_id FROM `{$table}` WHERE status = 'queued' AND scheduled_at <= %s",
            current_time('mysql', true)
        ));

        if (!is_array($rows)) {
            return;
        }
        foreach ($rows as $job) {
            $args = ['draft_id' => (int) $job->draft_id];
            if (!as_has_scheduled_action('ozc/publish/job', $args, QueueBootstrapper::GROUP)) {
                as_enqueue_async_action('ozc/publish/job', $args, QueueBootstrapper::GROUP);
            }
        }
    }

    protected function recoverStuckJobs(): void
    {
        $tenMinutesAgo = gmdate('Y-m-d H:i:s', time() - 600);
        $wpdb = $this->db->getWpdb();

        foreach (['ozc_rewrite_jobs', 'ozc_publish_jobs', 'ozc_media_jobs'] as $t) {
            $table = $this->db->table($t);
            $wpdb->query($wpdb->prepare(
                "UPDATE `{$table}` SET status = 'queued' WHERE status = 'running' AND updated_at < %s",
                $tenMinutesAgo
            ));
        }
    }
}
