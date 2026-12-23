import { render } from 'preact'; import { useState, useEffect, useRef } from 'preact/hooks';
import ICONS from './icons.js'; import { S, user, users, furl, useStore, emit, setToast, cap } from './core.js'; import { on } from './themes.js';
export const I = ({ n, s = 22 }) => <svg class="ic" width={s} height={s} viewBox="0 0 24 24" aria-hidden="true" dangerouslySetInnerHTML={{ __html: ICONS[n] || '' }} />;
export const go = h => { const x = '#/' + h; if (location.hash !== x) location.hash = x; };
export const Btn = ({ i, children, k = '', ...p }) => <button type="button" class={'btn ' + k} {...p}>{i && <I n={i} s={20} />}{children && <span>{children}</span>}</button>;
export const IBtn = ({ i, t, k = '', s, ...p }) => <button type="button" class={'ib ' + k} aria-label={t} title={t} {...p}><I n={i} s={s} /></button>;
export function Av({ u, s = 40 }) { const x = typeof u === 'string' ? user(u) : u, d = x.d; return <span class="av" title={d.name} style={{ width: s + 'px', height: s + 'px', background: d.color, color: on(d.color || '#888888'), fontSize: s * (d.emoji ? .54 : .42) + 'px' }}>{d.avatar ? <img src={furl(d.avatar, 't')} alt="" /> : d.emoji || (d.name || '?')[0].toUpperCase()}</span>; }
export const Avs = ({ l, s = 24 }) => <span class="avs">{l.slice(0, 5).map(u => <Av u={u} s={s} key={u} />)}</span>;
export const Sw = ({ v, set, children, sub }) => <label class="row sw"><span class="grow"><b>{children}</b>{sub && <small>{sub}</small>}</span><input type="checkbox" role="switch" checked={!!v} onChange={e => set(e.target.checked ? 1 : 0)} /></label>;
export const Seg = ({ v, set, o, label }) => <div class="seg" role="radiogroup" aria-label={label}>{Object.entries(o).map(([k, t]) => <button type="button" role="radio" aria-checked={String(v) === k} class={String(v) === k ? 'on' : ''} onClick={() => set(k)}>{t}</button>)}</div>;
export const F = ({ l, h, children }) => <label class="f"><span>{l}</span>{children}{h && <small>{h}</small>}</label>;
export const In = ({ v, set, ...p }) => p.rows ? <textarea value={v || ''} onInput={e => set(e.target.value)} {...p} /> : <input value={v ?? ''} onInput={e => set(e.target.value)} {...p} />;
export const Sel = ({ v, set, o, ...p }) => <select value={v ?? ''} onChange={e => set(e.target.value)} {...p}>{Object.entries(o).map(([k, t]) => <option value={k}>{t}</option>)}</select>;
export const Who = ({ v = [], set, one, allText }) => <div class="who">{allText && <button type="button" class={'chip ' + (!v.length ? 'on' : '')} aria-pressed={!v.length} onClick={() => set([])}>{allText}</button>}{users().map(u => { const y = v.includes(u.id); return <button type="button" class={'chip ' + (y ? 'on' : '')} aria-pressed={y} onClick={() => set(one ? [u.id] : y ? v.filter(x => x !== u.id) : [...v, u.id])}><Av u={u} s={24} />{u.d.name}</button>; })}</div>;
export const Empty = ({ i, t, children }) => <div class="empty"><I n={i} s={34} /><h3>{t}</h3><p>{children}</p></div>;
export const Emo = ({ v, set, l }) => <div class="emo">{l.map(e => <button type="button" class={v === e ? 'on' : ''} aria-pressed={v === e} onClick={() => set(v === e ? '' : e)}>{e}</button>)}</div>;
export const Bar = ({ p }) => <span class="bar"><i style={{ width: Math.round(p * 100) + '%' }} /></span>;
export function Head({ t, sub, back, children }) { return <header class="top">{back !== undefined && <IBtn i="arrow-left" t="Tillbaka" onClick={() => typeof back === 'function' ? back() : go(back)} />}<div class="grow"><h1>{t}</h1>{sub && <p>{sub}</p>}</div>{children}</header>; }
export const link = s => { const o = []; let l = 0; (s || '').replace(/https?:\/\/[^\s<>"]+[^\s<>".,!?)]/g, (m, i) => { o.push(s.slice(l, i), <a href={m} target="_blank" rel="noopener noreferrer">{m}</a>); l = i + m.length; }); o.push((s || '').slice(l)); return o; };
// ---------- rutor som glider upp ----------
let sheets = [], n = 0; const upd = () => emit();
export function sheet(title, body, opt = {}) { const s = { n: ++n, title, body, opt }; sheets = [...sheets, s]; upd(); return () => close(s); }
export function close(s = sheets[sheets.length - 1]) { if (!s || !sheets.includes(s)) return false; sheets = sheets.filter(x => x !== s); s.opt.onclose?.(); upd(); return true; }
export const closeAll = () => { if (sheets.length) { sheets.forEach(s => s.opt.onclose?.()); sheets = []; upd(); } };
export const hasSheet = () => sheets.length;
function SheetBox({ s }) { const r = useRef(), prev = useRef(document.activeElement); useEffect(() => { const e = r.current; (e.querySelector('[autofocus]') || e).focus({ preventScroll: true }); return () => prev.current?.focus?.({ preventScroll: true }); }, []);
  const key = e => { if (e.key === 'Escape') { e.stopPropagation(); close(s); } if (e.key === 'Tab') { const f = [...r.current.querySelectorAll('button,input,select,textarea,a[href]')].filter(x => !x.disabled && x.offsetParent); if (!f.length) return; const a = document.activeElement; if (e.shiftKey && (a === f[0] || a === r.current)) { e.preventDefault(); f[f.length - 1].focus(); } else if (!e.shiftKey && a === f[f.length - 1]) { e.preventDefault(); f[0].focus(); } } };
  const B = s.body; if (s.opt.raw) return <div class="full" ref={r} tabIndex={-1} role="dialog" aria-modal="true" aria-label={s.title} onKeyDown={key}><B close={() => close(s)} /></div>;
  return <div class="veil" onMouseDown={e => e.target === e.currentTarget && !s.opt.hold && close(s)}><div class={'sheet ' + (s.opt.wide ? 'wide' : '')} ref={r} tabIndex={-1} role="dialog" aria-modal="true" aria-label={s.title} onKeyDown={key}><div class="shead"><h2>{s.title}</h2><IBtn i="x" t="Stäng" onClick={() => close(s)} /></div><div class="sbody"><B close={() => close(s)} /></div></div></div>; }
export const Sheets = () => { useStore(); return sheets.map(s => <SheetBox s={s} key={s.n} />); };
export const ask = (t, txt, yes = 'Ta bort', k = 'bad') => new Promise(r => { let v = false; sheet(t, ({ close }) => <><p>{txt}</p><div class="acts"><Btn onClick={close}>Avbryt</Btn><Btn k={k} onClick={() => { v = true; close(); }}>{yes}</Btn></div></>, { onclose: () => r(v) }); });
export const menu = (t, l) => sheet(t, ({ close }) => <div class="menu">{l.filter(Boolean).map(([i, n, f, k]) => <button type="button" class={k || ''} onClick={() => { close(); f(); }}><I n={i} />{n}</button>)}</div>);
let toasts = []; export function toast(t, k = '', f) { const x = { t, k, f, n: ++n }; toasts = [...toasts.slice(-2), x]; upd(); setTimeout(() => { toasts = toasts.filter(y => y !== x); upd(); }, k === 'fel' ? 6000 : 4000); } setToast(toast);
export const Toasts = () => { useStore(); return <div class="toasts" role="status" aria-live="polite">{toasts.map(x => <button type="button" key={x.n} class={'toast ' + x.k} onClick={() => { toasts = toasts.filter(y => y !== x); upd(); x.f?.(); }}>{x.t}</button>)}</div>; };
export const Ups = () => { useStore(); return S.uploads.length ? <div class="ups"><b>{S.uploads.length === 1 ? 'Laddar upp ' + S.uploads[0].name : `Laddar upp ${S.uploads.length} filer`}</b><Bar p={S.uploads.reduce((s, u) => s + u.p, 0) / S.uploads.length} /></div> : null; };
export function useForm(init) { const [d, set] = useState(init); return [d, (k, f) => v => set(o => ({ ...o, [k]: f ? f(v) : v })), set]; }
export function viewer(list, start, extra) { // bildvisare med svep
  sheet('Bild', ({ close }) => { useStore(); const [n, setN] = useState(start), r = useRef(); const x = list[n] || list[0];
    useEffect(() => { r.current.scrollLeft = start * r.current.clientWidth; const k = e => { const d = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0; if (d) r.current.scrollBy({ left: d * r.current.clientWidth, behavior: 'smooth' }); }; addEventListener('keydown', k); return () => removeEventListener('keydown', k); }, []);
    return <><div class="vtop"><IBtn i="x" t="Stäng" onClick={close} /><span class="grow">{x.sub}</span><a class="ib" aria-label="Ladda ner" title="Ladda ner" href={furl(x.f, '', 1)} download={x.name || ''}><I n="download" /></a></div>
      <div class="vrow" ref={r} onScroll={e => { const i = Math.round(e.target.scrollLeft / e.target.clientWidth); if (i !== n) setN(i); }}>{list.map((y, i) => <div class="vimg" key={y.f}>{Math.abs(i - n) < 2 && (y.video ? (i === n ? <video src={furl(y.f)} controls playsinline autoplay /> : <img src={furl(y.f, 't')} alt="" />) : <img src={furl(y.f, 'm')} alt={y.cap || ''} />)}</div>)}</div>
      {extra && <div class="vbot">{extra(x, close)}</div>}</>; }, { raw: 1 });
}
