<?php

declare(strict_types=1);

namespace OziCrawler\Db;

/**
 * Wrapper for wpdb to provide helper methods and clean interface
 */
class Database
{
    private \wpdb $wpdb;

    public function __construct()
    {
        global $wpdb;
        $this->wpdb = $wpdb;
    }

    /**
     * Get the table name with prefix.
     * Accepts either short ('logs') or fully-qualified ('ozc_logs') name.
     */
    public function prefix(string $table): string
    {
        if (str_starts_with($table, 'ozc_')) {
            return $this->wpdb->prefix . $table;
        }
        return $this->wpdb->prefix . 'ozc_' . $table;
    }

    /** Alias for prefix() — accepts 'logs' or 'ozc_logs'. */
    public function table(string $name): string
    {
        return $this->prefix($name);
    }

    /**
     * Get the wpdb instance
     */
    public function getWpdb(): \wpdb
    {
        return $this->wpdb;
    }

    /**
     * Execute dbDelta
     */
    public function delta(string $sql): void
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * Execute a query
     */
    public function query(string $query): int|bool
    {
        return $this->wpdb->query($query);
    }

    /**
     * Get a single row
     */
    public function getRow(string $query, string $output = OBJECT): array|object|null
    {
        return $this->wpdb->get_row($query, $output);
    }

    /**
     * Get multiple rows
     */
    public function getResults(string $query, string $output = OBJECT): array
    {
        return $this->wpdb->get_results($query, $output);
    }

    /**
     * Insert a row
     */
    public function insert(string $table, array $data, ?array $format = null): int|bool
    {
        $result = $this->wpdb->insert($this->prefix($table), $data, $format);
        if ($result === false) {
            return false;
        }
        return $this->wpdb->insert_id;
    }

    /**
     * Update rows
     */
    public function update(string $table, array $data, array $where, ?array $format = null, ?array $where_format = null): int|bool
    {
        return $this->wpdb->update($this->prefix($table), $data, $where, $format, $where_format);
    }

    /**
     * Delete rows
     */
    public function delete(string $table, array $where, ?array $where_format = null): int|bool
    {
        return $this->wpdb->delete($this->prefix($table), $where, $where_format);
    }
}
