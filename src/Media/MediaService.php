<?php

declare(strict_types=1);

namespace OziCrawler\Media;

use OziCrawler\Dedupe\DedupeService;
use OziCrawler\Observability\Logger;

final class MediaService
{
    public function __construct(
        private MediaJobRepository $repository,
        private ImageDownloader $downloader,
        private WebpConverter $webpConverter,
        private Sideloader $sideloader,
        private DedupeService $dedupeService,
        private Logger $logger,
        private ?ImageSizeGuard $sizeGuard = null
    ) {}

    public function processJob(int $jobId): bool
    {
        $job = $this->repository->find($jobId);
        if (!$job || !in_array($job->status, ['queued', 'failed', 'retry'], true)) {
            return false;
        }

        $this->repository->update($jobId, [
            'status'  => 'running',
            'attempt' => $job->attempt + 1,
        ]);

        $tempPath = null;
        $finalPath = null;

        try {
            $existing = $this->repository->findSuccessfulByUrlHash($job->url_hash);
            if ($existing) {
                $this->repository->markAsDuplicate($jobId, (int) $existing->attachment_id, (string) $existing->image_hash);
                $this->logger->info('media', 'media.duplicate_url', null, ['job_id' => $jobId]);
                return true;
            }

            $download = $this->downloader->download($job->source_url);
            if (!$download) {
                $this->repository->update($jobId, [
                    'status'        => 'failed',
                    'error_code'    => 'media.download_fail',
                    'error_message' => 'Could not download image',
                ]);
                $this->logger->warning('media', 'media.download_fail', null, ['job_id' => $jobId, 'url' => $job->source_url]);
                return false;
            }

            $tempPath      = $download['path'];
            $mimeType      = $download['mime_type'];
            $bytesOriginal = $download['bytes'];

            // §14.5 strip EXIF for stable hashing (best-effort)
            $hashBytes = $this->stripExifInPlace($tempPath, $mimeType);
            $imageHash = $hashBytes !== null
                ? hash('sha256', $hashBytes)
                : (string) hash_file('sha256', $tempPath);

            $duplicateAttachmentId = $this->dedupeService->findImageDuplicate($imageHash, (int) ($job->blog_id ?? 0));
            if ($duplicateAttachmentId) {
                @unlink($tempPath);
                $this->repository->markAsDuplicate($jobId, $duplicateAttachmentId, $imageHash);
                $this->logger->info('media', 'media.duplicate_hash', null, ['job_id' => $jobId]);
                return true;
            }

            $finalPath = $tempPath;
            $finalMime = $mimeType;
            $bytesWebp = null;

            $webpPath = $this->webpConverter->convert($tempPath, $mimeType);
            if ($webpPath && $webpPath !== $tempPath) {
                $finalPath = $webpPath;
                $finalMime = 'image/webp';
                $bytesWebp = (int) filesize($webpPath);
                @unlink($tempPath);
                $tempPath = null;
                $this->logger->info('media', 'media.webp_converted', null, ['job_id' => $jobId]);
            }

            $filename = $this->buildFilename($job->source_url, $imageHash, $finalMime);
            $attachmentId = $this->sideloader->sideload($finalPath, $filename);
            if (!$attachmentId) {
                @unlink($finalPath);
                $this->repository->update($jobId, [
                    'status'        => 'failed',
                    'error_code'    => 'media.sideload_fail',
                    'error_message' => 'Failed to sideload image',
                ]);
                $this->logger->error('media', 'media.sideload_fail', null, ['job_id' => $jobId]);
                return false;
            }

            $this->dedupeService->recordHash(
                'image',
                $imageHash,
                'ozc_media_jobs',
                $attachmentId,
                null,
                (int) ($job->blog_id ?? 0)
            );

            $this->repository->update($jobId, [
                'status'         => 'done',
                'attachment_id'  => $attachmentId,
                'image_hash'     => $imageHash,
                'bytes_original' => $bytesOriginal,
                'bytes_webp'     => $bytesWebp,
            ]);

            return true;
        } catch (\Throwable $e) {
            if ($tempPath && file_exists($tempPath)) @unlink($tempPath);
            $this->repository->update($jobId, [
                'status'        => 'failed',
                'error_code'    => 'media.exception',
                'error_message' => substr($e->getMessage(), 0, 500),
            ]);
            $this->logger->error('media', 'media.exception', $e->getMessage(), ['job_id' => $jobId]);
            return false;
        }
    }

    private function buildFilename(string $sourceUrl, string $imageHash, string $mime): string
    {
        $path = (string) wp_parse_url($sourceUrl, PHP_URL_PATH);
        $base = $path !== '' ? basename($path) : '';
        $base = sanitize_file_name($base);
        $base = preg_replace('/\.[a-z0-9]{1,5}$/i', '', $base) ?? $base;
        if ($base === '') {
            $base = 'image';
        }
        $ext = match ($mime) {
            'image/webp' => 'webp',
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/gif'  => 'gif',
            'image/avif' => 'avif',
            default      => 'bin',
        };
        $short = substr($imageHash, 0, 8);
        return $short . '-' . substr($base, 0, 60) . '.' . $ext;
    }

    /** Strip EXIF in-place if Imagick available; return bytes used for hashing or null. */
    private function stripExifInPlace(string $file, string $mime): ?string
    {
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return null;
        }
        if (!class_exists('\Imagick')) {
            return null;
        }
        try {
            $im = new \Imagick($file);
            $im->stripImage();
            $im->writeImage($file);
            $bytes = (string) file_get_contents($file);
            $im->clear();
            return $bytes;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
