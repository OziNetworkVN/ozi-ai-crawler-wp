<?php

declare(strict_types=1);

namespace OziCrawler\Rest\Controller;

use OziCrawler\Db\Database;
use OziCrawler\Draft\DraftService;
use OziCrawler\Observability\AuditService;
use OziCrawler\Publish\PublisherService;
use OziCrawler\Rest\Guard;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Drafts REST per §17.2.4.
 */
final class DraftRest
{
    public function __construct(
        private Database $db,
        private DraftService $drafts,
        private PublisherService $publisher,
        private AuditService $audit
    ) {}

    public function registerRoutes(string $namespace): void
    {
        register_rest_route($namespace, '/drafts', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'list'],
            'permission_callback' => Guard::permissionRead(),
        ]);

        register_rest_route($namespace, '/drafts/(?P<id>\d+)', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get'],
            'permission_callback' => Guard::permissionRead(),
        ]);

        register_rest_route($namespace, '/drafts/(?P<id>\d+)/rewrite', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'rewrite'],
            'permission_callback' => Guard::permissionWrite(),
        ]);

        register_rest_route($namespace, '/drafts/(?P<id>\d+)/approve', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'approve'],
            'permission_callback' => Guard::permissionWrite(),
        ]);

        register_rest_route($namespace, '/drafts/(?P<id>\d+)/abandon', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'abandon'],
            'permission_callback' => Guard::permissionWrite(),
        ]);
    }

    public function list(WP_REST_Request $request): WP_REST_Response
    {
        $wpdb = $this->db->getWpdb();
        $state = (string) $request->get_param('state');
        $per   = min(100, max(1, (int) ($request->get_param('per_page') ?: 20)));
        $page  = max(1, (int) $request->get_param('page'));
        $off   = ($page - 1) * $per;

        $where = '1=1';
        $args  = [];
        if ($state !== '') {
            $where .= ' AND state = %s';
            $args[] = $state;
        }
        $sql = "SELECT id, source_id, state, scheduled_publish_at, published_post_id, last_error, updated_at
                  FROM `{$this->db->table('ozc_drafts')}` WHERE {$where}
                 ORDER BY id DESC LIMIT %d OFFSET %d";
        $args[] = $per;
        $args[] = $off;
        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$args));
        return new WP_REST_Response(['items' => $rows ?: []], 200);
    }

    public function get(WP_REST_Request $request): WP_REST_Response
    {
        $draft = $this->drafts->find((int) $request['id']);
        if (!$draft) return new WP_REST_Response(['code' => 'ozc_not_found'], 404);
        return new WP_REST_Response([
            'id'                  => $draft->id,
            'source_id'           => $draft->source_id,
            'state'               => $draft->state,
            'rewritten_json'      => $draft->rewritten_json,
            'rewritten_hash'      => $draft->rewritten_hash,
            'rewritten_simhash'   => $draft->rewritten_simhash,
            'retry_count'         => $draft->retry_count,
            'scheduled_publish_at'=> $draft->scheduled_publish_at,
            'published_post_id'   => $draft->published_post_id,
            'last_error'          => $draft->last_error,
        ], 200);
    }

    public function rewrite(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        if (function_exists('as_enqueue_async_action')) {
            as_enqueue_async_action('ozc/rewrite/job', ['draft_id' => $id, 'attempt' => 0], 'ozicrawler');
        }
        $this->audit->record('draft.rewrite_force', 'draft:' . $id);
        return new WP_REST_Response(['queued' => true], 202);
    }

    public function approve(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        $postId = $this->publisher->publish($id);
        $this->audit->record('draft.approve', 'draft:' . $id, null, ['post_id' => $postId]);
        return new WP_REST_Response(['post_id' => $postId], 200);
    }

    public function abandon(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        $this->drafts->abandon($id, 'manual_abandon');
        $this->audit->record('draft.abandon', 'draft:' . $id);
        return new WP_REST_Response(['abandoned' => true], 200);
    }
}
