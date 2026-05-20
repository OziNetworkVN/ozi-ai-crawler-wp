<?php

declare(strict_types=1);

namespace OziCrawler\Settings;

class Settings
{
    private const OPTION_NAME = 'ozc_settings';
    private array $data = [];

    public function __construct()
    {
        $this->data = get_option(self::OPTION_NAME, []);
        $this->data = array_merge(Defaults::all(), $this->data);
    }

    /**
     * Get a setting value
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    /**
     * Set a setting value
     */
    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
        $this->save();
    }

    /**
     * Update multiple settings
     */
    public function update(array $settings): void
    {
        $this->data = array_merge($this->data, $settings);
        $this->save();
    }

    /**
     * Save settings to DB
     */
    private function save(): void
    {
        update_option(self::OPTION_NAME, $this->data);
    }

    /**
     * Get all settings
     */
    public function all(): array
    {
        return $this->data;
    }
}
