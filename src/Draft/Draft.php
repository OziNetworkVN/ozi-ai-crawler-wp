<?php

declare(strict_types=1);

namespace OziCrawler\Draft;

class Draft
{
    public function __construct(
        public ?int $id = null,
        public ?int $blog_id = null,
        public int $normalized_id = 0,
        public int $source_id = 0,
        public string $state = DraftState::NEW,
        public array $state_context = [],
        public ?array $rewritten_json = null,
        public ?string $rewritten_hash = null,
        public ?string $rewritten_simhash = null,
        public int $retry_count = 0,
        public ?string $scheduled_publish_at = null,
        public ?int $published_post_id = null,
        public ?string $last_error = null,
        public ?string $created_at = null,
        public ?string $updated_at = null,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            id: isset($data['id']) ? (int) $data['id'] : null,
            blog_id: isset($data['blog_id']) ? (int) $data['blog_id'] : null,
            normalized_id: (int) $data['normalized_id'],
            source_id: (int) $data['source_id'],
            state: $data['state'],
            state_context: isset($data['state_context_json']) ? json_decode($data['state_context_json'], true) : [],
            rewritten_json: isset($data['rewritten_json']) ? json_decode($data['rewritten_json'], true) : null,
            rewritten_hash: $data['rewritten_hash'] ?? null,
            rewritten_simhash: $data['rewritten_simhash'] ?? null,
            retry_count: (int) ($data['retry_count'] ?? 0),
            scheduled_publish_at: $data['scheduled_publish_at'] ?? null,
            published_post_id: isset($data['published_post_id']) ? (int) $data['published_post_id'] : null,
            last_error: $data['last_error'] ?? null,
            created_at: $data['created_at'] ?? null,
            updated_at: $data['updated_at'] ?? null,
        );
    }

    public function toArray(): array
    {
        return [
            'blog_id' => $this->blog_id,
            'normalized_id' => $this->normalized_id,
            'source_id' => $this->source_id,
            'state' => $this->state,
            'state_context_json' => json_encode($this->state_context),
            'rewritten_json' => $this->rewritten_json ? json_encode($this->rewritten_json) : null,
            'rewritten_hash' => $this->rewritten_hash,
            'rewritten_simhash' => $this->rewritten_simhash,
            'retry_count' => $this->retry_count,
            'scheduled_publish_at' => $this->scheduled_publish_at,
            'published_post_id' => $this->published_post_id,
            'last_error' => $this->last_error,
        ];
    }
}
