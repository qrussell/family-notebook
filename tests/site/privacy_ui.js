// Your Data in the browser (1.3.2, from Professional Notebook): the workspace menu opens it,
// Download my data saves a zip, Delete my account asks first and then emails the link, and the
// phone's Me tab has it too. Uses the organizer; the delete link is never opened and is removed.
// node tests/site/privacy_ui.js (CHROMIUM_PATH: a Chromium to use; SITE_ROOT: the test site)
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const U = 'http://localhost:8099';
const ROOT = process.env.SITE_ROOT || '/tmp/famnb-site';
const php = (code) => { fs.writeFileSync('/tmp/famnb-privacy-ui.php', `<?php $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '${ROOT}/site/wp-load.php'; ${code}`); return execFileSync('php', ['/tmp/famnb-privacy-ui.php']).toString().trim(); };
(async () => {
  const b = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const ok = []; const check = (n, c) => { ok.push(!!c); console.log(c ? 'PASS' : 'FAIL', n); };
  const errs = [];
  const seen = (loc) => loc.first().waitFor({ timeout: 15000 }).then(() => true, () => false);
  const login = async (u, viewport) => { const p = await (await b.newContext({ viewport, serviceWorkers: 'block', acceptDownloads: true })).newPage(); p.on('pageerror', e => { if (!/\/wp-includes\/|\/wp-content\/themes\//.test(e.stack || '') && !/^Transition was (aborted|skipped)/.test(e.message)) errs.push(e.message); }); await p.goto(U + '/wp-login.php'); await p.fill('#user_login', u); await p.fill('#user_pass', `${u}-pass-123`); await p.click('#wp-submit'); await p.waitForLoadState('networkidle'); return p; };
  php(`global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%famnb_rl_%'");`);
  const p = await login('organizer', { width: 1200, height: 900 });
  const nonce = await (await p.goto(U + '/wp-admin/admin-ajax.php?action=rest-nonce')).text();
  const ws = await p.evaluate(async (nonce) => (await fetch('/wp-json/family-notebook/v1/workspaces/create', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: JSON.stringify({ name: 'UI data ' + Date.now(), color: '#0f766e' }) })).json(), nonce);
  const uid = php("echo get_user_by( 'login', 'organizer' )->ID;");
  try {
    await p.goto(`${U}/notebook/#/w/${ws.id}`);
    await p.getByRole('button', { name: 'Workspace actions' }).filter({ visible: true }).first().click();
    await p.getByRole('menuitem', { name: 'Your Data' }).click();
    check('Your Data opens from the workspace menu', await seen(p.getByRole('button', { name: 'Download my data' })));
    const [dl] = await Promise.all([p.waitForEvent('download', { timeout: 20000 }), p.getByRole('button', { name: 'Download my data' }).click()]);
    const file = await dl.path();
    const head = fs.readFileSync(file).subarray(0, 2).toString();
    check('Download my data saves a zip named for today', /^my-notebook-data-\d{4}-\d\d-\d\d\.zip$/.test(dl.suggestedFilename()) && head === 'PK');
    await p.getByRole('button', { name: 'Delete my account' }).click();
    check('Delete my account asks first and names the workspace that would go', await seen(p.getByText(ws.name || 'UI data')) && await seen(p.getByRole('button', { name: 'Email me the link' })));
    await p.getByRole('button', { name: 'Cancel' }).click();
    check('Cancel goes back', await seen(p.getByRole('button', { name: 'Delete my account' })));
    await p.getByRole('button', { name: 'Delete my account' }).click();
    await p.getByRole('button', { name: 'Email me the link' }).click();
    check('Email me the link says where the link went', await seen(p.getByRole('status').filter({ hasText: /We sent a link to .+ within 24 hours/ })));
    check('the account is still there', php(`echo get_userdata( ${uid} ) ? 'yes' : 'no';`) === 'yes');

    const phone = await login('organizer', { width: 390, height: 844 });
    await phone.goto(`${U}/notebook/#/w/${ws.id}`);
    await phone.getByRole('button', { name: 'Me', exact: true }).click();
    await phone.getByRole('button', { name: 'Your Data' }).click();
    check('the phone Me tab opens Your Data', await seen(phone.getByRole('button', { name: 'Download my data' })));
    check('it fits a phone', await phone.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
    const anon = await (await b.newContext({ viewport: { width: 390, height: 844 } })).newPage();
    await anon.goto(U + '/notebook/?famnb_delete=' + 'b'.repeat(64));
    check('a wrong delete link shows a card that fits a phone', await seen(anon.getByText('This link has expired or was already used.')) && await anon.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
    check('no page errors', errs.length === 0); if (errs.length) console.log(errs);
  } finally {
    php(`delete_user_meta( ${uid}, 'famnb_delete_token' ); global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%famnb_rl_%'");`);
    await p.evaluate(async ([id, nonce]) => fetch('/wp-json/family-notebook/v1/workspaces/' + id, { method: 'DELETE', headers: { 'X-WP-Nonce': nonce } }), [ws.id, nonce]).catch(() => {});
    await b.close();
  }
  console.log(`${ok.filter(Boolean).length}/${ok.length} passed`); process.exitCode = ok.every(Boolean) ? 0 : 1;
})();
