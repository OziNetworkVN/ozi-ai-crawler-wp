# 08 — AI Rewrite Engine

## 8.1 Mục tiêu

- Rewrite content (hoặc transform khác) bằng AI.
- **Bắt buộc output JSON theo schema** do prompt profile định nghĩa.
- Multi-provider (OpenAI-compat / Gemini / Anthropic).
- Multi-key rotation, multi-proxy rotation.
- Failure classification + retry policy theo loại lỗi.
- Fallback model khi primary fail.

## 8.2 JSON output contract (CHỐT — KHÔNG ĐƯỢC ĐỔI)

Mặc định plugin yêu cầu AI trả **đúng** schema sau (user có thể custom thêm field qua prompt profile, nhưng các field core phải giữ):

```json
{
  "title": "string",
  "content": "string (HTML cho content_html)",
  "excerpt": "string (optional)",
  "slug": "string (optional, fallback từ title)",
  "language": "string (ISO 639-1, optional)",
  "seo": {
    "meta_title": "string",
    "meta_description": "string",
    "keywords": ["string"]
  },
  "social": {
    "og_title": "string",
    "og_description": "string",
    "og_image_url": "string (optional)",
    "twitter_card": "summary_large_image | summary (optional)"
  },
  "metadata": {
    "categories": ["string"],
    "tags": ["string"]
  },
  "extras": {
    "any_custom_field": "value"
  }
}
```

User có thể **tuỳ biến** schema trong `prompt_profile.output_json_schema` (JSON Schema Draft-07). Plugin validate strict trước khi save.

## 8.3 Prompt template variables

Plugin expose các biến cho prompt template:

| Token | Mô tả |
|---|---|
| `{{title}}` | Title gốc |
| `{{content}}` | content_html gốc |
| `{{content_text}}` | text gốc |
| `{{language}}` | language |
| `{{categories}}` | csv |
| `{{tags}}` | csv |
| `{{source_url}}` | URL gốc |
| `{{source_domain}}` | domain |
| `{{author}}` | tác giả |
| `{{published_at}}` | ngày gốc |
| `{{site_name}}` | bloginfo('name') |
| `{{custom.*}}` | từ variables_json của profile |

Template rendering: simple mustache replace, **escape** không cần (AI input).

## 8.4 Provider abstraction

```php
namespace OziCrawler\Rewrite\Provider;

interface AiProvider {
    public function id(): string;                           // 'openai_compat','gemini','anthropic'
    public function callJson(
        ModelProfile $model,
        ProviderKey $key,
        ?Proxy $proxy,
        SystemPrompt $system,
        UserPrompt $user,
        JsonSchema $schema
    ): AiResult;
}
```

`AiResult`:
```php
final class AiResult {
    public string $rawText;
    public array $parsedJson;
    public bool $jsonValid;
    public ?string $errorCode;
    public ?string $errorMessage;
    public int $httpStatus;
    public float $durationMs;
    public ?int $retryAfterSeconds; // từ header 429
}
```

### 8.4.1 OpenAI-compatible

Endpoint: `{$endpoint}/v1/chat/completions` (cho phép override endpoint để dùng OpenRouter / Groq / DeepSeek / Together / Ollama / vLLM).

Request:
```json
{
  "model": "{model}",
  "messages": [
    { "role": "system", "content": "{system_prompt}" },
    { "role": "user", "content": "{user_prompt}" }
  ],
  "temperature": 0.7,
  "top_p": 1.0,
  "max_tokens": 4096,
  "response_format": { "type": "json_object" }
}
```

- Nếu model không support `response_format` → fallback: append system prompt yêu cầu JSON strict + parse defensive.

### 8.4.2 Gemini

Endpoint: `https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent?key={api_key}`

Request:
```json
{
  "contents": [
    { "role": "user", "parts": [{"text": "{user_prompt}"}] }
  ],
  "systemInstruction": { "parts": [{"text": "{system_prompt}"}] },
  "generationConfig": {
    "responseMimeType": "application/json",
    "responseSchema": { ... },
    "temperature": 0.7
  }
}
```

### 8.4.3 Anthropic

Endpoint: `https://api.anthropic.com/v1/messages`

Header: `x-api-key`, `anthropic-version: 2023-06-01`.

Request:
```json
{
  "model": "{model}",
  "max_tokens": 4096,
  "system": "{system_prompt}",
  "messages": [{"role":"user","content":"{user_prompt}"}],
  "temperature": 0.7
}
```

Anthropic chưa native JSON mode → enforce qua prompt + regex extract JSON đầu tiên hợp lệ.

## 8.5 Flow rewrite job

```
RewriteService::execute($draftId):
  1. Load draft → load normalized.
  2. RouteResolver::resolve(normalized) → RouteRule
  3. Lấy PromptProfile + ModelProfile từ rule (hoặc default source).
  4. RateLimiter::allow('rewrite', system|source|provider|model|key)
     - Nếu không qua → reschedule với delay.
  5. KeyPool::acquire(provider, model_scope, route_filter) → ProviderKey
     - Nếu không có key healthy → reschedule + log warning.
  6. ProxyPool::acquire(key, route.proxy_policy) → Proxy|null
  7. Render prompt template với normalized.
  8. Provider::callJson(...)
  9. Validate JSON schema.
 10. Dedupe layer 3 (post-rewrite content simhash) → nếu trùng cao thì:
     - mark draft 'abandoned' với reason='dup_post_rewrite' OR
     - retry với prompt variant (config).
 11. Save vào Draft.rewritten_json + tính rewritten_hash/simhash.
 12. Transition draft → 'rewritten'.
 13. Schedule publish_job theo lịch.
 14. Update counters (rate_counters).
 15. Update KeyPool health (success).
```

## 8.6 JSON schema validation

- Library: `opis/json-schema` (composer) hoặc port nội bộ.
- Strict mode: `additionalProperties = false` cho object core.
- Fail validate:
  - Retry với strict reminder prompt phụ ("Your previous response was invalid JSON. Return ONLY JSON matching schema.").
  - Sau N=2 retry vẫn fail → mark `ai_invalid_json`, abandon hoặc fallback model.

## 8.7 Fallback model

`RouteRule.fallback_model_profile_id`: nếu primary fail với `ai_rate_limit`, `ai_invalid_json`, `network_timeout` quá N lần → switch sang fallback model. Log `rewrite.fallback_used`.

## 8.8 Concurrency control

- Action Scheduler: số concurrent action mặc định 1. Tăng qua filter `action_scheduler_queue_runner_concurrent_batches`.
- Khuyến nghị: 3–5 concurrent rewrite trên VPS 2 vCPU.
- Per-provider concurrency cap riêng (config) để tránh ban.

## 8.9 Timeout

- HTTP timeout = `ModelProfile.timeout_seconds` (default 60).
- Action Scheduler task timeout: 300s default.
- Nếu provider trả slowly: log `rewrite.slow_response` nếu > 30s.

## 8.10 Logging request/response

- Log full request (sanitize key) + response vào `ozc_rewrite_jobs.request_json` / `response_json`.
- Cleanup theo TTL (default 14 ngày).
- Có toggle `log_full_payload` (default ON) — tắt nếu site cực nhiều job.

## 8.11 Token estimation (lightweight, không phải cost)

Plugin **không** tính cost (theo yêu cầu). Nhưng nên đo độ dài request/response để debug:
- `prompt_chars` và `response_chars` lưu vào `response_json` summary.
- KHÔNG tính USD, không hiển thị cost.

## 8.12 Provider-specific quirks (note cho dev)

- OpenRouter: support nhiều free model (e.g. `meta-llama/llama-3.1-8b-instruct:free`). Header `HTTP-Referer` và `X-Title` nên set.
- Groq: rate limit theo TPM/RPM rất khắt. Limiter phải xài per-key.
- Gemini: free tier có RPD limit (50/day per key cho 1 số model). Limiter day window phải chính xác.
- Anthropic: không có JSON mode native, dùng tool calling hoặc prompt enforce.

## 8.13 Idempotency

- `rewrite_job` idempotent theo `(draft_id, attempt)`. Không re-run cùng attempt 2 lần.
- Khi worker pick: lock row bằng `UPDATE ... WHERE status='queued'`.
