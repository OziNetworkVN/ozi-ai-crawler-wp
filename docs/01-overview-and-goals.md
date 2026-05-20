# 01 — Overview & Goals

## 1.1 Sản phẩm là gì

**OziCrawler** là một WordPress plugin biến site WordPress thành một **content operations engine**:

```
[Source] → [Crawl] → [Extract] → [Normalize] → [Draft] → [AI Rewrite (JSON-strict)] → [Schedule] → [Publish]
                                       ↑                          ↑
                                  [Mapping rules]            [Prompt + Model + Key + Proxy routing]
```

Plugin **không** chỉ là tool crawl. Nó là một mini pipeline:
- Quản lý nguồn (source) qua adapter hoặc cấu hình selector thủ công.
- Bốc tách dữ liệu (có Extraction Lab để test selector thủ công).
- Sinh draft nội bộ (không tạo `wp_posts` quá sớm).
- AI rewrite theo prompt profile + model profile + routing rule.
- Multi-key + multi-proxy rotation, healthcheck từng key.
- Rate limit nhiều tầng (system/source/provider/key) theo CPM/CPH/CPD.
- Drip publishing (rải bài theo lịch, tránh spam).
- Media pipeline: dedupe, WebP convert, disable sub-sizes.
- Logging, cleanup, observability.

## 1.2 Mục tiêu chính

- **G1**: Plug-and-play vào WordPress site bất kỳ, không cần access server (compatible shared host).
- **G2**: Crawl ổn định nhiều nguồn cùng lúc, có retry và failure classification.
- **G3**: Rewrite content qua AI theo prompt profile, **bắt buộc output JSON schema**.
- **G4**: Quản lý API key & proxy theo pool, rotate thông minh, đánh dấu key chết.
- **G5**: Rate limit chặt để không bị provider ban / không spam site.
- **G6**: Dedupe đa tầng — không bao giờ publish bài trùng.
- **G7**: Media tối ưu (WebP, disable WP sub-sizes), kiểm soát storage growth.
- **G8**: Observability tốt — biết job nào fail, fail vì sao.
- **G9**: Architecture cho phép tách worker ra ngoài WordPress khi scale.

## 1.3 Non-goals

- **NG1**: KHÔNG làm visual scraper / auto CSS selector AI. User nhập selector thủ công.
- **NG2**: KHÔNG làm cost/billing accounting. User tự kiểm soát.
- **NG3**: KHÔNG làm headless render phase 1. Chỉ HTTP fetch + DOM parse.
- **NG4**: KHÔNG tích hợp sâu Yoast/Rank Math. Chỉ optional map meta key.
- **NG5**: KHÔNG làm marketplace adapter / share template phase 1.

## 1.4 Persona & use case

### U1 — Content operator
Vận hành nhiều site SEO. Cần auto-crawl tin từ nhiều nguồn, rewrite bằng AI cho unique, publish drip 30 bài/ngày/site.

### U2 — Niche site builder
Site chuyên 1 chủ đề. Crawl một vài nguồn cố định, rewrite theo prompt brand voice, publish slow but steady.

### U3 — Aggregator / news portal
Tổng hợp tin nhiều nguồn, ưu tiên dedupe canonical, rewrite optional.

### U4 — Developer tự host
Cắm API key OpenRouter/Groq/Gemini free, dùng proxy pool, tận dụng free quota.

## 1.5 Yêu cầu phi chức năng

| Loại | Yêu cầu |
|---|---|
| Performance admin | Admin page load < 800ms cả khi có 100k bản ghi log |
| Scaling | Hỗ trợ ít nhất 10k items raw / ngày trên VPS 2 vCPU 4GB |
| Reliability | Job fail có log rõ lý do, retry tự động theo loại lỗi |
| Storage | Auto cleanup log/raw HTML/temp media theo TTL |
| Security | Tất cả admin action có nonce + capability check; key/proxy mã hoá at rest |
| Compatibility | WP 6.2+, PHP 8.1+, MySQL 5.7+ |
| i18n | Sẵn sàng dịch (text domain `ozicrawler`) |

## 1.6 KPI để biết plugin "đạt"

- ≥ 95% job rewrite hoàn thành mà không cần can thiệp thủ công.
- < 1% bài publish bị trùng nội dung (sau dedupe layer).
- ≥ 99% featured image được tải/convert WebP thành công.
- Admin queue page load < 500ms với 50k jobs.
- Zero duplicate cron schedule sau deactivate/reactivate plugin.
