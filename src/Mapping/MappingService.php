<?php

declare(strict_types=1);

namespace OziCrawler\Mapping;

use OziCrawler\Extraction\RawItem;
use OziCrawler\Extraction\TransformPipeline;
use OziCrawler\Support\Arr;
use OziCrawler\Support\Str;

class MappingService
{
    public function __construct(
        private readonly TransformPipeline $pipeline
    ) {}

    public function apply(RawItem $rawItem, array $mappingConfig, int $sourceId): NormalizedItem
    {
        $data = $rawItem->fields;

        $title = $this->mapField($data, $mappingConfig['title'] ?? ['from' => 'title']);
        $contentHtml = $this->mapField($data, $mappingConfig['content_html'] ?? ['from' => 'content']);
        $excerpt = $this->mapField($data, $mappingConfig['excerpt'] ?? ['from' => 'excerpt', 'fallback_from' => 'content']);
        $author = $this->mapField($data, $mappingConfig['author'] ?? ['from' => 'author']);
        $publishedAt = $this->mapField($data, $mappingConfig['published_at'] ?? ['from' => 'published_at']);
        $categories = (array) $this->mapField($data, $mappingConfig['categories'] ?? ['from' => 'categories']);
        $tags = (array) $this->mapField($data, $mappingConfig['tags'] ?? ['from' => 'tags']);
        $language = $mappingConfig['language']['static'] ?? 'vi';

        // Images mapping
        $images = $this->mapImages($data, $mappingConfig);

        // Content text and fingerprinting
        $contentText = $this->generateContentText($contentHtml);
        
        return new NormalizedItem(
            sourceUrl: $rawItem->sourceUrl,
            sourceId: $sourceId,
            title: (string) $title,
            slugSeed: Str::slug((string) $title),
            excerpt: (string) $excerpt,
            contentHtml: (string) $contentHtml,
            contentText: $contentText,
            language: $language,
            author: (string) $author,
            publishedAt: (string) $publishedAt,
            categories: $categories,
            tags: $tags,
            images: $images,
            extra: [
                'content_hash' => hash('sha256', $contentText),
            ]
        );
    }

    protected function mapField(array $data, array $config): mixed
    {
        $value = null;

        if (isset($config['static'])) {
            $value = $config['static'];
        } elseif (isset($config['from'])) {
            $value = Arr::get($data, $config['from']);
        }

        if (empty($value) && isset($config['fallback_from'])) {
            $value = Arr::get($data, $config['fallback_from']);
        }

        if ($value !== null && !empty($config['transforms'])) {
            $value = $this->pipeline->process($value, $config['transforms']);
        }

        return $value;
    }

    protected function mapImages(array $data, array $mappingConfig): array
    {
        $images = [];

        // Featured image
        $featured = $this->mapField($data, $mappingConfig['images.featured'] ?? ['from' => 'featured_image']);
        if ($featured) {
            $images[] = ['url' => $featured, 'role' => 'featured'];
        }

        // Inline images
        $inline = $this->mapField($data, $mappingConfig['images.inline'] ?? ['from' => 'images_inline']);
        if ($inline) {
            if (is_array($inline)) {
                foreach ($inline as $url) {
                    $images[] = ['url' => $url, 'role' => 'inline'];
                }
            } else {
                $images[] = ['url' => $inline, 'role' => 'inline'];
            }
        }

        return $images;
    }

    protected function generateContentText(string $html): string
    {
        $text = strip_tags($html);
        $text = preg_replace('/\s+/', ' ', $text);
        return trim(mb_strtolower($text));
    }
}
