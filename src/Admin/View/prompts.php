<div class="wrap ozc-wrap" x-data="ozcPrompts()">
    <h1>
        <?php esc_html_e('Prompt Profiles', 'ozicrawler'); ?>
        <button class="page-title-action" @click="newItem()"><?php esc_html_e('Add new', 'ozicrawler'); ?></button>
    </h1>

    <template x-if="errorMsg"><div class="notice notice-error inline"><p x-text="errorMsg"></p></div></template>
    <template x-if="loading"><p class="ozc-loading"><?php esc_html_e('Loading...', 'ozicrawler'); ?></p></template>

    <template x-if="!loading && items.length === 0">
        <div class="ozc-empty">
            <p><?php esc_html_e('No prompt profiles yet. Click "Add new" or wait for built-in seeds.', 'ozicrawler'); ?></p>
        </div>
    </template>

    <template x-if="!loading && items.length > 0">
        <table class="widefat striped ozc-table">
            <thead><tr>
                <th><?php esc_html_e('Name', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('Description', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('Active', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('Updated', 'ozicrawler'); ?></th>
                <th class="actions"><?php esc_html_e('Actions', 'ozicrawler'); ?></th>
            </tr></thead>
            <tbody>
                <template x-for="item in items" :key="item.id">
                    <tr>
                        <td><strong x-text="item.name"></strong><br><code style="font-size:11px;">#<span x-text="item.id"></span></code></td>
                        <td class="muted" x-text="item.description"></td>
                        <td>
                            <span class="ozc-badge" :class="item.is_active ? 'active' : 'paused'"
                                  x-text="item.is_active ? '<?php echo esc_js(__('Yes', 'ozicrawler')); ?>' : '<?php echo esc_js(__('No', 'ozicrawler')); ?>'"></span>
                        </td>
                        <td class="muted" x-text="ozcAdmin.formatDate(item.updated_at)"></td>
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
                    <h2 x-text="editing.id ? '<?php echo esc_js(__('Edit prompt profile', 'ozicrawler')); ?>' : '<?php echo esc_js(__('New prompt profile', 'ozicrawler')); ?>'"></h2>
                    <button class="button-link" @click="close()">✕</button>
                </header>
                <div class="body">
                    <template x-if="errorMsg"><div class="notice notice-error inline"><p x-text="errorMsg"></p></div></template>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Name (unique)', 'ozicrawler'); ?></label>
                        <input type="text" x-model="editing.name" required>
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Description', 'ozicrawler'); ?></label>
                        <input type="text" x-model="editing.description">
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('System prompt', 'ozicrawler'); ?></label>
                        <textarea rows="6" x-model="editing.system_prompt" required></textarea>
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('User prompt template', 'ozicrawler'); ?></label>
                        <textarea rows="6" x-model="editing.user_prompt_template" required></textarea>
                        <p class="description"><?php esc_html_e('Use {{title}}, {{content}}, {{language}}, {{custom.foo}} placeholders.', 'ozicrawler'); ?></p>
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Output JSON schema', 'ozicrawler'); ?></label>
                        <textarea rows="10" x-model="editing.output_json_schema" required></textarea>
                        <p class="description"><?php esc_html_e('Strict JSON Schema (draft-07). Rewrite output is validated against this.', 'ozicrawler'); ?></p>
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Variables (JSON)', 'ozicrawler'); ?></label>
                        <textarea rows="4" x-model="editing.variables_json"></textarea>
                    </div>
                    <div class="ozc-form-row inline">
                        <input type="checkbox" id="prompt_active" x-model="editing.is_active">
                        <label for="prompt_active"><?php esc_html_e('Active', 'ozicrawler'); ?></label>
                    </div>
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
