<?php

declare(strict_types=1);

namespace OziCrawler\Admin\Controller;

use OziCrawler\Security\Capabilities;

final class LabController
{
    public function render(): void
    {
        if (!Capabilities::userCan()) wp_die('Forbidden');
        $nonce = wp_create_nonce('wp_rest');
        require dirname(__DIR__) . '/View/lab.php';
    }
}
