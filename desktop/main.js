// Startar den nyaste signerade versionen av programmet: den som följde med, eller en som hämtats från servern.
const { app } = require('electron'), fs = require('fs'), path = require('path'), crypto = require('crypto'), zlib = require('zlib');
const PUB = `-----BEGIN PUBLIC KEY-----
MIIBojANBgkqhkiG9w0BAQEFAAOCAY8AMIIBigKCAYEA3F/9HnBLzRM4F9fiGrAc
LhQPQmb7W9RItSQzHXSjGyDyaFsnRnGPMZWXVfOvJydc0pdqYj2BQFvmrBaUUNvR
KWOtZ2iu3mU7GUuMqGtfyyY6rasVxyTW8pkC/QuH8RICI3qpmuaMMr9SZbbxtaG5
j0NHzwzFytoSyNkCNYtHhuT6CdzUlS5Tp4QQEhkEjsO6WexkoFSARX6usE2CBcxi
yUiLyl+ROgj63I1Dd2L3pUXjG9CxDuHRAonTKA7SCGE1STgHGgMT9qiJg55KxnB8
KdIHVZr/UuLWsXFexIUGAaclplM2rEeVlFAbciCsTuQRKk6HUEL4raEnYg8MYmQW
Delr11s7KMqxaeQ8l6Cetr1SvWLHfQF1XT+n1y8Yo0qVF40yqNeTIah8cYDGFOxc
G0ePHqdYcf19zOcme2R4Hg/DqAE5FP64lR7RopqBl9onxKCWzbi5iKKq7T3K+8ym
D4rzNo4KHVJJYfuaFUDOv432oG5uV7OkoAGUgB5rJMSTAgMBAAE=
-----END PUBLIC KEY-----`;
if (!app.requestSingleInstanceLock()) app.quit(); else {
app.setAppUserModelId('se.kojan.desktop');
const dir = path.join(app.getPath('userData'), 'kod'), F = path.join(dir, 'dator.kojan'), T = path.join(dir, 'provar'), bundled = require('./kod/version.json').n;
const open = raw => { const i = raw.indexOf(10), h = JSON.parse(raw.subarray(0, i)), b = raw.subarray(i + 1); if (crypto.createHash('sha256').update(b).digest('hex') !== h.sha || !crypto.verify('sha256', Buffer.from(`kojan-dator|${h.n}|${h.v}|${h.sha}`), PUB, Buffer.from(h.sig, 'base64'))) throw new Error('fel signatur'); return { n: h.n, files: JSON.parse(zlib.gunzipSync(b)) }; };
let use = path.join(__dirname, 'kod'), n = bundled;
try { const p = open(fs.readFileSync(F)); let bad = 0; try { bad = +fs.readFileSync(T); } catch {} // samma version som kraschade förra gången används inte igen
  if (p.n > bundled && bad !== p.n) { const d = path.join(dir, String(p.n)); fs.rmSync(d, { recursive: true, force: true }); fs.mkdirSync(d, { recursive: true }); for (const [f, b] of Object.entries(p.files)) if (/^[a-z]+\.(js|html|png|json)$/.test(f)) fs.writeFileSync(path.join(d, f), Buffer.from(b, 'base64')); fs.writeFileSync(T, String(p.n)); use = d; n = p.n; for (const x of fs.readdirSync(dir)) if (/^\d+$/.test(x) && +x !== n) fs.rmSync(path.join(dir, x), { recursive: true, force: true }); } } catch {}
app.on('will-quit', () => { if (n !== bundled) fs.rmSync(T, { force: true }); });
const boot = { n, ok: () => { if (n !== bundled) setTimeout(() => fs.rmSync(T, { force: true }), 5000); }, save: raw => { const p = open(raw); let bad = 0; try { bad = +fs.readFileSync(T); } catch {} if (p.n <= n || p.n === bad) return false; fs.mkdirSync(dir, { recursive: true }); fs.writeFileSync(F + '.ny', raw); fs.renameSync(F + '.ny', F); return true; } };
require(path.join(use, 'app.js'))(boot);
}
