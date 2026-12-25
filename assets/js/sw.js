/* Family Notebook service worker. family-notebook.php serves it at fn-sw.js and fills in the offline setting below. */
const FAMNB_OFFLINE = __FAMNB_OFFLINE__;
const NAV_WAIT_MS = 4000;

async function fnShellCaches() {
    return (await caches.keys()).filter((n) => n.indexOf('fn-shell-') === 0);
}

async function fnWipe() {
    await Promise.all((await fnShellCaches()).map((n) => caches.delete(n)));
    if (self.indexedDB && indexedDB.databases) {
        const dbs = await indexedDB.databases();
        dbs.filter((d) => d.name && d.name.indexOf('fn-offline-') === 0).forEach((d) => indexedDB.deleteDatabase(d.name));
    }
}

// Put into a stored copy only while it still exists (a logout may have just wiped it).
async function fnRefresh(name, key, res) {
    if (await caches.has(name)) await (await caches.open(name)).put(key, res);
}

// The installed app opens the page with ?famnb_app=1, a browser tab without it. Either stored copy will do.
function fnOtherAddress(address) {
    const url = new URL(address);
    if (url.searchParams.has('famnb_app')) url.searchParams.delete('famnb_app');
    else url.searchParams.set('famnb_app', '1');
    return url.href;
}

async function fnFromShell(request) {
    for (const name of await fnShellCaches()) {
        const hit = await (await caches.open(name)).match(request, { ignoreVary: true });
        if (hit) return { hit, name };
    }
    return null;
}

self.addEventListener('install', () => { self.skipWaiting(); });
self.addEventListener('activate', (e) => {
    e.waitUntil((FAMNB_OFFLINE ? Promise.resolve() : fnWipe()).then(() => clients.claim()));
});

self.addEventListener('fetch', (e) => {
    if (!FAMNB_OFFLINE) return;
    const req = e.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    if (req.mode === 'navigate') {
        e.respondWith((async () => {
            const network = fetch(req);
            const stored = await fnFromShell(req) || await fnFromShell(fnOtherAddress(req.url));
            if (!stored) return network;
            // Network first; a missing or slow network gets the stored copy.
            const timeout = new Promise((resolve) => setTimeout(() => resolve(null), NAV_WAIT_MS));
            try {
                const res = await Promise.race([network, timeout]);
                if (res) {
                    if (res.headers.get('X-FN-Offline') === 'wipe') await fnWipe();
                    else if (res.ok && !res.redirected && res.type === 'basic') fnRefresh(stored.name, req.url, res.clone());
                    return res;
                }
                network.then((r) => {
                    if (r.ok && !r.redirected && r.type === 'basic' && r.headers.get('X-FN-Offline') !== 'wipe') return fnRefresh(stored.name, req.url, r);
                }).catch(() => {});
            } catch (err) { /* offline */ }
            return stored.hit;
        })());
        return;
    }

    if (url.pathname.indexOf('/wp-content/') !== -1 || url.pathname.indexOf('/wp-includes/') !== -1) {
        e.respondWith((async () => {
            const stored = await fnFromShell(req);
            if (!stored) return fetch(req);
            // Versioned files: the stored copy is good. Refresh it in the background.
            e.waitUntil(fetch(req).then((r) => { if (r.ok) return fnRefresh(stored.name, req, r); }).catch(() => {}));
            return stored.hit;
        })());
    }
});

// Notifications (includes/web-push.php): the site sends an encrypted message through the
// browser's push service; show it, and open the note in the app when it is tapped.
self.addEventListener('push', (e) => {
    let msg = {};
    try { msg = e.data ? e.data.json() : {}; } catch (err) { msg = { body: e.data ? e.data.text() : '' }; }
    e.waitUntil(self.registration.showNotification(msg.title || 'Family Notebook', {
        body: msg.body || '',
        tag: msg.tag || undefined,
        icon: msg.icon || undefined,
        badge: msg.icon || undefined,
        data: { url: msg.url || self.registration.scope },
    }));
});

self.addEventListener('notificationclick', (e) => {
    e.notification.close();
    const target = new URL((e.notification.data && e.notification.data.url) || self.registration.scope, self.location.origin);
    if (target.origin !== self.location.origin) return;
    e.waitUntil((async () => {
        const open = await clients.matchAll({ type: 'window', includeUncontrolled: true });
        // An open app window on the same page: show the note there (keeping ?famnb_app=1 if it has it).
        const win = open.find((c) => { try { return new URL(c.url).pathname === target.pathname; } catch (err) { return false; } });
        if (win) {
            const next = new URL(win.url);
            next.hash = target.hash;
            await win.focus();
            if (win.navigate && next.href !== win.url) {
                try { await win.navigate(next.href); return; } catch (err) { /* not controlled */ }
            }
            win.postMessage({ type: 'famnb-open', hash: target.hash });
            return;
        }
        await clients.openWindow(target.href);
    })());
});
