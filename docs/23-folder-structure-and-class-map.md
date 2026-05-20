# 23 — Folder Structure & Class Map

## 23.1 Folder tree

```
ozicrawler/
├── ozicrawler.php                       # Plugin bootstrap (header, autoload, init)
├── uninstall.php                        # Optional purge
├── readme.txt                           # WP.org format (phase 2)
├── composer.json
├── composer.lock
├── vendor/                              # Composer deps (bundled in release zip)
│   └── ...
├── languages/
│   └── ozicrawler.pot
├── assets/
│   ├── admin/
│   │   ├── css/
│   │   │   └── admin.css
│   │   ├── js/
│   │   │   ├── admin.js                 # Alpine entry
│   │   │   ├── lab.js
│   │   │   ├── dashboard.js
│   │   │   └── codemirror-init.js
│   │   └── img/
│   └── lib/
│       └── chart.min.js                 # Chart.js
├── src/
│   ├── Plugin.php                       # Container, bootstrap
│   ├── Container.php                    # DI container (lightweight)
│   ├── ServiceProvider/                 # Service bindings
│   │   ├── CoreServiceProvider.php
│   │   ├── AdminServiceProvider.php
│   │   ├── RestServiceProvider.php
│   │   └── QueueServiceProvider.php
│   ├── Settings/
│   │   ├── Settings.php                 # Centralized settings getter/setter
│   │   └── Defaults.php
│   ├── Source/
│   │   ├── SourceService.php
│   │   ├── SourceRepository.php
│   │   ├── Source.php                   # Domain model
│   │   ├── SourceConfig.php
│   │   ├── Adapter/
│   │   │   ├── SourceAdapter.php        # Interface
│   │   │   ├── AdapterRegistry.php
│   │   │   ├── GenericListAdapter.php
│   │   │   ├── GenericSingleAdapter.php
│   │   │   └── AdapterContext.php
│   │   └── Run/
│   │       ├── CrawlRunService.php
│   │       ├── RunRepository.php
│   │       └── Run.php
│   ├── Extraction/
│   │   ├── ExtractionService.php
│   │   ├── HtmlFetcher.php              # Wraps HttpClient
│   │   ├── DomParser.php
│   │   ├── SelectorEngine.php           # CSS → XPath, attr extraction, fallback
│   │   ├── TransformPipeline.php
│   │   ├── Transform/
│   │   │   ├── TrimTransform.php
│   │   │   ├── StripTagsTransform.php
│   │   │   ├── StripSelectorTransform.php
│   │   │   ├── HtmlPurifyTransform.php
│   │   │   ├── AbsoluteUrlTransform.php
│   │   │   ├── RegexReplaceTransform.php
│   │   │   ├── MaxLengthTransform.php
│   │   │   ├── ParseDateTransform.php
│   │   │   ├── SlugifyTransform.php
│   │   │   └── ...
│   │   ├── RawItem.php
│   │   └── SelectorMap.php
│   ├── Mapping/
│   │   ├── MappingService.php
│   │   ├── NormalizedItem.php
│   │   ├── ImageRef.php
│   │   ├── Validator.php
│   │   └── ContentNormalizer.php
│   ├── Dedupe/
│   │   ├── DedupeService.php
│   │   ├── DedupeRepository.php
│   │   ├── UrlCanonicalizer.php
│   │   ├── ContentHasher.php
│   │   ├── Simhash.php
│   │   └── ImageHasher.php
│   ├── Draft/
│   │   ├── DraftService.php
│   │   ├── DraftRepository.php
│   │   ├── Draft.php
│   │   └── DraftState.php               # Enum
│   ├── Rewrite/
│   │   ├── RewriteService.php
│   │   ├── RewriteJobHandler.php
│   │   ├── RewriteJobRepository.php
│   │   ├── PromptRenderer.php
│   │   ├── JsonSchemaValidator.php
│   │   ├── PromptProfile.php
│   │   ├── PromptProfileRepository.php
│   │   ├── ModelProfile.php
│   │   ├── ModelProfileRepository.php
│   │   ├── RouteRule.php
│   │   ├── RouteRuleRepository.php
│   │   ├── RouteResolver.php
│   │   └── Provider/
│   │       ├── AiProvider.php           # Interface
│   │       ├── ProviderRegistry.php
│   │       ├── OpenAiCompatProvider.php
│   │       ├── GeminiProvider.php
│   │       └── AnthropicProvider.php
│   ├── Routing/
│   │   ├── KeyPoolService.php
│   │   ├── KeyRepository.php
│   │   ├── ProviderKey.php
│   │   ├── ProxyPoolService.php
│   │   ├── ProxyRepository.php
│   │   ├── Proxy.php
│   │   ├── RateLimiterService.php
│   │   ├── RateCounterRepository.php
│   │   ├── HttpClient.php               # Interface
│   │   ├── WpHttpClient.php
│   │   ├── HttpRequest.php
│   │   ├── HttpResponse.php
│   │   └── Ssrf.php
│   ├── Publish/
│   │   ├── PublisherService.php
│   │   ├── PublishJobHandler.php
│   │   ├── PublishJobRepository.php
│   │   ├── PostBuilder.php
│   │   ├── SeoMetaWriter.php            # Mặc định + alias Yoast/RankMath
│   │   ├── ScheduleStrategy.php         # Slots / Rate
│   │   └── HeadMetaInjector.php
│   ├── Media/
│   │   ├── MediaService.php
│   │   ├── MediaJobHandler.php
│   │   ├── MediaJobRepository.php
│   │   ├── ImageDownloader.php
│   │   ├── WebpConverter.php
│   │   ├── Sideloader.php
│   │   └── ImageSizeGuard.php           # Disable intermediate sizes
│   ├── Queue/
│   │   ├── QueueBootstrapper.php        # Đăng ký Action Scheduler hooks
│   │   ├── Heartbeat.php
│   │   ├── CrawlJobHandler.php
│   │   ├── ExtractJobHandler.php
│   │   ├── CleanupJobHandler.php
│   │   └── HealthRecomputeJobHandler.php
│   ├── Observability/
│   │   ├── Logger.php                   # Interface
│   │   ├── DbLogger.php
│   │   ├── LogBuffer.php
│   │   ├── LogRepository.php
│   │   ├── AuditService.php
│   │   ├── AuditRepository.php
│   │   └── HealthService.php
│   ├── Security/
│   │   ├── Capabilities.php
│   │   ├── Nonce.php
│   │   ├── Encryption.php               # AES-256-GCM
│   │   ├── Ssrf.php
│   │   └── Sanitizer.php
│   ├── Admin/
│   │   ├── AdminBootstrap.php
│   │   ├── Menu.php
│   │   ├── Assets.php
│   │   ├── Notices.php
│   │   ├── Controller/
│   │   │   ├── DashboardController.php
│   │   │   ├── SourcesController.php
│   │   │   ├── LabController.php
│   │   │   ├── PromptsController.php
│   │   │   ├── ModelsController.php
│   │   │   ├── RoutesController.php
│   │   │   ├── KeysController.php
│   │   │   ├── ProxiesController.php
│   │   │   ├── QueueController.php
│   │   │   ├── DraftsController.php
│   │   │   ├── LogsController.php
│   │   │   ├── PublishingController.php
│   │   │   ├── MediaController.php
│   │   │   ├── SettingsController.php
│   │   │   └── MaintenanceController.php
│   │   └── View/
│   │       └── *.php                    # PHP templates
│   ├── Rest/
│   │   ├── RestBootstrap.php
│   │   ├── RouteRegistrar.php
│   │   └── Controller/
│   │       ├── SourceRest.php
│   │       ├── LabRest.php
│   │       ├── DraftRest.php
│   │       ├── PromptRest.php
│   │       ├── ModelRest.php
│   │       ├── RouteRest.php
│   │       ├── KeyRest.php
│   │       ├── ProxyRest.php
│   │       ├── QueueRest.php
│   │       ├── LogRest.php
│   │       ├── StatsRest.php
│   │       ├── HealthRest.php
│   │       ├── SettingsRest.php
│   │       └── MaintenanceRest.php
│   ├── Db/
│   │   ├── Database.php                 # wpdb wrapper
│   │   ├── Migration/
│   │   │   ├── Migration.php            # Interface
│   │   │   ├── MigrationRunner.php
│   │   │   ├── V0001_InitSchema.php
│   │   │   └── V0002_*.php
│   │   └── QueryBuilder.php             # tối giản
│   └── Support/
│       ├── Arr.php
│       ├── Str.php
│       ├── Time.php
│       └── Json.php
└── tests/
    ├── Unit/
    ├── Integration/
    └── bootstrap.php
```

## 23.2 Class wiring (DI)

Container đơn giản (không cần Symfony DI full):

```php
$container->singleton(HttpClient::class, fn($c) => new WpHttpClient($c->get(Logger::class)));
$container->singleton(KeyPoolService::class, fn($c) => new KeyPoolService($c->get(KeyRepository::class), $c->get(RateCounterRepository::class), $c->get(Encryption::class)));
$container->singleton(AiProvider::class, fn($c) => new ProviderRegistry($c));
$container->bind(OpenAiCompatProvider::class, fn($c) => new OpenAiCompatProvider($c->get(HttpClient::class), $c->get(Logger::class)));
// ...
```

## 23.3 Bootstrap order

```
Plugin::boot():
  1. Load composer autoload.
  2. Load text domain.
  3. Run migration check.
  4. Build container.
  5. Register service providers.
  6. Register WP hooks:
     - admin_menu (Menu::register)
     - rest_api_init (RestBootstrap::register)
     - init (load assets nếu admin)
     - activation/deactivation hooks
  7. Bind Action Scheduler hooks (QueueBootstrap::register).
```

## 23.4 Naming convention

- Class: PascalCase, suffix theo role (`Service`, `Repository`, `Handler`, `Controller`).
- Method: camelCase.
- DB column: snake_case.
- WP option key: `ozc_*`.
- Hook name: `ozc/{context}/{action}` (slash format trong AS), `ozc_{context}_{action}` (underscore cho filter/action thường).

## 23.5 Domain models — readonly DTO

PHP 8.1:
```php
final class Source {
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $slug,
        public readonly string $adapterId,
        public readonly SourceConfig $config,
        public readonly string $status,
        public readonly int $crawlIntervalSeconds,
        public readonly ?array $rateCaps,
        public readonly ?\DateTimeImmutable $lastRunAt,
        public readonly ?\DateTimeImmutable $nextRunAt,
        public readonly int $healthScore,
    ) {}
}
```

## 23.6 Repository pattern

```php
interface SourceRepository {
    public function find(int $id): ?Source;
    public function findBySlug(string $slug): ?Source;
    public function search(SourceFilter $filter, int $page, int $perPage): array;
    public function save(Source $source): Source;
    public function delete(int $id): void;
    public function dueForRun(\DateTimeImmutable $now, int $limit = 50): array;
}
```

## 23.7 Test layout

- Unit: cover Service, Transform, Hasher, Sanitizer.
- Integration: dùng `wp-phpunit` để test DB + REST.
- Fixture: SQL dump nhẹ.
- CI: GitHub Actions (phase 2).

## 23.8 Autoload & Dependency Scoping (CRITICAL)

### 23.8.1 Composer PSR-4
```json
{
  "autoload": {
    "psr-4": { "OziCrawler\\": "src/" }
  }
}
```

### 23.8.2 Bắt buộc scope namespace cho vendor

Build production zip **bắt buộc** prefix namespace của các thư viện sau bằng **PHP-Scoper** (https://github.com/humbug/php-scoper) hoặc **Strauss** (https://github.com/BrianHenryIE/strauss):

| Library | Lý do scope |
|---|---|
| `opis/json-schema` | Plugin khác (vd Yoast premium) có thể bundle version khác → fatal class redeclare |
| `symfony/dom-crawler` | Symfony deps bị bundle khắp nơi, conflict version cao |
| `symfony/css-selector` | Theo dom-crawler |
| Bất kỳ vendor PHP library nào | Mặc định scope, trừ ngoại lệ ở §23.8.3 |

Sau scope: `Opis\JsonSchema\Validator` → `OziCrawler\Vendor\Opis\JsonSchema\Validator`. Autoload regenerate bằng `composer dump-autoload`.

### 23.8.3 KHÔNG scope Action Scheduler

`woocommerce/action-scheduler` **KHÔNG** được scope. Lý do: AS có cơ chế **highest-version-wins** — khi nhiều plugin bundle AS, hook `plugins_loaded` priority 1 sẽ chọn bản version cao nhất từ tất cả plugin đăng ký. Scope sẽ phá cơ chế này.

### 23.8.4 Action Scheduler load pattern (CHỐT)

Trong file bootstrap `ozicrawler.php`, load AS **trước** khi tự register hooks:

```php
// ozicrawler.php (load sớm, không đợi plugins_loaded)
require_once __DIR__ . '/vendor/woocommerce/action-scheduler/action-scheduler.php';
require_once __DIR__ . '/vendor/autoload.php';

add_action('plugins_loaded', function() {
    \OziCrawler\Plugin::boot();
}, 20); // priority 20 = sau khi AS đã quyết định bản nào active
```

**KHÔNG** dùng `add_action('plugins_loaded', fn() => require AS...)` — sẽ trễ hơn cơ chế lựa chọn của AS.

### 23.8.5 Build pipeline release

```
composer install --no-dev --optimize-autoloader
./vendor/bin/php-scoper add-prefix --output-dir=build/scoped --force
cd build/scoped && composer dump-autoload --classmap-authoritative
zip -r ozicrawler-1.0.0.zip ozicrawler/
```

Phải có script `bin/build-release.sh` (hoặc Makefile target) để chạy 1 lệnh ra zip release.

## 23.9 Coding standards

- PSR-12.
- Strict types: `declare(strict_types=1);` mọi file PHP src.
- PHPStan level 6 tối thiểu.
- WPCS chỉ áp dụng cho file template view (vì WP style đặc thù).
