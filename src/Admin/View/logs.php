<?php
/** @var array $rows */
/** @var string $level */
/** @var string $channel */
$levels   = ['', 'debug', 'info', 'notice', 'warning', 'error', 'critical'];
$channels = ['', 'crawl', 'extract', 'mapping', 'dedupe', 'rewrite', 'publish', 'media', 'router', 'cron', 'admin'];
$levelColors = ['debug' => '#aaa', 'info' => '#2271b1', 'notice' => '#666', 'warning' => '#dba617', 'error' => '#d63638', 'critical' => '#a00'];
?>
<div class="wrap">
    <h1><?php esc_html_e('Logs', 'ozicrawler'); ?>
        <a class="page-title-action" href="<?php echo esc_url(rest_url('ozicrawler/v1/logs/export.csv')); ?>"><?php esc_html_e('Export CSV', 'ozicrawler'); ?></a>
    </h1>

    <form method="get" style="margin:1em 0;">
        <input type="hidden" name="page" value="ozicrawler-logs">
        <label>Level:
            <select name="level" onchange="this.form.submit()">
                <?php foreach ($levels as $l): ?>
                    <option value="<?php echo esc_attr($l); ?>" <?php selected($l, $level); ?>>
                        <?php echo $l === '' ? 'All' : esc_html($l); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label style="margin-left:1em;">Channel:
            <select name="channel" onchange="this.form.submit()">
                <?php foreach ($channels as $ch): ?>
                    <option value="<?php echo esc_attr($ch); ?>" <?php selected($ch, $channel); ?>>
                        <?php echo $ch === '' ? 'All' : esc_html($ch); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
    </form>

    <table class="wp-list-table widefat fixed striped">
        <thead><tr>
            <th style="width:80px;">Level</th>
            <th style="width:80px;">Channel</th>
            <th style="width:180px;">Event</th>
            <th>Message</th>
            <th style="width:100px;">Refs</th>
            <th style="width:160px;">When (UTC)</th>
        </tr></thead>
        <tbody>
        <?php if (empty($rows)): ?>
            <tr><td colspan="6"><?php esc_html_e('No log entries.', 'ozicrawler'); ?></td></tr>
        <?php else: foreach ($rows as $r):
            $color = $levelColors[$r->level] ?? '#000';
        ?>
            <tr>
                <td><span style="display:inline-block;padding:2px 8px;color:#fff;background:<?php echo esc_attr($color); ?>;border-radius:3px;font-size:11px;"><?php echo esc_html((string) $r->level); ?></span></td>
                <td><?php echo esc_html((string) $r->channel); ?></td>
                <td><code style="font-size:11px;"><?php echo esc_html((string) $r->event); ?></code></td>
                <td><?php echo esc_html((string) ($r->message ?? '')); ?></td>
                <td><?php
                    $refs = [];
                    if ($r->source_id) $refs[] = 's:' . (int) $r->source_id;
                    if ($r->draft_id)  $refs[] = 'd:' . (int) $r->draft_id;
                    echo esc_html(implode(' ', $refs) ?: '—');
                ?></td>
                <td><?php echo esc_html((string) $r->created_at); ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>
