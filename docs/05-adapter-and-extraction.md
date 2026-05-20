# 05 — Adapter & Extraction

## 5.1 Triết lý

User nhập selector thủ công, không auto. Plugin chỉ cần:
- Fetch HTML qua HttpClient (proxy/key aware).
- Parse DOM (Symfony DomCrawler nếu cần CSS selector; fallback `DOMDocument` + XPath).
- Test selector trong **Extraction Lab** trước khi save.

## 5.2 Adapter interface

```php
namespace OziCrawler\Source;

interface SourceAdapter {
    public function id(): string;
    public function label(): string;
    public function modes(): array; // ['list','single','detail']
    public function fetchList(SourceContext $ctx, int $page = 1): ListResult;
    public function fetchDetail(string $url, SourceContext $ctx): RawItem;
    public function defaultSelectors(): SelectorMap; // optional
}
```

- `SourceContext`: chứa source config + HttpClient (đã inject proxy/UA/headers).
- `ListResult`: `['urls' => string[], 'pagination' => ['next_page' => int|null]]`.
- `RawItem`: DTO chứa raw fields trước khi mapping.

## 5.3 Adapter ship sẵn

### 5.3.1 `GenericListAdapter`
Đọc config từ DB:
```json
{
  "list_url_pattern": "https://example.com/news/page/{page}",
  "list_item_selector": "article.post",
  "list_link_selector": "a.title",
  "pagination": { "max_pages": 5, "stop_when_seen": true }
}
```

### 5.3.2 `GenericSingleAdapter`
Lấy 1 URL → fetch detail.
```json
{
  "detail_selectors": {
    "title": "h1.entry-title",
    "content": "div.entry-content",
    "author": ".author",
    "published_at": "time[datetime]@datetime",
    "categories": ".cat a",
    "tags": ".tags a",
    "featured_image": "img.featured@src",
    "images_inline": "div.entry-content img@src"
  },
  "transforms": {
    "content": [
      { "op": "strip_selector", "value": ".ads, .related" },
      { "op": "absolute_url", "base": "{{source_base}}" },
      { "op": "html_purify" }
    ],
    "published_at": [
      { "op": "parse_date", "format": "auto" }
    ]
  }
}
```

### 5.3.3 Adapter custom code
Developer ship adapter class qua hook:
```php
add_filter('ozc_register_adapter', function($adapters) {
  $adapters['vnexpress'] = new VNExpressAdapter();
  return $adapters;
});
```

## 5.4 Selector syntax

- CSS selector chuẩn: `div.entry-content`, `article.post`, `.title a`.
- Lấy attribute: `selector@attr`. Ví dụ `img.featured@src`, `time@datetime`.
- Nếu cần text: không cần suffix (default text).
- Nhiều selector fallback: tách bằng `||`. Ví dụ `h1.title || h1`.

## 5.5 Transform pipeline

Mỗi field có thể có list transform chạy tuần tự:

| op | tham số | mục đích |
|---|---|---|
| `trim` | — | trim whitespace |
| `strip_tags` | allow | strip HTML, giữ tag whitelist |
| `strip_selector` | value (CSS) | xoá node theo selector trong HTML |
| `html_purify` | profile | sanitize HTML (allowlist tag/attr) |
| `absolute_url` | base | chuyển URL tương đối thành tuyệt đối |
| `regex_replace` | pattern, replace | regex |
| `prepend` / `append` | value | thêm chuỗi |
| `max_length` | n | cắt chuỗi |
| `decode_entities` | — | decode HTML entities |
| `slugify` | — | tạo slug |
| `parse_date` | format | parse ngày, default 'auto' |
| `split` | separator | split thành array |
| `unique` | — | unique array |
| `map_value` | mapping | đổi giá trị qua bảng map |
| `extract_attr` | attr | lấy attribute |
| `nl2br` / `br2nl` | — | normalize newline |

## 5.6 Extraction Lab (Admin UI)

**Mục tiêu**: cho user test selector trước khi save adapter config.

**UI flow**:
1. Input: URL test, mode (list/single), Adapter type.
2. Nhập selectors như JSON hoặc form builder.
3. Bấm **Fetch & Test**.
4. Backend gọi `ExtractionService::testSelector($url, $config)`.
5. Trả về preview:
   - Raw HTML snippet (collapsed).
   - Extracted fields với value sau transform.
   - Highlight selector miss.
6. Nút "Save as Source" hoặc "Save as Adapter Template".

**API endpoint**:
- `POST /wp-json/ozicrawler/v1/lab/test` (cap `manage_ozicrawler`, nonce).

**Performance**:
- Lab fetch chạy synchronous trong request admin (timeout 15s).
- KHÔNG ghi `ozc_items_raw` khi đang test.

## 5.7 HTTP fetch policy

- Wrap `wp_remote_request`:
  - timeout default 30s.
  - User-Agent rotate từ pool (config `ozc_user_agents`).
  - Headers default: `Accept`, `Accept-Language`, `Cache-Control: no-cache`.
  - Cookies optional (per-source).
- Proxy:
  - Source có thể bind proxy pool riêng.
  - Nếu fail → đổi proxy (xem `10-api-keys-and-proxy-rotation.md`).
- Compression: support `gzip`, `deflate`, `br`.
- Redirect: follow tối đa 5.
- robots.txt: optional toggle per source (`respect_robots`). Default OFF (user tự chịu trách nhiệm pháp lý — note rõ trong UI).

## 5.8 Pagination strategy

```json
{
  "pagination": {
    "kind": "url_pattern",  // 'url_pattern' | 'next_link' | 'load_more_api' | 'manual'
    "max_pages": 10,
    "stop_when_seen": true,
    "url_pattern": "https://example.com/page/{page}",
    "next_link_selector": "a.next-page@href"
  }
}
```

- `stop_when_seen=true`: nếu hơn 70% URL trong page đã từng crawl → dừng.

## 5.9 Anti-bot defenses (lite)

Plugin KHÔNG là anti-bot solver. Chỉ làm các thứ cơ bản:
- UA rotation.
- Random delay 500–3000ms giữa request cùng domain.
- Per-domain concurrency cap (config).
- Proxy retry khi gặp 403/429.

Nếu site dùng Cloudflare hard challenge, ghi log `crawl.blocked_cloudflare` và **mark adapter unhealthy** sau N lần. Để user chuyển headless service phase 2.

## 5.10 Healthcheck source

Health score (0..100) giảm khi:
- Liên tục `parse_empty` (mỗi lần -10).
- `http_403`/`http_429` (-5).
- `http_5xx` (-3).
- Timeout (-2).

Tăng khi: crawl thành công có item mới (+1, cap 100).

Khi `health_score < 20` → tự động `status = unhealthy`, ngừng schedule, log warning, gửi admin notice.
