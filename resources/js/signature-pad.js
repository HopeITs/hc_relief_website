// T18: signature pad for the payout list. A plain canvas with pointer events (mouse, touch, pen), no library.
// <div x-data="signaturePad()"> ... exposes: dataUrl() -> PNG data URL or null when empty, clear(), empty.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('signaturePad', () => ({
        empty: true, drawing: false, ctx: null, notice: '',
        init() {
            const c = this.$refs.pad;
            const ratio = Math.max(1, Math.min(window.devicePixelRatio || 1, 2));
            const w = c.clientWidth || 600, h = c.clientHeight || 220;
            c.width = Math.round(w * ratio); c.height = Math.round(h * ratio);
            this.ctx = c.getContext('2d');
            this.ctx.scale(ratio, ratio);
            this.ctx.lineWidth = 2.5; this.ctx.lineCap = 'round'; this.ctx.lineJoin = 'round'; this.ctx.strokeStyle = getComputedStyle(document.documentElement).getPropertyValue('--paper-ink').trim();
            c.style.touchAction = 'none';
        },
        point(e) { const r = this.$refs.pad.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; },
        start(e) { this.drawing = true; this.$refs.pad.setPointerCapture?.(e.pointerId); const [x, y] = this.point(e); this.ctx.beginPath(); this.ctx.moveTo(x, y); this.ctx.lineTo(x + 0.01, y + 0.01); this.ctx.stroke(); this.empty = false; },
        move(e) { if (!this.drawing) return; const [x, y] = this.point(e); this.ctx.lineTo(x, y); this.ctx.stroke(); },
        end() { this.drawing = false; },
        clear() { const c = this.$refs.pad; this.ctx.clearRect(0, 0, c.width, c.height); this.empty = true; },
        dataUrl() { return this.empty ? null : this.$refs.pad.toDataURL('image/png'); },
    }));
});
