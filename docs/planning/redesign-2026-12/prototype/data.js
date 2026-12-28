/* Made-up data for the prototype. No real family, name or number. Same seed every time, so testers see the same numbers. */
const EN = {
  'أرمن كاثوليك':'Armenian Catholic','أرمن أرثوذكس':'Armenian Orthodox','روم كاثوليك':'Greek Catholic','روم أرثوذكس':'Greek Orthodox','سريان كاثوليك':'Syriac Catholic','سريان أرثوذكس':'Syriac Orthodox','موارنة':'Maronite','لاتين':'Latin','كلدان':'Chaldean',
  'السليمانية':'Sulaymaniyah','العزيزية':'Aziziyah','الميدان':'Midan','الجميلية':'Jamiliyah','السريان':'Syriac quarter','الجابرية':'Jabiriyah',
  'نعم':'Yes','لا':'No','فعّالة':'Active','غير فعّالة':'Inactive','بلا شريك':'No partner','غير معروف':'Unknown',
  'آجار':'Rented','ملك':'Owned','ورثة':'Inherited','وقف كنسي':'Church property','استضافة':'Hosted',
  'ذكر':'Male','أنثى':'Female','رب الأسرة':'Head','زوجة':'Wife','ابن/ابنة':'Child','جد/جدة':'Grandparent',
  'مقيم':'Resident','مسافر':'Abroad','يعمل':'Works','لا يعمل':'Not working','طالب':'Student','متقاعد':'Retired',
  'لا يوجد':'None','ضغط':'Blood pressure','سكري':'Diabetes','قلب':'Heart','ربو':'Asthma','فصال':'Osteoarthritis',
  'زيارة متابعة':'Follow-up visit','زيارة متبرع':'Donor visit','زيارة فريق':'Team visit','تمت':'Done','مجدولة':'Scheduled','ملغاة':'Cancelled',
  'استلم':'Received','لم يستلم':'Not received','جديدة':'New','خرجت':'Left','زيارة M&E':'M&E visit','لم يُسأل':'Not asked','رُفع التمويل':'Funding stopped','سافرت العائلة':'Family travelled','مستمرة':'Continuing','خارج القائمة':'Not on a list',
  'كنيسة ١':'Church 1'
};
const DB = (() => {
  let s = 20261223; const r = () => (s = (s * 1103515245 + 12345) % 2147483648) / 2147483648;
  const n = (a, b) => a + Math.floor(r() * (b - a + 1)), p = a => a[Math.floor(r() * a.length)], w = (x, a, b) => r() < x ? a : b;
  const men = ['جورج','الياس','سامر','حنا','بشار','ميشيل','طوني','رامي','نبيل','فادي','عيسى','كريم','جان','وليد','أنطون'], women = ['ماري','ريتا','هدى','سعاد','نجوى','كارلا','منى','ليلى','جورجيت','رنا','سلوى','تيريز'], last = ['الخوري','حداد','صباغ','نجار','قسيس','شماس','بيطار','خياط','معلوف','عطار','صائغ','دباغ','حلاق','فرح','سمعان'];
  const den = ['أرمن كاثوليك','أرمن أرثوذكس','روم كاثوليك','روم أرثوذكس','سريان كاثوليك','سريان أرثوذكس','موارنة','لاتين','كلدان'], areas = ['السليمانية','العزيزية','الميدان','الجميلية','السريان','الجابرية'];
  const partners = den.map((d, i) => ({ id: i, name: 'شريك ' + d, den: d, funder: i % 4 === 3 ? 'MCC' : 'CP' })); den.forEach((d, i) => EN['شريك ' + d] = EN[d] + ' partner');
  const months = []; for (let y = 2025; y <= 2026; y++) for (let m = 1; m <= 12; m++) months.push(y + '-' + String(m).padStart(2, '0'));
  const scale = m => m <= 1 ? 250000 : m <= 3 ? 400000 : m <= 5 ? 550000 : 700000;
  const fam = [], ppl = [], vis = [], rec = [];
  for (let i = 1; i <= 240; i++) {
    const ln = p(last), hm = p(men), d = p(den), pt = partners[den.indexOf(d)], active = r() < .72, code = 'A' + 'ABCD'[i % 4] + String(i).padStart(4, '0');
    const home = p(['آجار','آجار','آجار','ملك','ملك','ورثة','وقف كنسي','استضافة']);
    const f = { id: i, code, name: hm + ' ' + p(men) + ' ' + ln, phone: '09' + n(30, 99) + ' 555 ' + String(n(0, 999)).padStart(3, '0'), area: p(areas), den: d, active: active ? 'فعّالة' : 'غير فعّالة', partner: active ? pt.name : 'بلا شريك', funder: active ? pt.funder : '—', home, rent: home === 'آجار' ? n(6, 40) * 50000 : null, rentAid: home === 'آجار' ? w(.35, 'نعم', 'لا') : 'لا', rooms: n(1, 4), income: w(.45, 'نعم', 'لا'), car: w(.12, 'نعم', 'لا'), solar: w(.2, 'نعم', 'لا') };
    const add = (rel, sex, age, first) => ppl.push({ id: ppl.length + 1, fid: i, code, name: first + ' ' + ln, rel, sex, age, den: d, area: f.area, active: f.active, status: rel === 'ابن/ابنة' && age > 20 ? w(.3, 'مسافر', 'مقيم') : 'مقيم', work: age < 6 ? '—' : age < 18 ? 'طالب' : age > 64 ? 'متقاعد' : w(.55, 'يعمل', 'لا يعمل'), disease: r() < (age > 60 ? .6 : .1) ? p(['ضغط','سكري','قلب','ربو','فصال']) : 'لا يوجد' });
    const ha = n(28, 78); add('رب الأسرة', 'ذكر', ha, hm); if (r() < .8) add('زوجة', 'أنثى', Math.max(22, ha - n(0, 9)), p(women));
    for (let k = n(0, 5); k > 0; k--) { const g = r() < .5; add('ابن/ابنة', g ? 'أنثى' : 'ذكر', Math.max(1, ha - n(22, 40)), p(g ? women : men)); }
    if (r() < .15) add('جد/جدة', 'أنثى', n(68, 88), p(women));
    const mine = ppl.filter(x => x.fid === i), here = mine.filter(x => x.status === 'مقيم');
    f.members = here.length; f.kids = here.filter(x => x.age < 18).length; f.elders = here.filter(x => x.age >= 65).length; f.chronic = here.filter(x => x.disease !== 'لا يوجد').length; f.elderSick = here.some(x => x.age >= 65 && x.disease !== 'لا يوجد') ? 'نعم' : 'لا';
    const vc = n(0, 3); f.visitMonths = null; if (!vc) Object.assign(f, { home: 'غير معروف', rent: null, rentAid: 'غير معروف', rooms: null, income: 'غير معروف', car: 'غير معروف', solar: 'غير معروف' });
    for (let k = 0; k < vc; k++) { const mi = n(3, 23); vis.push({ id: vis.length + 1, fid: i, code, name: f.name, area: f.area, type: p(['زيارة متابعة','زيارة متابعة','زيارة فريق','زيارة متبرع']), state: 'تمت', date: months[mi] + '-' + String(n(1, 22)).padStart(2, '0'), team: p(['فريق أ','فريق ب','فريق ج']) }); f.visitMonths = Math.min(f.visitMonths ?? 99, 23 - mi); }
    if (r() < .12) vis.push({ id: vis.length + 1, fid: i, code, name: f.name, area: f.area, type: 'زيارة متابعة', state: 'مجدولة', date: '2026-12-' + n(18, 31), team: p(['فريق أ','فريق ب','فريق ج']) });
    f.lastVisit = vis.filter(v => v.fid === i && v.state === 'تمت').map(v => v.date).sort().pop() || null;
    const from = active ? n(0, 22) : n(0, 10), to = active || r() < .12 ? 22 : n(from, 21), amt = scale(f.members);
    for (let m = from; m <= to; m++) if (r() < .93) rec.push({ id: rec.length + 1, fid: i, code, name: f.name, area: f.area, den: d, partner: pt.name, funder: pt.funder, month: months[m], year: months[m].slice(0, 4), amount: amt, state: 'استلم' });
    const nov = rec.some(x => x.fid === i && x.month === '2026-11'); f.change = active && f.members ? (nov ? 'مستمرة' : 'جديدة') : (nov ? 'خرجت' : 'خارج القائمة'); f.why = f.change === 'خرجت' ? p(['رُفع التمويل', 'سافرت العائلة']) : ''; f.lastRec = rec.filter(x => x.fid === i).map(x => x.month).sort().pop() || null; f.amount = amt; f.pid = pt.id;
    f.notes = ''; fam.push(f);
  }
  return { fam, ppl, vis, rec, partners, months, den, areas, scale };
})();
EN['فريق أ'] = 'Team A'; EN['فريق ب'] = 'Team B'; EN['فريق ج'] = 'Team C';
/* some families had one member more or fewer last month, so their amount changed */
DB.fam.forEach(f => { if (f.change !== 'مستمرة') return; const n = f.members + (f.id % 3 ? -1 : 1), r = DB.rec.find(x => x.fid === f.id && x.month === '2026-11'); if (n > 0 && f.id % 5 === 0 && DB.scale(n) !== r.amount) { f.prevN = n; r.amount = DB.scale(n); } });

/* Governorates, M&E answers per visit, and what an account is allowed to see (its scope). */
const CITY = { 'حلب': ['السليمانية', 'العزيزية', 'الميدان', 'الجميلية', 'السريان', 'الجابرية'], 'حماة': ['وسط حماة', 'محردة'], 'دمشق': ['باب توما', 'القصاع'] }, cityOf = a => Object.keys(CITY).find(c => CITY[c].includes(a)) || 'حلب';
Object.assign(EN, { 'حلب': 'Aleppo', 'حماة': 'Hama', 'دمشق': 'Damascus', 'وسط حماة': 'Central Hama', 'محردة': 'Mhardeh', 'باب توما': 'Bab Touma', 'القصاع': 'Qassaa', 'قصة': 'Story', 'فيديو': 'Video' });
DB.areas.push(...CITY['حماة'], ...CITY['دمشق']);
DB.fam.forEach(f => { const c = f.id % 8 === 3 ? 'حماة' : f.id % 8 === 6 ? 'دمشق' : 'حلب'; if (c !== 'حلب') f.area = CITY[c][f.id % 3 ? 0 : 1]; f.city = c; });
[DB.ppl, DB.vis, DB.rec].forEach(a => a.forEach(x => { const f = DB.fam[x.fid - 1]; x.area = f.area; x.city = f.city; }));
/* every M&E visit keeps its own answers; the family shows the latest ones. Older visits differ a little, as in real life. */
DB.fam.forEach(f => { const a = DB.vis.filter(x => x.fid === f.id && x.state === 'تمت').sort((x, y) => x.date < y.date ? -1 : 1); a.forEach((x, i) => { x.type = i < a.length - 1 && (x.id * 7) % 9 === 0 ? 'قصة' : 'زيارة M&E'; });
  const me = a.filter(x => x.type === 'زيارة M&E'), mem = DB.ppl.filter(p => p.fid === f.id);
  me.forEach((x, i) => { const back = me.length - 1 - i, k = (f.id * 3 + back * 5) % 7; x.rd = i + 1;
    x.s = { h: { home: f.home, rent: f.rent && Math.max(200000, f.rent - back * 150000), rentAid: f.rentAid, rooms: back && k === 1 ? Math.max(1, f.rooms - 1) : f.rooms, income: back && k === 2 ? (f.income === 'نعم' ? 'لا' : 'نعم') : f.income, car: f.car, solar: back && k < 4 ? 'لا' : f.solar }, p: Object.fromEntries(mem.map(p => [p.id, { work: back && k === 3 && p.work === 'يعمل' ? 'لا يعمل' : p.work, disease: back && k > 3 ? 'لا يوجد' : p.disease }])) }; }); });
DB.vis.forEach(x => { if (x.state === 'مجدولة') x.type = 'زيارة M&E'; });
/* An account sees all the data, or only some governorates, or only some donors. Adding and looking up by id still use the full list. */
let SCP = { city: [], fund: [] }; /* read from storage only after every file has loaded, so the made-up data is always built in full */
const inC = c => !SCP.city.length || SCP.city.includes(c), inF = f => !SCP.fund.length || SCP.fund.includes(f), scOn = () => SCP.city.length + SCP.fund.length > 0;
const EACH = ['filter', 'map', 'forEach', 'some', 'every', 'reduce', 'flatMap', 'slice', Symbol.iterator];
const scoped = (a, keep) => new Proxy(a, { get: (o, k) => { if (!scOn() || !EACH.includes(k)) return o[k]; const x = o.filter(keep); return x[k].bind(x); } });
const RAWF = DB.fam, inS = id => { const f = RAWF[id - 1]; return !!f && inC(f.city) && inF(f.funder); };
DB.fam = scoped(DB.fam, f => inS(f.id)); ['ppl', 'vis'].forEach(k => DB[k] = scoped(DB[k], x => inS(x.fid)));
DB.rec = scoped(DB.rec, r => inC(RAWF[r.fid - 1]?.city) && inF(r.funder)); DB.partners = scoped(DB.partners, p => inF(p.funder));
const areasIn = () => DB.areas.filter(a => inC(cityOf(a)));
