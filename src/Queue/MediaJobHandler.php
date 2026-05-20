<?php

declare(strict_types=1);

namespace OziCrawler\Queue;

use OziCrawler\Media\MediaService;
use OziCrawler\Observability\Logger;
use Throwable;

final class MediaJobHandler
{
    public function __construct(
        private MediaService $mediaService,
        private Logger $logger
    ) {}

    public function handle(int $mediaJobId): void
    {
        try {
            $this->mediaService->processJob($mediaJobId);
        } catch (Throwable $e) {
            $this->logger->error('media', 'media.handler_exception', $e->getMessage(), [
                'job_id' => $mediaJobId,
            ]);
        }
    }
}
