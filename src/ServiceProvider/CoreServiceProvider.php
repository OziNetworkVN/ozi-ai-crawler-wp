<?php

declare(strict_types=1);

namespace OziCrawler\ServiceProvider;

use OziCrawler\Container;
use OziCrawler\Db\Database;
use OziCrawler\Db\Migration\MigrationRunner;
use OziCrawler\Dedupe\ContentHasher;
use OziCrawler\Dedupe\DedupeRepository;
use OziCrawler\Dedupe\DedupeService;
use OziCrawler\Dedupe\Simhash;
use OziCrawler\Dedupe\UrlCanonicalizer;
use OziCrawler\Draft\DraftRepository;
use OziCrawler\Draft\DraftService;
use OziCrawler\Extraction\DomParser;
use OziCrawler\Extraction\ExtractionService;
use OziCrawler\Extraction\HtmlFetcher;
use OziCrawler\Extraction\SelectorEngine;
use OziCrawler\Extraction\TransformPipeline;
use OziCrawler\Mapping\MappingService;
use OziCrawler\Model\ModelService;
use OziCrawler\Prompt\PromptService;
use OziCrawler\Media\ImageDownloader;
use OziCrawler\Media\ImageSizeGuard;
use OziCrawler\Media\MediaJobRepository;
use OziCrawler\Media\MediaService;
use OziCrawler\Media\Sideloader;
use OziCrawler\Media\WebpConverter;
use OziCrawler\Observability\AuditService;
use OziCrawler\Observability\DbLogger;
use OziCrawler\Observability\HealthService;
use OziCrawler\Observability\Logger;
use OziCrawler\Publish\PostBuilder;
use OziCrawler\Publish\PublisherService;
use OziCrawler\Publish\PublishJobRepository;
use OziCrawler\Publish\ScheduleStrategy;
use OziCrawler\Publish\SeoMetaWriter;
use OziCrawler\Rewrite\JsonSchemaValidator;
use OziCrawler\Rewrite\PromptRenderer;
use OziCrawler\Rewrite\Provider\AnthropicProvider;
use OziCrawler\Rewrite\Provider\GeminiProvider;
use OziCrawler\Rewrite\Provider\OpenAiCompatProvider;
use OziCrawler\Rewrite\Provider\ProviderRegistry;
use OziCrawler\Rewrite\RewriteService;
use OziCrawler\Routing\HttpClient;
use OziCrawler\Routing\KeyPoolService;
use OziCrawler\Routing\ProxyPoolService;
use OziCrawler\Routing\RateLimiterService;
use OziCrawler\Routing\WpHttpClient;
use OziCrawler\Security\Encryption;
use OziCrawler\Settings\Settings;
use OziCrawler\Source\Adapter\AdapterRegistry;
use OziCrawler\Source\DbSourceRepository;
use OziCrawler\Source\SourceRepository;
use OziCrawler\Source\SourceService;

final class CoreServiceProvider implements ServiceProviderInterface
{
    public function __construct(protected Container $container) {}

    public function register(): void
    {
        $c = $this->container;

        // Infrastructure
        $c->singleton(Database::class, fn() => new Database());
        $c->singleton(MigrationRunner::class, fn($c) => new MigrationRunner($c->get(Database::class)));
        $c->singleton(Settings::class, fn() => new Settings());
        $c->singleton(Encryption::class, fn() => new Encryption());

        // Observability
        $c->singleton(Logger::class, fn($c) => new DbLogger(
            $c->get(Database::class),
            (bool) $c->get(Settings::class)->get('debug_log', false)
        ));
        $c->singleton(AuditService::class, fn($c) => new AuditService($c->get(Database::class)));
        $c->singleton(HealthService::class, fn($c) => new HealthService($c->get(Database::class)));

        // Routing
        $c->singleton(HttpClient::class, fn() => new WpHttpClient());
        $c->singleton(RateLimiterService::class, fn($c) => new RateLimiterService($c->get(Database::class)));
        $c->singleton(KeyPoolService::class, fn($c) => new KeyPoolService(
            $c->get(Database::class),
            $c->get(RateLimiterService::class),
            $c->get(Encryption::class)
        ));
        $c->singleton(ProxyPoolService::class, fn($c) => new ProxyPoolService($c->get(Database::class)));

        // Prompt & Model profile services (admin CRUD-backed)
        $c->singleton(PromptService::class, fn($c) => new PromptService($c->get(Database::class)));
        $c->singleton(ModelService::class, fn($c) => new ModelService(
            $c->get(Database::class),
            $c->get(Encryption::class),
            $c->get(ProviderRegistry::class)
        ));

        // Source & Adapter
        $c->singleton(SourceRepository::class, fn($c) => new DbSourceRepository($c->get(Database::class)));
        $c->singleton(AdapterRegistry::class, fn($c) => new AdapterRegistry($c));
        $c->singleton(SourceService::class, fn($c) => new SourceService(
            $c->get(SourceRepository::class)
        ));

        // Extraction
        $c->singleton(HtmlFetcher::class, fn($c) => new HtmlFetcher($c->get(HttpClient::class)));
        $c->singleton(DomParser::class, fn() => new DomParser());
        $c->singleton(SelectorEngine::class, fn($c) => new SelectorEngine($c->get(DomParser::class)));
        $c->singleton(TransformPipeline::class, function ($c) {
            $pipeline = new TransformPipeline();
            $pipeline->register('trim',           new \OziCrawler\Extraction\Transform\TrimTransform());
            $pipeline->register('strip_tags',     new \OziCrawler\Extraction\Transform\StripTagsTransform());
            $pipeline->register('strip_selector', new \OziCrawler\Extraction\Transform\StripSelectorTransform());
            $pipeline->register('html_purify',    new \OziCrawler\Extraction\Transform\HtmlPurifyTransform());
            $pipeline->register('absolute_url',   new \OziCrawler\Extraction\Transform\AbsoluteUrlTransform());
            $pipeline->register('regex_replace',  new \OziCrawler\Extraction\Transform\RegexReplaceTransform());
            $pipeline->register('max_length',     new \OziCrawler\Extraction\Transform\MaxLengthTransform());
            $pipeline->register('parse_date',     new \OziCrawler\Extraction\Transform\ParseDateTransform());
            $pipeline->register('slugify',        new \OziCrawler\Extraction\Transform\SlugifyTransform());
            return $pipeline;
        });
        $c->singleton(ExtractionService::class, fn($c) => new ExtractionService(
            $c->get(HtmlFetcher::class),
            $c->get(DomParser::class),
            $c->get(SelectorEngine::class)
        ));

        // Mapping
        $c->singleton(MappingService::class, fn($c) => new MappingService($c->get(TransformPipeline::class)));

        // Dedupe
        $c->singleton(DedupeRepository::class, fn($c) => new DedupeRepository($c->get(Database::class)));
        $c->singleton(DedupeService::class, fn($c) => new DedupeService(
            $c->get(DedupeRepository::class),
            new UrlCanonicalizer(),
            new ContentHasher(),
            new Simhash(),
            $c->get(Settings::class)
        ));

        // Draft
        $c->singleton(DraftRepository::class, fn($c) => new DraftRepository($c->get(Database::class)));
        $c->singleton(DraftService::class, fn($c) => new DraftService(
            $c->get(DraftRepository::class),
            $c->get(Database::class)
        ));

        // Rewrite
        $c->singleton(ProviderRegistry::class, function ($c) {
            $registry = new ProviderRegistry();
            $registry->register(new OpenAiCompatProvider($c->get(HttpClient::class), $c->get(Logger::class)));
            $registry->register(new GeminiProvider($c->get(HttpClient::class), $c->get(Logger::class)));
            $registry->register(new AnthropicProvider($c->get(HttpClient::class), $c->get(Logger::class)));
            $registry = apply_filters('ozc_register_ai_provider', $registry);
            return $registry;
        });
        $c->singleton(PromptRenderer::class, fn() => new PromptRenderer());
        $c->singleton(JsonSchemaValidator::class, fn() => new JsonSchemaValidator());
        $c->singleton(RewriteService::class, fn($c) => new RewriteService(
            $c->get(ProviderRegistry::class),
            $c->get(PromptRenderer::class),
            $c->get(JsonSchemaValidator::class),
            $c->get(DraftService::class),
            $c->get(KeyPoolService::class),
            $c->get(ProxyPoolService::class),
            $c->get(RateLimiterService::class),
            $c->get(DedupeService::class),
            $c->get(Logger::class),
            $c->get(Database::class)
        ));

        // Media
        $c->singleton(MediaJobRepository::class, fn($c) => new MediaJobRepository($c->get(Database::class)));
        $c->singleton(ImageDownloader::class, fn($c) => new ImageDownloader($c->get(HttpClient::class)));
        $c->singleton(WebpConverter::class, fn($c) => new WebpConverter($c->get(Settings::class)));
        $c->singleton(Sideloader::class, fn() => new Sideloader());
        $c->singleton(ImageSizeGuard::class, fn($c) => new ImageSizeGuard($c->get(Settings::class)));
        $c->singleton(MediaService::class, fn($c) => new MediaService(
            $c->get(MediaJobRepository::class),
            $c->get(ImageDownloader::class),
            $c->get(WebpConverter::class),
            $c->get(Sideloader::class),
            $c->get(DedupeService::class),
            $c->get(Logger::class),
            $c->get(ImageSizeGuard::class)
        ));

        // Publishing
        $c->singleton(PublishJobRepository::class, fn($c) => new PublishJobRepository($c->get(Database::class)));
        $c->singleton(PostBuilder::class, fn() => new PostBuilder());
        $c->singleton(SeoMetaWriter::class, fn($c) => new SeoMetaWriter($c->get(Settings::class)));
        $c->singleton(ScheduleStrategy::class, fn($c) => new ScheduleStrategy($c->get(Settings::class)));
        $c->singleton(PublisherService::class, fn($c) => new PublisherService(
            $c->get(PostBuilder::class),
            $c->get(SeoMetaWriter::class),
            $c->get(DraftService::class),
            $c->get(PublishJobRepository::class),
            $c->get(RateLimiterService::class),
            $c->get(Logger::class),
            $c->get(Database::class)
        ));
    }
}
