<?php

declare(strict_types=1);

namespace OziCrawler\Rest\Controller;

use OziCrawler\Db\Database;
use OziCrawler\Rest\Guard;
use OziCrawler\Security\Sanitizer;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Logs REST per §17.2.11. Filter + paginate + detail + CSV export.
 */
final class LogRest
{
    private const VALID_LEVELS = ['debug', 'info', 'notice', 'warning', 'error', 'critical'];

    public function __construct(private Database $db) {}

    public function registerRoutes(string $namespace): void
    {
        register_rest_route($namespace, '/logs', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'list'],
            'permission_callback' => Guard::permissionRead(),
        ]);

        register_rest_route($namespace, '/logs/(?P<id>\d+)', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get'],
            'permission_callback' => Guard::permissionRead(),
        ]);

        register_rest_route($namespace, '/logs/export.csv', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'exportCsv'],
            'permission_callback' => Guard::permissionRead(),
        ]);
    }

    public function list(WP_REST_Request $request): WP_REST_Response
    {
        $wpdb  = $this->db->getWpdb();
        $table = $this->db->table('ozc_logs');

        $channel  = Sanitizer::text($request->get_param('channel'));
        $level    = Sanitizer::enum((string) $request->get_param('level'), self::VALID_LEVELS, '');
        $sourceId = (int) $request->get_param('source_id');
        $draftId  = (int) $request->get_param('draft_id');
        $search   = Sanitizer::text($request->get_param('search'));
        $per      = min(100, max(1, (int) ($request->get_param('per_page') ?: 50)));
        $page     = max(1, (int) $request->get_param('page'));
        $off      = ($page - 1) * $per;

        $where = '1=1';
        $args  = [];
        if ($channel !== '')  { $where .= ' AND channel = %s';   $args[] = $channel; }
        if ($level !== '')    { $where .= ' AND level = %s';     $args[] = $level; }
        if ($sourceId > 0)    { $where .= ' AND source_id = %d'; $args[] = $sourceId; }
        if ($draftId > 0)     { $where .= ' AND draft_id = %d';  $args[] = $draftId; }
        if ($search !== '')   { $where .= ' AND (event LIKE %s OR message LIKE %s)'; $args[] = '%' . $wpdb->esc_like($search) . '%'; $args[] = '%' . $wpdb->esc_like($search) . '%'; }

        $sql = "SELECT id, level, channel, event, message, source_id, draft_id, job_id, created_at
                  FROM `{$table}` WHERE {$where}
                 ORDER BY id DESC LIMIT %d OFFSET %d";
        $args[] = $per;
        $args[] = $off;
        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$args));
        $total = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM `{$table}` WHERE {$where}",
            ...array_slice($args, 0, -2)
        ));

        $response = new WP_REST_Response(['items' => $rows ?: [], 'total' => $total], 200);
        $response->header('X-WP-Total', (string) $total);
        $response->header('X-WP-TotalPages', (string) (int) ceil($total / $per));
        return $response;
    }

    public function get(WP_REST_Request $request): WP_REST_Response
    {
        $wpdb = $this->db->getWpdb();
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM `{$this->db->table('ozc_logs')}` WHERE id = %d",
            (int) $request['id']
        ));
        if (!$row) return new WP_REST_Response(['code' => 'ozc_not_found'], 404);
        return new WP_REST_Response($row, 200);
    }

    public function exportCsv(WP_REST_Request $request): WP_REST_Response
    {
        $wpdb = $this->db->getWpdb();
        $rows = $wpdb->get_results(
            "SELECT id, level, channel, event, message, source_id, draft_id, created_at
               FROM `{$this->db->table('ozc_logs')}`
              ORDER BY id DESC LIMIT 10000"
        );

        $csv = "id,level,channel,event,message,source_id,draft_id,created_at\n";
        foreach ($rows ?: [] as $r) {
            $csv .= sprintf(
                '%d,%s,%s,%s,"%s",%s,%s,%s' . "\n",
                $r->id,
                $r->level,
                $r->channel,
                $r->event,
                str_replace('"', '""', (string) $r->message),
                $r->source_id ?? '',
                $r->draft_id ?? '',
                $r->created_at
            );
        }
        $response = new WP_REST_Response($csv, 200);
        $response->header('Content-Type', 'text/csv');
        $response->header('Content-Disposition', 'attachment; filename="ozc-logs.csv"');
        return $response;
    }
}
