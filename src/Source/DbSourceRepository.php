<?php

declare(strict_types=1);

namespace OziCrawler\Source;

use DateTimeImmutable;
use OziCrawler\Db\Database;
use OziCrawler\Support\Json;
use OziCrawler\Support\Time;

class DbSourceRepository implements SourceRepository
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    public function find(int $id): ?Source
    {
        $table = $this->db->prefix('sources');
        $row = $this->db->getRow("SELECT * FROM {$table} WHERE id = {$id} AND deleted_at IS NULL");

        return $row ? $this->mapRow($row) : null;
    }

    public function findBySlug(string $slug): ?Source
    {
        $table = $this->db->prefix('sources');
        $wpdb = $this->db->getWpdb();
        $query = $wpdb->prepare("SELECT * FROM {$table} WHERE slug = %s AND deleted_at IS NULL", $slug);
        $row = $this->db->getRow($query);

        return $row ? $this->mapRow($row) : null;
    }

    public function search(array $filter = [], int $page = 1, int $perPage = 20): array
    {
        $table = $this->db->prefix('sources');
        $wpdb = $this->db->getWpdb();
        $offset = ($page - 1) * $perPage;

        $where = ["deleted_at IS NULL"];
        if (isset($filter['status'])) {
            $where[] = $wpdb->prepare("status = %s", $filter['status']);
        }
        if (isset($filter['blog_id'])) {
            $where[] = $wpdb->prepare("blog_id = %d", $filter['blog_id']);
        }

        $whereSql = implode(' AND ', $where);
        $query = "SELECT * FROM {$table} WHERE {$whereSql} ORDER BY id DESC LIMIT {$offset}, {$perPage}";
        $rows = $this->db->getResults($query);

        return array_map([$this, 'mapRow'], $rows);
    }

    public function save(Source $source): Source
    {
        $data = [
            'name' => $source->name,
            'slug' => $source->slug,
            'adapter_id' => $source->adapterId,
            'config_json' => Json::encode($source->config->toArray()),
            'status' => $source->status,
            'crawl_interval_seconds' => $source->crawlIntervalSeconds,
            'rate_caps_json' => $source->rateCaps ? Json::encode($source->rateCaps) : null,
            'last_run_at' => $source->lastRunAt ? Time::format($source->lastRunAt) : null,
            'next_run_at' => $source->nextRunAt ? Time::format($source->nextRunAt) : null,
            'health_score' => $source->healthScore,
            'last_error' => $source->lastError,
            'blog_id' => $source->blogId,
            'default_prompt_profile_id' => $source->defaultPromptProfileId,
            'default_model_profile_id' => $source->defaultModelProfileId,
        ];

        if ($source->id > 0) {
            $this->db->update('sources', $data, ['id' => $source->id]);
            return $this->find($source->id);
        } else {
            $id = $this->db->insert('sources', $data);
            return $this->find((int) $id);
        }
    }

    public function delete(int $id): bool
    {
        $data = ['deleted_at' => Time::format(Time::now())];
        return $this->db->update('sources', $data, ['id' => $id]) !== false;
    }

    public function dueForRun(DateTimeImmutable $now, int $limit = 50): array
    {
        $table = $this->db->prefix('sources');
        $wpdb = $this->db->getWpdb();
        $nowStr = Time::format($now);

        $query = $wpdb->prepare(
            "SELECT * FROM {$table} WHERE status = 'active' AND next_run_at <= %s AND deleted_at IS NULL ORDER BY next_run_at ASC LIMIT %d",
            $nowStr,
            $limit
        );

        $rows = $this->db->getResults($query);

        return array_map([$this, 'mapRow'], $rows);
    }

    private function mapRow(object $row): Source
    {
        return new Source(
            id: (int) $row->id,
            name: $row->name,
            slug: $row->slug,
            adapterId: $row->adapter_id,
            config: SourceConfig::fromArray(Json::decode($row->config_json)),
            status: $row->status,
            crawlIntervalSeconds: (int) $row->crawl_interval_seconds,
            rateCaps: $row->rate_caps_json ? Json::decode($row->rate_caps_json) : null,
            lastRunAt: $row->last_run_at ? Time::fromString($row->last_run_at) : null,
            nextRunAt: $row->next_run_at ? Time::fromString($row->next_run_at) : null,
            healthScore: (int) $row->health_score,
            lastError: $row->last_error,
            blogId: $row->blog_id ? (int) $row->blog_id : null,
            defaultPromptProfileId: $row->default_prompt_profile_id ? (int) $row->default_prompt_profile_id : null,
            defaultModelProfileId: $row->default_model_profile_id ? (int) $row->default_model_profile_id : null,
            createdAt: $row->created_at ? Time::fromString($row->created_at) : null,
            updatedAt: $row->updated_at ? Time::fromString($row->updated_at) : null
        );
    }
}
