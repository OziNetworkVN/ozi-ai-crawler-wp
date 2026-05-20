<?php

declare(strict_types=1);

namespace OziCrawler\Extraction;

final class SelectorMap
{
    public function __construct(
        private readonly array $selectors = []
    ) {}

    public static function fromArray(array $selectors): self
    {
        return new self($selectors);
    }

    public function all(): array
    {
        return $this->selectors;
    }

    public function get(string $field): ?string
    {
        return $this->selectors[$field] ?? null;
    }
}
