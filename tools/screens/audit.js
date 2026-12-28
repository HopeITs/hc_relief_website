/*
 * Runs inside the page (tools/screens/check.mjs puts it there). Returns the problems of what is on screen at this size and theme:
 * overflow, clipped text, small touch targets, weak contrast and a dialog that cannot be seen or used.
 */
window.__audit = (options = {}) => {
    const { touch = false, dialogOnly = false } = options;
    const root = document.documentElement;
    const width = root.clientWidth;
    const height = window.innerHeight;
    const found = new Map();
    const canvas = window.__auditCanvas ??= Object.assign(document.createElement('canvas'), { width: 1, height: 1 }).getContext('2d', { willReadFrequently: true });
    const colours = window.__auditColours ??= new Map();
    const styles = new Map();
    const style = (el) => styles.get(el) ?? styles.set(el, getComputedStyle(el)).get(el);

    // Any CSS colour (color-mix and oklch too) as red, green, blue, alpha.
    const rgba = (text) => {
        if (!colours.has(text)) {
            canvas.clearRect(0, 0, 1, 1);
            canvas.fillStyle = '#000';
            canvas.fillStyle = text;
            canvas.fillRect(0, 0, 1, 1);
            const [r, g, b, a] = canvas.getImageData(0, 0, 1, 1).data;
            colours.set(text, [r, g, b, a / 255]);
        }
        return colours.get(text);
    };
    const over = (top, under) => [0, 1, 2].map((i) => top[i] * top[3] + under[i] * (1 - top[3])).concat(1);
    const light = (c) => [0.2126, 0.7152, 0.0722].reduce((sum, k, i) => { const v = c[i] / 255; return sum + k * (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4); }, 0);
    const ratio = (a, b) => { const [x, y] = [light(a), light(b)].sort((m, n) => n - m); return (x + 0.05) / (y + 0.05); };

    // A short, stable name without any text of the page: tag and classes, with the nearest named parent.
    const label = (el) => {
        const one = (e) => e.tagName.toLowerCase() + (e.id && !/\d/.test(e.id) ? '#' + e.id : '') + [...e.classList].filter((c) => !/\d{2,}|^is-|^ltr$|^rtl$/.test(c)).slice(0, 2).map((c) => '.' + c).join('');
        const me = one(el);
        const parent = el.parentElement?.closest('[class]');
        return parent && parent !== document.body ? one(parent) + ' > ' + me : me;
    };
    const add = (kind, el, detail) => {
        const key = kind + '|' + label(el);
        const known = found.get(key);
        if (known) { known.count++; return; }
        const r = el.getBoundingClientRect();
        found.set(key, { kind, where: label(el), detail, count: 1, at: [r.left, r.top + scrollY, r.width, r.height].map(Math.round), text: (el.getAttribute('aria-label') || el.innerText || el.placeholder || '').trim().slice(0, 60) });
    };
    const hidden = (el) => {
        const s = style(el);
        if (s.visibility !== 'visible' || !el.checkVisibility({ opacityProperty: true, visibilityProperty: true, contentVisibilityAuto: true })) return true;
        for (let e = el; e && e !== root; e = e.parentElement) {
            const c = style(e);
            const r = e.getBoundingClientRect();
            // The usual ways of hiding text for screen readers only, a skip link waiting above the page, or a closed side menu.
            if (r.width <= 1.5 || r.height <= 1.5 && c.overflow !== 'visible' || c.clipPath.startsWith('inset(50%') || c.clip === 'rect(0px, 0px, 0px, 0px)') return true;
            if (c.position === 'fixed' && (r.right <= 0 || r.left >= width || r.bottom <= 0 || r.top >= height)) return true;
            if (c.position === 'absolute' && r.bottom + scrollY <= 0) return true;
        }
        return false;
    };

    const dialogs = [...document.querySelectorAll('dialog[open], [role="dialog"]')].filter((d) => d.checkVisibility({ opacityProperty: true, visibilityProperty: true }));
    const dialog = dialogs.at(-1);
    if (dialog) {
        const r = dialog.getBoundingClientRect();
        const seen = r.width >= 40 && r.height >= 40 && r.right > 0 && r.left < width && r.bottom > 0 && r.top < height;
        if (!seen) add('dialog', dialog, `not on screen (${Math.round(r.width)}×${Math.round(r.height)})`);
        else {
            if (r.left < -1 || r.right > width + 1) add('dialog', dialog, 'wider than the screen');
            const scrolls = (e) => { for (let x = e; x && x !== document.body; x = x.parentElement) if (/auto|scroll/.test(style(x).overflowY)) return true; return [...e.querySelectorAll('*')].some((c) => /auto|scroll/.test(style(c).overflowY) && c.scrollHeight > c.clientHeight); };
            if ((r.top < -1 || r.bottom > height + 1) && !scrolls(dialog)) add('dialog', dialog, 'taller than the screen and does not scroll');
            const x = Math.min(width - 1, Math.max(1, (Math.max(r.left, 0) + Math.min(r.right, width)) / 2));
            const y = Math.min(height - 1, Math.max(1, Math.max(r.top, 0) + 12));
            const top = document.elementFromPoint(x, y);
            if (top && !dialog.contains(top) && !top.contains(dialog)) add('dialog', dialog, 'covered by ' + label(top));
        }
    }

    if (!dialogOnly && root.scrollWidth > width + 1) {
        const scrollX = Math.abs(root.scrollLeft);
        let named = 0;
        for (const el of document.body.querySelectorAll('*')) {
            const r = el.getBoundingClientRect();
            if (r.width === 0 || (r.right <= width + 1 && r.left >= -1) || hidden(el)) continue;
            let held = false;
            for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) if (style(p).overflowX !== 'visible') { held = true; break; }
            if (held || [...el.children].some((c) => { const q = c.getBoundingClientRect(); return q.width > 0 && (q.right > width + 1 || q.left < -1); })) continue;
            add('overflow', el, `page is ${root.scrollWidth}px wide on ${width}px`);
            if (++named === 6) break;
        }
        if (named === 0) add('overflow', document.body, `page is ${root.scrollWidth}px wide on ${width}px (${scrollX})`);
    }

    // A side menu goes up and down; when it also slides sideways its words are cut.
    if (!dialogOnly) for (const el of document.querySelectorAll('aside, nav')) {
        const s = style(el);
        if (/auto|scroll/.test(s.overflowY) && el.scrollHeight > el.clientHeight + 1 && /auto|scroll/.test(s.overflowX) && el.scrollWidth > el.clientWidth + 1 && !hidden(el)) add('clipped', el, `slides sideways: ${el.scrollWidth}px in ${el.clientWidth}px`);
    }

    const scope = dialog && dialogOnly ? dialog : document.body;
    const backdrop = (el) => {
        const layers = [];
        for (let e = el; e; e = e.parentElement) {
            const s = style(e);
            if (s.backgroundImage !== 'none' && /url|gradient/.test(s.backgroundImage)) return null;
            const c = rgba(s.backgroundColor);
            if (c[3] > 0) { layers.push(c); if (c[3] > 0.995) break; }
        }
        const base = layers.length && layers.at(-1)[3] > 0.995 ? layers.pop() : rgba(style(root).backgroundColor)[3] > 0.5 ? rgba(style(root).backgroundColor) : [255, 255, 255, 1];
        return layers.reverse().reduce((under, c) => over(c, under), base);
    };
    const fade = (el) => { let o = 1; for (let e = el; e; e = e.parentElement) o *= parseFloat(style(e).opacity); return o; };
    const off = (el) => el.closest(':disabled, [aria-disabled="true"], [inert]') !== null;

    for (const el of scope.querySelectorAll('*')) {
        if (el.closest('svg, canvas, script, style, template, noscript, .leaflet-container') || hidden(el)) continue;
        const s = style(el);
        const field = el.matches('input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]), select, textarea');
        const own = [...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim() !== '');

        if (own && !field) {
            // Cut by its own box, or by a parent that hides what does not fit. A box that scrolls is not cut.
            const cutX = /hidden|clip/.test(s.overflowX) && el.scrollWidth > el.clientWidth + 1 && el.clientWidth > 0;
            const cutY = /hidden|clip/.test(s.overflowY) && el.scrollHeight > el.clientHeight + 3 && el.clientHeight > 0;
            if ((cutX || cutY) && !el.closest('[title]')) add('clipped', el, cutX ? `${el.scrollWidth}px of text in ${el.clientWidth}px` : `${el.scrollHeight}px of lines in ${el.clientHeight}px`);
            else {
                const range = document.createRange();
                range.selectNodeContents(el);
                const t = range.getBoundingClientRect();
                for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) {
                    const c = style(p);
                    if (/auto|scroll/.test(c.overflowX + c.overflowY)) break;
                    if (!/hidden|clip/.test(c.overflowX + c.overflowY)) continue;
                    const b = p.getBoundingClientRect();
                    if ((/hidden|clip/.test(c.overflowX) && (t.right > b.right + 2 || t.left < b.left - 2)) || (/hidden|clip/.test(c.overflowY) && (t.bottom > b.bottom + 4 || t.top < b.top - 4))) { el.closest('[title]') || add('clipped', el, 'cut by ' + label(p)); }
                    break;
                }
            }
        }

        if ((own || field) && !off(el) && !el.closest('option')) {
            const back = backdrop(el);
            if (back) {
                const size = parseFloat(s.fontSize);
                const need = size >= 24 || (size >= 18.66 && parseInt(s.fontWeight) >= 700) ? 3 : 4.5;
                const see = (colour, what) => {
                    const c = [...rgba(colour)];
                    c[3] *= fade(el);
                    const r = ratio(over(c, back), back);
                    if (r < need - 0.02) add('contrast', el, `${what} ${r.toFixed(2)} of ${need}`);
                };
                if (own || el.value) see(s.color, 'text');
                if (field && el.placeholder && !el.value) see(getComputedStyle(el, '::placeholder').color, 'placeholder');
            }
        }

        const press = el.matches('a[href], button, select, summary, textarea, input:not([type=hidden]), [role="button"], [role="tab"], [role="switch"], [wire\\:click]');
        if ((field || el.matches('button')) && !off(el)) {
            const around = backdrop(el.parentElement);
            const inside = backdrop(el);
            // A field without a line of its own inside a framed box (the search box): the box is its edge.
            const framed = field && parseFloat(s.borderTopWidth) === 0 && [el.parentElement, el.parentElement?.parentElement].some((p) => p && parseFloat(style(p).borderTopWidth) > 0 && backdrop(p.parentElement) && ratio(over(rgba(style(p).borderTopColor), backdrop(p.parentElement)), backdrop(p.parentElement)) >= 2.98);
            if (!framed && around && inside && (field || (parseFloat(s.borderTopWidth) > 0 && (rgba(s.borderTopColor)[3] ?? 1) > 0))) {
                const edge = parseFloat(s.borderTopWidth) > 0 ? ratio(over(rgba(s.borderTopColor), around), around) : 1;
                const best = Math.max(edge, ratio(inside, around));
                if (best < 2.98) add('border', el, `${best.toFixed(2)} of 3`);
            }
        }
        if (touch && press && !off(el)) {
            let r = el.getBoundingClientRect();
            const holder = el.matches('input[type=checkbox], input[type=radio], input[type=file]') ? el.closest('label') ?? (el.id ? document.querySelector(`label[for="${CSS.escape(el.id)}"]`) : null) : null;
            if (holder) { const h = holder.getBoundingClientRect(); r = { width: Math.max(r.width, h.width), height: Math.max(r.height, h.height) }; }
            // A link inside a sentence is read, not aimed at; a field inside a taller label takes the label's height.
            const inText = el.matches('a') && s.display === 'inline' && [...el.parentElement.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim().length > 2);
            if (!inText && (r.width < 43.5 || r.height < 43.5)) add('touch', el, `${Math.round(r.width)}×${Math.round(r.height)}`);
        }
    }

    return { problems: [...found.values()], dialog: dialog ? label(dialog) : null, width, scrollWidth: root.scrollWidth };
};
