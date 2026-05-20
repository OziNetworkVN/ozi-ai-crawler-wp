<?php

declare(strict_types=1);

namespace OziCrawler;

use OziCrawler\Media\ImageSizeGuard;
use OziCrawler\Security\Capabilities;
use OziCrawler\ServiceProvider\AdminServiceProvider;
use OziCrawler\ServiceProvider\CoreServiceProvider;
use OziCrawler\ServiceProvider\QueueServiceProvider;
use OziCrawler\ServiceProvider\RestServiceProvider;

final class Plugin
{
    private static ?Container $container = null;
    private static string $file = '';

    public static function boot(string $file): void
    {
        self::$file = $file;
        self::$container = new Container();

        // Bridge scoped vendor classes (Strauss build) → unscoped names used in src/.
        \OziCrawler\Support\VendorAliases::register();

        $plugin = new self();
        $plugin->registerServiceProviders();
        $plugin->runMigrations();
        $plugin->ensureCapabilities();
        $plugin->seedDefaults();
        $plugin->wireImageSizeGuard();
        $plugin->registerHooks();
        $plugin->bootQueue();
    }

    private function seedDefaults(): void
    {
        try {
            (new \OziCrawler\Db\Seed\PromptProfileSeeder(
                self::$container->get(\OziCrawler\Db\Database::class)
            ))->runIfNeeded();
        } catch (\Throwable $e) {
            // Don't fail boot on seed errors — they're best-effort.
        }
    }

    private function ensureCapabilities(): void
    {
        // Idempotent — safe to call every request. Cheap.
        Capabilities::addOnActivation();
    }

    private function wireImageSizeGuard(): void
    {
        // CRITICAL §14.4.2 — without this call, the filter hooks never attach
        // and WP keeps generating sub-sizes for plugin-managed attachments.
        self::$container->get(ImageSizeGuard::class)->register();
    }

    private function bootQueue(): void
    {
        self::$container->get(\OziCrawler\Queue\QueueBootstrapper::class)->register();
    }

    private function runMigrations(): void
    {
        $runner = self::$container->get(\OziCrawler\Db\Migration\MigrationRunner::class);
        $runner->run([
            new \OziCrawler\Db\Migration\V0001_InitSchema(),
        ]);
    }

    public static function container(): Container
    {
        if (self::$container === null) {
            throw new \RuntimeException('Plugin not booted.');
        }
        return self::$container;
    }

    public static function file(): string
    {
        return self::$file;
    }

    public static function dir(): string
    {
        return plugin_dir_path(self::$file);
    }

    public static function url(): string
    {
        return plugin_dir_url(self::$file);
    }

    private function registerServiceProviders(): void
    {
        $providers = [
            CoreServiceProvider::class,
            AdminServiceProvider::class,
            RestServiceProvider::class,
            QueueServiceProvider::class,
        ];

        foreach ($providers as $providerClass) {
            /** @var \OziCrawler\ServiceProvider\ServiceProviderInterface $provider */
            $provider = new $providerClass(self::$container);
            $provider->register();
        }
    }

    private function registerHooks(): void
    {
        add_action('init', [$this, 'init']);
    }

    public function init(): void
    {
        load_plugin_textdomain('ozicrawler', false, dirname(plugin_basename(self::$file)) . '/languages');
    }
}
