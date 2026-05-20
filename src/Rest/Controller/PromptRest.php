<?php

declare(strict_types=1);

namespace OziCrawler\Rest\Controller;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST Controller for Prompt Profiles
 */
class PromptRest
{
    /**
     * Register routes
     */
    public function registerRoutes(string $namespace): void
    {
        register_rest_route($namespace, '/prompts', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'getItems'],
                'permission_callback' => [$this, 'permissionsCheck'],
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'createItem'],
                'permission_callback' => [$this, 'permissionsCheck'],
            ],
        ]);

        register_rest_route($namespace, '/prompts/(?P<id>\d+)', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'getItem'],
                'permission_callback' => [$this, 'permissionsCheck'],
            ],
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'updateItem'],
                'permission_callback' => [$this, 'permissionsCheck'],
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'deleteItem'],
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

    public function getItems(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response(['items' => []], 200);
    }

    public function createItem(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response(['message' => 'Created'], 201);
    }

    public function getItem(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response(['id' => $request['id']], 200);
    }

    public function updateItem(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response(['message' => 'Updated'], 200);
    }

    public function deleteItem(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response(['message' => 'Deleted'], 200);
    }
}
