<?php

declare(strict_types=1);

namespace OziCrawler\Admin\Controller;

use OziCrawler\Db\Database;
use OziCrawler\Model\ModelService;
use OziCrawler\Observability\HealthService;
use OziCrawler\Prompt\PromptService;
use OziCrawler\Security\Encryption;

final class DashboardController
{
    public function __construct(
        private Database $db,
        private HealthService $health,
        private PromptService $prompts,
        private ModelService $models
    ) {}

    public function render(): void
    {
        $stats   = $this->todayStats();
        $queue   = $this->queueDepth();
        $drafts  = $this->draftCounts();
        $keys    = $this->keyHealth();
        $sources = $this->sourceCounts();
        $errors  = $this->recentErrors();
        $health  = $this->health->snapshot();

        $counts = [
            'prompts' => $this->prompts->count(),
            'models'  => $this->models->count(),
        ];

        $encryptionOk = Encryption::isAvailable();

        $view_path = dirname(__DIR__) . '/View/dashboard.php';
        if (file_exists($view_path)) {
            require $view_path;
        }
    }

    /** @return array<string, int> */
    private function todayStats(): array
    {
        $wpdb  = $this->db->getWpdb();
        $table = $this->db->table('ozc_rate_counters');
        $day   = gmdate('Ymd');
        $out   = [];
        foreach (['crawl', 'rewrite', 'publish'] as $metric) {
            $out[$metric] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(counter), 0) FROM `{$table}`
                  WHERE scope = 'system' AND metric = %s AND window_kind = 'day' AND window_key = %s",
                $metric,
                $day
            ));
        }
        return $out;
    }

    /** @return array<string, array<string, int>> */
    private function queueDepth(): array
    {
        $wpdb = $this->db->getWpdb();
        $out  = [];
        $map  = [
            'rewrite' => 'ozc_rewrite_jobs',
            'publish' => 'ozc_publish_jobs',
            'media'   => 'ozc_media_jobs',
        ];
        foreach ($map as $key => $tableName) {
            $table = $this->db->table($tableName);
            $out[$key] = [
                'queued'  => (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table}` WHERE status = 'queued'"),
                'running' => (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table}` WHERE status = 'running'"),
                'failed'  => (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table}` WHERE status = 'failed'"),
            ];
        }
        return $out;
    }

    /** @return array<string, int> */
    private function draftCounts(): array
    {
        $wpdb  = $this->db->getWpdb();
        $table = $this->db->table('ozc_drafts');
        $rows  = $wpdb->get_results(
            "SELECT state, COUNT(*) AS c FROM `{$table}` GROUP BY state",
            ARRAY_A
        ) ?: [];
        $out = ['new' => 0, 'rewriting' => 0, 'rewritten' => 0, 'publishing' => 0, 'published' => 0, 'failed' => 0];
        foreach ($rows as $r) {
            $out[$r['state']] = (int) $r['c'];
        }
        return $out;
    }

    /** @return array<string, int> */
    private function keyHealth(): array
    {
        $wpdb  = $this->db->getWpdb();
        $table = $this->db->table('ozc_provider_keys');
        $rows  = $wpdb->get_results(
            "SELECT status, COUNT(*) AS c FROM `{$table}` GROUP BY status",
            ARRAY_A
        ) ?: [];
        $out = ['active' => 0, 'cooling' => 0, 'exhausted' => 0, 'invalid' => 0, 'banned' => 0, 'disabled' => 0];
        foreach ($rows as $r) {
            $out[$r['status']] = (int) $r['c'];
        }
        return $out;
    }

    /** @return array<string, int> */
    private function sourceCounts(): array
    {
        $wpdb  = $this->db->getWpdb();
        $table = $this->db->table('ozc_sources');
        $rows  = $wpdb->get_results(
            "SELECT status, COUNT(*) AS c FROM `{$table}` GROUP BY status",
            ARRAY_A
        ) ?: [];
        $out = ['active' => 0, 'paused' => 0, 'unhealthy' => 0, 'archived' => 0];
        foreach ($rows as $r) {
            $out[$r['status']] = (int) $r['c'];
        }
        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    private function recentErrors(): array
    {
        $wpdb  = $this->db->getWpdb();
        $table = $this->db->table('ozc_logs');
        $rows  = $wpdb->get_results(
            "SELECT id, level, channel, event, message, created_at
               FROM `{$table}`
              WHERE level IN ('error', 'critical')
              ORDER BY id DESC LIMIT 10",
            ARRAY_A
        ) ?: [];
        return $rows;
    }
}
