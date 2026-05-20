<?php

declare(strict_types=1);

namespace OziCrawler\Media;

use OziCrawler\Db\Database;

class MediaJobRepository
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    public function find(int $id): ?object
    {
        $table = $this->db->prefix('media_jobs');
        return $this->db->getRow("SELECT * FROM {$table} WHERE id = {$id}");
    }

    public function findByUrlHash(string $urlHash): ?object
    {
        $table = $this->db->prefix('media_jobs');
        return $this->db->getRow($this->db->getWpdb()->prepare(
            "SELECT * FROM {$table} WHERE url_hash = %s LIMIT 1",
            $urlHash
        ));
    }

    public function findSuccessfulByUrlHash(string $urlHash): ?object
    {
        $table = $this->db->prefix('media_jobs');
        return $this->db->getRow($this->db->getWpdb()->prepare(
            "SELECT * FROM {$table} WHERE url_hash = %s AND status IN ('done', 'duplicate') AND attachment_id IS NOT NULL LIMIT 1",
            $urlHash
        ));
    }

    public function getJobsForDraft(int $draftId): array
    {
        $table = $this->db->prefix('media_jobs');
        return $this->db->getResults("SELECT * FROM {$table} WHERE draft_id = {$draftId}");
    }

    public function create(array $data): int|bool
    {
        return $this->db->insert('media_jobs', $data);
    }

    public function update(int $id, array $data): bool
    {
        return $this->db->update('media_jobs', $data, ['id' => $id]) !== false;
    }

    public function markAsDuplicate(int $id, int $attachmentId, ?string $imageHash = null): bool
    {
        return $this->update($id, [
            'status' => 'duplicate',
            'attachment_id' => $attachmentId,
            'image_hash' => $imageHash,
        ]);
    }
}
