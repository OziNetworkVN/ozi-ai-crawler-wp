<?php
/** @var array $rows */
/** @var string $state */
/** @var string $nonce */
$baseUrl = admin_url('admin.php?page=ozicrawler-drafts');
$states = ['', 'new', 'enqueued_rewrite', 'rewriting', 'rewritten', 'enqueued_publish', 'publishing', 'published', 'failed', 'abandoned'];
?>
<div class="wrap">
    <h1><?php esc_html_e('Drafts', 'ozicrawler'); ?></h1>

    <form method="get" style="margin:1em 0;">
        <input type="hidden" name="page" value="ozicrawler-drafts">
        <label><?php esc_html_e('State', 'ozicrawler'); ?>:
            <select name="state" onchange="this.form.submit()">
                <?php foreach ($states as $s): ?>
                    <option value="<?php echo esc_attr($s); ?>" <?php selected($s, $state); ?>>
                        <?php echo $s === '' ? __('All', 'ozicrawler') : esc_html($s); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
    </form>

    <table class="wp-list-table widefat fixed striped">
        <thead><tr>
            <th>ID</th><th>Source</th><th>State</th><th>Scheduled</th><th>Post</th><th>Last error</th><th>Updated</th><th>Actions</th>
        </tr></thead>
        <tbody>
        <?php if (empty($rows)): ?>
            <tr><td colspan="8"><?php esc_html_e('No drafts.', 'ozicrawler'); ?></td></tr>
        <?php else: foreach ($rows as $r): ?>
            <tr>
                <td>#<?php echo (int) $r->id; ?></td>
                <td><?php echo (int) $r->source_id; ?></td>
                <td><?php echo esc_html((string) $r->state); ?></td>
                <td><?php echo esc_html((string) ($r->scheduled_publish_at ?? '—')); ?></td>
                <td><?php echo $r->published_post_id ? '<a href="' . esc_url(get_edit_post_link((int) $r->published_post_id) ?: '#') . '">' . (int) $r->published_post_id . '</a>' : '—'; ?></td>
                <td><?php echo esc_html((string) ($r->last_error ?? '—')); ?></td>
                <td><?php echo esc_html((string) $r->updated_at); ?></td>
                <td>
                    <button class="button button-small" data-ozc-d-action="rewrite" data-id="<?php echo (int) $r->id; ?>">Re-rewrite</button>
                    <?php if ($r->state === 'rewritten'): ?>
                        <button class="button button-small button-primary" data-ozc-d-action="approve" data-id="<?php echo (int) $r->id; ?>">Approve</button>
                    <?php endif; ?>
                    <button class="button button-small button-link-delete" data-ozc-d-action="abandon" data-id="<?php echo (int) $r->id; ?>">Abandon</button>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>

<script>
(function(){
    const restRoot = '<?php echo esc_url_raw(rest_url('ozicrawler/v1')); ?>';
    const nonce = <?php echo wp_json_encode($nonce); ?>;
    document.querySelectorAll('[data-ozc-d-action]').forEach(btn => {
        btn.addEventListener('click', async () => {
            const action = btn.dataset.ozcDAction;
            const id = btn.dataset.id;
            if (action === 'abandon' && !confirm('Abandon draft #' + id + '?')) return;
            const res = await fetch(`${restRoot}/drafts/${id}/${action}`, {
                method: 'POST', headers: { 'X-WP-Nonce': nonce },
            });
            if (res.ok) location.reload(); else alert('Failed: ' + res.status);
        });
    });
})();
</script>
