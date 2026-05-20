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

final class ProxyRest
{
    public function __construct(
        private Database $db,
        private Encryption $encryption,
        private AuditService $audit
    ) {}

    public function registerRoutes(string $namespace): void
    {
        register_rest_route($namespace, '/proxies', [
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

        register_rest_route($namespace, '/proxies/(?P<id>\d+)', [
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'delete'],
                'permission_callback' => Guard::permissionEncrypted(true),
            ],
        ]);
    }

    public function list(WP_REST_Request $request): WP_REST_Response
    {
        $wpdb = $this->db->getWpdb();
        $rows = $wpdb->get_results(
            "SELECT id, label, type, host, port, status, health_score, cooldown_until, last_used_at, notes
               FROM `{$this->db->table('ozc_proxies')}` ORDER BY id DESC"
        );
        return new WP_REST_Response(['items' => $rows ?: []], 200);
    }

    public function create(WP_REST_Request $request): WP_REST_Response
    {
        $p = $request->get_json_params() ?: $request->get_params();
        $label = Sanitizer::text($p['label'] ?? '');
        $type  = Sanitizer::enum($p['type'] ?? 'http', ['http','https','socks5'], 'http');
        $host  = Sanitizer::text($p['host'] ?? '');
        $port  = Sanitizer::int($p['port'] ?? 0);
        $user  = is_string($p['username'] ?? null) ? $p['username'] : '';
        $pass  = is_string($p['password'] ?? null) ? $p['password'] : '';

        if ($host === '' || $port === 0) {
            return new WP_REST_Response(['code' => 'ozc_invalid_input', 'message' => 'host and port required'], 422);
        }

        $userCipher = $passCipher = $iv = $tag = null;
        if ($user !== '' || $pass !== '') {
            $packed = $this->encryption->encrypt($user . "\n" . $pass);
            // Reuse iv/tag for both fields by storing combined; simpler: store user/pass separately.
            $u = $this->encryption->encrypt($user);
            $pr = $this->encryption->encrypt($pass);
            $userCipher = $u['cipher'];
            $passCipher = $pr['cipher'];
            // We store IV/TAG of password (user IV/TAG kept in its own ciphertext envelope is sufficient
            // for AES-GCM round-trip — but our schema only has 1 IV + 1 TAG column. So combine.)
            $iv  = $u['iv']  . '|' . $pr['iv'];
            $tag = $u['tag'] . '|' . $pr['tag'];
        }

        $id = $this->db->insert('proxies', [
            'label'           => $label !== '' ? $label : ($host . ':' . $port),
            'type'            => $type,
            'host'            => $host,
            'port'            => $port,
            'username_cipher' => $userCipher,
            'password_cipher' => $passCipher,
            'iv'              => $iv,
            'tag'             => $tag,
            'status'          => 'active',
            'health_score'    => 100,
            'created_at'      => gmdate('Y-m-d H:i:s'),
        ]);

        $this->audit->record('proxy.create', 'proxy:' . $id, null, ['host' => $host, 'port' => $port]);
        return new WP_REST_Response(['id' => (int) $id], 201);
    }

    public function delete(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        $this->db->delete('proxies', ['id' => $id]);
        $this->audit->record('proxy.delete', 'proxy:' . $id);
        return new WP_REST_Response(['deleted' => true], 200);
    }
}
