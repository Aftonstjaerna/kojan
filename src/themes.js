import { pref } from './core.js';
// namn, mörkt?, bakgrund, kort, text, accent, extrafärg
export const THEMES = {
  kojan: ['Kojan', 0, '#EAF1ED', '#FFFFFF', '#14302A', '#1B7A5B', '#FFC043'], hav: ['Hav', 0, '#E8F1F8', '#FFFFFF', '#12293D', '#1668B8', '#FF8A5B'], himmel: ['Himmel', 0, '#EEF1FB', '#FFFFFF', '#1D2345', '#4C5FD7', '#FFB84D'],
  lavendel: ['Lavendel', 0, '#F1EDF9', '#FFFFFF', '#2B2145', '#7A4FC9', '#F2A6C8'], korsbar: ['Körsbär', 0, '#FBECEF', '#FFFFFF', '#3D1420', '#C22B52', '#7FBF9A'], solros: ['Solros', 0, '#FFF6D9', '#FFFFFF', '#36290A', '#9A6700', '#E4572E'],
  mint: ['Mint', 0, '#E2F6F0', '#FFFFFF', '#0E3330', '#0B7F78', '#FF9F80'], hallon: ['Tuggummi', 0, '#FFE9F5', '#FFFFFF', '#401032', '#CF1F8A', '#3FC1C9'], papper: ['Papper', 0, '#F2F2F0', '#FFFFFF', '#1B1B1B', '#1B1B1B', '#D7263D'], retro: ['Retro 95', 0, '#5C9EA0', '#D9D9D9', '#111111', '#10107E', '#C9A400'], ljuskon: ['Hög kontrast ljus', 0, '#FFFFFF', '#FFFFFF', '#000000', '#0033CC', '#B00020'],
  kvall: ['Kvällskojan', 1, '#0E1D1A', '#182C27', '#E6F1EC', '#FFC457', '#5FD0A3'], midnatt: ['Midnatt', 1, '#0F1526', '#1A2238', '#E6EAF7', '#7FA2FF', '#FFB37F'], norrsken: ['Norrsken', 1, '#101A2B', '#18273B', '#E2F3F1', '#4FE0B0', '#B48CFF'], oled: ['Kolsvart', 1, '#000000', '#121212', '#EDEDED', '#6CB8FF', '#FFCB6B'],
  espresso: ['Choklad', 1, '#1F1613', '#2D211D', '#F3E7DF', '#F0A56B', '#9CCB9A'], vampyr: ['Vampyr', 1, '#1A0F14', '#2A1820', '#F7E4EA', '#FF5C7A', '#C9A0FF'], arkad: ['Arkad', 1, '#150B2E', '#231447', '#F1E9FF', '#FF5FD2', '#37E6FF'], rymd: ['Rymd', 1, '#0B0F1A', '#171D2E', '#E9ECF5', '#B69CFF', '#FFD166'], matrix: ['Terminal', 1, '#050B06', '#0D1A10', '#C8F7CF', '#3DDC63', '#E8E85A'], morkkon: ['Hög kontrast mörk', 1, '#000000', '#000000', '#FFFFFF', '#FFE600', '#00E5FF'],
};
export const FONTS = { figtree: ['Figtree', "'Figtree Variable'", "'Bricolage Grotesque Variable'"], nunito: ['Nunito, rund', "'Nunito Variable'", "'Nunito Variable'"], lexend: ['Lexend, lättläst', "'Lexend Variable'", "'Lexend Variable'"], atkinson: ['Atkinson, extra tydlig', "'Atkinson Hyperlegible'", "'Atkinson Hyperlegible'"], system: ['Telefonens eget', 'system-ui', 'system-ui'], serif: ['Klassisk', 'Georgia', 'Georgia'], mono: ['Skrivmaskin', 'ui-monospace,Menlo,Consolas', 'ui-monospace,Menlo,Consolas'] };
export const WALLS = { ingen: 'Ingen', prickar: 'Prickar', rutor: 'Rutor', vagor: 'Vågor', toning: 'Toning', skog: 'Skog', stjarnor: 'Stjärnor' };
const lum = h => { const c = [1, 3, 5].map(i => parseInt(h.slice(i, i + 2), 16) / 255).map(v => v <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4); return .2126 * c[0] + .7152 * c[1] + .0722 * c[2]; };
export const on = h => { const l = lum(/^#[0-9a-f]{6}$/i.test(h) ? h : '#888888'); return 1.05 / (l + .05) > (l + .05) / .055 ? '#FFFFFF' : '#0B1512'; };
const mq = matchMedia('(prefers-color-scheme: dark)');
let last = '';
export function applyTheme(p = pref()) {
  const auto = p.auto ?? 1, dark = auto ? (window.KojanApp?.dark ? window.KojanApp.dark() : mq.matches) : 0, t = THEMES[dark ? p.dark || 'kvall' : p.theme || 'kojan'] || THEMES.kojan, acc = p.accent || t[5], f = FONTS[p.font] || FONTS.figtree;
  const v = { '--bg': t[2], '--card': t[3], '--ink': t[4], '--acc': acc, '--on': on(acc), '--pop': t[6], '--onpop': on(t[6]), '--r': (p.round ?? 18) + 'px', '--fs': (p.size || 16) + 'px', '--pad': { tat: '.72', luftig: '1.22' }[p.density] || '1', '--font': f[1], '--head': f[2] };
  const css = JSON.stringify([v, p.motion, t[1]]); if (css === last) return; last = css; const r = document.documentElement;
  for (const k in v) r.style.setProperty(k, v[k]); r.style.colorScheme = t[1] ? 'dark' : 'light'; r.dataset.dark = t[1]; r.dataset.still = p.motion === 0 ? 1 : 0; r.dataset.retro = t === THEMES.retro ? 1 : 0;
  document.querySelector('meta[name=theme-color]').content = t[2]; window.KojanApp?.theme?.(t[2], !!t[1]); try { localStorage.kojanTheme = JSON.stringify(v); } catch {}
}
window.kojanDark = () => { last = ''; applyTheme(); }; mq.addEventListener('change', window.kojanDark);
