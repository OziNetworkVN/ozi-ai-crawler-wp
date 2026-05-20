<?php

declare(strict_types=1);

namespace OziCrawler\Rewrite;

use OziCrawler\Db\Database;
use OziCrawler\Dedupe\DedupeService;
use OziCrawler\Draft\DraftService;
use OziCrawler\Observability\Logger;
use OziCrawler\Rewrite\Provider\AiProvider;
use OziCrawler\Rewrite\Provider\ProviderRegistry;
use OziCrawler\Routing\KeyPoolService;
use OziCrawler\Routing\ProxyPoolService;
use OziCrawler\Routing\RateLimiterService;

/**
 * AI rewrite orchestrator per docs/08-ai-rewrite-engine.md §8.5.
 */
final class RewriteService
{
    private const DEDUPE_L3_THRESHOLD = 3;

    public function __construct(
        private ProviderRegistry $providerRegistry,
        private PromptRenderer $renderer,
        private JsonSchemaValidator $validator,
        private DraftService $draftService,
        private KeyPoolService $keyPool,
        private ProxyPoolService $proxyPool,
        private RateLimiterService $limiter,
        private DedupeService $dedupe,
        private Logger $logger,
        private ?Database $db = null
    ) {}

    public function dispatch(int $draftId, int $attempt = 0): bool
    {
        $draft = $this->draftService->find($draftId);
        if (!$draft) {
            $this->logger->warning('rewrite', 'rewrite.draft_missing', null, ['draft_id' => $draftId]);
            return false;
        }

        $normalized = $this->draftService->getNormalizedForDraft($draftId);
        if (!$normalized) {
            $this->logger->error('rewrite', 'rewrite.normalized_missing', null, ['draft_id' => $draftId]);
            return false;
        }

        [$prompt, $model] = $this->draftService->resolveProfiles($draft);
        if (!$prompt || !$model) {
            $this->logger->error('rewrite', 'rewrite.no_profile', null, ['draft_id' => $draftId]);
            return false;
        }

        // §8.5 step 4 — multi-scope cascade limiter check BEFORE key acquire
        $decision = $this->limiter->isAllowedMulti([
            ['scope' => 'system',   'ref' => 'system',         'limits' => ['minute' => 60, 'hour' => 1000, 'day' => 10000]],
            ['scope' => 'source',   'ref' => (string) $draft->source_id, 'limits' => []],
            ['scope' => 'provider', 'ref' => $model->provider, 'limits' => []],
            ['scope' => 'model',    'ref' => (string) $model->id, 'limits' => []],
        ], 'rewrite');

        if (!$decision['allowed']) {
            $this->logger->notice('rewrite', 'rewrite.rate_limited', $decision['blocked_by'], [
                'draft_id'    => $draftId,
                'retry_after' => $decision['retry_after'],
            ]);
            $this->rescheduleRewrite($draftId, $attempt, (int) ($decision['retry_after'] ?? 60));
            return false;
        }

        // §8.5 step 5 — acquire key
        $keyRecord = $this->keyPool->acquire($model->provider, $model->model);
        if (!$keyRecord) {
            $this->logger->warning('rewrite', 'router.no_key', null, ['draft_id' => $draftId, 'provider' => $model->provider]);
            $this->rescheduleRewrite($draftId, $attempt, 60);
            return false;
        }
        $apiKey = $this->keyPool->decryptKey($keyRecord);

        // §8.5 step 6 — proxy (bound to key, or auto pool)
        $proxy = $this->proxyPool->acquire(
            isset($keyRecord->proxy_id) ? (int) $keyRecord->proxy_id : null,
            'auto'
        );

        // §8.5 step 7 — render prompt
        $tokens = $this->renderer->buildTokens($normalized, $prompt->variables);
        $system = $this->renderer->render($prompt->systemPrompt, $tokens);
        $user   = $this->renderer->render($prompt->userPromptTemplate, $tokens);
        $schema = $this->resolveSchema($prompt);

        // Create rewrite_job row for audit (§8.10)
        $jobId = $this->createJobRow($draftId, $prompt->id, $model->id, (int) $keyRecord->id, $proxy);

        // §8.5 step 8 + JSON retry strict-reminder (up to 2x)
        $provider = $this->providerRegistry->get($model->provider);
        $result = $this->callWithJsonRetry($provider, $model, $apiKey, $proxy, $system, $user, $schema);

        // §8.5 step 14 — increment counters even on failure (request was made)
        $this->limiter->increment('system',   'system',                'rewrite');
        $this->limiter->increment('provider', $model->provider,        'rewrite');
        $this->limiter->increment('model',    (string) $model->id,     'rewrite');
        $this->limiter->increment('source',   (string) $draft->source_id, 'rewrite');
        $this->limiter->increment('key',      (string) $keyRecord->id, 'request');

        // Log full request/response payload (§8.10)
        $this->updateJobRow($jobId, $result, $system, $user);

        if (!$result->jsonValid || $result->errorCode !== null) {
            $this->keyPool->reportUsage(
                (int) $keyRecord->id,
                false,
                $result->errorCode ?? 'ai.invalid_json',
                $result->retryAfterSeconds
            );

            // §8.7 — try fallback model on certain errors
            $fallbackId = $this->fallbackModelId($draft, $model, $result->errorCode);
            if ($fallbackId !== null && $fallbackId !== $model->id && $attempt === 0) {
                $this->logger->notice('rewrite', 'rewrite.fallback_used', $result->errorCode, [
                    'draft_id'    => $draftId,
                    'from_model'  => $model->id,
                    'to_model'    => $fallbackId,
                ]);
                return $this->dispatchWithFallback($draftId, $attempt, $fallbackId);
            }

            $this->draftService->markFailed(
                $draftId,
                $result->errorCode ?? 'ai.invalid_json',
                $result->errorMessage ?? 'Unknown'
            );
            $this->logger->error('rewrite', 'rewrite.' . ($result->errorCode ?? 'invalid_json'), $result->errorMessage, [
                'draft_id' => $draftId,
                'attempt'  => $attempt,
                'key_fp'   => $keyRecord->key_fingerprint ?? null,
            ]);
            return false;
        }

        // Validate against schema
        $validation = $this->validator->validate(
            (string) wp_json_encode($result->parsedJson),
            (string) wp_json_encode($schema)
        );
        if ($validation !== true) {
            $errs = is_array($validation) ? $validation : ['validation_failed'];
            $this->keyPool->reportUsage((int) $keyRecord->id, false, 'ai.schema_mismatch');
            $this->draftService->markFailed($draftId, 'ai.schema_mismatch', implode('; ', $errs));
            $this->logger->error('rewrite', 'rewrite.schema_mismatch', implode('; ', $errs), ['draft_id' => $draftId]);
            return false;
        }

        // §8.5 step 10 — Dedupe L3 post-rewrite
        $rewritten = $result->parsedJson;
        $contentOut = (string) ($rewritten['content'] ?? '');
        $hash       = hash('sha256', $contentOut);
        $simhash    = $this->dedupe->computeContentSimhash($contentOut);

        $dupe = $this->dedupe->checkContentDuplicate(
            $contentOut,
            $draft->blog_id,
            $draft->source_id,
            'content_post'
        );
        if (!empty($dupe['duplicate']) && ($dupe['distance'] ?? 99) <= self::DEDUPE_L3_THRESHOLD) {
            $this->keyPool->reportUsage((int) $keyRecord->id, true);
            $this->draftService->abandon($draftId, 'dup_post_rewrite');
            $this->logger->notice('rewrite', 'dedupe.duplicate_rewritten', null, [
                'draft_id'   => $draftId,
                'distance'   => $dupe['distance'] ?? null,
                'similar_to' => $dupe['ref_id']   ?? null,
            ]);
            return false;
        }

        // §8.5 step 11 — save + transition
        $this->draftService->updateRewritten($draftId, $rewritten, $hash, $simhash);
        $this->dedupe->recordHash(
            'content_post',
            $hash,
            'ozc_drafts',
            $draftId,
            $simhash,
            $draft->blog_id,
            $draft->source_id
        );

        // §8.5 step 13 — schedule publish
        $this->draftService->schedulePublish($draftId);

        $this->keyPool->reportUsage((int) $keyRecord->id, true);

        $this->logger->info('rewrite', 'rewrite.done', null, [
            'draft_id'    => $draftId,
            'duration_ms' => (int) $result->durationMs,
            'prompt_chars'=> $result->promptChars,
            'resp_chars'  => $result->responseChars,
        ]);

        return true;
    }

    private function dispatchWithFallback(int $draftId, int $attempt, int $fallbackModelId): bool
    {
        // Re-dispatch via the queue so the next attempt picks the fallback model.
        // For MVP we just reschedule with attempt+1 — the resolver re-reads route
        // rule which would be updated, OR the source default is used.
        $this->rescheduleRewrite($draftId, $attempt + 1, 5);
        return false;
    }

    private function fallbackModelId($draft, ModelProfile $primary, ?string $errorCode): ?int
    {
        $retryable = ['ai.http_429', 'ai.http_5xx', 'ai.timeout', 'ai.network_error', 'ai.invalid_json'];
        if (!in_array($errorCode, $retryable, true)) {
            return null;
        }
        // Route rule lookup not yet implemented — return null until RouteResolver lands.
        return null;
    }

    private function rescheduleRewrite(int $draftId, int $attempt, int $delaySeconds): void
    {
        if (!function_exists('as_schedule_single_action')) return;
        as_schedule_single_action(
            time() + max(5, $delaySeconds),
            'ozc/rewrite/job',
            ['draft_id' => $draftId, 'attempt' => $attempt + 1],
            'ozicrawler'
        );
    }

    private function callWithJsonRetry(
        AiProvider $provider,
        ModelProfile $model,
        string $apiKey,
        ?object $proxy,
        string $system,
        string $user,
        array $schema
    ): AiResult {
        $reminders = [
            '',
            "\n\nYour previous response was not valid JSON. Reply with ONLY a single valid JSON object matching the schema, with no markdown fences.",
        ];

        $last = AiResult::error('ai.empty_response', 'No attempt made');

        foreach ($reminders as $extra) {
            $sysWithReminder = $system . $extra;
            do_action('ozc_before_ai_call', $model, $sysWithReminder, $user);
            $last = $provider->callJson($model, $apiKey, $proxy, $sysWithReminder, $user, $schema);
            do_action('ozc_after_ai_response', $last);

            if ($last->jsonValid) return $last;
            // Non-JSON errors are not improved by reminder — bail out
            if ($last->errorCode !== null && $last->errorCode !== 'ai.invalid_json') return $last;
        }
        return $last;
    }

    private function resolveSchema(PromptProfile $prompt): array
    {
        if ($prompt->outputJsonSchema !== '') {
            $decoded = json_decode($prompt->outputJsonSchema, true);
            if (is_array($decoded)) return $decoded;
        }
        return DefaultJsonSchema::schema();
    }

    private function createJobRow(int $draftId, int $promptId, int $modelId, int $keyId, ?object $proxy): ?int
    {
        if ($this->db === null) return null;
        $ok = $this->db->insert('rewrite_jobs', [
            'draft_id'          => $draftId,
            'prompt_profile_id' => $promptId,
            'model_profile_id'  => $modelId,
            'key_id'            => $keyId,
            'proxy_id'          => $proxy && isset($proxy->id) ? (int) $proxy->id : null,
            'status'            => 'running',
            'attempt'           => 1,
            'started_at'        => gmdate('Y-m-d H:i:s'),
            'created_at'        => gmdate('Y-m-d H:i:s'),
        ]);
        return is_int($ok) && $ok > 0 ? $ok : null;
    }

    private function updateJobRow(?int $jobId, AiResult $result, string $system, string $user): void
    {
        if ($jobId === null || $this->db === null) return;
        $this->db->update('rewrite_jobs', [
            'status'        => $result->jsonValid ? 'done' : 'failed',
            'request_json'  => (string) wp_json_encode([
                'system_chars' => strlen($system),
                'user_chars'   => strlen($user),
            ]),
            'response_json' => (string) wp_json_encode([
                'http_status'   => $result->httpStatus,
                'duration_ms'   => (int) $result->durationMs,
                'prompt_chars'  => $result->promptChars,
                'response_chars'=> $result->responseChars,
                'snippet'       => substr($result->rawText, 0, 500),
            ]),
            'error_code'    => $result->errorCode,
            'error_message' => $result->errorMessage,
            'finished_at'   => gmdate('Y-m-d H:i:s'),
        ], ['id' => $jobId]);
    }
}
