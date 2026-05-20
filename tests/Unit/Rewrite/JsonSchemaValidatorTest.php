<?php

declare(strict_types=1);

namespace OziCrawler\Tests\Unit\Rewrite;

use OziCrawler\Rewrite\DefaultJsonSchema;
use OziCrawler\Rewrite\JsonSchemaValidator;
use PHPUnit\Framework\TestCase;

final class JsonSchemaValidatorTest extends TestCase
{
    public function testValidPayloadPasses(): void
    {
        $v = new JsonSchemaValidator();
        $payload = [
            'title'   => 'A reasonable title',
            'content' => str_repeat('Lorem ipsum dolor sit amet, consectetur adipiscing elit. ', 10),
        ];
        $this->assertTrue(
            $v->validate(json_encode($payload), DefaultJsonSchema::asJsonString())
        );
    }

    public function testMissingRequiredTitleFails(): void
    {
        $v = new JsonSchemaValidator();
        $payload = ['content' => str_repeat('x', 250)];
        $result = $v->validate(json_encode($payload), DefaultJsonSchema::asJsonString());
        $this->assertNotTrue($result);
    }

    public function testTooShortTitleFails(): void
    {
        $v = new JsonSchemaValidator();
        $payload = [
            'title'   => 'hi',  // minLength = 5
            'content' => str_repeat('x', 250),
        ];
        $result = $v->validate(json_encode($payload), DefaultJsonSchema::asJsonString());
        $this->assertNotTrue($result);
    }

    public function testAdditionalPropertyRejected(): void
    {
        $v = new JsonSchemaValidator();
        $payload = [
            'title'   => 'A title here',
            'content' => str_repeat('x', 250),
            'rogue_field' => 'should be rejected',
        ];
        $result = $v->validate(json_encode($payload), DefaultJsonSchema::asJsonString());
        $this->assertNotTrue($result);
    }

    public function testInvalidTwitterCardEnumRejected(): void
    {
        $v = new JsonSchemaValidator();
        $payload = [
            'title'   => 'A title here',
            'content' => str_repeat('x', 250),
            'social'  => ['twitter_card' => 'banana'],
        ];
        $result = $v->validate(json_encode($payload), DefaultJsonSchema::asJsonString());
        $this->assertNotTrue($result);
    }
}
