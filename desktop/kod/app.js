// Kojan för Windows, Mac och Linux: ett tunt skal runt er egen koja.
const { app, BrowserWindow, Tray, Menu, shell, ipcMain, nativeImage, session, net, powerMonitor } = require('electron'); const path = require('path'), fs = require('fs'), os = require('os');
module.exports = boot => {
const F = path.join(app.getPath('userData'), 'kojan.json'); let cfg = {}; try { cfg = JSON.parse(fs.readFileSync(F)); } catch {} const save = () => fs.writeFileSync(F, JSON.stringify(cfg));
let win, tray, quitting = false; const icon = path.join(__dirname, 'icon.png'), own = u => { try { const a = new URL(u), b = new URL(cfg.server); return a.origin === b.origin && a.pathname.startsWith(b.pathname); } catch { return false; } };
const show = () => { if (!win) return create(); if (win.isMinimized()) win.restore(); win.show(); win.focus(); };
const start = () => { cfg.server ? win.loadURL(cfg.server) : win.loadFile('start.html'); }, change = () => { show(); win.loadFile('start.html'); };
const autostart = () => process.platform === 'linux' ? fs.existsSync(auto) : app.getLoginItemSettings({ args: ['--dold'] }).openAtLogin, auto = path.join(os.homedir(), '.config/autostart/kojan.desktop');
const setAuto = v => { if (process.platform !== 'linux') return app.setLoginItemSettings({ openAtLogin: v, args: ['--dold'] }); if (v) { fs.mkdirSync(path.dirname(auto), { recursive: true }); fs.writeFileSync(auto, `[Desktop Entry]\nType=Application\nName=Kojan\nExec="${process.env.APPIMAGE || process.execPath}" --dold\n`); } else fs.rmSync(auto, { force: true }); };
function menus() {
  const t = [{ label: 'Öppna Kojan', click: show }, { type: 'separator' }, { label: 'Starta med datorn', type: 'checkbox', checked: autostart(), click: i => setAuto(i.checked) }, { label: 'Byt server …', click: change }, { type: 'separator' }, { label: 'Version ' + boot.n, enabled: false }, { label: 'Avsluta', click: () => { quitting = true; app.quit(); } }];
  if (!tray) try { tray = new Tray(nativeImage.createFromPath(icon).resize({ width: process.platform === 'darwin' ? 18 : 24 })); tray.setToolTip('Kojan'); tray.on('click', show); } catch {} tray?.setContextMenu(Menu.buildFromTemplate(t));
  Menu.setApplicationMenu(Menu.buildFromTemplate([{ label: 'Kojan', submenu: [{ label: 'Ladda om', accelerator: 'CmdOrCtrl+R', click: start }, ...t.slice(2)] }, { label: 'Redigera', submenu: [{ role: 'undo', label: 'Ångra' }, { role: 'redo', label: 'Gör om' }, { type: 'separator' }, { role: 'cut', label: 'Klipp ut' }, { role: 'copy', label: 'Kopiera' }, { role: 'paste', label: 'Klistra in' }, { role: 'selectAll', label: 'Markera allt' }] }, { label: 'Visa', submenu: [{ role: 'zoomIn', label: 'Större' }, { role: 'zoomOut', label: 'Mindre' }, { role: 'resetZoom', label: 'Normal storlek' }, { role: 'togglefullscreen', label: 'Helskärm' }] }]));
}
function create() {
  const b = cfg.bounds || { width: 1200, height: 820 };
  win = new BrowserWindow({ ...b, minWidth: 380, minHeight: 520, show: false, backgroundColor: '#0E1D1A', icon, autoHideMenuBar: true, title: 'Kojan', webPreferences: { preload: path.join(__dirname, 'preload.js'), additionalArguments: ['--kojan=' + boot.n], sandbox: true, contextIsolation: true, nodeIntegration: false, backgroundThrottling: false, spellcheck: true } });
  try { session.defaultSession.setSpellCheckerLanguages(['sv']); } catch {}
  win.once('ready-to-show', () => { if (!process.argv.includes('--dold')) win.show(); });
  win.on('close', e => { cfg.bounds = win.getNormalBounds(); save(); if (!quitting && tray) { e.preventDefault(); win.hide(); } }); win.on('closed', () => win = null);
  const out = u => { if (/^(https?|mailto|tel):/.test(u)) shell.openExternal(u); };
  win.webContents.setWindowOpenHandler(({ url }) => { if (own(url)) { const c = new BrowserWindow({ width: 1000, height: 800, icon, autoHideMenuBar: true, webPreferences: { sandbox: true, plugins: true } }); c.webContents.setWindowOpenHandler(({ url }) => (out(url), { action: 'deny' })); c.loadURL(url).catch(() => c.close()); } else out(url); return { action: 'deny' }; });
  win.webContents.on('will-navigate', (e, u) => { if (!own(u) && !u.startsWith('file:')) { e.preventDefault(); out(u); } });
  win.webContents.on('did-fail-load', (e, c, d, u, main) => { if (main && c !== -3) { win.loadFile('start.html', { query: { fel: '1' } }); } });
  start();
}
ipcMain.handle('server', async (e, s) => { if (!e.senderFrame.url.startsWith('file:')) return; s = s.trim().replace(/^http:\/\//, 'https://').replace(/[#?].*$/, '').replace(/index\.html$/, ''); if (!/^https:\/\//.test(s)) s = 'https://' + s; if (!s.endsWith('/')) s += '/';
  for (const b of [s, s + 'kojan/']) try { const r = await net.fetch(b + 'api.php?a=state', { signal: AbortSignal.timeout(12000) }); if ('setup' in await r.json()) { cfg.server = b; save(); start(); return true; } } catch {} return false; });
ipcMain.handle('current', e => e.senderFrame.url.startsWith('file:') ? cfg.server || '' : ''); ipcMain.on('badge', (e, n) => { n = Number(n) || 0; app.setBadgeCount(n); tray?.setToolTip(n ? `Kojan, ${n} olästa` : 'Kojan'); if (n && win && !win.isFocused() && process.platform === 'win32') win.flashFrame(true); }); ipcMain.on('show', show);
app.on('second-instance', show); app.on('activate', show); app.on('before-quit', () => quitting = true); app.on('window-all-closed', () => { if (!tray) app.quit(); });
app.whenReady().then(() => { const ok = new Set(['media', 'notifications', 'geolocation', 'clipboard-sanitized-write', 'fullscreen']); session.defaultSession.setPermissionRequestHandler((w, p, cb, d) => cb(ok.has(p) && own(d.requestingUrl || w.getURL()))); session.defaultSession.setPermissionCheckHandler((w, p, o) => ok.has(p) && !!cfg.server && o.replace(/\/$/, '') === new URL(cfg.server).origin); menus(); create(); boot.ok(); check(); setInterval(check, 600000); setInterval(swap, 30000); });
// Nya versioner av programmet hämtas från er egen server och startas när ingen använder det.
let ready = false; async function check() { if (!cfg.server || ready) return; try { const r = await net.fetch(cfg.server + 'app/dator.kojan?t=' + Date.now(), { signal: AbortSignal.timeout(60000) }); if (r.ok) ready = boot.save(Buffer.from(await r.arrayBuffer())); } catch {} }
function swap() { if (!ready) return; const seen = win && win.isVisible() && !win.isMinimized(); if (seen && powerMonitor.getSystemIdleTime() < 300) return; quitting = true; if (win) { cfg.bounds = win.getNormalBounds(); save(); } const args = process.argv.slice(1).filter(x => x !== '--dold').concat(seen ? [] : ['--dold']); app.relaunch(process.env.APPIMAGE ? { execPath: process.env.APPIMAGE, args } : { args }); app.exit(0); }
};
