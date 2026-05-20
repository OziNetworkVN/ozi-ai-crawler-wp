<?php

declare(strict_types=1);

namespace OziCrawler\Draft;

use OziCrawler\Db\Database;
use OziCrawler\Rewrite\ModelProfile;
use OziCrawler\Rewrite\PromptProfile;

final class DraftService
{
    public function __construct(
        private DraftRepository $repository,
        private ?Database $db = null
    ) {}

    public function createFromNormalized(int $normalizedId, int $sourceId, ?int $blogId = null): Draft
    {
        $existing = $this->repository->findByNormalizedId($normalizedId);
        if ($existing) {
            return $existing;
        }

        $draft = new Draft(
            blog_id: $blogId,
            normalized_id: $normalizedId,
            source_id: $sourceId,
            state: DraftState::NEW
        );
        $this->repository->save($draft);
        return $draft;
    }

    public function find(int $draftId): ?Draft
    {
        return $this->repository->find($draftId);
    }

    public function transition(int $draftId, string $nextState, array $ctx = []): void
    {
        $draft = $this->repository->find($draftId);
        if (!$draft) {
            return;
        }

        $draft->state = $nextState;
        if (!empty($ctx)) {
            $draft->state_context = array_merge($draft->state_context, $ctx);
        }
        $this->repository->save($draft);
    }

    public function abandon(int $draftId, string $reason): void
    {
        $this->transition($draftId, DraftState::ABANDONED, ['abandon_reason' => $reason]);
    }

    public function fail(int $draftId, string $error): void
    {
        $draft = $this->repository->find($draftId);
        if (!$draft) return;

        $draft->state = DraftState::FAILED;
        $draft->last_error = $error;
        $draft->retry_count++;

        $history = $draft->state_context['error_history'] ?? [];
        $history[] = [
            'time'  => current_time('mysql', true),
            'error' => $error,
            'state' => $draft->state,
        ];
        if (count($history) > 20) {
            array_shift($history);
        }
        $draft->state_context['error_history'] = $history;

        $this->repository->save($draft);
    }

    /** Alias for clarity used by RewriteService. */
    public function markFailed(int $draftId, string $code, string $message): void
    {
        $this->fail($draftId, $code . ': ' . $message);
    }

    /**
     * Save rewritten output to the draft and transition to 'rewritten'.
     */
    public function updateRewritten(int $draftId, array $rewrittenJson, ?string $hash = null, ?string $simhash = null): void
    {
        $draft = $this->repository->find($draftId);
        if (!$draft) return;

        $draft->rewritten_json    = $rewrittenJson;
        $draft->rewritten_hash    = $hash;
        $draft->rewritten_simhash = $simhash;
        $draft->state             = DraftState::REWRITTEN;
        $this->repository->save($draft);
    }

    /**
     * Load the normalized item linked to a draft as an associative array.
     * Returns null if not found.
     */
    public function getNormalizedForDraft(int $draftId): ?array
    {
        if ($this->db === null) {
            return null;
        }
        $draft = $this->repository->find($draftId);
        if (!$draft) return null;

        global $wpdb;
        $table = $this->db->table('ozc_items_normalized');
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM `{$table}` WHERE id = %d", $draft->normalized_id),
            ARRAY_A
        );
        if (!$row) return null;

        $data = isset($row['data_json']) ? json_decode((string) $row['data_json'], true) : null;
        return is_array($data) ? $data : null;
    }

    /**
     * Resolve the prompt + model profiles for a draft.
     *
     * MVP: loads the source's default profiles. Full RouteResolver §9.4 is a
     * Phase 2 follow-up.
     *
     * @return array{0:?PromptProfile,1:?ModelProfile}
     */
    public function resolveProfiles(Draft $draft): array
    {
        if ($this->db === null) {
            return [null, null];
        }

        global $wpdb;
        $sourcesT = $this->db->table('ozc_sources');
        $source = $wpdb->get_row(
            $wpdb->prepare("SELECT default_prompt_profile_id, default_model_profile_id FROM `{$sourcesT}` WHERE id = %d", $draft->source_id),
            ARRAY_A
        );
        if (!$source) return [null, null];

        $promptId = (int) ($source['default_prompt_profile_id'] ?? 0);
        $modelId  = (int) ($source['default_model_profile_id'] ?? 0);

        return [
            $promptId ? $this->loadPrompt($promptId) : null,
            $modelId  ? $this->loadModel($modelId)   : null,
        ];
    }

    private function loadPrompt(int $id): ?PromptProfile
    {
        global $wpdb;
        $t = $this->db->table('ozc_prompt_profiles');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$t}` WHERE id = %d AND is_active = 1", $id), ARRAY_A);
        if (!$row) return null;
        return new PromptProfile(
            id: (int) $row['id'],
            name: (string) $row['name'],
            systemPrompt: (string) $row['system_prompt'],
            userPromptTemplate: (string) $row['user_prompt_template'],
            outputJsonSchema: (string) $row['output_json_schema'],
            variables: is_string($row['variables_json'] ?? null)
                ? (json_decode($row['variables_json'], true) ?: [])
                : [],
        );
    }

    private function loadModel(int $id): ?ModelProfile
    {
        global $wpdb;
        $t = $this->db->table('ozc_model_profiles');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$t}` WHERE id = %d AND is_active = 1", $id), ARRAY_A);
        if (!$row) return null;
        return new ModelProfile(
            id: (int) $row['id'],
            name: (string) $row['name'],
            provider: (string) $row['provider'],
            endpoint: $row['endpoint'] ?? null,
            model: (string) $row['model'],
            params: is_string($row['params_json'] ?? null)
                ? (json_decode($row['params_json'], true) ?: [])
                : [],
            supportsJsonMode: (bool) ($row['supports_json_mode'] ?? 1),
            timeoutSeconds: (int) ($row['timeout_seconds'] ?? 60),
        );
    }

    /**
     * Enqueue a publish job for this draft.
     */
    public function schedulePublish(int $draftId, ?int $whenTs = null): void
    {
        if ($this->db === null || !function_exists('as_schedule_single_action')) {
            return;
        }

        $when = $whenTs ?? time();
        global $wpdb;
        $jobsT = $this->db->table('ozc_publish_jobs');

        $wpdb->insert($jobsT, [
            'draft_id'     => $draftId,
            'status'       => 'queued',
            'attempt'      => 0,
            'scheduled_at' => gmdate('Y-m-d H:i:s', $when),
            'created_at'   => gmdate('Y-m-d H:i:s'),
        ]);

        as_schedule_single_action(
            $when,
            'ozc/publish/job',
            ['draft_id' => $draftId],
            'ozicrawler'
        );

        $this->transition($draftId, DraftState::ENQUEUED_PUBLISH, ['scheduled_publish_at' => $when]);
    }
}
