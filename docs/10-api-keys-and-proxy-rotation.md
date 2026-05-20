# 10 — API Keys & Proxy Rotation

## 10.1 Triết lý

User cắm nhiều API key (đặc biệt free tier) và nhiều proxy. Plugin phải:
- Chọn key/proxy theo policy (health, rate, scope).
- Marked failed key, cooldown, re-test sau.
- Không random ngu — phải có pool policy.

## 10.2 KeyPool selection algorithm

Input: `provider`, `model`, `route.key_pool_filter`.

```
candidates = SELECT * FROM ozc_provider_keys
  WHERE provider = :provider
    AND status = 'active'
    AND (cooldown_until IS NULL OR cooldown_until <= NOW())
    AND (scope_models_json IS NULL OR :model IN scope)
    AND (filter match)

if empty → return NULL (caller phải reschedule)

# Score = health_score - usage_penalty
foreach c in candidates:
  c.usage_minute = counter_get('key', c.id, 'request','minute', now)
  c.usage_hour   = counter_get('key', c.id, 'request','hour',  now)
  c.usage_day    = counter_get('key', c.id, 'request','day',   now)

  # nếu quá cap → skip
  if c.usage_minute >= cap_minute(c) → skip
  if c.usage_hour   >= cap_hour(c)   → skip
  if c.usage_day    >= cap_day(c)    → skip

  c.score = c.health_score
          - 10 * (c.usage_minute / max(1,cap_minute))
          - 5  * (c.usage_hour   / max(1,cap_hour))
          - 2  * (c.usage_day    / max(1,cap_day))
          - 3  * (time_since(c.last_used_at) < 2s ? 1 : 0)

# pick: weighted random theo score, top 3
return weighted_pick(top3_by_score(candidates))
```

Sau khi pick:
- `UPDATE last_used_at = NOW()`.
- Reserve: counter +1.
- Sau khi response: nếu success giữ counter; nếu fail có thể trừ counter (tuỳ loại lỗi).

## 10.3 Key state transitions

```
active ──┬─► cooling (HTTP 429, hết hạn temp)
         ├─► exhausted (out of quota cứng, ví dụ free RPD)
         ├─► invalid (HTTP 401/403)
         ├─► banned (provider khóa key)
         └─► disabled (user toggle off)

cooling ──► active (sau cooldown_until)
exhausted ──► active (sau reset window, ví dụ next day UTC)
invalid/banned ──► stay (user manual reactivate hoặc xóa)
```

### Rule update state khi gặp lỗi

| Lỗi | Hành động |
|---|---|
| HTTP 401 | `status=invalid`, `health=0`, log critical |
| HTTP 403 (auth) | `status=invalid` |
| HTTP 429 + Retry-After | `status=cooling`, `cooldown_until=NOW()+Retry-After` |
| HTTP 429 không Retry-After | `cooling 60s`, `health -10` |
| HTTP 5xx | `health -3`, retry sau 5s |
| Network timeout | `health -2` |
| Quota exhausted (provider response specific) | `status=exhausted`, `cooldown_until=next_day_utc` |
| Success | `health = min(100, health+1)` |

## 10.4 Proxy selection

Tương tự key pool nhưng scope khác:
- Filter theo `scope_json`: provider list, source list, model list.
- Bind cứng: nếu `key.proxy_id` set → dùng đúng proxy đó (1-1 binding).
- Policy `route.proxy_policy`:
  - `disabled` → không proxy.
  - `auto` → dùng nếu pool có proxy healthy match scope, không thì direct.
  - `required` → bắt buộc, nếu không có proxy healthy → reschedule.

## 10.5 Proxy health update

| Sự kiện | Health delta |
|---|---|
| Connect fail | -10, cooling 60s |
| Timeout | -5 |
| 407 Proxy auth fail | -50, mark dead |
| HTTP 200 target | +1 (cap 100) |
| 429 từ target | không trừ proxy (đổ lỗi key) |
| 403 từ target nhiều liên tiếp | -3 (có thể IP bị target ban) |

## 10.6 HttpClient abstraction

```php
namespace OziCrawler\Routing;

interface HttpClient {
    public function request(HttpRequest $req, ?Proxy $proxy, ?ProviderKey $key): HttpResponse;
}
```

Implementation `WpHttpClient`:
- Dùng `wp_remote_request` nhưng inject proxy per-request qua filter `http_request_args`.
- Truyền `sslverify`, `timeout`, `httpversion='1.1'`, `redirection`.
- Cho phép bypass proxy global (`WP_PROXY_HOST`) khi plugin có pool riêng.

Tip dev: filter `pre_http_request` cho phép short-circuit. Plugin **không** abuse filter này global, chỉ wrap khi gọi qua HttpClient interface.

## 10.7 Round robin vs weighted

- Default: **weighted random** theo score (mục 10.2).
- Optional: chế độ `round_robin_per_minute` (FIFO theo `last_used_at`). Cho user prefer fairness.
- Config global: `ozc_key_pool_strategy ∈ {weighted, round_robin}`.

## 10.8 Concurrency safety

- Race condition khi nhiều worker pick cùng 1 key:
  - Update `last_used_at` với `WHERE id=? AND last_used_at = :prev_last_used`. Nếu affected=0 → re-pick.
- Counter increment: dùng `INSERT ... ON DUPLICATE KEY UPDATE counter = counter + 1`.

## 10.9 Manual override

Admin UI cho phép:
- Test key (gọi 1 request `/models` hoặc 1 simple JSON call).
- Reset cooldown.
- Force disable / enable.
- Force health = 100.
- Hiển thị: provider, fingerprint (8 ký tự cuối), status, health, usage hôm nay, last error.

## 10.10 Mã hoá lưu key/proxy creds

- Khi save: encrypt AES-256-GCM với `OZC_ENCRYPTION_KEY`.
- Khi load vào memory cho request: decrypt trong service layer, KHÔNG truyền plaintext ra ngoài.
- Logging: KHÔNG bao giờ log plaintext key. Chỉ log fingerprint.
- Khi export config: option `include_secrets` (default false). Nếu true → export cipher + buộc nhập key giải mã.

## 10.11 Endpoint test

```
POST /wp-json/ozicrawler/v1/keys/{id}/test
POST /wp-json/ozicrawler/v1/proxies/{id}/test
```

Test key: gọi 1 trong:
- OpenAI-compat: `GET /v1/models` hoặc 1 short chat completion.
- Gemini: `POST /v1beta/models/{model}:generateContent` với prompt 'ping'.
- Anthropic: `POST /v1/messages` 1 short.

Test proxy: thực hiện `GET https://httpbin.org/ip` qua proxy → so sánh IP trả về.

## 10.12 Khi pool cạn

Nếu KeyPool::acquire trả NULL:
- Log `router.no_key_available`.
- Reschedule rewrite job thêm delay (exponential, base 60s).
- Sau N=5 lần không pick được → mark draft `failed` với code `no_key_available`.
