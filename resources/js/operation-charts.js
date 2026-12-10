import { Chart, BarController, BarElement, CategoryScale, LinearScale, Tooltip } from 'chart.js';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip);

// The server owns the escaped data attribute; Livewire leaves only the canvas container alone.
if (!customElements.get('operation-indicator-chart')) customElements.define('operation-indicator-chart', class extends HTMLElement {
    static observedAttributes = ['data-chart'];

    connectedCallback() {
        this.themeObserver = new MutationObserver(() => this.schedule());
        this.themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme', 'class', 'style'] });
        this.colorScheme = window.matchMedia('(prefers-color-scheme: dark)');
        this.themeChanged = () => this.schedule();
        this.colorScheme.addEventListener('change', this.themeChanged);
        this.schedule();
    }

    attributeChangedCallback() {
        if (this.isConnected) this.schedule();
    }

    disconnectedCallback() {
        cancelAnimationFrame(this.frame);
        this.themeObserver?.disconnect();
        this.colorScheme?.removeEventListener('change', this.themeChanged);
        this.chart?.destroy();
        this.chart = null;
    }

    schedule() {
        cancelAnimationFrame(this.frame);
        this.frame = requestAnimationFrame(() => this.renderChart());
    }

    renderChart() {
        if (!this.isConnected) return;
        const container = this.querySelector('[data-chart-canvas]');
        if (!container) return;
        let payload;
        try { payload = JSON.parse(this.getAttribute('data-chart') || '{}'); } catch { return; }
        if (!Array.isArray(payload.labels) || !Array.isArray(payload.values) || payload.labels.length !== payload.values.length) return;

        const style = getComputedStyle(document.documentElement);
        const ink = style.getPropertyValue('--ink').trim();
        const line = style.getPropertyValue('--line').trim();
        const brand = style.getPropertyValue('--brand').trim();
        const font = { family: style.fontFamily, size: 12 };
        const rtl = document.documentElement.dir === 'rtl';
        const data = {
            labels: payload.labels.map(label => this.wrapLabel(String(label))),
            datasets: [{ label: payload.unit, data: payload.values, backgroundColor: brand, maxBarThickness: 18, borderRadius: 3 }],
        };
        const options = {
            indexAxis: 'y', responsive: true, maintainAspectRatio: false, animation: false,
            locale: document.documentElement.lang || 'en',
            plugins: { legend: { display: false }, tooltip: { rtl, titleFont: font, bodyFont: font } },
            scales: {
                x: { beginAtZero: true, reverse: rtl, suggestedMax: 1, ticks: { precision: 0, color: ink, font }, grid: { color: line }, border: { display: false } },
                y: { position: rtl ? 'right' : 'left', ticks: { autoSkip: false, color: ink, font }, grid: { display: false }, border: { display: false } },
            },
        };
        if (this.chart) {
            this.chart.data = data;
            this.chart.options = options;
            this.chart.update('none');
            return;
        }
        const canvas = document.createElement('canvas');
        // The figure and its linked table expose all chart values without relying on pointer tooltips.
        canvas.setAttribute('aria-hidden', 'true');
        container.replaceChildren(canvas);
        this.chart = new Chart(canvas, { type: 'bar', data, options });
    }

    wrapLabel(label) {
        const lines = [];
        let line = '';
        for (const word of label.split(/\s+/)) {
            if (line && `${line} ${word}`.length > 24) { lines.push(line); line = word; }
            else line = line ? `${line} ${word}` : word;
        }
        if (line) lines.push(line);
        return lines;
    }
});
