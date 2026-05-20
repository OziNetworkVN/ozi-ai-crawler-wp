# OziCrawler — Spec Pack cho Dev Agent AI

> Plugin WordPress: auto-crawl đa nguồn → mapping → draft → AI rewrite (JSON-strict) → schedule publish, có proxy & API key rotation, rate limit nhiều tầng, dedupe đa lớp, media WebP, cleanup tự động.

## Mục đích bộ tài liệu này

Đây là **spec pack hoàn chỉnh, execution-ready**, dùng để **giao thẳng cho agent dev AI** (Claude Code / Cursor / GPT Engineer / internal coding agent) build plugin theo phase MVP → V3.

Spec được viết theo nguyên tắc:

- **Engineer-to-engineer**, không lý thuyết thừa.
- **Mỗi module 1 file** để agent dev nạp đúng context khi code.
- **JSON contract trước, code sau** — đặc biệt với pipeline AI rewrite.
- **Không lock-in** SEO plugin bên thứ 3. AI rewrite **bắt buộc trả JSON schema**, plugin tự map sang `wp_posts` + postmeta (kèm khả năng map Yoast/Rank Math key nếu user bật).

## Thứ tự đọc đề xuất cho agent dev

1. `01-overview-and-goals.md` — Hiểu sản phẩm là gì.
2. `02-architecture.md` — Chốt khung kiến trúc.
3. `03-module-breakdown.md` — Module nào lo việc gì.
4. `04-database-schema.md` — Data layer.
5. `23-folder-structure-and-class-map.md` — Layout code.
6. `08-ai-rewrite-engine.md` + `09-prompt-and-model-profiles.md` — Pipeline AI.
7. Các file còn lại đọc khi vào từng module cụ thể.
8. `99-prompt-for-dev-agent.md` — Prompt khởi tạo task cho agent dev.

## Quy ước

- **Plugin slug**: `ozicrawler`
- **Prefix code**: `ozc_`
- **Text domain**: `ozicrawler`
- **Namespace PHP**: `OziCrawler\`
- **DB table prefix**: `{$wpdb->prefix}ozc_`
- **Capability custom**: `manage_ozicrawler`
- **REST namespace**: `ozicrawler/v1`
- **Cron group (Action Scheduler)**: `ozicrawler`
- **Logging channel**: `ozicrawler`

## Tech stack bắt buộc

- WordPress 6.2+
- PHP 8.1+ (sử dụng readonly properties, enums, typed properties).
- MySQL 5.7+ / MariaDB 10.4+
- Action Scheduler (bundled) cho queue/job
- WordPress HTTP API cho fetch (có abstraction layer riêng cho proxy/key rotation)
- Optional: Redis object cache (không bắt buộc nhưng spec phải hỗ trợ nếu có)

## Phạm vi chốt

| Vấn đề | Quyết định |
|---|---|
| Multisite | Single-site phase 1, schema multisite-ready |
| AI Provider MVP | OpenAI-compat + Gemini + Anthropic |
| Crawler engine | HTTP-only phase 1, hook cho headless service phase 2 |
| DB | MySQL/MariaDB |
| Moderation | 2 mode (auto / manual review), default auto |
| SEO | Không tích hợp Yoast/Rank Math. AI trả JSON schema → plugin map field. Có toggle để ghi đè meta key Yoast/Rank Math nếu user yêu cầu |
| Cost accounting | KHÔNG triển khai |
| Dedupe | Đa tầng, ưu tiên tối đa |
| Failure taxonomy | Ghi chi tiết, retry policy theo loại lỗi |

## Mục lục file

```
00-README.md
01-overview-and-goals.md
02-architecture.md
03-module-breakdown.md
04-database-schema.md
05-adapter-and-extraction.md
06-mapping-and-normalization.md
07-draft-pipeline.md
08-ai-rewrite-engine.md
09-prompt-and-model-profiles.md
10-api-keys-and-proxy-rotation.md
11-queue-and-scheduler.md
12-rate-limit-and-quota.md
13-publishing-pipeline.md
14-media-pipeline.md
15-logging-and-cleanup.md
16-admin-ux-pages.md
17-rest-and-ajax-endpoints.md
18-security-capability-nonce.md
19-performance-and-scaling.md
20-failure-taxonomy-and-retry.md
21-dedupe-and-canonical.md
22-extensibility-hooks.md
23-folder-structure-and-class-map.md
24-roadmap-phases.md
25-acceptance-criteria.md
26-dev-agent-handoff-checklist.md
99-prompt-for-dev-agent.md
```
