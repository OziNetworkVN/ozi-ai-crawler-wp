<?php

declare(strict_types=1);

namespace OziCrawler\Publish;

use OziCrawler\Db\Database;

class PublishJobRepository
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    public function find(int $id): ?object
    {
        $table = $this->db->prefix('publish_jobs');
        return $this->db->getRow("SELECT * FROM {$table} WHERE id = {$id}");
    }

    public function findForDraft(int $draftId): ?object
    {
        $table = $this->db->prefix('publish_jobs');
        return $this->db->getRow("SELECT * FROM {$table} WHERE draft_id = {$draftId} LIMIT 1");
    }

    public function create(array $data): int|bool
    {
        return $this->db->insert('publish_jobs', $data);
    }

    public function update(int $id, array $data): bool
    {
        return $this->db->update('publish_jobs', $data, ['id' => $id]) !== false;
    }

    public function getPendingJobs(): array
    {
        $table = $this->db->prefix('publish_jobs');
        return $this->db->getResults(
            "SELECT * FROM {$table} WHERE status IN ('queued', 'retry') AND scheduled_at <= NOW() ORDER BY scheduled_at ASC"
        );
    }

    public function markBlockedByQuota(int $draftId, int $retryAfter): void
    {
        $job = $this->findForDraft($draftId);
        if (!$job) return;
        $this->update((int) $job->id, [
            'status'       => 'blocked_by_quota',
            'scheduled_at' => gmdate('Y-m-d H:i:s', time() + max(60, $retryAfter)),
        ]);
    }
}
