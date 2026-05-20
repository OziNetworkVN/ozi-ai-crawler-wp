<?php

declare(strict_types=1);

namespace OziCrawler\Admin\Controller;

use OziCrawler\Db\Database;
use OziCrawler\Security\Capabilities;

final class DraftsController
{
    public function __construct(private Database $db) {}

    public function render(): void
    {
        if (!Capabilities::userCan()) wp_die('Forbidden');

        $state = isset($_GET['state']) ? sanitize_text_field((string) $_GET['state']) : '';
        $wpdb = $this->db->getWpdb();
        $table = $this->db->table('ozc_drafts');

        $where = '1=1';
        $args = [];
        if ($state !== '') { $where .= ' AND state = %s'; $args[] = $state; }

        $sql = "SELECT id, source_id, state, scheduled_publish_at, published_post_id, last_error, updated_at
                  FROM `{$table}` WHERE {$where} ORDER BY id DESC LIMIT 50";
        $rows = $args
            ? ($wpdb->get_results($wpdb->prepare($sql, ...$args)) ?: [])
            : ($wpdb->get_results($sql) ?: []);

        $nonce = wp_create_nonce('wp_rest');
        require dirname(__DIR__) . '/View/drafts.php';
    }
}
