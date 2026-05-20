# 13 — Publishing Pipeline

## 13.1 Mục tiêu

Sau khi draft đạt trạng thái `rewritten`, publish thành `wp_post` thực sự, đúng lịch, đúng quota, đúng meta SEO/social/metadata theo JSON output.

## 13.2 Flow

```
PublisherService::publish($draftId):
  1. Load draft (+rewritten_json).
  2. RateLimiter check (publish caps).
     - block → reschedule (status='blocked_by_quota')
  3. DedupeService check final layer (title/slug).
  4. Build wp_insert_post payload.
  5. wp_insert_post → $postId.
  6. Set categories, tags (taxonomy).
  7. Set featured image (từ media_jobs role=featured).
  8. Replace inline image URLs → attachment URLs.
  9. Write SEO/social meta (theo mode).
 10. Trigger hook ozc_after_publish_post.
 11. Update draft.state=published, published_post_id, scheduled_publish_at.
 12. Counter +1 publish.
```

## 13.3 wp_insert_post mapping

| JSON field | wp_post field |
|---|---|
| `title` | `post_title` |
| `content` | `post_content` |
| `excerpt` | `post_excerpt` |
| `slug` | `post_name` (sanitize_title) |
| `language` | (optional WPML/Polylang hook) |
| `metadata.categories` | `category` taxonomy (create if missing) |
| `metadata.tags` | `post_tag` (create if missing) |

Defaults:
- `post_status` = `publish` (hoặc `future` nếu schedule sau).
- `post_type` = từ source config (default `post`).
- `post_author` = config (default user id 1 hoặc author mapping).

## 13.4 SEO/Social meta mapping

Plugin **không** depend Yoast/Rank Math. Mặc định ghi meta key chuẩn nội bộ + alias compat:

| JSON path | postmeta key chuẩn | Yoast alias (optional) | Rank Math alias (optional) |
|---|---|---|---|
| `seo.meta_title` | `_ozc_meta_title` | `_yoast_wpseo_title` | `rank_math_title` |
| `seo.meta_description` | `_ozc_meta_description` | `_yoast_wpseo_metadesc` | `rank_math_description` |
| `seo.keywords` (csv) | `_ozc_meta_keywords` | `_yoast_wpseo_metakeywords` | `rank_math_focus_keyword` (first) |
| `social.og_title` | `_ozc_og_title` | `_yoast_wpseo_opengraph-title` | `rank_math_facebook_title` |
| `social.og_description` | `_ozc_og_description` | `_yoast_wpseo_opengraph-description` | `rank_math_facebook_description` |
| `social.og_image_url` | `_ozc_og_image` | `_yoast_wpseo_opengraph-image` | `rank_math_facebook_image` |
| `social.twitter_card` | `_ozc_twitter_card` | `_yoast_wpseo_twitter-card-type` | `rank_math_twitter_card_type` |

Setting toggle:
- `seo_alias_yoast` (bool)
- `seo_alias_rankmath` (bool)
- `seo_alias_seopress` (bool, optional)

Nếu user bật alias → plugin ghi cả 2 chỗ. Nếu plugin SEO bên thứ 3 không cài → vẫn chỉ ghi `_ozc_*`.

## 13.5 Plugin output meta cho frontend

Plugin có 1 toggle: **Inject `<meta>` tags trong wp_head** dùng `_ozc_*` keys (cho user không dùng Yoast/Rank Math).

```html
<title>{post title} - {site_name}</title>
<meta name="description" content="{_ozc_meta_description}">
<meta name="keywords" content="{_ozc_meta_keywords}">
<meta property="og:title" content="{_ozc_og_title}">
<meta property="og:description" content="{_ozc_og_description}">
<meta property="og:image" content="{_ozc_og_image}">
<meta name="twitter:card" content="{_ozc_twitter_card}">
```

Tự động skip inject nếu phát hiện Yoast/Rank Math active (để tránh conflict).

## 13.6 Featured image & inline image

- Featured: lấy `media_job.role='featured'` đầu tiên thành công của draft.
- Inline: thay thế URL gốc trong `content` bằng URL attachment local. Lookup qua `media_jobs` map `source_url → attachment_id → wp_get_attachment_url`.
- Fallback: nếu media job fail, giữ URL gốc (nhưng log warning).

## 13.7 Slug conflict

- Slug từ `slug` JSON (hoặc fallback sanitize_title(title)).
- Nếu trùng với post hiện hữu → append `-2`, `-3`, ... (WP tự xử nếu để empty cũng được).

## 13.8 Taxonomy mapping

- Category: nếu không tồn tại → tạo mới (toggle: `auto_create_categories`).
- Tag: tương tự.
- Optional: prefix tag (vd `ozc-`).

## 13.9 Schedule publish (future date)

Nếu `scheduled_publish_at > NOW()`:
- `wp_insert_post(['post_status' => 'future', 'post_date_gmt' => $scheduled])`.
- WordPress sẽ tự publish khi tới giờ (cron `publish_future_post`).
- Plugin nên schedule check riêng để verify (vì WP-Cron miss thì post kẹt `future`).

## 13.10 Post-publish hooks

`do_action('ozc/after_publish_post', $postId, $draft, $rewrittenJson);`

Use cases:
- Push tới Telegram bot.
- Notify CDN purge.
- Update sitemap.
- Webhook external.

## 13.11 Error handling

| Lỗi | Hành động |
|---|---|
| `wp_insert_post` trả `WP_Error` | retry 2 lần, sau đó `failed` |
| Featured image attachment fail | publish vẫn tiến hành, log warning |
| Inline replace fail | giữ URL gốc, log warning |
| Slug conflict không resolve | retry với suffix random |

## 13.12 Idempotency

- Trước khi `wp_insert_post`, check `draft.published_post_id`:
  - Nếu đã có → skip insert, chỉ update meta nếu cần.

## 13.13 Disable publish (admin override)

Toggle global `ozc_publish_paused`. Khi `true`:
- Tất cả publish job → status `blocked_by_quota` + reschedule 1h.
- Banner đỏ trên admin.

Use case: maintenance, test prompt mới nhưng không muốn ra bài.
