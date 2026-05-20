<?php

declare(strict_types=1);

namespace OziCrawler\Model;

use InvalidArgumentException;
use OziCrawler\Db\Database;
use OziCrawler\Security\Encryption;
use OziCrawler\Rewrite\ModelProfile;
use OziCrawler\Rewrite\Provider\ProviderRegistry;

final class ModelService
{
    private const PROVIDERS = ['openai_compat', 'gemini', 'anthropic', 'custom'];

    public function __construct(
        private Database $db,
        private Encryption $encryption,
        private ProviderRegistry $providers
    ) {}

    /** @return array<int, array<string, mixed>> */
    public function list(int $page = 1, int $perPage = 50): array
    {
        $wpdb   = $this->db->getWpdb();
        $table  = $this->db->table('ozc_model_profiles');
        $offset = max(0, ($page - 1) * $perPage);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM `{$table}` ORDER BY id DESC LIMIT %d OFFSET %d",
            $perPage,
            $offset
        ), ARRAY_A) ?: [];
        return array_map([$this, 'hydrate'], $rows);
    }

    public function get(int $id): ?array
    {
        $wpdb  = $this->db->getWpdb();
        $table = $this->db->table('ozc_model_profiles');
        $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$table}` WHERE id = %d", $id), ARRAY_A);
        return $row ? $this->hydrate($row) : null;
    }

    public function create(array $data): array
    {
        $this->validate($data);
        $now = gmdate('Y-m-d H:i:s');
        $id  = $this->db->insert('model_profiles', [
            'name'               => (string) $data['name'],
            'provider'           => (string) $data['provider'],
            'endpoint'           => isset($data['endpoint']) && $data['endpoint'] !== '' ? (string) $data['endpoint'] : null,
            'model'              => (string) $data['model'],
            'params_json'        => $this->normalizeJson($data['params_json'] ?? '{}'),
            'supports_json_mode' => !empty($data['supports_json_mode']) ? 1 : 0,
            'timeout_seconds'    => (int) ($data['timeout_seconds'] ?? 60),
            'is_active'          => !empty($data['is_active']) ? 1 : 0,
            'created_at'         => $now,
            'updated_at'         => $now,
        ]);
        if (!$id) {
            throw new \RuntimeException('Failed to insert model profile');
        }
        return $this->get((int) $id) ?? [];
    }

    public function update(int $id, array $data): array
    {
        $existing = $this->get($id);
        if (!$existing) {
            throw new InvalidArgumentException("Model profile not found: {$id}");
        }
        $merged = array_merge($existing, $data);
        $this->validate($merged);

        $this->db->update('model_profiles', [
            'name'               => (string) $merged['name'],
            'provider'           => (string) $merged['provider'],
            'endpoint'           => isset($merged['endpoint']) && $merged['endpoint'] !== '' ? (string) $merged['endpoint'] : null,
            'model'              => (string) $merged['model'],
            'params_json'        => $this->normalizeJson($merged['params_json'] ?? '{}'),
            'supports_json_mode' => !empty($merged['supports_json_mode']) ? 1 : 0,
            'timeout_seconds'    => (int) ($merged['timeout_seconds'] ?? 60),
            'is_active'          => !empty($merged['is_active']) ? 1 : 0,
            'updated_at'         => gmdate('Y-m-d H:i:s'),
        ], ['id' => $id]);
        return $this->get($id) ?? [];
    }

    public function delete(int $id): bool
    {
        $result = $this->db->delete('model_profiles', ['id' => $id]);
        return $result !== false && $result > 0;
    }

    public function count(): int
    {
        $wpdb  = $this->db->getWpdb();
        $table = $this->db->table('ozc_model_profiles');
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table}`");
    }

    /**
     * Test a model profile against an API key (HEAD/auth probe — provider-specific).
     * Returns ['ok' => bool, 'message' => string, 'duration_ms' => int].
     */
    public function testConnection(int $modelId, int $keyId): array
    {
        $start = microtime(true);
        $model = $this->get($modelId);
        if (!$model) {
            return ['ok' => false, 'message' => 'Model profile not found', 'duration_ms' => 0];
        }
        if (!Encryption::isAvailable()) {
            return ['ok' => false, 'message' => 'Encryption key missing', 'duration_ms' => 0];
        }

        $wpdb     = $this->db->getWpdb();
        $keyTable = $this->db->table('ozc_provider_keys');
        $keyRow   = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM `{$keyTable}` WHERE id = %d",
            $keyId
        ), ARRAY_A);
        if (!$keyRow) {
            return ['ok' => false, 'message' => 'API key not found', 'duration_ms' => 0];
        }

        try {
            $key = $this->encryption->decrypt(
                (string) $keyRow['key_cipher'],
                (string) $keyRow['key_iv'],
                (string) $keyRow['key_tag']
            );
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Failed to decrypt key: ' . $e->getMessage(), 'duration_ms' => 0];
        }

        if (!$this->providers->has((string) $model['provider'])) {
            return ['ok' => false, 'message' => 'Provider not registered: ' . $model['provider'], 'duration_ms' => 0];
        }
        $provider = $this->providers->get((string) $model['provider']);

        $profile = new ModelProfile(
            id: (int) $model['id'],
            name: (string) $model['name'],
            provider: (string) $model['provider'],
            endpoint: $model['endpoint'] ?? null,
            model: (string) $model['model'],
            params: (array) (json_decode((string) ($model['params_json'] ?? '{}'), true) ?: []),
            supportsJsonMode: (bool) $model['supports_json_mode'],
            timeoutSeconds: min(15, (int) $model['timeout_seconds']),
        );

        $schema = [
            'type'                 => 'object',
            'properties'           => ['ok' => ['type' => 'boolean']],
            'required'             => ['ok'],
            'additionalProperties' => false,
        ];

        try {
            $result = $provider->callJson(
                $profile,
                $key,
                null,
                'Respond with the JSON object {"ok": true}. No other text.',
                'ping',
                $schema
            );
            $duration = (int) ((microtime(true) - $start) * 1000);
            return [
                'ok'          => $result->jsonValid,
                'message'     => $result->jsonValid
                    ? 'Connection OK'
                    : ('Provider responded but JSON invalid: ' . ($result->errorCode ?? 'unknown')),
                'duration_ms' => $duration,
            ];
        } catch (\Throwable $e) {
            return [
                'ok'          => false,
                'message'     => $e->getMessage(),
                'duration_ms' => (int) ((microtime(true) - $start) * 1000),
            ];
        }
    }

    private function hydrate(array $row): array
    {
        return [
            'id'                 => (int) $row['id'],
            'name'               => (string) $row['name'],
            'provider'           => (string) $row['provider'],
            'endpoint'           => $row['endpoint'],
            'model'              => (string) $row['model'],
            'params_json'        => $row['params_json'] ?? '{}',
            'supports_json_mode' => (int) $row['supports_json_mode'] === 1,
            'timeout_seconds'    => (int) $row['timeout_seconds'],
            'is_active'          => (int) $row['is_active'] === 1,
            'created_at'         => $row['created_at'],
            'updated_at'         => $row['updated_at'],
        ];
    }

    private function validate(array $data): void
    {
        foreach (['name', 'provider', 'model'] as $field) {
            if (empty($data[$field])) {
                throw new InvalidArgumentException("Missing required field: {$field}");
            }
        }
        if (!in_array((string) $data['provider'], self::PROVIDERS, true)) {
            throw new InvalidArgumentException('Invalid provider: ' . $data['provider']);
        }
    }

    private function normalizeJson(mixed $value): string
    {
        if (is_array($value) || is_object($value)) {
            return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if (!is_string($value) || $value === '') {
            return '{}';
        }
        $decoded = json_decode($value, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new InvalidArgumentException('Invalid params JSON: ' . json_last_error_msg());
        }
        return (string) json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
