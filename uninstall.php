<?php
/**
 * OziCrawler Uninstall — see docs/04-database-schema.md §4.6
 *
 * - Default: keep all data (option ozc_uninstall_purge=false).
 * - If purge enabled: drop all ozc_* tables, options, capability, uploads.
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$purge = (bool) get_option('ozc_uninstall_purge', false);

if (!$purge) {
    return;
}

global $wpdb;

$tables = [
    'ozc_sources',
    'ozc_source_versions',
    'ozc_adapters',
    'ozc_runs',
    'ozc_items_raw',
    'ozc_items_normalized',
    'ozc_drafts',
    'ozc_rewrite_jobs',
    'ozc_publish_jobs',
    'ozc_media_jobs',
    'ozc_prompt_profiles',
    'ozc_model_profiles',
    'ozc_provider_keys',
    'ozc_proxies',
    'ozc_route_rules',
    'ozc_dedupe_hashes',
    'ozc_rate_counters',
    'ozc_logs',
    'ozc_audit',
];

foreach ($tables as $t) {
    $name = $wpdb->prefix . $t;
    $wpdb->query("DROP TABLE IF EXISTS `{$name}`");
}

// Delete plugin options
$options = [
    'ozc_db_version',
    'ozc_settings',
    'ozc_uninstall_purge',
    'ozc_onboarding_completed',
    'ozc_legal_accepted_at',
    'ozc_seed_done',
];
foreach ($options as $opt) {
    delete_option($opt);
}

// Remove capability
foreach (wp_roles()->roles as $name => $_def) {
    $role = get_role($name);
    if ($role && $role->has_cap('manage_ozicrawler')) {
        $role->remove_cap('manage_ozicrawler');
    }
}

// Remove uploads directory (best-effort)
$uploads = wp_get_upload_dir();
$dir = trailingslashit($uploads['basedir']) . 'ozicrawler';
if (is_dir($dir)) {
    $it = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
        \RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $path) {
        $path->isDir() ? @rmdir($path->getPathname()) : @unlink($path->getPathname());
    }
    @rmdir($dir);
}
