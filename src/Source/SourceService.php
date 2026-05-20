<?php

declare(strict_types=1);

namespace OziCrawler\Source;

use DateTimeImmutable;
use OziCrawler\Support\Time;
use OziCrawler\Support\Str;

class SourceService
{
    private SourceRepository $repository;

    public function __construct(SourceRepository $repository)
    {
        $this->repository = $repository;
    }

    public function create(array $data): Source
    {
        $name = $data['name'] ?? '';
        $slug = $data['slug'] ?? Str::slugify($name);

        $source = new Source(
            id: 0,
            name: $name,
            slug: $slug,
            adapterId: $data['adapter_id'] ?? 'generic_list',
            config: SourceConfig::fromArray($data['config'] ?? []),
            status: $data['status'] ?? 'paused',
            crawlIntervalSeconds: (int) ($data['crawl_interval_seconds'] ?? 3600),
            rateCaps: $data['rate_caps'] ?? null,
            blogId: $data['blog_id'] ?? (is_multisite() ? get_current_blog_id() : null),
            defaultPromptProfileId: isset($data['default_prompt_profile_id']) ? (int) $data['default_prompt_profile_id'] : null,
            defaultModelProfileId: isset($data['default_model_profile_id']) ? (int) $data['default_model_profile_id'] : null
        );

        return $this->repository->save($source);
    }

    public function update(int $id, array $data): Source
    {
        $source = $this->repository->find($id);
        if (!$source) {
            throw new \InvalidArgumentException("Source not found: {$id}");
        }

        $updatedSource = new Source(
            id: $source->id,
            name: $data['name'] ?? $source->name,
            slug: $data['slug'] ?? $source->slug,
            adapterId: $data['adapter_id'] ?? $source->adapterId,
            config: isset($data['config']) ? SourceConfig::fromArray($data['config']) : $source->config,
            status: $data['status'] ?? $source->status,
            crawlIntervalSeconds: isset($data['crawl_interval_seconds']) ? (int) $data['crawl_interval_seconds'] : $source->crawlIntervalSeconds,
            rateCaps: array_key_exists('rate_caps', $data) ? $data['rate_caps'] : $source->rateCaps,
            lastRunAt: $source->lastRunAt,
            nextRunAt: $source->nextRunAt,
            healthScore: $data['health_score'] ?? $source->healthScore,
            lastError: $data['last_error'] ?? $source->lastError,
            blogId: $source->blogId,
            defaultPromptProfileId: isset($data['default_prompt_profile_id']) ? (int) $data['default_prompt_profile_id'] : $source->defaultPromptProfileId,
            defaultModelProfileId: isset($data['default_model_profile_id']) ? (int) $data['default_model_profile_id'] : $source->defaultModelProfileId
        );

        return $this->repository->save($updatedSource);
    }

    public function delete(int $id): bool
    {
        return $this->repository->delete($id);
    }

    public function list(array $filter = [], int $page = 1, int $perPage = 20): array
    {
        return $this->repository->search($filter, $page, $perPage);
    }

    public function scheduleNextRun(int $sourceId): void
    {
        $source = $this->repository->find($sourceId);
        if (!$source || $source->status !== 'active') {
            return;
        }

        $nextRunAt = Time::now()->modify("+{$source->crawlIntervalSeconds} seconds");

        $updatedSource = new Source(
            id: $source->id,
            name: $source->name,
            slug: $source->slug,
            adapterId: $source->adapterId,
            config: $source->config,
            status: $source->status,
            crawlIntervalSeconds: $source->crawlIntervalSeconds,
            rateCaps: $source->rateCaps,
            lastRunAt: $source->lastRunAt,
            nextRunAt: $nextRunAt,
            healthScore: $source->healthScore,
            lastError: $source->lastError,
            blogId: $source->blogId,
            defaultPromptProfileId: $source->defaultPromptProfileId,
            defaultModelProfileId: $source->defaultModelProfileId
        );

        $this->repository->save($updatedSource);
    }

    public function markUnhealthy(int $sourceId, string $reason): void
    {
        $source = $this->repository->find($sourceId);
        if (!$source) {
            return;
        }

        $healthScore = max(0, $source->healthScore - 10);
        $status = $healthScore < 20 ? 'unhealthy' : $source->status;

        $updatedSource = new Source(
            id: $source->id,
            name: $source->name,
            slug: $source->slug,
            adapterId: $source->adapterId,
            config: $source->config,
            status: $status,
            crawlIntervalSeconds: $source->crawlIntervalSeconds,
            rateCaps: $source->rateCaps,
            lastRunAt: $source->lastRunAt,
            nextRunAt: $source->nextRunAt,
            healthScore: $healthScore,
            lastError: $reason,
            blogId: $source->blogId,
            defaultPromptProfileId: $source->defaultPromptProfileId,
            defaultModelProfileId: $source->defaultModelProfileId
        );

        $this->repository->save($updatedSource);
    }
}
