<?php

declare(strict_types=1);

namespace OziCrawler\Security;

final class PinnedHost
{
    public function __construct(
        public readonly string $host,
        public readonly string $pinnedIp,
        public readonly string $scheme,
        public readonly ?int $port,
        public readonly string $path,
        public readonly string $query
    ) {}

    public function defaultPort(): int
    {
        return $this->port ?? ($this->scheme === 'https' ? 443 : 80);
    }

    public function curlResolveEntry(): string
    {
        return sprintf('%s:%d:%s', $this->host, $this->defaultPort(), $this->pinnedIp);
    }
}
