# 04 — Database Schema

> Tất cả bảng dùng prefix `{$wpdb->prefix}ozc_`. Engine: `InnoDB`. Charset: `utf8mb4`. Collation: `utf8mb4_unicode_520_ci` (fallback `utf8mb4_unicode_ci`).

## 4.1 Nguyên tắc thiết kế

- Mỗi bảng có `id BIGINT UNSIGNED AUTO_INCREMENT`, `created_at`, `updated_at` (DATETIME, default CURRENT_TIMESTAMP).
- Cột JSON dùng `LONGTEXT` (lý do: tương thích MySQL 5.7 share host, và `wpdb` xử lý JSON type lằng nhằng). Khi MySQL 5.7.8+ thì cũng OK nhưng tránh phụ thuộc.
- Soft delete khi cần (`deleted_at DATETIME NULL`).
- Tất cả timestamp lưu UTC.
- API key, proxy credential **mã hoá at rest** bằng `OZC_ENCRYPTION_KEY` (**bắt buộc** define ở `wp-config.php` — xem `18-security-capability-nonce.md` §18.6. KHÔNG fallback vào DB).
- **Multisite-ready từ V1**: tất cả bảng "thuộc site" (sources, runs, items_raw, items_normalized, drafts, *_jobs, dedupe_hashes, rate_counters, logs, audit) có cột `blog_id INT UNSIGNED NULL` (NULL = single-site context hoặc global). Bảng "cấu hình dùng chung" (prompt_profiles, model_profiles, provider_keys, proxies, route_rules) **KHÔNG** có `blog_id` — share toàn network ở Phase 3.
- **Simhash 64-bit**: lưu dạng `CHAR(16)` hex string (không phải BIGINT UNSIGNED) để né edge case PHP int sign bit / wpdb cast. Hamming distance tính trong PHP qua `hex2bin` + popcount.

## 4.2 Danh sách bảng

| Bảng | Mục đích |
|---|---|
| `ozc_sources` | Nguồn crawl |
| `ozc_source_versions` | Snapshot version cấu hình source |
| `ozc_adapters` | Adapter custom config (selector thủ công) |
| `ozc_runs` | Mỗi lần crawl 1 source |
| `ozc_items_raw` | Snapshot HTML/field thô |
| `ozc_items_normalized` | Bản chuẩn hoá |
| `ozc_drafts` | Draft pipeline |
| `ozc_rewrite_jobs` | Job rewrite AI |
| `ozc_publish_jobs` | Job publish |
| `ozc_media_jobs` | Job xử lý media |
| `ozc_prompt_profiles` | Prompt profile |
| `ozc_model_profiles` | Model profile |
| `ozc_provider_keys` | API key pool |
| `ozc_proxies` | Proxy pool |
| `ozc_route_rules` | Routing rule |
| `ozc_dedupe_hashes` | Tất cả hash cho dedupe |
| `ozc_rate_counters` | Counters realtime cho limiter |
| `ozc_logs` | Log structured |
| `ozc_audit` | Audit user action |

## 4.3 DDL chi tiết

### 4.3.1 `ozc_sources`
```sql
CREATE TABLE `{$prefix}ozc_sources` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  blog_id INT UNSIGNED NULL,
  name VARCHAR(191) NOT NULL,
  slug VARCHAR(191) NOT NULL UNIQUE,
  adapter_id VARCHAR(64) NOT NULL,           -- 'generic_list' | 'generic_single' | custom
  config_json LONGTEXT NOT NULL,             -- url, list selector, single selectors, transforms, mapping
  status ENUM('active','paused','unhealthy','archived') NOT NULL DEFAULT 'paused',
  crawl_interval_seconds INT UNSIGNED NOT NULL DEFAULT 3600,
  rate_caps_json LONGTEXT NULL,              -- override CPM/CPH/CPD
  default_prompt_profile_id BIGINT UNSIGNED NULL,
  default_model_profile_id BIGINT UNSIGNED NULL,
  last_run_at DATETIME NULL,
  next_run_at DATETIME NULL,
  health_score TINYINT NOT NULL DEFAULT 100, -- 0..100
  last_error VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  KEY idx_status_next (status, next_run_at),
  KEY idx_adapter (adapter_id),
  KEY idx_blog (blog_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
```

### 4.3.2 `ozc_source_versions`
```sql
CREATE TABLE `{$prefix}ozc_source_versions` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  source_id BIGINT UNSIGNED NOT NULL,
  config_json LONGTEXT NOT NULL,
  changed_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_source (source_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 4.3.3 `ozc_runs`
```sql
CREATE TABLE `{$prefix}ozc_runs` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  blog_id INT UNSIGNED NULL,
  source_id BIGINT UNSIGNED NOT NULL,
  status ENUM('queued','running','done','failed','partial') NOT NULL DEFAULT 'queued',
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  items_found INT UNSIGNED NOT NULL DEFAULT 0,
  items_new INT UNSIGNED NOT NULL DEFAULT 0,
  items_duplicate INT UNSIGNED NOT NULL DEFAULT 0,
  items_error INT UNSIGNED NOT NULL DEFAULT 0,
  error_summary VARCHAR(500) NULL,
  context_json LONGTEXT NULL,                -- pagination state, proxy used, etc.
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_source_status (source_id, status, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 4.3.4 `ozc_items_raw`
```sql
CREATE TABLE `{$prefix}ozc_items_raw` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  blog_id INT UNSIGNED NULL,
  run_id BIGINT UNSIGNED NOT NULL,
  source_id BIGINT UNSIGNED NOT NULL,
  source_url TEXT NOT NULL,
  url_hash CHAR(40) NOT NULL,                -- sha1(canonical_url)
  raw_fields_json LONGTEXT NOT NULL,
  html_snapshot_path VARCHAR(500) NULL,      -- optional, đường dẫn file nếu lưu HTML
  fetched_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_run (run_id),
  KEY idx_source_url (source_id, url_hash),
  UNIQUE KEY uniq_source_urlhash (source_id, url_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 4.3.5 `ozc_items_normalized`
```sql
CREATE TABLE `{$prefix}ozc_items_normalized` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  blog_id INT UNSIGNED NULL,
  raw_id BIGINT UNSIGNED NOT NULL,
  source_id BIGINT UNSIGNED NOT NULL,
  source_url TEXT NOT NULL,
  url_hash CHAR(40) NOT NULL,
  title VARCHAR(500) NOT NULL,
  data_json LONGTEXT NOT NULL,               -- full NormalizedItem
  content_hash CHAR(64) NOT NULL,            -- sha256 normalized content
  simhash CHAR(16) NULL,                     -- 64-bit simhash hex string (16 hex chars)
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_url_hash (url_hash),
  KEY idx_content_hash (content_hash),
  KEY idx_simhash (simhash),
  KEY idx_blog (blog_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 4.3.6 `ozc_drafts`
```sql
CREATE TABLE `{$prefix}ozc_drafts` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  blog_id INT UNSIGNED NULL,
  normalized_id BIGINT UNSIGNED NOT NULL,
  source_id BIGINT UNSIGNED NOT NULL,
  state ENUM('new','enqueued_rewrite','rewriting','rewritten','enqueued_publish','publishing','published','failed','abandoned') NOT NULL DEFAULT 'new',
  state_context_json LONGTEXT NULL,
  rewritten_json LONGTEXT NULL,              -- JSON output từ AI sau validate
  rewritten_hash CHAR(64) NULL,
  rewritten_simhash CHAR(16) NULL,           -- hex 64-bit
  retry_count INT UNSIGNED NOT NULL DEFAULT 0,
  scheduled_publish_at DATETIME NULL,
  published_post_id BIGINT UNSIGNED NULL,
  last_error VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_state (state),
  KEY idx_schedule (scheduled_publish_at),
  KEY idx_source (source_id),
  KEY idx_norm (normalized_id),
  KEY idx_blog (blog_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 4.3.7 `ozc_rewrite_jobs`
```sql
CREATE TABLE `{$prefix}ozc_rewrite_jobs` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  blog_id INT UNSIGNED NULL,
  draft_id BIGINT UNSIGNED NOT NULL,
  route_rule_id BIGINT UNSIGNED NULL,
  prompt_profile_id BIGINT UNSIGNED NOT NULL,
  model_profile_id BIGINT UNSIGNED NOT NULL,
  key_id BIGINT UNSIGNED NULL,
  proxy_id BIGINT UNSIGNED NULL,
  status ENUM('queued','running','done','failed','retry') NOT NULL DEFAULT 'queued',
  attempt INT UNSIGNED NOT NULL DEFAULT 0,
  request_json LONGTEXT NULL,
  response_json LONGTEXT NULL,
  error_code VARCHAR(50) NULL,
  error_message VARCHAR(1000) NULL,
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_draft (draft_id),
  KEY idx_status (status, created_at),
  KEY idx_key (key_id),
  KEY idx_model (model_profile_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 4.3.8 `ozc_publish_jobs`
```sql
CREATE TABLE `{$prefix}ozc_publish_jobs` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  blog_id INT UNSIGNED NULL,
  draft_id BIGINT UNSIGNED NOT NULL,
  status ENUM('queued','running','done','failed','retry','blocked_by_quota') NOT NULL DEFAULT 'queued',
  attempt INT UNSIGNED NOT NULL DEFAULT 0,
  scheduled_at DATETIME NOT NULL,
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  post_id BIGINT UNSIGNED NULL,
  error_code VARCHAR(50) NULL,
  error_message VARCHAR(1000) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_status_scheduled (status, scheduled_at),
  KEY idx_draft (draft_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 4.3.9 `ozc_media_jobs`
```sql
CREATE TABLE `{$prefix}ozc_media_jobs` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  blog_id INT UNSIGNED NULL,
  draft_id BIGINT UNSIGNED NOT NULL,
  source_url TEXT NOT NULL,
  url_hash CHAR(40) NOT NULL,
  role ENUM('featured','inline','gallery') NOT NULL DEFAULT 'inline',
  status ENUM('queued','running','done','failed','duplicate') NOT NULL DEFAULT 'queued',
  attempt INT UNSIGNED NOT NULL DEFAULT 0,
  attachment_id BIGINT UNSIGNED NULL,
  image_hash CHAR(64) NULL,                  -- perceptual hash hoặc sha256 file
  bytes_original INT UNSIGNED NULL,
  bytes_webp INT UNSIGNED NULL,
  error_code VARCHAR(50) NULL,
  error_message VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_draft (draft_id),
  KEY idx_hash (image_hash),
  KEY idx_url_hash (url_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 4.3.10 `ozc_prompt_profiles`
```sql
CREATE TABLE `{$prefix}ozc_prompt_profiles` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(191) NOT NULL UNIQUE,
  description VARCHAR(500) NULL,
  system_prompt LONGTEXT NOT NULL,
  user_prompt_template LONGTEXT NOT NULL,    -- supports tokens: {{title}}, {{content}}, {{lang}}, {{tags}}, {{categories}}, ...
  output_json_schema LONGTEXT NOT NULL,      -- JSON schema strict, validated
  variables_json LONGTEXT NULL,              -- default vars
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 4.3.11 `ozc_model_profiles`
```sql
CREATE TABLE `{$prefix}ozc_model_profiles` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(191) NOT NULL UNIQUE,
  provider ENUM('openai_compat','gemini','anthropic','custom') NOT NULL,
  endpoint VARCHAR(255) NULL,                -- override, ví dụ OpenRouter / Groq / DeepSeek
  model VARCHAR(191) NOT NULL,
  params_json LONGTEXT NULL,                 -- temperature, top_p, max_tokens, response_format
  supports_json_mode TINYINT(1) NOT NULL DEFAULT 1,
  timeout_seconds INT UNSIGNED NOT NULL DEFAULT 60,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 4.3.12 `ozc_provider_keys`
```sql
CREATE TABLE `{$prefix}ozc_provider_keys` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  label VARCHAR(191) NOT NULL,
  provider ENUM('openai_compat','gemini','anthropic','custom') NOT NULL,
  endpoint VARCHAR(255) NULL,
  key_cipher TEXT NOT NULL,                  -- AES-256-GCM ciphertext base64
  key_iv VARCHAR(64) NOT NULL,
  key_tag VARCHAR(64) NOT NULL,
  key_fingerprint CHAR(16) NOT NULL,         -- hash 8 byte prefix để hiển thị
  status ENUM('active','cooling','exhausted','invalid','banned','disabled') NOT NULL DEFAULT 'active',
  health_score TINYINT NOT NULL DEFAULT 100,
  scope_models_json LONGTEXT NULL,           -- limit dùng cho model nào
  rate_caps_json LONGTEXT NULL,              -- CPM/CPH/CPD override
  cooldown_until DATETIME NULL,
  last_used_at DATETIME NULL,
  last_error_code VARCHAR(50) NULL,
  last_error_at DATETIME NULL,
  proxy_id BIGINT UNSIGNED NULL,             -- bind cứng nếu cần
  notes VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_provider_status (provider, status),
  KEY idx_cooldown (cooldown_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 4.3.13 `ozc_proxies`
```sql
CREATE TABLE `{$prefix}ozc_proxies` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  label VARCHAR(191) NOT NULL,
  type ENUM('http','https','socks5') NOT NULL DEFAULT 'http',
  host VARCHAR(191) NOT NULL,
  port INT UNSIGNED NOT NULL,
  username_cipher TEXT NULL,
  password_cipher TEXT NULL,
  iv VARCHAR(64) NULL,
  tag VARCHAR(64) NULL,
  status ENUM('active','cooling','dead','disabled') NOT NULL DEFAULT 'active',
  health_score TINYINT NOT NULL DEFAULT 100,
  cooldown_until DATETIME NULL,
  last_used_at DATETIME NULL,
  last_error_at DATETIME NULL,
  scope_json LONGTEXT NULL,                  -- gắn provider/model/source nào
  notes VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_status (status),
  KEY idx_cooldown (cooldown_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 4.3.14 `ozc_route_rules`
```sql
CREATE TABLE `{$prefix}ozc_route_rules` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(191) NOT NULL,
  priority INT NOT NULL DEFAULT 100,         -- nhỏ hơn = ưu tiên hơn
  match_json LONGTEXT NOT NULL,              -- {source_ids:[], categories:[], lang:'', source_url_pattern:''}
  prompt_profile_id BIGINT UNSIGNED NOT NULL,
  model_profile_id BIGINT UNSIGNED NOT NULL,
  fallback_model_profile_id BIGINT UNSIGNED NULL,
  key_pool_filter_json LONGTEXT NULL,
  proxy_policy ENUM('auto','required','disabled') NOT NULL DEFAULT 'auto',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_priority (priority, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 4.3.15 `ozc_dedupe_hashes`
```sql
CREATE TABLE `{$prefix}ozc_dedupe_hashes` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  blog_id INT UNSIGNED NULL,
  scope ENUM('url','content_pre','content_post','image') NOT NULL,
  hash CHAR(64) NOT NULL,
  simhash CHAR(16) NULL,                     -- hex 64-bit
  ref_table VARCHAR(64) NOT NULL,            -- ozc_items_normalized | ozc_drafts | ozc_media_jobs
  ref_id BIGINT UNSIGNED NOT NULL,
  source_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_scope_hash (scope, hash),
  KEY idx_simhash (scope, simhash),
  KEY idx_ref (ref_table, ref_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 4.3.16 `ozc_rate_counters`
```sql
CREATE TABLE `{$prefix}ozc_rate_counters` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  blog_id INT UNSIGNED NULL,
  scope ENUM('system','source','provider','model','key','publish') NOT NULL,
  scope_ref VARCHAR(100) NOT NULL,           -- ví dụ 'source:12', 'key:7', 'system'
  metric ENUM('crawl','rewrite','publish','request') NOT NULL,
  window_kind ENUM('minute','hour','day') NOT NULL,
  window_key CHAR(16) NOT NULL,              -- 'YYYYMMDDHHMM' cho minute, 'YYYYMMDDHH' cho hour, 'YYYYMMDD' cho day
  counter INT UNSIGNED NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_counter (scope, scope_ref, metric, window_kind, window_key),
  KEY idx_window (window_kind, window_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 4.3.17 `ozc_logs`
```sql
CREATE TABLE `{$prefix}ozc_logs` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  blog_id INT UNSIGNED NULL,
  level ENUM('debug','info','notice','warning','error','critical') NOT NULL DEFAULT 'info',
  channel VARCHAR(64) NOT NULL,              -- 'crawl','extract','rewrite','publish','media','router','dedupe','cron','admin'
  event VARCHAR(100) NOT NULL,               -- 'crawl.start','crawl.error','rewrite.json_invalid',...
  message VARCHAR(1000) NULL,
  context_json LONGTEXT NULL,
  source_id BIGINT UNSIGNED NULL,
  draft_id BIGINT UNSIGNED NULL,
  job_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_channel_time (channel, created_at),
  KEY idx_level_time (level, created_at),
  KEY idx_source (source_id, created_at),
  KEY idx_draft (draft_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 4.3.18 `ozc_audit`
```sql
CREATE TABLE `{$prefix}ozc_audit` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  blog_id INT UNSIGNED NULL,
  user_id BIGINT UNSIGNED NULL,
  action VARCHAR(100) NOT NULL,
  target VARCHAR(100) NULL,                  -- 'source:12','key:5'
  before_json LONGTEXT NULL,
  after_json LONGTEXT NULL,
  ip VARCHAR(64) NULL,
  user_agent VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_user (user_id, created_at),
  KEY idx_action (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

## 4.4 Encryption

- Khi save key/proxy credential:
  - `AES-256-GCM` với key = `OZC_ENCRYPTION_KEY` (32 bytes binary, base64 encoded trong wp-config).
  - Random IV 12 bytes mỗi record. Tag 16 bytes.
  - Lưu base64.
- Lúc decrypt chỉ trong service layer, **không** expose ra UI dạng plaintext sau khi đã save (chỉ hiện fingerprint).

## 4.5 Migration strategy

- Sử dụng `dbDelta()` của WordPress cho create/alter table.
- Mỗi version có `Migration\V0001`, `Migration\V0002`, ... đăng ký qua `MigrationRegistry`.
- Lưu version đã chạy vào `wp_options` key `ozc_db_version`.
- Lúc activate plugin: chạy migration pending. Lúc deactivate: KHÔNG drop table (để lại data).

## 4.6 Uninstall

- File `uninstall.php` đọc setting `ozc_uninstall_purge`.
- Nếu `true`: drop tất cả bảng `ozc_*`, xoá options, xoá uploads/ozicrawler.
- Mặc định `false` để tránh mất data ngoài ý muốn.
