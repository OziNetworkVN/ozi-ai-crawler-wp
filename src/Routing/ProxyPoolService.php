<?php

declare(strict_types=1);

namespace OziCrawler\Routing;

use OziCrawler\Db\Database;

class ProxyPoolService
{
    public function __construct(private Database $db) {}

    /**
     * Acquire a healthy proxy
     */
    public function acquire(?int $boundProxyId = null, string $policy = 'auto', array $scope = []): ?object
    {
        if ($policy === 'disabled') {
            return null;
        }

        if ($boundProxyId) {
            $proxy = $this->findById($boundProxyId);
            if ($proxy && $proxy->status === 'active') {
                return $proxy;
            }
            if ($policy === 'required') {
                return null;
            }
        }

        $table = $this->db->prefix('proxies');
        $wpdb = $this->db->getWpdb();

        $query = "SELECT * FROM $table WHERE status = 'active' AND (cooldown_until IS NULL OR cooldown_until < NOW())";
        $proxies = $this->db->getResults($query);

        if (empty($proxies)) {
            return null;
        }

        // Apply scope filter if needed (Phase 2)
        // ...

        shuffle($proxies);
        return $proxies[0];
    }

    public function findById(int $id): ?object
    {
        $table = $this->db->prefix('proxies');
        return $this->db->getRow($this->db->getWpdb()->prepare("SELECT * FROM $table WHERE id = %d", $id));
    }

    public function reportUsage(int $proxyId, bool $success): void
    {
        $table = $this->db->prefix('proxies');
        $data = [
            'last_used_at' => current_time('mysql', true),
        ];

        if (!$success) {
            $data['last_error_at'] = current_time('mysql', true);
            $this->db->getWpdb()->query($this->db->getWpdb()->prepare(
                "UPDATE $table SET health_score = GREATEST(0, health_score - 20) WHERE id = %d",
                $proxyId
            ));
        } else {
            $this->db->getWpdb()->query($this->db->getWpdb()->prepare(
                "UPDATE $table SET health_score = LEAST(100, health_score + 5) WHERE id = %d",
                $proxyId
            ));
        }

        $this->db->update('proxies', $data, ['id' => $proxyId]);
    }
}
