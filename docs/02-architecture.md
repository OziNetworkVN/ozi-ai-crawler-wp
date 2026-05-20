# 02 — Architecture

## 2.1 Quyết định kiến trúc tổng

**Chốt**: WordPress plugin + **Action Scheduler** (bundled) cho queue/job + **custom tables** cho state + **service layer abstraction** (adapter / provider / transport / limiter / dedupe).

### Lý do chốt Action Scheduler thay vì WP-Cron thuần
- WP-Cron không phải scheduler thật — chạy theo page request, không reliable cho queue lớn.
- Action Scheduler là job queue thật, có batch claim, retry, log, admin UI, được dùng trong WooCommerce production scale.
- WP-Cron vẫn được dùng nhưng chỉ làm **trigger nhẹ** (ví dụ heartbeat 1 phút) để gọi Action Scheduler runner khi cần.

### Lý do chốt custom tables
- `wp_options` không index theo key tốt cho hàng ngàn config dynamic.
- `postmeta` không hợp cho job state, counters, log.
- Custom tables: query nhanh, cleanup dễ, aggregate được, schema-rõ.

## 2.2 Layer diagram (ASCII)

```
┌─────────────────────────────────────────────────────────────────────┐
│                       WordPress Admin UI                            │
│  Dashboard | Sources | Extraction Lab | AI Profiles | Keys/Proxies  │
│  Queue/Logs | Publishing | Media | Maintenance                      │
└──────────────┬─────────────────────────────────┬────────────────────┘
               │ AJAX                            │ REST (ozicrawler/v1)
               ▼                                 ▼
┌─────────────────────────────────────────────────────────────────────┐
│                      Application Service Layer                      │
│  SourceService | ExtractionService | MappingService | DraftService  │
│  RewriteService | PublisherService | MediaService | DedupeService   │
│  KeyPoolService | ProxyPoolService | RateLimiterService             │
│  LogService | CleanupService                                        │
└──────────────┬───────────────────────────────────┬──────────────────┘
               │                                   │
               ▼                                   ▼
┌──────────────────────────────┐    ┌──────────────────────────────┐
│  Job Queue (Action Scheduler)│    │  Domain Models / Repositories │
│  - crawl_run                 │    │  Source, Adapter, RawItem,   │
│  - extract_item              │    │  NormalizedItem, Draft,      │
│  - rewrite_job               │    │  RewriteJob, PublishJob,     │
│  - publish_job               │    │  PromptProfile, ModelProfile,│
│  - media_job                 │    │  Key, Proxy, RouteRule, Log  │
│  - cleanup_job               │    │                              │
└──────────────┬───────────────┘    └──────────────┬───────────────┘
               │                                   │
               ▼                                   ▼
┌─────────────────────────────────────────────────────────────────────┐
│                     Infrastructure Adapters                         │
│  HttpClient (proxy/key aware) | AI Providers (OpenAI/Gemini/Anthr.) │
│  DOM Parser | Image Processor (WebP) | DB (wpdb)                    │
└─────────────────────────────────────────────────────────────────────┘
```

## 2.3 Sequence flow chuẩn (text)

```
[CRON HEARTBEAT 1 min]
    └─> AS:heartbeat
            └─> kiểm tra source nào tới lịch crawl
                    └─> enqueue crawl_run jobs

[AS: crawl_run]
    └─> fetch list URL (HttpClient w/ proxy)
            └─> dedupe layer 1 (canonical URL)
                    └─> enqueue extract_item per URL mới

[AS: extract_item]
    └─> fetch detail page
            └─> Adapter::extract() => raw fields
                    └─> dedupe layer 2 (content fingerprint)
                            └─> Mapping → NormalizedItem
                                    └─> save raw + normalized
                                            └─> enqueue media_job (download images)
                                            └─> enqueue rewrite_job

[AS: media_job]
    └─> download images, dedupe layer 4 (image hash)
            └─> convert WebP, sideload, attach

[AS: rewrite_job]
    └─> RouteRule resolve → PromptProfile + ModelProfile
            └─> KeyPool acquire key (healthy, not over limit)
                    └─> ProxyPool acquire proxy (nếu cần)
                            └─> AI call (strict JSON output)
                                    └─> validate JSON schema
                                            └─> dedupe layer 3 (post-rewrite content simhash)
                                                    └─> save draft.rewritten
                                                            └─> enqueue publish_job (theo lịch)

[AS: publish_job]
    └─> RateLimiter check (publish caps)
            └─> tạo wp_post, set featured, taxonomy, SEO meta
                    └─> mark published
                            └─> Log

[AS: cleanup_job — daily]
    └─> xoá log/raw cũ theo TTL, requeue stuck job, recalc counters
```

## 2.4 Quyết định kiến trúc khuyến nghị + phương án thay thế

| # | Vấn đề | Khuyến nghị | Thay thế | Lý do |
|---|---|---|---|---|
| 1 | Queue | Action Scheduler | WP-Cron thuần | AS reliable hơn nhiều cho job số lượng lớn |
| 2 | State storage | Custom tables | wp_options/postmeta | Query/cleanup/aggregate tốt hơn |
| 3 | HTTP layer | Custom HttpClient wrap `wp_remote_request` | Curl raw | Tận dụng filter WP nhưng kiểm soát proxy/key per-request |
| 4 | AI provider | OpenAI-compat unified + Gemini + Anthropic native | Một provider duy nhất | Tận dụng được nhiều free key, fallback dễ |
| 5 | Output AI | JSON strict (schema validate) | Free text + regex | Robust, không lệ thuộc Yoast/Rank Math |
| 6 | Image | Download → WebP → sideload, optional disable sub-sizes | Để WP tự xử | Tiết kiệm storage 50–70% |
| 7 | Logging | Custom log table + rotation | error_log file | Query được, cleanup được |
| 8 | Dedupe | 4 tầng (URL → content-hash → simhash → image-hash) | Chỉ URL | Crawl đa nguồn rất hay trùng nội dung |
| 9 | Admin UI | Vanilla PHP + ít JS (vanilla + AlpineJS hoặc Vue lazy) | Full React | Giảm bundle, đỡ phụ thuộc build chain |
| 10 | Capability | Custom cap `manage_ozicrawler` | `manage_options` | Cho phép cấp role riêng |

## 2.5 Bounded contexts (DDD-lite)

Chia code theo bounded context, **không** theo loại file:

- `Source` — source, adapter, crawl run.
- `Extraction` — selector test, raw fetch, parser.
- `Mapping` — field mapping, transform, normalize.
- `Draft` — internal draft lifecycle.
- `Rewrite` — prompt/model/route, AI call, JSON validation.
- `Publish` — schedule, drip, post creation.
- `Media` — image download, dedupe, WebP, attach.
- `Routing` — pool key/proxy, rate limit, routing rules.
- `Observability` — log, audit, health, cleanup.
- `Admin` — UI controllers, AJAX, REST.

## 2.6 Dependency rule

```
Admin/REST  ──►  Application Service  ──►  Domain Model / Repository
                                            │
                                            ▼
                                     Infrastructure (DB, HTTP, AI)
```

**Cấm**: Repository gọi ngược Service. Service không gọi nhau cross-context — qua interface/event.

## 2.7 Extension points (filter/action)

Plugin phải expose hook để mở rộng (cho cộng đồng + chính team):

- `ozc_register_adapter` — đăng ký adapter mới.
- `ozc_register_ai_provider` — đăng ký provider AI mới.
- `ozc_register_transform` — đăng ký transform pipeline.
- `ozc_before_crawl_request`, `ozc_after_crawl_response`.
- `ozc_before_ai_call`, `ozc_after_ai_response`.
- `ozc_before_publish_post`, `ozc_after_publish_post`.
- `ozc_dedupe_check` — chèn dedupe rule custom.
- `ozc_media_pre_sideload`, `ozc_media_post_sideload`.
