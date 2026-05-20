<?php

declare(strict_types=1);

namespace OziCrawler\Admin\Controller;

use OziCrawler\Db\Database;
use OziCrawler\Observability\AuditService;
use OziCrawler\Security\Capabilities;
use OziCrawler\Security\Nonce;
use OziCrawler\Settings\Settings;

final class MediaController
{
    public function __construct(
        private Settings $settings,
        private Database $db,
        private AuditService $audit
    ) {}

    public function render(): void
    {
        if (!Capabilities::userCan()) wp_die('Forbidden');

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            if (!Nonce::verifyAdmin()) wp_die('Invalid nonce');
            $this->save();
            echo '<div class="notice notice-success is-dismissible"><p>Saved.</p></div>';
        }

        $current = [
            'webp_enabled'                  => (bool) $this->settings->get('webp_enabled', true),
            'webp_quality'                  => (int) $this->settings->get('webp_quality', 82),
            'webp_max_dimension'            => (int) $this->settings->get('webp_max_dimension', 1920),
            'webp_keep_original'            => (bool) $this->settings->get('webp_keep_original', false),
            'media_disable_intermediate_sizes' => (bool) $this->settings->get('media_disable_intermediate_sizes', true),
            'media_disable_big_image_threshold' => (bool) $this->settings->get('media_disable_big_image_threshold', true),
            'webp_respect_animated_gif'     => (bool) $this->settings->get('webp_respect_animated_gif', true),
        ];

        $stats = $this->stats();
        require dirname(__DIR__) . '/View/media.php';
    }

    private function save(): void
    {
        $this->settings->set('webp_enabled', !empty($_POST['webp_enabled']));
        $this->settings->set('webp_quality', max(40, min(100, absint($_POST['webp_quality'] ?? 82))));
        $this->settings->set('webp_max_dimension', absint($_POST['webp_max_dimension'] ?? 1920));
        $this->settings->set('webp_keep_original', !empty($_POST['webp_keep_original']));
        $this->settings->set('media_disable_intermediate_sizes', !empty($_POST['media_disable_intermediate_sizes']));
        $this->settings->set('media_disable_big_image_threshold', !empty($_POST['media_disable_big_image_threshold']));
        $this->settings->set('webp_respect_animated_gif', !empty($_POST['webp_respect_animated_gif']));
        $this->audit->record('settings.media_updated');
    }

    private function stats(): array
    {
        $wpdb = $this->db->getWpdb();
        $row = $wpdb->get_row(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(bytes_original), 0) AS bytes_original,
                    COALESCE(SUM(bytes_webp),     0) AS bytes_webp
               FROM `{$this->db->table('ozc_media_jobs')}`
              WHERE status = 'done'"
        );
        if (!$row) return ['total' => 0, 'bytes_original' => 0, 'bytes_webp' => 0, 'savings_pct' => 0];

        $orig = (int) $row->bytes_original;
        $webp = (int) $row->bytes_webp;
        $savings = $orig > 0 ? round(100 - ($webp * 100.0 / $orig), 1) : 0;
        return [
            'total'          => (int) $row->total,
            'bytes_original' => $orig,
            'bytes_webp'     => $webp,
            'savings_pct'    => $savings,
        ];
    }
}
