# 12 — Rate Limit & Quota

## 12.1 Triết lý

Quota nhiều tầng, 3 cửa sổ thời gian (minute / hour / day), 3 metric (crawl / rewrite / publish), 6 scope (system / source / provider / model / key / publish_global).

## 12.2 Cấu hình caps

### Global settings (admin)
```json
{
  "enable_crawl_limit": true,
  "enable_rewrite_limit": true,
  "enable_publish_limit": true,
  "system": {
    "crawl":   { "cpm": 60,  "cph": 1000, "cpd": 10000 },
    "rewrite": { "cpm": 20,  "cph": 500,  "cpd": 5000  },
    "publish": { "cpm": 5,   "cph": 50,   "cpd": 300   }
  }
}
```

### Per source
```json
{
  "crawl":   { "cpm": 10, "cph": 100, "cpd": 500 },
  "rewrite": { "cph": 50, "cpd": 200 },
  "publish": { "cpd": 30 }
}
```

### Per provider / model / key
- Tương tự, nhưng metric chủ yếu `request` cho rewrite.

## 12.3 Counter storage

Bảng `ozc_rate_counters` (đã định ở `04-database-schema.md`).

Key composite: `(scope, scope_ref, metric, window_kind, window_key)`.

Window key format:
- minute: `YYYYMMDDHHMM` (12 ký tự).
- hour: `YYYYMMDDHH` (10 ký tự).
- day: `YYYYMMDD` (8 ký tự).

Tính theo UTC.

## 12.4 Atomic increment

```sql
INSERT INTO ozc_rate_counters (scope, scope_ref, metric, window_kind, window_key, counter, updated_at)
VALUES (:scope, :ref, :metric, :win, :wkey, 1, NOW())
ON DUPLICATE KEY UPDATE counter = counter + 1, updated_at = NOW();
```

## 12.5 RateLimiterService API

```php
RateLimiter::allow(string $metric, array $scopes, int $cost = 1): LimiterDecision;
```

`LimiterDecision`:
```php
public bool $allowed;
public ?string $blockedBy; // 'system.crawl.cpm' v.v.
public ?int $retryAfterSeconds;
public array $observed; // map scope.metric.window → current/cap
```

Algorithm:
```
foreach scope in [system, source:N, provider:X, model:Y, key:Z]:
  foreach window in [minute, hour, day]:
    cap = config(scope, metric, window)
    if cap == null → skip
    current = counter_get(scope, metric, window, now)
    if current + cost > cap:
      compute retry_after = end_of_window - now
      return Decision(allowed=false, blockedBy="$scope.$metric.$window", retryAfter)

return Decision(allowed=true)
```

## 12.6 Reserve vs Commit

Để tránh race: 2 chiến lược:
- **Reserve+commit (chính xác hơn)**:
  1. `INSERT ON DUPLICATE KEY` để +1 (reserve).
  2. Nếu sau request fail loại không tính (network), `UPDATE counter = counter - 1`.
- **Optimistic (đơn giản hơn, mặc định)**:
  - Chỉ +1 sau khi request thành công.
  - Có thể vượt cap nhẹ trong race burst nhưng không nghiêm trọng.

**Chốt**: dùng Optimistic cho rewrite/publish (đơn giản), Reserve cho crawl (vì crawl burst nhanh).

## 12.7 Backoff khi blocked

Khi `LimiterDecision.allowed=false`:
- Job tự reschedule sau `retry_after_seconds + jitter(0..15s)`.
- Tăng `attempt` nhưng KHÔNG count vào retry budget của lỗi (vì đây là throttle, không phải fail).

## 12.8 Publish limit đặc biệt (drip publishing)

Publish có 2 mode:

### Mode A — Slot-based
```json
{
  "mode": "slots",
  "timezone": "Asia/Ho_Chi_Minh",
  "slots": ["07:00", "09:30", "12:00", "15:00", "18:00", "21:00"],
  "max_per_day": 30
}
```
- Mỗi heartbeat: nếu trong slot ± 5 phút → cho phép publish 1 bài/slot.
- Có thể `max_per_slot: N`.

### Mode B — Rate-based
```json
{
  "mode": "rate",
  "max_per_day": 50,
  "max_per_hour": 4,
  "min_gap_minutes": 12,
  "active_hours": [7, 22]
}
```
- Spread đều theo active_hours.
- `min_gap_minutes`: 2 bài cùng category không gần nhau hơn N phút.

## 12.9 Override per source

Source có quyền override caps publish/crawl/rewrite. Service merge cap theo rule: **min** giữa system và source.

## 12.10 Toggle bật/tắt

3 toggle UI:
- `enable_crawl_limit`
- `enable_rewrite_limit`
- `enable_publish_limit`

Khi tắt → RateLimiter trả `allowed=true` luôn (chỉ vẫn ghi counter cho thống kê).

## 12.11 Soft degrade mode

Optional setting:
- `degrade_mode`: `hard_stop` (mặc định, block luôn) | `defer` (reschedule) | `soft` (vẫn pass, log warning).

## 12.12 Counters lifecycle

- Counter day giữ 90 ngày → cleanup job xoá.
- Counter hour giữ 14 ngày.
- Counter minute giữ 7 ngày.

Lý do giữ lâu để vẽ chart admin.

## 12.13 Admin UI hiển thị

- Realtime gauge: hôm nay đã `crawled`, `rewritten`, `published` bao nhiêu.
- Bar chart 24h theo hour.
- Per source/key usage today.
- Banner cảnh báo "Quota gần đầy: system.publish.cpd 85/100".
