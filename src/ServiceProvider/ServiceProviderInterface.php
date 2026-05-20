<?php

declare(strict_types=1);

namespace OziCrawler\ServiceProvider;

use OziCrawler\Container;

interface ServiceProviderInterface
{
    public function __construct(Container $container);
    public function register(): void;
}
