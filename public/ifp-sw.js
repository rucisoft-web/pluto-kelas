/* Pluto Kelas IFP — service worker: halaman /ifp dan asetnya tersedia tanpa internet.
 * API (/api/*) tidak pernah di-cache: data kelas disimpan aplikasi di IndexedDB. */
const CACHE = 'pluto-kelas-ifp-v1';
const SHELL = ['/ifp', '/manifest-kelas.webmanifest', '/pluto-icon.svg', '/pluto-icon-192.png', '/pluto-icon-512.png', '/favicon.png'];

async function precache() {
  const c = await caches.open(CACHE);
  await c.addAll(SHELL).catch(() => {});
  try {
    const m = await (await fetch('/build/manifest.json', { cache: 'no-store' })).json();
    const files = new Set();
    const walk = (key) => {
      const e = m[key];
      if (!e || files.has('/build/' + e.file)) return;
      files.add('/build/' + e.file);
      (e.css || []).forEach((x) => files.add('/build/' + x));
      (e.imports || []).forEach(walk);
      (e.dynamicImports || []).forEach(walk);
    };
    walk('resources/ts/ifp.ts');
    await c.addAll([...files]);
  } catch (e) { /* dev server atau manifest tidak ada */ }
}
self.addEventListener('install', (e) => { e.waitUntil(precache().then(() => self.skipWaiting())); });
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k.startsWith('pluto-kelas-ifp') && k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', (e) => {
  const u = new URL(e.request.url);
  if (e.request.method !== 'GET' || u.origin !== location.origin) return;
  if (u.pathname.startsWith('/api/')) return;
  if (u.pathname === '/ifp' || u.pathname === '/ifp/') {
    e.respondWith(fetch(e.request).then((r) => { const cp = r.clone(); caches.open(CACHE).then((c) => c.put('/ifp', cp)); return r; }).catch(() => caches.match('/ifp')));
    return;
  }
  if (u.pathname.startsWith('/build/') || SHELL.includes(u.pathname)) {
    e.respondWith(caches.match(e.request).then((hit) => hit || fetch(e.request).then((r) => { const cp = r.clone(); caches.open(CACHE).then((c) => c.put(e.request, cp)); return r; })));
  }
});
