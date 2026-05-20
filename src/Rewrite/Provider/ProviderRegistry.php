<?php

declare(strict_types=1);

namespace OziCrawler\Rewrite\Provider;

use InvalidArgumentException;

final class ProviderRegistry
{
    /** @var array<string, AiProvider> */
    private array $providers = [];

    public function register(AiProvider $provider): void
    {
        $this->providers[$provider->id()] = $provider;
    }

    public function get(string $id): AiProvider
    {
        if (!isset($this->providers[$id])) {
            throw new InvalidArgumentException("AI provider not registered: $id");
        }
        return $this->providers[$id];
    }

    public function has(string $id): bool
    {
        return isset($this->providers[$id]);
    }

    /** @return array<string, AiProvider> */
    public function all(): array
    {
        return $this->providers;
    }
}
