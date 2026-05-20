<?php

declare(strict_types=1);

namespace OziCrawler\Rest\Controller;

use OziCrawler\Observability\AuditService;
use OziCrawler\Rest\Guard;
use OziCrawler\Source\SourceService;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

final class SourceRest
{
    public function __construct(
        private SourceService $service,
        private AuditService $audit
    ) {}

    public function registerRoutes(string $namespace): void
    {
        register_rest_route($namespace, '/sources', [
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

        register_rest_route($namespace, '/sources/(?P<id>\d+)', [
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

        register_rest_route($namespace, '/sources/(?P<id>\d+)/run', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'runNow'],
            'permission_callback' => Guard::permissionWrite(),
        ]);
    }

    public function getItems(WP_REST_Request $request): WP_REST_Response
    {
        $page    = max(1, (int) $request->get_param('page'));
        $perPage = min(100, max(1, (int) ($request->get_param('per_page') ?: 20)));
        $items = $this->service->list([], $page, $perPage);

        return new WP_REST_Response(['items' => array_map([$this, 'serialize'], $items)], 200);
    }

    public function getItem(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        $items = $this->service->list([], 1, 100);
        foreach ($items as $s) {
            if ($s->id === $id) {
                return new WP_REST_Response($this->serialize($s), 200);
            }
        }
        return new WP_REST_Response(['code' => 'ozc_not_found'], 404);
    }

    public function createItem(WP_REST_Request $request): WP_REST_Response
    {
        $params = $request->get_json_params() ?: $request->get_params();
        $source = $this->service->create($params);
        $this->audit->record('source.create', 'source:' . $source->id, null, $this->serialize($source));
        return new WP_REST_Response($this->serialize($source), 201);
    }

    public function updateItem(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        $params = $request->get_json_params() ?: $request->get_params();
        $source = $this->service->update($id, $params);
        $this->audit->record('source.update', 'source:' . $id, null, $this->serialize($source));
        return new WP_REST_Response($this->serialize($source), 200);
    }

    public function deleteItem(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        $ok = $this->service->delete($id);
        if ($ok) {
            $this->audit->record('source.delete', 'source:' . $id);
        }
        return new WP_REST_Response(['deleted' => $ok], 200);
    }

    public function runNow(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        if (function_exists('as_enqueue_async_action')) {
            as_enqueue_async_action('ozc/crawl/source', ['source_id' => $id], 'ozicrawler');
        }
        $this->audit->record('source.run_now', 'source:' . $id);
        return new WP_REST_Response(['queued' => true], 202);
    }

    private function serialize(object $s): array
    {
        return [
            'id'                       => $s->id,
            'name'                     => $s->name,
            'slug'                     => $s->slug,
            'adapter_id'               => $s->adapterId,
            'status'                   => $s->status,
            'crawl_interval_seconds'   => $s->crawlIntervalSeconds,
            'health_score'             => $s->healthScore,
            'last_error'               => $s->lastError,
            'default_prompt_profile_id'=> $s->defaultPromptProfileId,
            'default_model_profile_id' => $s->defaultModelProfileId,
        ];
    }
}
