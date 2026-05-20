<?php

declare(strict_types=1);

namespace OziCrawler\Tests\Unit\Routing;

use OziCrawler\Routing\HttpResponse;
use PHPUnit\Framework\TestCase;

final class HttpResponseTest extends TestCase
{
    public function testIsSuccessFor2xx(): void
    {
        $this->assertTrue((new HttpResponse(200, [], 'body'))->isSuccess());
        $this->assertTrue((new HttpResponse(204, [], ''))->isSuccess());
        $this->assertFalse((new HttpResponse(301, [], ''))->isSuccess());
        $this->assertFalse((new HttpResponse(500, [], ''))->isSuccess());
    }

    public function testHeaderIsCaseInsensitive(): void
    {
        $r = new HttpResponse(200, ['Content-Type' => 'application/json'], '');
        $this->assertSame('application/json', $r->header('content-type'));
        $this->assertSame('application/json', $r->header('CONTENT-TYPE'));
    }

    public function testRetryAfterParsesSeconds(): void
    {
        $r = new HttpResponse(429, ['Retry-After' => '60'], '');
        $this->assertSame(60, $r->retryAfterSeconds());
    }

    public function testRetryAfterParsesHttpDate(): void
    {
        $future = gmdate('D, d M Y H:i:s', time() + 120) . ' GMT';
        $r = new HttpResponse(429, ['Retry-After' => $future], '');
        $secs = $r->retryAfterSeconds();
        $this->assertGreaterThan(60, $secs);
        $this->assertLessThanOrEqual(125, $secs);
    }

    public function testRetryAfterNullWhenAbsent(): void
    {
        $this->assertNull((new HttpResponse(200, [], ''))->retryAfterSeconds());
    }

    public function testHasErrorWhenMetaErrorSet(): void
    {
        $r = new HttpResponse(0, [], '', ['error' => 'ssrf_blocked:foo']);
        $this->assertTrue($r->hasError());
        $this->assertSame('ssrf_blocked:foo', $r->errorMessage());
    }
}
