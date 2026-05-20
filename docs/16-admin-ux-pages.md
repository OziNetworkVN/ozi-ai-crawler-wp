# 16 — Admin UX & Pages

## 16.1 Menu structure

```
OziCrawler (top-level, icon: dashicons-rss)
├── Dashboard
├── Sources
├── Extraction Lab
├── Mapping Rules
├── AI Profiles
│   ├── Prompt Profiles
│   ├── Model Profiles
│   └── Route Rules
├── Keys & Proxies
│   ├── API Keys
│   └── Proxies
├── Queue & Logs
│   ├── Queue
│   ├── Drafts
│   ├── Logs
│   └── Audit
├── Publishing
├── Media
├── Settings
└── Maintenance
```

Capability: `manage_ozicrawler`. Plugin auto-grant cho role `administrator` khi activate.

## 16.2 Dashboard

Widgets:
- **Health**: active source/key/proxy, unhealthy count.
- **Today stats**: crawled / rewritten / published.
- **24h chart**: bar chart theo hour cho 3 metric.
- **Queue snapshot**: pending/running/failed/blocked.
- **Recent errors**: 10 entries level=error,critical 24h.
- **Storage**: total media bytes, savings vs original.

## 16.3 Sources page

### List view (table)
Columns: Name | Adapter | Status | Health | Next run | Last items | Actions.

Filter: status, adapter, search.

Row actions: Edit, Run now, Pause, Test, Delete, View runs.

### Edit view (tabs)
- **General**: name, adapter, status, crawl_interval.
- **Adapter Config**: form theo schema adapter (generic_list/single hoặc custom adapter render UI).
- **Mapping**: form builder cho mapping rules.
- **Transforms**: pipeline per field.
- **Schedule**: interval, active hours, max items per run.
- **Rate Caps**: override CPM/CPH/CPD.
- **Routing**: default prompt + model profile (nếu không match route rule).
- **Advanced**: respect_robots toggle, custom UA, custom headers.

### Test button
Inline mini Extraction Lab — fetch 1 URL test, hiện extracted fields.

## 16.4 Extraction Lab page

Standalone, không gắn cứng vào source. UI:
- Input URL.
- Mode (list / single).
- Adapter type selector.
- JSON config editor (CodeMirror, hỗ trợ syntax highlight + validate JSON).
- "Fetch & Test" button.
- 2 panel kết quả:
  - **Raw HTML** (truncate, expandable).
  - **Extracted** (field name + value sau transform + match count).
- "Save as Source..." button (mở modal chọn name/save).
- "Save as Adapter Template..." (lưu vào `ozc_adapters`).

## 16.5 Prompt Profiles page

List + Edit.

Edit view:
- Name, description.
- System prompt (CodeMirror, plain text).
- User prompt template (CodeMirror).
- Output JSON Schema (CodeMirror JSON).
- Variables (JSON editor).
- "Validate Schema" button.
- "Try Run" panel:
  - Chọn 1 normalized item bất kỳ (autocomplete by title) hoặc paste JSON.
  - Chọn model profile.
  - Run → show raw response + validate + parsed.

Versions list bên panel phải, nút Restore.

## 16.6 Model Profiles page

List + Edit.

Edit:
- Provider radio (openai_compat / gemini / anthropic / custom).
- Endpoint (auto-fill suggestion theo provider).
- Model (text input, hint dropdown từ provider list).
- Params JSON.
- supports_json_mode toggle.
- Timeout seconds.
- Custom headers (key/value).
- "Test Model" button (gọi `/models` hoặc ping).

## 16.7 Route Rules page

List có drag-drop reorder priority.

Edit:
- Match conditions (form: source multi-select, category multi, language multi, URL pattern regex).
- Prompt profile select.
- Model profile select.
- Fallback model profile select.
- Key pool filter (tags multi).
- Proxy policy radio.

## 16.8 API Keys page

List:
- Label | Provider | Fingerprint | Status | Health | Used today | Last error | Cooldown until | Actions.

Actions: Test, Reset cooldown, Disable, Edit, Delete.

Edit:
- Label.
- Provider (radio).
- Endpoint override.
- API key (password field, encrypt on save).
- Scope models (multi).
- Rate caps override JSON.
- Bind proxy (select).
- Notes.

Bulk import: paste CSV `label,provider,key,endpoint`.

## 16.9 Proxies page

Tương tự API Keys.

Bulk import format: `host:port:user:pass` mỗi dòng, hoặc `protocol://user:pass@host:port`.

Test button: gọi `https://httpbin.org/ip` qua proxy, show IP.

## 16.10 Queue page

Tab:
- **Crawl runs** (`ozc_runs`).
- **Rewrite jobs** (`ozc_rewrite_jobs`).
- **Publish jobs** (`ozc_publish_jobs`).
- **Media jobs** (`ozc_media_jobs`).

Filter status. Bulk actions: requeue, abandon.

## 16.11 Drafts page

List drafts theo state. Click vào → detail:
- Normalized JSON.
- Rewritten JSON (nếu có).
- Diff side-by-side.
- Actions: Re-rewrite, Approve & publish, Reschedule, Abandon.

Special: **Manual review queue** = filter `state=rewritten` khi moderation_mode=manual.

## 16.12 Logs page

Filter (channel, level, source_id, draft_id, date range).
Search event/message substring.
Table 50/page.
Detail modal show context_json đầy đủ.
Export CSV.

## 16.13 Publishing page

- Mode selector (slots / rate).
- Slots editor.
- Rate config (max_per_day, max_per_hour, min_gap, active_hours).
- Toggle `publish_paused`.
- Toggle `enable_publish_limit`.
- SEO alias toggles.
- Inject head meta toggle (kèm preview).
- Default post type / author.

## 16.14 Media page

- WebP toggle + quality slider.
- max_dimension.
- keep_original toggle.
- disable_intermediate_sizes toggle.
- disable_big_image_threshold toggle.
- kept_sizes multi-select.
- pHash toggle.
- Stats panel (total files, total bytes, savings).

## 16.15 Settings page

- Encryption key (read-only fingerprint).
- Capability mapping (which roles can manage).
- Concurrency (Action Scheduler tuning).
- Dev mode toggle.
- Debug log toggle.
- Uninstall purge toggle.
- Import/Export config JSON.

## 16.16 Maintenance page

- Retention sliders cho từng table.
- "Run cleanup now" button.
- "Reset stuck jobs" button.
- "Recompute counters" button.
- "Recompute source health" button.
- "Vacuum orphan files" button.

## 16.17 UI tech stack

- Backend admin: vanilla PHP render + WP standard markup.
- JS interactive: **Alpine.js** (tiny) hoặc vanilla.
- Code editor: **CodeMirror 5** (đã có trong WP core qua `wp_enqueue_code_editor`).
- Charts: **Chart.js** (bundle).
- KHÔNG dùng React/Vue full SPA.

Enqueue:
```php
wp_enqueue_code_editor(['type' => 'application/json']);
wp_enqueue_script('ozc-admin', ..., ['jquery','wp-i18n']);
wp_enqueue_style('ozc-admin', ...);
```

## 16.18 First-run Onboarding Wizard

Trigger: khi `get_option('ozc_onboarding_completed') !== '1'` và user có cap `manage_ozicrawler`. Show redirect modal/banner trên mọi admin page của plugin.

### 16.18.1 Steps

```
Step 1 — Welcome & Legal
  • Tóm tắt plugin làm gì (crawl + AI rewrite + publish).
  • Cảnh báo trách nhiệm copyright/DMCA.
  • Checkbox "Tôi hiểu plugin chỉ là công cụ, tôi chịu trách nhiệm pháp lý với nội dung crawl & publish".
  • Bấm Accept → lưu option ozc_legal_accepted_at = now(), user_id.
  • KHÔNG accept → không cho qua step 2.

Step 2 — Encryption key check
  • Plugin check defined('OZC_ENCRYPTION_KEY').
  • Nếu OK → tick xanh, next.
  • Nếu thiếu → hiện 1 đoạn define('OZC_ENCRYPTION_KEY', '<base64>') sinh sẵn,
    nút Copy, hướng dẫn paste vào wp-config.php, nút "Tôi đã paste → reload check".

Step 3 — Add first API key
  • Form mini: label, provider (radio openai_compat default), endpoint (autofill),
    API key (password). Save + auto Test.
  • Skip được nhưng cảnh báo "không có key thì pipeline AI không chạy".

Step 4 — Add first source (optional)
  • Link tới Sources → New với template generic_single đã prefilled URL ví dụ.
  • Hoặc Skip.

Step 5 — Done
  • Lưu ozc_onboarding_completed = '1'.
  • Banner xanh: "Sẵn sàng. Vào Dashboard để xem health."
```

### 16.18.2 Reset wizard

Settings page có nút **"Replay onboarding"** → xoá `ozc_onboarding_completed`, redirect step 1.

### 16.18.3 Seed data ship sẵn

Khi activate plugin (lần đầu, check `ozc_seed_done`):
- Insert 6 prompt profiles built-in (xem `09-prompt-and-model-profiles.md` §9.2.4).
- KHÔNG insert source/key/proxy mẫu (vì có credential).
- Set `ozc_seed_done = '1'`.

## 16.19 Compliance banner persistent

Sau khi accept legal, vẫn giữ 1 footer note nhỏ trên các page nhạy cảm (Sources, Drafts, Publishing):
> "Plugin chỉ là công cụ tự động. Trách nhiệm copyright thuộc về bạn. Tham khảo robots.txt và license của nguồn trước khi crawl."

## 16.20 Accessibility & i18n

- All strings qua `__('...', 'ozicrawler')`.
- ARIA label cho icon button.
- Keyboard navigation cho table.
- Color contrast WCAG AA.
