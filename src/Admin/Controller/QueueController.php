<?php

declare(strict_types=1);

namespace OziCrawler\Admin\Controller;

use OziCrawler\Db\Database;
use OziCrawler\Security\Capabilities;

final class QueueController
{
    public function __construct(private Database $db) {}

    public function render(): void
    {
        if (!Capabilities::userCan()) wp_die('Forbidden');

        $kind = $_GET['kind'] ?? 'rewrite';
        $valid = ['rewrite', 'publish', 'media', 'runs'];
        if (!in_array($kind, $valid, true)) $kind = 'rewrite';

        $tableMap = [
            'rewrite' => 'ozc_rewrite_jobs',
            'publish' => 'ozc_publish_jobs',
            'media'   => 'ozc_media_jobs',
            'runs'    => 'ozc_runs',
        ];
        $table = $this->db->table($tableMap[$kind]);
        $rows = $this->db->getWpdb()->get_results(
            "SELECT * FROM `{$table}` ORDER BY id DESC LIMIT 50"
        ) ?: [];

        $nonce = wp_create_nonce('wp_rest');
        require dirname(__DIR__) . '/View/queue.php';
    }
}
