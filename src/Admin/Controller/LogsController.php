<?php

declare(strict_types=1);

namespace OziCrawler\Admin\Controller;

use OziCrawler\Db\Database;
use OziCrawler\Security\Capabilities;

final class LogsController
{
    public function __construct(private Database $db) {}

    public function render(): void
    {
        if (!Capabilities::userCan()) wp_die('Forbidden');

        $level   = isset($_GET['level'])   ? sanitize_text_field((string) $_GET['level'])   : '';
        $channel = isset($_GET['channel']) ? sanitize_text_field((string) $_GET['channel']) : '';

        $wpdb = $this->db->getWpdb();
        $table = $this->db->table('ozc_logs');

        $where = '1=1';
        $args = [];
        if ($level !== '')   { $where .= ' AND level = %s';   $args[] = $level; }
        if ($channel !== '') { $where .= ' AND channel = %s'; $args[] = $channel; }

        $sql = "SELECT id, level, channel, event, message, source_id, draft_id, created_at
                  FROM `{$table}` WHERE {$where} ORDER BY id DESC LIMIT 200";
        $rows = $args
            ? ($wpdb->get_results($wpdb->prepare($sql, ...$args)) ?: [])
            : ($wpdb->get_results($sql) ?: []);

        require dirname(__DIR__) . '/View/logs.php';
    }
}
