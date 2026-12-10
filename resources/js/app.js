// Alpine comes with Livewire; do not start a second instance.
// Shared behaviours from Micro Projects (column picker, table tools, charts) are added with the modules that use them in M4.

// The Ctrl+K search box of the header (livewire/search/palette).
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
