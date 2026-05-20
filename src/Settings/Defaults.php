<?php

declare(strict_types=1);

namespace OziCrawler\Settings;

class Defaults
{
    public static function all(): array
    {
        return [
            // Lifecycle
            'uninstall_purge'                  => false,
            'debug_log'                        => false,

            // Logs
            'log_retention_days'               => 7,

            // Publishing
            'publish_drip_enabled'             => true,
            'publish_per_minute'               => 2,
            'publish_per_hour'                 => 60,
            'publish_post_status'              => 'publish',
            'publish_default_author_id'        => 1,
            'publish_default_category_id'      => 0,

            // Media — WebP
            'webp_enabled'                     => true,
            'webp_quality'                     => 80,
            'webp_max_dimension'               => 2048,
            'webp_keep_original'               => false,
            'webp_respect_animated_gif'        => true,

            // Media — sub-sizes
            'media_disable_intermediate_sizes' => true,
            'media_disable_big_image_threshold'=> true,

            // Dedupe thresholds
            'dedupe_l2_simhash_distance'       => 3,
            'dedupe_l3_simhash_distance'       => 5,

            // Rate caps (system-wide)
            'rate_system_rewrite_per_minute'   => 30,
            'rate_system_rewrite_per_hour'     => 1500,
            'rate_system_crawl_per_minute'     => 60,

            // Rewrite
            'rewrite_max_attempts'             => 3,
            'rewrite_retry_backoff_seconds'    => 5,
            'rewrite_default_language'         => 'vi',

            // Security
            'encryption_key_defined'           => defined('OZC_ENCRYPTION_KEY'),

            // Onboarding
            'legal_accepted_at'                => null,
        ];
    }
}
