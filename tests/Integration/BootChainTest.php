<?php

declare(strict_types=1);

namespace OziCrawler\Tests\Integration;

use OziCrawler\Container;
use OziCrawler\ServiceProvider\CoreServiceProvider;
use OziCrawler\ServiceProvider\QueueServiceProvider;
use OziCrawler\ServiceProvider\RestServiceProvider;
use OziCrawler\ServiceProvider\AdminServiceProvider;
use PHPUnit\Framework\TestCase;

/**
 * Smoke-test the full DI graph. No WP DB required — we stub wpdb.
 * Verifies every service every Queue/REST handler depends on resolves cleanly.
 */
final class BootChainTest extends TestCase
{
    private Container $container;

    protected function setUp(): void
    {
        // All WP function shims live in tests/bootstrap.php.
        $this->container = new Container();
        (new CoreServiceProvider($this->container))->register();
        (new QueueServiceProvider($this->container))->register();
        (new RestServiceProvider($this->container))->register();
        (new AdminServiceProvider($this->container))->register();
    }

    /**
     * @dataProvider criticalServiceProvider
     */
    public function testCriticalServicesResolve(string $class): void
    {
        $instance = $this->container->get($class);
        $this->assertInstanceOf($class, $instance);
    }

    public static function criticalServiceProvider(): array
    {
        return [
            // Routing
            'KeyPool'        => [\OziCrawler\Routing\KeyPoolService::class],
            'ProxyPool'      => [\OziCrawler\Routing\ProxyPoolService::class],
            'RateLimiter'    => [\OziCrawler\Routing\RateLimiterService::class],
            'HttpClient'     => [\OziCrawler\Routing\HttpClient::class],

            // Rewrite
            'RewriteService' => [\OziCrawler\Rewrite\RewriteService::class],
            'ProviderRegistry' => [\OziCrawler\Rewrite\Provider\ProviderRegistry::class],
            'PromptRenderer' => [\OziCrawler\Rewrite\PromptRenderer::class],

            // Media
            'MediaService'   => [\OziCrawler\Media\MediaService::class],
            'ImageSizeGuard' => [\OziCrawler\Media\ImageSizeGuard::class],

            // Queue handlers (these instantiate the entire downstream chain)
            'QueueBootstrap' => [\OziCrawler\Queue\QueueBootstrapper::class],
            'Heartbeat'      => [\OziCrawler\Queue\Heartbeat::class],
            'RewriteJob'     => [\OziCrawler\Queue\RewriteJobHandler::class],
            'MediaJob'       => [\OziCrawler\Queue\MediaJobHandler::class],
            'PublishJob'     => [\OziCrawler\Queue\PublishJobHandler::class],
            'CrawlJob'       => [\OziCrawler\Queue\CrawlJobHandler::class],
            'ExtractJob'     => [\OziCrawler\Queue\ExtractJobHandler::class],
            'CleanupJob'     => [\OziCrawler\Queue\CleanupJobHandler::class],

            // REST controllers
            'SourceRest'      => [\OziCrawler\Rest\Controller\SourceRest::class],
            'KeyRest'         => [\OziCrawler\Rest\Controller\KeyRest::class],
            'ProxyRest'       => [\OziCrawler\Rest\Controller\ProxyRest::class],
            'HealthRest'      => [\OziCrawler\Rest\Controller\HealthRest::class],
            'MaintenanceRest' => [\OziCrawler\Rest\Controller\MaintenanceRest::class],

            // Admin
            'Onboarding' => [\OziCrawler\Admin\Controller\OnboardingController::class],
            'Notices'    => [\OziCrawler\Admin\Notices::class],

            // Observability
            'Logger'  => [\OziCrawler\Observability\Logger::class],
            'Health'  => [\OziCrawler\Observability\HealthService::class],
            'Audit'   => [\OziCrawler\Observability\AuditService::class],
        ];
    }

    public function testProviderRegistryHasAllThreeProviders(): void
    {
        $registry = $this->container->get(\OziCrawler\Rewrite\Provider\ProviderRegistry::class);
        $this->assertTrue($registry->has('openai_compat'));
        $this->assertTrue($registry->has('gemini'));
        $this->assertTrue($registry->has('anthropic'));
    }
}
