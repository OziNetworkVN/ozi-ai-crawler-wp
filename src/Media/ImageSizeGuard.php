<?php

declare(strict_types=1);

namespace OziCrawler\Media;

use OziCrawler\Settings\Settings;

class ImageSizeGuard
{
    private Settings $settings;

    public function __construct(Settings $settings)
    {
        $this->settings = $settings;
    }

    public function register(): void
    {
        add_filter('intermediate_image_sizes_advanced', [$this, 'filterSizes'], 10, 3);
        add_filter('big_image_size_threshold', [$this, 'filterBigImageThreshold'], 10, 4);
    }

    public function filterSizes(array $sizes, array $metadata, int $attachmentId): array
    {
        if (empty($GLOBALS['ozc_sideloading_now'])) {
            return $sizes;
        }

        if (!$this->settings->get('media_disable_intermediate_sizes', true)) {
            return $sizes;
        }

        $keptSizes = $this->settings->get('media_kept_sizes', []);
        return array_intersect_key($sizes, array_flip($keptSizes));
    }

    public function filterBigImageThreshold($threshold, $imageSize, $file, $attachmentId)
    {
        if (empty($GLOBALS['ozc_sideloading_now'])) {
            return $threshold;
        }

        if (!$this->settings->get('media_disable_big_image_threshold', true)) {
            return $threshold;
        }

        return false;
    }
}
