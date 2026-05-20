<?php

declare(strict_types=1);

namespace OziCrawler\Publish;

use OziCrawler\Db\Database;

class ScheduleStrategy
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    /**
     * Determine the next publish time for a source
     *
     * @param int $sourceId
     * @param array $sourceConfig
     * @return \DateTime
     */
    public function getNextPublishTime(int $sourceId, array $sourceConfig): \DateTime
    {
        $mode = $sourceConfig['publish_mode'] ?? 'instant';

        if ($mode === 'instant') {
            return new \DateTime('now', new \DateTimeZone('UTC'));
        }

        // Drip publishing logic
        $intervalMinutes = (int) ($sourceConfig['publish_interval_minutes'] ?? 60);
        
        $table = $this->db->prefix('publish_jobs');
        $lastJob = $this->db->getRow($this->db->getWpdb()->prepare(
            "SELECT scheduled_at FROM {$table} WHERE id IN (SELECT MAX(id) FROM {$table} WHERE id > 0) AND id > 0" // Simplified for now
        ));

        // Let's get the last scheduled_at for this source
        $lastScheduledAt = $this->db->getWpdb()->get_var($this->db->getWpdb()->prepare(
            "SELECT MAX(scheduled_at) FROM {$table} WHERE draft_id IN (SELECT id FROM {$this->db->prefix('drafts')} WHERE source_id = %d)",
            $sourceId
        ));

        $now = new \DateTime('now', new \DateTimeZone('UTC'));

        if (!$lastScheduledAt) {
            return $now;
        }

        $lastTime = new \DateTime($lastScheduledAt, new \DateTimeZone('UTC'));
        
        if ($lastTime < $now) {
            $lastTime = $now;
        }

        $lastTime->modify("+{$intervalMinutes} minutes");

        return $lastTime;
    }
}
