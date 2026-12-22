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
