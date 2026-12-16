/* Service worker web pelanggan: hanya untuk Web Push "pesanan siap diambil".
 * Tidak menyimpan cache halaman/data, sehingga status pesanan selalu diambil dari server. */

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
  let data = {};
  try {
    data = event.data ? event.data.json() : {};
  } catch {
    data = { body: event.data ? event.data.text() : '' };
  }

  const title = data.title || 'Pesanan siap diambil';
  event.waitUntil(
    self.registration.showNotification(title, {
      body: data.body || 'Silakan ambil pesanan Anda di tenant.',
      tag: data.tag || 'kantin-order',
      renotify: true,
      requireInteraction: true,
      vibrate: [200, 100, 200, 100, 300],
      icon: '/icon.svg',
      badge: '/icon.svg',
      data: { url: data.url || '/' },
    }),
  );
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const target = new URL(event.notification.data?.url || '/', self.location.origin).href;

  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
      for (const client of windows) {
        if (client.url === target && 'focus' in client) return client.focus();
      }
      return self.clients.openWindow(target);
    }),
  );
});
