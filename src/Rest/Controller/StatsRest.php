<?php

declare(strict_types=1);

namespace OziCrawler\Rest\Controller;

use OziCrawler\Db\Database;
use OziCrawler\Rest\Guard;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Stats REST per §17.2.12. Aggregates from ozc_rate_counters.
 */
final class StatsRest
{
    public function __construct(private Database $db) {}

    public function registerRoutes(string $namespace): void
    {
        register_rest_route($namespace, '/stats/today', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'today'],
            'permission_callback' => Guard::permissionRead(),
        ]);

        register_rest_route($namespace, '/stats/24h', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'last24h'],
            'permission_callback' => Guard::permissionRead(),
        ]);

        register_rest_route($namespace, '/stats/7d', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'last7d'],
            'permission_callback' => Guard::permissionRead(),
        ]);
    }

    public function today(WP_REST_Request $request): WP_REST_Response
    {
        $day = gmdate('Ymd');
        return new WP_REST_Response([
            'crawl'   => $this->systemMetric('crawl',   'day', $day),
            'rewrite' => $this->systemMetric('rewrite', 'day', $day),
            'publish' => $this->systemMetric('publish', 'day', $day),
        ], 200);
    }

    public function last24h(WP_REST_Request $request): WP_REST_Response
    {
        $wpdb  = $this->db->getWpdb();
        $table = $this->db->table('ozc_rate_counters');

        $out = ['crawl' => [], 'rewrite' => [], 'publish' => []];
        foreach (array_keys($out) as $metric) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT window_key, counter FROM `{$table}`
                  WHERE scope = 'system' AND metric = %s AND window_kind = 'hour'
                    AND window_key >= %s
                  ORDER BY window_key ASC",
                $metric,
                gmdate('YmdH', time() - 24 * 3600)
            ));
            foreach ($rows ?: [] as $r) {
                $out[$metric][] = [
                    'hour'  => $r->window_key,
                    'count' => (int) $r->counter,
                ];
            }
        }
        return new WP_REST_Response($out, 200);
    }

    public function last7d(WP_REST_Request $request): WP_REST_Response
    {
        $wpdb  = $this->db->getWpdb();
        $table = $this->db->table('ozc_rate_counters');

        $out = ['crawl' => [], 'rewrite' => [], 'publish' => []];
        foreach (array_keys($out) as $metric) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT window_key, counter FROM `{$table}`
                  WHERE scope = 'system' AND metric = %s AND window_kind = 'day'
                    AND window_key >= %s
                  ORDER BY window_key ASC",
                $metric,
                gmdate('Ymd', time() - 7 * 86400)
            ));
            foreach ($rows ?: [] as $r) {
                $out[$metric][] = [
                    'day'   => $r->window_key,
                    'count' => (int) $r->counter,
                ];
            }
        }
        return new WP_REST_Response($out, 200);
    }

    private function systemMetric(string $metric, string $windowKind, string $windowKey): int
    {
        $wpdb = $this->db->getWpdb();
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(counter), 0) FROM `{$this->db->table('ozc_rate_counters')}`
              WHERE scope = 'system' AND metric = %s AND window_kind = %s AND window_key = %s",
            $metric, $windowKind, $windowKey
        ));
    }
}
