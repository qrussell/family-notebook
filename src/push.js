/**
 * Notifications on this device (Web Push). The server side is includes/web-push.php; the
 * service worker (assets/js/sw.js) shows the messages and opens the note when tapped.
 */
import apiFetch from '@wordpress/api-fetch';

const SW_URL = '/fn-sw.js';

const isIos = () => /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const isStandalone = () => !!(navigator.standalone || (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches));

/** 'ok', 'install' (iPhone/iPad: add to Home Screen first), 'denied' or 'unsupported'. */
export function pushSupport() {
    const has = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
    if (!has) return isIos() && !isStandalone() ? 'install' : 'unsupported';
    if (window.Notification.permission === 'denied') return 'denied';
    return 'ok';
}

function keyBytes(b64) {
    const pad = '='.repeat((4 - (b64.length % 4)) % 4);
    const raw = window.atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(raw, c => c.charCodeAt(0));
}

function sameKey(sub, publicKey) {
    const k = sub && sub.options && sub.options.applicationServerKey;
    if (!k) return true;
    const a = new Uint8Array(k); const b = keyBytes(publicKey);
    return a.length === b.length && a.every((v, i) => v === b[i]);
}

async function registration() {
    await navigator.serviceWorker.register(SW_URL).catch(() => null);
    return navigator.serviceWorker.ready;
}

/** This device's subscription, or null. */
export async function currentSubscription() {
    if (pushSupport() !== 'ok') return null;
    const reg = await Promise.race([registration(), new Promise(r => setTimeout(() => r(null), 5000))]);
    return reg ? reg.pushManager.getSubscription() : null;
}

function deviceLabel() {
    const ua = navigator.userAgent;
    const os = /iphone/i.test(ua) ? 'iPhone' : /ipad/i.test(ua) || isIos() ? 'iPad' : /android/i.test(ua) ? 'Android' : /mac os/i.test(ua) ? 'Mac' : /windows/i.test(ua) ? 'Windows' : /linux/i.test(ua) ? 'Linux' : '';
    const br = /edg\//i.test(ua) ? 'Edge' : /firefox|fxios/i.test(ua) ? 'Firefox' : /samsungbrowser/i.test(ua) ? 'Samsung Internet' : /chrome|crios/i.test(ua) ? 'Chrome' : /safari/i.test(ua) ? 'Safari' : '';
    return [os, br].filter(Boolean).join(' · ');
}

/** Ask permission, subscribe and tell the site. Returns the server's answer. */
export async function enablePush(publicKey) {
    const perm = await window.Notification.requestPermission();
    if (perm !== 'granted') throw new Error(perm === 'denied' ? 'denied' : 'dismissed');
    const reg = await registration();
    let sub = await reg.pushManager.getSubscription();
    if (sub && !sameKey(sub, publicKey)) { await sub.unsubscribe().catch(() => {}); sub = null; }
    if (!sub) sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(publicKey) });
    const json = sub.toJSON();
    return apiFetch({ path: '/family-notebook/v1/me/push', method: 'POST', data: { endpoint: json.endpoint, keys: json.keys, label: deviceLabel() } });
}

/** Stop notifications on this device. */
export async function disablePush() {
    const sub = await currentSubscription();
    if (!sub) return null;
    const endpoint = sub.endpoint;
    await sub.unsubscribe().catch(() => {});
    return apiFetch({ path: '/family-notebook/v1/me/push/remove', method: 'POST', data: { endpoint } });
}

// A tapped notification for a window the service worker could not move: open the note here.
if (typeof navigator !== 'undefined' && 'serviceWorker' in navigator) {
    navigator.serviceWorker.addEventListener('message', (e) => {
        const d = e.data || {};
        if (d.type === 'famnb-open' && typeof d.hash === 'string' && d.hash.indexOf('#/') === 0) window.location.hash = d.hash;
    });
}
