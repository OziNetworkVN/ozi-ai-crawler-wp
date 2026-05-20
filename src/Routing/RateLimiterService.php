<?php

declare(strict_types=1);

namespace OziCrawler\Routing;

use OziCrawler\Db\Database;

/**
 * Rate limiter per docs/12-rate-limit-and-quota.md §12.4 / §12.5.
 *
 * - Atomic counter increment via INSERT ... ON DUPLICATE KEY UPDATE.
 * - Cascade check across multiple scopes per call (isAllowedMulti).
 */
final class RateLimiterService
{
    public function __construct(private Database $db) {}

    /**
     * Check a single scope. $limits keys: minute|hour|day → cap.
     */
    public function isAllowed(string $scope, string $scopeRef, string $metric, array $limits, ?int $blogId = null): bool
    {
        foreach ($limits as $kind => $cap) {
            $cap = (int) $cap;
            if ($cap <= 0) continue;
            if ($this->getCounter($scope, $scopeRef, $metric, (string) $kind, $blogId) >= $cap) {
                return false;
            }
        }
        return true;
    }

    /**
     * Cascade check across multiple scopes. Returns ['allowed' => bool, 'blocked_by' => ?string].
     *
     * @param array<int, array{scope:string, ref:string, limits:array}> $scopes
     */
    public function isAllowedMulti(array $scopes, string $metric, ?int $blogId = null): array
    {
        foreach ($scopes as $entry) {
            $limits = $entry['limits'] ?? [];
            foreach ($limits as $kind => $cap) {
                $cap = (int) $cap;
                if ($cap <= 0) continue;
                if ($this->getCounter($entry['scope'], (string) $entry['ref'], $metric, (string) $kind, $blogId) >= $cap) {
                    return [
                        'allowed'    => false,
                        'blocked_by' => sprintf('%s:%s.%s.%s', $entry['scope'], $entry['ref'], $metric, $kind),
                        'retry_after'=> $this->secondsToWindowEnd((string) $kind),
                    ];
                }
            }
        }
        return ['allowed' => true, 'blocked_by' => null, 'retry_after' => 0];
    }

    public function increment(string $scope, string $scopeRef, string $metric, ?int $blogId = null): void
    {
        foreach (['minute', 'hour', 'day'] as $kind) {
            $this->incrementCounter($scope, $scopeRef, $metric, $kind, $blogId);
        }
    }

    public function getCounter(string $scope, string $scopeRef, string $metric, string $kind, ?int $blogId = null): int
    {
        $wpdb = $this->db->getWpdb();
        $table = $this->db->table('ozc_rate_counters');
        $windowKey = $this->getWindowKey($kind);

        $sql = "SELECT counter FROM `{$table}`
                 WHERE scope = %s AND scope_ref = %s AND metric = %s
                   AND window_kind = %s AND window_key = %s";
        $args = [$scope, $scopeRef, $metric, $kind, $windowKey];

        if ($blogId !== null) {
            $sql .= " AND blog_id = %d";
            $args[] = $blogId;
        }

        return (int) $wpdb->get_var($wpdb->prepare($sql, ...$args));
    }

    private function incrementCounter(string $scope, string $scopeRef, string $metric, string $kind, ?int $blogId = null): void
    {
        $wpdb = $this->db->getWpdb();
        $table = $this->db->table('ozc_rate_counters');
        $windowKey = $this->getWindowKey($kind);

        $wpdb->query($wpdb->prepare(
            "INSERT INTO `{$table}` (blog_id, scope, scope_ref, metric, window_kind, window_key, counter)
                  VALUES (%d, %s, %s, %s, %s, %s, 1)
              ON DUPLICATE KEY UPDATE counter = counter + 1, updated_at = CURRENT_TIMESTAMP",
            $blogId, $scope, $scopeRef, $metric, $kind, $windowKey
        ));
    }

    private function getWindowKey(string $kind): string
    {
        $now = gmdate('YmdHi');
        return match ($kind) {
            'minute' => $now,                       // 12 chars
            'hour'   => substr($now, 0, 10),        // 10 chars
            'day'    => substr($now, 0, 8),         // 8 chars
            default  => throw new \InvalidArgumentException("Invalid window kind: $kind"),
        };
    }

    private function secondsToWindowEnd(string $kind): int
    {
        $now = time();
        return match ($kind) {
            'minute' => 60 - ($now % 60),
            'hour'   => 3600 - ($now % 3600),
            'day'    => 86400 - ($now % 86400),
            default  => 60,
        };
    }
}
