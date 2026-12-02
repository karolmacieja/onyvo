// Service worker of {{ app('tenant')->displayName() }} (one per origin = one per company).
const CACHE = 'ovyly-{{ app('tenant')->id }}-v8';
const SHELL = ['/', '/css/ovyly.css?v=8', '/js/app.js?v=1'];
self.addEventListener('install', e => e.waitUntil(caches.open(CACHE).then(c => c.addAll(SHELL)).then(() => self.skipWaiting())));
self.addEventListener('activate', e => e.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(k => k !== CACHE).map(k => caches.delete(k)))).then(() => self.clients.claim())));
self.addEventListener('fetch', e => {
  const req = e.request;
  if (req.method !== 'GET' || new URL(req.url).origin !== location.origin) return;
  if (req.url.includes('/css/') || req.url.includes('/js/') || req.url.includes('/icons/')) {
    e.respondWith(caches.match(req).then(r => r || fetch(req)));
  } else {
    e.respondWith(fetch(req).catch(() => caches.match(req).then(r => r || caches.match('/'))));
  }
});
self.addEventListener('push', e => {
  const d = e.data ? e.data.json() : {};
  e.waitUntil(self.registration.showNotification(d.title || '{{ app('tenant')->displayName() }}', { body: d.body || '', data: { url: d.url || '/' }, icon: '/icons/ovyly-192.png' }));
});
self.addEventListener('notificationclick', e => { e.notification.close(); e.waitUntil(clients.openWindow(e.notification.data.url)); });
