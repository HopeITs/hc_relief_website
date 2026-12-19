// Builds the Hope Center program icons (Relief + Micro) from the official white logo.
// Run: node tools/brand-icons/make.mjs   (needs Microsoft Edge for the PNG step)
// Design: white family emblem on top, a band with the program letters (RE / MP) below.
// Colors are only the brand-guideline ones: #BE1F24 red, #414042 / #6D6E71 grays, #FFFFFF, #232324 (dark canvas).
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { spawnSync } from 'node:child_process';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '../..');
const logo = fs.readFileSync(path.join(here, 'hope-center-white.svg'), 'utf8');

const paths = [...logo.matchAll(/<path class="cls-1" d="([^"]+)"/g)].map((m) => m[1]);
const EMBLEM_O = paths[paths.length - 1];
const EMBLEM_FAMILY = paths.find((d) => d.startsWith('M88.14'));
const LETTER_P = paths[0];
const LETTER_E = [...logo.matchAll(/<polygon class="cls-1" points="([^"]+)"/g)].map((m) => m[1]).find((p) => p.startsWith('143.17'));
if (!EMBLEM_O || !EMBLEM_FAMILY || !LETTER_P || !LETTER_E) throw new Error('logo shapes not found');

const W = '#FFFFFF';
const THEMES = {
  relief: {
    name: 'Relief', letters: 'RE',
    light: { bg: '#414042', band: W, ink: '#414042' },
    dark: { bg: '#232324', band: '#6D6E71', ink: W },
  },
  micro: {
    name: 'Micro', letters: 'MP',
    light: { bg: '#BE1F24', band: W, ink: '#BE1F24' },
    dark: { bg: '#232324', band: '#BE1F24', ink: W },
  },
};

// letter artwork in logo units (height 45.33); R = logo P + a leg, M drawn to the same stem weight
const R_LEG = 'M121.5 26H130.2L140 45.33H131.3Z';
const M_PATH = 'M0 0H8.6L22.5 27L36.4 0H45V45.33H37.3V13.5L24.5 38H20.5L7.7 13.5V45.33H0Z';
function letters(code, fill) {
  const stroke = `stroke="${fill}" stroke-width="2.4" stroke-linejoin="miter" stroke-miterlimit="1.5"`;
  if (code === 'RE') {
    return { w: 73.5 + 2.4, h: 45.33 + 2.4, x0: -1.2, y0: -1.2,
      svg: `<g fill="${fill}" ${stroke}><g transform="translate(-104.1 0)"><path d="${LETTER_P}"/><path d="${R_LEG}"/></g><polygon transform="translate(-99.2 0)" points="${LETTER_E}"/></g>` };
  }
  return { w: 86.8 + 2.4, h: 45.33 + 2.4, x0: -1.2, y0: -1.2,
    svg: `<g fill="${fill}" ${stroke}><path d="${M_PATH}"/><path transform="translate(-51.1 0)" d="${LETTER_P}"/></g>` };
}
const place = (o, cx, cy, mw, mh) => {
  const s = Math.min(mw / o.w, mh / o.h);
  return `<g transform="translate(${cx} ${cy}) scale(${s.toFixed(4)}) translate(${(-(o.x0 + o.w / 2)).toFixed(3)} ${(-(o.y0 + o.h / 2)).toFixed(3)})">${o.svg}</g>`;
};
const emblem = { x0: 51.3, y0: 0, w: 48.2, h: 45.4, svg: `<g fill="${W}"><path d="${EMBLEM_O}"/><path d="${EMBLEM_FAMILY}"/></g>` };

// layouts: 'big' for app icons, 'small' (optical size) for favicon and 16-48px
const LAYOUT = {
  big: { band: 304, emb: [256, 158, 250, 236], let: [256, 410, 380, 150] },
  small: { band: 270, emb: [256, 134, 196, 184], let: [256, 392, 400, 190] },
};

// shape: 'round' (transparent corners), 'square' (full bleed), 'maskable' (full bleed, content inside the 80% safe zone)
export function iconBody(program, mode, layout = 'big', shape = 'round', colors) {
  const t = THEMES[program]; const c = colors ?? t[mode]; const L = LAYOUT[layout];
  const emb = place(emblem, ...L.emb);
  const let_ = place(letters(t.letters, c.ink), ...L.let);
  if (shape === 'maskable') {
    const k = 0.78; const by = 256 + (L.band - 256) * k;
    return `<rect width="512" height="512" fill="${c.bg}"/><rect y="${by.toFixed(1)}" width="512" height="${(512 - by).toFixed(1)}" fill="${c.band}"/><g transform="translate(256 256) scale(${k}) translate(-256 -256)">${emb}${let_}</g>`;
  }
  if (shape === 'square') {
    return `<rect width="512" height="512" fill="${c.bg}"/><rect y="${L.band}" width="512" height="${512 - L.band}" fill="${c.band}"/>${emb}${let_}`;
  }
  return `<rect width="512" height="512" rx="112" fill="${c.bg}"/><path fill="${c.band}" d="M0 ${L.band}H512V400A112 112 0 0 1 400 512H112A112 112 0 0 1 0 400Z"/>${emb}${let_}`;
}
const svgDoc = (body, size = 512) => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" width="${size}" height="${size}">${body}</svg>`;

// adaptive favicon: follows the browser's light/dark scheme
function faviconSvg(program) {
  const t = THEMES[program];
  const css = `.bg{fill:${t.light.bg}}.bd{fill:${t.light.band}}.ink{fill:${t.light.ink};stroke:${t.light.ink}}@media (prefers-color-scheme:dark){.bg{fill:${t.dark.bg}}.bd{fill:${t.dark.band}}.ink{fill:${t.dark.ink};stroke:${t.dark.ink}}}`;
  let body = iconBody(program, 'light', 'small', 'round');
  body = body.replace(/<rect width="512" height="512" rx="112" fill="[^"]+"\/>/, '<rect class="bg" width="512" height="512" rx="112"/>')
    .replace(/<path fill="[^"]+" d="M0 270/, '<path class="bd" d="M0 270')
    .replace(/<g fill="[^"]+" stroke="[^"]+" stroke-width="2.4"/g, '<g class="ink" stroke-width="2.4"');
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><style>${css}</style>${body}</svg>`;
}

// ---- PNG rendering through Edge headless -------------------------------------------------------
const EDGE = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
function png(svg, size, out, tmp) {
  const html = path.join(tmp, `r-${path.basename(out)}.html`);
  fs.writeFileSync(html, `<!doctype html><meta charset="utf-8"><style>html,body{margin:0;background:transparent;overflow:hidden}svg{display:block}</style>${svg.replace(/width="\d+" height="\d+"/, `width="${size}" height="${size}"`)}`);
  const r = spawnSync(EDGE, ['--headless=new', '--disable-gpu', '--hide-scrollbars', '--default-background-color=00000000', `--window-size=${size},${size}`, `--screenshot=${out}`, 'file:///' + html.replace(/\\/g, '/')], { encoding: 'utf8' });
  if (!fs.existsSync(out)) throw new Error('render failed ' + out + '\n' + r.stderr);
  const b = fs.readFileSync(out); const w = b.readUInt32BE(16), h = b.readUInt32BE(20);
  if (w !== size || h !== size) throw new Error(`bad size ${w}x${h} for ${out}`);
}
function ico(pngs, out) { // PNG-in-ICO container
  const n = pngs.length; const head = Buffer.alloc(6 + 16 * n); head.writeUInt16LE(0, 0); head.writeUInt16LE(1, 2); head.writeUInt16LE(n, 4);
  let off = head.length;
  pngs.forEach(({ size, data }, i) => { const e = 6 + 16 * i; head[e] = size >= 256 ? 0 : size; head[e + 1] = size >= 256 ? 0 : size; head.writeUInt16LE(1, e + 4); head.writeUInt16LE(32, e + 6); head.writeUInt32LE(data.length, e + 8); head.writeUInt32LE(off, e + 12); off += data.length; });
  fs.writeFileSync(out, Buffer.concat([head, ...pngs.map((p) => p.data)]));
}

function build(program, outDir, tmp, { webIcons }) {
  fs.mkdirSync(outDir, { recursive: true });
  const f = (n) => path.join(outDir, n);
  // source SVGs
  fs.writeFileSync(f('favicon.svg'), faviconSvg(program));
  for (const m of ['light', 'dark']) fs.writeFileSync(f(`icon-${m}.svg`), svgDoc(iconBody(program, m, 'big', 'round')));
  // PNGs for the web app / manifest
  png(svgDoc(iconBody(program, 'light', 'big', 'round')), 192, f('icon-192.png'), tmp);
  png(svgDoc(iconBody(program, 'light', 'big', 'round')), 512, f('icon-512.png'), tmp);
  png(svgDoc(iconBody(program, 'light', 'big', 'maskable')), 512, f('icon-maskable-512.png'), tmp);
  png(svgDoc(iconBody(program, 'light', 'big', 'square')), 180, f('apple-touch-icon.png'), tmp);
  // favicon.ico (optical-size variant) and desktop icon
  const fav = [16, 32, 48].map((size) => { const o = path.join(tmp, `${program}-fav-${size}.png`); png(svgDoc(iconBody(program, 'light', 'small', 'round')), size, o, tmp); return { size, data: fs.readFileSync(o) }; });
  ico(fav, f(webIcons ? 'favicon.ico' : 'favicon.ico'));
  const desk = [];
  for (const size of [16, 24, 32, 48, 64, 128, 256]) {
    const o = path.join(tmp, `${program}-desk-${size}.png`); png(svgDoc(iconBody(program, 'light', size <= 48 ? 'small' : 'big', 'round')), size, o, tmp); desk.push({ size, data: fs.readFileSync(o) });
  }
  ico(desk, f('app-icon.ico'));
  for (const m of ['light', 'dark']) png(svgDoc(iconBody(program, m, 'big', 'round')), 1024, f(`app-icon-${m}-1024.png`), tmp);
}

const tmp = process.env.ICON_TMP || path.join(root, 'storage', 'app', 'tmp-icons');
fs.mkdirSync(tmp, { recursive: true });
const only = process.argv[2];
if (!only || only === 'relief') build('relief', path.join(root, 'public', 'assets', 'icons'), tmp, { webIcons: true });
if (!only || only === 'micro') build('micro', process.env.MICRO_OUT || path.join(root, 'storage', 'app', 'brand', 'micro-icons'), tmp, { webIcons: false });
console.log('done');
