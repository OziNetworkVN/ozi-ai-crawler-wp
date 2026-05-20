# 06 — Mapping & Normalization

## 6.1 Mục tiêu

Biến `RawItem` (raw fields từ adapter) thành `NormalizedItem` (schema chuẩn nội bộ) để pipe sang Draft → AI rewrite.

## 6.2 NormalizedItem schema

```json
{
  "source_url": "https://example.com/article-abc",
  "source_id": 12,
  "title": "Sample title",
  "slug_seed": "sample-title",
  "excerpt": "Short summary...",
  "content_html": "<p>...</p>",
  "content_text": "Plain text fallback",
  "language": "vi",
  "author": "John Doe",
  "published_at": "2026-05-19T08:00:00Z",
  "categories": ["Tech", "AI"],
  "tags": ["wordpress", "automation"],
  "images": [
    { "url": "https://...jpg", "alt": "alt text", "role": "featured" },
    { "url": "https://...jpg", "alt": null, "role": "inline" }
  ],
  "extra": {
    "canonical_url": "https://...",
    "original_id": "abc-123"
  }
}
```

## 6.3 Mapping config

Mỗi source có `mapping` block:

```json
{
  "title": { "from": "title" },
  "excerpt": { "from": "summary", "fallback_from": "content", "transforms": [{ "op": "max_length", "value": 200 }] },
  "content_html": { "from": "content" },
  "language": { "static": "vi" },
  "author": { "from": "author", "transforms": [{ "op": "trim" }] },
  "published_at": { "from": "date" },
  "categories": { "from": "categories" },
  "tags": { "from": "tags" },
  "images.featured": { "from": "featured_image" },
  "images.inline": { "from": "images_inline" }
}
```

## 6.4 Validation rules

- `title` required, max 500.
- `content_html` required, length > 200 chars (cấu hình được).
- `source_url` required, valid URL, canonical-normalized.
- `published_at` optional, parse được → ISO8601 UTC.
- `images[*].url` valid URL, scheme http/https.

Nếu fail required → log `extract.validation_failed`, không tạo draft.

## 6.5 Canonical URL normalization

Bắt buộc chuẩn hoá URL trước khi hash:
1. Lowercase scheme + host.
2. Strip default port (80/443).
3. Strip fragment `#`.
4. Strip query whitelist (giữ chỉ query có ý nghĩa, mặc định strip hết utm_*, fbclid, gclid, ref, ref_src).
5. Strip trailing slash trừ khi path là `/`.
6. Decode percent-encoding cho ký tự an toàn.

Output: `canonical_url`. `url_hash = sha1(canonical_url)`.

## 6.6 Content fingerprint

Sau khi normalize:
- `content_text` = strip_tags(content_html) + collapse whitespace + lowercase.
- `content_hash` = sha256(content_text).
- `simhash` = simhash64(tokens(content_text)) → lưu dạng **hex string 16 ký tự** (`CHAR(16)`), không phải integer. Lý do: xem `04-database-schema.md` §4.1.

Hai thứ này dùng cho dedupe layer 2 + 3 (xem `21-dedupe-and-canonical.md`).

## 6.7 Language detection

- Optional. Mặc định lấy từ config source.
- Nếu thiếu: dùng `franc-min` port PHP hoặc heuristic n-gram đơn giản (script-based: detect Vietnamese diacritics → vi).
- Lưu vào field `language`.

## 6.8 Image extraction rules

- Tách 1 ảnh featured (selector `featured_image` hoặc og:image fallback).
- Inline images: lấy `<img>` trong `content_html`, resolve absolute URL, dedupe trong cùng item.
- Loại bỏ:
  - data URI.
  - pixel tracking (1x1).
  - kích thước < min_width (config, default 200px) nếu biết.
- Mỗi image gắn role `featured` / `inline` / `gallery`.

## 6.9 HTML purify (security + clean)

Sau khi mapping content, chạy purify:
- Allowlist tag: `p, br, strong, em, a, h2, h3, h4, ul, ol, li, blockquote, img, figure, figcaption, table, thead, tbody, tr, th, td, code, pre`.
- Allowlist attr: `href, title, alt, src, srcset, colspan, rowspan, class (whitelist)`.
- Strip: `script, style, iframe, form, input, button, embed, object`.
- Strip event handlers `on*`.
- Strip CSS expressions trong style.

Implementation: dùng `wp_kses` với allowlist custom + post-process bằng `DOMDocument`.

## 6.10 Output

Sau mapping thành công:
- Save vào `ozc_items_normalized`.
- Enqueue media_job (download ảnh).
- Enqueue rewrite_job (nếu route rule match).

## 6.11 Ví dụ flow

```
RawItem {
  title: "  Sample  ",
  content: "<div class='entry'>...<script>...</script></div>",
  date: "Aug 15, 2026"
}

   ↓ mapping + transform

NormalizedItem {
  title: "Sample",
  content_html: "<p>...</p>",       // sau strip script
  published_at: "2026-08-15T00:00:00Z",
  ...
  content_hash: "<sha256>",
  simhash: "ab73e9f12c4d5a6e"          // hex 16 ký tự
}
```
