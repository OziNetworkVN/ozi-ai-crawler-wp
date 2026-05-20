<div class="wrap ozc-wrap" x-data="ozcSettings()">
    <h1><?php esc_html_e('Settings', 'ozicrawler'); ?></h1>

    <template x-if="loading"><p class="ozc-loading"><?php esc_html_e('Loading settings...', 'ozicrawler'); ?></p></template>

    <template x-if="!loading">
        <div>
            <template x-if="msg"><div class="notice notice-success inline"><p x-text="msg"></p></div></template>
            <template x-if="err"><div class="notice notice-error inline"><p x-text="err"></p></div></template>

            <div class="ozc-card">
                <h2><?php esc_html_e('Security', 'ozicrawler'); ?></h2>
                <p>
                    <strong><?php esc_html_e('OZC_ENCRYPTION_KEY:', 'ozicrawler'); ?></strong>
                    <template x-if="settings.encryption_key_defined">
                        <span class="ozc-result-ok">✓ <?php esc_html_e('Defined', 'ozicrawler'); ?></span>
                    </template>
                    <template x-if="!settings.encryption_key_defined">
                        <span class="ozc-result-bad">✗ <?php esc_html_e('Missing — add to wp-config.php', 'ozicrawler'); ?></span>
                    </template>
                </p>
                <div class="ozc-form-row inline">
                    <input type="checkbox" id="debug_log" x-model="settings.debug_log">
                    <label for="debug_log"><?php esc_html_e('Enable debug log (verbose)', 'ozicrawler'); ?></label>
                </div>
            </div>

            <div class="ozc-card" style="margin-top:16px;">
                <h2><?php esc_html_e('Logs & Cleanup', 'ozicrawler'); ?></h2>
                <div class="ozc-form-row">
                    <label><?php esc_html_e('Log retention (days)', 'ozicrawler'); ?></label>
                    <input type="number" x-model.number="settings.log_retention_days" min="1" max="365" class="small-text">
                </div>
                <div class="ozc-form-row inline">
                    <input type="checkbox" id="uninstall_purge" x-model="settings.uninstall_purge">
                    <label for="uninstall_purge"><?php esc_html_e('Purge ALL plugin data on uninstall (DANGEROUS)', 'ozicrawler'); ?></label>
                </div>
            </div>

            <div class="ozc-card" style="margin-top:16px;">
                <h2><?php esc_html_e('Publishing', 'ozicrawler'); ?></h2>
                <div class="ozc-form-row inline">
                    <input type="checkbox" id="drip_on" x-model="settings.publish_drip_enabled">
                    <label for="drip_on"><?php esc_html_e('Enable drip publishing (rate-limited)', 'ozicrawler'); ?></label>
                </div>
                <div class="ozc-grid cols-2">
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Posts per minute', 'ozicrawler'); ?></label>
                        <input type="number" x-model.number="settings.publish_per_minute" min="1" max="60" class="small-text">
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Posts per hour', 'ozicrawler'); ?></label>
                        <input type="number" x-model.number="settings.publish_per_hour" min="1" max="3600" class="small-text">
                    </div>
                </div>
                <div class="ozc-grid cols-2">
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Post status on publish', 'ozicrawler'); ?></label>
                        <select x-model="settings.publish_post_status">
                            <option value="publish">publish</option>
                            <option value="draft">draft</option>
                            <option value="pending">pending</option>
                            <option value="private">private</option>
                        </select>
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Default author ID', 'ozicrawler'); ?></label>
                        <input type="number" x-model.number="settings.publish_default_author_id" min="1" class="small-text">
                    </div>
                </div>
                <div class="ozc-form-row">
                    <label><?php esc_html_e('Default category ID (0 = none)', 'ozicrawler'); ?></label>
                    <input type="number" x-model.number="settings.publish_default_category_id" min="0" class="small-text">
                </div>
            </div>

            <div class="ozc-card" style="margin-top:16px;">
                <h2><?php esc_html_e('Media — WebP', 'ozicrawler'); ?></h2>
                <div class="ozc-form-row inline">
                    <input type="checkbox" id="webp_on" x-model="settings.webp_enabled">
                    <label for="webp_on"><?php esc_html_e('Enable WebP conversion', 'ozicrawler'); ?></label>
                </div>
                <div class="ozc-grid cols-3">
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Quality (40-100)', 'ozicrawler'); ?></label>
                        <input type="number" x-model.number="settings.webp_quality" min="40" max="100" class="small-text">
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Max dimension (px)', 'ozicrawler'); ?></label>
                        <input type="number" x-model.number="settings.webp_max_dimension" min="0" class="small-text">
                    </div>
                    <div class="ozc-form-row inline">
                        <input type="checkbox" id="webp_keep" x-model="settings.webp_keep_original">
                        <label for="webp_keep"><?php esc_html_e('Keep original', 'ozicrawler'); ?></label>
                    </div>
                </div>
                <div class="ozc-form-row inline">
                    <input type="checkbox" id="webp_gif" x-model="settings.webp_respect_animated_gif">
                    <label for="webp_gif"><?php esc_html_e('Respect animated GIFs (skip)', 'ozicrawler'); ?></label>
                </div>
                <h3><?php esc_html_e('Disable WP intermediate sizes', 'ozicrawler'); ?></h3>
                <div class="ozc-form-row inline">
                    <input type="checkbox" id="media_subs" x-model="settings.media_disable_intermediate_sizes">
                    <label for="media_subs"><?php esc_html_e('Disable sub-sizes for plugin-managed attachments', 'ozicrawler'); ?></label>
                </div>
                <div class="ozc-form-row inline">
                    <input type="checkbox" id="media_big" x-model="settings.media_disable_big_image_threshold">
                    <label for="media_big"><?php esc_html_e('Disable -scaled big-image threshold', 'ozicrawler'); ?></label>
                </div>
            </div>

            <div class="ozc-card" style="margin-top:16px;">
                <h2><?php esc_html_e('Dedupe thresholds', 'ozicrawler'); ?></h2>
                <div class="ozc-grid cols-2">
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('L2 (pre-rewrite) Simhash distance', 'ozicrawler'); ?></label>
                        <input type="number" x-model.number="settings.dedupe_l2_simhash_distance" min="0" max="32" class="small-text">
                        <p class="description"><?php esc_html_e('Lower = more strict. Hamming distance on 64-bit fingerprint.', 'ozicrawler'); ?></p>
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('L3 (post-rewrite) Simhash distance', 'ozicrawler'); ?></label>
                        <input type="number" x-model.number="settings.dedupe_l3_simhash_distance" min="0" max="32" class="small-text">
                    </div>
                </div>
            </div>

            <div class="ozc-card" style="margin-top:16px;">
                <h2><?php esc_html_e('System rate caps', 'ozicrawler'); ?></h2>
                <div class="ozc-grid cols-3">
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Crawl / minute', 'ozicrawler'); ?></label>
                        <input type="number" x-model.number="settings.rate_system_crawl_per_minute" min="1" class="small-text">
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Rewrite / minute', 'ozicrawler'); ?></label>
                        <input type="number" x-model.number="settings.rate_system_rewrite_per_minute" min="1" class="small-text">
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Rewrite / hour', 'ozicrawler'); ?></label>
                        <input type="number" x-model.number="settings.rate_system_rewrite_per_hour" min="1" class="small-text">
                    </div>
                </div>
            </div>

            <div class="ozc-card" style="margin-top:16px;">
                <h2><?php esc_html_e('Rewrite', 'ozicrawler'); ?></h2>
                <div class="ozc-grid cols-3">
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Max attempts', 'ozicrawler'); ?></label>
                        <input type="number" x-model.number="settings.rewrite_max_attempts" min="1" max="10" class="small-text">
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Retry backoff (s)', 'ozicrawler'); ?></label>
                        <input type="number" x-model.number="settings.rewrite_retry_backoff_seconds" min="1" max="120" class="small-text">
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Default language', 'ozicrawler'); ?></label>
                        <input type="text" x-model="settings.rewrite_default_language" placeholder="vi" class="small-text">
                    </div>
                </div>
            </div>

            <p style="margin-top:20px;">
                <button class="button button-primary" @click="save()" :disabled="saving">
                    <span x-show="!saving"><?php esc_html_e('Save settings', 'ozicrawler'); ?></span>
                    <span x-show="saving"><?php esc_html_e('Saving...', 'ozicrawler'); ?></span>
                </button>
                <button class="button" @click="reset()" :disabled="saving">
                    <?php esc_html_e('Reset to defaults', 'ozicrawler'); ?>
                </button>
            </p>
        </div>
    </template>
</div>
