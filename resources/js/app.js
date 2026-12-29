import "./qr-camera.js";
// Alpine comes with Livewire; do not start a second instance.
// Shared behaviours from Micro Projects (column picker, table tools, charts) are added with the modules that use them in M4.

// The Ctrl+K search box of the header (livewire/search/palette).
// filter ticks are collected and sent together by the apply button, not one request each
document.addEventListener('alpine:init', () => {
    window.Alpine.data('hcFilterPicks', () => ({
        open: false,
        pending: false,
        picks: {},
        pick(detail) {
            if (detail.model) this.picks[detail.model] = detail.values;
            this.pending = true;
        },
        apply() {
            const picks = this.picks;
            this.picks = {};
            this.pending = false;
            this.$wire.applyChoices(picks);
        },
    }));
});

document.addEventListener('alpine:init', () => {
    window.Alpine.data('commandPalette', () => ({
        open: false,
        active: -1,
        show() {
            this.open = true;
            this.active = -1;
            this.$nextTick(() => { this.$refs.input.focus(); this.$refs.input.select(); });
        },
        hide() { this.open = false; },
        globalKey(event) {
            const typing = event.target instanceof HTMLElement && event.target.closest('input, textarea, select, [contenteditable="true"]');
            // The physical key, so the shortcut works with an Arabic keyboard layout too.
            if ((event.ctrlKey || event.metaKey) && event.code === 'KeyK') {
                event.preventDefault();
                this.open ? this.hide() : this.show();
            } else if (event.key === '/' && !typing && !this.open) {
                event.preventDefault();
                this.show();
            }
        },
        items() { return [...this.$refs.list.querySelectorAll('[data-cmdk-item]')]; },
        move(step) {
            const items = this.items();
            if (!items.length) return;
            this.active = (this.active + step + items.length) % items.length;
            items.forEach((item, i) => item.classList.toggle('is-active', i === this.active));
            items[this.active].scrollIntoView({ block: 'nearest' });
        },
        choose() {
            const items = this.items();
            (items[this.active] || items[0])?.click();
        },
    }));
});

// A group of the menu: open when the open page is in it, otherwise as it was left on this device.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('hcNavGroup', (key, here) => ({
        open: here,
        init() { try { const left = localStorage.getItem('hc.nav.' + key); if (!here && left !== null) this.open = left === '1'; } catch { /* storage is off: the server's choice stays */ } },
        toggle() { this.open = !this.open; try { localStorage.setItem('hc.nav.' + key, this.open ? '1' : '0'); } catch { /* same */ } },
    }));
});

// The ticked rows of a list ($wire.picked): the ids of this page come from the server; ticks on other pages are kept.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('hcPicked', (ids) => ({
        get count() { return this.$wire.picked.length; },
        get chosen() { return this.$wire.picked.join(','); },
        get all() { const have = this.$wire.picked.map(String); return ids.every((id) => have.includes(id)); },
        page(on) { const rest = this.$wire.picked.map(String).filter((id) => !ids.includes(id)); this.$wire.picked = on ? [...rest, ...ids] : rest; },
        none() { this.$wire.picked = []; },
    }));
});

// "My desk": the cards an account hides or reorders, remembered in this browser.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('deskCards', (store, keys) => ({
        editing: false,
        order: keys,
        hidden: [],
        init() {
            try {
                const saved = JSON.parse(localStorage.getItem(store) || '{}');
                this.order = [...(saved.order || []).filter((k) => keys.includes(k)), ...keys.filter((k) => !(saved.order || []).includes(k))];
                this.hidden = saved.hidden || [];
            } catch {
                /* a broken saved value leaves the default order */
            }
        },
        position(key) { return this.order.indexOf(key); },
        isHidden(key) { return this.hidden.includes(key); },
        toggle(key) { this.hidden = this.isHidden(key) ? this.hidden.filter((k) => k !== key) : [...this.hidden, key]; this.keep(); },
        move(key, step) {
            const from = this.order.indexOf(key);
            const to = from + step;
            if (to < 0 || to >= this.order.length) return;
            const next = [...this.order];
            [next[from], next[to]] = [next[to], next[from]];
            this.order = next;
            this.keep();
        },
        keep() { localStorage.setItem(store, JSON.stringify({ order: this.order, hidden: this.hidden })); },
    }));
});

// The lists table of a distribution: what is ticked, what an action would do, and one request per list with the progress shown.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('hcListBoard', (t) => {
        // Kept from the start: the dialog's form leaves the page while the work runs, and Alpine's magics go with it.
        let root = null;
        let wire = null;
        return ({
        t,
        lists: [],
        budget: null,
        cash: true,
        picked: [],
        busy: false,
        at: 0,
        of: 0,
        results: [],
        ask: null,
        reason: '',
        init() {
            root = this.$root;
            wire = this.$wire;
            this.read();
            // The month review above changed a list: read the rows again once the table is drawn.
            const off = window.Livewire.on('names-changed', () => setTimeout(() => wire.$refresh().then(() => window.Alpine.nextTick(() => this.read()))));
            this.destroy = off;
        },
        read() {
            const d = JSON.parse(root.querySelector('[data-board]').dataset.board);
            this.lists = d.lists;
            this.budget = d.budget;
            this.cash = d.cash;
        },
        able(action) { return this.lists.filter((l) => l.do.includes(action) && (!this.picked.length || this.picked.includes(String(l.id)))); },
        count(action) { const n = this.able(action).length; return n ? ` (${n})` : ''; },
        start(action, ids = null) {
            const on = ids ? this.lists.filter((l) => ids.includes(l.id)) : this.able(action);
            if (!on.length) return;
            this.reason = '';
            if (action === 'prepare') { this.run(action, on); return; }
            const sum = (k) => on.reduce((s, l) => s + l[k], 0);
            const n = (v, d = 0) => v.toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d });
            const facts = [[t.lists, on.length === 1 ? on[0].name : n(on.length)], [t.families, n(sum('rows'))]];
            const warn = [];
            if (this.cash) facts.push([t.total, n(sum('total'), 2)]);
            if (action === 'approve') {
                const empty = this.lists.filter((l) => l.state === 'draft' && !l.do.includes('approve') && (!this.picked.length || this.picked.includes(String(l.id)))).length;
                if (empty) warn.push(t.empty.replace(':n', empty));
                if (this.budget && this.cash) {
                    if (this.budget.rate === null) warn.push(t.norate);
                    else {
                        const left = this.budget.unallocated / 100 - sum('total') / this.budget.rate;
                        facts.push([t.after, `${n(left, 2)} ${this.budget.label}`]);
                        if (left < 0) warn.push(t.over);
                    }
                }
            }
            if (action === 'close' || action === 'return') facts.push([t.pending, n(sum('rows') - sum('received'))]);
            this.ask = { action, on, title: t[action], facts, warn, reason: action === 'unapprove' || action === 'reopen' };
            this.$nextTick(() => this.$refs.ask.showModal());
        },
        go() {
            const { action, on } = this.ask;
            this.$refs.ask.close();
            this.run(action, on, this.reason);
        },
        async run(action, on, reason = '') {
            this.busy = true;
            this.results = [];
            this.of = on.length;
            const results = [];
            for (const [i, l] of on.entries()) {
                this.at = i + 1;
                try {
                    const r = await wire.run(action, l.id, reason);
                    if (!r) break;
                    results.push({ id: l.id, name: l.name, ...r });
                } catch { break; }
            }
            this.results = results;
            this.picked = [];
            this.busy = false;
            await wire.$refresh();
            window.Alpine.nextTick(() => this.read());
            window.Livewire.dispatch('lists-changed');
        },
        });
    });
});

// wire:confirm shows an app dialog instead of the browser's own box. The click is held, the dialog asks, and on "yes"
// the same click is replayed once with window.confirm answering yes; Livewire's own check then lets it through.
(() => {
    const nativeConfirm = window.confirm.bind(window);
    let replay = false;
    window.confirm = (message) => { if (replay) { replay = false; return true; } return nativeConfirm(message); };
    const words = () => (document.documentElement.lang || 'ar').startsWith('ar') ? { ok: 'تأكيد', no: 'إلغاء' } : { ok: 'Confirm', no: 'Cancel' };
    const ask = (text) => new Promise((resolve) => {
        const dialog = document.createElement('dialog');
        dialog.className = 'hc-confirm';
        dialog.setAttribute('aria-modal', 'true');
        const p = document.createElement('p');
        p.textContent = text;
        const row = document.createElement('div');
        const no = document.createElement('button');
        const ok = document.createElement('button');
        const w = words();
        no.type = ok.type = 'button';
        no.className = 'hc-btn hc-btn-secondary';
        ok.className = 'hc-btn hc-btn-primary';
        no.textContent = w.no;
        ok.textContent = w.ok;
        row.append(no, ok);
        dialog.append(p, row);
        document.body.append(dialog);
        const done = (answer) => { dialog.close(); dialog.remove(); resolve(answer); };
        no.addEventListener('click', () => done(false));
        ok.addEventListener('click', () => done(true));
        dialog.addEventListener('cancel', (e) => { e.preventDefault(); done(false); });
        dialog.showModal();
        no.focus();
    });
    document.addEventListener('click', (event) => {
        const el = event.target instanceof Element ? event.target.closest('[wire\\:confirm]') : null;
        if (!el || el.hasAttribute('disabled') || replay) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        ask(el.getAttribute('wire:confirm')).then((yes) => { if (yes) { replay = true; el.click(); replay = false; } });
    }, true);
})();

// Installable app: service worker + install button (the account menu shows it when the browser offers installation).
if ('serviceWorker' in navigator) window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
window.hcInstall = () => ({
    prompt: null, ios: false, installed: window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true, hint: false,
    init() {
        this.ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        if (window.__hcPrompt) this.prompt = window.__hcPrompt;
        window.addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); this.prompt = e; });
        window.addEventListener('appinstalled', () => { this.installed = true; this.prompt = null; });
    },
    get can() { return !this.installed && (this.prompt || this.ios); },
    async install() {
        if (this.prompt) { this.prompt.prompt(); await this.prompt.userChoice.catch(() => {}); this.prompt = null; } else { this.hint = !this.hint; }
    },
});
window.addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); window.__hcPrompt = e; });
