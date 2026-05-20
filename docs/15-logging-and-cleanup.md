# 15 — Logging & Cleanup

## 15.1 Logger design

```php
namespace OziCrawler\Observability;

interface Logger {
    public function log(string $level, string $channel, string $event, ?string $message = null, array $ctx = []): void;
}
```

`DbLogger` ghi vào `ozc_logs`. PSR-3 levels: debug, info, notice, warning, error, critical.

### Helper
```php
Log::info('crawl', 'crawl.start', "Started crawl", ['source_id'=>$id]);
Log::error('rewrite', 'rewrite.json_invalid', $msg, ['draft_id'=>$id, 'attempt'=>$n]);
```

## 15.2 Event taxonomy

Channels:
- `crawl` (list fetch)
- `extract` (item fetch + parse)
- `mapping`
- `dedupe`
- `rewrite`
- `publish`
- `media`
- `router` (key/proxy/limiter)
- `cron` (heartbeat, scheduler)
- `admin` (user action)

Event naming convention: `{channel}.{action}[.{state}]`. Ví dụ:
- `crawl.start`, `crawl.done`, `crawl.error`, `crawl.blocked`
- `extract.parse_empty`, `extract.validation_failed`
- `rewrite.json_invalid`, `rewrite.fallback_used`, `rewrite.no_key`
- `publish.created`, `publish.blocked_by_quota`
- `media.duplicate`, `media.webp_converted`, `media.download_fail`
- `router.key_cooldown`, `router.proxy_dead`
- `cron.heartbeat`, `cron.cleanup`

## 15.3 Context payload (chuẩn)

Mỗi log entry nên include khi có:
- `source_id`
- `run_id`
- `draft_id`
- `job_id`
- `key_fingerprint`
- `proxy_id`
- `attempt`
- `duration_ms`
- `error_code`

KHÔNG include: plaintext API key, full body request (đã có trong rewrite_jobs).

## 15.4 Log level policy

| Level | Khi dùng |
|---|---|
| debug | dev mode only (toggle `ozc_debug`) |
| info | event bình thường (start/done) |
| notice | event đáng chú ý (dedupe duplicate, key cooldown) |
| warning | suspect (parse_empty, slow_response, fallback_used) |
| error | task fail (rewrite fail, publish fail) |
| critical | system-level fail (key all invalid, db error) |

Filter ghi DB: default level >= info. Có toggle `ozc_log_debug` để log debug.

## 15.5 Retention

`ozc_logs`:
- debug/info: 7 ngày.
- notice/warning: 14 ngày.
- error: 30 ngày.
- critical: 90 ngày.

Cleanup chạy daily.

`ozc_items_raw`: default 14 ngày sau khi normalized success. Configurable.
`ozc_rewrite_jobs`: default 30 ngày.
`ozc_publish_jobs`: default 30 ngày.
`ozc_media_jobs`: default 30 ngày sau done (giữ record để dedupe theo url_hash → vẫn dedupe được vì `ozc_dedupe_hashes` dữ liệu chính).
`ozc_dedupe_hashes scope=url`: giữ vĩnh viễn (cần để dedupe forever).
`ozc_dedupe_hashes scope=image`: giữ vĩnh viễn.
`ozc_dedupe_hashes scope=content_pre|content_post`: giữ 180 ngày (cấu hình).
`ozc_runs`: giữ 90 ngày.

Tất cả retention configurable trong Settings → Maintenance.

## 15.6 Cleanup job

`ozc/cleanup/daily`:
```
1. Delete ozc_logs by retention rule.
2. Delete ozc_items_raw orphan + age > X.
3. Delete ozc_rewrite_jobs age > X (giữ summary ở draft).
4. Delete ozc_publish_jobs age > X.
5. Delete ozc_media_jobs age > X.
6. Delete ozc_runs age > X.
7. Delete ozc_dedupe_hashes scope='content_*' age > X.
8. Delete file orphan trong uploads/ozicrawler/.
9. Optimize tables (run once a week).
10. Recompute counters that need it.
```

`ozc/cleanup/hourly`:
```
1. Reset stuck jobs (running > 10 min) back to queued.
2. Recompute key/proxy cooldown expiry.
3. Recompute source health_score nếu có sự kiện mới.
4. Vacuum rate_counters cũ.
```

## 15.7 Audit log

`ozc_audit` ghi action admin:
- Source: create/update/delete/pause/resume.
- Adapter config change.
- Prompt/Model profile change (kèm diff JSON before/after).
- Key/Proxy add/delete/disable.
- Settings change (key + before + after).
- Manual override (force pick, reset counter).

Retention audit: 1 năm.

## 15.8 Admin UI

Logs page:
- Filter theo channel, level, source_id, draft_id, date range.
- Search by event substring.
- Pagination 50/trang.
- Export CSV (cap 10k row mỗi export).

Run details page: hiển thị log của 1 run + items raw/normalized + draft tạo ra.

## 15.9 Performance

- Index sẵn:
  - `(channel, created_at)`
  - `(level, created_at)`
  - `(source_id, created_at)`
  - `(draft_id)`
- Insert log dùng batch buffer (collect 10 entries hoặc flush mỗi 1s).
- Cleanup dùng `DELETE ... LIMIT 5000` lặp, tránh khóa bảng lâu.

## 15.10 Dev mode

Setting `ozc_dev_mode = true`:
- Log debug enabled.
- Tooltip hiện job/draft id ở admin pages.
- Endpoint `/wp-json/ozicrawler/v1/_debug/...` mở (chỉ admin).

Production phải tắt.

## 15.11 Health endpoint

`GET /wp-json/ozicrawler/v1/health` (auth cap):
```json
{
  "queue": { "pending_rewrite": 12, "pending_publish": 5, "failed": 2 },
  "sources": { "active": 8, "unhealthy": 1 },
  "keys": { "active": 10, "cooling": 2, "invalid": 1 },
  "proxies": { "active": 5, "dead": 0 },
  "today": { "crawled": 245, "rewritten": 87, "published": 30 }
}
```
