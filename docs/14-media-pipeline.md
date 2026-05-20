# 14 — Media Pipeline

## 14.1 Mục tiêu

- Download ảnh từ source.
- Dedupe theo image hash → tránh lưu trùng.
- Convert WebP để giảm dung lượng.
- Sideload vào WP media library.
- Optional: **disable WordPress intermediate sizes** để không sinh thumbnail/medium/large.
- Tracking storage qua bảng `ozc_media_jobs`.

## 14.2 Job flow

```
MediaJobHandler::execute($mediaJobId):
  1. Load media_job.
  2. RateLimiter check (optional).
  3. Download source_url qua HttpClient (timeout 30s, max 20MB).
  4. Validate mime (image/jpeg|png|webp|gif|avif).
  5. Compute sha256(file_bytes) → ozc_dedupe_hashes scope='image'.
     - Nếu trùng → mark 'duplicate', set attachment_id từ record cũ, done.
  6. Optional pHash (perceptual hash) → soft dedupe (xem 14.6).
  7. Convert WebP (nếu config bật).
  8. Sideload vào uploads/ozicrawler/YYYY/MM/.
  9. wp_insert_attachment + wp_generate_attachment_metadata
     - Nếu disable sub-sizes → filter trả về empty sizes.
 10. Set bytes_original, bytes_webp.
 11. Update media_job status='done', attachment_id.
 12. Log.
```

## 14.3 WebP conversion

### 14.3.1 Library
- Ưu tiên `Imagick` (nhanh, quality tốt).
- Fallback `GD` (`imagewebp()`).
- Phát hiện available qua `extension_loaded()` lúc plugin load.

### 14.3.2 Params
```json
{
  "enable_webp": true,
  "webp_quality": 82,
  "keep_original": false,
  "max_dimension": 1920,
  "respect_animated_gif": true
}
```

- `max_dimension`: nếu ảnh lớn hơn → resize giữ ratio.
- `keep_original`: nếu false → chỉ giữ WebP, xoá file gốc sau convert.
- `respect_animated_gif`: nếu true và là GIF animated → KHÔNG convert (giữ GIF).

### 14.3.3 Quality strategy
- Default 82.
- Khuyến nghị: 75–85 cân bằng size/visual.

## 14.4 Disable WordPress intermediate sizes

### 14.4.1 Setting
```json
{
  "disable_intermediate_sizes": true,
  "disable_big_image_threshold": true,
  "kept_sizes": []  // optional whitelist, ví dụ ['thumbnail'] nếu vẫn cần
}
```

### 14.4.2 Implementation — CRITICAL ordering note

**Vấn đề**: filter `intermediate_image_sizes_advanced` và `big_image_size_threshold` chạy **TRONG quá trình** `wp_generate_attachment_metadata()`, tức là **trước hoặc cùng lúc** với việc plugin set `_ozc_managed` meta. Check `get_post_meta($attachment_id, '_ozc_managed')` sẽ trả empty → filter không kích hoạt → vẫn sinh sub-sizes. **Đây là bug ordering, không được dùng cách này.**

**Giải pháp đúng**: dùng context flag scoped quanh sideload, không phải postmeta.

```php
// Trong Media\Sideloader::sideload()
final class Sideloader {
    public function sideload(string $filePath, int $parentPostId = 0): int {
        // BẬT context flag
        $GLOBALS['ozc_sideloading_now'] = true;
        try {
            $attachmentId = media_handle_sideload([...]);
            // Set meta SAU khi attachment đã tạo (cho mục đích tracking/cleanup,
            // KHÔNG cho filter decision).
            update_post_meta($attachmentId, '_ozc_managed', '1');
            return $attachmentId;
        } finally {
            unset($GLOBALS['ozc_sideloading_now']);
        }
    }
}

// Filter check context flag, KHÔNG check postmeta:
add_filter('intermediate_image_sizes_advanced', function($sizes, $metadata, $attachment_id) {
    if (empty($GLOBALS['ozc_sideloading_now'])) return $sizes;
    if (!OziCrawler\Settings::get('disable_intermediate_sizes')) return $sizes;
    $keep = OziCrawler\Settings::get('kept_sizes', []);
    return array_intersect_key($sizes, array_flip($keep));
}, 10, 3);

add_filter('big_image_size_threshold', function($threshold, $imagesize, $file, $attachment_id) {
    if (empty($GLOBALS['ozc_sideloading_now'])) return $threshold;
    if (!OziCrawler\Settings::get('disable_big_image_threshold')) return $threshold;
    return false;
}, 10, 4);
```

**Quy tắc**:
- Context flag chỉ TRUE trong scope `Sideloader::sideload()` của plugin. Mọi đường code khác (user upload thủ công, media library) không bị ảnh hưởng.
- `_ozc_managed` meta vẫn được set sau khi attachment tạo xong, dùng cho cleanup (vacuum orphan, delete khi post xoá) — KHÔNG dùng cho filter decision.
- Test: upload thủ công 1 ảnh trong khi plugin đang sideload async → ảnh user upload phải vẫn sinh đầy đủ sub-sizes.

## 14.5 Hash dedupe (cứng)

- Hash = `sha256(file_bytes)` sau khi normalize header (strip metadata EXIF nếu có).
- Lưu vào `ozc_dedupe_hashes scope='image'`.
- Trước khi sideload: SELECT existing → reuse `ref_id` → reuse attachment.

## 14.6 Perceptual hash (mềm)

- Optional toggle `image_phash_enabled`.
- pHash 64-bit qua DCT (port từ phash thuần PHP, hoặc Imagick fallback).
- So khoảng cách Hamming ≤ 6 → coi là cùng ảnh.
- Phase 1 optional, default OFF (tốn CPU).

## 14.7 Storage path

`uploads/ozicrawler/YYYY/MM/{shortHash}-{slugTitle}.webp`

- `shortHash`: 8 ký tự đầu sha256 → tránh trùng tên.
- KHÔNG dùng tên gốc (tránh ký tự lạ, đụng trùng).

## 14.8 Error handling

| Code | Hành động |
|---|---|
| HTTP 404 | mark failed, no retry |
| HTTP 403 | retry 1 lần với UA khác |
| Timeout | retry 2 lần, backoff |
| Mime invalid | failed |
| File quá lớn (> max) | failed |
| Convert WebP fail | giữ original, log warning |
| Sideload fail | failed, no retry |

## 14.9 Cleanup

- Daily cleanup: xoá file orphan trong `uploads/ozicrawler/` không có row attachment.
- Optional: delete attachment khi post bị xoá vĩnh viễn (via `before_delete_post` hook).

## 14.10 Storage estimate

Để admin UI hiển thị: tổng số attachment ozc, total bytes (sum `bytes_webp`), savings vs original.

Query:
```sql
SELECT COUNT(*), SUM(bytes_webp), SUM(bytes_original)
FROM ozc_media_jobs
WHERE status='done';
```

## 14.11 Hook extension

- `ozc_media_pre_sideload($url, $bytes, $jobCtx)` — modify bytes trước khi save (vd. watermark, optimize thêm).
- `ozc_media_post_sideload($attachmentId, $jobCtx)` — sau khi attach (push CDN, ...).
- `ozc_media_should_convert_webp($mime, $bytes)` — override decision.

## 14.12 CDN compatibility note

Plugin chỉ lo lưu local. Nếu user dùng CDN offload (Bunny / W3 Total Cache / WP Offload Media):
- Đảm bảo media được trigger hook chuẩn `wp_insert_attachment` để plugin offload bắt được.
- KHÔNG dùng filter bypass nào ảnh hưởng global.
