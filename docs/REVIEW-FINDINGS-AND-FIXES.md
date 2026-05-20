# OziCrawler — Review Findings & Fixes (Session 2026-05-19)

> Code review do 5 agent song song thực hiện, đối chiếu với toàn bộ spec pack `docs/` (đã được hardened ở session trước).
> Sau review, đã thực hiện fix Phase 1 (Showstoppers + Security holes) + một phần Phase 2 (AI rewrite).

## 1. Trạng thái plugin sau session này

✅ **Plugin boot OK.** Đã verify bằng smoke test: 22/22 service DI resolve, autoload chain 39/39 class clean, không lỗi parse/lint trên PHP 8.4.

⚠️ **Chưa production-ready end-to-end.** Pipeline crawl→rewrite→publish chưa đầy đủ; còn nhiều mảng REST/Admin/test/wizard.

## 2. Đã FIX trong session này

### 2.1 Showstoppers (10/10)

| # | File | Mô tả fix |
|---|---|---|
| S1 | `ozicrawler.php`, `src/Security/Capabilities.php`, `src/Plugin.php` | Cap `manage_ozicrawler` được add lúc activation + ensure mỗi request boot |
| S2 | `src/Security/Nonce.php`, `src/Rest/Guard.php` | Helpers nonce verify (admin/AJAX/REST); kill-switch chung cho REST |
| S3 | `src/Media/MediaService.php`, `src/ServiceProvider/CoreServiceProvider.php` | Constructor signature 7 args đồng bộ với binding |
| S4 | `src/Queue/MediaJobHandler.php` | Gọi đúng `processJob()` thay vì `process()`; inject Logger |
| S5 | `src/Rewrite/RewriteService.php`, `src/Queue/RewriteJobHandler.php` | Method `dispatch(int $draftId, int $attempt)` thay cho `rewrite()` mismatched |
| S6 | `src/Plugin.php` | Gọi `ImageSizeGuard::register()` ở boot để filter `intermediate_image_sizes_advanced` thật sự attach |
| S7 | `src/Db/Migration/V0001_InitSchema.php` | Thêm bảng `ozc_adapters` (đủ 19/19 bảng) |
| S8 | `uninstall.php` | Tạo mới — đọc `ozc_uninstall_purge`, drop tables, xoá uploads, remove cap |
| S9 | `src/Security/{Encryption,EncryptionKeyMissing,Capabilities,Nonce,Sanitizer,Ssrf,PinnedHost,SsrfBlocked}.php` | Tạo mới folder Security đầy đủ; xoá `src/Routing/Encryption.php` cũ |
| S10 | `src/Observability/{Logger,DbLogger,NullLogger,AuditService,HealthService}.php` | Tạo mới folder Observability với buffered DbLogger (secret-strip), audit, health snapshot |

### 2.2 Security holes (4/4)

| # | Fix |
|---|---|
| Sec1 | `WpHttpClient` bỏ `sslverify=false`; mọi outbound dùng TLS verify |
| Sec2 | `WpHttpClient` + `Security\Ssrf` — resolve DNS, check ALL IPs vs blocklist (private/CGNAT/loopback/link-local/v4-mapped-v6), **pin IP + Host header** chống DNS rebinding, manual redirect chain với re-check mỗi hop |
| Sec3 | `Encryption::isAvailable()` + `EncryptionKeyMissing`; `Rest\Guard::permissionEncrypted()` trả 503 `ozc_encryption_key_missing` khi thiếu key. KHÔNG còn fallback DB |
| Sec4 | `composer.json` thêm `brianhenryie/strauss` dev-dep + extra config prefix `OziCrawler\Vendor\*` (loại trừ Action Scheduler theo §23.8.3); `bin/build-release.sh` build pipeline |

### 2.3 Phase 2 — AI Rewrite (~70%)

| Hạng mục | Trạng thái |
|---|---|
| `AiProvider` interface với `callJson(...)` đúng spec §8.4 | ✅ |
| `AiResult` DTO (rawText, parsedJson, jsonValid, httpStatus, durationMs, errorCode, retryAfterSeconds, promptChars, responseChars) | ✅ |
| `OpenAiCompatProvider` — error classification đầy đủ, OpenRouter headers, defensive JSON extract, Retry-After parsing | ✅ |
| `GeminiProvider` — đúng `systemInstruction` role + `responseSchema` (strip-for-Gemini) | ✅ |
| `AnthropicProvider` — mới, enforce JSON qua prompt + greedy extract | ✅ |
| `PromptRenderer` — dot-path `{{custom.*}}`, strip `<script>/<style>/<iframe>` khỏi `{{content}}`, all canonical tokens §8.3, filter `ozc_prompt_render_vars` | ✅ |
| `DefaultJsonSchema` — schema §8.2 ship sẵn | ✅ |
| `RewriteService::dispatch()` — flow §8.5: Limiter → Key → Proxy → render → call → JSON retry strict-reminder → schema validate → save+transition → schedule publish → update counters + key health | ✅ |
| RouteResolver §9.4 đầy đủ | ⏳ Phase 2 follow-up — đang dùng default profiles của source |
| Fallback model + circuit breaker §20.4 | ⏳ |
| Dedupe L3 post-rewrite simhash check vs previously published | ⏳ |
| Request/response log payload vào `ozc_rewrite_jobs.request_json`/`response_json` | ⏳ |

### 2.4 Phase 2 — Routing/Pool (partial)

| Hạng mục | Trạng thái |
|---|---|
| `KeyPoolService::decryptKey()` helper | ✅ |
| Constructor inject `Encryption` | ✅ |
| Weighted random theo score `health - usage_penalty` §10.2 | ⏳ vẫn `shuffle()` |
| State transitions §10.3 (429→cooling+cooldown, 401/403→invalid, success→active health++) | ⏳ |
| Optimistic CAS lock §10.8 trên `last_used_at` | ⏳ |
| RateLimiter atomic INSERT ON DUP KEY counter+1 | ✅ (đã có sẵn) |
| RateLimiter cascade multi-scope từ RewriteService | ⏳ chỉ check `system` scope |
| Wire DedupeService vào ExtractJobHandler+Publish | ⏳ chỉ Media gọi |

### 2.5 Phase 2 — Tweak files khác

- `src/Db/Database.php` — thêm `table()` alias chấp nhận cả `'logs'` lẫn `'ozc_logs'`; fix PHP 8.4 nullable deprecation cho `insert/update/delete`
- `src/Routing/HttpResponse.php` — thêm `meta`, `header()`, `retryAfterSeconds()`, `hasError()`
- `src/Media/ImageDownloader.php` — fix bug `HttpRequest('GET', $url)` reverse args + `statusCode` → `status`; mime whitelist (jpeg/png/webp/gif/avif); 20MB limit
- `src/Media/MediaService.php` — EXIF strip qua Imagick trước khi hash; filename pattern `{shortHash}-{slug}.{ext}` theo §14.7; error codes chuẩn `media.*`
- `src/Draft/DraftService.php` — thêm `find()`, `getNormalizedForDraft()`, `resolveProfiles()`, `markFailed()`, `updateRewritten()`, `schedulePublish()`
- `src/Dedupe/DedupeService.php` — thêm `computeContentSimhash()`
- `src/Queue/Heartbeat.php` — fix Database API calls (dùng `table()`+`getWpdb()`)
- `src/Queue/CleanupJobHandler.php` — implement `purgeLogs()` (retention by level), `purgeOldJobs()` (DELETE LIMIT 5000 loop)
- `src/ServiceProvider/{Core,Queue}ServiceProvider.php` — sửa tất cả binding mismatch với handler signatures

## 3. Còn lại — TODO theo Phase

### Phase 2 — Routing/Pool/Dedupe (1.5-2 ngày)
- [ ] KeyPool weighted random theo score §10.2 (acquire candidates → score = health - usage_penalty → weighted_pick top3)
- [ ] KeyPool state transitions §10.3 trong `reportUsage()` cho từng error_code
- [ ] KeyPool optimistic CAS lock §10.8
- [ ] RouteResolver §9.4 (priority + match by source_ids/categories/lang/url_pattern)
- [ ] RewriteService fallback model §8.7
- [ ] RewriteService Dedupe L3 (so simhash post-rewrite vs published drafts 30 days)
- [ ] RewriteService request/response logging vào `ozc_rewrite_jobs`
- [ ] Wire DedupeService::isUrlDuplicate vào ExtractJobHandler
- [ ] Wire DedupeService::checkContentDuplicate vào MappingService
- [ ] Circuit breaker §20.4 per provider

### Phase 3 — REST + Admin còn thiếu (5-7 ngày)
- [ ] REST controllers: `LabRest`, `DraftRest`, `KeyRest` (dùng `Guard::permissionEncrypted`), `ProxyRest`, `RouteRest`, `QueueRest`, `LogRest`, `StatsRest`, `HealthRest`, `MaintenanceRest`
- [ ] Apply `Rest\Guard` vào TẤT CẢ mutating routes của các REST controller đã có (`SourceRest`, `PromptRest`, `ModelRest`, `SettingsRest`)
- [ ] Admin controllers: `LabController`, `KeysController`, `ProxiesController`, `RoutesController`, `QueueController`, `DraftsController`, `LogsController`, `AuditController`, `PublishingController`, `MediaController`, `MaintenanceController`
- [ ] Admin views tương ứng (PHP template — Vanilla + Alpine + CodeMirror)
- [ ] First-run onboarding wizard §16.18 (5 steps + legal accept)
- [ ] Seed 6 prompt profiles built-in §9.2.4 (Vietnamese News Rewrite, English News Rewrite, Vietnamese Humanize, SEO Safe, Listicle Compress, Translate-and-Rewrite)
- [ ] Dashboard widgets (Health, Today stats, 24h chart, Queue snapshot, Recent errors, Storage)
- [ ] Encryption-missing banner (admin notice global khi `!Encryption::isAvailable()`)

### Phase 4 — Tests + Build (4-5 ngày)
- [ ] PHPUnit unit tests: Service/Transform/Hasher/Sanitizer/Ssrf — coverage 60% mục tiêu
- [ ] Integration test end-to-end: mock source → crawl → normalize → rewrite (mock provider) → publish
- [ ] PHPStan level 6 baseline + CI
- [ ] Acceptance criteria §25 — verify từng checkbox
- [ ] Strauss build pipeline run (`composer run build:release`) tạo ra `build/ozicrawler-1.0.0.zip` < 15MB

## 4. Smoke test cách dùng

```bash
# Trên WP install thật:
cd /path/to/wp-content/plugins/ozicrawler
composer install --no-dev
# Add to wp-config.php:
#   define('OZC_ENCRYPTION_KEY', '<paste base64 32 bytes>');
# Activate:
wp plugin activate ozicrawler
wp eval 'var_dump(\OziCrawler\Plugin::container()->get(\OziCrawler\Observability\HealthService::class)->snapshot());'
```

## 5. Cảnh báo dev tiếp tục

1. **KHÔNG** đụng `docs/04-database-schema.md` mà không bump V0002 migration.
2. **KHÔNG** đụng JSON contract §8.2.
3. **PHẢI** apply `Rest\Guard::permissionEncrypted(true)` cho mọi REST `/keys/*`, `/proxies/*` mutating routes.
4. Mọi REST mutating phải gắn `Guard::permissionWrite()` để check nonce.
5. Trước khi push prod: chạy `bin/build-release.sh` và verify vendor đã scoped (grep `OziCrawler\\Vendor\\Opis` trong vendor/).

## 6. Files được tạo / sửa trong session này

**Tạo mới (16 file):**
- `src/Security/{Encryption,EncryptionKeyMissing,Capabilities,Nonce,Sanitizer,Ssrf,PinnedHost,SsrfBlocked}.php`
- `src/Observability/{Logger,DbLogger,NullLogger,AuditService,HealthService}.php`
- `src/Rewrite/{AiResult,DefaultJsonSchema}.php`
- `src/Rewrite/Provider/AnthropicProvider.php`
- `src/Rest/Guard.php`
- `uninstall.php`
- `bin/build-release.sh`
- `docs/REVIEW-FINDINGS-AND-FIXES.md` (this file)

**Xoá (1 file):**
- `src/Routing/Encryption.php` (chuyển sang Security/)

**Sửa lớn (16 file):**
- `ozicrawler.php`, `src/Plugin.php`
- `src/Db/{Database,Migration/V0001_InitSchema}.php`
- `src/Routing/{WpHttpClient,HttpResponse,KeyPoolService}.php`
- `src/Media/{MediaService,ImageDownloader,MediaJobRepository}.php`
- `src/Queue/{MediaJobHandler,RewriteJobHandler,Heartbeat,CleanupJobHandler}.php`
- `src/ServiceProvider/{CoreServiceProvider,QueueServiceProvider}.php`
- `src/Rewrite/{RewriteService,PromptRenderer}.php`
- `src/Rewrite/Provider/{AiProvider,OpenAiCompatProvider,GeminiProvider,ProviderRegistry}.php`
- `src/Draft/DraftService.php`
- `src/Dedupe/DedupeService.php`
- `composer.json`
