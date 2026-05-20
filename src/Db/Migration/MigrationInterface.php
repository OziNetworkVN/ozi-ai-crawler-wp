<?php

declare(strict_types=1);

namespace OziCrawler\Db\Migration;

use OziCrawler\Db\Database;

interface MigrationInterface
{
    /**
     * Get the migration version (integer)
     */
    public function getVersion(): int;

    /**
     * Execute the migration
     */
    public function up(Database $db): void;
}
