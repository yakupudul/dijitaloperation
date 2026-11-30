/*
 * Moximu Panel service worker: system notifications for the bell, also when the panel is closed.
 * The push is empty; the lines come from /bildirim/son with the user's own session.
 * No offline cache: the panel always loads from the server.
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

const STORE = 'panel-push';

async function lastShown() {
    try {
        const response = await (await caches.open(STORE)).match('/__last');
        return response ? (parseInt(await response.text(), 10) || 0) : 0;
    } catch (error) {
        return 0;
    }
}

function show(item) {
    return self.registration.showNotification(item.title, { tag: 'panel-' + item.id, icon: '/images/app/icon-192.png?v=2', data: { url: item.url } });
}

self.addEventListener('push', (event) => {
    event.waitUntil((async () => {
        let items = [];
        try {
            const response = await fetch('/bildirim/son?after=' + (await lastShown()), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            items = response.ok ? ((await response.json()).items || []) : [];
        } catch (error) {
            items = [];
        }
        if (items.length === 0) {
            // Signed out or already read: the browser still expects one notification for a push.
            return self.registration.showNotification('Moximu Panel', { body: 'Yeni bir bildiriminiz var.', tag: 'panel', icon: '/images/app/icon-192.png?v=2', data: { url: '/' } });
        }
        for (const item of items) {
            await show(item);
        }
        try {
            await (await caches.open(STORE)).put('/__last', new Response(String(items[items.length - 1].id)));
        } catch (error) {
            // No cache storage: the lines are shown again at worst.
        }
    })());
});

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
