<?php

declare(strict_types=1);

namespace OziCrawler\Dedupe;

use OziCrawler\Db\Database;

class DedupeRepository
{
    public function __construct(private Database $db) {}

    /**
     * Check if a hash exists in a given scope
     */
    public function exists(string $scope, string $hash, ?int $blogId = null, ?int $sourceId = null): bool
    {
        return (bool) $this->findRefId($scope, $hash, $blogId, $sourceId);
    }

    /**
     * Find ref_id for a given hash
     */
    public function findRefId(string $scope, string $hash, ?int $blogId = null, ?int $sourceId = null): ?int
    {
        $table = $this->db->prefix('dedupe_hashes');
        $query = $this->db->getWpdb()->prepare(
            "SELECT ref_id FROM $table WHERE scope = %s AND hash = %s",
            $scope,
            $hash
        );

        if ($blogId !== null) {
            $query .= $this->db->getWpdb()->prepare(" AND blog_id = %d", $blogId);
        }

        if ($sourceId !== null) {
            $query .= $this->db->getWpdb()->prepare(" AND source_id = %d", $sourceId);
        }

        $refId = $this->db->getWpdb()->get_var($query);
        return $refId !== null ? (int) $refId : null;
    }

    /**
     * Get simhashes for near-duplicate check
     */
    public function getSimhashes(string $scope, ?int $blogId = null, ?int $sourceId = null, int $days = 30): array
    {
        $table = $this->db->prefix('dedupe_hashes');
        $query = $this->db->getWpdb()->prepare(
            "SELECT ref_id, simhash FROM $table WHERE scope = %s AND simhash IS NOT NULL AND created_at > NOW() - INTERVAL %d DAY",
            $scope,
            $days
        );

        if ($blogId !== null) {
            $query .= $this->db->getWpdb()->prepare(" AND blog_id = %d", $blogId);
        }

        if ($sourceId !== null) {
            $query .= $this->db->getWpdb()->prepare(" AND source_id = %d", $sourceId);
        }

        return $this->db->getResults($query);
    }

    /**
     * Store a dedupe hash
     */
    public function store(array $data): int|bool
    {
        return $this->db->insert('dedupe_hashes', $data);
    }
}
