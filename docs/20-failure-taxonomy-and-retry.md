# 20 — Failure Taxonomy & Retry

## 20.1 Tại sao cần taxonomy lỗi rõ ràng

Mỗi loại lỗi cần policy retry khác. Nếu gộp chung "fail" → retry mù → ban key, đốt quota, treo queue. Phải phân loại rõ.

## 20.2 Error code chuẩn (CHỐT)

Format: `<channel>.<reason>`. Lưu ở `ozc_*_jobs.error_code`, `ozc_logs.event` (event có thêm `.fail` suffix).

### 20.2.1 Crawl / Extract

| Code | Mô tả | Retry policy |
|---|---|---|
| `crawl.http_4xx` | Generic client error (không phải 401/403/404/429) | retry 1, backoff 60s |
| `crawl.http_401` | Unauthorized | NO retry, log warning |
| `crawl.http_403` | Forbidden / anti-bot | retry 2 đổi proxy + UA |
| `crawl.http_404` | Not found | NO retry, mark URL skipped |
| `crawl.http_429` | Rate limited | reschedule sau Retry-After (max 1h), không tính retry budget |
| `crawl.http_5xx` | Server error | retry 3, backoff exp (30,120,600s) |
| `crawl.timeout` | Network timeout | retry 3, backoff exp |
| `crawl.dns_fail` | DNS resolve fail | retry 1, sau 5 phút |
| `crawl.ssl_fail` | SSL cert error | NO retry, log warning |
| `crawl.redirect_loop` | Too many redirects | NO retry |
| `crawl.ssrf_blocked` | URL targets internal IP | NO retry, audit log |
| `crawl.body_too_large` | Body > limit | NO retry |
| `crawl.cloudflare_challenge` | CF block detected | retry 1 đổi proxy; nếu vẫn fail → mark source unhealthy |
| `extract.parse_empty` | List/single selector trả empty | retry 1; nếu fail liên tiếp → source unhealthy |
| `extract.validation_failed` | Schema validate fail (required field missing) | NO retry |
| `extract.invalid_html` | DOMDocument không parse được | retry 1 với libxml flag khác; NO retry tiếp |
| `extract.encoding_fail` | Encoding không decode được | retry 1 với encoding override; NO tiếp |

### 20.2.2 Mapping / Dedupe

| Code | Mô tả | Action |
|---|---|---|
| `mapping.transform_error` | Transform exception | log error, drop item |
| `mapping.required_missing` | Field bắt buộc thiếu | drop item, no retry |
| `dedupe.duplicate_url` | URL đã có | skip (đây không phải lỗi) |
| `dedupe.duplicate_content` | Content trùng pre-rewrite | skip |
| `dedupe.duplicate_rewritten` | Content trùng sau rewrite | abandon hoặc retry với prompt variant |

### 20.2.3 Rewrite (AI)

| Code | Mô tả | Retry policy |
|---|---|---|
| `ai.http_401` | Auth fail | mark key INVALID, retry với key khác cùng provider |
| `ai.http_403` | Permission denied | mark key INVALID |
| `ai.http_429` | Rate limited | mark key COOLING (Retry-After), retry với key khác |
| `ai.http_5xx` | Provider server | retry 3, backoff exp |
| `ai.timeout` | Provider timeout | retry 2 |
| `ai.network_error` | Connect fail | retry 2 |
| `ai.quota_exhausted` | Hết quota cứng (vd Gemini free RPD) | mark key EXHAUSTED tới next reset |
| `ai.content_filter` | Bị filter (safety) | retry 1 với prompt fallback; sau đó abandon |
| `ai.invalid_json` | Response không parse được JSON | retry 2 với strict reminder prompt; sau đó fallback model |
| `ai.schema_mismatch` | JSON parse OK nhưng không đúng schema | retry 1; sau đó abandon |
| `ai.empty_response` | Response rỗng | retry 1 |
| `ai.proxy_fail` | Proxy connect fail | mark proxy DEAD, retry với proxy khác |
| `ai.no_key_available` | KeyPool empty | reschedule sau 60s (không tính retry budget) |
| `ai.no_proxy_available` | Proxy policy required nhưng pool empty | reschedule 60s |

### 20.2.4 Publish

| Code | Mô tả | Retry policy |
|---|---|---|
| `publish.wp_insert_fail` | wp_insert_post WP_Error | retry 2, backoff 30s |
| `publish.slug_conflict` | Slug đụng không resolve | retry 1 với suffix random |
| `publish.taxonomy_fail` | Tạo cat/tag fail | log warning, vẫn publish post |
| `publish.featured_fail` | Set featured fail | log warning, vẫn publish |
| `publish.blocked_by_quota` | Quota chặn | reschedule next window |
| `publish.paused` | Admin pause | reschedule 1h |

### 20.2.5 Media

| Code | Mô tả | Retry policy |
|---|---|---|
| `media.http_404` | Ảnh không tồn tại | NO retry, mark failed |
| `media.http_403` | Bị chặn | retry 1 đổi UA, NO tiếp |
| `media.timeout` | Timeout download | retry 2 |
| `media.mime_invalid` | Mime không hợp | NO retry |
| `media.too_large` | File quá max | NO retry |
| `media.convert_fail` | WebP convert fail | giữ original, mark partial done |
| `media.sideload_fail` | wp_handle_sideload fail | retry 1 |

### 20.2.6 Router / System

| Code | Mô tả | Action |
|---|---|---|
| `router.no_key` | KeyPool empty | reschedule, alert admin sau N lần |
| `router.no_proxy` | ProxyPool empty (required policy) | reschedule |
| `router.all_keys_invalid` | Tất cả key invalid | critical alert, pause source |
| `system.db_error` | DB query fail | retry 1 sau 5s; critical sau đó |
| `system.disk_full` | Disk full khi sideload | critical, pause media job |
| `system.memory_limit` | OOM | retry 1 với memory_limit tăng; report |

## 20.3 Retry algorithm chuẩn

```php
function shouldRetry(string $code, int $attempt): array {
    $rules = [
        'crawl.http_5xx' => [3, 'exp', 30],
        'crawl.timeout'  => [3, 'exp', 30],
        'ai.http_5xx'    => [3, 'exp', 30],
        'ai.timeout'     => [2, 'exp', 60],
        'ai.invalid_json'=> [2, 'fixed', 5],
        // ...
    ];
    if (!isset($rules[$code])) return [false, 0];
    [$max, $type, $base] = $rules[$code];
    if ($attempt >= $max) return [false, 0];
    $delay = $type === 'exp' ? $base * (2 ** $attempt) + rand(0, 15) : $base;
    return [true, $delay];
}
```

## 20.4 Circuit breaker

Per provider:
- Trong 5 phút gần nhất, nếu ≥ 80% request fail → **mở circuit** 10 phút.
- Trong khi circuit mở: KeyPool::acquire trả NULL cho provider đó → fallback hoặc reschedule.

Per source:
- Liên tiếp 5 lần `crawl.parse_empty` → mark source unhealthy.

## 20.5 Dead letter queue

Job `abandoned` sau hết retry budget được đánh dấu rõ với `error_code` cuối + `error_history[]`. Admin UI có view **Dead letters** để inspect và requeue manual.

## 20.6 Alert / notification

Phase 1:
- Banner admin khi có critical 24h gần.
- Email admin (option) khi:
  - Source unhealthy mới.
  - Key all invalid.
  - Disk full / DB error.

Phase 2: webhook Slack/Telegram.

## 20.7 Error context payload

Khi log error, context tối thiểu:
```json
{
  "code": "ai.invalid_json",
  "attempt": 2,
  "provider": "openai_compat",
  "model": "gpt-4o-mini",
  "key_fingerprint": "ab12cd34",
  "draft_id": 12345,
  "duration_ms": 2340,
  "response_snippet": "first 500 chars"
}
```

## 20.8 Audit error trend

Admin UI page **Errors trend**:
- Top 10 error_code 7 ngày.
- % success theo channel.
- Per source error rate.
- Per key error rate.

Phát hiện sớm: 1 nguồn liên tục `extract.parse_empty` = selector hỏng (site đổi HTML).
