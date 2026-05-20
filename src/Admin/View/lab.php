<?php
/** @var string $nonce */
?>
<div class="wrap">
    <h1><?php esc_html_e('Extraction Lab', 'ozicrawler'); ?></h1>
    <p><?php esc_html_e('Test selectors against a live URL before saving a Source.', 'ozicrawler'); ?></p>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-top:1em;">
        <div>
            <h2>Input</h2>
            <table class="form-table">
                <tr><th><label for="ozc-lab-url">URL</label></th>
                    <td><input type="url" id="ozc-lab-url" class="regular-text" required></td></tr>
                <tr><th><label for="ozc-lab-mode">Mode</label></th>
                    <td><select id="ozc-lab-mode">
                        <option value="single">Single (detail page)</option>
                        <option value="list">List (index page)</option>
                    </select></td></tr>
                <tr><th><label for="ozc-lab-config">Config JSON</label></th>
                    <td>
                        <textarea id="ozc-lab-config" rows="14" cols="60" style="font-family:monospace;width:100%;">{
  "selectors": {
    "title": "h1",
    "content": "article",
    "featured_image": "img.featured@src"
  }
}</textarea>
                    </td></tr>
            </table>
            <p>
                <button id="ozc-lab-run" class="button button-primary"><?php esc_html_e('Fetch & Test', 'ozicrawler'); ?></button>
                <span id="ozc-lab-status" style="margin-left:1em;"></span>
            </p>
        </div>

        <div>
            <h2>Output</h2>
            <h3>Extracted fields</h3>
            <pre id="ozc-lab-fields" style="background:#f6f7f7;padding:1em;max-height:300px;overflow:auto;font-size:12px;">—</pre>
            <h3>Raw HTML snippet</h3>
            <pre id="ozc-lab-raw" style="background:#f6f7f7;padding:1em;max-height:200px;overflow:auto;font-size:12px;">—</pre>
        </div>
    </div>
</div>

<script>
(function(){
    const restRoot = '<?php echo esc_url_raw(rest_url('ozicrawler/v1')); ?>';
    const nonce = <?php echo wp_json_encode($nonce); ?>;

    document.getElementById('ozc-lab-run').addEventListener('click', async () => {
        const url = document.getElementById('ozc-lab-url').value.trim();
        const mode = document.getElementById('ozc-lab-mode').value;
        const cfgRaw = document.getElementById('ozc-lab-config').value;
        let cfg;
        try { cfg = JSON.parse(cfgRaw); }
        catch (e) { document.getElementById('ozc-lab-status').textContent = '✗ Invalid JSON'; return; }

        document.getElementById('ozc-lab-status').textContent = 'Fetching…';
        try {
            const res = await fetch(restRoot + '/lab/test', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                body: JSON.stringify({ url, mode, config: cfg }),
            });
            const json = await res.json();
            if (res.ok) {
                document.getElementById('ozc-lab-status').textContent = '✓ Done in ' + (json.duration_ms || 0) + 'ms';
                document.getElementById('ozc-lab-fields').textContent = JSON.stringify(json.fields || json.urls || json, null, 2);
                document.getElementById('ozc-lab-raw').textContent = json.raw_html_snippet || '(empty)';
            } else {
                document.getElementById('ozc-lab-status').textContent = '✗ ' + (json.message || json.code || 'Error');
            }
        } catch (e) {
            document.getElementById('ozc-lab-status').textContent = '✗ ' + e.message;
        }
    });
})();
</script>
