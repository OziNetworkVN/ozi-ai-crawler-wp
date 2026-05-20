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
 * Route rules REST per §17.2.7.
 */
final class RouteRest
{
    public function __construct(
        private Database $db,
        private AuditService $audit
    ) {}

    public function registerRoutes(string $namespace): void
    {
        register_rest_route($namespace, '/routes', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'list'],
                'permission_callback' => Guard::permissionRead(),
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'create'],
                'permission_callback' => Guard::permissionWrite(),
            ],
        ]);

        register_rest_route($namespace, '/routes/(?P<id>\d+)', [
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'update'],
                'permission_callback' => Guard::permissionWrite(),
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'delete'],
                'permission_callback' => Guard::permissionWrite(),
            ],
        ]);

        register_rest_route($namespace, '/routes/reorder', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'reorder'],
            'permission_callback' => Guard::permissionWrite(),
        ]);
    }

    public function list(WP_REST_Request $request): WP_REST_Response
    {
        $wpdb = $this->db->getWpdb();
        $rows = $wpdb->get_results(
            "SELECT * FROM `{$this->db->table('ozc_route_rules')}` ORDER BY priority ASC, id ASC"
        );
        return new WP_REST_Response(['items' => $rows ?: []], 200);
    }

    public function create(WP_REST_Request $request): WP_REST_Response
    {
        $p = $request->get_json_params() ?: $request->get_params();
        $name     = Sanitizer::text($p['name'] ?? '');
        $priority = (int) ($p['priority'] ?? 100);
        $match    = Sanitizer::json($p['match'] ?? null) ?? [];
        $promptId = (int) ($p['prompt_profile_id'] ?? 0);
        $modelId  = (int) ($p['model_profile_id']  ?? 0);
        $fbId     = isset($p['fallback_model_profile_id']) ? (int) $p['fallback_model_profile_id'] : null;
        $keyFilter= Sanitizer::json($p['key_pool_filter'] ?? null);
        $policy   = Sanitizer::enum($p['proxy_policy'] ?? 'auto', ['auto', 'required', 'disabled'], 'auto');

        if ($name === '' || $promptId === 0 || $modelId === 0) {
            return new WP_REST_Response(['code' => 'ozc_invalid_input'], 422);
        }

        $id = $this->db->insert('route_rules', [
            'name'                       => $name,
            'priority'                   => $priority,
            'match_json'                 => (string) wp_json_encode($match),
            'prompt_profile_id'          => $promptId,
            'model_profile_id'           => $modelId,
            'fallback_model_profile_id'  => $fbId,
            'key_pool_filter_json'       => $keyFilter ? (string) wp_json_encode($keyFilter) : null,
            'proxy_policy'               => $policy,
            'is_active'                  => 1,
            'created_at'                 => gmdate('Y-m-d H:i:s'),
        ]);
        $this->audit->record('route.create', 'route:' . $id, null, ['name' => $name]);
        return new WP_REST_Response(['id' => (int) $id], 201);
    }

    public function update(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        $p  = $request->get_json_params() ?: $request->get_params();

        $data = [];
        if (isset($p['name']))      $data['name']      = Sanitizer::text($p['name']);
        if (isset($p['priority']))  $data['priority']  = (int) $p['priority'];
        if (isset($p['match']))     $data['match_json']= (string) wp_json_encode(Sanitizer::json($p['match']) ?? []);
        if (isset($p['is_active'])) $data['is_active'] = $p['is_active'] ? 1 : 0;
        if (isset($p['proxy_policy'])) $data['proxy_policy'] = Sanitizer::enum($p['proxy_policy'], ['auto', 'required', 'disabled'], 'auto');

        if ($data === []) return new WP_REST_Response(['code' => 'ozc_no_changes'], 200);

        $this->db->update('route_rules', $data, ['id' => $id]);
        $this->audit->record('route.update', 'route:' . $id, null, $data);
        return new WP_REST_Response(['updated' => true], 200);
    }

    public function delete(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        $this->db->delete('route_rules', ['id' => $id]);
        $this->audit->record('route.delete', 'route:' . $id);
        return new WP_REST_Response(['deleted' => true], 200);
    }

    public function reorder(WP_REST_Request $request): WP_REST_Response
    {
        $p = $request->get_json_params() ?: $request->get_params();
        $ids = is_array($p['order'] ?? null) ? array_map('intval', $p['order']) : [];
        $priority = 10;
        foreach ($ids as $id) {
            if ($id <= 0) continue;
            $this->db->update('route_rules', ['priority' => $priority], ['id' => $id]);
            $priority += 10;
        }
        $this->audit->record('route.reorder', null, null, ['order' => $ids]);
        return new WP_REST_Response(['reordered' => count($ids)], 200);
    }
}
