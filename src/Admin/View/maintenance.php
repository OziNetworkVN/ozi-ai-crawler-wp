<?php
/** @var array $snapshot */
/** @var string $nonce */
?>
<div class="wrap">
    <h1><?php esc_html_e('Maintenance', 'ozicrawler'); ?></h1>

    <h2><?php esc_html_e('Health snapshot', 'ozicrawler'); ?></h2>
    <table class="widefat" style="max-width:800px;">
        <tbody>
            <tr><th>Queue</th>
                <td><pre style="margin:0;font-size:12px;"><?php echo esc_html((string) wp_json_encode($snapshot['queue'] ?? [], JSON_PRETTY_PRINT)); ?></pre></td>
            </tr>
            <tr><th>Sources</th>
                <td><pre style="margin:0;font-size:12px;"><?php echo esc_html((string) wp_json_encode($snapshot['sources'] ?? [], JSON_PRETTY_PRINT)); ?></pre></td>
            </tr>
            <tr><th>Keys</th>
                <td><pre style="margin:0;font-size:12px;"><?php echo esc_html((string) wp_json_encode($snapshot['keys'] ?? [], JSON_PRETTY_PRINT)); ?></pre></td>
            </tr>
            <tr><th>Proxies</th>
                <td><pre style="margin:0;font-size:12px;"><?php echo esc_html((string) wp_json_encode($snapshot['proxies'] ?? [], JSON_PRETTY_PRINT)); ?></pre></td>
            </tr>
            <tr><th>Today</th>
                <td><pre style="margin:0;font-size:12px;"><?php echo esc_html((string) wp_json_encode($snapshot['today'] ?? [], JSON_PRETTY_PRINT)); ?></pre></td>
            </tr>
            <tr><th>Security</th>
                <td><pre style="margin:0;font-size:12px;"><?php echo esc_html((string) wp_json_encode($snapshot['security'] ?? [], JSON_PRETTY_PRINT)); ?></pre></td>
            </tr>
        </tbody>
    </table>

    <h2 style="margin-top:2em;"><?php esc_html_e('Actions', 'ozicrawler'); ?></h2>
    <p>
        <button class="button button-primary" id="ozc-cleanup-now"><?php esc_html_e('Run cleanup now', 'ozicrawler'); ?></button>
        <button class="button" id="ozc-reset-stuck"><?php esc_html_e('Reset stuck jobs', 'ozicrawler'); ?></button>
        <span id="ozc-maint-msg" style="margin-left:1em;"></span>
    </p>
</div>

<script>
(function(){
    const restRoot = '<?php echo esc_url_raw(rest_url('ozicrawler/v1')); ?>';
    const nonce = <?php echo wp_json_encode($nonce); ?>;
    const msg = document.getElementById('ozc-maint-msg');

    const call = async (path) => {
        msg.textContent = 'Running…';
        try {
            const res = await fetch(restRoot + path, { method: 'POST', headers: { 'X-WP-Nonce': nonce } });
            msg.textContent = res.ok ? '✓ Done' : ('✗ ' + res.status);
        } catch (e) { msg.textContent = '✗ ' + e.message; }
    };

    document.getElementById('ozc-cleanup-now').addEventListener('click', () => call('/maintenance/cleanup'));
    document.getElementById('ozc-reset-stuck').addEventListener('click', () => call('/maintenance/reset-stuck'));
})();
</script>
