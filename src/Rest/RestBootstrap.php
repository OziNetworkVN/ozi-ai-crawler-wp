<?php

declare(strict_types=1);

namespace OziCrawler\Rest;

/**
 * Bootstraps the REST API Module
 */
class RestBootstrap
{
    public function __construct(private RouteRegistrar $registrar) {}

    /**
     * Register REST hooks
     */
    public function register(): void
    {
        add_action('rest_api_init', [$this->registrar, 'registerRoutes']);
    }
}
