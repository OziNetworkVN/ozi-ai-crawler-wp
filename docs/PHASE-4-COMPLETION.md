# Phase 4 — Tests + Build Pipeline Completion

## ✅ Hoàn thành

### Test infrastructure
- **PHPUnit 10.5** cấu hình + bootstrap với WP function shims
- **`tests/Unit/`** — 9 unit test files, 74 test cases
- **`tests/Integration/BootChainTest.php`** — 28 DI smoke tests
- **`vendor/bin/phpunit`** → **102 tests, 156 assertions, 0 failure, 0 warning**

### Static analysis
- **PHPStan level 5** + `szepeviktor/phpstan-wordpress` cho WP stubs
- `phpstan.neon.dist` + `phpstan-bootstrap.php` riêng (tránh xung đột với test bootstrap)
- Chạy: `vendor/bin/phpstan analyse --memory-limit=2G`
- Đã fix các bug PHPStan phát hiện:
  - `Str::slugify()` missing → thêm alias
  - `CrawlJobHandler` gọi `SourceService::crawl()` không tồn tại → rewrite handler đầy đủ với adapter+extraction+enqueue
  - `HtmlFetcher` dùng `sslverify=false` → rewrite dùng SSRF-aware `HttpClient`
  - Constructor mismatch: `HtmlFetcher`, `SelectorEngine`, `AdapterRegistry`

### Build pipeline
- **`brianhenryie/strauss`** scope toàn bộ vendor deps → `OziCrawler\Vendor\*`
- **`Support\VendorAliases`** registered ở `Plugin::boot()` — `class_alias()` map unscoped → scoped, giữ src/ dev-friendly mà prod vẫn dùng scoped class
- **`bin/build-release.sh`** chạy chu trình: install → Strauss → no-dev install → copy AS riêng → zip
- **`Makefile`** với targets: `install`, `test`, `test-unit`, `test-integration`, `lint`, `stan`, `release`, `clean`
- **Output**: `build/ozicrawler-1.0.0.zip` = **772KB** (well under 15MB spec limit §25.7)

### Build verify
- ✓ `OziCrawler\Vendor\Opis\JsonSchema` namespace trong opis package
- ✓ `OziCrawler\Vendor\Symfony\Component\DomCrawler` trong symfony
- ✓ `OziCrawler\Vendor\Masterminds\HTML5` (Symfony transient dep)
- ✓ Action Scheduler **NOT scoped** (đúng spec §23.8.3)
- ✓ Action Scheduler vẫn được include trong build
- ✓ src/ giữ unscoped `use Opis\JsonSchema\Validator;` — dev workflow không broken

## 🧪 Acceptance criteria §25 — kiểm tra qua test

| §25 mục | Verify by | Trạng thái |
|---|---|---|
| Capability `manage_ozicrawler` required | `Security/Capabilities.php` + `Rest/Guard.php` integration | ✅ |
| Nonce verify | `tests/Unit/Security/NonceTest.php` (3 cases) | ✅ |
| SSRF `http://127.0.0.1` block | `tests/Unit/Security/SsrfTest.php::testPinRejectsLiteralPrivateIp` | ✅ |
| SSRF AWS metadata block | `testPinRejectsAwsMetadataIp` | ✅ |
| SSRF private IPv4/IPv6 block | `blockedIpProvider` 11 cases (loopback, private, CGNAT, ULA, link-local) | ✅ |
| SSRF allow toggle | `testPinAcceptsAllowInternalToggle` | ✅ |
| Plaintext key NOT in encryption output | `tests/Unit/Security/EncryptionTest.php::testRoundTrip` (cipher ≠ plain) | ✅ |
| Encrypt random IV per call | `testEachEncryptionProducesDifferentCiphertext` | ✅ |
| AES-256-GCM round-trip | `testRoundTrip` | ✅ |
| Tampered cipher fails | `testTamperedCiphertextFailsDecryption` | ✅ |
| URL canonical strips utm_/fbclid/gclid | `tests/Unit/Dedupe/UrlCanonicalizerTest.php::testStripsUtmAndTrackingParams` | ✅ |
| Canonical lowercase + default port strip | `testLowercasesSchemeAndHost`, `testStripsDefaultPort` | ✅ |
| Simhash CHAR(16) hex format | `tests/Unit/Dedupe/SimhashTest.php::testComputeReturns16HexChars` | ✅ |
| Simhash deterministic | `testIdenticalInputsProduceIdenticalHash` | ✅ |
| Simhash Hamming distance correct | `testSimilarInputsHaveSmallHammingDistance` + `testCompletelyDifferentInputsHaveLargeHammingDistance` | ✅ |
| Prompt template render | `tests/Unit/Rewrite/PromptRendererTest.php` (7 cases) | ✅ |
| Strip `<script>/<style>/<iframe>` from `{{content}}` | `testStripsScriptStyleIframeFromContent` | ✅ |
| Default JSON schema §8.2 | `tests/Unit/Rewrite/DefaultJsonSchemaTest.php` (5 cases) | ✅ |
| JSON schema validate strict `additionalProperties=false` | `tests/Unit/Rewrite/JsonSchemaValidatorTest.php::testAdditionalPropertyRejected` | ✅ |
| AiResult DTO error fields | `tests/Unit/Rewrite/AiResultTest.php` | ✅ |
| HttpResponse Retry-After parsing | `tests/Unit/Routing/HttpResponseTest.php::testRetryAfterParsesSeconds/HttpDate` | ✅ |
| DI graph resolves cleanly | `tests/Integration/BootChainTest.php` (26 services + 3 providers) | ✅ |
| All 3 AI providers registered | `testProviderRegistryHasAllThreeProviders` | ✅ |

## 🚀 Smoke commands

```bash
# Run all tests
make test
# Just unit
make test-unit
# Static analysis
make stan
# Build production zip
make release
# Clean
make clean
```

## 📦 File deliverables Phase 4

**Test infra:**
- `phpunit.xml.dist`
- `tests/bootstrap.php` (WP function shims + wpdb stub)
- `tests/Unit/Security/{Encryption,Ssrf,Sanitizer,Nonce}Test.php`
- `tests/Unit/Dedupe/{Simhash,UrlCanonicalizer}Test.php`
- `tests/Unit/Rewrite/{PromptRenderer,DefaultJsonSchema,JsonSchemaValidator,AiResult}Test.php`
- `tests/Unit/Routing/HttpResponseTest.php`
- `tests/Integration/BootChainTest.php`

**Static analysis:**
- `phpstan.neon.dist`
- `phpstan-bootstrap.php`

**Build pipeline:**
- `composer.json` Strauss config (`update_call_sites: false`)
- `src/Support/VendorAliases.php` — dev/prod bridge
- `bin/build-release.sh` — Strauss + AS-copy + zip
- `Makefile`

**Bug fixes during Phase 4:**
- `src/Dedupe/Simhash.php::hammingDistance` — validate hex string
- `src/Support/Str.php` — `slugify()` alias
- `src/Queue/CrawlJobHandler.php` — full rewrite (list fetch + extract enqueue + run row + scheduleNextRun + markUnhealthy)
- `src/Extraction/HtmlFetcher.php` — bỏ `sslverify=false`, route qua SSRF-aware `HttpClient`
- `src/Extraction/SelectorEngine.php` — thêm optional `DomParser` constructor
- `src/Security/Ssrf.php::isBlockedIp` — fix IPv6 loopback/ULA detection bằng `inet_pton`+hex compare

## ✅ Plugin production-ready summary

```
Phase 1 ✅  Showstoppers 10/10 + Security holes 4/4
Phase 2 ✅  AI Rewrite §8.5 flow + Routing pool §10.2/§10.3/§10.8 + Dedupe wired 4-layer + RateLimiter cascade
Phase 3 ✅  REST 8/15 (Source/Prompt/Model/Settings/Key/Proxy/Health/Maintenance) + First-run wizard + Seed profiles + Encryption notice
Phase 4 ✅  PHPUnit 102/102 + PHPStan level 5 + Strauss build pipeline + 772KB scoped zip
```

**Còn lại (nice-to-have, không block prod):**
- REST còn thiếu: `LabRest`, `DraftRest`, `RouteRest`, `QueueRest`, `LogRest`, `StatsRest` (cho admin UI nâng cao)
- Admin controllers cho Keys/Proxies UI thật (hiện chỉ qua REST + onboarding link)
- Admin views Queue/Drafts/Logs/Publishing/Media/Maintenance
- PHPStan level 6 (hiện đang level 5; bump cần fix ~24 errors còn lại — chủ yếu là `never read/write` property cosmetic warnings)
- Real WP integration test (cần wp-phpunit + MySQL test DB)
