// Bygger webbdelen: node build.mjs
import { build } from 'esbuild'; import fs from 'fs'; import crypto from 'crypto';
const ver = JSON.parse(fs.readFileSync('version.json'));
for (const [f, a, b] of [['server/lib.php', /const VERSION = '[^']*';\nconst BUILD = \d+;/, `const VERSION = '${ver.v}';\nconst BUILD = ${ver.n};`]]) fs.writeFileSync(f, fs.readFileSync(f, 'utf8').replace(a, b));
const src = fs.readdirSync('src').filter(f => f.endsWith('.jsx') || (f.endsWith('.js') && f !== 'icons.js' && f !== 'sw.js')).map(f => fs.readFileSync('src/' + f, 'utf8')).join('\n');
const names = new Set([...src.matchAll(/['"`]([a-z][a-z0-9]*(?:-[a-z0-9]+)*)['"`]/g)].map(m => m[1])), out = {};
for (const n of names) { const f = `node_modules/lucide-static/icons/${n}.svg`; if (fs.existsSync(f)) out[n] = fs.readFileSync(f, 'utf8').replace(/<!--[^]*?-->/g, '').replace(/^[^]*?<svg[^>]*>|<\/svg>/g, '').replace(/\s*\n\s*/g, ' ').trim(); }
for (const m of src.matchAll(/(?:\bi=|\bn=)"([a-z0-9-]+)"/g)) if (!out[m[1]]) { console.error('Ikon saknas: ' + m[1]); process.exitCode = 1; }
fs.writeFileSync('src/icons.js', 'export default ' + JSON.stringify(out));
const o = { bundle: true, minify: true, outdir: 'server', target: 'chrome100', loader: { '.woff2': 'file', '.woff': 'empty' }, assetNames: 'fonts/[name]', logLevel: 'warning' };
await build({ ...o, entryPoints: { app: 'src/main.jsx' }, jsx: 'automatic', jsxImportSource: 'preact', define: { __V__: JSON.stringify(ver.v) }, format: 'iife' }); await build({ ...o, entryPoints: ['src/app.css', 'src/fonts.css'] });
const v = crypto.createHash('sha1').update(fs.readFileSync('server/app.js')).update(fs.readFileSync('server/app.css')).update(ver.v).digest('hex').slice(0, 8);
for (const f of ['index.html', 'sw.js']) fs.writeFileSync('server/' + f, fs.readFileSync('src/' + f, 'utf8').replaceAll('%V%', v));
for (const f of ['app.css', 'fonts.css']) fs.writeFileSync('server/' + f, fs.readFileSync('server/' + f, 'utf8'));
fs.writeFileSync('server/manifest.webmanifest', JSON.stringify({ name: 'Kojan', short_name: 'Kojan', lang: 'sv', start_url: './', scope: './', display: 'standalone', background_color: '#0E1D1A', theme_color: '#0E1D1A', icons: [192, 512].flatMap(s => ['any', 'maskable'].map(p => ({ src: `icon-${s}.png`, sizes: `${s}x${s}`, type: 'image/png', purpose: p }))) }));
fs.writeFileSync('server/.htaccess', '<IfModule mod_mime.c>\nAddType application/vnd.android.package-archive .apk\nAddType application/manifest+json .webmanifest\n</IfModule>\n<IfModule mod_headers.c>\n<FilesMatch "^(index\\.html|sw\\.js|manifest\\.webmanifest)$">\nHeader set Cache-Control "no-cache"\n</FilesMatch>\n</IfModule>\n');
console.log('v', v, 'app.js', (fs.statSync('server/app.js').size / 1024 | 0) + ' kB', Object.keys(out).length, 'ikoner');
