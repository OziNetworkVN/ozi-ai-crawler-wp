<?php

declare(strict_types=1);

namespace OziCrawler\Routing;

use OziCrawler\Db\Database;
use OziCrawler\Security\Encryption;

/**
 * Key pool selection per docs/10-api-keys-and-proxy-rotation.md §10.2.
 *
 * - Weighted random pick from top-3 scored candidates.
 * - State transitions §10.3 in reportUsage() based on error_code.
 * - Optimistic CAS lock §10.8 on last_used_at to avoid concurrent double-pick.
 */
final class KeyPoolService
{
    private const TOP_N = 3;

    public function __construct(
        private Database $db,
        private RateLimiterService $rateLimiter,
        private Encryption $encryption
    ) {}

    public function decryptKey(object $key): string
    {
        return $this->encryption->decrypt(
            (string) $key->key_cipher,
            (string) $key->key_iv,
            (string) $key->key_tag
        );
    }

    /**
     * Acquire a healthy key for the given provider / model.
     * Returns null if pool exhausted — caller must reschedule.
     */
    public function acquire(string $provider, ?string $model = null, array $filter = []): ?object
    {
        $wpdb = $this->db->getWpdb();
        $table = $this->db->table('ozc_provider_keys');

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM `{$table}`
              WHERE provider = %s
                AND status IN ('active','cooling')
                AND (cooldown_until IS NULL OR cooldown_until <= NOW())",
            $provider
        ));

        if (!is_array($rows) || empty($rows)) {
            return null;
        }

        // Filter by model scope
        if ($model !== null) {
            $rows = array_values(array_filter($rows, static function (object $r) use ($model): bool {
                $scope = $r->scope_models_json ?? null;
                if (!$scope) return true;
                $arr = json_decode((string) $scope, true);
                if (!is_array($arr) || empty($arr)) return true;
                return in_array($model, $arr, true);
            }));
        }

        // Custom filter by key_ids
        if (!empty($filter['key_ids']) && is_array($filter['key_ids'])) {
            $allowIds = array_map('intval', $filter['key_ids']);
            $rows = array_values(array_filter(
                $rows,
                static fn(object $r) => in_array((int) $r->id, $allowIds, true)
            ));
        }

        if (empty($rows)) {
            return null;
        }

        // Score each candidate; drop those past rate cap.
        $scored = [];
        foreach ($rows as $r) {
            $caps = $r->rate_caps_json ? (json_decode((string) $r->rate_caps_json, true) ?: []) : [];
            $capMinute = (int) ($caps['cpm'] ?? $caps['minute'] ?? 0);
            $capHour   = (int) ($caps['cph'] ?? $caps['hour']   ?? 0);
            $capDay    = (int) ($caps['cpd'] ?? $caps['day']    ?? 0);

            $usageMinute = $this->rateLimiter->getCounter('key', (string) $r->id, 'request', 'minute');
            $usageHour   = $this->rateLimiter->getCounter('key', (string) $r->id, 'request', 'hour');
            $usageDay    = $this->rateLimiter->getCounter('key', (string) $r->id, 'request', 'day');

            // Skip if any cap exceeded
            if ($capMinute > 0 && $usageMinute >= $capMinute) continue;
            if ($capHour   > 0 && $usageHour   >= $capHour)   continue;
            if ($capDay    > 0 && $usageDay    >= $capDay)    continue;

            $score = (int) $r->health_score;
            if ($capMinute > 0) $score -= 10 * ($usageMinute / max(1, $capMinute));
            if ($capHour   > 0) $score -=  5 * ($usageHour   / max(1, $capHour));
            if ($capDay    > 0) $score -=  2 * ($usageDay    / max(1, $capDay));

            // Recently used penalty (< 2s)
            if (!empty($r->last_used_at) && (time() - strtotime((string) $r->last_used_at)) < 2) {
                $score -= 3;
            }

            $scored[] = ['key' => $r, 'score' => max(0.0, (float) $score)];
        }

        if (empty($scored)) {
            return null;
        }

        usort($scored, static fn($a, $b) => $b['score'] <=> $a['score']);
        $top = array_slice($scored, 0, self::TOP_N);

        $pick = $this->weightedPick($top);
        if (!$pick) {
            return null;
        }

        // §10.8 optimistic CAS — only succeed if last_used_at unchanged.
        $key = $pick['key'];
        $prev = $key->last_used_at;
        $now  = gmdate('Y-m-d H:i:s');
        $affected = $prev === null
            ? $wpdb->query($wpdb->prepare(
                "UPDATE `{$table}` SET last_used_at = %s WHERE id = %d AND last_used_at IS NULL",
                $now, (int) $key->id
            ))
            : $wpdb->query($wpdb->prepare(
                "UPDATE `{$table}` SET last_used_at = %s WHERE id = %d AND last_used_at = %s",
                $now, (int) $key->id, $prev
            ));

        if ((int) $affected === 0) {
            // Another worker grabbed it — fall through and retry the next best
            foreach (array_slice($top, 1) as $alt) {
                $aKey = $alt['key'];
                $aPrev = $aKey->last_used_at;
                $altAffected = $aPrev === null
                    ? $wpdb->query($wpdb->prepare(
                        "UPDATE `{$table}` SET last_used_at = %s WHERE id = %d AND last_used_at IS NULL",
                        $now, (int) $aKey->id
                    ))
                    : $wpdb->query($wpdb->prepare(
                        "UPDATE `{$table}` SET last_used_at = %s WHERE id = %d AND last_used_at = %s",
                        $now, (int) $aKey->id, $aPrev
                    ));
                if ((int) $altAffected > 0) {
                    $aKey->last_used_at = $now;
                    return $aKey;
                }
            }
            return null;
        }

        $key->last_used_at = $now;
        return $key;
    }

    /**
     * Report the outcome of a key usage per §10.3 state-transition rules.
     */
    public function reportUsage(int $keyId, bool $success, ?string $errorCode = null, ?int $retryAfterSeconds = null): void
    {
        $wpdb = $this->db->getWpdb();
        $table = $this->db->table('ozc_provider_keys');
        $now = gmdate('Y-m-d H:i:s');

        if ($success) {
            $wpdb->query($wpdb->prepare(
                "UPDATE `{$table}`
                    SET health_score = LEAST(100, health_score + 1),
                        last_error_code = NULL,
                        last_error_at = NULL,
                        status = CASE WHEN status = 'cooling' AND (cooldown_until IS NULL OR cooldown_until <= NOW())
                                      THEN 'active' ELSE status END
                  WHERE id = %d",
                $keyId
            ));
            return;
        }

        // Failure — classify by error_code per §10.3
        [$status, $healthDelta, $cooldown] = $this->classifyError($errorCode, $retryAfterSeconds);

        $updates = [
            'last_error_code' => $errorCode,
            'last_error_at'   => $now,
        ];
        if ($status !== null) {
            $updates['status'] = $status;
        }
        if ($cooldown !== null) {
            $updates['cooldown_until'] = gmdate('Y-m-d H:i:s', time() + $cooldown);
        }

        // Apply health delta first via raw query (GREATEST)
        if ($healthDelta !== 0) {
            $wpdb->query($wpdb->prepare(
                "UPDATE `{$table}`
                    SET health_score = GREATEST(0, LEAST(100, health_score + %d))
                  WHERE id = %d",
                $healthDelta, $keyId
            ));
        }
        $this->db->update('provider_keys', $updates, ['id' => $keyId]);
    }

    /**
     * @return array{0:?string,1:int,2:?int} [status_or_null, health_delta, cooldown_seconds_or_null]
     */
    private function classifyError(?string $code, ?int $retryAfter): array
    {
        switch ($code) {
            case 'ai.http_401':
            case 'ai.http_403':
                return ['invalid', -100, null];
            case 'ai.http_429':
                return ['cooling', -10, max(60, $retryAfter ?? 60)];
            case 'ai.quota_exhausted':
                $secondsToNextDayUtc = (86400 - (time() % 86400));
                return ['exhausted', -5, $secondsToNextDayUtc];
            case 'ai.http_5xx':
                return [null, -3, null];
            case 'ai.timeout':
            case 'ai.network_error':
                return [null, -2, null];
            case 'ai.proxy_fail':
                return [null, -1, null];
            case 'ai.invalid_json':
            case 'ai.schema_mismatch':
                return [null, -1, null];
            case 'ai.content_filter':
                return [null, 0, null];
            default:
                return [null, -1, null];
        }
    }

    /**
     * @param array<int, array{key:object, score:float}> $candidates
     * @return array{key:object, score:float}|null
     */
    private function weightedPick(array $candidates): ?array
    {
        $sum = 0.0;
        foreach ($candidates as $c) $sum += max(0.0, $c['score']);
        if ($sum <= 0.0) {
            // All zero — uniform pick
            return $candidates[array_rand($candidates)] ?? null;
        }
        $r = mt_rand() / mt_getrandmax() * $sum;
        $acc = 0.0;
        foreach ($candidates as $c) {
            $acc += max(0.0, $c['score']);
            if ($r <= $acc) return $c;
        }
        return $candidates[0] ?? null;
    }
}
