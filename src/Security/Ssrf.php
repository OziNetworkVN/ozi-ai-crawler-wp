<?php

declare(strict_types=1);

namespace OziCrawler\Security;

/**
 * SSRF defense per docs/18-security-capability-nonce.md §18.8 (hardened).
 *
 * - Scheme allowlist: http, https only.
 * - Resolve hostname → check ALL IPs against blocklist.
 * - Pin IP + Host header (chống DNS rebinding).
 * - Re-check on every 30x redirect (max 5).
 */
final class Ssrf
{
    /** @var array<int, string> CIDR blocks treated as private/reserved. */
    private const BLOCKED_IPV4_CIDRS = [
        '0.0.0.0/8',
        '10.0.0.0/8',
        '100.64.0.0/10',     // CGNAT
        '127.0.0.0/8',
        '169.254.0.0/16',    // Link-local + AWS metadata
        '172.16.0.0/12',
        '192.0.0.0/24',
        '192.168.0.0/16',
        '198.18.0.0/15',
        '224.0.0.0/4',       // Multicast
        '240.0.0.0/4',       // Reserved
    ];

    public static function pin(string $url, bool $allowInternal = false): PinnedHost
    {
        $u = wp_parse_url($url);
        if (!$u || empty($u['scheme']) || empty($u['host'])) {
            throw new SsrfBlocked('invalid_url');
        }

        $scheme = strtolower($u['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new SsrfBlocked('scheme_not_allowed:' . $scheme);
        }

        $host = strtolower($u['host']);

        // Literal IP — check directly
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            $ips = self::resolveAll($host);
        }

        if (empty($ips)) {
            throw new SsrfBlocked('dns_fail:' . $host);
        }

        if (!$allowInternal) {
            foreach ($ips as $ip) {
                if (self::isBlockedIp($ip)) {
                    throw new SsrfBlocked('private_ip:' . $ip);
                }
            }
        }

        return new PinnedHost(
            host: $host,
            pinnedIp: $ips[0],
            scheme: $scheme,
            port: isset($u['port']) ? (int) $u['port'] : null,
            path: $u['path'] ?? '/',
            query: $u['query'] ?? ''
        );
    }

    public static function isBlockedIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            foreach (self::BLOCKED_IPV4_CIDRS as $cidr) {
                if (self::ipInCidr($ip, $cidr)) {
                    return true;
                }
            }
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            // Normalise to compact lowercase hex (e.g. ::1 → 0000:...:0001)
            $bin = inet_pton($ip);
            if ($bin === false) return true;
            $norm = strtolower(bin2hex($bin));   // 32 hex chars, no colons
            // Loopback ::1
            if ($norm === str_repeat('0', 31) . '1') return true;
            // Unspecified ::
            if ($norm === str_repeat('0', 32)) return true;
            // ULA fc00::/7  → first byte 0xfc or 0xfd
            $first = substr($norm, 0, 2);
            if ($first === 'fc' || $first === 'fd') return true;
            // Link-local fe80::/10 → first 10 bits = 1111111010xx → fe8 / fe9 / fea / feb
            $firstThree = substr($norm, 0, 3);
            if (in_array($firstThree, ['fe8', 'fe9', 'fea', 'feb'], true)) return true;
            // IPv4-mapped ::ffff:0:0/96 → first 80 bits zero, then ffff, then 32 bits IPv4
            if (str_starts_with($norm, str_repeat('0', 20) . 'ffff')) {
                $tail = substr($norm, 24, 8); // 8 hex = 32 bits
                $v4 = long2ip((int) hexdec($tail));
                if ($v4 && self::isBlockedIp($v4)) return true;
            }
            return false;
        }

        return true; // unknown → block
    }

    /** @return array<int, string> */
    private static function resolveAll(string $host): array
    {
        $ips = [];
        $v4 = @gethostbynamel($host);
        if (is_array($v4)) {
            $ips = array_values($v4);
        }
        $v6 = @dns_get_record($host, DNS_AAAA);
        if (is_array($v6)) {
            foreach ($v6 as $r) {
                if (!empty($r['ipv6'])) $ips[] = $r['ipv6'];
            }
        }
        return $ips;
    }

    private static function ipInCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr);
        $ipLong = ip2long($ip);
        $subLong = ip2long($subnet);
        if ($ipLong === false || $subLong === false) return false;
        $mask = -1 << (32 - (int) $bits);
        return ($ipLong & $mask) === ($subLong & $mask);
    }

    private static function expandIpv6(string $ip): string
    {
        $bin = inet_pton($ip);
        if ($bin === false) return $ip;
        $hex = bin2hex($bin);
        return implode(':', str_split($hex, 4));
    }
}
