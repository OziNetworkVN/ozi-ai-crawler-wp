<?php

declare(strict_types=1);

namespace OziCrawler\Tests\Unit\Security;

use OziCrawler\Security\Sanitizer;
use PHPUnit\Framework\TestCase;

final class SanitizerTest extends TestCase
{
    public function testTextStripsTagsAndNewlines(): void
    {
        $this->assertSame('hello world', Sanitizer::text("hello\n<b>world</b>"));
    }

    public function testTextReturnsEmptyForNonScalar(): void
    {
        $this->assertSame('', Sanitizer::text(['a']));
        $this->assertSame('', Sanitizer::text(null));
    }

    public function testIntReturnsAbsoluteInteger(): void
    {
        $this->assertSame(42, Sanitizer::int('-42'));
        $this->assertSame(0, Sanitizer::int('abc'));
    }

    public function testEnumFallsBackToDefault(): void
    {
        $this->assertSame('a', Sanitizer::enum('a', ['a', 'b'], 'b'));
        $this->assertSame('b', Sanitizer::enum('c', ['a', 'b'], 'b'));
    }

    public function testUrlRejectsNonHttpScheme(): void
    {
        $this->assertSame('', Sanitizer::url('javascript:alert(1)'));
        $this->assertSame('', Sanitizer::url('file:///etc/passwd'));
    }

    public function testUrlAcceptsHttp(): void
    {
        $this->assertNotEmpty(Sanitizer::url('http://example.com/x?a=1'));
    }

    public function testJsonReturnsArrayOrNull(): void
    {
        $this->assertSame(['a' => 1], Sanitizer::json('{"a":1}'));
        $this->assertSame(['a' => 1], Sanitizer::json(['a' => 1]));
        $this->assertNull(Sanitizer::json('not json'));
        $this->assertNull(Sanitizer::json(''));
    }

    public function testRegexCompilesValidatesPattern(): void
    {
        $this->assertTrue(Sanitizer::regexCompiles('/^abc$/'));
        $this->assertFalse(Sanitizer::regexCompiles('/[unclosed'));
    }
}
