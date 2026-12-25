/**
 * Light change check (includes/changes.php): one small request per workspace every 15 seconds,
 * while the app is visible and online, says which notes changed. Whatever is open (the note,
 * its comments, the folder list) subscribes and downloads only what really changed.
 */
import apiFetch from '@wordpress/api-fetch';

export const CHANGE_INTERVAL = 15000;
const pollers = new Map(); // workspaceId => { listeners, since, count, timer, busy }

const check = (ws) => {
    const p = pollers.get(ws);
    if (!p || p.busy || document.visibilityState !== 'visible' || (typeof navigator !== 'undefined' && navigator.onLine === false)) return;
    p.busy = true;
    apiFetch({ path: `/family-notebook/v1/workspaces/${ws}/changes${p.since ? `?since=${p.since}` : ''}` })
        .then((res) => {
            if (!res || typeof res.now !== 'number') return;
            const first = !p.since;
            const countChanged = !first && p.count !== res.count;
            p.since = res.now;
            p.count = res.count;
            if (first) return;
            const notes = Array.isArray(res.notes) ? res.notes : [];
            if (notes.length || countChanged) p.listeners.forEach((fn) => fn({ notes, count: res.count, countChanged }));
        })
        .catch(() => {})
        .then(() => { p.busy = false; });
};

const onVisible = () => { if (document.visibilityState === 'visible') pollers.forEach((_, ws) => check(ws)); };

/** Calls fn({ notes, count, countChanged }) when something in the workspace changed. Returns an unsubscribe function. */
export const subscribeChanges = (workspaceId, fn) => {
    const ws = Number(workspaceId);
    if (!ws) return () => {};
    let p = pollers.get(ws);
    if (!p) {
        p = { listeners: new Set(), since: 0, count: null, busy: false };
        p.timer = setInterval(() => check(ws), CHANGE_INTERVAL);
        pollers.set(ws, p);
        if (pollers.size === 1) { document.addEventListener('visibilitychange', onVisible); window.addEventListener('online', onVisible); }
        check(ws); // learns the server's time and the note count
    }
    p.listeners.add(fn);
    return () => {
        p.listeners.delete(fn);
        if (!p.listeners.size) {
            clearInterval(p.timer);
            pollers.delete(ws);
            if (!pollers.size) { document.removeEventListener('visibilitychange', onVisible); window.removeEventListener('online', onVisible); }
        }
    };
};

/** Check now (after coming back to the app, or for tests). */
export const checkChangesNow = (workspaceId) => check(Number(workspaceId));
