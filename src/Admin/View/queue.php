<?php
/** @var array $rows */
/** @var string $kind */
/** @var string $nonce */
$baseUrl = admin_url('admin.php?page=ozicrawler-queue');
?>
<div class="wrap">
    <h1><?php esc_html_e('Queue', 'ozicrawler'); ?></h1>

    <h2 class="nav-tab-wrapper">
        <?php foreach (['rewrite', 'publish', 'media', 'runs'] as $k):
            $class = $k === $kind ? 'nav-tab nav-tab-active' : 'nav-tab';
            $url = esc_url(add_query_arg('kind', $k, $baseUrl));
        ?>
            <a href="<?php echo $url; ?>" class="<?php echo $class; ?>"><?php echo esc_html(ucfirst($k)); ?></a>
        <?php endforeach; ?>
    </h2>

    <table class="wp-list-table widefat fixed striped" style="margin-top:1em;">
        <thead><tr>
            <th>ID</th>
            <?php if ($kind === 'rewrite'): ?><th>Draft</th><th>Model</th><th>Key</th><?php endif; ?>
            <?php if ($kind === 'publish'): ?><th>Draft</th><th>Scheduled</th><th>Post</th><?php endif; ?>
            <?php if ($kind === 'media'):   ?><th>Draft</th><th>Source URL</th><th>Role</th><?php endif; ?>
            <?php if ($kind === 'runs'):    ?><th>Source</th><th>Items</th><?php endif; ?>
            <th>Status</th><th>Attempt</th><th>Error</th><th>Created</th>
            <?php if ($kind !== 'runs'): ?><th>Actions</th><?php endif; ?>
        </tr></thead>
        <tbody>
        <?php if (empty($rows)): ?>
            <tr><td colspan="9"><?php esc_html_e('No jobs.', 'ozicrawler'); ?></td></tr>
        <?php else: foreach ($rows as $r): ?>
            <tr>
                <td>#<?php echo (int) $r->id; ?></td>
                <?php if ($kind === 'rewrite'): ?>
                    <td><?php echo (int) $r->draft_id; ?></td>
                    <td><?php echo (int) $r->model_profile_id; ?></td>
                    <td><?php echo $r->key_id ? (int) $r->key_id : '—'; ?></td>
                <?php elseif ($kind === 'publish'): ?>
                    <td><?php echo (int) $r->draft_id; ?></td>
                    <td><?php echo esc_html((string) $r->scheduled_at); ?></td>
                    <td><?php echo $r->post_id ? (int) $r->post_id : '—'; ?></td>
                <?php elseif ($kind === 'media'): ?>
                    <td><?php echo (int) $r->draft_id; ?></td>
                    <td><code style="font-size:11px;"><?php echo esc_html(mb_substr((string) $r->source_url, 0, 60)); ?>…</code></td>
                    <td><?php echo esc_html((string) $r->role); ?></td>
                <?php elseif ($kind === 'runs'): ?>
                    <td><?php echo (int) $r->source_id; ?></td>
                    <td><?php echo (int) ($r->items_new ?? 0); ?> new / <?php echo (int) ($r->items_found ?? 0); ?> found</td>
                <?php endif; ?>
                <td><?php echo esc_html((string) $r->status); ?></td>
                <td><?php echo (int) ($r->attempt ?? 0); ?></td>
                <td><?php echo esc_html((string) ($r->error_code ?? '—')); ?></td>
                <td><?php echo esc_html((string) $r->created_at); ?></td>
                <?php if ($kind !== 'runs'): ?>
                <td>
                    <?php if (in_array($r->status, ['failed', 'queued'], true)): ?>
                        <button class="button button-small" data-ozc-q-action="requeue" data-id="<?php echo (int) $r->id; ?>">Requeue</button>
                    <?php endif; ?>
                    <button class="button button-small button-link-delete" data-ozc-q-action="abandon" data-id="<?php echo (int) $r->id; ?>">Abandon</button>
                </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>

<script>
(function(){
    const restRoot = '<?php echo esc_url_raw(rest_url('ozicrawler/v1')); ?>';
    const nonce = <?php echo wp_json_encode($nonce); ?>;
    const kind = <?php echo wp_json_encode($kind); ?>;
    document.querySelectorAll('[data-ozc-q-action]').forEach(btn => {
        btn.addEventListener('click', async () => {
            const action = btn.dataset.ozcQAction;
            const id = btn.dataset.id;
            if (action === 'abandon' && !confirm('Abandon job #' + id + '?')) return;
            const res = await fetch(`${restRoot}/queue/jobs/${kind}/${id}/${action}`, {
                method: 'POST', headers: { 'X-WP-Nonce': nonce },
            });
            if (res.ok) location.reload(); else alert('Failed: ' + res.status);
        });
    });
})();
</script>
