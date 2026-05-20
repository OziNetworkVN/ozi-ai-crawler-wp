<div class="wrap ozc-wrap" x-data="ozcSources()">
    <h1>
        <?php esc_html_e('Sources', 'ozicrawler'); ?>
        <button class="page-title-action" @click="newItem()"><?php esc_html_e('Add new', 'ozicrawler'); ?></button>
    </h1>

    <template x-if="errorMsg">
        <div class="notice notice-error inline"><p x-text="errorMsg"></p></div>
    </template>

    <template x-if="loading">
        <p class="ozc-loading"><?php esc_html_e('Loading...', 'ozicrawler'); ?></p>
    </template>

    <template x-if="!loading && items.length === 0">
        <div class="ozc-empty">
            <p><?php esc_html_e('No sources yet. Click "Add new" to create your first source.', 'ozicrawler'); ?></p>
        </div>
    </template>

    <template x-if="!loading && items.length > 0">
        <table class="widefat striped ozc-table">
            <thead><tr>
                <th><?php esc_html_e('Name', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('Adapter', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('Status', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('Interval', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('Health', 'ozicrawler'); ?></th>
                <th><?php esc_html_e('Last error', 'ozicrawler'); ?></th>
                <th class="actions"><?php esc_html_e('Actions', 'ozicrawler'); ?></th>
            </tr></thead>
            <tbody>
                <template x-for="item in items" :key="item.id">
                    <tr>
                        <td>
                            <strong x-text="item.name"></strong><br>
                            <code style="font-size:11px;" x-text="item.slug"></code>
                        </td>
                        <td x-text="item.adapter_id"></td>
                        <td><span class="ozc-badge" :class="item.status" x-text="item.status"></span></td>
                        <td x-text="(item.crawl_interval_seconds / 60) + ' min'"></td>
                        <td x-text="item.health_score + '%'"></td>
                        <td class="muted" x-text="item.last_error || '—'" style="max-width:240px;overflow:hidden;text-overflow:ellipsis;"></td>
                        <td class="actions">
                            <button class="button button-small" @click="runNow(item)"><?php esc_html_e('Run', 'ozicrawler'); ?></button>
                            <button class="button button-small" @click="edit(item)"><?php esc_html_e('Edit', 'ozicrawler'); ?></button>
                            <button class="button button-small button-link-delete" @click="remove(item)"><?php esc_html_e('Delete', 'ozicrawler'); ?></button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </template>

    <!-- Edit modal -->
    <template x-if="editing">
        <div class="ozc-modal-bg" @click.self="close()">
            <div class="ozc-modal">
                <header>
                    <h2 x-text="editing.id ? '<?php echo esc_js(__('Edit source', 'ozicrawler')); ?>' : '<?php echo esc_js(__('New source', 'ozicrawler')); ?>'"></h2>
                    <button class="button-link" @click="close()">✕</button>
                </header>
                <div class="body">
                    <template x-if="errorMsg">
                        <div class="notice notice-error inline"><p x-text="errorMsg"></p></div>
                    </template>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Name', 'ozicrawler'); ?></label>
                        <input type="text" x-model="editing.name" required>
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Slug', 'ozicrawler'); ?></label>
                        <input type="text" x-model="editing.slug" placeholder="<?php esc_attr_e('auto from name if empty', 'ozicrawler'); ?>">
                    </div>
                    <div class="ozc-grid cols-2">
                        <div class="ozc-form-row">
                            <label><?php esc_html_e('Adapter', 'ozicrawler'); ?></label>
                            <select x-model="editing.adapter_id">
                                <template x-for="a in adapters" :key="a"><option :value="a" x-text="a"></option></template>
                            </select>
                        </div>
                        <div class="ozc-form-row">
                            <label><?php esc_html_e('Status', 'ozicrawler'); ?></label>
                            <select x-model="editing.status">
                                <template x-for="s in statuses" :key="s"><option :value="s" x-text="s"></option></template>
                            </select>
                        </div>
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Crawl interval (seconds)', 'ozicrawler'); ?></label>
                        <input type="number" x-model.number="editing.crawl_interval_seconds" min="60">
                    </div>
                    <div class="ozc-grid cols-2">
                        <div class="ozc-form-row">
                            <label><?php esc_html_e('Default prompt profile ID', 'ozicrawler'); ?></label>
                            <input type="number" x-model.number="editing.default_prompt_profile_id">
                        </div>
                        <div class="ozc-form-row">
                            <label><?php esc_html_e('Default model profile ID', 'ozicrawler'); ?></label>
                            <input type="number" x-model.number="editing.default_model_profile_id">
                        </div>
                    </div>
                    <div class="ozc-form-row">
                        <label><?php esc_html_e('Config (JSON)', 'ozicrawler'); ?></label>
                        <textarea rows="8" x-text="JSON.stringify(editing.config || {}, null, 2)"
                                  @input="try { editing.config = JSON.parse($event.target.value); errorMsg=''; } catch(e){ errorMsg='Invalid JSON: '+e.message; }"></textarea>
                        <p class="description"><?php esc_html_e('Adapter-specific configuration. See docs for shape per adapter type.', 'ozicrawler'); ?></p>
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
