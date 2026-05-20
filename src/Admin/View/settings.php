<?php
/**
 * Admin Settings View
 */
?>
<div class="wrap">
    <h1><?php _e('Settings', 'ozicrawler'); ?></h1>
    <form method="post" action="options.php">
        <?php
        settings_fields('ozicrawler_settings');
        do_settings_sections('ozicrawler_settings');
        submit_button();
        ?>
    </form>
</div>
