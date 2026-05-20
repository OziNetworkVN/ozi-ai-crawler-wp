<?php

declare(strict_types=1);

namespace OziCrawler\Db\Migration;

use OziCrawler\Db\Database;

class V0001_InitSchema implements MigrationInterface
{
    public function getVersion(): int
    {
        return 1;
    }

    public function up(Database $db): void
    {
        $charset_collate = $db->getWpdb()->get_charset_collate();
        $prefix = $db->getWpdb()->prefix . 'ozc_';

        $sql = [];

        // 4.3.1 ozc_sources
        $sql[] = "CREATE TABLE `{$prefix}sources` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            blog_id INT UNSIGNED NULL,
            name VARCHAR(191) NOT NULL,
            slug VARCHAR(191) NOT NULL UNIQUE,
            adapter_id VARCHAR(64) NOT NULL,
            config_json LONGTEXT NOT NULL,
            status ENUM('active','paused','unhealthy','archived') NOT NULL DEFAULT 'paused',
            crawl_interval_seconds INT UNSIGNED NOT NULL DEFAULT 3600,
            rate_caps_json LONGTEXT NULL,
            default_prompt_profile_id BIGINT UNSIGNED NULL,
            default_model_profile_id BIGINT UNSIGNED NULL,
            last_run_at DATETIME NULL,
            next_run_at DATETIME NULL,
            health_score TINYINT NOT NULL DEFAULT 100,
            last_error VARCHAR(500) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at DATETIME NULL,
            KEY idx_status_next (status, next_run_at),
            KEY idx_adapter (adapter_id),
            KEY idx_blog (blog_id)
        ) $charset_collate;";

        // ozc_adapters — saved adapter templates (§4.2)
        $sql[] = "CREATE TABLE `{$prefix}adapters` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(64) NOT NULL UNIQUE,
            label VARCHAR(191) NOT NULL,
            kind ENUM('builtin','user_template') NOT NULL DEFAULT 'user_template',
            config_json LONGTEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) $charset_collate;";

        // 4.3.2 ozc_source_versions
        $sql[] = "CREATE TABLE `{$prefix}source_versions` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            source_id BIGINT UNSIGNED NOT NULL,
            config_json LONGTEXT NOT NULL,
            changed_by BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_source (source_id, created_at)
        ) $charset_collate;";

        // 4.3.3 ozc_runs
        $sql[] = "CREATE TABLE `{$prefix}runs` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            blog_id INT UNSIGNED NULL,
            source_id BIGINT UNSIGNED NOT NULL,
            status ENUM('queued','running','done','failed','partial') NOT NULL DEFAULT 'queued',
            started_at DATETIME NULL,
            finished_at DATETIME NULL,
            items_found INT UNSIGNED NOT NULL DEFAULT 0,
            items_new INT UNSIGNED NOT NULL DEFAULT 0,
            items_duplicate INT UNSIGNED NOT NULL DEFAULT 0,
            items_error INT UNSIGNED NOT NULL DEFAULT 0,
            error_summary VARCHAR(500) NULL,
            context_json LONGTEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_source_status (source_id, status, started_at)
        ) $charset_collate;";

        // 4.3.4 ozc_items_raw
        $sql[] = "CREATE TABLE `{$prefix}items_raw` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            blog_id INT UNSIGNED NULL,
            run_id BIGINT UNSIGNED NOT NULL,
            source_id BIGINT UNSIGNED NOT NULL,
            source_url TEXT NOT NULL,
            url_hash CHAR(40) NOT NULL,
            raw_fields_json LONGTEXT NOT NULL,
            html_snapshot_path VARCHAR(500) NULL,
            fetched_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_run (run_id),
            KEY idx_source_url (source_id, url_hash),
            UNIQUE KEY uniq_source_urlhash (source_id, url_hash)
        ) $charset_collate;";

        // 4.3.5 ozc_items_normalized
        $sql[] = "CREATE TABLE `{$prefix}items_normalized` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            blog_id INT UNSIGNED NULL,
            raw_id BIGINT UNSIGNED NOT NULL,
            source_id BIGINT UNSIGNED NOT NULL,
            source_url TEXT NOT NULL,
            url_hash CHAR(40) NOT NULL,
            title VARCHAR(500) NOT NULL,
            data_json LONGTEXT NOT NULL,
            content_hash CHAR(64) NOT NULL,
            simhash CHAR(16) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_url_hash (url_hash),
            KEY idx_content_hash (content_hash),
            KEY idx_simhash (simhash),
            KEY idx_blog (blog_id)
        ) $charset_collate;";

        // 4.3.6 ozc_drafts
        $sql[] = "CREATE TABLE `{$prefix}drafts` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            blog_id INT UNSIGNED NULL,
            normalized_id BIGINT UNSIGNED NOT NULL,
            source_id BIGINT UNSIGNED NOT NULL,
            state ENUM('new','enqueued_rewrite','rewriting','rewritten','enqueued_publish','publishing','published','failed','abandoned') NOT NULL DEFAULT 'new',
            state_context_json LONGTEXT NULL,
            rewritten_json LONGTEXT NULL,
            rewritten_hash CHAR(64) NULL,
            rewritten_simhash CHAR(16) NULL,
            retry_count INT UNSIGNED NOT NULL DEFAULT 0,
            scheduled_publish_at DATETIME NULL,
            published_post_id BIGINT UNSIGNED NULL,
            last_error VARCHAR(500) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_state (state),
            KEY idx_schedule (scheduled_publish_at),
            KEY idx_source (source_id),
            KEY idx_norm (normalized_id),
            KEY idx_blog (blog_id)
        ) $charset_collate;";

        // 4.3.7 ozc_rewrite_jobs
        $sql[] = "CREATE TABLE `{$prefix}rewrite_jobs` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            blog_id INT UNSIGNED NULL,
            draft_id BIGINT UNSIGNED NOT NULL,
            route_rule_id BIGINT UNSIGNED NULL,
            prompt_profile_id BIGINT UNSIGNED NOT NULL,
            model_profile_id BIGINT UNSIGNED NOT NULL,
            key_id BIGINT UNSIGNED NULL,
            proxy_id BIGINT UNSIGNED NULL,
            status ENUM('queued','running','done','failed','retry') NOT NULL DEFAULT 'queued',
            attempt INT UNSIGNED NOT NULL DEFAULT 0,
            request_json LONGTEXT NULL,
            response_json LONGTEXT NULL,
            error_code VARCHAR(50) NULL,
            error_message VARCHAR(1000) NULL,
            started_at DATETIME NULL,
            finished_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_draft (draft_id),
            KEY idx_status (status, created_at),
            KEY idx_key (key_id),
            KEY idx_model (model_profile_id)
        ) $charset_collate;";

        // 4.3.8 ozc_publish_jobs
        $sql[] = "CREATE TABLE `{$prefix}publish_jobs` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            blog_id INT UNSIGNED NULL,
            draft_id BIGINT UNSIGNED NOT NULL,
            status ENUM('queued','running','done','failed','retry','blocked_by_quota') NOT NULL DEFAULT 'queued',
            attempt INT UNSIGNED NOT NULL DEFAULT 0,
            scheduled_at DATETIME NOT NULL,
            started_at DATETIME NULL,
            finished_at DATETIME NULL,
            post_id BIGINT UNSIGNED NULL,
            error_code VARCHAR(50) NULL,
            error_message VARCHAR(1000) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_status_scheduled (status, scheduled_at),
            KEY idx_draft (draft_id)
        ) $charset_collate;";

        // 4.3.9 ozc_media_jobs
        $sql[] = "CREATE TABLE `{$prefix}media_jobs` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            blog_id INT UNSIGNED NULL,
            draft_id BIGINT UNSIGNED NOT NULL,
            source_url TEXT NOT NULL,
            url_hash CHAR(40) NOT NULL,
            role ENUM('featured','inline','gallery') NOT NULL DEFAULT 'inline',
            status ENUM('queued','running','done','failed','duplicate') NOT NULL DEFAULT 'queued',
            attempt INT UNSIGNED NOT NULL DEFAULT 0,
            attachment_id BIGINT UNSIGNED NULL,
            image_hash CHAR(64) NULL,
            bytes_original INT UNSIGNED NULL,
            bytes_webp INT UNSIGNED NULL,
            error_code VARCHAR(50) NULL,
            error_message VARCHAR(500) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_draft (draft_id),
            KEY idx_hash (image_hash),
            KEY idx_url_hash (url_hash)
        ) $charset_collate;";

        // 4.3.10 ozc_prompt_profiles
        $sql[] = "CREATE TABLE `{$prefix}prompt_profiles` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(191) NOT NULL UNIQUE,
            description VARCHAR(500) NULL,
            system_prompt LONGTEXT NOT NULL,
            user_prompt_template LONGTEXT NOT NULL,
            output_json_schema LONGTEXT NOT NULL,
            variables_json LONGTEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) $charset_collate;";

        // 4.3.11 ozc_model_profiles
        $sql[] = "CREATE TABLE `{$prefix}model_profiles` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(191) NOT NULL UNIQUE,
            provider ENUM('openai_compat','gemini','anthropic','custom') NOT NULL,
            endpoint VARCHAR(255) NULL,
            model VARCHAR(191) NOT NULL,
            params_json LONGTEXT NULL,
            supports_json_mode TINYINT(1) NOT NULL DEFAULT 1,
            timeout_seconds INT UNSIGNED NOT NULL DEFAULT 60,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) $charset_collate;";

        // 4.3.12 ozc_provider_keys
        $sql[] = "CREATE TABLE `{$prefix}provider_keys` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            label VARCHAR(191) NOT NULL,
            provider ENUM('openai_compat','gemini','anthropic','custom') NOT NULL,
            endpoint VARCHAR(255) NULL,
            key_cipher TEXT NOT NULL,
            key_iv VARCHAR(64) NOT NULL,
            key_tag VARCHAR(64) NOT NULL,
            key_fingerprint CHAR(16) NOT NULL,
            status ENUM('active','cooling','exhausted','invalid','banned','disabled') NOT NULL DEFAULT 'active',
            health_score TINYINT NOT NULL DEFAULT 100,
            scope_models_json LONGTEXT NULL,
            rate_caps_json LONGTEXT NULL,
            cooldown_until DATETIME NULL,
            last_used_at DATETIME NULL,
            last_error_code VARCHAR(50) NULL,
            last_error_at DATETIME NULL,
            proxy_id BIGINT UNSIGNED NULL,
            notes VARCHAR(500) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_provider_status (provider, status),
            KEY idx_cooldown (cooldown_until)
        ) $charset_collate;";

        // 4.3.13 ozc_proxies
        $sql[] = "CREATE TABLE `{$prefix}proxies` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            label VARCHAR(191) NOT NULL,
            type ENUM('http','https','socks5') NOT NULL DEFAULT 'http',
            host VARCHAR(191) NOT NULL,
            port INT UNSIGNED NOT NULL,
            username_cipher TEXT NULL,
            password_cipher TEXT NULL,
            iv VARCHAR(64) NULL,
            tag VARCHAR(64) NULL,
            status ENUM('active','cooling','dead','disabled') NOT NULL DEFAULT 'active',
            health_score TINYINT NOT NULL DEFAULT 100,
            cooldown_until DATETIME NULL,
            last_used_at DATETIME NULL,
            last_error_at DATETIME NULL,
            scope_json LONGTEXT NULL,
            notes VARCHAR(500) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_status (status),
            KEY idx_cooldown (cooldown_until)
        ) $charset_collate;";

        // 4.3.14 ozc_route_rules
        $sql[] = "CREATE TABLE `{$prefix}route_rules` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(191) NOT NULL,
            priority INT NOT NULL DEFAULT 100,
            match_json LONGTEXT NOT NULL,
            prompt_profile_id BIGINT UNSIGNED NOT NULL,
            model_profile_id BIGINT UNSIGNED NOT NULL,
            fallback_model_profile_id BIGINT UNSIGNED NULL,
            key_pool_filter_json LONGTEXT NULL,
            proxy_policy ENUM('auto','required','disabled') NOT NULL DEFAULT 'auto',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_priority (priority, is_active)
        ) $charset_collate;";

        // 4.3.15 ozc_dedupe_hashes
        $sql[] = "CREATE TABLE `{$prefix}dedupe_hashes` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            blog_id INT UNSIGNED NULL,
            scope ENUM('url','content_pre','content_post','image') NOT NULL,
            hash CHAR(64) NOT NULL,
            simhash CHAR(16) NULL,
            ref_table VARCHAR(64) NOT NULL,
            ref_id BIGINT UNSIGNED NOT NULL,
            source_id BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_scope_hash (scope, hash),
            KEY idx_simhash (scope, simhash),
            KEY idx_ref (ref_table, ref_id)
        ) $charset_collate;";

        // 4.3.16 ozc_rate_counters
        $sql[] = "CREATE TABLE `{$prefix}rate_counters` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            blog_id INT UNSIGNED NULL,
            scope ENUM('system','source','provider','model','key','publish') NOT NULL,
            scope_ref VARCHAR(100) NOT NULL,
            metric ENUM('crawl','rewrite','publish','request') NOT NULL,
            window_kind ENUM('minute','hour','day') NOT NULL,
            window_key CHAR(16) NOT NULL,
            counter INT UNSIGNED NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_counter (scope, scope_ref, metric, window_kind, window_key),
            KEY idx_window (window_kind, window_key)
        ) $charset_collate;";

        // 4.3.17 ozc_logs
        $sql[] = "CREATE TABLE `{$prefix}logs` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            blog_id INT UNSIGNED NULL,
            level ENUM('debug','info','notice','warning','error','critical') NOT NULL DEFAULT 'info',
            channel VARCHAR(64) NOT NULL,
            event VARCHAR(100) NOT NULL,
            message VARCHAR(1000) NULL,
            context_json LONGTEXT NULL,
            source_id BIGINT UNSIGNED NULL,
            draft_id BIGINT UNSIGNED NULL,
            job_id BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_channel_time (channel, created_at),
            KEY idx_level_time (level, created_at),
            KEY idx_source (source_id, created_at),
            KEY idx_draft (draft_id)
        ) $charset_collate;";

        // 4.3.18 ozc_audit
        $sql[] = "CREATE TABLE `{$prefix}audit` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            blog_id INT UNSIGNED NULL,
            user_id BIGINT UNSIGNED NULL,
            action VARCHAR(100) NOT NULL,
            target VARCHAR(100) NULL,
            before_json LONGTEXT NULL,
            after_json LONGTEXT NULL,
            ip VARCHAR(64) NULL,
            user_agent VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_user (user_id, created_at),
            KEY idx_action (action, created_at)
        ) $charset_collate;";

        foreach ($sql as $query) {
            $db->delta($query);
        }
    }
}
