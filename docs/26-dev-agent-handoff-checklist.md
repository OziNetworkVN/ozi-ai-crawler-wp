# 26 — Dev Agent Handoff Checklist

> Đưa cho agent dev AI (Claude Code / Cursor / GPT Engineer) cả thư mục spec này + file `99-prompt-for-dev-agent.md`. Đây là checklist họ phải tick từng phase.

## 26.1 Pre-flight

- [ ] Đọc `00-README.md`.
- [ ] Đọc `01-overview-and-goals.md`.
- [ ] Đọc `02-architecture.md`.
- [ ] Đọc `03-module-breakdown.md`.
- [ ] Đọc `23-folder-structure-and-class-map.md`.
- [ ] Setup repo: `git init`, `composer init`.
- [ ] Composer deps: `woocommerce/action-scheduler`, `opis/json-schema`, `symfony/dom-crawler` (optional), dev: `phpunit`, `phpstan`, `wp-phpunit/wp-phpunit`.
- [ ] Setup PHPStan config level 6, baseline empty.
- [ ] Setup PHPCS chỉ cho template files.

## 26.2 Phase order (mỗi bước = 1 commit cụm)

### Step 1 — Skeleton
- [ ] `ozicrawler.php` plugin header.
- [ ] `Plugin.php`, `Container.php`.
- [ ] PSR-4 autoload.
- [ ] Hook `activation/deactivation/uninstall`.
- [ ] Settings page rỗng.
- [ ] Capability `manage_ozicrawler`.

### Step 2 — DB & Migration
- [ ] `Db/Database.php` (wpdb wrapper).
- [ ] `Migration/V0001_InitSchema.php` (toàn bộ DDL ở `04-database-schema.md`).
- [ ] Run migration trong activation.
- [ ] Verify tables exist.

### Step 3 — Encryption + Security
- [ ] `Security/Encryption.php` (AES-256-GCM).
- [ ] `Security/Ssrf.php`.
- [ ] `Security/Sanitizer.php`.
- [ ] `Security/Nonce.php` helper.

### Step 4 — Source module
- [ ] Domain `Source`, `SourceConfig`.
- [ ] `SourceRepository`, `SourceService`.
- [ ] Admin Source list + edit + delete.
- [ ] REST `/sources` CRUD.
- [ ] Adapter interface + Generic adapters.
- [ ] `AdapterRegistry` + filter `ozc_register_adapter`.

### Step 5 — Extraction + Lab
- [ ] `HtmlFetcher` (qua HttpClient stub đầu tiên, direct curl OK).
- [ ] `DomParser` (Symfony DomCrawler hoặc DOMDocument).
- [ ] `SelectorEngine` với CSS, attr suffix, `||` fallback.
- [ ] `TransformPipeline` + transform classes.
- [ ] `ExtractionService::testSelector`.
- [ ] Admin Lab UI + REST `/lab/test`.

### Step 6 — HTTP Client + Routing scaffolding
- [ ] `WpHttpClient` wrap `wp_remote_request`.
- [ ] Inject proxy/UA/cookies per request.
- [ ] SSRF check.
- [ ] `KeyRepository`, `ProxyRepository`.
- [ ] Admin Key/Proxy CRUD + test endpoint.

### Step 7 — Mapping + Normalize + Dedupe L1/L2
- [ ] `MappingService` + validation.
- [ ] `ContentNormalizer`.
- [ ] `UrlCanonicalizer`.
- [ ] `ContentHasher` + `Simhash`.
- [ ] `DedupeService` layer 1+2.
- [ ] Save normalized item + dedupe_hashes.

### Step 8 — Draft + State machine
- [ ] `DraftService` + state transitions.
- [ ] `DraftRepository`.
- [ ] Admin Drafts list + detail.

### Step 9 — Queue (Action Scheduler) bootstrap
- [ ] Bundle Action Scheduler.
- [ ] `QueueBootstrapper` đăng ký group `ozicrawler`.
- [ ] Heartbeat job (mỗi 1 phút).
- [ ] `CrawlJobHandler`, `ExtractJobHandler`.
- [ ] End-to-end: cron heartbeat → crawl → extract → normalize → draft.

### Step 10 — AI providers + Prompt/Model profiles
- [ ] `PromptProfile` CRUD + admin + REST.
- [ ] `ModelProfile` CRUD + admin + REST + test endpoint.
- [ ] `RouteRule` CRUD + admin + REST + reorder.
- [ ] `RouteResolver`.
- [ ] `AiProvider` interface + `OpenAiCompatProvider`.
- [ ] `JsonSchemaValidator` (opis/json-schema).
- [ ] Built-in prompt profiles (6 profile ship sẵn).

### Step 11 — Key pool + Proxy pool + Rate limiter
- [ ] `KeyPoolService::acquire` algorithm đầy đủ.
- [ ] `ProxyPoolService::acquire`.
- [ ] `RateLimiterService` với 3 cửa sổ × 5 scope.
- [ ] `RateCounterRepository` atomic increment.
- [ ] Admin counters realtime display.

### Step 12 — Rewrite engine end-to-end
- [ ] `RewriteService::execute`.
- [ ] `RewriteJobHandler`.
- [ ] Failure taxonomy đầy đủ → state transitions chính xác.
- [ ] Retry/backoff.
- [ ] Fallback model.
- [ ] Dedupe L3 post-rewrite.

### Step 13 — Media pipeline
- [ ] `ImageDownloader`.
- [ ] `WebpConverter` (Imagick + GD fallback).
- [ ] `Sideloader`.
- [ ] `ImageSizeGuard` filter intermediate + big_image_threshold.
- [ ] Dedupe L4 image hash.
- [ ] Admin Media settings.

### Step 14 — Publish pipeline
- [ ] `PostBuilder` từ rewritten_json.
- [ ] `SeoMetaWriter` (default + Yoast/RankMath alias toggle).
- [ ] `HeadMetaInjector`.
- [ ] `ScheduleStrategy` (rate mode MVP).
- [ ] `PublisherService` + `PublishJobHandler`.
- [ ] Publish caps + pause toggle.

### Step 15 — Logging + Audit + Cleanup
- [ ] `DbLogger` + buffer.
- [ ] `AuditService` ghi diff settings/profile.
- [ ] `CleanupJobHandler` daily/hourly.
- [ ] Admin Logs + Audit pages.

### Step 16 — Dashboard + Stats + Health
- [ ] Dashboard widgets.
- [ ] Stats REST endpoints.
- [ ] Health endpoint.

### Step 17 — Maintenance tools
- [ ] Run cleanup now.
- [ ] Reset stuck.
- [ ] Recompute counters/health.
- [ ] Vacuum orphan files.
- [ ] Import/Export config.

### Step 18 — i18n + Polish
- [ ] Wrap strings `__()`.
- [ ] Generate `.pot`.
- [ ] Polish CSS.
- [ ] Notices + onboarding tooltip.

### Step 19 — Tests
- [ ] Unit tests Service + Transform + Hasher.
- [ ] Integration tests REST.
- [ ] Manual QA checklist documented.

### Step 20 — Release
- [ ] Bump version `1.0.0`.
- [ ] Composer install --no-dev.
- [ ] Build zip.
- [ ] Verify acceptance criteria pass.

## 26.3 Definition of Done cho mỗi step

- Code commit + PR description.
- PHPStan pass.
- Unit test cho phần logic mới.
- Manual smoke test admin UI nếu có.
- Cập nhật CHANGELOG.

## 26.4 Common pitfalls (agent dev cần né)

1. **Tạo wp_post sớm**: không. Phải đi qua Draft.
2. **Dùng wp_options cho job state**: không. Custom table.
3. **Log plaintext API key**: không. Chỉ fingerprint.
4. **Sub-sizes filter dùng `get_post_meta('_ozc_managed')`**: SAI ordering — meta chưa tồn tại lúc filter chạy. Dùng `$GLOBALS['ozc_sideloading_now']` context flag (xem `14-media-pipeline.md` §14.4.2).
5. **WP-Cron cho heavy job**: không. Action Scheduler.
6. **Schedule trùng (không check wp_next_scheduled)**: dẫn tới nghìn entry duplicate.
7. **SSRF chỉ check hostname mà không pin IP**: dính DNS rebinding. Phải resolve + pin IP + Host header (xem `18-security-capability-nonce.md` §18.8).
8. **Không validate JSON schema strict**: pipe sẽ chứa rác.
9. **Retry mù với 401/403**: ban key sạch.
10. **Cleanup DELETE không LIMIT**: lock bảng dài.
11. **Bundle vendor không scope namespace**: `opis/json-schema`, `symfony/*` phải chạy qua PHP-Scoper/Strauss (xem `23-folder-structure-and-class-map.md` §23.8.2). Action Scheduler thì KHÔNG scope.
12. **Encryption key fallback DB**: KHÔNG. Bắt buộc `OZC_ENCRYPTION_KEY` define trong wp-config; thiếu → disable Keys/Proxies tab (xem §18.6).
13. **Simhash lưu BIGINT UNSIGNED**: edge case PHP int sign + wpdb cast. Dùng `CHAR(16)` hex (xem §04.1).
14. **Quên `blog_id` cột nullable**: Phase 3 multisite sẽ migration đau. Schema V1 đã có sẵn ở tất cả bảng "site-scoped".
15. **Load Action Scheduler trong `plugins_loaded` callback**: trễ hơn cơ chế highest-version. Load AS trực tiếp ở plugin bootstrap (xem §23.8.4).

## 26.5 Yêu cầu output từ dev agent

Sau khi build xong, dev agent giao:
1. Repo Git với code đầy đủ.
2. Zip plugin sẵn cài WP (`ozicrawler-1.0.0.zip`).
3. Composer dependencies bundle hoặc instruction.
4. CHANGELOG + README.
5. File QA manual.
6. Báo cáo deviation (nếu có khác spec).

## 26.6 Channel làm việc

- Dev agent → check spec file tương ứng module.
- Conflict với spec → propose change → user confirm.
- KHÔNG tự ý đổi DB schema không thông báo.
- KHÔNG tự ý đổi JSON contract output (mục 8.2).
