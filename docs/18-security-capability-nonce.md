# 18 — Security, Capability, Nonce, Escaping

## 18.1 Capability

- Plugin tạo capability mới: `manage_ozicrawler`.
- Activate hook: add cap vào role `administrator`.
- Deactivate: KHÔNG remove (giữ để re-activate không mất).
- Uninstall: remove cap.

Tất cả admin page + REST + AJAX kiểm tra `current_user_can('manage_ozicrawler')`.

## 18.2 Nonce

### Admin form
- `wp_nonce_field('ozc_settings', '_ozc_nonce')`.
- Verify: `check_admin_referer('ozc_settings', '_ozc_nonce')`.

### REST
- Header `X-WP-Nonce` (action `wp_rest`) tự động bởi WP.

### AJAX
- Nonce action prefix `ozc_ajax_*`. Verify `check_ajax_referer`.

## 18.3 Input sanitization

Bắt buộc sanitize input:
- text: `sanitize_text_field()`.
- textarea: `sanitize_textarea_field()`.
- URL: `esc_url_raw()`.
- HTML: `wp_kses_post()` hoặc custom allowlist.
- JSON: `wp_json_decode` → schema validate.
- int: `absint()`.
- enum: whitelist check.
- regex pattern: validate compile được bằng `@preg_match($p,'')`. Bắt warning.

## 18.4 Output escaping

- `esc_html()` cho text.
- `esc_attr()` cho attribute.
- `esc_url()` cho href/src.
- `wp_kses_post()` cho HTML có format.
- `esc_js()` cho inline JS (nên tránh inline JS).

Quy tắc: **escape muộn**, tại điểm output.

## 18.5 SQL

- Luôn dùng `$wpdb->prepare()` cho query có biến.
- Dùng `$wpdb->insert/update` với placeholder.
- KHÔNG concat SQL với input.
- KHÔNG dùng raw query trên user input.

## 18.6 Secrets management (HARDENED — KHÔNG FALLBACK)

- API key, proxy password: AES-256-GCM với `OZC_ENCRYPTION_KEY`.
- `OZC_ENCRYPTION_KEY` **bắt buộc** define ở `wp-config.php`:
  ```php
  define('OZC_ENCRYPTION_KEY', '<base64 32 bytes>');
  ```
- **KHÔNG fallback vào DB**. Lý do: nếu attacker đã có DB access (chính là nơi ciphertext lưu), key trong `wp_options` đồng nghĩa zero defense.
- **Behavior khi thiếu key**:
  - Plugin vẫn activate được (cho phép admin truy cập Settings).
  - Tab **API Keys** và **Proxies** bị **disable hoàn toàn** với banner đỏ và hướng dẫn copy đoạn `define(...)` (sinh sẵn 1 key random base64 hiển thị 1 lần để admin paste vào wp-config).
  - REST endpoint `/keys/*`, `/proxies/*` trả 503 với code `ozc_encryption_key_missing`.
  - Pipeline rewrite không chạy được (no key available) → log critical.
- Helper sinh key:
  ```
  WP CLI: wp ozc keygen
  Output: define('OZC_ENCRYPTION_KEY', 'base64_random_32_bytes');
  ```
- Sau khi user paste vào wp-config và reload → admin notice xanh "Encryption key OK, fingerprint: ab12cd34".
- KHÔNG bao giờ persist key vào DB, kể cả tạm thời.

## 18.7 CSRF

Tất cả mutating endpoint dùng nonce. REST tận dụng `wp_rest` cookie auth + nonce.

## 18.8 SSRF (rất quan trọng vì crawler tự ý nhập URL) — HARDENED

User có quyền nhập URL bất kỳ → có thể trỏ internal IP để probe.

### 18.8.1 Threat model
- URL trỏ thẳng `127.0.0.1`, `169.254.169.254` (AWS metadata), `10.x.x.x`.
- URL trỏ host public nhưng resolve về IP private (kẻ tấn công kiểm soát DNS).
- **DNS rebinding**: resolve lần đầu trả IP public OK → check pass → fetch lần sau resolve về IP private.
- Redirect 30x trỏ về IP private.
- Scheme `file://`, `gopher://`, `dict://`, `ftp://`.

### 18.8.2 Defense layers
1. **Scheme allowlist**: chỉ `http`, `https`.
2. **Hostname resolve sớm**: gọi `gethostbynamel($host)` lấy **tất cả** IPv4. Với IPv6 dùng `dns_get_record($host, DNS_AAAA)`.
3. **IP blocklist**: 127.0.0.0/8, 10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16, 169.254.0.0/16, 100.64.0.0/10 (CGNAT), 0.0.0.0, ::1, fc00::/7, fe80::/10, ::ffff:0:0/96 (IPv4-mapped). Nếu **bất kỳ** IP nào fall vào blocklist → block toàn URL.
4. **DNS pin (chống rebinding)**: pick 1 IP public từ resolve list → fetch bằng IP đó + header `Host: <original_hostname>` + SNI = original_hostname. Lưu IP đã pin vào request context cho cả chain redirect.
5. **Redirect handling**: tự follow redirect (tắt curl follow), mỗi 30x location phải qua lại bước 1-4. Cap 5 redirect.
6. **Toggle `allow_internal_hosts`** (default OFF). Khi user bật → cảnh báo + audit log + giới hạn theo allowlist CIDR cụ thể (không free pass).

### 18.8.3 Implementation

```php
// Routing/Ssrf.php
final class Ssrf {
    public function resolveAndPin(string $url): PinnedHost {
        $u = wp_parse_url($url);
        if (!in_array($u['scheme'] ?? '', ['http','https'], true)) {
            throw new SsrfBlocked('scheme_not_allowed');
        }
        $host = $u['host'];
        $ips = gethostbynamel($host) ?: [];
        // Thêm IPv6
        foreach (dns_get_record($host, DNS_AAAA) as $r) $ips[] = $r['ipv6'];
        if (empty($ips)) throw new SsrfBlocked('dns_fail');
        foreach ($ips as $ip) {
            if ($this->isBlockedIp($ip)) throw new SsrfBlocked("private_ip:$ip");
        }
        // Pin: pick first
        return new PinnedHost($host, $ips[0], $u['scheme'], $u['port'] ?? null, $u['path'] ?? '/', $u['query'] ?? '');
    }
}

// WpHttpClient::request() — gọi với cURL CURLOPT_RESOLVE để pin
// hoặc đổi URL → http://{ip}/... + đặt Header['Host'] = original_host + CURLOPT_SSL_VERIFYHOST=2
```

### 18.8.4 Tag outbound

```php
add_filter('pre_http_request', function($pre, $args, $url) {
    if (!isset($args['ozc_outbound'])) return $pre;
    try {
        $pinned = Ssrf::resolveAndPin($url);
        // ... rewrite request args với pinned IP
    } catch (SsrfBlocked $e) {
        return new WP_Error('ozc_ssrf_blocked', $e->getMessage());
    }
    return $pre;
}, 10, 3);
```

Tag request OziCrawler bằng `args['ozc_outbound'] = true`.

### 18.8.5 Test cases bắt buộc
- URL `http://127.0.0.1` → block.
- URL `http://localhost` → block (resolve về 127.0.0.1).
- URL `http://169.254.169.254/latest/meta-data/` → block (AWS metadata).
- Host public nhưng A record trỏ 10.x → block.
- Redirect 302 từ public host → location: `http://127.0.0.1` → block ở step redirect.
- Host có nhiều A records (1 public + 1 private) → block (any-private rule).

## 18.9 XSS phòng vệ

- Content rewrite từ AI → `wp_kses_post()` trước khi insert vào post.
- KHÔNG bao giờ output raw `_REQUEST` lên admin page.
- Filter `the_content`: KHÔNG override.

## 18.10 File upload / sideload

- `wp_handle_sideload()` chuẩn.
- Check mime trước khi save.
- Path traversal: validate filename không có `..`, `/`, `\`.
- Disable executable mime: `php, phtml, shtml, exe, sh, bat`.

## 18.11 Permission boundaries

Capability tree:
- `manage_ozicrawler` (full).
- Phase 2: thêm `ozc_view_only`, `ozc_publish_only` để phân quyền nội bộ.

## 18.12 Audit

Mọi action mutating ghi `ozc_audit`. Đặc biệt:
- Edit/delete key/proxy.
- Edit prompt profile (lưu diff).
- Edit settings.

## 18.13 Rate limit brute force

Endpoint `/keys/{id}/test`, `/proxies/{id}/test`, `/lab/test`:
- Throttle per user 1 request / 2 giây.
- Per IP 30 request / phút.

## 18.14 CORS

REST namespace `ozicrawler/v1` mặc định inherit WP CORS. KHÔNG nới lỏng cross-origin.

## 18.15 Disclosure

- Error message ra user: chung chung ("Invalid input"). Chi tiết log nội bộ.
- KHÔNG leak path filesystem.
- KHÔNG show stack trace ra admin (trừ dev_mode).

## 18.16 Update path

Khi plugin update version có migration:
- Run migration trong activation hook.
- Lock file để tránh chạy 2 lần concurrent.
- Backup `ozc_*` table khi migration major (export SQL vào uploads/ozicrawler/backup/).

## 18.17 Compliance lưu ý

- robots.txt: respect optional.
- Copyright: plugin chỉ là công cụ; trách nhiệm copyright thuộc user. Banner cảnh báo trong UI.
- Personal data: nếu crawl chứa PII → trách nhiệm user. Plugin không thu thập PII của visitor site mình.
