/*
 * Moximu Panel service worker: system notifications while the panel is open in a tab or on the home screen.
 * No offline cache: the panel always loads from the server.
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('notificationclick', (event) => {
    const url = (event.notification.data && event.notification.data.url) || '/';
    event.notification.close();
    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        for (const client of windows) {
            if ('focus' in client) {
                await client.focus();
                if ('navigate' in client) {
                    try { await client.navigate(url); } catch (error) { /* another origin or a closed tab */ }
                }
                return;
            }
        }
        await self.clients.openWindow(url);
    })());
});
