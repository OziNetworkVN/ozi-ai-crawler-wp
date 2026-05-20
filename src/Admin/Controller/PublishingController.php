<?php

declare(strict_types=1);

namespace OziCrawler\Admin\Controller;

use OziCrawler\Observability\AuditService;
use OziCrawler\Security\Capabilities;
use OziCrawler\Security\Nonce;
use OziCrawler\Settings\Settings;

final class PublishingController
{
    public function __construct(
        private Settings $settings,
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
            'mode'            => $this->settings->get('publish_mode', 'rate'),
            'max_per_day'     => (int) $this->settings->get('publish_max_per_day', 30),
            'max_per_hour'    => (int) $this->settings->get('publish_max_per_hour', 4),
            'min_gap_minutes' => (int) $this->settings->get('publish_min_gap_minutes', 12),
            'publish_paused'  => (bool) $this->settings->get('publish_paused', false),
            'seo_alias_yoast' => (bool) $this->settings->get('seo_alias_yoast', false),
            'seo_alias_rankmath' => (bool) $this->settings->get('seo_alias_rankmath', false),
            'inject_head_meta'=> (bool) $this->settings->get('inject_head_meta', true),
        ];
        require dirname(__DIR__) . '/View/publishing.php';
    }

    private function save(): void
    {
        $before = [
            'publish_mode'    => $this->settings->get('publish_mode'),
            'publish_max_per_day' => $this->settings->get('publish_max_per_day'),
        ];
        $this->settings->set('publish_mode', sanitize_text_field((string) ($_POST['mode'] ?? 'rate')));
        $this->settings->set('publish_max_per_day', absint($_POST['max_per_day'] ?? 30));
        $this->settings->set('publish_max_per_hour', absint($_POST['max_per_hour'] ?? 4));
        $this->settings->set('publish_min_gap_minutes', absint($_POST['min_gap_minutes'] ?? 12));
        $this->settings->set('publish_paused', !empty($_POST['publish_paused']));
        $this->settings->set('seo_alias_yoast', !empty($_POST['seo_alias_yoast']));
        $this->settings->set('seo_alias_rankmath', !empty($_POST['seo_alias_rankmath']));
        $this->settings->set('inject_head_meta', !empty($_POST['inject_head_meta']));

        $this->audit->record('settings.publishing_updated', null, $before);
    }
}
