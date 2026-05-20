<?php

declare(strict_types=1);

namespace OziCrawler\Queue;

use OziCrawler\Db\Database;
use OziCrawler\Observability\HealthService;
use OziCrawler\Observability\Logger;

/**
 * Cleanup jobs per docs/15-logging-and-cleanup.md §15.6.
 */
final class CleanupJobHandler
{
    public function __construct(
        private HealthService $healthService,
        private Database $db,
        private Logger $logger
    ) {}

    public function handleDaily(): void
    {
        $this->purgeLogs();
        $this->purgeOldJobs();
        $this->logger->info('cron', 'cron.cleanup_daily');
    }

    public function handleHourly(): void
    {
        // Reset stuck running jobs > 10 min (also done by heartbeat, idempotent).
        $wpdb = $this->db->getWpdb();
        $tenMinAgo = gmdate('Y-m-d H:i:s', time() - 600);
        foreach (['ozc_rewrite_jobs', 'ozc_publish_jobs', 'ozc_media_jobs'] as $t) {
            $table = $this->db->table($t);
            $wpdb->query($wpdb->prepare(
                "UPDATE `{$table}` SET status = 'queued' WHERE status = 'running' AND updated_at < %s",
                $tenMinAgo
            ));
        }
        $this->logger->info('cron', 'cron.cleanup_hourly');
    }

    private function purgeLogs(): void
    {
        $wpdb = $this->db->getWpdb();
        $table = $this->db->table('ozc_logs');

        $retention = [
            "level IN ('debug','info') AND created_at < " . $this->ago(7),
            "level IN ('notice','warning') AND created_at < " . $this->ago(14),
            "level = 'error' AND created_at < " . $this->ago(30),
            "level = 'critical' AND created_at < " . $this->ago(90),
        ];
        foreach ($retention as $where) {
            // DELETE ... LIMIT 5000 loop to avoid long locks (§15.9).
            do {
                $deleted = $wpdb->query("DELETE FROM `{$table}` WHERE {$where} LIMIT 5000");
            } while ($deleted > 0);
        }
    }

    private function purgeOldJobs(): void
    {
        $wpdb = $this->db->getWpdb();
        $tables = [
            'ozc_rewrite_jobs' => 30,
            'ozc_publish_jobs' => 30,
            'ozc_media_jobs'   => 30,
            'ozc_runs'         => 90,
            'ozc_items_raw'    => 14,
        ];
        foreach ($tables as $shortName => $days) {
            $table = $this->db->table($shortName);
            $cutoff = $this->ago($days);
            do {
                $deleted = $wpdb->query("DELETE FROM `{$table}` WHERE created_at < {$cutoff} LIMIT 5000");
            } while ($deleted > 0);
        }
    }

    private function ago(int $days): string
    {
        return "'" . gmdate('Y-m-d H:i:s', time() - $days * 86400) . "'";
    }
}
