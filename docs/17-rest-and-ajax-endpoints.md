# 17 — REST & AJAX Endpoints

## 17.1 Namespace

`ozicrawler/v1`

Auth: `current_user_can('manage_ozicrawler')` + nonce (REST: `X-WP-Nonce`).

Output: JSON. Error: `WP_Error` → REST chuẩn.

## 17.2 Endpoint list

### 17.2.1 Sources
- `GET    /sources` — list (filter, paginate).
- `POST   /sources` — create.
- `GET    /sources/{id}`
- `PUT    /sources/{id}`
- `DELETE /sources/{id}`
- `POST   /sources/{id}/run` — enqueue crawl now.
- `POST   /sources/{id}/pause`
- `POST   /sources/{id}/resume`
- `GET    /sources/{id}/runs` — runs of this source.
- `GET    /sources/{id}/versions`
- `POST   /sources/{id}/restore-version/{versionId}`

### 17.2.2 Extraction Lab
- `POST /lab/test`
  ```json
  {
    "url": "https://...",
    "mode": "list|single",
    "adapter": "generic_list",
    "config": { ... }
  }
  ```
  Response: `{ raw_html_snippet, extracted_fields, miss_selectors[], duration_ms }`

- `POST /lab/save-source` — convert test into source.

### 17.2.3 Adapters
- `GET /adapters` — list registered adapters (built-in + custom via filter).
- `GET /adapters/{id}/schema` — JSON Schema cho config form.

### 17.2.4 Drafts
- `GET    /drafts` — filter by state.
- `GET    /drafts/{id}`
- `POST   /drafts/{id}/rewrite` — force re-rewrite.
- `POST   /drafts/{id}/approve` — manual approve → publish.
- `POST   /drafts/{id}/abandon`
- `POST   /drafts/{id}/reschedule`
  ```json
  { "scheduled_at": "2026-06-01T07:00:00Z" }
  ```

### 17.2.5 Prompt Profiles
- `GET    /prompts`
- `POST   /prompts`
- `GET    /prompts/{id}`
- `PUT    /prompts/{id}`
- `DELETE /prompts/{id}`
- `POST   /prompts/{id}/try`
  ```json
  { "normalized_id": 123, "model_profile_id": 5 }
  ```

### 17.2.6 Model Profiles
- `GET    /models`
- `POST   /models`
- `GET    /models/{id}`
- `PUT    /models/{id}`
- `DELETE /models/{id}`
- `POST   /models/{id}/test`

### 17.2.7 Route Rules
- `GET    /routes`
- `POST   /routes`
- `PUT    /routes/{id}`
- `DELETE /routes/{id}`
- `POST   /routes/reorder` — body: ordered id list.

### 17.2.8 Keys
- `GET    /keys`
- `POST   /keys`
- `PUT    /keys/{id}`
- `DELETE /keys/{id}`
- `POST   /keys/{id}/test`
- `POST   /keys/{id}/reset-cooldown`
- `POST   /keys/bulk-import`

### 17.2.9 Proxies
- `GET    /proxies`
- `POST   /proxies`
- `PUT    /proxies/{id}`
- `DELETE /proxies/{id}`
- `POST   /proxies/{id}/test`
- `POST   /proxies/bulk-import`

### 17.2.10 Queue
- `GET /queue/summary` — counts.
- `GET /queue/jobs` — list (filter by kind, status).
- `POST /queue/jobs/{kind}/{id}/requeue`
- `POST /queue/jobs/{kind}/{id}/abandon`

### 17.2.11 Logs
- `GET /logs` — filter (channel, level, source_id, draft_id, date range, paginate).
- `GET /logs/{id}` — detail.
- `GET /logs/export.csv` — stream CSV (cap 10k row).

### 17.2.12 Stats
- `GET /stats/today`
- `GET /stats/24h` — bucketed by hour.
- `GET /stats/7d`

### 17.2.13 Health
- `GET /health` — public-ish but auth required.

### 17.2.14 Settings
- `GET /settings`
- `PUT /settings`

### 17.2.15 Maintenance
- `POST /maintenance/cleanup`
- `POST /maintenance/reset-stuck`
- `POST /maintenance/recompute-counters`
- `POST /maintenance/recompute-health`
- `POST /maintenance/vacuum-orphan-files`

## 17.3 Pagination

Standard:
```
?page=1&per_page=20
Response headers:
  X-WP-Total: 1234
  X-WP-TotalPages: 62
```

## 17.4 Error format

```json
{
  "code": "ozc_invalid_config",
  "message": "List selector is required",
  "data": { "status": 422, "field": "list_item_selector" }
}
```

Error code prefix: `ozc_`.

## 17.5 Schema registration

Mỗi endpoint phải khai báo `args` schema để WP validate input.

```php
register_rest_route('ozicrawler/v1', '/sources', [
    'methods' => 'POST',
    'permission_callback' => fn() => current_user_can('manage_ozicrawler'),
    'callback' => [SourceController::class, 'create'],
    'args' => [
        'name' => ['type'=>'string','required'=>true],
        'slug' => ['type'=>'string','required'=>true],
        'adapter_id' => ['type'=>'string','required'=>true],
        'config_json' => ['type'=>'object','required'=>true],
    ],
]);
```

## 17.6 AJAX vs REST

- **REST** cho CRUD chính.
- **AJAX (admin-ajax.php)** chỉ dùng cho:
  - Heartbeat queue counter update (poll mỗi 30s ở dashboard).
  - Lab fetch test nếu prefer (vẫn dùng REST cũng được).

Action name: `ozc_ajax_{action}`, nonce key `ozc_admin_nonce`.

## 17.7 Rate limit cho REST

Endpoint heavy (`/lab/test`, `/prompts/{id}/try`, `/keys/{id}/test`): áp dụng simple per-user rate limit (token bucket) trong service layer, không qua `ozc_rate_counters` chính (tránh nhiễu).

## 17.8 OpenAPI spec

Phase 2: generate `openapi.json` mô tả full endpoint. Phase 1 chỉ cần spec markdown này.
