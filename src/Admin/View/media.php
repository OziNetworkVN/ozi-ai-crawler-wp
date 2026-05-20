<?php
/** @var array $current */
/** @var array $stats */
$fmt = static function (int $b): string {
    if ($b < 1024) return $b . ' B';
    if ($b < 1024 * 1024) return round($b / 1024, 1) . ' KB';
    if ($b < 1024 * 1024 * 1024) return round($b / 1024 / 1024, 1) . ' MB';
    return round($b / 1024 / 1024 / 1024, 1) . ' GB';
};
?>
<div class="wrap">
    <h1><?php esc_html_e('Media', 'ozicrawler'); ?></h1>

    <h2><?php esc_html_e('Storage stats', 'ozicrawler'); ?></h2>
    <table class="widefat" style="max-width:600px;">
        <tbody>
            <tr><th>Total attachments</th><td><?php echo (int) $stats['total']; ?></td></tr>
            <tr><th>Original size</th><td><?php echo esc_html($fmt($stats['bytes_original'])); ?></td></tr>
            <tr><th>WebP size</th><td><?php echo esc_html($fmt($stats['bytes_webp'])); ?></td></tr>
            <tr><th>Savings</th><td><strong><?php echo esc_html((string) $stats['savings_pct']); ?>%</strong></td></tr>
        </tbody>
    </table>

    <form method="post" style="max-width:800px;margin-top:2em;">
        <?php \OziCrawler\Security\Nonce::adminField(); ?>

        <h2><?php esc_html_e('WebP conversion', 'ozicrawler'); ?></h2>
        <table class="form-table">
            <tr><th>Enable WebP</th>
                <td><label><input type="checkbox" name="webp_enabled" <?php checked($current['webp_enabled']); ?>></label></td></tr>
            <tr><th>Quality (40-100)</th>
                <td><input type="number" name="webp_quality" value="<?php echo (int) $current['webp_quality']; ?>" min="40" max="100" class="small-text"></td></tr>
            <tr><th>Max dimension (px)</th>
                <td><input type="number" name="webp_max_dimension" value="<?php echo (int) $current['webp_max_dimension']; ?>" min="0" class="small-text"></td></tr>
            <tr><th>Keep original</th>
                <td><label><input type="checkbox" name="webp_keep_original" <?php checked($current['webp_keep_original']); ?>> Otherwise delete original after WebP conversion.</label></td></tr>
            <tr><th>Respect animated GIF</th>
                <td><label><input type="checkbox" name="webp_respect_animated_gif" <?php checked($current['webp_respect_animated_gif']); ?>> Skip WebP for animated GIFs.</label></td></tr>
        </table>

        <h2><?php esc_html_e('Disable WP intermediate sizes', 'ozicrawler'); ?></h2>
        <table class="form-table">
            <tr><th>Disable sub-sizes</th>
                <td><label><input type="checkbox" name="media_disable_intermediate_sizes" <?php checked($current['media_disable_intermediate_sizes']); ?>> Don't generate thumbnail/medium/large for plugin-managed attachments.</label></td></tr>
            <tr><th>Disable big-image threshold</th>
                <td><label><input type="checkbox" name="media_disable_big_image_threshold" <?php checked($current['media_disable_big_image_threshold']); ?>> Don't generate `-scaled` for images > 2560px.</label></td></tr>
        </table>

        <p><button type="submit" class="button button-primary"><?php esc_html_e('Save', 'ozicrawler'); ?></button></p>
    </form>
</div>
