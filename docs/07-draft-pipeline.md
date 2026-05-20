# 07 — Draft Pipeline

## 7.1 Vì sao có Draft nội bộ (không tạo wp_posts ngay)

- Crawl lỗi nhiều, AI fail nhiều. Nếu tạo `wp_posts` ngay sẽ bẩn DB.
- Dễ retry, đổi prompt/model.
- Dễ dedupe sau rewrite.
- Dễ thực thi quota publish riêng biệt.
- Dễ moderation manual review.

## 7.2 State machine

```
                                    ┌─────────┐
                                    │   new   │
                                    └────┬────┘
                                         │ enqueue rewrite
                                         ▼
                            ┌───────────────────────┐
                            │  enqueued_rewrite      │
                            └──────────┬─────────────┘
                                       │ worker pick
                                       ▼
                                ┌──────────────┐
                                │  rewriting    │
                                └──┬────────┬───┘
                                   │ ok      │ fail (retry)
                                   ▼         ▼
                          ┌────────────┐  ┌────────────┐
                          │ rewritten  │  │   failed   │
                          └──────┬─────┘  └────────────┘
                                 │ enqueue publish (theo schedule)
                                 ▼
                       ┌──────────────────────┐
                       │  enqueued_publish    │
                       └──────────┬───────────┘
                                  ▼
                              ┌──────────┐
                              │publishing │
                              └────┬──┬───┘
                                   │  │
                                ok ▼  ▼ fail
                            ┌──────────┐  ┌────────┐
                            │published │  │ failed │
                            └──────────┘  └────────┘
```

Đặc biệt:
- `abandoned`: hết retry budget.
- `blocked_by_quota`: publish job skip vì quota → reschedule.

## 7.3 Service API

```php
DraftService::createFromNormalized(int $normalizedId, int $sourceId): Draft;
DraftService::transition(int $draftId, DraftState $next, array $ctx = []): void;
DraftService::scheduleRewrite(int $draftId, ?RouteRule $rule): void;
DraftService::schedulePublish(int $draftId, \DateTimeImmutable $when): void;
DraftService::retry(int $draftId): void;
DraftService::abandon(int $draftId, string $reason): void;
```

## 7.4 Retry budget

- `retry_count` mặc định cap = 5.
- Nếu vượt → `abandoned`.
- Mỗi failure ghi `last_error`, `state_context_json.error_history[]` (cap 20 entries).

## 7.5 Manual review mode

Nếu setting `moderation_mode = manual_review`:
- Khi `rewritten` → KHÔNG tự enqueue publish.
- Trạng thái: `rewritten` chờ admin bấm Approve.
- Có queue page **Review** cho admin xem JSON output, sửa, approve → publish.

## 7.6 Snapshot integrity

- Khi `rewritten` xong, lưu cả `rewritten_json` (output AI) và `request_json` của job rewrite vào `ozc_rewrite_jobs`.
- Draft chỉ giữ `rewritten_json` mới nhất (override khi retry).
- Lịch sử full lưu ở `rewrite_jobs`.

## 7.7 Lock & concurrency

- Khi pick draft để rewrite → lock optimistic bằng update `state` từ `enqueued_rewrite` → `rewriting` với điều kiện `state = 'enqueued_rewrite'`. Nếu affected_rows = 0 → worker khác đã lấy, skip.
- Tương tự cho publish.

## 7.8 Cleanup

- Draft `published` quá X ngày (config, default 90) → có thể prune `state_context_json` lớn (nhưng giữ draft record).
- Draft `abandoned` quá Y ngày (default 30) → soft delete.
- Raw item (`ozc_items_raw`) giữ tối thiểu Z ngày (default 14), sau đó xoá theo cleanup.

## 7.9 Idempotency

- Khi tạo draft, key idempotent = `normalized_id`. UNIQUE constraint nếu cần.
- Khi enqueue rewrite/publish job: dùng `as_enqueue_async_action` + `unique` flag (Action Scheduler hỗ trợ unique args), tránh duplicate.
