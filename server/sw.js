// Gör att Kojan öppnas direkt och fungerar utan täckning.
const V = 'app-63144aeb', IMG = 'bilder-1', CORE = ['./', 'app.js?v=63144aeb', 'app.css?v=63144aeb', 'fonts.css?v=63144aeb', 'icon-192.png'];
self.addEventListener('install', e => e.waitUntil(caches.open(V).then(c => c.addAll(CORE)).then(() => self.skipWaiting())));
self.addEventListener('activate', e => e.waitUntil(caches.keys().then(k => Promise.all(k.filter(x => x !== V && x !== IMG).map(x => caches.delete(x)))).then(() => self.clients.claim())));
self.addEventListener('notificationclick', e => { e.notification.close(); e.waitUntil(self.clients.matchAll({ type: 'window' }).then(l => l[0] ? (l[0].focus(), l[0].navigate(e.notification.data)) : self.clients.openWindow('./' + e.notification.data))); });
self.addEventListener('fetch', e => {
  const u = new URL(e.request.url); if (e.request.method !== 'GET' || u.origin !== location.origin) return; const f = u.pathname.split('/').pop();
  if (u.pathname.includes('/__delat/') || u.pathname.includes('/app/') || f === 'api.php' || f === 'ics.php') return;
  if (f === 'file.php') { if (!u.searchParams.get('s') || e.request.headers.get('range')) return; e.respondWith(caches.open(IMG).then(async c => { const h = await c.match(e.request.url); if (h) return h; const r = await fetch(e.request); if (r.status === 200) { c.put(e.request.url, r.clone()); if (Math.random() < .02) c.keys().then(k => k.length > 1500 && k.slice(0, k.length - 1200).forEach(x => c.delete(x))); } return r; })); return; }
  if (e.request.mode === 'navigate') { e.respondWith(Promise.race([fetch(e.request), new Promise((_, n) => setTimeout(n, 3000))]).then(r => { if (r.ok) { const c = r.clone(); caches.open(V).then(x => x.put('./', c)); } return r; }).catch(() => caches.match('./').then(r => r || fetch(e.request)))); return; }
  e.respondWith(caches.match(e.request).then(h => h || fetch(e.request).then(r => { if (r.ok && u.search.includes('v=') || /woff2$/.test(f)) { const c = r.clone(); caches.open(V).then(x => x.put(e.request, c)); } return r; })));
});
