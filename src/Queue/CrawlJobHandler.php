<?php

declare(strict_types=1);

namespace OziCrawler\Queue;

use OziCrawler\Db\Database;
use OziCrawler\Extraction\ExtractionService;
use OziCrawler\Observability\Logger;
use OziCrawler\Source\Adapter\AdapterRegistry;
use OziCrawler\Source\SourceRepository;
use OziCrawler\Source\SourceService;
use Throwable;

/**
 * Per-source crawl: fetch list URLs via adapter → create a run → enqueue per-URL
 * extract jobs. Scheduling next run is handled by SourceService::scheduleNextRun.
 */
final class CrawlJobHandler
{
    public function __construct(
        protected SourceService $sourceService,
        protected SourceRepository $sourceRepository,
        protected ExtractionService $extractionService,
        protected AdapterRegistry $adapters,
        protected Database $db,
        protected Logger $logger
    ) {}

    public function handle(int $sourceId): void
    {
        $source = $this->sourceRepository->find($sourceId);
        if (!$source) {
            $this->logger->warning('crawl', 'crawl.source_missing', null, ['source_id' => $sourceId]);
            return;
        }

        try {
            $config  = $source->config->toArray();
            $listUrl = (string) ($config['list_url_pattern'] ?? $config['list_url'] ?? '');
            if ($listUrl === '') {
                $this->logger->warning('crawl', 'crawl.no_list_url', null, ['source_id' => $sourceId]);
                return;
            }

            // Resolve {page} placeholder for page 1; pagination is Phase 2 enhancement.
            $url = str_replace('{page}', '1', $listUrl);

            $html = $this->extractionService->fetchHtml($url);
            $urls = $this->extractionService->extractList(
                $html,
                (string) ($config['list_item_selector'] ?? 'article'),
                (string) ($config['list_link_selector'] ?? 'a@href')
            );

            $runId = $this->createRun($sourceId, $source->blogId, count($urls));

            $enqueued = 0;
            foreach ($urls as $itemUrl) {
                if (!is_string($itemUrl) || $itemUrl === '') continue;
                if (function_exists('as_enqueue_async_action')) {
                    as_enqueue_async_action('ozc/crawl/extract_item', [
                        'run_id'    => $runId,
                        'source_id' => $sourceId,
                        'url'       => $itemUrl,
                    ], QueueBootstrapper::GROUP);
                    $enqueued++;
                }
            }

            $this->sourceService->scheduleNextRun($sourceId);

            $this->logger->info('crawl', 'crawl.done', null, [
                'source_id' => $sourceId,
                'run_id'    => $runId,
                'urls'      => count($urls),
                'enqueued'  => $enqueued,
            ]);
        } catch (Throwable $e) {
            $this->sourceService->markUnhealthy($sourceId, substr($e->getMessage(), 0, 500));
            $this->logger->error('crawl', 'crawl.exception', $e->getMessage(), ['source_id' => $sourceId]);
        }
    }

    private function createRun(int $sourceId, ?int $blogId, int $itemsFound): int
    {
        $id = $this->db->insert('runs', [
            'blog_id'      => $blogId,
            'source_id'    => $sourceId,
            'status'       => 'running',
            'started_at'   => gmdate('Y-m-d H:i:s'),
            'items_found'  => $itemsFound,
            'created_at'   => gmdate('Y-m-d H:i:s'),
        ]);
        return is_int($id) ? $id : 0;
    }
}
