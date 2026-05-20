<?php
/**
 * @var array<string, int>                       $stats
 * @var array<string, array<string, int>>        $queue
 * @var array<string, int>                       $drafts
 * @var array<string, int>                       $keys
 * @var array<string, int>                       $sources
 * @var array<int, array<string, mixed>>         $errors
 * @var array<string, mixed>                     $health
 * @var array<string, int>                       $counts
 * @var bool                                     $encryptionOk
 */
$adminBase = admin_url('admin.php?page=ozicrawler');
?>
<div class="wrap ozc-wrap">
    <h1><?php esc_html_e('OziCrawler Dashboard', 'ozicrawler'); ?></h1>

    <?php if (!$encryptionOk) : ?>
        <div class="notice notice-error inline">
            <p><strong><?php esc_html_e('Encryption disabled.', 'ozicrawler'); ?></strong>
            <?php esc_html_e('Add OZC_ENCRYPTION_KEY to wp-config.php to enable API key & proxy storage.', 'ozicrawler'); ?></p>
        </div>
    <?php endif; ?>

    <h2 class="ozc-section-header"><?php esc_html_e('Today (UTC)', 'ozicrawler'); ?></h2>
    <div class="ozc-grid cols-3">
        <div class="ozc-stat"><div class="ozc-stat-label"><?php esc_html_e('Crawls', 'ozicrawler'); ?></div><div class="ozc-stat-value"><?php echo number_format_i18n((int) $stats['crawl']); ?></div></div>
        <div class="ozc-stat"><div class="ozc-stat-label"><?php esc_html_e('Rewrites', 'ozicrawler'); ?></div><div class="ozc-stat-value"><?php echo number_format_i18n((int) $stats['rewrite']); ?></div></div>
        <div class="ozc-stat"><div class="ozc-stat-label"><?php esc_html_e('Publishes', 'ozicrawler'); ?></div><div class="ozc-stat-value"><?php echo number_format_i18n((int) $stats['publish']); ?></div></div>
    </div>

    <h2 class="ozc-section-header"><?php esc_html_e('Queue depth', 'ozicrawler'); ?></h2>
    <div class="ozc-grid cols-3">
        <?php foreach ($queue as $kind => $q) : ?>
        <div class="ozc-card">
            <h3 style="margin-bottom:8px;"><?php echo esc_html(ucfirst($kind)); ?></h3>
            <p>
                <span class="ozc-badge info"><?php esc_html_e('Queued', 'ozicrawler'); ?>: <?php echo (int) $q['queued']; ?></span>
                <span class="ozc-badge warning"><?php esc_html_e('Running', 'ozicrawler'); ?>: <?php echo (int) $q['running']; ?></span>
                <span class="ozc-badge error"><?php esc_html_e('Failed', 'ozicrawler'); ?>: <?php echo (int) $q['failed']; ?></span>
            </p>
            <p><a href="<?php echo esc_url($adminBase . '-queue'); ?>"><?php esc_html_e('Open queue →', 'ozicrawler'); ?></a></p>
        </div>
        <?php endforeach; ?>
    </div>

    <h2 class="ozc-section-header"><?php esc_html_e('Resources', 'ozicrawler'); ?></h2>
    <div class="ozc-grid cols-4">
        <div class="ozc-stat">
            <div class="ozc-stat-label"><?php esc_html_e('Sources', 'ozicrawler'); ?></div>
            <div class="ozc-stat-value"><?php echo number_format_i18n(array_sum($sources)); ?></div>
            <div class="ozc-stat-sub">
                <?php echo (int) $sources['active']; ?> active ·
                <?php echo (int) $sources['paused']; ?> paused ·
                <?php echo (int) $sources['unhealthy']; ?> unhealthy
            </div>
        </div>
        <div class="ozc-stat">
            <div class="ozc-stat-label"><?php esc_html_e('API Keys', 'ozicrawler'); ?></div>
            <div class="ozc-stat-value"><?php echo number_format_i18n(array_sum($keys)); ?></div>
            <div class="ozc-stat-sub">
                <?php echo (int) $keys['active']; ?> active ·
                <?php echo (int) $keys['cooling']; ?> cooling ·
                <?php echo (int) $keys['exhausted']; ?> exhausted
            </div>
        </div>
        <div class="ozc-stat">
            <div class="ozc-stat-label"><?php esc_html_e('Prompt Profiles', 'ozicrawler'); ?></div>
            <div class="ozc-stat-value"><?php echo number_format_i18n((int) $counts['prompts']); ?></div>
            <div class="ozc-stat-sub"><a href="<?php echo esc_url($adminBase . '-prompts'); ?>"><?php esc_html_e('Manage', 'ozicrawler'); ?></a></div>
        </div>
        <div class="ozc-stat">
            <div class="ozc-stat-label"><?php esc_html_e('Model Profiles', 'ozicrawler'); ?></div>
            <div class="ozc-stat-value"><?php echo number_format_i18n((int) $counts['models']); ?></div>
            <div class="ozc-stat-sub"><a href="<?php echo esc_url($adminBase . '-models'); ?>"><?php esc_html_e('Manage', 'ozicrawler'); ?></a></div>
        </div>
    </div>

    <h2 class="ozc-section-header"><?php esc_html_e('Drafts', 'ozicrawler'); ?></h2>
    <div class="ozc-grid cols-3">
        <div class="ozc-stat"><div class="ozc-stat-label"><?php esc_html_e('Pending', 'ozicrawler'); ?></div><div class="ozc-stat-value"><?php echo number_format_i18n((int) $drafts['new'] + (int) $drafts['rewriting']); ?></div></div>
        <div class="ozc-stat"><div class="ozc-stat-label"><?php esc_html_e('Awaiting publish', 'ozicrawler'); ?></div><div class="ozc-stat-value"><?php echo number_format_i18n((int) $drafts['rewritten'] + (int) $drafts['publishing']); ?></div></div>
        <div class="ozc-stat"><div class="ozc-stat-label"><?php esc_html_e('Published / Failed', 'ozicrawler'); ?></div><div class="ozc-stat-value"><?php echo number_format_i18n((int) $drafts['published']); ?> / <?php echo number_format_i18n((int) $drafts['failed']); ?></div></div>
    </div>

    <h2 class="ozc-section-header"><?php esc_html_e('Recent errors', 'ozicrawler'); ?></h2>
    <div class="ozc-card">
        <?php if (empty($errors)) : ?>
            <p class="ozc-empty"><?php esc_html_e('No recent errors. 🟢', 'ozicrawler'); ?></p>
        <?php else : ?>
            <table class="widefat striped ozc-table">
                <thead><tr>
                    <th><?php esc_html_e('When', 'ozicrawler'); ?></th>
                    <th><?php esc_html_e('Level', 'ozicrawler'); ?></th>
                    <th><?php esc_html_e('Channel', 'ozicrawler'); ?></th>
                    <th><?php esc_html_e('Event', 'ozicrawler'); ?></th>
                    <th><?php esc_html_e('Message', 'ozicrawler'); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($errors as $e) : ?>
                    <tr>
                        <td class="muted"><?php echo esc_html((string) $e['created_at']); ?></td>
                        <td><span class="ozc-badge error"><?php echo esc_html((string) $e['level']); ?></span></td>
                        <td><?php echo esc_html((string) $e['channel']); ?></td>
                        <td><?php echo esc_html((string) $e['event']); ?></td>
                        <td><?php echo esc_html((string) ($e['message'] ?? '')); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p><a href="<?php echo esc_url($adminBase . '-logs'); ?>"><?php esc_html_e('View all logs →', 'ozicrawler'); ?></a></p>
        <?php endif; ?>
    </div>

    <h2 class="ozc-section-header"><?php esc_html_e('Health snapshot', 'ozicrawler'); ?></h2>
    <div class="ozc-card">
        <pre style="margin:0;max-height:240px;overflow:auto;font-size:11px;"><?php echo esc_html((string) wp_json_encode($health, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); ?></pre>
    </div>
</div>
