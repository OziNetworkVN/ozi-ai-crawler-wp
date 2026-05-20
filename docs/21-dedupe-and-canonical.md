# 21 — Dedupe & Canonical Detection

> Theo yêu cầu: **dedupe phải tối ưu nhất**. Áp dụng 4 lớp + canonical URL chuẩn hoá + image hash. Mục tiêu: < 1% bài trùng lọt qua.

## 21.1 4 lớp dedupe

```
Layer 1: URL canonical hash
   ↓ pass
Layer 2: Pre-rewrite content hash + simhash
   ↓ pass
Layer 3: Post-rewrite content hash + simhash
   ↓ pass
Layer 4: Image hash dedupe (mỗi ảnh)
```

Mỗi lớp short-circuit nếu hit.

## 21.2 Layer 1 — URL canonical

### 21.2.1 Chuẩn hoá URL

```php
function canonicalize(string $url): string {
    $u = wp_parse_url($url);
    $scheme = strtolower($u['scheme'] ?? 'https');
    $host = strtolower($u['host'] ?? '');
    $port = $u['port'] ?? null;
    if (($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443)) $port = null;
    $path = $u['path'] ?? '/';
    if ($path !== '/') $path = rtrim($path, '/');

    // Query: strip tracking params
    $strip = ['utm_source','utm_medium','utm_campaign','utm_term','utm_content',
              'fbclid','gclid','msclkid','mc_cid','mc_eid','ref','ref_src',
              'igshid','yclid','_ga','_gl','_branch_match_id'];
    $query = [];
    if (!empty($u['query'])) {
        parse_str($u['query'], $q);
        foreach ($q as $k => $v) {
            if (in_array(strtolower($k), $strip, true)) continue;
            $query[$k] = $v;
        }
        ksort($query); // stable order
    }
    $qs = $query ? '?' . http_build_query($query) : '';
    $portStr = $port ? ":$port" : '';
    return "$scheme://$host$portStr$path$qs";
}
```

### 21.2.2 Canonical từ HTML

Khi fetch detail, ưu tiên `<link rel="canonical">`:
```php
$canonical = $dom->extractCanonicalLink() ?? $fetchedUrl;
$canonical = canonicalize($canonical);
```

Nếu canonical link khác domain gốc → log `dedupe.cross_domain_canonical`, vẫn dùng canonical.

### 21.2.3 Hash & store

```
url_hash = sha1(canonicalize(url))
```

Bảng `ozc_dedupe_hashes` (scope='url'). UNIQUE `(scope, hash)`.

### 21.2.4 Check trước khi extract

```
if (exists in ozc_dedupe_hashes scope='url' AND hash=:h) → skip
```

Trong 1 source: dùng UNIQUE `(source_id, url_hash)` ở `ozc_items_raw`.
Cross-source: check `ozc_dedupe_hashes` toàn cục.

### 21.2.5 Setting

- `dedupe_url_scope`: `per_source` | `global`. Default `global` (anti trùng tối đa).

## 21.3 Layer 2 — Pre-rewrite content

### 21.3.1 Content text normalize

```
normalize(html):
  text = strip_tags(html)
  text = html_entity_decode(text)
  text = lowercase
  text = replace [^a-z0-9 letterunicode] → ' '
  text = collapse whitespace
  text = trim
```

### 21.3.2 Hash

- `content_hash = sha256(normalized_text)` — exact dedupe.

### 21.3.3 Simhash 64-bit

Token = whitespace split, ignore stopwords (per language list).
Weight token = log(freq+1) hoặc đều = 1.

```
simhash(tokens):
  vec[64] = 0
  for t in tokens:
    h = sha1(t) → 64-bit prefix
    for i in 0..63:
      vec[i] += (bit_i(h) ? +1 : -1) * weight(t)
  out = 0
  for i in 0..63:
    if vec[i] > 0: out |= (1 << i)
  return out
```

### 21.3.4 Near-duplicate check (Hamming distance)

Simhash lưu hex string `CHAR(16)` (xem `04-database-schema.md` §4.1). Convert sang binary để popcount:

```php
function hamming(string $hexA, string $hexB): int {
    $a = hex2bin($hexA); $b = hex2bin($hexB); // 8 bytes mỗi cái
    $xor = $a ^ $b;
    $count = 0;
    for ($i = 0; $i < 8; $i++) $count += substr_count(decbin(ord($xor[$i])), '1');
    return $count;
}

// if hamming <= 3 → near-duplicate (cùng bài)
// if hamming <= 6 → similar (cảnh báo, configurable)
```

Threshold default:
- `simhash_threshold_dup`: 3
- `simhash_threshold_similar`: 6

### 21.3.5 Check algorithm

Query top candidate có simhash gần:
- Phase 1 (đơn giản): scan toàn bộ `simhash` trong `ozc_items_normalized` 30 ngày gần — nhanh nếu < 100k row.
- Phase 2 (mở rộng): chia 4 chunk 16-bit (Hamming LSH), index riêng → query nhanh hơn.

Pseudo:
```sql
SELECT id, simhash FROM ozc_items_normalized
WHERE created_at > NOW() - INTERVAL 30 DAY
ORDER BY id DESC LIMIT 50000;
```

Sau đó compute distance trong PHP.

### 21.3.6 Quyết định

Nếu:
- `content_hash` trùng → drop, log `dedupe.duplicate_content_exact`.
- Simhash distance ≤ 3 → drop, log `dedupe.duplicate_content_near`.
- Distance 4–6 → vẫn pass nhưng tag `similar_to: <id>` (cho admin xem).

## 21.4 Layer 3 — Post-rewrite content

Mục đích: phòng trường hợp 2 nguồn khác nhau nhưng sau rewrite ra nội dung gần giống (cùng prompt + cùng input topic).

- Sau khi AI trả JSON, tính `rewritten_hash + rewritten_simhash` từ field `content`.
- So với `ozc_drafts.rewritten_simhash` của drafts `state='published'` 30 ngày gần.
- Distance ≤ 3 → abandon (config: `dedupe_post_rewrite_action ∈ {abandon, regenerate}`).
- Distance 4–6 → tag similar (log notice).

## 21.5 Layer 4 — Image dedupe

### 21.5.1 Cứng (sha256 file bytes)

- Sau khi download image, tính sha256.
- Tìm `ozc_dedupe_hashes scope='image' AND hash=:h`.
- Nếu hit → reuse attachment_id.

### 21.5.2 Mềm (pHash optional)

- Phase 2.
- pHash 64-bit, Hamming ≤ 6 → coi cùng.
- Performance cost: ~50ms/image qua GD.

### 21.5.3 Lưu trữ

`ozc_dedupe_hashes (scope='image', hash, simhash=optional pHash, ref_table='ozc_media_jobs', ref_id, source_id=NULL)`.

## 21.6 Cross-source vs per-source

Setting `dedupe_scope`:
- `per_source`: chỉ check trùng trong cùng source. Phù hợp khi run multi-site khác chủ đề.
- `global` (default): check toàn bộ. Phù hợp aggregator.

Quyết định lưu vào field `source_id` trong `ozc_dedupe_hashes`. Khi query:
- `per_source`: thêm `AND source_id = :sid`.
- `global`: bỏ filter.

## 21.7 Whitelist canonical override

Cho phép user define rule (Phase 2):
- Domain A là canonical, domain B/C/D đều redirect map về A.
- Bảng `ozc_canonical_map` (host_from, host_to, path_pattern). Apply khi canonicalize.

## 21.8 Tuning

UI Maintenance:
- "Recompute simhash" cho toàn bảng.
- "Reindex dedupe hashes".
- "Clean dedupe content cache" (xoá scope='content_*' cũ).

## 21.9 Performance lo ngại

- 100k normalized item → simhash scan 50k row mới nhất + popcount PHP: ~200–400ms.
- Có thể chấp nhận vì chạy async trong job. Nếu thấy chậm, switch sang index chunk 4×16-bit (Phase 2).

## 21.10 Negative dedupe (false positive)

Nếu user feedback bài bị dedupe nhầm:
- Admin UI có nút **"Mark as not duplicate"** → thêm exception vào `ozc_dedupe_exceptions(ref_id, against_id)`.
- Lần sau check vẫn pass.

## 21.11 Hook extension

```
do_action('ozc_dedupe_before', $context);
apply_filters('ozc_dedupe_decision', $decision, $context);
```

Cho phép plugin custom thay đổi quyết định.

## 21.12 Test cases bắt buộc

- URL khác query utm → same canonical → dedup.
- URL HTTP vs HTTPS same path → same canonical (configurable).
- Bài rewrite mạnh từ cùng source → distance > 6 → pass.
- Hai bài dịch máy của cùng article → simhash gần (vì stopword khác language) → có thể không catch → để layer 1 (canonical) catch trước.
- Ảnh giống hệt 2 URL khác → image hash catch.
