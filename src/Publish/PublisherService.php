<?php

declare(strict_types=1);

namespace OziCrawler\Publish;

use OziCrawler\Db\Database;
use OziCrawler\Draft\DraftService;
use OziCrawler\Draft\DraftState;
use OziCrawler\Observability\Logger;
use OziCrawler\Routing\RateLimiterService;

final class PublisherService
{
    public function __construct(
        private PostBuilder $postBuilder,
        private SeoMetaWriter $seoMetaWriter,
        private DraftService $draftService,
        private PublishJobRepository $publishJobRepository,
        private RateLimiterService $limiter,
        private Logger $logger,
        private ?Database $db = null
    ) {}

    /**
     * Publish a draft by ID. Returns the resulting post ID, or 0 on failure / skip.
     */
    public function publish(int $draftId): int
    {
        $draft = $this->draftService->find($draftId);
        if (!$draft) {
            $this->logger->warning('publish', 'publish.draft_missing', null, ['draft_id' => $draftId]);
            return 0;
        }

        if (!$draft->rewritten_json || !is_array($draft->rewritten_json)) {
            $this->logger->warning('publish', 'publish.no_rewritten_data', null, ['draft_id' => $draftId]);
            return 0;
        }

        if ($draft->published_post_id) {
            $this->logger->info('publish', 'publish.idempotent_skip', null, ['draft_id' => $draftId, 'post_id' => $draft->published_post_id]);
            return (int) $draft->published_post_id;
        }

        // Rate limiter — system + per-source publish caps
        $decision = $this->limiter->isAllowedMulti([
            ['scope' => 'system', 'ref' => 'system',                'limits' => ['minute' => 5, 'hour' => 50, 'day' => 300]],
            ['scope' => 'source', 'ref' => (string) $draft->source_id, 'limits' => []],
        ], 'publish');

        if (!$decision['allowed']) {
            $this->publishJobRepository->markBlockedByQuota($draftId, $decision['retry_after'] ?? 60);
            $this->logger->notice('publish', 'publish.blocked_by_quota', $decision['blocked_by'], ['draft_id' => $draftId]);
            return 0;
        }

        try {
            $postArr = $this->postBuilder->build($draft->rewritten_json, $draft);
            do_action('ozc_before_publish_post', $postArr, $draft, $draft->rewritten_json);
            $postArr = apply_filters('ozc_publish_post_args', $postArr, $draft, $draft->rewritten_json);

            $postId = wp_insert_post($postArr, true);
            if (is_wp_error($postId)) {
                $this->logger->error('publish', 'publish.wp_insert_fail', $postId->get_error_message(), ['draft_id' => $draftId]);
                return 0;
            }

            $this->seoMetaWriter->write((int) $postId, $draft->rewritten_json);

            // Replace inline image URLs with attachment URLs (best-effort).
            $this->replaceInlineImageUrls((int) $postId, $draftId);

            // Update draft state.
            $this->draftService->transition($draftId, DraftState::PUBLISHED, ['post_id' => (int) $postId]);
            $this->markDraftPublished($draftId, (int) $postId);

            $this->limiter->increment('system', 'system',                'publish');
            $this->limiter->increment('source', (string) $draft->source_id, 'publish');

            do_action('ozc_after_publish_post', (int) $postId, $draft, $draft->rewritten_json);

            $this->logger->info('publish', 'publish.created', null, [
                'draft_id' => $draftId,
                'post_id'  => (int) $postId,
            ]);

            return (int) $postId;
        } catch (\Throwable $e) {
            $this->logger->error('publish', 'publish.exception', $e->getMessage(), ['draft_id' => $draftId]);
            return 0;
        }
    }

    private function markDraftPublished(int $draftId, int $postId): void
    {
        if ($this->db === null) return;
        $this->db->update('drafts', [
            'published_post_id' => $postId,
        ], ['id' => $draftId]);
    }

    private function replaceInlineImageUrls(int $postId, int $draftId): void
    {
        if ($this->db === null) return;
        $wpdb = $this->db->getWpdb();
        $jobs = $wpdb->get_results($wpdb->prepare(
            "SELECT source_url, attachment_id FROM `{$this->db->table('ozc_media_jobs')}`
              WHERE draft_id = %d AND attachment_id IS NOT NULL",
            $draftId
        ));
        if (!is_array($jobs) || empty($jobs)) return;

        $post = get_post($postId);
        if (!$post) return;

        $content = (string) $post->post_content;
        foreach ($jobs as $j) {
            $newUrl = wp_get_attachment_url((int) $j->attachment_id);
            if (!$newUrl) continue;
            $content = str_replace((string) $j->source_url, $newUrl, $content);
        }

        wp_update_post([
            'ID'           => $postId,
            'post_content' => $content,
        ]);
    }
}
