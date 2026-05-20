<?php

declare(strict_types=1);

namespace OziCrawler\Source\Adapter;

class AdapterRegistry
{
    private array $adapters = [];

    public function __construct()
    {
        $this->load();
    }

    public function register(SourceAdapter $adapter): void
    {
        $this->adapters[$adapter->id()] = $adapter;
    }

    public function get(string $id): ?SourceAdapter
    {
        return $this->adapters[$id] ?? null;
    }

    public function all(): array
    {
        return $this->adapters;
    }

    private function load(): void
    {
        // Internal adapters
        $this->register(new GenericListAdapter());
        $this->register(new GenericSingleAdapter());

        // Allow external adapters via filter
        $this->adapters = apply_filters('ozc_register_adapter', $this->adapters);
    }
}
