# 24 — Roadmap (Phase MVP → V3)

## 24.1 Phase 1 — MVP (4–6 tuần)

**Mục tiêu**: chạy end-to-end với 1 site, 1–3 nguồn, 1–2 provider AI, không bug chặn.

### Scope
- [x] Plugin bootstrap, autoload, migration.
- [x] DB schema v1 (tất cả bảng ở `04-database-schema.md`).
- [x] Settings page + capability + encryption.
- [x] Source CRUD + Generic adapter (list + single).
- [x] Extraction Lab UI + REST.
- [x] Mapping + Transform pipeline.
- [x] Normalize + Dedupe Layer 1 (URL canonical) + Layer 2 (content hash + simhash exact).
- [x] Draft pipeline (state machine).
- [x] Prompt profile + Model profile CRUD.
- [x] Route rule CRUD.
- [x] AI provider: OpenAI-compat (đủ cho OpenRouter/Groq/DeepSeek/Together).
- [x] Key pool + Proxy pool CRUD.
- [x] Rate limiter (system + source) — 3 cửa sổ.
- [x] Queue + Action Scheduler bundle.
- [x] Failure taxonomy + retry chính.
- [x] Publish flow + drip publishing (rate mode).
- [x] SEO meta default + head injector.
- [x] Media pipeline: download + WebP + disable sub-sizes + image hash dedupe.
- [x] Logs + audit + cleanup daily.
- [x] Admin pages: Dashboard, Sources, Lab, Prompts, Models, Routes, Keys, Proxies, Queue, Drafts, Logs, Publishing, Media, Settings, Maintenance.
- [x] Health endpoint.

### Out of scope MVP
- A/B prompt versioning runtime.
- Multi-site network.
- Headless render.
- pHash image.
- External worker.
- Webhook alert Slack/Telegram.
- Marketplace adapter share.

### Định nghĩa "Done MVP"
- Crawl 1 nguồn → rewrite → publish 30 bài/ngày drip, 7 ngày liên tiếp không crash.
- Acceptance criteria ở `25-acceptance-criteria.md` pass 100%.

## 24.2 Phase 2 — V2 vận hành được (4–6 tuần sau MVP)

**Mục tiêu**: production-grade, scale, dễ vận hành.

### Scope
- [ ] Provider Gemini + Anthropic.
- [ ] Prompt versioning + restore.
- [ ] Slot-based publishing.
- [ ] Manual review mode + Diff viewer.
- [ ] Per-provider/model circuit breaker.
- [ ] Per-key health detail + reset tools.
- [ ] Per-proxy health + auto re-test.
- [ ] Stats charts (24h/7d).
- [ ] Errors trend page.
- [ ] Dead letter queue UI + requeue.
- [ ] Bulk import key/proxy.
- [ ] Export/Import config JSON.
- [ ] Webhook alert (Slack/Discord/Telegram, generic webhook).
- [ ] pHash image dedupe (optional toggle).
- [ ] Dedupe canonical map (cross-domain).
- [ ] Custom adapter template save & reuse.
- [ ] Yoast/Rank Math/SEOPress alias toggles.
- [ ] WPML/Polylang language hook (basic).
- [ ] CSV export logs/audit.
- [ ] CLI: `wp ozc source run`, `wp ozc cleanup`, `wp ozc requeue`.

## 24.3 Phase 3 — V3 scale & ecosystem (8–12 tuần)

**Mục tiêu**: scale ngang, mở rộng provider, multi-site.

### Scope
- [ ] External worker bridge (HTTP API + auth token).
- [ ] Multisite network activate + shared pools.
- [ ] Headless render service hook (Browserless/Playwright bridge).
- [ ] Adapter marketplace (export/import JSON template).
- [ ] OpenAPI spec + JS SDK admin.
- [ ] React/Vue mini admin (optional, không bắt buộc).
- [ ] AB prompt test với split traffic.
- [ ] Source schema diff detection (cảnh báo khi site đổi HTML).
- [ ] Vector embedding dedupe (semantic similarity).
- [ ] Translate provider abstraction tách khỏi rewrite.
- [ ] Webhook trigger publish (external CMS push).
- [ ] CDN purge integration (Bunny, Cloudflare, AWS).
- [ ] Custom post type support per source.
- [ ] User role mapping per source.

## 24.4 Priority matrix (cho dev quyết định khi conflict)

| Feature | Effort | Impact | Priority MVP? |
|---|---|---|---|
| Source CRUD + Lab | M | High | YES |
| Mapping/Transform | M | High | YES |
| AI Rewrite (OpenAI-compat) | M | Critical | YES |
| Key pool rotation | M | Critical | YES |
| Proxy pool | S | High | YES |
| Rate limiter | M | Critical | YES |
| Publish drip | S | High | YES |
| Media WebP + disable sizes | M | High | YES |
| Dedupe L1+L2 exact | S | High | YES |
| Dedupe L2 simhash | M | High | YES |
| Dedupe L3 post-rewrite | M | Medium | YES |
| Dedupe L4 image hash | S | High | YES |
| Logs + Audit + Cleanup | M | High | YES |
| Gemini/Anthropic provider | M | Medium | NO (V2) |
| Slot publishing | S | Medium | NO (V2) |
| Manual review | M | Medium | NO (V2) |
| Webhook alert | S | Medium | NO (V2) |
| pHash dedupe | M | Low | NO (V2/V3) |
| External worker | L | High (scale) | NO (V3) |
| Multisite | L | Medium | NO (V3) |

## 24.5 Release plan

- v0.1.0: skeleton + DB migration + Settings + Capability.
- v0.2.0: Source + Lab + Extract end-to-end.
- v0.3.0: Mapping + Normalize + Dedupe L1+L2.
- v0.4.0: Prompt/Model profiles + Route + OpenAI-compat provider.
- v0.5.0: Key/Proxy pool + Rate limiter.
- v0.6.0: Queue + Action Scheduler + Failure taxonomy.
- v0.7.0: Publish + SEO meta + Drip.
- v0.8.0: Media pipeline + WebP + Disable sub-sizes.
- v0.9.0: Logs + Audit + Cleanup + Health.
- v0.9.5: Polish UI + Tests + Docs.
- v1.0.0: MVP release.
