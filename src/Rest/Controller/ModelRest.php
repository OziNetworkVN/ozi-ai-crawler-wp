<?php

declare(strict_types=1);

namespace OziCrawler\Rest\Controller;

use OziCrawler\Model\ModelService;
use OziCrawler\Observability\AuditService;
use OziCrawler\Rest\Guard;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

final class ModelRest
{
    public function __construct(
        private ModelService $service,
        private AuditService $audit
    ) {}

    public function registerRoutes(string $namespace): void
    {
        register_rest_route($namespace, '/models', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'getItems'],
                'permission_callback' => Guard::permissionRead(),
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'createItem'],
                'permission_callback' => Guard::permissionWrite(),
            ],
        ]);

        register_rest_route($namespace, '/models/(?P<id>\d+)', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'getItem'],
                'permission_callback' => Guard::permissionRead(),
            ],
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'updateItem'],
                'permission_callback' => Guard::permissionWrite(),
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'deleteItem'],
                'permission_callback' => Guard::permissionWrite(),
            ],
        ]);

        register_rest_route($namespace, '/models/(?P<id>\d+)/test', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'testConnection'],
            'permission_callback' => Guard::permissionWrite(),
        ]);
    }

    public function getItems(WP_REST_Request $request): WP_REST_Response
    {
        $page    = max(1, (int) $request->get_param('page'));
        $perPage = min(100, max(1, (int) ($request->get_param('per_page') ?: 50)));
        return new WP_REST_Response([
            'items' => $this->service->list($page, $perPage),
            'total' => $this->service->count(),
        ], 200);
    }

    public function getItem(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $item = $this->service->get((int) $request['id']);
        if (!$item) {
            return new WP_Error('ozc_not_found', 'Model profile not found', ['status' => 404]);
        }
        return new WP_REST_Response($item, 200);
    }

    public function createItem(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            $item = $this->service->create($this->payload($request));
        } catch (\InvalidArgumentException $e) {
            return new WP_Error('ozc_invalid', $e->getMessage(), ['status' => 400]);
        }
        $this->audit->record('model.create', 'model:' . $item['id'], null, $item);
        return new WP_REST_Response($item, 201);
    }

    public function updateItem(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = (int) $request['id'];
        try {
            $item = $this->service->update($id, $this->payload($request));
        } catch (\InvalidArgumentException $e) {
            return new WP_Error('ozc_invalid', $e->getMessage(), ['status' => 400]);
        }
        $this->audit->record('model.update', 'model:' . $id, null, $item);
        return new WP_REST_Response($item, 200);
    }

    public function deleteItem(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        $ok = $this->service->delete($id);
        if ($ok) {
            $this->audit->record('model.delete', 'model:' . $id);
        }
        return new WP_REST_Response(['deleted' => $ok], 200);
    }

    public function testConnection(WP_REST_Request $request): WP_REST_Response
    {
        $modelId = (int) $request['id'];
        $keyId   = (int) ($request->get_param('key_id') ?? 0);
        if ($keyId <= 0) {
            return new WP_REST_Response([
                'ok'      => false,
                'message' => 'key_id is required',
            ], 200);
        }
        $result = $this->service->testConnection($modelId, $keyId);
        $this->audit->record('model.test', 'model:' . $modelId, null, $result);
        return new WP_REST_Response($result, 200);
    }

    /** @return array<string, mixed> */
    private function payload(WP_REST_Request $request): array
    {
        $params = $request->get_json_params();
        return is_array($params) ? $params : $request->get_params();
    }
}
