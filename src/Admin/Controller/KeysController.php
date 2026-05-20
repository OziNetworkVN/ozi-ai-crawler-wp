<?php

declare(strict_types=1);

namespace OziCrawler\Admin\Controller;

use OziCrawler\Db\Database;
use OziCrawler\Security\Capabilities;
use OziCrawler\Security\Encryption;

final class KeysController
{
    public function __construct(private Database $db) {}

    public function render(): void
    {
        if (!Capabilities::userCan()) wp_die('Forbidden');

        $available = Encryption::isAvailable();
        $rows = [];
        if ($available) {
            $rows = $this->db->getWpdb()->get_results(
                "SELECT id, label, provider, endpoint, key_fingerprint, status, health_score,
                        cooldown_until, last_used_at, last_error_code
                   FROM `{$this->db->table('ozc_provider_keys')}`
                  ORDER BY id DESC"
            ) ?: [];
        }
        $nonce = wp_create_nonce('wp_rest');
        require dirname(__DIR__) . '/View/keys.php';
    }
}
