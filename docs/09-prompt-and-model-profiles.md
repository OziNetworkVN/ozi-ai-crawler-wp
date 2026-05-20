# 09 — Prompt & Model Profiles

## 9.1 Tách bạch 3 lớp

```
PromptProfile (cách viết, output schema)
       │
       ▼
RouteRule  ──►  ModelProfile (provider, model, params)
       │
       ▼
KeyPool filter / Proxy policy
```

## 9.2 PromptProfile

### 9.2.1 Cấu trúc

```json
{
  "name": "Vietnamese News Rewrite",
  "description": "Rewrite news Việt, unique 70%, JSON strict",
  "system_prompt": "Bạn là biên tập viên tiếng Việt...",
  "user_prompt_template": "Viết lại bài sau theo phong cách bản địa, độ dài tương đương:\n\nTitle: {{title}}\n\nContent:\n{{content}}\n\nNgôn ngữ: {{language}}\n\nTrả về JSON theo schema được mô tả.",
  "output_json_schema": { ... JSON Schema Draft-07 ... },
  "variables_json": {
    "brand_voice": "tự nhiên, thân thiện",
    "min_length": 800
  }
}
```

### 9.2.2 System prompt template (chuẩn khuyến nghị)

```
Bạn là biên tập viên chuyên nghiệp.
NHIỆM VỤ:
1. Viết lại bài viết cho TỰ NHIÊN, KHÔNG sao chép nguyên văn.
2. Giữ nguyên ý nghĩa, fact, số liệu.
3. Output phải là JSON HỢP LỆ DUY NHẤT theo schema được mô tả ở user prompt.
4. KHÔNG được bọc JSON trong markdown code fence.
5. KHÔNG thêm bất kỳ text nào ngoài JSON.
6. Ngôn ngữ output: {{language}}.

QUY TẮC CHẤT LƯỢNG:
- Title hấp dẫn, dưới 70 ký tự.
- Content HTML hợp lệ, dùng <p>, <h2>, <h3>, <ul>, <ol>.
- KHÔNG dùng <script>, <iframe>, <style>.
- Excerpt 120–160 ký tự.
- SEO meta_title 50–65 ký tự, meta_description 140–160 ký tự.
- Tags 3–8 từ khoá ngắn.
```

### 9.2.3 Output JSON Schema mặc định plugin ship

```json
{
  "$schema": "http://json-schema.org/draft-07/schema#",
  "type": "object",
  "additionalProperties": false,
  "required": ["title", "content"],
  "properties": {
    "title": { "type": "string", "minLength": 5, "maxLength": 200 },
    "content": { "type": "string", "minLength": 200 },
    "excerpt": { "type": "string", "maxLength": 500 },
    "slug": { "type": "string" },
    "language": { "type": "string" },
    "seo": {
      "type": "object",
      "additionalProperties": false,
      "properties": {
        "meta_title": { "type": "string", "maxLength": 70 },
        "meta_description": { "type": "string", "maxLength": 200 },
        "keywords": { "type": "array", "items": { "type": "string" }, "maxItems": 20 }
      }
    },
    "social": {
      "type": "object",
      "additionalProperties": false,
      "properties": {
        "og_title": { "type": "string", "maxLength": 100 },
        "og_description": { "type": "string", "maxLength": 200 },
        "og_image_url": { "type": "string", "format": "uri" },
        "twitter_card": { "type": "string", "enum": ["summary","summary_large_image"] }
      }
    },
    "metadata": {
      "type": "object",
      "additionalProperties": false,
      "properties": {
        "categories": { "type": "array", "items": { "type": "string" } },
        "tags": { "type": "array", "items": { "type": "string" } }
      }
    },
    "extras": { "type": "object" }
  }
}
```

User có thể clone schema này và sửa.

### 9.2.4 Built-in prompt profiles (ship sẵn)

- `vi_news_rewrite_v1`
- `en_news_rewrite_v1`
- `vi_humanize_v1`
- `seo_safe_rewrite_v1`
- `listicle_compress_v1`
- `translate_and_rewrite_v1` (tham số `target_lang`)

User clone từ template để chỉnh.

## 9.3 ModelProfile

### 9.3.1 Cấu trúc

```json
{
  "name": "GPT-4o-mini cheap",
  "provider": "openai_compat",
  "endpoint": "https://api.openai.com",
  "model": "gpt-4o-mini",
  "params_json": {
    "temperature": 0.7,
    "top_p": 1.0,
    "max_tokens": 4096,
    "response_format": {"type": "json_object"}
  },
  "supports_json_mode": true,
  "timeout_seconds": 60
}
```

### 9.3.2 Provider endpoint suggestion

| Use case | provider | endpoint | model gợi ý |
|---|---|---|---|
| OpenAI native | openai_compat | https://api.openai.com | gpt-4o-mini |
| OpenRouter (nhiều free) | openai_compat | https://openrouter.ai/api | meta-llama/llama-3.1-8b-instruct:free |
| Groq (fast free) | openai_compat | https://api.groq.com/openai | llama-3.1-8b-instant |
| DeepSeek | openai_compat | https://api.deepseek.com | deepseek-chat |
| Together | openai_compat | https://api.together.xyz | meta-llama/Meta-Llama-3.1-8B-Instruct-Turbo |
| Gemini | gemini | (default) | gemini-2.0-flash |
| Anthropic | anthropic | (default) | claude-3-5-haiku-20241022 |
| Local Ollama | openai_compat | http://localhost:11434 | llama3.1:8b |
| vLLM self-host | openai_compat | http://...:8000 | (your model) |

### 9.3.3 Custom headers per provider

ModelProfile có optional `custom_headers_json`. Ví dụ OpenRouter:
```json
{
  "HTTP-Referer": "https://your-site.com",
  "X-Title": "OziCrawler"
}
```

## 9.4 RouteRule

### 9.4.1 Cấu trúc

```json
{
  "name": "VN tech sources → cheap rewrite",
  "priority": 50,
  "match": {
    "source_ids": [12, 13, 14],
    "source_url_pattern": null,
    "categories_any_of": ["Tech"],
    "language_in": ["vi"]
  },
  "prompt_profile_id": 5,
  "model_profile_id": 8,
  "fallback_model_profile_id": 9,
  "key_pool_filter": { "tags_any_of": ["free","openrouter"] },
  "proxy_policy": "auto"
}
```

### 9.4.2 Resolve algorithm

```
foreach RouteRule WHERE is_active=1 ORDER BY priority ASC, id ASC:
  if match(normalized_item, rule.match) → return rule
return default_route (source.default_prompt + source.default_model)
```

Match logic:
- AND giữa các field (source_ids, pattern, categories, language).
- `categories_any_of`, `tags_any_of`: OR trong từng list.
- `source_url_pattern`: regex.

## 9.5 Prompt versioning & rollback

- Mỗi lần edit prompt → tạo bản ghi `ozc_prompt_versions` (tương tự `source_versions`).
- UI có nút "Restore version".
- A/B test (phase 2): cho phép split traffic theo % giữa 2 prompt version.

## 9.6 Safety guard

- Plugin filter input trước khi render template: max length `{{content}}` cap (default 30,000 chars). Cắt ở ranh giới <p>.
- Strip `<script>`, `<style>`, `<iframe>` khỏi `{{content}}` trước khi nhét vào prompt.
- Refuse prompt injection patterns nổi tiếng? — KHÔNG. Plugin không scan, vì làm vậy dễ gây sai tích cực với content tin tức.

## 9.7 Preview/Test

Admin UI có chức năng **Try Prompt**:
- Chọn normalized item bất kỳ (hoặc paste).
- Chọn prompt + model.
- Run thử → hiển thị raw response + validate JSON + show parsed fields.
- KHÔNG ghi vào draft pipeline (chế độ dry-run).
