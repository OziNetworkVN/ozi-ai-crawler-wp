<?php

declare(strict_types=1);

namespace OziCrawler\Observability;

use OziCrawler\Db\Database;
use OziCrawler\Security\Encryption;

/**
 * Health metrics per docs/15-logging-and-cleanup.md §15.11.
 */
final class HealthService
{
    public function __construct(private Database $db) {}

    public function snapshot(): array
    {
        $today = gmdate('Ymd');

        return [
            'queue' => [
                'pending_rewrite' => $this->count('ozc_rewrite_jobs', "status='queued'"),
                'pending_publish' => $this->count('ozc_publish_jobs', "status='queued'"),
                'pending_media'   => $this->count('ozc_media_jobs', "status='queued'"),
                'failed'          => $this->count('ozc_rewrite_jobs', "status='failed'")
                                   + $this->count('ozc_publish_jobs', "status='failed'")
                                   + $this->count('ozc_media_jobs', "status='failed'"),
            ],
            'sources' => [
                'active'    => $this->count('ozc_sources', "status='active'"),
                'unhealthy' => $this->count('ozc_sources', "status='unhealthy'"),
            ],
            'keys' => [
                'active'  => $this->count('ozc_provider_keys', "status='active'"),
                'cooling' => $this->count('ozc_provider_keys', "status='cooling'"),
                'invalid' => $this->count('ozc_provider_keys', "status='invalid'"),
            ],
            'proxies' => [
                'active' => $this->count('ozc_proxies', "status='active'"),
                'dead'   => $this->count('ozc_proxies', "status='dead'"),
            ],
            'today' => [
                'crawled'   => $this->counterSum('crawl', 'day', $today),
                'rewritten' => $this->counterSum('rewrite', 'day', $today),
                'published' => $this->counterSum('publish', 'day', $today),
            ],
            'security' => [
                'encryption_key_present' => Encryption::isAvailable(),
                'encryption_fingerprint' => Encryption::keyFingerprint(),
            ],
        ];
    }

    private function count(string $table, string $where): int
    {
        global $wpdb;
        $name = $this->db->table($table);
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$name}` WHERE {$where}");
    }

    private function counterSum(string $metric, string $window, string $windowKey): int
    {
        global $wpdb;
        $name = $this->db->table('ozc_rate_counters');
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(counter),0) FROM `{$name}` WHERE scope='system' AND metric=%s AND window_kind=%s AND window_key=%s",
            $metric,
            $window,
            $windowKey
        ));
    }
}
