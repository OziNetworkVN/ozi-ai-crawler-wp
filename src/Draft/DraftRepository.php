<?php

declare(strict_types=1);

namespace OziCrawler\Draft;

use OziCrawler\Db\Database;

class DraftRepository
{
    public function __construct(private Database $db) {}

    public function find(int $id): ?Draft
    {
        $table = $this->db->prefix('drafts');
        $row = $this->db->getRow($this->db->getWpdb()->prepare("SELECT * FROM $table WHERE id = %d", $id), ARRAY_A);
        return $row ? Draft::fromArray($row) : null;
    }

    public function findByNormalizedId(int $normalizedId): ?Draft
    {
        $table = $this->db->prefix('drafts');
        $row = $this->db->getRow($this->db->getWpdb()->prepare("SELECT * FROM $table WHERE normalized_id = %d", $normalizedId), ARRAY_A);
        return $row ? Draft::fromArray($row) : null;
    }

    public function save(Draft $draft): int|bool
    {
        $data = $draft->toArray();
        if ($draft->id) {
            $this->db->update('drafts', $data, ['id' => $draft->id]);
            return $draft->id;
        } else {
            $id = $this->db->insert('drafts', $data);
            if ($id) {
                $draft->id = (int) $id;
            }
            return $id;
        }
    }

    /**
     * Atomic transition for worker pick
     */
    public function transition(int $id, string $fromState, string $toState, array $extraData = []): bool
    {
        $table = $this->db->prefix('drafts');
        $data = array_merge(['state' => $toState, 'updated_at' => current_time('mysql', true)], $extraData);
        
        $result = $this->db->update('drafts', $data, ['id' => $id, 'state' => $fromState]);
        return $result > 0;
    }
}
