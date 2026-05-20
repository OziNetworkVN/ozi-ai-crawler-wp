<?php

declare(strict_types=1);

namespace OziCrawler\Mapping;

final class NormalizedItem
{
    public function __construct(
        public readonly string $sourceUrl,
        public readonly int $sourceId,
        public readonly string $title,
        public readonly string $slugSeed,
        public readonly ?string $excerpt,
        public readonly string $contentHtml,
        public readonly string $contentText,
        public readonly string $language = 'vi',
        public readonly ?string $author = null,
        public readonly ?string $publishedAt = null,
        public readonly array $categories = [],
        public readonly array $tags = [],
        public readonly array $images = [],
        public readonly array $extra = []
    ) {}

    public function toArray(): array
    {
        return [
            'source_url'   => $this->sourceUrl,
            'source_id'    => $this->sourceId,
            'title'        => $this->title,
            'slug_seed'    => $this->slugSeed,
            'excerpt'      => $this->excerpt,
            'content_html' => $this->contentHtml,
            'content_text' => $this->contentText,
            'language'     => $this->language,
            'author'       => $this->author,
            'published_at' => $this->publishedAt,
            'categories'   => $this->categories,
            'tags'         => $this->tags,
            'images'       => $this->images,
            'extra'        => $this->extra,
        ];
    }
}
