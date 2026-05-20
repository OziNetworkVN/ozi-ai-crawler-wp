# 25 — Acceptance Criteria

> Đây là checklist nghiệm thu phase MVP. Dev agent code xong phải đáp ứng 100% mục bắt buộc (★).

## 25.1 Functional

### Sources & Crawl
- ★ Tạo source với generic_list, generic_single thành công.
- ★ Test fetch trong Extraction Lab trả về extracted fields.
- ★ Cron heartbeat enqueue crawl job đúng theo `next_run_at`.
- ★ Crawl 50 URL liên tiếp không tràn memory > 256MB.
- ★ Crawl gặp 429 → cooldown đúng theo Retry-After.
- ★ Crawl gặp 403 anti-bot → tự đổi proxy + UA.
- ★ Selector miss → log `extract.parse_empty`, health source giảm.
- ★ Source unhealthy auto pause khi health < 20.

### Mapping & Dedupe
- ★ NormalizedItem validate fail → drop item, log đúng code.
- ★ URL canonical strip utm_*, fbclid → 2 URL khác utm cùng article = 1 record.
- ★ Content hash exact trùng → drop (log `dedupe.duplicate_content_exact`).
- ★ Simhash distance ≤ 3 → drop (log `dedupe.duplicate_content_near`).
- ★ Image hash trùng → reuse attachment.

### AI Rewrite
- ★ Prompt template render với `{{title}}`, `{{content}}` chính xác.
- ★ Output JSON parse OK → validate schema strict.
- ★ Invalid JSON → retry 2 lần với reminder prompt.
- ★ Fail tiếp → fallback model nếu có.
- ★ AI 401/403 → mark key invalid, retry với key khác.
- ★ AI 429 + Retry-After → cool key, retry key khác.
- ★ Provider OpenAI-compat hoạt động với OpenRouter + Groq + DeepSeek + native OpenAI.

### Key & Proxy
- ★ Key save → encrypted at rest (cipher khác mỗi save).
- ★ Test key endpoint trả status OK với key thực.
- ★ Pool acquire ưu tiên key health cao + ít dùng.
- ★ Cooldown expire tự về active.
- ★ Proxy `httpbin.org/ip` test trả IP khác local.
- ★ Proxy connect fail → mark dead.

### Rate Limit
- ★ Counter minute/hour/day update đúng.
- ★ Vượt CPM system → block, reschedule sau `retry_after`.
- ★ Toggle off enable_*_limit → bypass nhưng vẫn ghi counter.
- ★ Source override caps áp dụng (min với system).

### Publish
- ★ Draft `rewritten` → enqueue publish theo schedule strategy.
- ★ Rate mode max_per_day = 10 → ngày đó chỉ ra 10 bài.
- ★ Slot mode 3 slot/ngày → đúng giờ ± 5 phút.
- ★ `publish_paused = true` → tất cả publish reschedule.
- ★ JSON `metadata.categories` → tạo cat WP nếu chưa có.
- ★ JSON `seo.*` ghi vào `_ozc_*` meta keys.
- ★ Yoast alias toggle ON → ghi cả `_yoast_wpseo_*`.
- ★ Featured image set đúng từ media_job role=featured.
- ★ Inline `<img src=>` thay URL gốc thành attachment URL.

### Media
- ★ Download ảnh → sha256 dedupe đúng.
- ★ Convert WebP → file `.webp` xuất hiện trong uploads/ozicrawler.
- ★ `disable_intermediate_sizes=true` → KHÔNG sinh `-150x150`, `-300x300`,...
- ★ `disable_big_image_threshold=true` → KHÔNG sinh `-scaled` cho ảnh > 2560px.
- ★ Animated GIF không convert (nếu `respect_animated_gif=true`).
- ★ Trùng ảnh giữa 2 bài → 1 attachment.

### Logs & Cleanup
- ★ Log debug/info/error ghi đúng channel.
- ★ Cleanup daily xoá log theo retention.
- ★ Stuck job (running > 10 phút) reset queued.
- ★ Audit ghi diff khi edit prompt profile.

### Admin UX
- ★ Tất cả page render < 1s khi DB có 10k log/job.
- ★ Form save có nonce + capability check.
- ★ CodeMirror JSON validate live.
- ★ Dashboard chart 24h hiển thị đúng.

### Security
- ★ Capability `manage_ozicrawler` required mọi endpoint.
- ★ Nonce verify pass/fail đúng.
- ★ SSRF: URL `http://127.0.0.1` → bị block.
- ★ SSRF: host public nhưng A-record trỏ `10.x` → bị block (any-private rule).
- ★ SSRF DNS rebinding: host trả IP public lần resolve đầu, fetch vẫn dùng IP đã pin (không re-resolve).
- ★ SSRF redirect chain: 302 → `http://127.0.0.1` → bị block ở bước redirect.
- ★ Plaintext key KHÔNG xuất hiện trong log/audit/export.
- ★ Sanitize input, escape output đúng nơi.
- ★ **Encryption key force-define**: khi thiếu `OZC_ENCRYPTION_KEY` trong wp-config → tab Keys/Proxies disabled + banner đỏ + REST `/keys/*` trả 503 `ozc_encryption_key_missing`. KHÔNG fallback DB.
- ★ Media sub-sizes filter: upload thủ công ảnh user khi pipeline đang sideload concurrent → ảnh user vẫn sinh đầy đủ sub-sizes (context flag scoped đúng).

### Onboarding & Compliance
- ★ Fresh activate → wizard hiển thị, không cho qua khi chưa tick legal accept.
- ★ Sau accept → `ozc_legal_accepted_at` ghi với user_id.
- ★ Wizard step 2: thiếu `OZC_ENCRYPTION_KEY` → hiển thị define snippet copy-paste; user reload → check pass.
- ★ Sau onboarding → `ozc_onboarding_completed = '1'`; replay được qua Settings.
- ★ Seed: 6 prompt profiles built-in xuất hiện trong list sau activate đầu tiên.

## 25.2 Non-functional

- ★ PHP 8.1 chạy không warning.
- ★ WP 6.2 → 6.6 compat (test).
- ★ Multilingual (vi/en) i18n string đầy đủ.
- ★ Plugin activate → deactivate → activate không lỗi schema.
- ★ Uninstall với `ozc_uninstall_purge=true` → xoá sạch.
- ★ Uninstall với toggle false → giữ data.

## 25.3 Performance

- ★ Admin page p95 < 800ms với 100k log.
- ★ Lab fetch test < 10s typical.
- ★ Single rewrite job p95 < 60s.
- ★ Cleanup daily < 10 phút.

## 25.4 Reliability

- ★ Run liên tục 7 ngày, không downtime queue.
- ★ Disconnect provider → recover khi reconnect (key cool → active).
- ★ DB lock fail → retry 1 lần, không crash.

## 25.5 Documentation deliverable

- ★ README.md plugin (basic install).
- ★ docs/ folder với spec pack này.
- ★ CHANGELOG.md.
- ★ Sample config JSON (export 1 source mẫu).

## 25.6 Test deliverable

- ★ Unit test coverage ≥ 60% cho Service/Transform/Dedupe.
- ★ Integration test: full crawl → publish flow (1 nguồn mock).
- ★ Manual QA checklist (file MD).

## 25.7 Sanity check trước release

```
[ ] Composer install --no-dev (vendor zip)
[ ] PHPStan level 6 pass
[ ] PHPCS WPCS pass (template files)
[ ] Migration up + down test
[ ] Activate trên fresh WP install
[ ] Activate trên WP có data cũ (test idempotent)
[ ] Plugin file size < 5MB unzipped (without vendor reasonable)
[ ] Plugin file size < 15MB với vendor (Action Scheduler + opis/json-schema)
[ ] License header + GPLv2+ note
```
