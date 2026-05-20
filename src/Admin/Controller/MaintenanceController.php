<?php

declare(strict_types=1);

namespace OziCrawler\Admin\Controller;

use OziCrawler\Observability\HealthService;
use OziCrawler\Security\Capabilities;

final class MaintenanceController
{
    public function __construct(private HealthService $health) {}

    public function render(): void
    {
        if (!Capabilities::userCan()) wp_die('Forbidden');
        $snapshot = $this->health->snapshot();
        $nonce = wp_create_nonce('wp_rest');
        require dirname(__DIR__) . '/View/maintenance.php';
    }
}
