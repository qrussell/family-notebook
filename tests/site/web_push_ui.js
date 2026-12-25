// Notifications on this device in the browser (1.4.0): with the site switch on, Email Alerts shows
// "Also notify me here"; turning it on asks the browser and saves the device; Send a test reaches
// the push service (the test site logs it); the service worker shows a pushed message; turning it
// off removes the device. An iPhone browser outside the Home Screen app is told to add it first.
// The browser's own push service is replaced by a stand-in subscription (headless Chromium has none).
// node tests/site/web_push_ui.js (CHROMIUM_PATH: a Chromium to use)
const { chromium, devices } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const U = 'http://localhost:8099';
const ROOT = process.env.SITE_ROOT || '/tmp/famnb-site';
const LOG = ROOT + '/site/wp-content/push.log';
const wp = (code) => { fs.writeFileSync('/tmp/famnb-push-ui.php', `<?php $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '${ROOT}/site/wp-load.php'; ${code}`); return execFileSync('php', ['/tmp/famnb-push-ui.php']).toString().trim(); };
const FAKE = () => {
  // A stand-in for the browser's push service: a subscription with real P-256 keys, kept across
  // page loads (in localStorage) as a real one is.
  const b64 = (buf) => btoa(String.fromCharCode(...new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  const unb64 = (t) => Uint8Array.from(atob(t.replace(/-/g, '+').replace(/_/g, '/') + '='.repeat((4 - t.length % 4) % 4)), c => c.charCodeAt(0));
  const make = (j) => j && { endpoint: j.endpoint, options: { applicationServerKey: unb64(j.server).buffer }, toJSON: () => ({ endpoint: j.endpoint, keys: j.keys }), unsubscribe: async () => { localStorage.removeItem('fake-push'); return true; } };
  PushManager.prototype.getSubscription = async function () { return make(JSON.parse(localStorage.getItem('fake-push') || 'null')); };
  PushManager.prototype.subscribe = async function (opts) {
    const kp = await crypto.subtle.generateKey({ name: 'ECDH', namedCurve: 'P-256' }, true, ['deriveBits']);
    const pub = await crypto.subtle.exportKey('raw', kp.publicKey);
    const j = { endpoint: 'https://fcm.push.test/send/ui-' + Date.now(), keys: { p256dh: b64(pub), auth: b64(crypto.getRandomValues(new Uint8Array(16))) }, server: b64(opts.applicationServerKey) };
    localStorage.setItem('fake-push', JSON.stringify(j));
    return make(j);
  };
};
(async () => {
  // The full Chromium (channel 'chromium'), not the headless shell, which always reports notifications as blocked.
  const b = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : { channel: 'chromium' });
  const ok = []; const check = (n, c) => { ok.push(!!c); console.log(c ? 'PASS' : 'FAIL', n); };
  const errs = [];
  const seen = (loc, timeout = 15000) => loc.first().waitFor({ timeout }).then(() => true, () => false);
  const login = async (u, opts, init) => {
    const ctx = await b.newContext({ ...opts });
    if (init) await ctx.addInitScript(init);
    const p = await ctx.newPage();
    p.on('pageerror', e => { if (!/\/wp-includes\/|\/wp-content\/themes\//.test(e.stack || '') && !/^Transition was (aborted|skipped)/.test(e.message)) errs.push(e.message); });
    await p.goto(U + '/wp-login.php'); await p.fill('#user_login', u); await p.fill('#user_pass', `${u}-pass-123`); await p.click('#wp-submit'); await p.waitForLoadState('networkidle');
    return p;
  };
  wp("update_option('famnb_web_push', '1'); foreach (get_users() as $u) delete_user_meta($u->ID, 'famnb_push_subs'); delete_transient('famnb_push_test_' . get_user_by('login','organizer')->ID);");
  if (fs.existsSync(LOG)) fs.unlinkSync(LOG);
  let ws = null;
  try {
    const p = await login('organizer', { viewport: { width: 1200, height: 900 }, permissions: ['notifications'] }, FAKE);
    await p.context().grantPermissions(['notifications'], { origin: U });
    const nonce = await (await p.goto(U + '/wp-admin/admin-ajax.php?action=rest-nonce')).text();
    ws = await p.evaluate(async (nonce) => (await fetch('/wp-json/family-notebook/v1/workspaces/create', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: JSON.stringify({ name: 'Push UI ' + Date.now(), color: '#0f766e' }) })).json(), nonce);
    const openPrefs = async (pg, phone = false) => {
      await pg.goto('about:blank'); await pg.goto(`${U}/notebook/#/w/${ws.id}`);
      if (phone) {
        await pg.getByRole('button', { name: 'Me', exact: true }).click({ timeout: 20000 });
        await pg.getByRole('button', { name: /Email Alerts/ }).first().click({ timeout: 15000 });
      } else {
        await pg.getByRole('button', { name: 'Workspace actions' }).filter({ visible: true }).first().click({ timeout: 20000 });
        await pg.getByRole('menuitem', { name: /Email Alerts/ }).click({ timeout: 15000 });
      }
    };
    await openPrefs(p);
    const box = p.getByRole('checkbox', { name: /Also notify me here/ });
    check('Email Alerts shows Notifications on this device', await seen(p.getByText('Notifications on this device')) && await seen(box));
    await box.click();
    check('turning it on saves this device', await seen(p.getByRole('button', { name: 'Send a test' })) && wp("echo count(famnb_push_subs(get_user_by('login','organizer')->ID));") === '1');
    await p.getByRole('button', { name: 'Send a test' }).click();
    check('Send a test says it was sent', await seen(p.getByText(/Sent\. It should appear/)));
    const lines = fs.existsSync(LOG) ? fs.readFileSync(LOG, 'utf8').trim().split('\n') : [];
    check('and the push service got one encrypted message', lines.length === 1 && JSON.parse(lines[0]).headers['Content-Encoding'] === 'aes128gcm');

    // The service worker shows a pushed message (delivered through Chromium's DevTools protocol).
    const cdp = await p.context().newCDPSession(p);
    const regs = [];
    cdp.on('ServiceWorker.workerRegistrationUpdated', e => regs.push(...e.registrations));
    await cdp.send('ServiceWorker.enable');
    await p.evaluate(() => navigator.serviceWorker.ready);
    const msg = JSON.stringify({ title: 'Ann commented on "Camping"', body: 'Tent is in the garage', url: `${U}/notebook/#/w/${ws.id}`, tag: 'famnb-comment' });
    const notes = () => p.evaluate(async () => (await (await navigator.serviceWorker.ready).getNotifications()).map(x => [x.title, x.body, x.tag]));
    let reg = null; let shown = [];
    // The registration events and the worker's start can lag: wait for them, and deliver again if needed.
    for (let i = 0; i < 20 && !shown.length; i++) {
      reg = regs.filter(r => r.scopeURL.startsWith(U) && !r.isDeleted).pop() || null;
      if (reg && i % 4 === 0) await cdp.send('ServiceWorker.deliverPushMessage', { origin: U, registrationId: reg.registrationId, data: msg }).catch(() => {});
      await p.waitForTimeout(500);
      shown = await notes();
    }
    check('the service worker shows the message', !!reg && shown.some(([t, body, tag]) => t === 'Ann commented on "Camping"' && body === 'Tent is in the garage' && tag === 'famnb-comment'));

    await openPrefs(p);
    check('opening Email Alerts again shows it on for this device', await seen(p.getByRole('checkbox', { name: /Also notify me here/, checked: true })));
    await p.getByRole('checkbox', { name: /Also notify me here/ }).click();
    await p.waitForTimeout(800);
    check('turning it off removes the device', wp("echo count(famnb_push_subs(get_user_by('login','organizer')->ID));") === '0' && !(await p.getByRole('button', { name: 'Send a test' }).count()));

    // iPhone Safari outside the Home Screen app: no PushManager there, so it explains what to do.
    const ip = await login('organizer', { ...devices['iPhone 13'] }, () => { delete window.PushManager; });
    await openPrefs(ip, true);
    check('iPhone browser: told to add the app to the Home Screen first', await seen(ip.getByText(/add the app to your Home Screen first/)));
    check('nothing sticks out sideways on a phone', await ip.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));

    // Site switch off: no section.
    wp("update_option('famnb_web_push', '0');");
    await openPrefs(p);
    await seen(p.getByText('Mentions', { exact: false }));
    await p.waitForTimeout(1000);
    check('site switch off: no notifications section', !(await p.getByText('Notifications on this device').count()));
    check('no page errors', errs.length === 0);
    if (errs.length) console.log(errs);
  } finally {
    wp("delete_option('famnb_web_push'); foreach (get_users() as $u) delete_user_meta($u->ID, 'famnb_push_subs');");
    if (ws) wp(`wp_set_current_user(get_user_by('login','organizer')->ID); $r = new WP_REST_Request('DELETE', '/family-notebook/v1/workspaces/${ws.id}'); rest_do_request($r);`);
    await b.close();
  }
  console.log(`${ok.filter(Boolean).length}/${ok.length} passed`);
  process.exit(ok.every(Boolean) ? 0 : 1);
})();
