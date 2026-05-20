<?php

declare(strict_types=1);

namespace OziCrawler\Observability;

use OziCrawler\Db\Database;

/**
 * DB-backed logger writing to {prefix}ozc_logs.
 * Spec: docs/15-logging-and-cleanup.md
 *
 * Uses an in-process buffer flushed at shutdown or at threshold.
 */
final class DbLogger implements Logger
{
    private const FLUSH_THRESHOLD = 25;
    private array $buffer = [];
    private bool $shutdownRegistered = false;

    public function __construct(
        private Database $db,
        private bool $debugEnabled = false
    ) {}

    public function log(string $level, string $channel, string $event, ?string $message = null, array $context = []): void
    {
        if ($level === 'debug' && !$this->debugEnabled) {
            return;
        }

        // Strip secrets from context
        $sanitized = $this->stripSecrets($context);

        $this->buffer[] = [
            'level'        => $level,
            'channel'      => substr($channel, 0, 64),
            'event'        => substr($event, 0, 100),
            'message'      => $message !== null ? substr($message, 0, 1000) : null,
            'context_json' => $sanitized ? wp_json_encode($sanitized) : null,
            'source_id'    => isset($context['source_id']) ? (int) $context['source_id'] : null,
            'draft_id'     => isset($context['draft_id']) ? (int) $context['draft_id'] : null,
            'job_id'       => isset($context['job_id']) ? (int) $context['job_id'] : null,
            'blog_id'      => function_exists('get_current_blog_id') ? get_current_blog_id() : null,
            'created_at'   => gmdate('Y-m-d H:i:s'),
        ];

        if (count($this->buffer) >= self::FLUSH_THRESHOLD) {
            $this->flush();
        }

        $this->ensureShutdownFlush();
    }

    public function debug(string $channel, string $event, ?string $message = null, array $context = []): void
    {
        $this->log('debug', $channel, $event, $message, $context);
    }

    public function info(string $channel, string $event, ?string $message = null, array $context = []): void
    {
        $this->log('info', $channel, $event, $message, $context);
    }

    public function notice(string $channel, string $event, ?string $message = null, array $context = []): void
    {
        $this->log('notice', $channel, $event, $message, $context);
    }

    public function warning(string $channel, string $event, ?string $message = null, array $context = []): void
    {
        $this->log('warning', $channel, $event, $message, $context);
    }

    public function error(string $channel, string $event, ?string $message = null, array $context = []): void
    {
        $this->log('error', $channel, $event, $message, $context);
    }

    public function critical(string $channel, string $event, ?string $message = null, array $context = []): void
    {
        $this->log('critical', $channel, $event, $message, $context);
    }

    public function flush(): void
    {
        if (empty($this->buffer)) {
            return;
        }
        foreach ($this->buffer as $row) {
            $this->db->insert('logs', $row);
        }
        $this->buffer = [];
    }

    private function ensureShutdownFlush(): void
    {
        if ($this->shutdownRegistered) {
            return;
        }
        $this->shutdownRegistered = true;
        register_shutdown_function([$this, 'flush']);
    }

    private function stripSecrets(array $ctx): array
    {
        $out = [];
        foreach ($ctx as $k => $v) {
            $lk = strtolower((string) $k);
            if (in_array($lk, ['api_key', 'key', 'password', 'secret', 'token', 'authorization', 'bearer'], true)) {
                $out[$k] = '***';
            } else {
                $out[$k] = is_scalar($v) || is_array($v) ? $v : (string) $v;
            }
        }
        return $out;
    }
}
