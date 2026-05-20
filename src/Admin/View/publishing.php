<?php
/** @var array $current */
?>
<div class="wrap">
    <h1><?php esc_html_e('Publishing', 'ozicrawler'); ?></h1>
    <form method="post" style="max-width:800px;">
        <?php \OziCrawler\Security\Nonce::adminField(); ?>

        <h2><?php esc_html_e('Drip mode', 'ozicrawler'); ?></h2>
        <table class="form-table">
            <tr><th>Mode</th>
                <td>
                    <label><input type="radio" name="mode" value="rate" <?php checked($current['mode'], 'rate'); ?>> Rate (spread over hours)</label><br>
                    <label><input type="radio" name="mode" value="slots" <?php checked($current['mode'], 'slots'); ?>> Slots (fixed times)</label>
                </td>
            </tr>
            <tr><th>Max per day</th>
                <td><input type="number" name="max_per_day" value="<?php echo (int) $current['max_per_day']; ?>" min="0" class="small-text"></td></tr>
            <tr><th>Max per hour</th>
                <td><input type="number" name="max_per_hour" value="<?php echo (int) $current['max_per_hour']; ?>" min="0" class="small-text"></td></tr>
            <tr><th>Min gap (minutes)</th>
                <td><input type="number" name="min_gap_minutes" value="<?php echo (int) $current['min_gap_minutes']; ?>" min="0" class="small-text"></td></tr>
        </table>

        <h2><?php esc_html_e('Pause / SEO aliases', 'ozicrawler'); ?></h2>
        <table class="form-table">
            <tr><th>Pause publishing</th>
                <td><label><input type="checkbox" name="publish_paused" <?php checked($current['publish_paused']); ?>> All publish jobs blocked + rescheduled.</label></td></tr>
            <tr><th>Yoast alias</th>
                <td><label><input type="checkbox" name="seo_alias_yoast" <?php checked($current['seo_alias_yoast']); ?>> Also write `_yoast_wpseo_*` meta keys.</label></td></tr>
            <tr><th>Rank Math alias</th>
                <td><label><input type="checkbox" name="seo_alias_rankmath" <?php checked($current['seo_alias_rankmath']); ?>> Also write `rank_math_*` meta keys.</label></td></tr>
            <tr><th>Inject head meta</th>
                <td><label><input type="checkbox" name="inject_head_meta" <?php checked($current['inject_head_meta']); ?>> Add `<meta>` tags to wp_head if no SEO plugin detected.</label></td></tr>
        </table>

        <p><button type="submit" class="button button-primary"><?php esc_html_e('Save', 'ozicrawler'); ?></button></p>
    </form>
</div>
