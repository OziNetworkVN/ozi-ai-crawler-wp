<?php

declare(strict_types=1);

namespace OziCrawler\Rewrite;

class PromptProfile
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $systemPrompt,
        public readonly string $userPromptTemplate,
        public readonly string $outputJsonSchema,
        public readonly array $variables,
    ) {}
}
