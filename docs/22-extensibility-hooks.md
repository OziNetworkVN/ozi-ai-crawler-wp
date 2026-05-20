# 22 — Extensibility Hooks Reference

> File này tập hợp tất cả filter/action hook plugin expose, để dev mở rộng (cộng đồng + internal). Naming convention: filter/action thường dùng underscore `ozc_*`; Action Scheduler hook dùng slash `ozc/*` (xem `11-queue-and-scheduler.md` §11.2).

## 22.1 Quy ước

- Prefix: `ozc_` cho mọi hook expose ra ngoài.
- Mọi hook phải có doc block PHPDoc tại điểm `apply_filters` / `do_action`.
- Hook **đổi** cần version bump major.
- Hook mới chỉ thêm, không xoá silent.

## 22.2 Adapter registration

### `ozc_register_adapter`
**Type**: filter
**Signature**: `array $adapters` — map `id => SourceAdapter instance`.
**Khi**: lúc `AdapterRegistry` boot.
**Mục đích**: cho phép plugin/code custom đăng ký adapter riêng.

```php
add_filter('ozc_register_adapter', function(array $adapters) {
    $adapters['vnexpress'] = new VNExpressAdapter();
    return $adapters;
});
```

### `ozc_adapter_default_selectors`
**Type**: filter
**Signature**: `SelectorMap $selectors, string $adapterId`.
**Mục đích**: override default selectors của adapter built-in.

## 22.3 AI provider registration

### `ozc_register_ai_provider`
**Type**: filter
**Signature**: `array $providers` — map `id => AiProvider instance`.
**Mục đích**: thêm provider mới (Mistral, Cohere, vLLM tùy biến, ...).

```php
add_filter('ozc_register_ai_provider', function(array $p) {
    $p['mistral'] = new MistralProvider();
    return $p;
});
```

### `ozc_ai_request_args`
**Type**: filter
**Signature**: `array $requestArgs, ModelProfile $model, ProviderKey $key`.
**Mục đích**: chèn header/param custom trước khi gửi.

### `ozc_ai_response_postprocess`
**Type**: filter
**Signature**: `array $parsedJson, AiResult $raw, RewriteContext $ctx`.
**Mục đích**: post-process JSON sau parse, trước validate schema.

## 22.4 Transform pipeline

### `ozc_register_transform`
**Type**: filter
**Signature**: `array $transforms` — map `op_name => Transform instance`.

```php
add_filter('ozc_register_transform', function(array $t) {
    $t['custom_slugify_vn'] = new VnSlugifyTransform();
    return $t;
});
```

## 22.5 Crawl / Fetch hooks

### `ozc_before_crawl_request` (action)
`do_action('ozc_before_crawl_request', $url, $args, $sourceCtx)` — trước khi HTTP request.

### `ozc_after_crawl_response` (action)
`do_action('ozc_after_crawl_response', $url, HttpResponse $resp, $sourceCtx)` — sau response, trước parse.

### `ozc_http_request_args` (filter)
`apply_filters('ozc_http_request_args', array $args, string $url, ?Proxy $proxy, ?ProviderKey $key)` — modify args cuối cùng trước `wp_remote_request`.

## 22.6 Extraction / Mapping

### `ozc_extracted_raw_item` (filter)
`apply_filters('ozc_extracted_raw_item', RawItem $raw, $sourceCtx)` — modify raw trước mapping.

### `ozc_mapping_normalized_item` (filter)
`apply_filters('ozc_mapping_normalized_item', NormalizedItem $item, RawItem $raw)` — modify normalized cuối.

## 22.7 Dedupe

### `ozc_dedupe_before` (action)
`do_action('ozc_dedupe_before', DedupeContext $ctx)` — trước check.

### `ozc_dedupe_decision` (filter)
`apply_filters('ozc_dedupe_decision', DedupeDecision $decision, DedupeContext $ctx)` — override quyết định (vd whitelist exception).

### `ozc_url_canonicalize` (filter)
`apply_filters('ozc_url_canonicalize', string $canonical, string $original)` — custom canonicalization (vd domain mapping).

## 22.8 Rewrite pipeline

### `ozc_before_ai_call` (action)
`do_action('ozc_before_ai_call', RewriteContext $ctx)` — trước khi gọi provider.

### `ozc_after_ai_response` (action)
`do_action('ozc_after_ai_response', AiResult $result, RewriteContext $ctx)` — sau khi nhận response.

### `ozc_prompt_render_vars` (filter)
`apply_filters('ozc_prompt_render_vars', array $vars, NormalizedItem $item, PromptProfile $profile)` — thêm/đổi token render.

### `ozc_resolve_route` (filter)
`apply_filters('ozc_resolve_route', ?RouteRule $rule, NormalizedItem $item)` — override route resolution.

## 22.9 Publish

### `ozc_before_publish_post` (action)
`do_action('ozc_before_publish_post', array $postArr, Draft $draft, array $rewrittenJson)` — trước `wp_insert_post`. Có thể modify `$postArr` qua filter version.

### `ozc_publish_post_args` (filter)
`apply_filters('ozc_publish_post_args', array $postArr, Draft $draft, array $rewrittenJson)` — modify post args.

### `ozc_after_publish_post` (action)
`do_action('ozc_after_publish_post', int $postId, Draft $draft, array $rewrittenJson)` — sau publish (push CDN, webhook, ...).

### `ozc_seo_meta_map` (filter)
`apply_filters('ozc_seo_meta_map', array $metaMap, int $postId)` — modify mapping JSON → postmeta keys.

## 22.10 Media

### `ozc_media_pre_sideload` (filter)
`apply_filters('ozc_media_pre_sideload', string $filePath, MediaJobContext $ctx)` — modify file trước sideload (watermark, extra optimize).

### `ozc_media_post_sideload` (action)
`do_action('ozc_media_post_sideload', int $attachmentId, MediaJobContext $ctx)` — sau khi attach.

### `ozc_media_should_convert_webp` (filter)
`apply_filters('ozc_media_should_convert_webp', bool $convert, string $mime, int $bytes)` — override decision.

### `ozc_media_webp_quality` (filter)
`apply_filters('ozc_media_webp_quality', int $quality, string $mime, int $width)` — adjust quality theo size.

## 22.11 Routing / Pool

### `ozc_keypool_candidates` (filter)
`apply_filters('ozc_keypool_candidates', array $candidates, AcquireContext $ctx)` — custom filter candidate keys.

### `ozc_keypool_score` (filter)
`apply_filters('ozc_keypool_score', float $score, ProviderKey $key, AcquireContext $ctx)` — override scoring.

### `ozc_proxypool_select` (filter)
Tương tự cho proxy.

### `ozc_rate_limit_decision` (filter)
`apply_filters('ozc_rate_limit_decision', LimiterDecision $decision, string $metric, array $scopes)` — override allow/block.

## 22.12 Lifecycle

### `ozc_plugin_activated` (action)
Sau khi migration chạy xong.

### `ozc_plugin_deactivated` (action)
Trước khi unschedule actions.

### `ozc_migration_run` (action)
`do_action('ozc_migration_run', string $version)` — sau mỗi migration chạy thành công.

## 22.13 Admin UI

### `ozc_admin_menu_items` (filter)
Modify menu items.

### `ozc_dashboard_widgets` (filter)
Add/remove dashboard widget.

### `ozc_settings_tabs` (filter)
Add tab vào Settings page.

## 22.14 Logging

### `ozc_log_should_record` (filter)
`apply_filters('ozc_log_should_record', bool $should, string $level, string $channel, string $event)` — silence/route log entries.

### `ozc_log_context` (filter)
`apply_filters('ozc_log_context', array $context, string $event)` — enrich log context.

## 22.15 Cleanup

### `ozc_cleanup_retention` (filter)
`apply_filters('ozc_cleanup_retention', array $retentionConfig)` — modify retention rules.

### `ozc_before_cleanup` / `ozc_after_cleanup` (action)
Cleanup job lifecycle.

## 22.16 Sample: extend với 1 webhook publish

```php
// my-plugin.php
add_action('ozc_after_publish_post', function($postId, $draft, $json) {
    wp_remote_post('https://my-webhook.example.com/posted', [
        'body' => wp_json_encode([
            'post_id' => $postId,
            'title' => get_the_title($postId),
            'url' => get_permalink($postId),
        ]),
        'headers' => ['Content-Type' => 'application/json'],
        'timeout' => 5,
    ]);
}, 10, 3);
```

## 22.17 Versioning & deprecation

- Hook đổi behavior → bump major version plugin.
- Hook deprecated → giữ 2 minor version trước khi xoá, trigger `_doing_it_wrong()` khi dùng.
- Doc cập nhật tại `docs/CHANGELOG.md` mỗi lần thêm/đổi hook.

## 22.18 Test cho hook

- Hook critical (publish, dedupe, ai) phải có integration test verify gọi đúng args.
- Test mock: register listener, assert được gọi đúng số lần & args.
