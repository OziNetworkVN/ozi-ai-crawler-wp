<div class="wrap ozc-wrap" x-data="ozcModels()">
    <h1>
        <?php esc_html_e('Model Profiles', 'ozicrawler'); ?>
        <button class="page-title-action" @click="newItem()"><?php esc_html_e('Add new', 'ozicrawler'); ?></button>
    </h1>

    <template x-if="errorMsg"><div class="notice notice-error inline"><p x-text="errorMsg"></p></div></template>
    <template x-if="loading"><p class="ozc-loading"><?php esc_html_e('Loading...', 'ozicrawler'); ?></p></template>

    <template x-if="!loading && items.length === 0">
        <div class="ozc-empty"><p><?php esc_html_e('No model profiles yet.', 'ozicrawler'); ?></p></div>
    </template>

    <template x-if="!loading && items.length > 0">
        <table class="widefat striped ozc-table">
            <thead><tr>
                <th><?php esc_html_e('Name', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('Provider', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('Model', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('JSON mode', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('Active', 'ozicrawler'); ?></th>
                <th class="actions"><?php esc_html_e('Actions', 'ozicrawler'); ?></th>
            </tr></thead>
            <tbody>
                <template x-for="item in items" :key="item.id">
                    <tr>
                        <td><strong x-text="item.name"></strong></td>
                        <td><code x-text="item.provider"></code></td>
                        <td><code x-text="item.model"></code></td>
                        <td><span x-text="item.supports_json_mode ? '✓' : '—'"></span></td>
                        <td>
                            <span class="ozc-badge" :class="item.is_active ? 'active' : 'paused'"
                                  x-text="item.is_active ? '<?php echo esc_js(__('Yes', 'ozicrawler')); ?>' : '<?php echo esc_js(__('No', 'ozicrawler')); ?>'"></span>
                        </td>
                        <td class="actions">
                            <button class="button button-small" @click="edit(item)"><?php esc_html_e('Edit', 'ozicrawler'); ?></button>
                            <button class="button button-small button-link-delete" @click="remove(item)"><?php esc_html_e('Delete', 'ozicrawler'); ?></button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </template>

    <template x-if="editing">
        <div class="ozc-modal-bg" @click.self="close()">
            <div class="ozc-modal">
                <header>
                    <h2 x-text="editing.id ? '<?php echo esc_js(__('Edit model profile', 'ozicrawler')); ?>' : '<?php echo esc_js(__('New model profile', 'ozicrawler')); ?>'"></h2>
                    <button class="button-link" @click="close()">✕</button>
                </header>
                <div class="body">
                    <template x-if="errorMsg"><div class="notice notice-error inline"><p x-text="errorMsg"></p></div></template>
                    <div class="ozc-grid cols-2">
                        <div class="ozc-form-row">
                            <label><?php esc_html_e('Name', 'ozicrawler'); ?></label>
                            <input type="text" x-model="editing.name" required>
                        </div>
                        <div class="ozc-form-row">
                            <label><?php esc_html_e('Provider', 'ozicrawler'); ?></label>
                            <select x-model="editing.provider">
                                <template x-for="p in providers" :key="p"><option :value="p" x-text="p"></option></template>
                            </select>
                        </div>
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Endpoint URL (optional, used for openai_compat/custom)', 'ozicrawler'); ?></label>
                        <input type="url" x-model="editing.endpoint" placeholder="https://api.openai.com/v1/chat/completions">
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Model name (sent to provider)', 'ozicrawler'); ?></label>
                        <input type="text" x-model="editing.model" placeholder="gpt-4o-mini, gemini-1.5-flash, claude-haiku-4-5..." required>
                    </div>
                    <div class="ozc-grid cols-2">
                        <div class="ozc-form-row inline">
                            <input type="checkbox" id="m_json" x-model="editing.supports_json_mode">
                            <label for="m_json"><?php esc_html_e('Supports JSON mode', 'ozicrawler'); ?></label>
                        </div>
                        <div class="ozc-form-row inline">
                            <input type="checkbox" id="m_active" x-model="editing.is_active">
                            <label for="m_active"><?php esc_html_e('Active', 'ozicrawler'); ?></label>
                        </div>
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Timeout (seconds)', 'ozicrawler'); ?></label>
                        <input type="number" x-model.number="editing.timeout_seconds" min="5" max="300">
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Provider params (JSON)', 'ozicrawler'); ?></label>
                        <textarea rows="5" x-model="editing.params_json" placeholder='{"temperature":0.7,"max_tokens":2000}'></textarea>
                    </div>

                    <template x-if="editing.id">
                        <div class="ozc-card" style="margin-top:16px;">
                            <h3><?php esc_html_e('Test connection', 'ozicrawler'); ?></h3>
                            <p class="description"><?php esc_html_e('Sends a minimal "ping" request. Consumes a few tokens.', 'ozicrawler'); ?></p>
                            <div class="ozc-form-row">
                                <label><?php esc_html_e('Use API key', 'ozicrawler'); ?></label>
                                <select x-model.number="testKeyId">
                                    <option value="0">— <?php esc_html_e('select a key', 'ozicrawler'); ?> —</option>
                                    <template x-for="k in keys" :key="k.id">
                                        <option :value="k.id" x-text="'#' + k.id + ' · ' + k.label + ' (' + k.provider + ', ' + k.status + ')'"></option>
                                    </template>
                                </select>
                            </div>
                            <button class="button" @click="testConnection()" :disabled="testing || !testKeyId">
                                <span x-show="!testing"><?php esc_html_e('Run test', 'ozicrawler'); ?></span>
                                <span x-show="testing"><?php esc_html_e('Testing...', 'ozicrawler'); ?></span>
                            </button>
                            <template x-if="testResult">
                                <div style="margin-top:10px;">
                                    <span :class="testResult.ok ? 'ozc-result-ok' : 'ozc-result-bad'">
                                        <span x-text="testResult.ok ? '✓ OK' : '✗ Failed'"></span> · <span x-text="testResult.message"></span>
                                        <span x-show="testResult.duration_ms"> · <span x-text="testResult.duration_ms + ' ms'"></span></span>
                                    </span>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
                <footer>
                    <button class="button" @click="close()" :disabled="saving"><?php esc_html_e('Cancel', 'ozicrawler'); ?></button>
                    <button class="button button-primary" @click="save()" :disabled="saving">
                        <span x-show="!saving"><?php esc_html_e('Save', 'ozicrawler'); ?></span>
                        <span x-show="saving"><?php esc_html_e('Saving...', 'ozicrawler'); ?></span>
                    </button>
                </footer>
            </div>
        </div>
    </template>
</div>
