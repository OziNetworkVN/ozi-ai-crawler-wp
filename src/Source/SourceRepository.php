<?php

declare(strict_types=1);

namespace OziCrawler\Source;

use DateTimeImmutable;

interface SourceRepository
{
    public function find(int $id): ?Source;
    public function findBySlug(string $slug): ?Source;
    public function search(array $filter = [], int $page = 1, int $perPage = 20): array;
    public function save(Source $source): Source;
    public function delete(int $id): bool;
    public function dueForRun(DateTimeImmutable $now, int $limit = 50): array;
}
