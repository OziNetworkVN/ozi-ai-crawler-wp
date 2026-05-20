<?php

declare(strict_types=1);

namespace OziCrawler\Tests\Unit\Rewrite;

use OziCrawler\Rewrite\AiResult;
use PHPUnit\Framework\TestCase;

final class AiResultTest extends TestCase
{
    public function testErrorFactoryFlagsInvalid(): void
    {
        $r = AiResult::error('ai.http_429', 'rate limited', 429, 60);
        $this->assertFalse($r->jsonValid);
        $this->assertSame('ai.http_429', $r->errorCode);
        $this->assertSame('rate limited', $r->errorMessage);
        $this->assertSame(429, $r->httpStatus);
        $this->assertSame(60, $r->retryAfterSeconds);
        $this->assertSame([], $r->parsedJson);
    }

    public function testSuccessfulResultHasParsedJson(): void
    {
        $r = new AiResult(
            rawText: '{"title":"hi"}',
            parsedJson: ['title' => 'hi'],
            jsonValid: true,
            httpStatus: 200,
            durationMs: 123.4,
            promptChars: 100,
            responseChars: 50
        );
        $this->assertTrue($r->jsonValid);
        $this->assertNull($r->errorCode);
        $this->assertSame('hi', $r->parsedJson['title']);
        $this->assertSame(100, $r->promptChars);
    }
}
