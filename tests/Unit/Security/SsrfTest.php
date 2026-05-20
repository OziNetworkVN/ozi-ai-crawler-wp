<?php

declare(strict_types=1);

namespace OziCrawler\Tests\Unit\Security;

use OziCrawler\Security\Ssrf;
use OziCrawler\Security\SsrfBlocked;
use PHPUnit\Framework\TestCase;

final class SsrfTest extends TestCase
{
    /**
     * @dataProvider blockedIpProvider
     */
    public function testIsBlockedIpDetectsPrivateAndReserved(string $ip): void
    {
        $this->assertTrue(Ssrf::isBlockedIp($ip), "Expected $ip to be blocked");
    }

    public static function blockedIpProvider(): array
    {
        return [
            'loopback v4'        => ['127.0.0.1'],
            'private 10/8'       => ['10.5.5.5'],
            'private 172.16/12'  => ['172.20.1.1'],
            'private 192.168/16' => ['192.168.1.1'],
            'link-local 169.254' => ['169.254.169.254'], // AWS metadata
            'CGNAT 100.64/10'    => ['100.64.0.1'],
            'multicast'          => ['224.0.0.1'],
            'broadcast/reserved' => ['255.255.255.255'],
            'IPv6 loopback'      => ['::1'],
            'IPv6 ULA fc'        => ['fc00::1'],
            'IPv6 link-local'    => ['fe80::1'],
        ];
    }

    /**
     * @dataProvider allowedIpProvider
     */
    public function testIsBlockedIpAllowsPublic(string $ip): void
    {
        $this->assertFalse(Ssrf::isBlockedIp($ip), "Expected $ip to be allowed");
    }

    public static function allowedIpProvider(): array
    {
        return [
            'cloudflare DNS'  => ['1.1.1.1'],
            'google DNS'      => ['8.8.8.8'],
            'public IPv4'     => ['151.101.1.69'],
            'public IPv6'     => ['2606:4700:4700::1111'],
        ];
    }

    public function testPinRejectsNonHttpScheme(): void
    {
        $this->expectException(SsrfBlocked::class);
        Ssrf::pin('file:///etc/passwd');
    }

    public function testPinRejectsLiteralPrivateIp(): void
    {
        $this->expectException(SsrfBlocked::class);
        $this->expectExceptionMessageMatches('/private_ip/');
        Ssrf::pin('http://127.0.0.1/');
    }

    public function testPinRejectsAwsMetadataIp(): void
    {
        $this->expectException(SsrfBlocked::class);
        Ssrf::pin('http://169.254.169.254/latest/meta-data/');
    }

    public function testPinAcceptsAllowInternalToggle(): void
    {
        $pin = Ssrf::pin('http://127.0.0.1:8080/api', allowInternal: true);
        $this->assertSame('127.0.0.1', $pin->host);
        $this->assertSame(8080, $pin->port);
    }

    public function testPinReturnsAllFieldsForPublicHost(): void
    {
        $pin = Ssrf::pin('http://1.1.1.1/path?q=1');
        $this->assertSame('1.1.1.1', $pin->pinnedIp);
        $this->assertSame('http', $pin->scheme);
        $this->assertSame('/path', $pin->path);
        $this->assertSame('q=1', $pin->query);
        $this->assertSame(80, $pin->defaultPort());
    }
}
