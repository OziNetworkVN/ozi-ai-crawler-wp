<?php

declare(strict_types=1);

namespace OziCrawler\Queue;

use OziCrawler\Observability\Logger;
use OziCrawler\Publish\PublisherService;
use Throwable;

final class PublishJobHandler
{
    public function __construct(
        protected PublisherService $publisherService,
        protected Logger $logger
    ) {}

    public function handle(array $args): void
    {
        $draftId = (int) ($args['draft_id'] ?? 0);
        if ($draftId === 0) {
            return;
        }
        try {
            $this->publisherService->publish($draftId);
        } catch (Throwable $e) {
            $this->logger->error('publish', 'publish.handler_exception', $e->getMessage(), ['draft_id' => $draftId]);
            throw $e;
        }
    }
}
