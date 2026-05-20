<?php

declare(strict_types=1);

namespace OziCrawler\Tests\Unit\Dedupe;

use OziCrawler\Dedupe\Simhash;
use PHPUnit\Framework\TestCase;

final class SimhashTest extends TestCase
{
    public function testComputeReturns16HexChars(): void
    {
        $sh = (new Simhash())->compute(['hello', 'world']);
        $this->assertSame(16, strlen($sh));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $sh);
    }

    public function testEmptyTokensReturnsZeroes(): void
    {
        $this->assertSame(str_repeat('0', 16), (new Simhash())->compute([]));
    }

    public function testIdenticalInputsProduceIdenticalHash(): void
    {
        $s = new Simhash();
        $tokens = ['the', 'quick', 'brown', 'fox', 'jumps', 'over', 'lazy', 'dog'];
        $this->assertSame($s->compute($tokens), $s->compute($tokens));
    }

    public function testSimilarInputsHaveSmallHammingDistance(): void
    {
        $s = new Simhash();
        $base = explode(' ', str_repeat('the quick brown fox jumps over the lazy dog ', 5));
        $near = $base;
        $near[0] = 'a'; // one-token change
        $d = $s->hammingDistance($s->compute($base), $s->compute($near));
        $this->assertLessThanOrEqual(15, $d, "Distance for 1-word change should be small, got $d");
    }

    public function testCompletelyDifferentInputsHaveLargeHammingDistance(): void
    {
        $s = new Simhash();
        $a = explode(' ', str_repeat('alpha beta gamma delta epsilon zeta eta theta ', 5));
        $b = explode(' ', str_repeat('one two three four five six seven eight ', 5));
        $d = $s->hammingDistance($s->compute($a), $s->compute($b));
        $this->assertGreaterThanOrEqual(15, $d, "Different texts should differ by many bits, got $d");
    }

    public function testHammingDistanceOnIdenticalHashIsZero(): void
    {
        $s = new Simhash();
        $h = $s->compute(['x']);
        $this->assertSame(0, $s->hammingDistance($h, $h));
    }

    public function testHammingDistanceWithInvalidHexReturns64(): void
    {
        $s = new Simhash();
        $this->assertSame(64, $s->hammingDistance('zzzz', 'yyyy'));
    }
}
