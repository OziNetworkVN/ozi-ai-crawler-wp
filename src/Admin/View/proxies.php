<?php
/** @var bool $available */
/** @var array $rows */
/** @var string $nonce */
?>
<div class="wrap">
    <h1><?php esc_html_e('Proxies', 'ozicrawler'); ?></h1>

    <?php if (!$available): ?>
        <div class="notice notice-error"><p>
            <?php esc_html_e('OZC_ENCRYPTION_KEY missing — Proxies management disabled.', 'ozicrawler'); ?>
        </p></div>
    <?php else: ?>
        <h2><?php esc_html_e('Add proxy', 'ozicrawler'); ?></h2>
        <form id="ozc-proxy-form" method="post" style="max-width:720px;background:#fff;padding:16px;border:1px solid #c3c4c7;margin-bottom:24px;">
            <table class="form-table">
                <tr><th><label for="label">Label</label></th>
                    <td><input type="text" id="label" name="label" class="regular-text" placeholder="(auto)"></td></tr>
                <tr><th><label for="type">Type</label></th>
                    <td><select id="type" name="type">
                        <option value="http">HTTP</option>
                        <option value="https">HTTPS</option>
                        <option value="socks5">SOCKS5</option>
                    </select></td></tr>
                <tr><th><label for="host">Host</label></th>
                    <td><input type="text" id="host" name="host" class="regular-text" required></td></tr>
                <tr><th><label for="port">Port</label></th>
                    <td><input type="number" id="port" name="port" class="small-text" required min="1" max="65535"></td></tr>
                <tr><th><label for="username">Username (optional)</label></th>
                    <td><input type="text" id="username" name="username" class="regular-text" autocomplete="off"></td></tr>
                <tr><th><label for="password">Password (optional)</label></th>
                    <td><input type="password" id="password" name="password" class="regular-text" autocomplete="off"></td></tr>
            </table>
            <p><button type="submit" class="button button-primary"><?php esc_html_e('Add Proxy', 'ozicrawler'); ?></button>
               <span id="ozc-proxy-msg" style="margin-left:1em;"></span></p>
        </form>

        <h2><?php esc_html_e('Existing proxies', 'ozicrawler'); ?></h2>
        <table class="wp-list-table widefat fixed striped">
            <thead><tr>
                <th>Label</th><th>Type</th><th>Host:Port</th><th>Status</th><th>Health</th><th>Last used</th><th>Actions</th>
            </tr></thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="7"><?php esc_html_e('No proxies yet.', 'ozicrawler'); ?></td></tr>
            <?php else: foreach ($rows as $p): ?>
                <tr>
                    <td><?php echo esc_html($p->label); ?></td>
                    <td><?php echo esc_html($p->type); ?></td>
                    <td><?php echo esc_html($p->host . ':' . $p->port); ?></td>
                    <td><?php echo esc_html($p->status); ?></td>
                    <td><?php echo (int) $p->health_score; ?></td>
                    <td><?php echo esc_html($p->last_used_at ?: '—'); ?></td>
                    <td><button class="button button-small button-link-delete" data-ozc-del="<?php echo (int) $p->id; ?>"><?php esc_html_e('Delete', 'ozicrawler'); ?></button></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<script>
(function(){
    const restRoot = '<?php echo esc_url_raw(rest_url('ozicrawler/v1')); ?>';
    const nonce = <?php echo wp_json_encode($nonce); ?>;
    const form = document.getElementById('ozc-proxy-form');
    const msg = document.getElementById('ozc-proxy-msg');
    if (form) form.addEventListener('submit', async (e) => {
        e.preventDefault();
        msg.textContent = 'Saving…';
        const data = Object.fromEntries(new FormData(form).entries());
        data.port = parseInt(data.port, 10);
        const res = await fetch(restRoot + '/proxies', {
            method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: JSON.stringify(data),
        });
        const json = await res.json();
        if (res.ok) { msg.textContent = '✓ Saved (#' + json.id + ')'; setTimeout(() => location.reload(), 800); }
        else msg.textContent = '✗ ' + (json.message || json.code || 'Error');
    });
    document.querySelectorAll('[data-ozc-del]').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (!confirm('Delete proxy #' + btn.dataset.ozcDel + '?')) return;
            const res = await fetch(restRoot + '/proxies/' + btn.dataset.ozcDel, { method: 'DELETE', headers: { 'X-WP-Nonce': nonce } });
            if (res.ok) location.reload(); else alert('Failed: ' + res.status);
        });
    });
})();
</script>
