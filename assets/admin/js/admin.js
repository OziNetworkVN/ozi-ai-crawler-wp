/* OziCrawler Admin JS — Alpine.js components + REST helper */
(function () {
    'use strict';

    const cfg = window.ozcAdmin || {};

    async function request(path, opts = {}) {
        const url = cfg.restUrl + path.replace(/^\//, '');
        const init = {
            method: opts.method || 'GET',
            headers: Object.assign({
                'Content-Type': 'application/json',
                'X-WP-Nonce': cfg.nonce
            }, opts.headers || {}),
        };
        if (opts.body !== undefined) {
            init.body = typeof opts.body === 'string' ? opts.body : JSON.stringify(opts.body);
        }
        const res = await fetch(url, init);
        const text = await res.text();
        let data = null;
        try { data = text ? JSON.parse(text) : null; } catch (e) { data = { raw: text }; }
        if (!res.ok) {
            const msg = (data && (data.message || data.code)) || ('HTTP ' + res.status);
            const err = new Error(msg);
            err.status = res.status;
            err.data = data;
            throw err;
        }
        return data;
    }

    window.ozcAdmin = Object.assign(cfg, {
        rest: {
            get:    (p)        => request(p),
            post:   (p, body)  => request(p, { method: 'POST',   body }),
            put:    (p, body)  => request(p, { method: 'PUT',    body }),
            del:    (p)        => request(p, { method: 'DELETE' }),
            patch:  (p, body)  => request(p, { method: 'PATCH',  body }),
        },
        formatDate(s) {
            if (!s) return '—';
            try {
                const d = new Date(s.replace(' ', 'T') + 'Z');
                return d.toLocaleString();
            } catch (e) { return s; }
        },
        adminLink(page, params = {}) {
            const usp = new URLSearchParams(Object.assign({ page }, params));
            return cfg.adminUrl + '?' + usp.toString();
        },
    });

    // -------- Alpine component registry ----------
    document.addEventListener('alpine:init', () => {
        if (typeof Alpine === 'undefined') return;

        // ============ DASHBOARD ============
        Alpine.data('ozcDashboard', () => ({
            loading: true,
            stats: { crawl: 0, rewrite: 0, publish: 0 },
            queue: { pending: 0, in_progress: 0, failed: 0 },
            drafts: { pending: 0, scheduled: 0, published: 0, failed: 0 },
            keys: { active: 0, cooling: 0, exhausted: 0 },
            health: { ok: true, checks: [] },
            recentErrors: [],
            async init() {
                try {
                    const [stats, queue, drafts, keys, health, logs] = await Promise.allSettled([
                        ozcAdmin.rest.get('stats/today'),
                        ozcAdmin.rest.get('queue/depth'),
                        ozcAdmin.rest.get('drafts?per_page=1'),
                        ozcAdmin.rest.get('keys'),
                        ozcAdmin.rest.get('health'),
                        ozcAdmin.rest.get('logs?level=error&per_page=5'),
                    ]);
                    if (stats.status === 'fulfilled') {
                        this.stats.crawl   = stats.value.crawl   || 0;
                        this.stats.rewrite = stats.value.rewrite || 0;
                        this.stats.publish = stats.value.publish || 0;
                    }
                    if (queue.status === 'fulfilled' && queue.value) {
                        this.queue = Object.assign(this.queue, queue.value);
                    }
                    if (drafts.status === 'fulfilled' && drafts.value && drafts.value.counts) {
                        this.drafts = Object.assign(this.drafts, drafts.value.counts);
                    }
                    if (keys.status === 'fulfilled' && keys.value && keys.value.items) {
                        const counts = { active: 0, cooling: 0, exhausted: 0 };
                        for (const k of keys.value.items) {
                            if (counts[k.status] !== undefined) counts[k.status]++;
                        }
                        this.keys = counts;
                    }
                    if (health.status === 'fulfilled' && health.value) {
                        this.health = health.value;
                    }
                    if (logs.status === 'fulfilled' && logs.value && logs.value.items) {
                        this.recentErrors = logs.value.items;
                    }
                } finally {
                    this.loading = false;
                }
            },
        }));

        // ============ SOURCES ============
        Alpine.data('ozcSources', () => ({
            loading: true,
            items: [],
            editing: null,
            saving: false,
            errorMsg: '',
            adapters: ['generic_list', 'rss', 'sitemap', 'json_feed'],
            statuses: ['active', 'paused', 'unhealthy', 'archived'],
            async init() { await this.load(); },
            async load() {
                this.loading = true;
                try {
                    const r = await ozcAdmin.rest.get('sources?per_page=100');
                    this.items = r.items || [];
                } catch (e) {
                    this.errorMsg = e.message;
                } finally { this.loading = false; }
            },
            newItem() {
                this.errorMsg = '';
                this.editing = {
                    id: 0, name: '', slug: '', adapter_id: 'generic_list',
                    status: 'paused', crawl_interval_seconds: 3600,
                    default_prompt_profile_id: null, default_model_profile_id: null,
                    config: {},
                };
            },
            edit(item) { this.errorMsg = ''; this.editing = JSON.parse(JSON.stringify(item)); },
            close() { this.editing = null; this.errorMsg = ''; },
            async save() {
                this.saving = true; this.errorMsg = '';
                try {
                    const isNew = !this.editing.id;
                    const url = isNew ? 'sources' : 'sources/' + this.editing.id;
                    const method = isNew ? 'post' : 'put';
                    await ozcAdmin.rest[method](url, this.editing);
                    await this.load();
                    this.close();
                } catch (e) { this.errorMsg = e.message; }
                finally { this.saving = false; }
            },
            async remove(item) {
                if (!confirm(ozcAdmin.i18n.confirmDelete)) return;
                try { await ozcAdmin.rest.del('sources/' + item.id); await this.load(); }
                catch (e) { alert(e.message); }
            },
            async runNow(item) {
                try { await ozcAdmin.rest.post('sources/' + item.id + '/run'); alert('Queued.'); }
                catch (e) { alert(e.message); }
            },
        }));

        // ============ PROMPTS ============
        Alpine.data('ozcPrompts', () => ({
            loading: true, items: [], editing: null, saving: false, errorMsg: '',
            async init() { await this.load(); },
            async load() {
                this.loading = true;
                try { const r = await ozcAdmin.rest.get('prompts?per_page=100'); this.items = r.items || []; }
                catch (e) { this.errorMsg = e.message; }
                finally { this.loading = false; }
            },
            newItem() {
                this.errorMsg = '';
                this.editing = {
                    id: 0, name: '', description: '',
                    system_prompt: 'You are a professional editor. Return strict JSON.',
                    user_prompt_template: 'Title: {{title}}\n\nContent:\n{{content}}\n\nReturn JSON.',
                    output_json_schema: JSON.stringify({
                        type: 'object',
                        properties: {
                            title: { type: 'string' },
                            content: { type: 'string' },
                            excerpt: { type: 'string' },
                            tags: { type: 'array', items: { type: 'string' } }
                        },
                        required: ['title', 'content'],
                        additionalProperties: false
                    }, null, 2),
                    variables_json: '{}',
                    is_active: true,
                };
            },
            edit(item) { this.errorMsg = ''; this.editing = JSON.parse(JSON.stringify(item)); },
            close() { this.editing = null; this.errorMsg = ''; },
            async save() {
                this.saving = true; this.errorMsg = '';
                try {
                    const isNew = !this.editing.id;
                    const url = isNew ? 'prompts' : 'prompts/' + this.editing.id;
                    const method = isNew ? 'post' : 'put';
                    await ozcAdmin.rest[method](url, this.editing);
                    await this.load(); this.close();
                } catch (e) { this.errorMsg = e.message; }
                finally { this.saving = false; }
            },
            async remove(item) {
                if (!confirm(ozcAdmin.i18n.confirmDelete)) return;
                try { await ozcAdmin.rest.del('prompts/' + item.id); await this.load(); }
                catch (e) { alert(e.message); }
            },
        }));

        // ============ MODELS ============
        Alpine.data('ozcModels', () => ({
            loading: true, items: [], keys: [], editing: null, saving: false, errorMsg: '',
            testing: false, testResult: null, testKeyId: 0,
            providers: ['openai_compat', 'gemini', 'anthropic', 'custom'],
            async init() {
                await Promise.all([this.load(), this.loadKeys()]);
            },
            async load() {
                this.loading = true;
                try { const r = await ozcAdmin.rest.get('models?per_page=100'); this.items = r.items || []; }
                catch (e) { this.errorMsg = e.message; }
                finally { this.loading = false; }
            },
            async loadKeys() {
                try { const r = await ozcAdmin.rest.get('keys'); this.keys = r.items || []; }
                catch (e) { /* silent */ }
            },
            newItem() {
                this.errorMsg = '';
                this.editing = {
                    id: 0, name: '', provider: 'openai_compat', endpoint: '',
                    model: '', params_json: '{}', supports_json_mode: true,
                    timeout_seconds: 60, is_active: true,
                };
            },
            edit(item) {
                this.errorMsg = ''; this.testResult = null;
                this.editing = JSON.parse(JSON.stringify(item));
            },
            close() { this.editing = null; this.errorMsg = ''; this.testResult = null; },
            async save() {
                this.saving = true; this.errorMsg = '';
                try {
                    const isNew = !this.editing.id;
                    const url = isNew ? 'models' : 'models/' + this.editing.id;
                    const method = isNew ? 'post' : 'put';
                    await ozcAdmin.rest[method](url, this.editing);
                    await this.load(); this.close();
                } catch (e) { this.errorMsg = e.message; }
                finally { this.saving = false; }
            },
            async remove(item) {
                if (!confirm(ozcAdmin.i18n.confirmDelete)) return;
                try { await ozcAdmin.rest.del('models/' + item.id); await this.load(); }
                catch (e) { alert(e.message); }
            },
            async testConnection() {
                if (!this.editing.id || !this.testKeyId) {
                    this.testResult = { ok: false, message: 'Save the model first and pick a key.' }; return;
                }
                this.testing = true; this.testResult = null;
                try {
                    const r = await ozcAdmin.rest.post('models/' + this.editing.id + '/test', { key_id: this.testKeyId });
                    this.testResult = r;
                } catch (e) {
                    this.testResult = { ok: false, message: e.message };
                } finally { this.testing = false; }
            },
        }));

        // ============ SETTINGS ============
        Alpine.data('ozcSettings', () => ({
            loading: true, saving: false, settings: {}, defaults: {}, msg: '', err: '',
            async init() {
                try {
                    const r = await ozcAdmin.rest.get('settings');
                    this.settings = r.settings || {};
                    this.defaults = r.defaults || {};
                } finally { this.loading = false; }
            },
            async save() {
                this.saving = true; this.msg = ''; this.err = '';
                try {
                    const r = await ozcAdmin.rest.put('settings', this.settings);
                    this.settings = r.settings || this.settings;
                    this.msg = ozcAdmin.i18n.saved;
                } catch (e) { this.err = e.message; }
                finally { this.saving = false; }
            },
            async reset() {
                if (!confirm('Reset all settings to defaults?')) return;
                this.saving = true;
                try {
                    const r = await ozcAdmin.rest.post('settings/reset', {});
                    this.settings = r.settings || {};
                    this.msg = 'Reset.';
                } catch (e) { this.err = e.message; }
                finally { this.saving = false; }
            },
        }));
    });
})();
