<?php

declare(strict_types=1);

namespace OziCrawler\Media;

class Sideloader
{
    /**
     * Sideload image into WordPress media library
     *
     * @param string $filePath
     * @param string $filename
     * @param int $parentPostId
     * @return int|null Attachment ID or null if failed
     */
    public function sideload(string $filePath, string $filename, int $parentPostId = 0): ?int
    {
        if (!file_exists($filePath)) {
            return null;
        }

        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        // BẬT context flag to disable intermediate sizes via filters (implemented in ImageSizeGuard)
        $GLOBALS['ozc_sideloading_now'] = true;

        try {
            $fileArray = [
                'name'     => $filename,
                'tmp_name' => $filePath,
            ];

            // media_handle_sideload will move the file, so we don't need to unlink it if successful
            $attachmentId = media_handle_sideload($fileArray, $parentPostId);

            if (is_wp_error($attachmentId)) {
                return null;
            }

            update_post_meta($attachmentId, '_ozc_managed', '1');

            return (int) $attachmentId;
        } finally {
            unset($GLOBALS['ozc_sideloading_now']);
        }
    }
}
