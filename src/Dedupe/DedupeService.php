<?php

declare(strict_types=1);

namespace OziCrawler\Dedupe;

use OziCrawler\Settings\Settings;

class DedupeService
{
    public function __construct(
        private DedupeRepository $repository,
        private UrlCanonicalizer $canonicalizer,
        private ContentHasher $contentHasher,
        private Simhash $simhash,
        private Settings $settings
    ) {}

    /**
     * Check if a URL is a duplicate
     */
    public function isUrlDuplicate(string $url, ?int $blogId = null, ?int $sourceId = null): bool
    {
        $canonical = $this->canonicalizer->canonicalize($url);
        $hash = sha1($canonical);
        
        $scope = $this->settings->get('dedupe_url_scope', 'global');
        $filterSourceId = $scope === 'per_source' ? $sourceId : null;

        return $this->repository->exists('url', $hash, $blogId, $filterSourceId);
    }

    /**
     * Check if content is a duplicate (exact or near)
     */
    public function checkContentDuplicate(string $html, ?int $blogId = null, ?int $sourceId = null, string $scope = 'content_pre'): array
    {
        $normalized = $this->contentHasher->normalize($html);
        $hash = hash('sha256', $normalized);

        $dedupeScope = $this->settings->get('dedupe_content_scope', 'global');
        $filterSourceId = $dedupeScope === 'per_source' ? $sourceId : null;

        // 1. Exact check
        if ($this->repository->exists($scope, $hash, $blogId, $filterSourceId)) {
            return ['duplicate' => true, 'type' => 'exact', 'hash' => $hash];
        }

        // 2. Near check using Simhash
        $tokens = explode(' ', $normalized);
        $sh = $this->simhash->compute($tokens);
        
        $thresholdDup = (int) $this->settings->get('simhash_threshold_dup', 3);
        $thresholdSimilar = (int) $this->settings->get('simhash_threshold_similar', 6);

        $candidates = $this->repository->getSimhashes($scope, $blogId, $filterSourceId);
        
        $bestDistance = 65;
        $bestRefId = null;

        foreach ($candidates as $candidate) {
            $distance = $this->simhash->hammingDistance($sh, $candidate->simhash);
            if ($distance < $bestDistance) {
                $bestDistance = $distance;
                $bestRefId = (int) $candidate->ref_id;
            }
        }

        if ($bestDistance <= $thresholdDup) {
            return [
                'duplicate' => true, 
                'type' => 'near', 
                'distance' => $bestDistance, 
                'ref_id' => $bestRefId, 
                'simhash' => $sh,
                'hash' => $hash
            ];
        }

        if ($bestDistance <= $thresholdSimilar) {
            return [
                'duplicate' => false, 
                'similar' => true, 
                'distance' => $bestDistance, 
                'ref_id' => $bestRefId, 
                'simhash' => $sh,
                'hash' => $hash
            ];
        }

        return [
            'duplicate' => false, 
            'similar' => false, 
            'simhash' => $sh,
            'hash' => $hash
        ];
    }

    /**
     * Check if an image is a duplicate
     */
    public function isImageDuplicate(string $imageHash, ?int $blogId = null): bool
    {
        return $this->repository->exists('image', $imageHash, $blogId);
    }

    /**
     * Find duplicate image and return its attachment ID (ref_id)
     */
    public function findImageDuplicate(string $imageHash, ?int $blogId = null): ?int
    {
        return $this->repository->findRefId('image', $imageHash, $blogId);
    }

    /**
     * Compute a simhash for rewritten content (Layer 3 / hashing helper).
     */
    public function computeContentSimhash(string $html): string
    {
        $normalized = $this->contentHasher->normalize($html);
        $tokens = $normalized === '' ? [] : explode(' ', $normalized);
        return $this->simhash->compute($tokens);
    }

    /**
     * Store a dedupe hash
     */
    public function recordHash(string $scope, string $hash, string $refTable, int $refId, ?string $simhash = null, ?int $blogId = null, ?int $sourceId = null): void
    {
        $this->repository->store([
            'blog_id' => $blogId,
            'scope' => $scope,
            'hash' => $hash,
            'simhash' => $simhash,
            'ref_table' => $refTable,
            'ref_id' => $refId,
            'source_id' => $sourceId,
            'created_at' => current_time('mysql', true),
        ]);
    }
}
