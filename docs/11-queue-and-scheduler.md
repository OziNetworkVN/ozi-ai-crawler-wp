# 11 — Queue & Scheduler

## 11.1 Stack

- **Action Scheduler** (bundle vào plugin qua composer hoặc require library trực tiếp).
- Group name: `ozicrawler`.
- WP-Cron chỉ làm 2 việc:
  1. Heartbeat 1 phút → kích activate Action Scheduler runner nếu site ít traffic.
  2. Daily cleanup hook backup.

## 11.2 Hook names

| Hook | Trigger | Args |
|---|---|---|
| `ozc/heartbeat` | mỗi 1 phút (WP-Cron) | — |
| `ozc/crawl/source` | scheduled per source | `source_id` |
| `ozc/crawl/extract_item` | per URL từ crawl run | `run_id, source_id, url` |
| `ozc/rewrite/job` | per draft | `draft_id, attempt` |
| `ozc/publish/job` | per draft | `draft_id, scheduled_at` |
| `ozc/media/job` | per image | `media_job_id` |
| `ozc/cleanup/daily` | mỗi 24h | — |
| `ozc/cleanup/hourly` | mỗi 1h | — |
| `ozc/health/recompute` | mỗi 15 phút | — |

## 11.3 Enqueue API

```php
as_enqueue_async_action('ozc/rewrite/job', ['draft_id'=>$id,'attempt'=>0], 'ozicrawler');
as_schedule_single_action($whenTs, 'ozc/publish/job', ['draft_id'=>$id], 'ozicrawler');
as_schedule_recurring_action(time(), 60, 'ozc/heartbeat', [], 'ozicrawler');
```

## 11.4 Worker concurrency

- Action Scheduler default: 1 batch concurrent, batch size 25, time limit 30s.
- Plugin override qua filter:
```php
add_filter('action_scheduler_queue_runner_concurrent_batches', fn() => 3);
add_filter('action_scheduler_queue_runner_batch_size', fn() => 20);
add_filter('action_scheduler_queue_runner_time_limit', fn() => 60);
```

Khuyến nghị config theo VPS:
| VPS | concurrent | batch | time_limit |
|---|---|---|---|
| 1 vCPU 1GB | 1 | 10 | 30 |
| 2 vCPU 4GB | 3 | 20 | 60 |
| 4 vCPU 8GB | 5 | 30 | 90 |

## 11.5 Heartbeat job

`ozc/heartbeat`:
1. Tìm `ozc_sources` có `status=active` và `next_run_at <= NOW()`.
2. Với mỗi source: enqueue `ozc/crawl/source`.
3. Tìm `ozc_publish_jobs` `status=queued AND scheduled_at <= NOW()` → đảm bảo có action scheduled.
4. Recover stuck jobs: `running` quá 5x time_limit → reset về `queued`.

## 11.6 Job retry policy

Mỗi job handler:
```php
try {
    Service::execute($args);
} catch (TransientException $e) {
    throw $e; // Action Scheduler sẽ mark failed; ta enqueue retry
} catch (Throwable $e) {
    Log::error(...);
    if (shouldRetry($e, $attempt)) {
        as_schedule_single_action(time() + backoff($attempt), $hook, $args + ['attempt' => $attempt+1], 'ozicrawler');
    } else {
        markAbandoned();
    }
}
```

Backoff:
```
attempt 0 → delay 30s
attempt 1 → delay 120s
attempt 2 → delay 600s
attempt 3 → delay 1800s
attempt 4 → delay 7200s
attempt 5 → abandoned
```

Cap retry mặc định 5. Một số lỗi (4xx auth) không retry.

## 11.7 Idempotency

- Hook name + args là idempotency key. `as_schedule_single_action` với `$unique=true` option.
- Khi enqueue rewrite/publish: check tồn tại pending action với cùng `(hook,args)`:
```php
$existing = as_get_scheduled_actions([
  'hook' => 'ozc/rewrite/job',
  'args' => ['draft_id'=>$id,'attempt'=>0],
  'status'=>'pending'
], 'ids');
if (empty($existing)) as_enqueue_async_action(...);
```

## 11.8 Priority

Action Scheduler không có priority native. Workaround:
- Tạo group riêng cho priority cao: `ozicrawler_priority`.
- Heartbeat kiểm tra group này trước (vì có ít action hơn nên drain nhanh).
- Phase 2: implement priority queue qua bảng riêng nếu cần.

## 11.9 Stuck job recovery

- Action Scheduler tự reset claim sau 5 phút inactive.
- Plugin thêm 1 lớp: heartbeat scan `ozc_rewrite_jobs / ozc_publish_jobs / ozc_media_jobs` có `status='running'` > 10 phút → reset về `queued`, log warning.

## 11.10 Plugin activation/deactivation

```php
register_activation_hook(__FILE__, function() {
    if (!as_has_scheduled_action('ozc/heartbeat')) {
        as_schedule_recurring_action(time(), 60, 'ozc/heartbeat', [], 'ozicrawler');
    }
    if (!as_has_scheduled_action('ozc/cleanup/daily')) {
        as_schedule_recurring_action(strtotime('tomorrow 03:00'), DAY_IN_SECONDS, 'ozc/cleanup/daily', [], 'ozicrawler');
    }
    if (!as_has_scheduled_action('ozc/cleanup/hourly')) {
        as_schedule_recurring_action(time(), HOUR_IN_SECONDS, 'ozc/cleanup/hourly', [], 'ozicrawler');
    }
});

register_deactivation_hook(__FILE__, function() {
    as_unschedule_all_actions(null, [], 'ozicrawler');
});
```

## 11.11 Observability

- Admin page **Queue** show:
  - Pending count theo hook.
  - Failed count.
  - Running count.
  - Throughput 1h/24h.
- Link tới Action Scheduler admin (Tools → Scheduled Actions).
