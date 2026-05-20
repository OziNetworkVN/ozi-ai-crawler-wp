<?php

declare(strict_types=1);

namespace OziCrawler\Rest\Controller;

use OziCrawler\Observability\AuditService;
use OziCrawler\Rest\Guard;
use OziCrawler\Settings\Defaults;
use OziCrawler\Settings\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

final class SettingsRest
{
    public function __construct(
        private Settings $settings,
        private AuditService $audit
    ) {}

    public function registerRoutes(string $namespace): void
    {
        register_rest_route($namespace, '/settings', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'getSettings'],
                'permission_callback' => Guard::permissionRead(),
            ],
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'updateSettings'],
                'permission_callback' => Guard::permissionWrite(),
            ],
        ]);

        register_rest_route($namespace, '/settings/reset', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'resetSettings'],
            'permission_callback' => Guard::permissionWrite(),
        ]);
    }

    public function getSettings(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response([
            'settings' => $this->settings->all(),
            'defaults' => Defaults::all(),
        ], 200);
    }

    public function updateSettings(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $params = $request->get_json_params();
        if (!is_array($params)) {
            $params = $request->get_params();
        }
        if (!is_array($params) || empty($params)) {
            return new WP_Error('ozc_bad_payload', 'Empty or invalid payload', ['status' => 400]);
        }

        $before    = $this->settings->all();
        $sanitized = $this->sanitize($params);
        $this->settings->update($sanitized);

        $this->audit->record('settings.update', 'ozc_settings', $before, $this->settings->all());

        return new WP_REST_Response([
            'settings' => $this->settings->all(),
            'saved'    => array_keys($sanitized),
        ], 200);
    }

    public function resetSettings(WP_REST_Request $request): WP_REST_Response
    {
        $before = $this->settings->all();
        $this->settings->reset();
        $this->audit->record('settings.reset', 'ozc_settings', $before, $this->settings->all());
        return new WP_REST_Response(['settings' => $this->settings->all()], 200);
    }

    /** @param array<string, mixed> $input */
    private function sanitize(array $input): array
    {
        $defaults = Defaults::all();
        $out      = [];
        foreach ($input as $key => $value) {
            if (!array_key_exists($key, $defaults) || $key === 'encryption_key_defined') {
                continue;
            }
            $default = $defaults[$key];
            if (is_bool($default)) {
                $out[$key] = (bool) $value;
            } elseif (is_int($default)) {
                $out[$key] = (int) $value;
            } elseif (is_string($default) || $default === null) {
                $out[$key] = is_scalar($value) ? sanitize_text_field((string) $value) : null;
            } else {
                $out[$key] = $value;
            }
        }
        return $out;
    }
}
