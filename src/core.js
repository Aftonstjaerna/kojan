import { useState, useEffect } from 'preact/hooks';
export const V = __V__;
export const S = { me: null, state: null, seq: 0, e: -1, online: true, typing: {}, ready: false, uploads: [] };
export const App = window.KojanApp || null;       // Androidskalet
export const Desk = window.KojanDesk || null;     // Datorprogrammet
const base = new Map(), view = new Map(); let ops = [], kinds = {}, subs = new Set(), raf = 0;
export const id = p => (p || '') + Array.from(crypto.getRandomValues(new Uint8Array(14)), b => 'abcdefghijkmnpqrstuvwxyz23456789'[b & 31]).join('');

export function emit() { if (!raf) raf = setTimeout(() => { raf = 0; subs.forEach(f => f()); }, 0); }
export function useStore() { const [, s] = useState(0); useEffect(() => { const f = () => s(x => x + 1); subs.add(f); return () => subs.delete(f); }, []); }
export const get = i => view.get(i);
export function all(kind) {
  if (!kinds[kind]) kinds[kind] = [...view.values()].filter(x => x.k === kind).sort((a, b) => a.c - b.c || (a.id < b.id ? -1 : 1));
  return kinds[kind];
}
export const users = () => all('user').filter(u => u.d.active);
export const user = i => get(i) || { id: i, d: { name: 'Någon', color: '#888' } };
export const me = () => user(S.me.id);
export const isAdult = () => S.me.role !== 'child';
export const isAdmin = () => S.me.role === 'admin';
export const fam = () => get('family')?.d || {};
export const can = k => isAdult() || !!fam().perm?.[k];
export const pref = () => get('pref-' + S.me.id)?.d || {};
export const setPref = d => put('pref', 'pref-' + S.me.id, d);

// ---------- lokal lagring (snabb start och offline) ----------
let idb; const mem = {};
const open = () => idb ||= new Promise(r => { try { const q = indexedDB.open('kojan', 1); q.onupgradeneeded = () => { q.result.createObjectStore('items', { keyPath: 'id' }); q.result.createObjectStore('kv'); }; q.onsuccess = () => r(q.result); q.onerror = () => r(null); } catch { r(null); } });
async function tr(st, mode, f) { const d = await open(); if (!d) return; return new Promise(r => { const t = d.transaction(st, mode), q = f(t.objectStore(st)); t.oncomplete = () => r(q?.result); t.onerror = t.onabort = () => r(); }); }
export const kv = { get: k => tr('kv', 'readonly', s => s.get(k)), set: (k, v) => tr('kv', 'readwrite', s => { s.put(v, k); }) };
export async function wipe() { await tr('items', 'readwrite', s => { s.clear(); }); await tr('kv', 'readwrite', s => { s.clear(); }); try { delete localStorage.kojanUtkast; } catch {} try { for (const k of await caches.keys()) if (k.startsWith('bilder')) await caches.delete(k); } catch {} }

// ---------- server ----------
export async function api(a, body, params = {}, opt = {}) {
  const u = 'api.php?' + new URLSearchParams({ a, ...params });
  let r; try { r = await fetch(u, body !== undefined ? { method: 'POST', headers: { 'X-Kojan': '1' }, body: body instanceof Blob ? body : JSON.stringify(body), ...opt } : { headers: { 'X-Kojan': '1' }, ...opt }); } catch (e) { if (e.name === 'AbortError') throw e; const x = new Error('Ingen kontakt med servern.'); x.net = true; throw x; }
  let j; try { j = await r.json(); } catch { const x = new Error('Servern svarade konstigt (' + r.status + ').'); x.net = r.status >= 500 || r.ok; throw x; }
  if (!r.ok) { const x = new Error(j.error || 'Något gick fel.'); x.status = r.status; x.net = r.status >= 500; if (r.status === 401 && S.ready && a !== 'login') loggedOut(); throw x; }
  return j;
}
let onOut = () => {}; export const setOnOut = f => onOut = f;
export async function loggedOut() { stop(); S.ready = false; base.clear(); view.clear(); kinds = {}; ops = []; S.seq = 0; S.e = -1; S.me = null; App?.logout?.(); await wipe(); onOut(); }

// ---------- ändringar: syns direkt, skickas i bakgrunden ----------
const apply = (d, p) => { d = { ...d }; for (const [k, v] of Object.entries(p)) { const m = k.match(/^([rvl])\.(.+)$/); if (m) { d[m[1]] = { ...d[m[1]] }; if (v) d[m[1]][m[2]] = v; else delete d[m[1]][m[2]]; } else if (v === null) delete d[k]; else d[k] = v; } return d; };
function compute(i) {
  let v = base.get(i); const old = view.get(i);
  for (const o of ops) if (o.id === i) { if (o.del) v = null; else v = { ...(v || { id: i, k: o.k, o: S.me.id, c: o.t, u: o.t, d: {} }), d: apply(v?.d || {}, o.d), pend: o.new ? 1 : 0 }; }
  if (v) view.set(i, v); else view.delete(i);
  for (const x of [v, old]) if (x) delete kinds[x.k];
}
export function put(k, i, d, fresh) { const o = { id: i, k, d, t: Date.now(), n: id() }; if (fresh) o.new = 1; ops.push(o); compute(i); emit(); flush(); return i; }
export const add = (k, d, i) => put(k, i || id(k[0]), d, true);
export function del(i) { ops.push({ id: i, del: 1, n: id() }); compute(i); emit(); flush(); }
let busy = false, timer; export let toast = () => {}; export const setToast = f => toast = f;
async function flush() {
  kv.set('ops', ops); if (busy || !ops.length) return; busy = true; const batch = ops.slice(0, 100);
  try {
    const r = await api('ops', { ops: batch }); const done = new Set(batch.map(o => o.n)); ops = ops.filter(o => !done.has(o.n)); const save = [];
    r.res.forEach((x, n) => { const i = batch[n].id; if (x.error) { toast(x.error, 'fel'); if (x.item) { base.set(i, x.item); save.push(x.item); } } else if (x.item) { const c = base.get(i); if (!c || c.s <= x.item.s) { base.set(i, x.item); save.push(x.item); } } else if (batch[n].del) { base.delete(i); save.push({ id: i, del: 1 }); } });
    batch.forEach(o => compute(o.id)); persist(save); S.online = true; busy = false; emit(); kv.set('ops', ops); if (ops.length) flush();
  } catch (e) { busy = false; if (e.net) { S.online = false; emit(); clearTimeout(timer); timer = setTimeout(flush, 3000); } else if (S.me) { toast(e.message, 'fel'); const b = new Set(batch.map(o => o.n)); ops = ops.filter(o => !b.has(o.n)); batch.forEach(o => compute(o.id)); emit(); } }
}
export const pending = () => ops.length;
const persist = l => l.length && tr('items', 'readwrite', s => { for (const x of l) x.del ? s.delete(x.id) : s.put(x); });
export function merge(items, full) {
  if (full) { const keep = new Set(items.map(x => x.id)); const gone = [...base.keys()].filter(i => !keep.has(i)); gone.forEach(i => { base.delete(i); compute(i); }); persist(gone.map(i => ({ id: i, del: 1 }))); }
  for (const x of items) {
    if (x.del) { const b = base.get(x.id); base.delete(x.id); if (b?.k === 'chat') for (const m of all('msg')) if (m.d.chat === x.id) { base.delete(m.id); compute(m.id); } }
    else { const isNew = x.k === 'chat' && S.ready && !full && !base.has(x.id); base.set(x.id, x); if (isNew) history(x.id); }
    compute(x.id);
  }
  persist(items); if (items.some(x => x.k === 'user' && x.id === S.me?.id && x.d.role)) S.me.role = me().d.role;
}
const ended = {}; export const isEnd = c => ended[c];
export async function history(c, before) { const r = await api('history', undefined, { c, ...(before ? { before } : {}) }); if (r.items.length < 60) ended[c] = true; merge(r.items); emit(); return r.items.length; }

// ---------- direktsynk ----------
let run = 0, ctl, onNotif = () => {}, onRem = () => {}, first = true; export const setNotif = (f, g) => { onNotif = f; onRem = g; };
const inst = id().slice(0, 10);
export function stop() { run++; ctl?.abort(); }
export async function sync() {
  const my = ++run; ctl?.abort(); let wait = 1000, quick = 0;
  while (my === run) {
    ctl = new AbortController(); const t0 = Date.now(), hold = S.ready && !first ? (fam().hold ?? 25) : 0;
    const guard = setTimeout(() => ctl.abort(), (hold + 20) * 1000);
    try {
      const r = await api('poll', undefined, { since: S.seq, e: S.e, hold, nf: 2, i: inst }, { signal: ctl.signal }); if (my !== run) return;
      const was = S.ready; first = false; wait = 1000; S.online = true; merge(r.items, r.full); S.seq = r.seq; S.e = r.e; S.ready = true; App?.seq?.(r.seq);
      for (const e of r.ev || []) if (e.t === 'typing') { (S.typing[e.c] ||= {})[e.u] = Date.now(); setTimeout(emit, 4200); }
      emit(); kv.set('seq', r.seq); if (r.n?.length && was) onNotif(r.n); onRem(r.rem || []); S.newver = r.v && r.v !== __V__ ? r.v : null;
      if (!hold || Date.now() - t0 < 400) { if (++quick > 4 || !(fam().hold ?? 25)) await new Promise(f => setTimeout(f, 3000)); } else quick = 0;
    } catch (e) { clearTimeout(guard); if (my !== run) return; if (e.status === 401) return; if (e.name !== 'AbortError') { S.online = false; emit(); await new Promise(f => setTimeout(f, wait)); wait = Math.min(wait * 1.7, 15000); } }
    clearTimeout(guard);
  }
}
export async function boot() {
  const c = await kv.get('me'); if (c) { S.me = c; const l = await tr('items', 'readonly', s => s.getAll()) || []; l.forEach(x => base.set(x.id, x)); ops = await kv.get('ops') || []; S.seq = await kv.get('seq') || 0; base.forEach((_, i) => compute(i)); ops.forEach(o => compute(o.id)); if (l.length && S.seq) S.ready = true; else S.seq = 0; }
  try { const s = await api('state'); S.state = s; if (s.me) { if (S.me && S.me.id !== s.me.id) { await wipe(); base.clear(); view.clear(); kinds = {}; ops = []; S.seq = 0; S.ready = false; } S.me = s.me; kv.set('me', s.me); App?.login?.(); } else if (S.me) await loggedOut(); } catch (e) { S.online = false; if (!S.me) throw e; }
  if (S.me) { sync(); flush(); }
}
addEventListener('visibilitychange', () => { if (!S.me) return; if (document.hidden) { if (App) stop(); } else { S.e = -1; sync(); flush(); } });
addEventListener('online', () => { if (S.me && !document.hidden) { sync(); flush(); } });

// ---------- filer ----------
export const furl = (i, s, dl) => `file.php?id=${i}${s ? '&s=' + s : ''}${dl ? '&dl=1' : ''}`;
const toBlob = (c, q) => new Promise(r => c.toBlob(r, 'image/jpeg', q));
function scale(src, w, h, max) { const f = Math.min(1, max / Math.max(w, h)), c = document.createElement('canvas'); c.width = Math.max(1, w * f | 0); c.height = Math.max(1, h * f | 0); const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(src, 0, 0, c.width, c.height); return c; }
async function exif(f) { // datumet då bilden togs
  try { const b = new DataView(await f.slice(0, 131072).arrayBuffer()); if (b.getUint16(0) !== 0xFFD8) return; let o = 2;
    while (o < b.byteLength - 10) { const m = b.getUint16(o), l = b.getUint16(o + 2); if (m === 0xFFE1 && b.getUint32(o + 4) === 0x45786966) { const t = o + 10, le = b.getUint16(t) === 0x4949, g16 = p => b.getUint16(t + p, le), g32 = p => b.getUint32(t + p, le); const find = (d, tag) => { for (let i = 0, n = g16(d); i < n; i++) if (g16(d + 2 + i * 12) === tag) return g32(d + 10 + i * 12); }; const e = find(g32(4), 0x8769), p = e && find(e, 0x9003); if (!p) return; let s = ''; for (let i = 0; i < 19; i++) s += String.fromCharCode(b.getUint8(t + p + i)); const x = +new Date(s.replace(/^(\d+):(\d+):(\d+) /, '$1-$2-$3T')); return x > 0 ? x : undefined; } o += 2 + l; } } catch {}
}
export async function preview(f) {
  try {
    if (f.type.startsWith('image/') && f.type !== 'image/svg+xml') { const b = await createImageBitmap(f, { imageOrientation: 'from-image' }); return { w: b.width, h: b.height, t: await toBlob(scale(b, b.width, b.height, 480), .78), m: b.width > 1800 || b.height > 1800 || f.size > 900000 ? await toBlob(scale(b, b.width, b.height, 1800), .85) : null, taken: await exif(f) }; }
    if (f.type.startsWith('video/')) return await new Promise(r => { const v = document.createElement('video'), u = URL.createObjectURL(f), end = x => { clearTimeout(k); URL.revokeObjectURL(u); r(x); }, k = setTimeout(() => end({}), 8000); v.muted = v.playsInline = true; v.preload = 'auto'; v.onerror = () => end({}); v.onloadeddata = () => { v.currentTime = Math.min(.5, v.duration / 2 || 0); }; v.onseeked = async () => { try { end({ w: v.videoWidth, h: v.videoHeight, video: 1, t: await toBlob(scale(v, v.videoWidth, v.videoHeight, 480), .78) }); } catch { end({}); } }; v.src = u; });
  } catch {} return {};
}
export async function upload(f, name) {
  const u = { name: name || f.name || 'fil', p: 0, n: id() }; S.uploads = [...S.uploads, u]; emit();
  try {
    if (!f.size) throw new Error('Filen är tom.');
    const pv = await preview(f), size = S.state?.chunk || 1048576; const { id: i } = await api('upload', { name: u.name, mime: f.type, size: f.size });
    if (pv.t) await api('chunk', pv.t, { id: i, s: 't' }); if (pv.m) await api('chunk', pv.m, { id: i, s: 'm' });
    for (let o = 0; o < f.size; o += size) { for (let n = 0; ; n++) try { await api('chunk', f.slice(o, o + size), { id: i, off: o }); break; } catch (e) { if (!e.net || n > 5) throw e; await new Promise(r => setTimeout(r, 1500 * (n + 1))); } u.p = Math.min(1, (o + size) / f.size); emit(); }
    return { id: i, name: u.name, size: f.size, mime: f.type || 'application/octet-stream', w: pv.w, h: pv.h, video: pv.video, taken: pv.taken || f.lastModified || Date.now() };
  } catch (e) { toast(`${u.name}: ${e.message}`, 'fel'); return null; } finally { S.uploads = S.uploads.filter(x => x !== u); emit(); }
}
export function pick(accept, multi = true) { return new Promise(r => { const i = document.createElement('input'); i.type = 'file'; i.accept = accept || ''; i.multiple = multi; i.style.display = 'none'; i.onchange = () => { r([...i.files]); i.remove(); }; i.oncancel = () => { r([]); i.remove(); }; document.body.append(i); i.click(); }); }

// ---------- datum ----------
const z = n => String(n).padStart(2, '0');
export const ymd = (d = new Date()) => `${d.getFullYear()}-${z(d.getMonth() + 1)}-${z(d.getDate())}`;
export const D = s => new Date(s.length > 10 ? s : s + 'T12:00');
export const plus = (s, n) => { const d = D(s.slice(0, 10)); d.setDate(d.getDate() + n); return ymd(d); };
export const DAYS = ['måndag', 'tisdag', 'onsdag', 'torsdag', 'fredag', 'lördag', 'söndag'], MON = ['januari', 'februari', 'mars', 'april', 'maj', 'juni', 'juli', 'augusti', 'september', 'oktober', 'november', 'december'];
export const dow = s => (D(s).getDay() + 6) % 7;
export const monday = s => plus(s, -dow(s));
export const week = s => { const d = D(plus(monday(s), 3)), j = new Date(d.getFullYear(), 0, 4, 12), m = D(monday(ymd(j))); return 1 + Math.round((D(monday(s)) - m) / 6048e5); };
export const diff = (a, b) => Math.round((D(b.slice(0, 10)) - D(a.slice(0, 10))) / 864e5);
export const cap = s => s ? s[0].toUpperCase() + s.slice(1) : s;
export function nice(s, long) { const n = diff(ymd(), s); if (n === 0) return 'Idag'; if (n === 1) return 'Imorgon'; if (n === -1) return 'Igår'; const d = D(s), y = d.getFullYear() !== new Date().getFullYear() ? ' ' + d.getFullYear() : ''; return cap(long ? `${DAYS[dow(s)]} ${d.getDate()} ${MON[d.getMonth()]}${y}` : `${DAYS[dow(s)].slice(0, 3)} ${d.getDate()} ${MON[d.getMonth()].slice(0, 3)}${y}`); }
export const hm = t => { const d = new Date(t); return z(d.getHours()) + ':' + z(d.getMinutes()); };
export function ago(t) { const m = Math.round((Date.now() - t) / 6e4); if (m < 1) return 'nyss'; if (m < 60) return m + ' min sedan'; const y = ymd(new Date(t)); return y === ymd() ? 'kl. ' + hm(t) : nice(y); }
export const bytes = n => n > 1e9 ? (n / 1e9).toFixed(1).replace('.', ',') + ' GB' : n > 1e6 ? (n / 1e6).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(n / 1e3)) + ' kB';
export function holidays(y) {
  const a = y % 19, b = y / 100 | 0, c = y % 100, d = b / 4 | 0, e = b % 4, f = (b + 8) / 25 | 0, g = (b - f + 1) / 3 | 0, h = (19 * a + b - d - g + 15) % 30, i = c / 4 | 0, k = c % 4, l = (32 + 2 * e + 2 * i - h - k) % 7, m = (a + 11 * h + 22 * l) / 451 | 0, n = h + l - 7 * m + 114, ea = `${y}-${z(n / 31 | 0)}-${z(n % 31 + 1)}`;
  const from = (s, w) => { while (dow(s) !== w) s = plus(s, 1); return s; }, mid = from(`${y}-06-20`, 5);
  return { [`${y}-01-01`]: ['Nyårsdagen', 1], [`${y}-01-06`]: ['Trettondedag jul', 1], [plus(ea, -2)]: ['Långfredagen', 1], [plus(ea, -1)]: ['Påskafton'], [ea]: ['Påskdagen', 1], [plus(ea, 1)]: ['Annandag påsk', 1], [`${y}-04-30`]: ['Valborg'], [`${y}-05-01`]: ['Första maj', 1], [plus(ea, 39)]: ['Kristi himmelsfärd', 1], [plus(ea, 49)]: ['Pingstdagen', 1], [`${y}-06-06`]: ['Nationaldagen', 1], [plus(mid, -1)]: ['Midsommarafton', 1], [mid]: ['Midsommardagen', 1], [from(`${y}-10-31`, 5)]: ['Alla helgons dag', 1], [`${y}-12-13`]: ['Lucia'], [`${y}-12-24`]: ['Julafton', 1], [`${y}-12-25`]: ['Juldagen', 1], [`${y}-12-26`]: ['Annandag jul', 1], [`${y}-12-31`]: ['Nyårsafton', 1] };
}
const hc = {}; export const holiday = s => (hc[s.slice(0, 4)] ||= holidays(+s.slice(0, 4)))[s];
/** Startdatum för alla förekomster av en händelse som börjar mellan from och to. */
export function occurs(e, from, to) {
  const s = (e.start || '').slice(0, 10), rep = e.repeat; if (!s) return []; if (!rep) return s >= from && s <= to ? [s] : [];
  const end = e.until && e.until < to ? e.until : to, ex = e.ex || [], r = [], step = { day: 1, week: 7, '2week': 14, weekday: 1 }[rep]; let i = step && from > s ? Math.max(0, Math.floor(diff(s, from) / step) - 1) : 0;
  const b = D(s);
  for (let n = 0; n < 1500; n++, i++) { let k; if (step) k = plus(s, i * step); else { const d = new Date(b.getFullYear() + (rep === 'year' ? i : 0), b.getMonth() + (rep === 'month' ? i : 0), b.getDate(), 12); if (d.getDate() !== b.getDate()) continue; k = ymd(d); } if (k > end) break; if (k < from || ex.includes(k) || (rep === 'weekday' && dow(k) > 4)) continue; r.push(k); }
  return r;
}
/** Allt som händer dag för dag: händelser, födelsedagar och skolsaker. */
export function agenda(from, to, who) {
  const m = {}, put = (day, x) => { if (day >= from && day <= to) (m[day] ||= []).push(x); }; const mine = w => !who || !w?.length || w.includes(who);
  for (const e of all('event')) { if (!mine(e.d.who)) continue; const len = e.d.end ? Math.max(0, diff(e.d.start, e.d.end)) : 0; for (const o of occurs(e.d, plus(from, -len), to)) for (let i = 0; i <= Math.min(len, 60); i++) put(plus(o, i), { t: 'event', id: e.id, e, occ: o, part: i, len, title: e.d.title, time: e.d.allday || i ? '' : e.d.start.slice(11, 16), who: e.d.who || [], cat: e.d.cat }); }
  if (fam().bday !== 0) for (const u of users()) if (u.d.bday && mine([u.id])) for (const o of occurs({ start: u.d.bday, repeat: 'year' }, from, to)) put(o, { t: 'bday', id: 'b' + u.id, title: `${u.d.name} fyller ${+o.slice(0, 4) - +u.d.bday.slice(0, 4)}`, time: '', who: [u.id], cat: '🎂' });
  if (modOn('skola')) for (const h of all('hw')) if (h.d.due && mine([h.d.uid])) put(h.d.due, { t: 'hw', id: h.id, title: `${h.d.type === 'prov' ? 'Prov' : 'Läxa'}: ${h.d.subject || h.d.title}`, time: '', who: [h.d.uid], cat: h.d.type === 'prov' ? '📝' : '📚', done: h.d.done });
  for (const k in m) m[k].sort((a, b) => (a.time || '') < (b.time || '') ? -1 : 1); return m;
}
export const modOn = m => m === 'hem' || fam().modules?.[m] !== 0;
export const chats = () => all('chat').map(c => { const l = all('msg').filter(m => m.d.chat === c.id), last = l[l.length - 1], rd = get(`read-${c.id}-${S.me.id}`)?.d.ts || (c.d.all ? me().c || 0 : 0); return { ...c, last, unread: l.filter(m => m.o !== S.me.id && m.c > rd).length, t: last?.c || c.c }; }).sort((a, b) => b.t - a.t);
export const chatName = c => c.d.dm ? user(c.d.members.find(x => x !== S.me.id)).d.name : c.d.name;
export const dm = u => { const m = [S.me.id, u].sort(), i = `dm-${m[0]}-${m[1]}`; if (!get(i)) add('chat', { dm: 1, members: m }, i); return i; };
export const msgText = m => m.d.text || (m.d.poll ? '📊 ' + m.d.poll.q : m.d.loc ? '📍 Plats' : m.d.file ? /^image/.test(m.d.file.mime) ? '📷 Bild' : /^audio/.test(m.d.file.mime) ? '🎤 Röstmeddelande' : /^video/.test(m.d.file.mime) ? '🎬 Film' : '📎 ' + m.d.file.name : '');
export const points = u => all('cdone').reduce((s, x) => s + (x.d.uid === u && x.d.ok ? x.d.points || 0 : 0), 0) - all('pay').reduce((s, x) => s + (x.d.uid === u ? x.d.points || 0 : 0), 0);
export function chores(day) { // vem ska göra vad en viss dag
  const r = []; for (const c of all('chore')) { const d = c.d, w = (d.who || []).filter(u => user(u).d.active); if (d.once ? d.once !== day && !(d.once < day && day === ymd() && !all('cdone').some(x => x.d.chore === c.id)) : !(d.days || []).includes(dow(day))) continue; if (!d.once && ymd(new Date(c.c)) > day) continue; const date = d.once || day; for (const u of d.rot && w.length ? [w[Math.floor(diff('2024-01-01', day) / 7) % w.length]] : w) r.push({ c, u, date, done: get(`cd-${c.id}-${date}-${u}`) }); } return r;
}
