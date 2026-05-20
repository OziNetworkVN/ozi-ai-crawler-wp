<?php

declare(strict_types=1);

namespace OziCrawler\Settings;

class Settings
{
    private const OPTION_NAME = 'ozc_settings';

    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct()
    {
        $stored = get_option(self::OPTION_NAME, []);
        if (!is_array($stored)) {
            $stored = [];
        }
        $this->data = array_merge(Defaults::all(), $stored);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
        $this->save();
    }

    /** @param array<string, mixed> $settings */
    public function update(array $settings): void
    {
        $this->data = array_merge($this->data, $settings);
        $this->save();
    }

    public function reset(): void
    {
        $this->data = Defaults::all();
        $this->save();
    }

    private function save(): void
    {
        // Don't persist runtime-derived flags
        $persist = $this->data;
        unset($persist['encryption_key_defined']);
        update_option(self::OPTION_NAME, $persist);
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        // Always reflect current encryption status (derived, not stored)
        $this->data['encryption_key_defined'] = defined('OZC_ENCRYPTION_KEY');
        return $this->data;
    }
}
