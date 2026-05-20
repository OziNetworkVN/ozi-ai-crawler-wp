<?php

declare(strict_types=1);

namespace OziCrawler\Rest\Controller;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST Controller for Settings
 */
class SettingsRest
{
    /**
     * Register routes
     */
    public function registerRoutes(string $namespace): void
    {
        register_rest_route($namespace, '/settings', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'getSettings'],
                'permission_callback' => [$this, 'permissionsCheck'],
            ],
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'updateSettings'],
                'permission_callback' => [$this, 'permissionsCheck'],
            ],
        ]);
    }

    /**
     * Check if user has permission
     */
    public function permissionsCheck(): bool
    {
        return current_user_can('manage_ozicrawler');
    }

    public function getSettings(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response(['settings' => []], 200);
    }

    public function updateSettings(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response(['message' => 'Settings updated'], 200);
    }
}
