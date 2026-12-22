'use strict';

/* Service worker du Cercle. Il rend l'application installable et affiche les notifications « à ton tour ».
   Il ne met rien en cache : le serveur décide, le navigateur affiche, et une page périmée montrerait un état
   de partie faux. Le clic sur une notification ramène l'onglet existant, ou en ouvre un à l'adresse de la partie. */

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', event => event.waitUntil(self.clients.claim()));

/* Requis par certains navigateurs pour proposer l'installation : la requête passe telle quelle. */
self.addEventListener('fetch', () => {});

self.addEventListener('notificationclick', event => {
  event.notification.close();
  const target = new URL((event.notification.data && event.notification.data.url) || '/', self.location.origin).href;
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(list => {
    for (const client of list) {
      if (new URL(client.url).origin === self.location.origin && 'focus' in client) {
        if ('navigate' in client) client.navigate(target).catch(() => {});
        return client.focus();
      }
    }
    return self.clients.openWindow(target);
  }));
});
