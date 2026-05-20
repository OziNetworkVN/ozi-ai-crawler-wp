<?php

declare(strict_types=1);

namespace OziCrawler\Observability;

/** No-op logger for tests or boot-fail scenarios. */
final class NullLogger implements Logger
{
    public function log(string $level, string $channel, string $event, ?string $message = null, array $context = []): void {}
    public function debug(string $channel, string $event, ?string $message = null, array $context = []): void {}
    public function info(string $channel, string $event, ?string $message = null, array $context = []): void {}
    public function notice(string $channel, string $event, ?string $message = null, array $context = []): void {}
    public function warning(string $channel, string $event, ?string $message = null, array $context = []): void {}
    public function error(string $channel, string $event, ?string $message = null, array $context = []): void {}
    public function critical(string $channel, string $event, ?string $message = null, array $context = []): void {}
}
