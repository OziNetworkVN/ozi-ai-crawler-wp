<?php

declare(strict_types=1);

namespace OziCrawler\Rewrite;

/**
 * Default output JSON schema shipped with the plugin.
 * Spec: docs/08-ai-rewrite-engine.md §8.2 (CHỐT — KHÔNG ĐƯỢC ĐỔI).
 */
final class DefaultJsonSchema
{
    public static function schema(): array
    {
        return [
            '$schema'              => 'http://json-schema.org/draft-07/schema#',
            'type'                 => 'object',
            'additionalProperties' => false,
            'required'             => ['title', 'content'],
            'properties'           => [
                'title'    => ['type' => 'string', 'minLength' => 5, 'maxLength' => 200],
                'content'  => ['type' => 'string', 'minLength' => 200],
                'excerpt'  => ['type' => 'string', 'maxLength' => 500],
                'slug'     => ['type' => 'string'],
                'language' => ['type' => 'string'],
                'seo'      => [
                    'type'                 => 'object',
                    'additionalProperties' => false,
                    'properties'           => [
                        'meta_title'       => ['type' => 'string', 'maxLength' => 70],
                        'meta_description' => ['type' => 'string', 'maxLength' => 200],
                        'keywords'         => [
                            'type'     => 'array',
                            'items'    => ['type' => 'string'],
                            'maxItems' => 20,
                        ],
                    ],
                ],
                'social' => [
                    'type'                 => 'object',
                    'additionalProperties' => false,
                    'properties'           => [
                        'og_title'       => ['type' => 'string', 'maxLength' => 100],
                        'og_description' => ['type' => 'string', 'maxLength' => 200],
                        'og_image_url'   => ['type' => 'string', 'format' => 'uri'],
                        'twitter_card'   => [
                            'type' => 'string',
                            'enum' => ['summary', 'summary_large_image'],
                        ],
                    ],
                ],
                'metadata' => [
                    'type'                 => 'object',
                    'additionalProperties' => false,
                    'properties'           => [
                        'categories' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'tags'       => ['type' => 'array', 'items' => ['type' => 'string']],
                    ],
                ],
                'extras' => ['type' => 'object'],
            ],
        ];
    }

    public static function asJsonString(): string
    {
        return (string) wp_json_encode(self::schema(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
