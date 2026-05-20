<?php

declare(strict_types=1);

namespace OziCrawler\Rest\Controller;

use OziCrawler\Db\Database;
use OziCrawler\Observability\AuditService;
use OziCrawler\Queue\CleanupJobHandler;
use OziCrawler\Rest\Guard;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

final class MaintenanceRest
{
    public function __construct(
        private CleanupJobHandler $cleanup,
        private Database $db,
        private AuditService $audit
    ) {}

    public function registerRoutes(string $namespace): void
    {
        register_rest_route($namespace, '/maintenance/cleanup', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'cleanup'],
            'permission_callback' => Guard::permissionWrite(),
        ]);

        register_rest_route($namespace, '/maintenance/reset-stuck', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'resetStuck'],
            'permission_callback' => Guard::permissionWrite(),
        ]);
    }

    public function cleanup(WP_REST_Request $request): WP_REST_Response
    {
        $this->cleanup->handleDaily();
        $this->audit->record('maintenance.cleanup_now');
        return new WP_REST_Response(['ok' => true], 200);
    }

    public function resetStuck(WP_REST_Request $request): WP_REST_Response
    {
        $this->cleanup->handleHourly();
        $this->audit->record('maintenance.reset_stuck');
        return new WP_REST_Response(['ok' => true], 200);
    }
}
