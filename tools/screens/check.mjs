/**
 * R04 of the redesign plan: opens every page as every role, in Arabic and English, light and dark, at every width of the plan, then
 * opens the dialogs, menus and forms of each page, and reports what is wrong (see audit.js). Needs only Node 22 and Edge or Chrome,
 * both already on the machine; no package is installed. It works on a local copy only (prepare.php refuses anything else).
 *
 *   node tools/screens/check.mjs                         everything
 *   node tools/screens/check.mjs --pages=families --roles=administrator --langs=ar
 *   node tools/screens/check.mjs --shots=D:/private/before --shot-widths=375,768,1280   (--shot-forms: also the forms that open inside a page)
 *   node tools/screens/check.mjs --self-test             a made-up page with one of each problem must be caught
 *
 * The report goes to storage/app/private/screens (not in git): report.md has no text of the pages, report.json has short pieces of it.
 */
import { spawn, execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const HERE = dirname(fileURLToPath(import.meta.url));
const ROOT = resolve(HERE, '../..');
const args = Object.fromEntries(process.argv.slice(2).map((a) => { const [k, ...v] = a.replace(/^--/, '').split('='); return [k, v.length ? v.join('=') : true]; }));
const listOf = (name, all) => (args[name] ? String(args[name]).split(',') : all);
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));

/** [width, height, touch]. 640 is the 1280 laptop zoomed to 200%. */
const SIZES = [[320, 640, true], [375, 812, true], [414, 896, true], [844, 390, true], [768, 1024, true], [1024, 768, true], [640, 400, false], [1280, 800, false], [1440, 900, false], [1920, 1080, false]]
    .filter(([w]) => !args.widths || listOf('widths').includes(String(w)));
const THEMES = listOf('themes', ['light', 'dark']);
const LANGS = listOf('langs', ['ar', 'en']);
const WORKERS = Number(args.workers ?? 6);
const PORT = Number(args.port ?? 8041);
const SHOTS = args.shots && args.shots !== true ? resolve(String(args.shots)) : null;
const SHOT_WIDTHS = listOf('shot-widths', ['375', '768', '1280']).map(Number);
const OUT = resolve(String(args.out ?? join(ROOT, 'storage/app/private/screens')));

/** Route name => address after the language. Every GET route is either here or in SKIP; a new one that is in neither stops the script. */
const pages = (s) => ({
    'home': '', 'account.password': '/account/password', 'admin.accounts.index': '/admin/accounts', 'admin.audit': '/admin/audit', 'admin.centers.index': '/admin/centers',
    'attachments.index': '/attachments', 'balances.index': '/balances', 'funders.index': '/funders', 'budgets.index': '/budgets', 'budgets.index#one': `/budgets?center=${s.center}&budget=${s.budget}`,
    'complaints.index': '/complaints', 'complaints.create': `/complaints/create/${s.center}/${s.family}`, 'complaints.report': '/complaints/report',
    'complaints.show': `/complaints/${s.center}/${s.complaint}`, 'complaints.show#closed': `/complaints/${s.center}/${s.closedComplaint}`, 'criteria.index': '/criteria',
    'distribution-lists.index': '/distribution-lists', 'distributions.index': '/distributions', 'distributions.index#one': `/distributions?center=${s.center}&distribution=${s.pendingDistribution}`,
    'distributions.index#draft': `/distributions?center=${s.center}&distribution=${s.draftDistribution}`, 'distributions.calendar': '/distributions/calendar', 'distributions.calendar#week': '/distributions/calendar?view=week', 'distributions.calendar#list': '/distributions/calendar?view=agenda',
    'distributions.catalogue': '/distributions/catalogue', 'distributions.orphans': '/distributions/orphans', 'distributions.scales': '/distributions/scales',
    'distributions.needs': `/distributions/${s.center}/needs/${s.needsDistribution}`, 'payouts.show': `/distributions/${s.center}/${s.pendingList}`,
    'payouts.show#draft': `/distributions/${s.center}/${s.draftList}`, 'payouts.show#closed': `/distributions/${s.center}/${s.closedList}`,
    'families.index': '/families', 'families.index#empty': '/families?search=zzzzzz', 'families.active': '/families/active', 'families.aid': '/families/aid-history', 'families.create': '/families/create', 'entry.family': `/entry/${s.center}/${s.family}`,
    'families.map': '/families/map', 'families.show': `/families/${s.center}/${s.family}`, 'families.edit': `/families/${s.center}/${s.family}/edit`,
    'pages.index': '/pages', 'forms.index': '/forms', 'help': '/help', 'legacy-scores.rules': '/legacy-scores/rules', 'legacy-scores.show': `/legacy-scores/${s.center}/${s.score}`, 'lookups.index': '/lookups',
    'micro.check': '/micro-check', 'partner.home': '/my-distributions', 'partners.index': '/partners', 'partners.index#one': `/partners?center=${s.center}&partner=${s.partner}`, 'balances.index#one': `/balances?center=${s.center}&partner=${s.partner}`, 'people.index': '/people', 'people.create': `/people/create/${s.family}`,
    'people.show': `/people/${s.center}/${s.person}`, 'people.edit': `/people/${s.center}/${s.person}/edit`,
    'reports.index': '/reports', ...Object.fromEntries(['distribution_age_gender', 'compare', 'schedule', 'indicators', 'productivity', 'received_families', 'why', 'months'].map((r) => [`reports.index#${r}`, `/reports?report=${r}&distribution[0]=${s.pendingDistribution}`])),
    'reports.index#reasons': '/reports?report=why&first=2025-12-31&second=today&names=status_4', 'reports.index#day': '/reports?moment=day&day=2026-06-30&names=0', 'reports.finance': '/reports/finance', 'reports.finance#two': '/reports/finance?by=program&then=partner',
    'reports.statistics': '/reports/statistics', ...Object.fromEntries(['energy', 'aid', 'people', 'work', 'health', 'migration'].map((g) => [`reports.statistics#${g}`, `/reports/statistics?group=${g}`])),
    'scan.show': '/scan', 'search.index': '/search', 'visits.index': '/visits', 'visits.create': `/visits/create/${s.center}/${s.family}`,
    'visits.show': `/visits/${s.center}/${s.visit}`, 'visits.edit': `/visits/${s.center}/${s.visit}/edit`, 'error-404': '/no-such-page',
});
const GUEST = (link) => ({ 'auth.login': '/login', 'password.forgot': '/forgot-password', 'password.edit': link });
/** Papers have one size of their own: opened at 1280 only, for the picture and for errors. */
const PAPER = (s) => ({ 'payouts.print': `/distributions/${s.center}/${s.pendingList}/print`, 'families.card': `/families/${s.center}/${s.cardFamily}/card` });
const SKIP = { 'admin.audit.export': 'file', 'attachments.show': 'file', 'attachments.logo': 'image', 'budgets.export': 'file', 'distributions.needs.export': 'file', 'distributions.orphans.csv': 'file',
    'exports.table': 'file', 'families.cards': 'paper: the same sheet as families.card, for a whole partner', 'payouts.signature': 'image', 'records.export': 'file', 'reports.export': 'file', 'reports.finance.export': 'file', 'reports.finance.summary': 'file' };

/** What may be pressed: it opens something and stores nothing (the entry page keeps a draft of the test account). Anything else on a page is left alone. */
const OPENS = String.raw`^(create\w*|edit\w*(\(.*\))?|open\w+(\(.*\))?|startEdit(\(.*\))?|startEnding|select(Tab)?\(.*\)|pick\(.*\)|choose\(.*\)|show\(.*\)|toggle\(.*\)|addMember|toggleEdit|addFor\(.*\)|\$set\('(tab|view|report|group|source)',.*\))$`;
const OPENS_ALPINE = String.raw`open\s*=\s*(true|!\s*open)|\bshow\(\)|nav = !nav|all = !all|KeyK|-filters'|attachments-|start\('(approve|close|unapprove|reopen|return)'|showModal`;

// ---------------------------------------------------------------- the browser

class Browser {
    static async open() {
        const path = [process.env.BROWSER_PATH, 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', 'C:/Program Files/Microsoft/Edge/Application/msedge.exe', 'C:/Program Files/Google/Chrome/Application/chrome.exe',
            '/usr/bin/google-chrome', '/usr/bin/chromium', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'].find((p) => p && existsSync(p));
        if (!path) throw new Error('No Edge or Chrome was found. Name one in BROWSER_PATH.');
        const b = new Browser();
        b.profile = mkdtempSync(join(tmpdir(), 'screens-'));
        b.process = spawn(path, ['--headless=new', '--remote-debugging-port=0', `--user-data-dir=${b.profile}`, '--no-first-run', '--no-default-browser-check', '--disable-extensions', '--disable-background-networking', '--disable-sync', '--mute-audio', '--force-color-profile=srgb', 'about:blank'], { stdio: ['ignore', 'ignore', 'pipe'] });
        const address = await new Promise((done, fail) => {
            let text = '';
            b.process.stderr.on('data', (d) => { text += d; const m = /DevTools listening on (ws:\S+)/.exec(text); if (m) done(m[1]); });
            b.process.on('exit', () => fail(new Error('The browser closed: ' + text.slice(-300))));
            setTimeout(() => fail(new Error('The browser did not start.')), 20000).unref();
        });
        b.socket = new WebSocket(address);
        await new Promise((done, fail) => { b.socket.onopen = done; b.socket.onerror = fail; });
        b.waiting = new Map();
        b.tabs = new Map();
        b.last = 0;
        b.socket.onmessage = ({ data }) => {
            const m = JSON.parse(data);
            if (m.id) { const w = b.waiting.get(m.id); b.waiting.delete(m.id); m.error ? w?.fail(new Error(`${w.method}: ${m.error.message}`)) : w?.done(m.result); } else b.tabs.get(m.sessionId)?.event(m.method, m.params);
        };
        return b;
    }

    send(method, params = {}, sessionId = undefined) {
        const id = ++this.last;
        return new Promise((done, fail) => {
            const late = setTimeout(() => this.waiting.delete(id) && fail(new Error(`${method} took too long`)), 60000);
            this.waiting.set(id, { done: (r) => { clearTimeout(late); done(r); }, fail: (e) => { clearTimeout(late); fail(e); }, method });
            this.socket.send(JSON.stringify({ id, method, params, sessionId }));
        });
    }

    async tab() {
        const { browserContextId } = await this.send('Target.createBrowserContext');
        const { targetId } = await this.send('Target.createTarget', { url: 'about:blank', browserContextId });
        const { sessionId } = await this.send('Target.attachToTarget', { targetId, flatten: true });
        const tab = new Tab(this, sessionId);
        this.tabs.set(sessionId, tab);
        await Promise.all(['Page', 'Runtime', 'Network', 'Log'].map((d) => tab.send(d + '.enable')));
        await tab.send('Page.addScriptToEvaluateOnNewDocument', { source: readFileSync(join(HERE, 'audit.js'), 'utf8') });
        return tab;
    }

    async close() {
        await this.send('Browser.close').catch(() => {});
        await sleep(600);
        this.process.kill();
        try { rmSync(this.profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 }); } catch { /* a temporary folder; Windows removes it later */ }
    }
}

class Tab {
    errors = [];
    busy = new Set();
    quietSince = Date.now();
    status = 0;

    constructor(browser, session) { this.browser = browser; this.session = session; }

    send(method, params) { return this.browser.send(method, params, this.session); }

    event(method, p) {
        if (method === 'Network.requestWillBeSent' && !p.request.url.startsWith('data:')) this.busy.add(p.requestId);
        if (method === 'Network.loadingFinished' || method === 'Network.loadingFailed') { this.busy.delete(p.requestId); this.quietSince = Date.now(); }
        if (method === 'Network.responseReceived') {
            if (p.type === 'Document') this.status = p.response.status;
            else if (p.response.status >= 400) this.errors.push(`${p.response.status} ${new URL(p.response.url).pathname.replace(/\d+/g, 'N')}`);
        }
        if (method === 'Runtime.exceptionThrown') this.errors.push((p.exceptionDetails.exception?.description ?? p.exceptionDetails.text).split('\n')[0]);
        if (method === 'Runtime.consoleAPICalled' && p.type === 'error') this.errors.push('console: ' + p.args.map((a) => a.value ?? a.description ?? '').join(' ').split('\n')[0].slice(0, 160));
        if (method === 'Page.javascriptDialogOpening') this.send('Page.handleJavaScriptDialog', { accept: false }).catch(() => {});
    }

    async run(expression) {
        const r = await this.send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
        if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description ?? r.exceptionDetails.text);
        return r.result.value;
    }

    /** Nothing on the network for a moment, and the fonts are in. */
    async quiet(limit = 20000) {
        const end = Date.now() + limit;
        while (Date.now() < end && (this.busy.size > 0 || Date.now() - this.quietSince < 250)) await sleep(40);
        this.busy.clear();
        await this.run('document.fonts.ready.then(() => true)');
    }

    async open(url) {
        this.busy.clear();
        this.quietSince = Date.now();
        await this.send('Page.navigate', { url });
        for (let i = 0; i < 1500 && (await this.run('location.href !== "about:blank" && document.readyState').catch(() => '')) !== 'complete'; i++) await sleep(20);
        await this.quiet();
        // Still pictures: a colour half way through a transition is not a finding.
        await this.run('{ const s = document.createElement("style"); s.textContent = "*, *::before, *::after { transition: none !important; animation: none !important; caret-color: transparent !important }"; document.head.append(s) } true');
    }

    async size([width, height, touch]) {
        await this.send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: touch });
        await this.send('Emulation.setTouchEmulationEnabled', { enabled: touch, maxTouchPoints: touch ? 5 : 1 });
    }

    async picture(path, full) {
        const size = full ? (await this.send('Page.getLayoutMetrics')).cssContentSize : null;
        const { data } = await this.send('Page.captureScreenshot', { format: 'jpeg', quality: 60, captureBeyondViewport: full, ...(full ? { clip: { x: 0, y: 0, width: size.width, height: Math.min(size.height, 6000), scale: 1 } } : {}) });
        mkdirSync(dirname(path), { recursive: true });
        writeFileSync(path, Buffer.from(data, 'base64'));
    }
}

// ---------------------------------------------------------------- one page

const problems = [];
const visited = [];
const pressed = [];

/** Every size and theme of what is on screen now. */
async function measure(tab, where, { dialogOnly = false, sizes = SIZES } = {}) {
    for (const size of sizes) {
        await tab.size(size);
        for (const theme of THEMES) {
            const r = await tab.run(`(async () => { document.documentElement.dataset.theme = '${theme}'; await new Promise((d) => requestAnimationFrame(() => requestAnimationFrame(d))); return window.__audit({ touch: ${size[2]}, dialogOnly: ${dialogOnly} }); })()`);
            where.dialog ??= r.dialog;
            for (const p of r.problems) problems.push({ ...where, width: size[0], theme, ...p });
            if (SHOTS && SHOT_WIDTHS.includes(size[0]) && (!where.opened || where.dialog || args['shot-forms'])) {
                const name = where.page.replace(/[^\w.-]+/g, '~') + (where.opened ? '~~' + where.opened.replace(/[^\w]+/g, '-').slice(0, 50) : '');
                await tab.picture(join(SHOTS, where.role, where.lang, theme, String(size[0]), name + '.jpg'), !where.dialog);
            }
        }
    }
}

function errors(tab, where) {
    for (const text of new Set(tab.errors.splice(0))) problems.push({ ...where, width: 0, theme: '', kind: 'script', where: text, detail: '', count: 1, text: '' });
}

/** The buttons on screen that open something, one of each kind; those of the frame (header, menu, bottom bar) only where asked. */
const openers = (frame) => `(() => {
    const wire = new RegExp(${JSON.stringify(OPENS)}), alpine = new RegExp(${JSON.stringify(OPENS_ALPINE)}), seen = new Set();
    window.__openers = new Map();
    for (const el of document.querySelectorAll('button, summary, a, [role="button"], [wire\\\\:click]')) {
        if (!el.checkVisibility({ opacityProperty: true, visibilityProperty: true }) || el.closest(':disabled') || el.hasAttribute('wire:confirm') || el.closest('.hc-pager, [aria-expanded="true"]') === el) continue;
        if (!${frame} && el.closest('.hc-header, .hc-sidebar, .hc-bottombar, .hc-bottom, footer')) continue;
        const attribute = (test) => [...el.attributes].find((a) => test.test(a.name))?.value;
        const w = attribute(/^wire:click/), x = attribute(/^(x-on:|@)click(?!\\.(outside|self))/) ?? el.getAttribute('onclick');
        const ok = w !== undefined ? wire.test(w) : x ? alpine.test(x) || el.hasAttribute('aria-haspopup') || el.getAttribute('aria-expanded') === 'false' : el.matches('summary');
        if (!ok) continue;
        const key = (w ?? x ?? 'summary').replace(/\\d+/g, 'N').replace(/\\s+/g, ' ').replace(/JSON\\.parse\\(.*?\\)|"[^"]*"/g, '…').slice(0, 90) + ' ' + [...el.classList].slice(0, 2).map((c) => '.' + c).join('');
        if (!seen.has(key)) { seen.add(key); window.__openers.set(key, el); }
    }
    const all = [...document.querySelectorAll('[wire\\\\:click="selectAllPending"]')].find((e) => e.checkVisibility());
    if (all) window.__openers.set('selectAllPending + openBulk', all);
    const add = [...document.querySelectorAll('[wire\\\\:click="startAdding"]')].find((e) => e.checkVisibility());
    if (add) for (const kind of ['slot', 'visit', 'reminder']) window.__openers.set('startAdding + ' + kind, add);
    const edit = [...document.querySelectorAll('.hc-board [wire\\\\:click="toggleEdit"]')].find((e) => e.checkVisibility());
    if (edit) window.__openers.set('toggleEdit + openPicker', edit);
    return [...window.__openers.keys()];
})()`;

async function visit(tab, base, job) {
    const { role, lang, page, path, paper } = job;
    const where = { role, lang, page };
    const url = /^\w+:/.test(path) ? path : `${base}/${lang}${path}`;
    tab.errors.length = 0;
    await tab.size(SIZES[0]);
    await tab.open(url);
    const landed = await tab.run('location.pathname');
    if (role !== 'guest' && landed.endsWith('/login')) throw new Error('not signed in');
    visited.push({ ...where, status: tab.status, moved: landed !== new URL(url).pathname ? landed.replace(/\d+/g, 'N') : null });
    // A page may also hide from a role that has no right to it.
    if (tab.status === 403 || (tab.status === 404 && role !== 'administrator' && page !== 'error-404')) return;
    if (tab.status >= 400 && page !== 'error-404') { problems.push({ ...where, width: 0, theme: '', kind: 'script', where: `the page answered ${tab.status}`, detail: '', count: 1, text: '' }); return; }
    await measure(tab, where, paper ? { sizes: [[1280, 800, false]] } : {});
    errors(tab, where);
    if (paper || args['no-dialogs'] || !['administrator', 'partner_staff', 'self-test'].includes(role)) return;

    const done = new Set();
    for (const first of [[375, 812, true], [1280, 800, false]]) {
        await tab.size(first);
        await tab.open(url);
        for (const key of await tab.run(openers(page === 'home' || role === 'self-test'))) {
            if (done.has(key)) continue;
            done.add(key);
            await tab.size(first);
            await tab.open(url);
            tab.errors.length = 0;
            const at = { ...where, opened: key, dialog: null };
            const before = await tab.run('location.href');
            const there = await tab.run(`${openers(page === 'home' || role === 'self-test')}, ((e) => { e?.click(); return Boolean(e); })(window.__openers.get(${JSON.stringify(key)}))`);
            await sleep(120);
            await tab.quiet();
            if (key.includes('openBulk')) { await tab.run(`document.querySelector('[wire\\\\:click="openBulk"]')?.click()`); await sleep(120); await tab.quiet(); }
            if (key.startsWith('startAdding + ')) { await tab.run(`[...document.querySelectorAll('.is-kinds button')].find((b) => b.getAttribute('wire:click').includes('${key.slice(14)}'))?.click()`); await sleep(120); await tab.quiet(); }
            if (key === 'toggleEdit + openPicker') { await tab.run(`document.querySelector('[wire\\\\:click="openPicker"]')?.click()`); await sleep(120); await tab.quiet(); await tab.run(`((i) => { if (i) { i.value = 'تجريبية'; i.dispatchEvent(new Event('input', { bubbles: true })); } })(document.querySelector('.hc-picker input'))`); await sleep(600); await tab.quiet(); }
            await sleep(80);
            const dialog = await tab.run(`window.__audit({ dialogOnly: true }).dialog`).catch(() => null);
            pressed.push({ page, role, lang, key, there, dialog, left: (await tab.run('location.href')).split('?')[0] !== before.split('?')[0] });
            if (there && !pressed.at(-1).left) await measure(tab, at, { dialogOnly: dialog !== null });
            errors(tab, { ...where, opened: key });
        }
    }
}

// ---------------------------------------------------------------- the run

async function inParallel(jobs, count, work) {
    let next = 0;
    await Promise.all(Array.from({ length: Math.min(count, jobs.length) }, async (_, i) => { while (next < jobs.length) await work(jobs[next++], i); }));
}

/** One line for each different problem of a page, with the sizes, themes, languages and roles it was seen in. */
function grouped() {
    const out = new Map();
    for (const p of problems) {
        const key = [p.kind, p.page, p.opened ?? '', p.where].join('|');
        const g = out.get(key) ?? out.set(key, { kind: p.kind, page: p.page, opened: p.opened ?? null, where: p.where, detail: p.detail, text: p.text, at: p.at, widths: new Set(), themes: new Set(), langs: new Set(), roles: new Set() }).get(key);
        p.width && g.widths.add(p.width);
        p.theme && g.themes.add(p.theme);
        g.langs.add(p.lang);
        g.roles.add(p.role);
    }
    return [...out.values()].map((g) => ({ ...g, widths: [...g.widths].sort((a, b) => a - b), themes: [...g.themes], langs: [...g.langs], roles: [...g.roles] }));
}

const KINDS = { overflow: 'Page wider than the screen', dialog: 'Dialog that cannot be used', clipped: 'Text cut off', touch: 'Touch target under 44px', contrast: 'Weak contrast of text', border: 'Weak edge of a field or button', script: 'JavaScript or server error' };

function report(seconds) {
    const all = grouped();
    const lines = ['# Screen check', '', `${visited.length} page visits (${new Set(visited.map((v) => v.page)).size} pages), ${pressed.filter((p) => p.there).length} dialogs, menus and forms opened, ${SIZES.length} sizes, ${THEMES.join(' and ')}, ${LANGS.join(' and ')}; ${seconds} seconds.`, '',
        '| Problem | Different ones | Pages |', '|---|---|---|', ...Object.entries(KINDS).map(([k, title]) => { const of = all.filter((g) => g.kind === k); return `| ${title} | ${new Set(of.map((g) => g.where)).size} | ${new Set(of.map((g) => g.page)).size} |`; })];
    for (const [kind, title] of Object.entries(KINDS)) {
        const byPlace = Map.groupBy(all.filter((g) => g.kind === kind), (g) => g.where);
        if (byPlace.size === 0) continue;
        lines.push('', `## ${title}`, '', '| Element | Example | Sizes | Themes | Languages | Pages |', '|---|---|---|---|---|---|');
        const join1 = (gs, key) => [...new Set(gs.flatMap((g) => g[key]))].sort((a, b) => a - b).join(', ');
        for (const [place, gs] of [...byPlace].sort((a, b) => b[1].length - a[1].length)) {
            const on = [...new Set(gs.map((g) => g.page + (g.opened ? ` (after ${g.opened.split(' .')[0]})` : '')))];
            lines.push(`| \`${place.replaceAll('|', '\\|')}\` | ${gs[0].detail} | ${join1(gs, 'widths')} | ${[...new Set(gs.flatMap((g) => g.themes))].join(', ')} | ${[...new Set(gs.flatMap((g) => g.langs))].join(', ')} | ${on.slice(0, 5).join('; ').replaceAll('|', '\\|')}${on.length > 5 ? ` and ${on.length - 5} more` : ''} |`);
        }
    }
    lines.push('', '## Pages by role', '', 'The answer of each page: 200 opens, 403 is refused, → is sent elsewhere.', '');
    const roles = [...new Set(visited.map((v) => v.role))];
    lines.push(`| Page | ${roles.join(' | ')} |`, `|---|${roles.map(() => '---|').join('')}`);
    for (const page of new Set(visited.map((v) => v.page))) lines.push(`| ${page} | ${roles.map((r) => { const v = visited.find((x) => x.page === page && x.role === r); return v ? (v.moved ? '→' : v.status) : ''; }).join(' | ')} |`);
    const never = pressed.filter((p) => !p.there || p.left);
    if (never.length) lines.push('', `Pressed but not measured (gone after the reload, or it opened another page): ${[...new Set(never.map((p) => `${p.page} ${p.key}`))].join('; ')}.`);
    mkdirSync(OUT, { recursive: true });
    writeFileSync(join(OUT, 'report.md'), lines.join('\n') + '\n');
    writeFileSync(join(OUT, 'report.json'), JSON.stringify({ visited, pressed, problems: all }, null, 1));
    return all;
}

async function selfTest() {
    const browser = await Browser.open();
    try {
        const tab = await browser.tab();
        const address = pathToFileURL(join(HERE, 'fixture.html')).href;
        await visit(tab, '', { role: 'self-test', lang: 'en', page: 'fixture', path: address });
        // A file has no status of its own to refuse with.
        const all = grouped();
        const has = (kind, where, test = () => true) => all.some((g) => g.kind === kind && g.where.includes(where) && test(g));
        const checks = {
            'overflow on phones only': has('overflow', 'p.wide', (g) => g.widths.includes(320) && !g.widths.includes(768)),
            'text cut off': has('clipped', 'p.cut'),
            'side menu that slides sideways': has('clipped', 'aside.side'),
            'small touch target': has('touch', 'button.small', (g) => !g.widths.includes(1280)),
            'weak contrast': has('contrast', 'p.weak'),
            'weak contrast in dark only': has('contrast', 'p.night', (g) => g.themes.join() === 'dark'),
            'weak edge of a field': has('border', 'input.edge'),
            'dialog that nobody sees': has('dialog', '#bad'),
            'a good dialog is not reported': !has('dialog', '#good') && pressed.some((p) => p.dialog?.includes('#good')),
            'script error after a press': has('script', 'missingFunction'),
            'a box that scrolls is not reported': !all.some((g) => g.kind !== 'contrast' && g.where.includes('div.fine')),
        };
        for (const [name, ok] of Object.entries(checks)) console.log(ok ? 'ok    ' : 'FAILED', name);
        process.exitCode = Object.values(checks).every(Boolean) ? 0 : 1;
    } finally { await browser.close(); }
}

async function main() {
    const php = (...a) => execFileSync('php', a, { cwd: ROOT, encoding: 'utf8', maxBuffer: 1e8 });
    const ready = JSON.parse(php('tools/screens/prepare.php', 'prepare', `http://127.0.0.1:${PORT}`).trim().split('\n').at(-1));
    const all = pages(ready.samples);
    const guest = (lang) => GUEST(ready.passwordLink[lang]);
    const known = new Set([...Object.keys(all), ...Object.keys(guest('ar')), ...Object.keys(PAPER(ready.samples)), ...Object.keys(SKIP)].map((n) => n.split('#')[0]));
    const missing = JSON.parse(php('artisan', 'route:list', '--json')).filter((r) => r.name && r.method.includes('GET') && !/^(livewire|storage)\./.test(r.name) && !known.has(r.name)).map((r) => r.name);
    if (missing.length) throw new Error(`These pages are not in check.mjs (add each to pages() or SKIP): ${missing.join(', ')}`);

    const wanted = (name) => !args.pages || listOf('pages').some((p) => name.includes(p));
    const jobs = [];
    for (const lang of LANGS) {
        for (const role of listOf('roles', [...Object.keys(ready.sessions), 'guest'])) {
            const of = role === 'guest' ? guest(lang) : all;
            for (const [page, path] of Object.entries(of)) wanted(page) && jobs.push({ role, lang, page, path });
            if (role === 'administrator') for (const [page, path] of Object.entries(PAPER(ready.samples))) wanted(page) && jobs.push({ role, lang, page, path, paper: true });
        }
    }
    // The long ones first, so no worker is left alone with them at the end.
    jobs.sort((a, b) => (b.role === 'administrator') - (a.role === 'administrator'));

    const started = Date.now();
    const servers = [];
    let browser;
    try {
        for (let i = 0; i < Math.min(WORKERS, jobs.length); i++) servers.push(spawn('php', ['-S', `127.0.0.1:${PORT + i}`, join(ROOT, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], { cwd: join(ROOT, 'public'), stdio: 'ignore' }));
        browser = await Browser.open();
        const tabs = await Promise.all(servers.map(() => browser.tab()));
        await sleep(800);
        let count = 0;
        await inParallel(jobs, servers.length, async (job, i) => {
            const base = `http://127.0.0.1:${job.page === 'password.edit' ? PORT : PORT + i}`;
            await tabs[i].send('Network.clearBrowserCookies');
            if (job.role !== 'guest') await tabs[i].send('Network.setCookie', { name: ready.cookie, value: encodeURIComponent(ready.sessions[job.role]), domain: '127.0.0.1', path: '/', httpOnly: true });
            try { await visit(tabs[i], base, job); } catch (e) {
                problems.push({ role: job.role, lang: job.lang, page: job.page, width: 0, theme: '', kind: 'script', where: 'the check itself stopped: ' + e.message.split('\n')[0], detail: '', count: 1, text: '' });
            }
            if (++count % 25 === 0) console.log(`${count} of ${jobs.length} pages, ${Math.round((Date.now() - started) / 1000)}s`);
        });
    } finally {
        await browser?.close();
        servers.forEach((s) => s.kill());
        php('tools/screens/prepare.php', 'clean');
    }
    const found = report(Math.round((Date.now() - started) / 1000));
    for (const [kind, title] of Object.entries(KINDS)) console.log(`${title}: ${new Set(found.filter((g) => g.kind === kind).map((g) => g.where)).size}`);
    console.log(`Report: ${join(OUT, 'report.md')}`);
    process.exitCode = found.length ? 1 : 0;
}

await (args['self-test'] ? selfTest() : main());
