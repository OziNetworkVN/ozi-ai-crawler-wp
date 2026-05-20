<?php

declare(strict_types=1);

namespace OziCrawler\Settings;

class Defaults
{
    public static function all(): array
    {
        return [
            'uninstall_purge' => false,
            'log_retention_days' => 7,
            'media_webp_quality' => 80,
            'media_disable_subsizes' => true,
            'publish_drip_enabled' => true,
            'encryption_key_defined' => defined('OZC_ENCRYPTION_KEY'),
        ];
    }
}
