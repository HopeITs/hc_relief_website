/*
 * Offline trial (O01 of docs/planning/redesign-2026-12/plan.md): proves on a real device that the page opens, the list is read, a card
 * is scanned, a signature is taken and nothing is lost with no internet. Made-up families only; nothing is ever sent to the server.
 * The list and every hand-out are encrypted (AES-GCM) with a key made from the tester's code; the code itself is not kept.
 */
const TEXT = {
    ar: {
        title: 'تجربة العمل بدون إنترنت', fake: 'هذه صفحة تجربة بأسماء وهمية. لا تكتب فيها أي اسم أو رقم حقيقي. لا يُرسل منها شيء إلى الموقع.',
        online: 'الإنترنت: متصل', offline: 'الإنترنت: مقطوع. الصفحة تعمل من الجهاز.', steps: 'خطوات التجربة', done: 'تم', wait: 'لم يتم',
        c_saved: 'افتح الصفحة مع إنترنت وانتظر حتى تُحفظ على الجهاز. ثبّتها على الشاشة الرئيسية إن أمكن.', c_opened: 'اقطع الإنترنت، أغلق الصفحة، ثم افتحها من جديد.',
        c_signed: 'سلّم لعائلة مع توقيع، والإنترنت مقطوع.', c_scanned: 'امسح أحد الكروت التجريبية بالكاميرا، والإنترنت مقطوع.',
        c_kept: 'أعد تشغيل الجهاز وافتح الصفحة بلا إنترنت: كل التسليمات موجودة.', c_filled: 'اضغط «أضف 500 تسليم» لفحص المساحة والسرعة.', c_day: 'افتحها في اليوم التالي: التسليمات ما زالت موجودة.',
        share: 'شارك النتيجة', copied: 'نُسخت النتيجة. ألصقها في رسالة.', copyBelow: 'انسخ النتيجة من المربع.',
        code: 'الرمز (6 محارف على الأقل)', newTitle: 'اختر رمزاً لهذا الجهاز', newHelp: 'الرمز يقفل البيانات على الجهاز. إن نُسي فلا يمكن فتحها. لا تستعمل كلمة مرور حقيقية.', newGo: 'ابدأ التجربة',
        openTitle: 'أدخل رمز الجهاز', openHelp: 'البيانات مقفلة على هذا الجهاز.', openGo: 'افتح', wrong: 'الرمز غير صحيح.', short: 'الرمز 6 محارف على الأقل.', failed: 'لم ينجح: ',
        list: 'قائمة التسليم', count: (n) => `تسليمات محفوظة على الجهاز: ${n}`, lost: (a, b) => `انتبه: كان على الجهاز ${b} تسليم، والموجود الآن ${a}.`, find: 'ابحث بالاسم أو الرمز', scan: 'مسح كرت', stop: 'إيقاف الكاميرا',
        family: (n) => `عائلة تجريبية ${n}`, hand: 'تسليم', received: 'استلمت', more: (n) => `و${n} عائلة أخرى. استعمل البحث.`, none: 'لا نتائج.',
        already: (c) => `${c}: استلمت من قبل.`, foreign: 'الكاميرا قرأت الكرت، لكنه ليس من كروت التجربة.', noCamera: 'لم تعمل الكاميرا: ', stored: (c) => `${c}: حُفظ التسليم على الجهاز.`,
        fill: 'أضف 500 تسليم', filling: 'يحفظ…', filled: (s) => `حُفظ 500 تسليم وقُرئت كلها خلال ${s} ثانية.`, wipe: 'امسح كل شيء', sure: 'مسح كل بيانات التجربة عن هذا الجهاز؟ لا يمكن التراجع.',
        cards: 'كروت تجريبية', cardsHelp: 'اعرضها على جهاز آخر أو اطبعها، ثم امسحها بالكاميرا.', handTitle: (c) => `تسليم إلى ${c}`, sign: 'توقيع المستلم', save: 'احفظ التسليم', clear: 'امسح التوقيع', cancel: 'إلغاء', empty: 'التوقيع فارغ.',
    },
    en: {
        title: 'Offline work trial', fake: 'This is a trial page with made-up names. Do not type a real name or number. Nothing here is sent to the site.',
        online: 'Internet: connected', offline: 'Internet: off. The page is running from the device.', steps: 'Trial steps', done: 'Done', wait: 'Not yet',
        c_saved: 'Open the page with internet and wait until it is saved on the device. Add it to the home screen if you can.', c_opened: 'Turn the internet off, close the page, then open it again.',
        c_signed: 'Hand out to a family with a signature, with the internet off.', c_scanned: 'Scan one of the trial cards with the camera, with the internet off.',
        c_kept: 'Restart the device and open the page with no internet: every hand-out is there.', c_filled: 'Press “Add 500 hand-outs” to check space and speed.', c_day: 'Open it the next day: the hand-outs are still there.',
        share: 'Share the result', copied: 'The result is copied. Paste it in a message.', copyBelow: 'Copy the result from the box.',
        code: 'Code (6 characters or more)', newTitle: 'Choose a code for this device', newHelp: 'The code locks the data on the device. If it is forgotten the data cannot be opened. Do not use a real password.', newGo: 'Start the trial',
        openTitle: 'Enter the device code', openHelp: 'The data is locked on this device.', openGo: 'Open', wrong: 'The code is not right.', short: 'The code needs 6 characters or more.', failed: 'It did not work: ',
        list: 'Hand-out list', count: (n) => `Hand-outs saved on the device: ${n}`, lost: (a, b) => `Attention: the device had ${b} hand-outs and now has ${a}.`, find: 'Search by name or code', scan: 'Scan a card', stop: 'Stop the camera',
        family: (n) => `Trial family ${n}`, hand: 'Hand out', received: 'Received', more: (n) => `And ${n} more families. Use the search.`, none: 'No results.',
        already: (c) => `${c}: already received.`, foreign: 'The camera read the card, but it is not a trial card.', noCamera: 'The camera did not work: ', stored: (c) => `${c}: the hand-out is saved on the device.`,
        fill: 'Add 500 hand-outs', filling: 'Saving…', filled: (s) => `500 hand-outs saved and all read back in ${s} seconds.`, wipe: 'Erase everything', sure: 'Erase all trial data from this device? This cannot be undone.',
        cards: 'Trial cards', cardsHelp: 'Show them on another device or print them, then scan them with the camera.', handTitle: (c) => `Hand out to ${c}`, sign: 'Signature of the receiver', save: 'Save the hand-out', clear: 'Clear the signature', cancel: 'Cancel', empty: 'The signature is empty.',
    },
};
const CHECKS = ['saved', 'opened', 'signed', 'scanned', 'kept', 'filled', 'day'];
const $ = (id) => document.getElementById(id);
// Ticks and counts live beside the hand-outs, not in localStorage: a browser that is killed loses what it wrote there last.
let facts = {};
const get = (k, otherwise = null) => facts[k] ?? otherwise;
const put = (k, v) => { facts[k] = v; return write(['meta'], (tx) => tx.objectStore('meta').put(facts, 'facts')); };
const savedLang = () => { try { return localStorage.getItem('hr-trial.lang') === 'en' ? 'en' : 'ar'; } catch { return 'ar'; } };

let lang = savedLang(), connected = null, db = null, key = null, families = [], ops = [], stream = null, timer = null, current = null, info = {};
const t = (k, ...a) => { const v = TEXT[lang][k]; return typeof v === 'function' ? v(...a) : v; };

// ---------- the device's store

const request = (r) => new Promise((ok, no) => { r.onsuccess = () => ok(r.result); r.onerror = () => no(r.error); });
function openStore() {
    const r = indexedDB.open('hr-offline-trial', 1);
    r.onupgradeneeded = () => { r.result.createObjectStore('meta'); r.result.createObjectStore('ops', { keyPath: 'id' }); };
    return request(r);
}
/** Resolves only when the device says the write is on the disk, not when it was asked for. */
function write(stores, work) {
    return new Promise((ok, no) => {
        const tx = db.transaction(stores, 'readwrite', { durability: 'strict' });
        tx.oncomplete = () => ok(); tx.onerror = tx.onabort = () => no(tx.error);
        work(tx);
    });
}
const read = (store, method, ...a) => request(db.transaction(store).objectStore(store)[method](...a));

const bytes = (n) => crypto.getRandomValues(new Uint8Array(n));
async function keyFrom(code, salt) {
    const raw = await crypto.subtle.importKey('raw', new TextEncoder().encode(code), 'PBKDF2', false, ['deriveKey']);
    return crypto.subtle.deriveKey({ name: 'PBKDF2', hash: 'SHA-256', salt, iterations: 600000 }, raw, { name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']);
}
async function lock(value) { const iv = bytes(12); return { iv, data: await crypto.subtle.encrypt({ name: 'AES-GCM', iv }, key, new TextEncoder().encode(JSON.stringify(value))) }; }
async function unlock(box) { return JSON.parse(new TextDecoder().decode(await crypto.subtle.decrypt({ name: 'AES-GCM', iv: box.iv }, key, box.data))); }

async function begin(code) {
    const salt = bytes(16);
    key = await keyFrom(code, salt);
    families = Array.from({ length: 300 }, (_, i) => 'T' + String(i + 1).padStart(3, '0'));
    const list = await lock(families);
    await write(['meta'], (tx) => { tx.objectStore('meta').put(salt, 'salt'); tx.objectStore('meta').put(list, 'list'); });
    ops = [];
    await put('count', 0);
    navigator.storage?.persist?.().catch(() => false);
}
async function reopen(code) {
    key = await keyFrom(code, await read('meta', 'get', 'salt'));
    families = await unlock(await read('meta', 'get', 'list')); // a wrong code fails here
    ops = await Promise.all((await read('ops', 'getAll')).map(unlock));
    const expected = get('count', 0);
    if (ops.length < expected) { say('message', t('lost', ops.length, expected)); return; }
    if (ops.length === 0) return;
    // `visit` lives as long as the page is open, so a hand-out from another visit was read back after a real close.
    if (connected === false && ops.some((o) => o.visit !== visit)) tick('kept');
    if (ops.some((o) => Date.now() - o.at > 20 * 3600e3)) tick('day');
}
const visit = crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random();
async function store(list) {
    const boxes = await Promise.all(list.map(async (o) => ({ id: o.id, ...await lock(o) })));
    const after = { ...facts, count: ops.length + list.length };
    await write(['ops', 'meta'], (tx) => { boxes.forEach((b) => tx.objectStore('ops').put(b)); tx.objectStore('meta').put(after, 'facts'); });
    facts.count = after.count;
    ops.push(...list);
}
const operation = (family, signature) => ({ id: visit + ':' + Date.now() + ':' + Math.random().toString(36).slice(2), family, signature, at: Date.now(), visit });

// ---------- the screen

const say = (id, text) => { $(id).textContent = text; };
function tick(name) { const c = get('checks', {}); if (!c[name]) { c[name] = new Date().toISOString(); put('checks', c).catch(() => {}); } drawChecks(); }
function drawChecks() {
    const c = get('checks', {});
    $('checks').replaceChildren(...CHECKS.map((name) => {
        const li = document.createElement('li'), b = document.createElement('b'), s = document.createElement('span');
        li.className = c[name] ? 'done' : ''; b.textContent = t(c[name] ? 'done' : 'wait'); s.textContent = t('c_' + name);
        li.append(b, s);
        return li;
    }));
}
function draw() {
    document.documentElement.lang = lang; document.documentElement.dir = lang === 'ar' ? 'rtl' : 'ltr'; document.title = t('title');
    document.querySelectorAll('[data-t]').forEach((e) => { e.textContent = t(e.dataset.t); });
    document.querySelectorAll('[data-placeholder]').forEach((e) => { e.placeholder = t(e.dataset.placeholder); });
    document.querySelectorAll('[data-label]').forEach((e) => { e.setAttribute('aria-label', t(e.dataset.label)); });
    $('lang').textContent = lang === 'ar' ? 'English' : 'العربية'; $('lang').lang = lang === 'ar' ? 'en' : 'ar';
    const kind = info.exists ? 'open' : 'new';
    say('gate-title', t(kind + 'Title')); say('gate-help', t(kind + 'Help')); say('gate-go', t(kind + 'Go'));
    $('gate').hidden = key !== null; $('work').hidden = key === null;
    if (connected !== null) say('net', t(connected ? 'online' : 'offline'));
    drawChecks();
    if (key) drawList();
}
function drawList() {
    say('count', t('count', ops.length));
    const q = $('find').value.trim().toLowerCase(), got = new Set(ops.map((o) => o.family));
    const found = families.filter((c) => !q || c.toLowerCase().includes(q) || t('family', c.slice(1)).toLowerCase().includes(q));
    const rows = found.slice(0, 20).map((c) => {
        const li = document.createElement('li'), name = document.createElement('span'), end = document.createElement(got.has(c) ? 'span' : 'button');
        name.textContent = `${t('family', c.slice(1))} (${c})`;
        end.textContent = t(got.has(c) ? 'received' : 'hand');
        if (got.has(c)) end.className = 'done'; else { end.type = 'button'; end.setAttribute('aria-label', t('handTitle', c)); end.onclick = () => hand(c); }
        li.append(name, end);
        return li;
    });
    if (found.length > 20 || !found.length) { const li = document.createElement('li'); li.textContent = found.length ? t('more', found.length - 20) : t('none'); rows.push(li); }
    $('families').replaceChildren(...rows);
}
/** navigator.onLine says "connected" on a Wi-Fi without internet, so the site itself is asked. */
async function look() {
    const stop = new AbortController(), late = setTimeout(() => stop.abort(), 5000);
    try { connected = (await fetch('ping.txt?' + Date.now(), { cache: 'no-store', signal: stop.signal })).ok; } catch { connected = false; } finally { clearTimeout(late); }
    say('net', t(connected ? 'online' : 'offline'));
    return connected;
}

// ---------- hand-out, signature, camera

const pad = $('pad'), pen = pad.getContext('2d');
let drawing = false, signed = false;
function clean() {
    const ratio = Math.min(devicePixelRatio || 1, 2), box = pad.getBoundingClientRect();
    pad.width = Math.round(box.width * ratio); pad.height = Math.round(box.height * ratio);
    pen.scale(ratio, ratio); pen.lineWidth = 2.5; pen.lineCap = pen.lineJoin = 'round'; pen.strokeStyle = '#111';
    signed = false;
}
const spot = (e) => { const r = pad.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; };
pad.onpointerdown = (e) => { drawing = true; try { pad.setPointerCapture(e.pointerId); } catch { /* the pointer is gone */ } pen.beginPath(); pen.moveTo(...spot(e)); };
pad.onpointermove = (e) => { if (!drawing) return; pen.lineTo(...spot(e)); pen.stroke(); signed = true; };
pad.onpointerup = pad.onpointercancel = () => { drawing = false; };

function hand(family) { current = family; say('hand-title', t('handTitle', family)); say('hand-error', ''); $('hand').showModal(); clean(); }
$('clear').onclick = clean;
$('cancel').onclick = () => $('hand').close();
$('hand').addEventListener('close', () => { current = null; });
$('save').onclick = async () => {
    if (!signed) return say('hand-error', t('empty'));
    const family = current;
    $('save').disabled = true;
    try {
        await store([operation(family, pad.toDataURL('image/png'))]);
        if (!await look()) tick('signed');
        $('hand').close();
        say('message', t('stored', family));
        drawList();
    } catch (e) { say('hand-error', t('failed') + e.name); } finally { $('save').disabled = false; }
};

async function startCamera() {
    say('message', '');
    try {
        const wish = { facingMode: { ideal: 'environment' } };
        stream = await navigator.mediaDevices.getUserMedia({ video: wish }).catch(() => navigator.mediaDevices.getUserMedia({ video: true }));
        const video = $('video');
        $('camera').hidden = false; $('scan').disabled = true;
        video.srcObject = stream;
        await video.play();
        // Always the library on the device: the browser's own reader may need to be downloaded first on some Android phones.
        const canvas = document.createElement('canvas'), ctx = canvas.getContext('2d', { willReadFrequently: true });
        timer = setInterval(() => {
            if (!video.videoWidth) return;
            const scale = Math.min(1, 800 / Math.max(video.videoWidth, video.videoHeight));
            canvas.width = video.videoWidth * scale; canvas.height = video.videoHeight * scale;
            ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
            const text = jsQR(ctx.getImageData(0, 0, canvas.width, canvas.height).data, canvas.width, canvas.height)?.data;
            if (text) scanned(text);
        }, 300);
    } catch (e) { stopCamera(); say('message', t('noCamera') + (e?.name || '')); info.camera = e?.name || 'error'; }
}
function stopCamera() { clearInterval(timer); stream?.getTracks().forEach((x) => x.stop()); stream = null; $('camera').hidden = true; $('scan').disabled = false; }
async function scanned(text) {
    stopCamera();
    info.camera = 'ok';
    if (!await look()) tick('scanned');
    const family = /^HR-TRIAL:(T\d{3})$/.exec(text)?.[1];
    if (!family) return say('message', t('foreign')); // what a real card says is neither shown nor kept
    if (ops.some((o) => o.family === family)) return say('message', t('already', family));
    hand(family);
}
$('scan').onclick = startCamera;
$('stop').onclick = stopCamera;
document.addEventListener('visibilitychange', () => { if (document.hidden && stream) stopCamera(); else if (!document.hidden) look(); });

// ---------- the rest

$('fill').onclick = async () => {
    $('fill').disabled = true; say('message', t('filling'));
    const from = performance.now();
    try {
        // As heavy as a real signature, and different each time.
        const noise = () => 'data:image/png;base64,' + btoa(String.fromCharCode(...bytes(9000)));
        await store(Array.from({ length: 500 }, () => operation('X', noise())));
        const back = await Promise.all((await read('ops', 'getAll')).map(unlock));
        if (back.length !== ops.length) throw new Error('count');
        info.seconds = ((performance.now() - from) / 1000).toFixed(1);
        await put('seconds', info.seconds);
        tick('filled');
        say('message', t('filled', info.seconds));
    } catch (e) { say('message', t('failed') + e.name); }
    $('fill').disabled = false; drawList();
};
$('wipe').onclick = async () => {
    if (!confirm(t('sure'))) return;
    await write(['meta', 'ops'], (tx) => { tx.objectStore('meta').clear(); tx.objectStore('ops').clear(); });
    location.reload();
};
$('find').oninput = drawList;
$('lang').onclick = () => { lang = lang === 'ar' ? 'en' : 'ar'; try { localStorage.setItem('hr-trial.lang', lang); } catch { /* storage is off */ } draw(); };
$('gate').onsubmit = async (e) => {
    e.preventDefault();
    const code = $('code').value;
    if (code.length < 6) return say('gate-error', t('short'));
    $('gate-go').disabled = true; say('gate-error', '');
    try {
        await (info.exists ? reopen(code) : begin(code));
        info.exists = true; $('code').value = '';
        draw();
    } catch (x) { key = null; say('gate-error', x.name === 'OperationError' ? t('wrong') : t('failed') + x.name); }
    $('gate-go').disabled = false;
};
$('share').onclick = async () => {
    const c = get('checks', {}), room = await navigator.storage?.estimate?.().catch(() => null), mb = (n) => (n / 1048576).toFixed(1) + ' MB';
    const text = ['Hope Relief offline trial', ...CHECKS.map((n) => `${c[n] ? 'OK' : '--'} ${n}${c[n] ? ' ' + c[n].slice(0, 16) : ''}`), `hand-outs: ${key ? ops.length : 'locked'} / expected ${get('count', 0)}`, `500 saved in: ${get('seconds', '-')} s`,
        `camera: ${info.camera || '-'}`, `installed: ${matchMedia('(display-mode: standalone)').matches || navigator.standalone === true}`, `kept by the browser: ${await navigator.storage?.persisted?.().catch(() => '-') ?? '-'}`,
        `space: ${room ? mb(room.usage) + ' of ' + mb(room.quota) : '-'}`, navigator.userAgent].join('\n');
    if (navigator.share) { try { await navigator.share({ text }); return; } catch (e) { if (e.name === 'AbortError') return; } }
    try { await navigator.clipboard.writeText(text); say('shared', t('copied')); } catch { $('report').hidden = false; $('report').value = text; $('report').select(); say('shared', t('copyBelow')); }
};

(async () => {
    draw();
    const online = await look();
    try {
        db = await openStore();
        facts = await read('meta', 'get', 'facts') ?? {};
        if (!online) tick('opened');
        info.exists = (await read('meta', 'getKey', 'salt')) !== undefined;
    } catch (e) { say('gate-error', t('failed') + e.name); $('gate-go').disabled = true; }
    draw();
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('sw.js').catch(() => {});
        navigator.serviceWorker.ready.then(() => db && tick('saved'));
    }
})();
