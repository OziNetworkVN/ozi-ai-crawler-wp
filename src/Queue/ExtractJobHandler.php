<?php

declare(strict_types=1);

namespace OziCrawler\Queue;

use OziCrawler\Db\Database;
use OziCrawler\Dedupe\DedupeService;
use OziCrawler\Draft\DraftService;
use OziCrawler\Extraction\ExtractionService;
use OziCrawler\Mapping\MappingService;
use OziCrawler\Mapping\NormalizedItem;
use OziCrawler\Observability\Logger;
use OziCrawler\Source\SourceRepository;
use Throwable;

/**
 * Per-URL extraction pipeline:
 *   fetch HTML → dedupe L1 (URL) → extract raw → mapping → dedupe L2 (content) →
 *   persist items_raw + items_normalized → create draft → enqueue media + rewrite.
 *
 * Spec: docs/02-architecture.md §2.3, docs/21-dedupe-and-canonical.md §21.2-21.3.
 */
final class ExtractJobHandler
{
    public function __construct(
        protected ExtractionService $extractionService,
        protected MappingService $mappingService,
        protected DedupeService $dedupeService,
        protected DraftService $draftService,
        protected SourceRepository $sourceRepository,
        protected Database $db,
        protected Logger $logger
    ) {}

    public function handle(array $args): void
    {
        $runId    = (int) ($args['run_id']    ?? 0);
        $sourceId = (int) ($args['source_id'] ?? 0);
        $url      = (string) ($args['url']    ?? '');

        if ($url === '' || $sourceId === 0) {
            $this->logger->warning('extract', 'extract.bad_args', null, $args);
            return;
        }

        $source = $this->sourceRepository->find($sourceId);
        if (!$source) {
            $this->logger->warning('extract', 'extract.source_missing', null, ['source_id' => $sourceId]);
            return;
        }

        try {
            // Layer 1 — URL canonical dedupe (before fetching detail page)
            $blogId = $source->blogId ?? null;
            if ($this->dedupeService->isUrlDuplicate($url, $blogId, $sourceId)) {
                $this->logger->info('dedupe', 'dedupe.duplicate_url', null, ['url' => $url, 'source_id' => $sourceId]);
                return;
            }

            $config = $source->config->toArray();
            $fetchOpts = $config['fetch_opts'] ?? [];
            $html = $this->extractionService->fetchHtml($url, $fetchOpts);

            $selectors = $config['detail_selectors'] ?? [];
            $rawItem = $this->extractionService->extractSingle($html, $selectors, $url);

            // Mapping
            $mappingConfig = $config['mapping'] ?? [];
            $normalized = $this->mappingService->apply($rawItem, $mappingConfig, $sourceId);

            if ($normalized->title === '' || strlen($normalized->contentHtml) < 200) {
                $this->logger->warning('extract', 'extract.validation_failed', 'title or content too short', [
                    'url' => $url,
                ]);
                return;
            }

            // Layer 2 — content dedupe (pre-rewrite)
            $contentCheck = $this->dedupeService->checkContentDuplicate(
                $normalized->contentHtml,
                $blogId,
                $sourceId,
                'content_pre'
            );
            if (!empty($contentCheck['duplicate'])) {
                $this->logger->info('dedupe', 'dedupe.duplicate_content_' . ($contentCheck['type'] ?? 'exact'), null, [
                    'url'      => $url,
                    'distance' => $contentCheck['distance'] ?? 0,
                ]);
                return;
            }

            // Persist raw + normalized
            $rawId = $this->persistRaw($runId, $sourceId, $url, $rawItem->fields, $blogId);
            if ($rawId === null) {
                $this->logger->warning('extract', 'extract.raw_dup_or_fail', null, ['url' => $url]);
                return;
            }

            $normalizedId = $this->persistNormalized(
                $rawId,
                $sourceId,
                $url,
                $normalized,
                (string) $contentCheck['hash'],
                (string) ($contentCheck['simhash'] ?? ''),
                $blogId
            );
            if ($normalizedId === null) {
                $this->logger->error('extract', 'extract.normalized_persist_fail', null, ['url' => $url]);
                return;
            }

            // Record dedupe hashes
            $this->dedupeService->recordHash('url', sha1($url), 'ozc_items_normalized', $normalizedId, null, $blogId, $sourceId);
            $this->dedupeService->recordHash(
                'content_pre',
                (string) $contentCheck['hash'],
                'ozc_items_normalized',
                $normalizedId,
                (string) ($contentCheck['simhash'] ?? ''),
                $blogId,
                $sourceId
            );

            // Create draft
            $draft = $this->draftService->createFromNormalized($normalizedId, $sourceId, $blogId);

            // Enqueue media jobs (featured + inline)
            $this->enqueueMediaJobs($draft->id ?? 0, $normalized, $blogId);

            // Enqueue rewrite
            if (function_exists('as_enqueue_async_action')) {
                as_enqueue_async_action('ozc/rewrite/job', ['draft_id' => $draft->id, 'attempt' => 0], QueueBootstrapper::GROUP);
            }

            $this->logger->info('extract', 'extract.done', null, [
                'url' => $url, 'draft_id' => $draft->id, 'source_id' => $sourceId,
            ]);
        } catch (Throwable $e) {
            $this->logger->error('extract', 'extract.exception', $e->getMessage(), [
                'url' => $url, 'source_id' => $sourceId,
            ]);
            throw $e;
        }
    }

    private function persistRaw(int $runId, int $sourceId, string $url, array $fields, ?int $blogId): ?int
    {
        $urlHash = sha1($url);
        $id = $this->db->insert('items_raw', [
            'blog_id'         => $blogId,
            'run_id'          => $runId,
            'source_id'       => $sourceId,
            'source_url'      => $url,
            'url_hash'        => $urlHash,
            'raw_fields_json' => (string) wp_json_encode($fields),
            'fetched_at'      => gmdate('Y-m-d H:i:s'),
            'created_at'      => gmdate('Y-m-d H:i:s'),
        ]);
        return is_int($id) && $id > 0 ? $id : null;
    }

    private function persistNormalized(
        int $rawId,
        int $sourceId,
        string $url,
        NormalizedItem $n,
        string $contentHash,
        string $simhash,
        ?int $blogId
    ): ?int {
        $id = $this->db->insert('items_normalized', [
            'blog_id'      => $blogId,
            'raw_id'       => $rawId,
            'source_id'    => $sourceId,
            'source_url'   => $url,
            'url_hash'     => sha1($url),
            'title'        => substr($n->title, 0, 500),
            'data_json'    => (string) wp_json_encode($n->toArray()),
            'content_hash' => $contentHash,
            'simhash'      => $simhash !== '' ? substr($simhash, 0, 16) : null,
            'created_at'   => gmdate('Y-m-d H:i:s'),
        ]);
        return is_int($id) && $id > 0 ? $id : null;
    }

    private function enqueueMediaJobs(int $draftId, NormalizedItem $n, ?int $blogId): void
    {
        if ($draftId === 0) return;
        foreach ($n->images as $img) {
            $imgUrl = (string) ($img['url'] ?? '');
            if ($imgUrl === '') continue;
            $role = in_array($img['role'] ?? 'inline', ['featured', 'inline', 'gallery'], true)
                ? $img['role']
                : 'inline';

            $mediaJobId = $this->db->insert('media_jobs', [
                'blog_id'    => $blogId,
                'draft_id'   => $draftId,
                'source_url' => $imgUrl,
                'url_hash'   => sha1($imgUrl),
                'role'       => $role,
                'status'     => 'queued',
                'attempt'    => 0,
                'created_at' => gmdate('Y-m-d H:i:s'),
            ]);

            if (is_int($mediaJobId) && $mediaJobId > 0 && function_exists('as_enqueue_async_action')) {
                as_enqueue_async_action('ozc/media/job', ['media_job_id' => $mediaJobId], QueueBootstrapper::GROUP);
            }
        }
    }
}
