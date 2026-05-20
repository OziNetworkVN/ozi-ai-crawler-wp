<?php

declare(strict_types=1);

namespace OziCrawler\Db\Migration;

use OziCrawler\Db\Database;

class MigrationRunner
{
    private const OPTION_NAME = 'ozc_db_version';

    public function __construct(private Database $db) {}

    /**
     * Run all pending migrations
     * 
     * @param MigrationInterface[] $migrations
     */
    public function run(array $migrations): void
    {
        $currentVersion = (int) get_option(self::OPTION_NAME, 0);
        
        // Sort migrations by version
        usort($migrations, fn(MigrationInterface $a, MigrationInterface $b) => $a->getVersion() <=> $b->getVersion());

        foreach ($migrations as $migration) {
            if ($migration->getVersion() > $currentVersion) {
                $migration->up($this->db);
                $currentVersion = $migration->getVersion();
                update_option(self::OPTION_NAME, $currentVersion);
            }
        }
    }
}
