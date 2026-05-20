<?php

declare(strict_types=1);

namespace OziCrawler\Rest\Controller;

use OziCrawler\Db\Database;
use OziCrawler\Observability\AuditService;
use OziCrawler\Rest\Guard;
use OziCrawler\Security\Encryption;
use OziCrawler\Security\Sanitizer;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Provider keys REST per spec §17.2.8.
 * All endpoints gated by Guard::permissionEncrypted() — return 503 if
 * OZC_ENCRYPTION_KEY is missing.
 */
final class KeyRest
{
    public function __construct(
        private Database $db,
        private Encryption $encryption,
        private AuditService $audit
    ) {}

    public function registerRoutes(string $namespace): void
    {
        register_rest_route($namespace, '/keys', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'list'],
                'permission_callback' => Guard::permissionEncrypted(false),
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'create'],
                'permission_callback' => Guard::permissionEncrypted(true),
            ],
        ]);

        register_rest_route($namespace, '/keys/(?P<id>\d+)', [
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'update'],
                'permission_callback' => Guard::permissionEncrypted(true),
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'delete'],
                'permission_callback' => Guard::permissionEncrypted(true),
            ],
        ]);

        register_rest_route($namespace, '/keys/(?P<id>\d+)/reset-cooldown', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'resetCooldown'],
            'permission_callback' => Guard::permissionEncrypted(true),
        ]);
    }

    public function list(WP_REST_Request $request): WP_REST_Response
    {
        $wpdb = $this->db->getWpdb();
        $rows = $wpdb->get_results(
            "SELECT id, label, provider, endpoint, key_fingerprint, status, health_score,
                    cooldown_until, last_used_at, last_error_code, notes
               FROM `{$this->db->table('ozc_provider_keys')}`
              ORDER BY id DESC"
        );
        return new WP_REST_Response(['items' => $rows ?: []], 200);
    }

    public function create(WP_REST_Request $request): WP_REST_Response
    {
        $params = $request->get_json_params() ?: $request->get_params();
        $label    = Sanitizer::text($params['label']    ?? '');
        $provider = Sanitizer::enum($params['provider'] ?? '', ['openai_compat','gemini','anthropic','custom'], 'openai_compat');
        $endpoint = Sanitizer::url($params['endpoint']  ?? '');
        $apiKey   = is_string($params['api_key'] ?? null) ? $params['api_key'] : '';

        if ($label === '' || $apiKey === '') {
            return new WP_REST_Response(['code' => 'ozc_invalid_input', 'message' => 'label and api_key required'], 422);
        }

        $cipher = $this->encryption->encrypt($apiKey);

        $id = $this->db->insert('provider_keys', [
            'label'           => $label,
            'provider'        => $provider,
            'endpoint'        => $endpoint ?: null,
            'key_cipher'      => $cipher['cipher'],
            'key_iv'          => $cipher['iv'],
            'key_tag'         => $cipher['tag'],
            'key_fingerprint' => substr(hash('sha256', $apiKey), 0, 16),
            'status'          => 'active',
            'health_score'    => 100,
            'created_at'      => gmdate('Y-m-d H:i:s'),
        ]);

        $this->audit->record('key.create', 'key:' . $id, null, ['label' => $label, 'provider' => $provider]);

        return new WP_REST_Response(['id' => (int) $id], 201);
    }

    public function update(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        $params = $request->get_json_params() ?: $request->get_params();

        $data = [];
        if (isset($params['label']))    $data['label']    = Sanitizer::text($params['label']);
        if (isset($params['endpoint'])) $data['endpoint'] = Sanitizer::url($params['endpoint']);
        if (isset($params['status']))   $data['status']   = Sanitizer::enum($params['status'], ['active','cooling','exhausted','invalid','banned','disabled'], 'active');
        if (isset($params['notes']))    $data['notes']    = Sanitizer::text($params['notes']);

        if (isset($params['api_key']) && is_string($params['api_key']) && $params['api_key'] !== '') {
            $cipher = $this->encryption->encrypt($params['api_key']);
            $data['key_cipher']      = $cipher['cipher'];
            $data['key_iv']          = $cipher['iv'];
            $data['key_tag']         = $cipher['tag'];
            $data['key_fingerprint'] = substr(hash('sha256', $params['api_key']), 0, 16);
        }

        if ($data === []) {
            return new WP_REST_Response(['code' => 'ozc_no_changes'], 200);
        }

        $this->db->update('provider_keys', $data, ['id' => $id]);
        $this->audit->record('key.update', 'key:' . $id, null, array_diff_key($data, array_flip(['key_cipher','key_iv','key_tag'])));
        return new WP_REST_Response(['updated' => true], 200);
    }

    public function delete(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        $this->db->delete('provider_keys', ['id' => $id]);
        $this->audit->record('key.delete', 'key:' . $id);
        return new WP_REST_Response(['deleted' => true], 200);
    }

    public function resetCooldown(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        $this->db->update('provider_keys', [
            'status'         => 'active',
            'cooldown_until' => null,
            'health_score'   => 100,
        ], ['id' => $id]);
        $this->audit->record('key.reset_cooldown', 'key:' . $id);
        return new WP_REST_Response(['reset' => true], 200);
    }
}
