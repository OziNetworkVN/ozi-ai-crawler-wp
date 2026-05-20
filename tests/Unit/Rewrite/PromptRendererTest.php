<?php

declare(strict_types=1);

namespace OziCrawler\Tests\Unit\Rewrite;

use OziCrawler\Rewrite\PromptRenderer;
use PHPUnit\Framework\TestCase;

final class PromptRendererTest extends TestCase
{
    public function testRendersScalarTokens(): void
    {
        $r = new PromptRenderer();
        $out = $r->render('Title: {{title}}, Lang: {{language}}', ['title' => 'Hello', 'language' => 'vi']);
        $this->assertSame('Title: Hello, Lang: vi', $out);
    }

    public function testRendersListTokensAsCsv(): void
    {
        $r = new PromptRenderer();
        $out = $r->render('Tags: {{tags}}', ['tags' => ['ai', 'wp', 'auto']]);
        $this->assertSame('Tags: ai, wp, auto', $out);
    }

    public function testStripsScriptStyleIframeFromContent(): void
    {
        $r = new PromptRenderer();
        $html = '<p>Hello</p><script>alert(1)</script><style>x{}</style><iframe src="x"></iframe><p>World</p>';
        $out = $r->render('{{content}}', ['content' => $html]);
        $this->assertStringNotContainsString('<script', $out);
        $this->assertStringNotContainsString('<style', $out);
        $this->assertStringNotContainsString('<iframe', $out);
        $this->assertStringContainsString('Hello', $out);
        $this->assertStringContainsString('World', $out);
    }

    public function testRendersDotPathCustomVars(): void
    {
        $r = new PromptRenderer();
        $out = $r->render('Brand: {{custom.brand_voice}}', ['custom' => ['brand_voice' => 'friendly']]);
        $this->assertSame('Brand: friendly', $out);
    }

    public function testMissingTokenRendersEmpty(): void
    {
        $r = new PromptRenderer();
        $this->assertSame('a:  b', (new PromptRenderer())->render('a: {{missing}} b', []));
    }

    public function testBuildTokensIncludesCanonicalKeys(): void
    {
        $r = new PromptRenderer();
        $tokens = $r->buildTokens([
            'title'        => 'T',
            'content_html' => '<p>x</p>',
            'language'     => 'en',
            'source_url'   => 'https://example.com/a',
            'author'       => 'Jane',
        ]);
        $this->assertArrayHasKey('title', $tokens);
        $this->assertArrayHasKey('content', $tokens);
        $this->assertArrayHasKey('source_domain', $tokens);
        $this->assertSame('example.com', $tokens['source_domain']);
        $this->assertSame('Jane', $tokens['author']);
    }

    public function testCustomVarsBecomeDotPathTokens(): void
    {
        $r = new PromptRenderer();
        $tokens = $r->buildTokens(['title' => 't'], ['target_lang' => 'vi']);
        $this->assertSame('vi', $tokens['custom.target_lang']);
    }
}
