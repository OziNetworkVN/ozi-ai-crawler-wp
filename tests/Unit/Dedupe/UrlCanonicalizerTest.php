<?php

declare(strict_types=1);

namespace OziCrawler\Tests\Unit\Dedupe;

use OziCrawler\Dedupe\UrlCanonicalizer;
use PHPUnit\Framework\TestCase;

final class UrlCanonicalizerTest extends TestCase
{
    public function testStripsUtmAndTrackingParams(): void
    {
        $c = new UrlCanonicalizer();
        $a = $c->canonicalize('https://Example.com/page?utm_source=fb&utm_medium=cpc&fbclid=abc&id=1');
        $b = $c->canonicalize('https://example.com/page?id=1');
        $this->assertSame($a, $b);
    }

    public function testLowercasesSchemeAndHost(): void
    {
        $c = new UrlCanonicalizer();
        $this->assertSame(
            $c->canonicalize('https://example.com/path'),
            $c->canonicalize('HTTPS://EXAMPLE.COM/path')
        );
    }

    public function testStripsDefaultPort(): void
    {
        $c = new UrlCanonicalizer();
        $this->assertSame(
            $c->canonicalize('http://example.com/x'),
            $c->canonicalize('http://example.com:80/x')
        );
        $this->assertSame(
            $c->canonicalize('https://example.com/x'),
            $c->canonicalize('https://example.com:443/x')
        );
    }

    public function testKeepsNonDefaultPort(): void
    {
        $c = new UrlCanonicalizer();
        $this->assertStringContainsString('8080', $c->canonicalize('http://example.com:8080/x'));
    }

    public function testStripsTrailingSlashExceptRoot(): void
    {
        $c = new UrlCanonicalizer();
        $this->assertSame(
            $c->canonicalize('https://example.com/path'),
            $c->canonicalize('https://example.com/path/')
        );
    }

    public function testKsortsQueryForStableHash(): void
    {
        $c = new UrlCanonicalizer();
        $this->assertSame(
            $c->canonicalize('https://example.com/?a=1&b=2'),
            $c->canonicalize('https://example.com/?b=2&a=1')
        );
    }
}
