<?php
/** @var bool $available */
/** @var array $rows */
/** @var string $nonce */
?>
<div class="wrap">
    <h1><?php esc_html_e('API Keys', 'ozicrawler'); ?></h1>

    <?php if (!$available): ?>
        <div class="notice notice-error"><p>
            <?php esc_html_e('OZC_ENCRYPTION_KEY missing — Keys management disabled. See dashboard notice for setup.', 'ozicrawler'); ?>
        </p></div>
    <?php else: ?>
        <h2><?php esc_html_e('Add new key', 'ozicrawler'); ?></h2>
        <form id="ozc-key-form" method="post" style="max-width:720px;background:#fff;padding:16px;border:1px solid #c3c4c7;margin-bottom:24px;">
            <table class="form-table">
                <tr><th><label for="label"><?php esc_html_e('Label', 'ozicrawler'); ?></label></th>
                    <td><input type="text" id="label" name="label" class="regular-text" required></td></tr>
                <tr><th><label for="provider"><?php esc_html_e('Provider', 'ozicrawler'); ?></label></th>
                    <td><select id="provider" name="provider">
                        <option value="openai_compat">OpenAI-compat (OpenAI/OpenRouter/Groq/DeepSeek)</option>
                        <option value="gemini">Gemini</option>
                        <option value="anthropic">Anthropic</option>
                        <option value="custom">Custom</option>
                    </select></td></tr>
                <tr><th><label for="endpoint"><?php esc_html_e('Endpoint (optional override)', 'ozicrawler'); ?></label></th>
                    <td><input type="url" id="endpoint" name="endpoint" class="regular-text" placeholder="https://openrouter.ai/api"></td></tr>
                <tr><th><label for="api_key"><?php esc_html_e('API key', 'ozicrawler'); ?></label></th>
                    <td><input type="password" id="api_key" name="api_key" class="regular-text" required autocomplete="off">
                        <p class="description"><?php esc_html_e('Encrypted AES-256-GCM at rest. Never logged.', 'ozicrawler'); ?></p></td></tr>
            </table>
            <p><button type="submit" class="button button-primary"><?php esc_html_e('Add Key', 'ozicrawler'); ?></button>
               <span id="ozc-key-form-msg" style="margin-left:1em;"></span></p>
        </form>

        <h2><?php esc_html_e('Existing keys', 'ozicrawler'); ?></h2>
        <table class="wp-list-table widefat fixed striped">
            <thead><tr>
                <th><?php esc_html_e('Label', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('Provider', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('Fingerprint', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('Status', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('Health', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('Cooldown', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('Last error', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('Actions', 'ozicrawler'); ?></th>
            </tr></thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="8"><?php esc_html_e('No keys yet.', 'ozicrawler'); ?></td></tr>
            <?php else: foreach ($rows as $k): ?>
                <tr>
                    <td><?php echo esc_html($k->label); ?></td>
                    <td><?php echo esc_html($k->provider); ?></td>
                    <td><code><?php echo esc_html($k->key_fingerprint); ?></code></td>
                    <td><?php echo esc_html($k->status); ?></td>
                    <td><?php echo (int) $k->health_score; ?></td>
                    <td><?php echo $k->cooldown_until ? esc_html($k->cooldown_until) : '—'; ?></td>
                    <td><?php echo esc_html($k->last_error_code ?: '—'); ?></td>
                    <td>
                        <button class="button button-small" data-ozc-action="reset-cooldown" data-id="<?php echo (int) $k->id; ?>"><?php esc_html_e('Reset', 'ozicrawler'); ?></button>
                        <button class="button button-small button-link-delete" data-ozc-action="delete" data-id="<?php echo (int) $k->id; ?>"><?php esc_html_e('Delete', 'ozicrawler'); ?></button>
                    </td>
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
    const form = document.getElementById('ozc-key-form');
    const msg = document.getElementById('ozc-key-form-msg');

    if (form) {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            msg.textContent = 'Saving…';
            const data = Object.fromEntries(new FormData(form).entries());
            try {
                const res = await fetch(restRoot + '/keys', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                    body: JSON.stringify(data),
                });
                const json = await res.json();
                if (res.ok) {
                    msg.textContent = '✓ Saved (#' + json.id + ')';
                    setTimeout(() => location.reload(), 800);
                } else {
                    msg.textContent = '✗ ' + (json.message || json.code || 'Error');
                }
            } catch (err) {
                msg.textContent = '✗ ' + err.message;
            }
        });
    }

    document.querySelectorAll('[data-ozc-action]').forEach(btn => {
        btn.addEventListener('click', async () => {
            const action = btn.dataset.ozcAction;
            const id = btn.dataset.id;
            if (action === 'delete' && !confirm('Delete key #' + id + '?')) return;
            const path = action === 'reset-cooldown' ? '/reset-cooldown' : '';
            const method = action === 'delete' ? 'DELETE' : 'POST';
            const res = await fetch(restRoot + '/keys/' + id + path, {
                method: method,
                headers: { 'X-WP-Nonce': nonce },
            });
            if (res.ok) location.reload();
            else alert('Failed: ' + res.status);
        });
    });
})();
</script>
