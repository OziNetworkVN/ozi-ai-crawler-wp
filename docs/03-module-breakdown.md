# 03 — Module Breakdown

Mỗi module = 1 bounded context. Mỗi module có: **Service**, **Repository**, **Domain models/DTO**, **Job handler**, **Admin controller** (nếu có UI).

## 3.1 Source Module

**Trách nhiệm**: quản lý nguồn crawl (CRUD), adapter binding, lịch crawl, healthcheck source.

**Service**:
- `SourceService::create($data)`
- `SourceService::update($id, $data)`
- `SourceService::delete($id)`
- `SourceService::list($filter)`
- `SourceService::scheduleNextRun($sourceId)`
- `SourceService::markUnhealthy($sourceId, $reason)`

**Job**:
- `Job\CrawlRunJob` — fetch list, enqueue extract_item.

**DTO**: `Source`, `SourceConfig`, `CrawlRunResult`.

## 3.2 Extraction Module (Adapter + Lab)

**Trách nhiệm**: HTTP fetch + parse HTML theo adapter class hoặc selector config thủ công.

**Service**:
- `ExtractionService::fetchHtml($url, $opts)`
- `ExtractionService::extractList($html, $listSelector, $itemSelector)`
- `ExtractionService::extractSingle($html, $fieldsConfig)`
- `ExtractionService::testSelector($url, $config)` — phục vụ Extraction Lab.

**Adapter interface**:
```php
interface SourceAdapter {
    public function id(): string;            // unique
    public function modes(): array;          // ['taxonomy_list','single','detail']
    public function fetchList(SourceConfig $cfg, int $page = 1): array;
    public function fetchDetail(string $url, SourceConfig $cfg): RawItem;
    public function selectors(): SelectorMap; // optional default
}
```

**Adapter loading**: register qua filter `ozc_register_adapter`. Plugin nội bộ ship sẵn 2 adapter generic: `GenericListAdapter`, `GenericSingleAdapter` đọc config từ DB.

## 3.3 Mapping & Normalization Module

**Trách nhiệm**: chuyển raw → schema chuẩn.

**Schema chuẩn nội bộ** (`NormalizedItem`):
```json
{
  "source_url": "string (canonical)",
  "title": "string",
  "slug_seed": "string",
  "excerpt": "string|null",
  "content_html": "string",
  "content_text": "string",
  "author": "string|null",
  "published_at": "ISO8601|null",
  "categories": ["string"],
  "tags": ["string"],
  "images": [{ "url": "string", "alt": "string|null", "role": "featured|inline|gallery" }],
  "extra": { "...": "..." }
}
```

**Service**:
- `MappingService::apply($rawItem, $mappingConfig): NormalizedItem`
- `MappingService::transform($value, $transformList)` — pipeline transform: trim, strip_tags whitelist, regex_replace, absolute_url, prepend, append, html_purify, max_length, decode_entities, slugify.

## 3.4 Draft Module

**Trách nhiệm**: quản lý draft nội bộ (KHÔNG phải `wp_posts`).

States của Draft:
```
new → enqueued_rewrite → rewriting → rewritten → enqueued_publish → publishing → published
                                             ↘ failed → retry|abandoned
```

**Service**:
- `DraftService::createFromNormalized($normalized, $sourceId)`
- `DraftService::transition($draftId, $newState, $context)`
- `DraftService::getForRewrite($draftId)`
- `DraftService::getForPublish($draftId)`

## 3.5 Rewrite Module

**Trách nhiệm**: AI rewrite theo prompt + model + route + key/proxy.

Chi tiết: xem `08-ai-rewrite-engine.md` + `09-prompt-and-model-profiles.md`.

## 3.6 Publishing Module

**Trách nhiệm**: tạo `wp_posts` từ draft đã rewrite, theo lịch drip.

Chi tiết: xem `13-publishing-pipeline.md`.

## 3.7 Media Module

**Trách nhiệm**: download ảnh, dedupe theo hash, convert WebP, sideload, attach featured/inline/gallery.

Chi tiết: xem `14-media-pipeline.md`.

## 3.8 Routing Module (Key Pool + Proxy Pool + Rate Limiter)

**Trách nhiệm**: 
- Chọn API key tốt nhất theo policy.
- Chọn proxy bind theo key/provider/source.
- Check rate limit nhiều tầng trước khi cho request đi.

Chi tiết: xem `10-api-keys-and-proxy-rotation.md` + `12-rate-limit-and-quota.md`.

## 3.9 Dedupe Module

**Trách nhiệm**: 4 tầng dedupe.

Chi tiết: xem `21-dedupe-and-canonical.md`.

## 3.10 Observability Module

**Trách nhiệm**: log structured, audit, health metric, cleanup.

Chi tiết: xem `15-logging-and-cleanup.md`.

## 3.11 Bảng map Requirement → Module

| Yêu cầu user | Module phụ trách |
|---|---|
| Adapter nguồn build trong code | Extraction (Adapter interface) |
| Admin nhập taxonomy/list + single + class selector + test fetch | Extraction (Lab UI) + Mapping |
| Mapping dữ liệu | Mapping |
| Draft trước rewrite | Draft |
| Quản lý prompt profile | Rewrite |
| Quản lý model profile | Rewrite |
| Quản lý API key + proxy | Routing |
| Proxy roll API key, tận dụng free key | Routing |
| Hẹn lịch publish drip | Publishing |
| Rate limit crawl/rewrite/publish (CPM/CPH/CPD) | Routing (Limiter) |
| Bật/tắt publish limit | Publishing + Settings |
| Download + WebP + disable sub-sizes | Media |
| Auto clean log crawl | Observability (Cleanup) |
| Output JSON strict cho SEO/social/metadata | Rewrite (Schema validator) + Publishing (Mapper) |
| Failure taxonomy + retry | Routing + Observability |
| Dedupe tối ưu nhất | Dedupe |
