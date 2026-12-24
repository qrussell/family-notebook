// Password reset in the app and Signed-in Devices, in the browser (1.3.2, from Professional
// Notebook): Forgot Password? on a phone opens the card on the app page, and Signed-in Devices
// in the workspace menu signs the account out on another browser.
// node tests/site/sign_in_ui.js (CHROMIUM_PATH: a Chromium to use)
const { chromium } = require('playwright');
const U = 'http://localhost:8099';
(async () => {
  const b = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const ok = []; const check = (n, c) => { ok.push(!!c); console.log(c ? 'PASS' : 'FAIL', n); };
  const errs = [];
  const seen = (loc) => loc.first().waitFor({ timeout: 15000 }).then(() => true, () => false);
  const ctx = (viewport) => b.newContext({ viewport, serviceWorkers: 'block' });
  const login = async (u, viewport) => { const p = await (await ctx(viewport)).newPage(); p.on('pageerror', e => { if (!/\/wp-includes\/|\/wp-content\/themes\//.test(e.stack || '') && !/^Transition was (aborted|skipped)/.test(e.message)) errs.push(e.message); }); await p.goto(U + '/wp-login.php'); await p.fill('#user_login', u); await p.fill('#user_pass', `${u}-pass-123`); await p.click('#wp-submit'); await p.waitForLoadState('networkidle'); return p; };
  try {
    const v = await (await ctx({ width: 390, height: 844 })).newPage();
    await v.goto(U + '/notebook/');
    await v.getByRole('link', { name: 'Forgot Password?' }).click();
    check('Forgot Password? stays on the app page', await seen(v.locator('#fn-lost-form')) && v.url().includes('/notebook/'));
    check('the card fits a phone', await v.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
    await v.getByRole('link', { name: 'Back to sign in' }).click();
    check('Back to sign in returns to the sign-in form', await seen(v.locator('#loginform')));

    const other = await login('organizer', { width: 1200, height: 900 });
    const p = await login('organizer', { width: 1200, height: 900 });
    const nonce = await (await p.goto(U + '/wp-admin/admin-ajax.php?action=rest-nonce')).text();
    const ws = await p.evaluate(async (nonce) => (await fetch('/wp-json/family-notebook/v1/workspaces/create', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: JSON.stringify({ name: 'UI devices ' + Date.now(), color: '#0f766e' }) })).json(), nonce);
    try {
      await p.goto(`${U}/notebook/#/w/${ws.id}`);
      await p.getByRole('button', { name: 'Workspace actions' }).filter({ visible: true }).first().click();
      await p.getByRole('menuitem', { name: 'Signed-in Devices' }).click();
      check('Signed-in Devices says where else the account is signed in', await seen(p.getByText(/also signed in on \d+ other/)));
      await p.getByRole('button', { name: 'Sign out on other devices' }).click();
      check('Sign out on other devices confirms', await seen(p.getByRole('status').filter({ hasText: 'Signed out on your other devices' })));
      check('the count is now none', await seen(p.getByText('You are not signed in anywhere else.')));
      await other.goto(U + '/notebook/');
      check('the other browser is signed out', await seen(other.locator('#loginform')));
      check('this browser is still signed in', (await p.evaluate(async (nonce) => (await fetch('/wp-json/family-notebook/v1/me/sessions', { headers: { 'X-WP-Nonce': nonce } })).status, nonce)) === 200);
    } finally {
      await p.evaluate(async ([id, nonce]) => fetch('/wp-json/family-notebook/v1/workspaces/' + id, { method: 'DELETE', headers: { 'X-WP-Nonce': nonce } }), [ws.id, nonce]).catch(() => {});
    }
    check('no page errors', errs.length === 0); if (errs.length) console.log(errs);
  } finally {
    await b.close();
  }
  console.log(`${ok.filter(Boolean).length}/${ok.length} passed`); process.exitCode = ok.every(Boolean) ? 0 : 1;
})();
