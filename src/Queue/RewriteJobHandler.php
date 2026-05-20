<?php

declare(strict_types=1);

namespace OziCrawler\Queue;

use OziCrawler\Rewrite\RewriteService;
use Throwable;

class RewriteJobHandler
{
    public function __construct(
        protected RewriteService $rewriteService
    ) {}

    public function handle(array $args): void
    {
        $draftId = $args['draft_id'] ?? 0;
        $attempt = $args['attempt'] ?? 0;

        if (!$draftId) {
            return;
        }

        try {
            $this->rewriteService->dispatch($draftId, $attempt);
        } catch (Throwable $e) {
            // Check if we should retry manually as per §11.6 or let AS handle it
            // The doc says: as_schedule_single_action(time() + backoff($attempt), $hook, $args + ['attempt' => $attempt+1], 'ozicrawler');
            
            $maxRetries = 5;
            if ($attempt < $maxRetries) {
                $delay = $this->getBackoff($attempt);
                as_schedule_single_action(
                    time() + $delay,
                    'ozc/rewrite/job',
                    ['draft_id' => $draftId, 'attempt' => $attempt + 1],
                    QueueBootstrapper::GROUP
                );
            }
            
            throw $e;
        }
    }

    protected function getBackoff(int $attempt): int
    {
        return match ($attempt) {
            0 => 30,
            1 => 120,
            2 => 600,
            3 => 1800,
            4 => 7200,
            default => 0,
        };
    }
}
