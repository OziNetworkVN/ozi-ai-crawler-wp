<?php

declare(strict_types=1);

namespace OziCrawler\Prompt;

use InvalidArgumentException;
use OziCrawler\Db\Database;

final class PromptService
{
    public function __construct(private Database $db) {}

    /** @return array<int, array<string, mixed>> */
    public function list(int $page = 1, int $perPage = 50): array
    {
        $wpdb   = $this->db->getWpdb();
        $table  = $this->db->table('ozc_prompt_profiles');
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
        $table = $this->db->table('ozc_prompt_profiles');
        $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$table}` WHERE id = %d", $id), ARRAY_A);
        return $row ? $this->hydrate($row) : null;
    }

    public function create(array $data): array
    {
        $this->validate($data);
        $now = gmdate('Y-m-d H:i:s');
        $id = $this->db->insert('prompt_profiles', [
            'name'                 => (string) $data['name'],
            'description'          => isset($data['description']) ? (string) $data['description'] : null,
            'system_prompt'        => (string) $data['system_prompt'],
            'user_prompt_template' => (string) $data['user_prompt_template'],
            'output_json_schema'   => $this->normalizeJson($data['output_json_schema']),
            'variables_json'       => $this->normalizeJson($data['variables_json'] ?? '{}'),
            'is_active'            => !empty($data['is_active']) ? 1 : 0,
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);
        if (!$id) {
            throw new \RuntimeException('Failed to insert prompt profile');
        }
        return $this->get((int) $id) ?? [];
    }

    public function update(int $id, array $data): array
    {
        $existing = $this->get($id);
        if (!$existing) {
            throw new InvalidArgumentException("Prompt profile not found: {$id}");
        }
        $merged = array_merge($existing, $data);
        $this->validate($merged);

        $update = [
            'name'                 => (string) $merged['name'],
            'description'          => isset($merged['description']) ? (string) $merged['description'] : null,
            'system_prompt'        => (string) $merged['system_prompt'],
            'user_prompt_template' => (string) $merged['user_prompt_template'],
            'output_json_schema'   => $this->normalizeJson($merged['output_json_schema']),
            'variables_json'       => $this->normalizeJson($merged['variables_json'] ?? '{}'),
            'is_active'            => !empty($merged['is_active']) ? 1 : 0,
            'updated_at'           => gmdate('Y-m-d H:i:s'),
        ];
        $this->db->update('prompt_profiles', $update, ['id' => $id]);
        return $this->get($id) ?? [];
    }

    public function delete(int $id): bool
    {
        $result = $this->db->delete('prompt_profiles', ['id' => $id]);
        return $result !== false && $result > 0;
    }

    public function count(): int
    {
        $wpdb  = $this->db->getWpdb();
        $table = $this->db->table('ozc_prompt_profiles');
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table}`");
    }

    private function hydrate(array $row): array
    {
        return [
            'id'                   => (int) $row['id'],
            'name'                 => (string) $row['name'],
            'description'          => $row['description'],
            'system_prompt'        => (string) $row['system_prompt'],
            'user_prompt_template' => (string) $row['user_prompt_template'],
            'output_json_schema'   => $row['output_json_schema'],
            'variables_json'       => $row['variables_json'] ?? '{}',
            'is_active'            => (int) $row['is_active'] === 1,
            'created_at'           => $row['created_at'],
            'updated_at'           => $row['updated_at'],
        ];
    }

    private function validate(array $data): void
    {
        foreach (['name', 'system_prompt', 'user_prompt_template', 'output_json_schema'] as $field) {
            if (empty($data[$field])) {
                throw new InvalidArgumentException("Missing required field: {$field}");
            }
        }
        $schema = $data['output_json_schema'];
        if (is_string($schema)) {
            $decoded = json_decode($schema, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new InvalidArgumentException('output_json_schema is not valid JSON: ' . json_last_error_msg());
            }
            if (!is_array($decoded)) {
                throw new InvalidArgumentException('output_json_schema must decode to an object/array');
            }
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
            throw new InvalidArgumentException('Invalid JSON: ' . json_last_error_msg());
        }
        return (string) json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
