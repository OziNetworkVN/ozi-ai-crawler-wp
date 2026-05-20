# 19 — Performance & Scaling

## 19.1 Performance budget

| Khu vực | Budget |
|---|---|
| Admin page render | < 800ms p95 |
| REST list endpoint | < 400ms p95 |
| REST detail endpoint | < 200ms p95 |
| Lab test fetch | < 15s (timeout) |
| Single crawl extract item | < 5s typical |
| Single rewrite job | < 60s |
| Cleanup daily | < 10 min |

## 19.2 Index nguyên tắc

Đã định ở `04-database-schema.md`. Bổ sung:

- Composite index theo query phổ biến.
- KHÔNG index trên TEXT/LONGTEXT.
- Tránh `LIKE '%x%'` trên cột không index — dùng full-text khi cần (`FULLTEXT` MyISAM thì không, MySQL 5.6+ InnoDB hỗ trợ).

## 19.3 Caching layer

- WP Object Cache (`wp_cache_*`): cache config nóng (settings, prompt profiles, model profiles, route rules, source configs).
- Invalidate khi save.
- Nếu site có Redis object cache → tự dùng (không cần code thêm).

## 19.4 Pagination admin

- Server-side pagination với `LIMIT/OFFSET`.
- Với bảng >100k row, OFFSET sâu chậm → dùng cursor pagination (`WHERE id < :cursor ORDER BY id DESC LIMIT N`).

## 19.5 Bulk insert

- Khi enqueue nhiều extract_item job: dùng multi-row INSERT.
- Action Scheduler bulk: `as_enqueue_async_action` trong loop, mỗi 50 cái flush 1 lần.

## 19.6 Worker concurrency tuning

Đã định ở `11-queue-and-scheduler.md`. Tóm tắt:
- Default 1 concurrent (safe nhất).
- Tăng theo VPS spec.
- KHÔNG đặt concurrent > CPU count + 1 (PHP CLI/FPM tốn CPU khi parsing HTML).

## 19.7 Memory

- DOMDocument load HTML lớn (>2MB) tốn 30–80MB RAM.
- Limit `extract` input HTML size = 5MB (cấu hình). Lớn hơn → log warning, abort.
- `ini_set('memory_limit','256M')` chỉ trong worker context, không global.

## 19.8 Async loop

Action Scheduler tự sinh loopback request khi batch xong. Site phải allow loopback:
- Test endpoint `/?action_scheduler_run_queue=1`.
- Hosting block loopback → fallback dùng external cron trigger (URL `/wp-cron.php?doing_wp_cron`).

## 19.9 DB write throttle

Burst write (1000 log entries / giây) → batch buffer:
```php
LogBuffer::add(...);
// flush mỗi N entries hoặc T giây
LogBuffer::flush(); // INSERT multi-row
```

## 19.10 HTTP keep-alive

- `wp_remote_request` mặc định không keep-alive giữa các call.
- Optional optimization phase 2: dùng cURL multi handle để batch fetch.
- Phase 1: chấp nhận overhead.

## 19.11 N+1 query

- Khi list draft kèm source name: JOIN, không SELECT từng cái.
- Khi list job kèm key fingerprint: JOIN.

## 19.12 Scaling roadmap

### Tier 1 — Single site, VPS 2 vCPU
- All in-process.
- Action Scheduler trong WP.
- 10k items/day OK.

### Tier 2 — Site lớn, VPS 4 vCPU + Redis
- Bật Redis object cache.
- Tăng worker concurrent 5.
- 50k items/day.

### Tier 3 — Tách worker (Phase 3)
- Plugin expose internal API.
- Worker chạy external (PHP CLI hoặc Go service) gọi internal API:
  - GET next job
  - POST result
- Worker scale ngang.
- Plugin chỉ làm UI + state.

### Tier 4 — Multi-site
- Network activate.
- Pool key/proxy share giữa site (database global).
- Source thuộc về site cụ thể nhưng dùng pool chung.

## 19.13 Background processing alternative

Nếu hosting cấm Action Scheduler hoặc loopback:
- Dùng external cron `* * * * * curl -s https://site/wp-cron.php?doing_wp_cron=1`.
- Hoặc CLI runner: `wp action-scheduler run`.

## 19.14 Monitoring metrics

Expose qua `/health`:
- queue_pending_*, queue_failed_*
- avg_job_duration_ms_*
- success_rate (24h)
- key_active, key_cooling, key_invalid
- last_cleanup_at
- db_size_mb (bảng ozc_*)

Optional: ship Prometheus exporter format (phase 2).

## 19.15 Database growth control

- Raw item cleanup 14 ngày → giữ table nhẹ.
- Log auto-rotate.
- Counter window rotation.
- Optimize table weekly.

Estimate: 100k items/tháng → DB size ~200MB nếu cleanup OK.

## 19.16 PHP version

PHP 8.1+ bắt buộc cho:
- Readonly properties (DTO immutable).
- Enums.
- Never type.
- Strict types.

Khuyến nghị 8.2/8.3 production.

## 19.17 Opcache

Yêu cầu opcache enabled. Plugin có nhiều class → cache giúp 30–50% nhanh hơn.

## 19.18 Profiling tools

Dev mode tích hợp:
- Query Monitor compat (plugin pop). Log slow query.
- `WP_DEBUG_LOG`.
- Optional Xdebug profile khi DEV.
