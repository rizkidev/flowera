const SHELL_CACHE = 'flowera-shell-v6';
const RUNTIME_CACHE = 'flowera-runtime-v6';

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(SHELL_CACHE).then((cache) => cache.addAll(['/pwa/icon-192.png', '/pwa/icon-512.png', '/pwa/icon-512-maskable.png', '/images/text-logo.png']).catch(() => {}))
  );
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== SHELL_CACHE && k !== RUNTIME_CACHE).map((k) => caches.delete(k))))
      .then(() => clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  if (event.request.method !== 'GET') return;
  const url = new URL(event.request.url);
  const isStaticAsset = url.pathname.startsWith('/images/')
    || url.pathname.startsWith('/build/')
    || url.pathname.startsWith('/pwa/')
    || /\.(?:css|js|woff2?|png|jpe?g|webp|svg|ico)$/.test(url.pathname);
  if (url.origin === self.location.origin && isStaticAsset) {
    // Cache-first for shell/static assets, refresh in background.
    event.respondWith(
      caches.open(RUNTIME_CACHE).then(async (cache) => {
        const cached = await cache.match(event.request);
        const network = fetch(event.request).then((res) => {
          if (res.ok) cache.put(event.request, res.clone());
          return res;
        }).catch(() => cached);
        return cached || network;
      })
    );
    return;
  }
  // App shell navigations: network-first (fresh HTML/CSRF), cached
  // shell only as an offline fallback. API/admin/media never cached.
  if (event.request.mode === 'navigate'
      && url.origin === self.location.origin
      && !url.pathname.startsWith('/admin')
      && !url.pathname.startsWith('/api')
      && !url.pathname.startsWith('/media')
      && !url.pathname.startsWith('/storage')) {
    // Personal HTML is never stored in the SW cache (shared-device
    // privacy); offline navigations get a plain notice instead.
    event.respondWith(
      fetch(event.request).catch(() => new Response(
        '<!DOCTYPE html><html lang="id"><meta charset="utf-8"><title>FlowEra</title><body style="font-family:sans-serif;padding:2rem"><h1>FlowEra sedang offline</h1><p>Periksa koneksi internet, lalu muat ulang.</p></body></html>',
        { headers: { 'Content-Type': 'text/html; charset=utf-8' } }
      ))
    );
  }
});

self.addEventListener('push', (event) => {
  if (!event.data) return;

  let data = {};
  try {
    data = event.data.json();
  } catch (e) {
    data = { title: 'Flow Era', body: event.data.text() };
  }

  const title = data.title || 'Flow Era';
  const options = {
    body: data.body || 'Anda memiliki pesan baru.',
    icon: data.icon || '/pwa/icon-192.png',
    badge: data.badge || '/pwa/icon-192.png',
    tag: data.conversation_id ? `flowera-chat-${data.conversation_id}` : 'flowera-msg',
    renotify: true,
    data: {
      url: data.url || '/chat',
    },
  };

  event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const targetUrl = event.notification.data?.url || '/chat';

  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windowClients) => {
      for (const client of windowClients) {
        if ('focus' in client) {
          client.navigate(targetUrl);
          return client.focus();
        }
      }
      if (clients.openWindow) {
        return clients.openWindow(targetUrl);
      }
    })
  );
});
