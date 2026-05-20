<?php

declare(strict_types=1);

namespace OziCrawler\Tests\Unit\Rewrite;

use OziCrawler\Rewrite\DefaultJsonSchema;
use PHPUnit\Framework\TestCase;

final class DefaultJsonSchemaTest extends TestCase
{
    public function testSchemaIsValidJson(): void
    {
        $json = DefaultJsonSchema::asJsonString();
        $decoded = json_decode($json, true);
        $this->assertIsArray($decoded);
        $this->assertSame(JSON_ERROR_NONE, json_last_error());
    }

    public function testSchemaHasRequiredFields(): void
    {
        $schema = DefaultJsonSchema::schema();
        $this->assertSame(['title', 'content'], $schema['required']);
    }

    public function testSchemaStrictModeOnObjectRoots(): void
    {
        $schema = DefaultJsonSchema::schema();
        $this->assertFalse($schema['additionalProperties']);
        $this->assertFalse($schema['properties']['seo']['additionalProperties']);
        $this->assertFalse($schema['properties']['social']['additionalProperties']);
        $this->assertFalse($schema['properties']['metadata']['additionalProperties']);
    }

    public function testTitleMaxLengthIs200(): void
    {
        $schema = DefaultJsonSchema::schema();
        $this->assertSame(200, $schema['properties']['title']['maxLength']);
    }

    public function testTwitterCardEnumValues(): void
    {
        $schema = DefaultJsonSchema::schema();
        $this->assertSame(
            ['summary', 'summary_large_image'],
            $schema['properties']['social']['properties']['twitter_card']['enum']
        );
    }
}
