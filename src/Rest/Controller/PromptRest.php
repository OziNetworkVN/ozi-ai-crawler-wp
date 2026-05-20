<?php

declare(strict_types=1);

namespace OziCrawler\Rest\Controller;

use OziCrawler\Observability\AuditService;
use OziCrawler\Prompt\PromptService;
use OziCrawler\Rest\Guard;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

final class PromptRest
{
    public function __construct(
        private PromptService $service,
        private AuditService $audit
    ) {}

    public function registerRoutes(string $namespace): void
    {
        register_rest_route($namespace, '/prompts', [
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

        register_rest_route($namespace, '/prompts/(?P<id>\d+)', [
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
            return new WP_Error('ozc_not_found', 'Prompt profile not found', ['status' => 404]);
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
        $this->audit->record('prompt.create', 'prompt:' . $item['id'], null, $item);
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
        $this->audit->record('prompt.update', 'prompt:' . $id, null, $item);
        return new WP_REST_Response($item, 200);
    }

    public function deleteItem(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        $ok = $this->service->delete($id);
        if ($ok) {
            $this->audit->record('prompt.delete', 'prompt:' . $id);
        }
        return new WP_REST_Response(['deleted' => $ok], 200);
    }

    /** @return array<string, mixed> */
    private function payload(WP_REST_Request $request): array
    {
        $params = $request->get_json_params();
        return is_array($params) ? $params : $request->get_params();
    }
}
