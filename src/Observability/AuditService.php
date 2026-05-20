<?php

declare(strict_types=1);

namespace OziCrawler\Observability;

use OziCrawler\Db\Database;

/**
 * Audit log per docs/15-logging-and-cleanup.md §15.7 + docs/18 §18.12.
 */
final class AuditService
{
    public function __construct(private Database $db) {}

    public function record(string $action, ?string $target = null, ?array $before = null, ?array $after = null): void
    {
        $userId = function_exists('get_current_user_id') ? get_current_user_id() : null;

        $this->db->insert('audit', [
            'blog_id'     => function_exists('get_current_blog_id') ? get_current_blog_id() : null,
            'user_id'     => $userId ?: null,
            'action'      => substr($action, 0, 100),
            'target'      => $target !== null ? substr($target, 0, 100) : null,
            'before_json' => $before !== null ? wp_json_encode($before) : null,
            'after_json'  => $after !== null ? wp_json_encode($after) : null,
            'ip'          => $this->clientIp(),
            'user_agent'  => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'created_at'  => gmdate('Y-m-d H:i:s'),
        ]);
    }

    private function clientIp(): ?string
    {
        $remote = $_SERVER['REMOTE_ADDR'] ?? null;
        return is_string($remote) ? substr($remote, 0, 64) : null;
    }
}
