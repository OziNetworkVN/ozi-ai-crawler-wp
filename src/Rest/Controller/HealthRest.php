<?php

declare(strict_types=1);

namespace OziCrawler\Rest\Controller;

use OziCrawler\Observability\HealthService;
use OziCrawler\Rest\Guard;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

final class HealthRest
{
    public function __construct(private HealthService $health) {}

    public function registerRoutes(string $namespace): void
    {
        register_rest_route($namespace, '/health', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'snapshot'],
            'permission_callback' => Guard::permissionRead(),
        ]);
    }

    public function snapshot(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response($this->health->snapshot(), 200);
    }
}
