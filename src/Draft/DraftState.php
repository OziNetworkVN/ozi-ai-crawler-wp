<?php

declare(strict_types=1);

namespace OziCrawler\Draft;

final class DraftState
{
    public const NEW = 'new';
    public const ENQUEUED_REWRITE = 'enqueued_rewrite';
    public const REWRITING = 'rewriting';
    public const REWRITTEN = 'rewritten';
    public const ENQUEUED_PUBLISH = 'enqueued_publish';
    public const PUBLISHING = 'publishing';
    public const PUBLISHED = 'published';
    public const FAILED = 'failed';
    public const ABANDONED = 'abandoned';

    public static function all(): array
    {
        return [
            self::NEW,
            self::ENQUEUED_REWRITE,
            self::REWRITING,
            self::REWRITTEN,
            self::ENQUEUED_PUBLISH,
            self::PUBLISHING,
            self::PUBLISHED,
            self::FAILED,
            self::ABANDONED,
        ];
    }
}
