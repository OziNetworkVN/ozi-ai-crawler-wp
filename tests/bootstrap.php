<?php
/**
 * PHPUnit bootstrap — pure-unit + integration mode (no real WP).
 * Provides minimal WP function stubs needed by tests.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__) . '/');
}

require dirname(__DIR__) . '/vendor/autoload.php';

if (!defined('OBJECT'))    { define('OBJECT',    'OBJECT'); }
if (!defined('ARRAY_A'))   { define('ARRAY_A',   'ARRAY_A'); }
if (!defined('DAY_IN_SECONDS'))  { define('DAY_IN_SECONDS',  86400); }
if (!defined('HOUR_IN_SECONDS')) { define('HOUR_IN_SECONDS', 3600); }

// Stub wpdb class so DI graph can resolve.
if (!class_exists('wpdb', false)) {
    class wpdb {
        public string $prefix = 'wp_';
        public int $insert_id = 1;
        public function prepare($q, ...$a) { return $q; }
        public function query($q) { return 0; }
        public function get_row($q, $o = OBJECT) { return null; }
        public function get_results($q, $o = OBJECT) { return []; }
        public function get_var($q) { return 0; }
        public function insert($t, $d, $f = null) { return 1; }
        public function update($t, $d, $w, $df = null, $wf = null) { return 1; }
        public function delete($t, $w, $wf = null) { return 1; }
        public function get_charset_collate() { return 'DEFAULT CHARSET=utf8mb4'; }
    }
}
if (!isset($GLOBALS['wpdb'])) {
    $GLOBALS['wpdb'] = new wpdb();
}

// ----- WP function shims -----
if (!function_exists('wp_parse_url')) {
    function wp_parse_url(string $url, int $component = -1)
    {
        return $component === -1 ? parse_url($url) : parse_url($url, $component);
    }
}
if (!function_exists('wp_json_encode')) {
    function wp_json_encode($data, int $options = 0)
    {
        return json_encode($data, $options | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($str): string
    {
        $str = is_scalar($str) ? (string) $str : '';
        $str = strip_tags($str);
        $str = preg_replace('/[\r\n\t\0\x0B]+/', ' ', $str) ?? '';
        return trim(preg_replace('/\s+/', ' ', $str) ?? '');
    }
}
if (!function_exists('sanitize_textarea_field')) {
    function sanitize_textarea_field($str): string {
        return is_scalar($str) ? trim(strip_tags((string) $str)) : '';
    }
}
if (!function_exists('esc_url_raw')) {
    function esc_url_raw($url): string {
        if (!is_string($url)) return '';
        $url = trim($url);
        if (!preg_match('#^https?://#i', $url)) return '';
        return filter_var($url, FILTER_SANITIZE_URL) ?: '';
    }
}
if (!function_exists('absint')) { function absint($v): int { return abs((int) $v); } }
if (!function_exists('sanitize_title')) {
    function sanitize_title($str): string {
        $str = is_scalar($str) ? (string) $str : '';
        $str = strtolower($str);
        $str = preg_replace('/[^a-z0-9\-]+/i', '-', $str) ?? '';
        return trim($str, '-');
    }
}
if (!function_exists('wp_kses_post'))   { function wp_kses_post($c): string { return is_string($c) ? $c : ''; } }
if (!function_exists('apply_filters'))  { function apply_filters($tag, $value, ...$rest) { return $value; } }
if (!function_exists('do_action'))      { function do_action(...$a) {} }
if (!function_exists('add_action'))     { function add_action(...$a) {} }
if (!function_exists('add_filter'))     { function add_filter(...$a) {} }
if (!function_exists('remove_action'))  { function remove_action(...$a) {} }
if (!function_exists('register_rest_route')) { function register_rest_route(...$a) {} }
if (!function_exists('get_bloginfo'))   { function get_bloginfo($key = 'name'): string { return 'Test Site'; } }
if (!function_exists('home_url'))       { function home_url($path = ''): string { return 'http://example.test' . $path; } }
if (!function_exists('current_time'))   { function current_time($f, $gmt = 0): string { return gmdate('Y-m-d H:i:s'); } }
if (!function_exists('get_current_blog_id')) { function get_current_blog_id() { return 1; } }
if (!function_exists('get_current_user_id')) { function get_current_user_id() { return 1; } }
if (!function_exists('is_admin'))       { function is_admin() { return false; } }
if (!function_exists('is_multisite'))   { function is_multisite() { return false; } }
if (!function_exists('get_option'))     { function get_option($k, $d = false) { return $d; } }
if (!function_exists('update_option'))  { function update_option(...$a) { return true; } }
if (!function_exists('plugin_dir_url')) { function plugin_dir_url($f) { return 'http://test/'; } }
if (!function_exists('plugin_dir_path')){ function plugin_dir_path($f) { return dirname($f) . '/'; } }
if (!function_exists('plugin_basename')){ function plugin_basename($f) { return basename($f); } }
if (!function_exists('current_user_can')) { function current_user_can($c) { return true; } }
if (!function_exists('wp_roles'))       { function wp_roles() { return new class { public $roles = []; }; } }
if (!function_exists('get_role'))       { function get_role($r) { return null; } }
if (!function_exists('as_schedule_recurring_action')) { function as_schedule_recurring_action(...$a) {} }
if (!function_exists('as_schedule_single_action'))    { function as_schedule_single_action(...$a) {} }
if (!function_exists('as_unschedule_all_actions'))    { function as_unschedule_all_actions(...$a) {} }
if (!function_exists('as_has_scheduled_action'))      { function as_has_scheduled_action(...$a) { return false; } }
if (!function_exists('as_get_scheduled_actions'))     { function as_get_scheduled_actions(...$a) { return []; } }
if (!function_exists('as_enqueue_async_action'))      { function as_enqueue_async_action(...$a) {} }
