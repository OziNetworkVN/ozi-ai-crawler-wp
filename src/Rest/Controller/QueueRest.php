<?php

declare(strict_types=1);

namespace OziCrawler\Rest\Controller;

use OziCrawler\Db\Database;
use OziCrawler\Observability\AuditService;
use OziCrawler\Rest\Guard;
use OziCrawler\Security\Sanitizer;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Queue inspection + management REST per §17.2.10.
 * Tracked tables: ozc_runs, ozc_rewrite_jobs, ozc_publish_jobs, ozc_media_jobs.
 */
final class QueueRest
{
    private const TABLE_MAP = [
        'runs'    => 'ozc_runs',
        'rewrite' => 'ozc_rewrite_jobs',
        'publish' => 'ozc_publish_jobs',
        'media'   => 'ozc_media_jobs',
    ];

    public function __construct(
        private Database $db,
        private AuditService $audit
    ) {}

    public function registerRoutes(string $namespace): void
    {
        register_rest_route($namespace, '/queue/summary', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'summary'],
            'permission_callback' => Guard::permissionRead(),
        ]);

        register_rest_route($namespace, '/queue/jobs', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'jobs'],
            'permission_callback' => Guard::permissionRead(),
        ]);

        register_rest_route($namespace, '/queue/jobs/(?P<kind>[a-z]+)/(?P<id>\d+)/requeue', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'requeue'],
            'permission_callback' => Guard::permissionWrite(),
        ]);

        register_rest_route($namespace, '/queue/jobs/(?P<kind>[a-z]+)/(?P<id>\d+)/abandon', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'abandon'],
            'permission_callback' => Guard::permissionWrite(),
        ]);
    }

    public function summary(WP_REST_Request $request): WP_REST_Response
    {
        $wpdb = $this->db->getWpdb();
        $out = [];
        foreach (self::TABLE_MAP as $k => $t) {
            if ($k === 'runs') continue;
            $table = $this->db->table($t);
            $out[$k] = [
                'queued'  => (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table}` WHERE status = 'queued'"),
                'running' => (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table}` WHERE status = 'running'"),
                'failed'  => (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table}` WHERE status = 'failed'"),
                'done_24h'=> (int) $wpdb->get_var(
                    "SELECT COUNT(*) FROM `{$table}` WHERE status = 'done'
                       AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)"
                ),
            ];
        }
        return new WP_REST_Response($out, 200);
    }

    public function jobs(WP_REST_Request $request): WP_REST_Response
    {
        $kind   = Sanitizer::enum((string) $request->get_param('kind'), array_keys(self::TABLE_MAP), 'rewrite');
        $status = (string) $request->get_param('status');
        $per    = min(100, max(1, (int) ($request->get_param('per_page') ?: 25)));
        $page   = max(1, (int) $request->get_param('page'));
        $off    = ($page - 1) * $per;

        $table = $this->db->table(self::TABLE_MAP[$kind]);
        $wpdb  = $this->db->getWpdb();

        $where = '1=1';
        $args  = [];
        if ($status !== '') {
            $where .= ' AND status = %s';
            $args[] = $status;
        }
        $sql = "SELECT * FROM `{$table}` WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d";
        $args[] = $per;
        $args[] = $off;
        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$args));
        $total = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM `{$table}` WHERE {$where}",
            ...array_slice($args, 0, -2)
        ));

        return new WP_REST_Response(['items' => $rows ?: [], 'total' => $total], 200);
    }

    public function requeue(WP_REST_Request $request): WP_REST_Response
    {
        $kind = Sanitizer::enum((string) $request['kind'], array_keys(self::TABLE_MAP), '');
        if ($kind === '' || $kind === 'runs') {
            return new WP_REST_Response(['code' => 'ozc_invalid_kind'], 422);
        }
        $id = (int) $request['id'];
        $short = match ($kind) {
            'rewrite' => 'rewrite_jobs',
            'publish' => 'publish_jobs',
            'media'   => 'media_jobs',
            default   => null,
        };
        if (!$short) return new WP_REST_Response(['code' => 'ozc_invalid_kind'], 422);

        $this->db->update($short, ['status' => 'queued', 'error_code' => null, 'error_message' => null], ['id' => $id]);
        $this->audit->record('queue.requeue', sprintf('%s:%d', $kind, $id));
        return new WP_REST_Response(['requeued' => true], 200);
    }

    public function abandon(WP_REST_Request $request): WP_REST_Response
    {
        $kind = Sanitizer::enum((string) $request['kind'], array_keys(self::TABLE_MAP), '');
        if ($kind === '' || $kind === 'runs') {
            return new WP_REST_Response(['code' => 'ozc_invalid_kind'], 422);
        }
        $id = (int) $request['id'];
        $short = match ($kind) {
            'rewrite' => 'rewrite_jobs',
            'publish' => 'publish_jobs',
            'media'   => 'media_jobs',
            default   => null,
        };
        if (!$short) return new WP_REST_Response(['code' => 'ozc_invalid_kind'], 422);

        $this->db->update($short, ['status' => 'failed', 'error_code' => 'manual.abandon'], ['id' => $id]);
        $this->audit->record('queue.abandon', sprintf('%s:%d', $kind, $id));
        return new WP_REST_Response(['abandoned' => true], 200);
    }
}
