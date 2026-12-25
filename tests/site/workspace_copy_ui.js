// Duplicate Workspace in the browser (1.3.2, from Professional Notebook): the owner's workspace
// menu offers it, the name starts as "<name> (copy)", Start fresh is on and copying the people
// off, and Duplicate opens the copy with its notes. A user of the workspace doesn't see it.
// node tests/site/workspace_copy_ui.js (CHROMIUM_PATH: a Chromium to use)
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const U = 'http://localhost:8099';
const ROOT = process.env.SITE_ROOT || '/tmp/famnb-site';
const php = (code) => { fs.writeFileSync('/tmp/famnb-copy-ui.php', `<?php $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '${ROOT}/site/wp-load.php'; ${code}`); return execFileSync('php', ['/tmp/famnb-copy-ui.php']).toString().trim(); };
(async () => {
  const b = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const ok = []; const check = (n, c) => { ok.push(!!c); console.log(c ? 'PASS' : 'FAIL', n); };
  const errs = [];
  const seen = (loc) => loc.first().waitFor({ timeout: 15000 }).then(() => true, () => false);
  const login = async (u, viewport) => { const p = await (await b.newContext({ viewport, serviceWorkers: 'block' })).newPage(); p.on('pageerror', e => { if (!/\/wp-includes\/|\/wp-content\/themes\//.test(e.stack || '') && !/^Transition was (aborted|skipped)/.test(e.message)) errs.push(e.message); }); await p.goto(U + '/wp-login.php'); await p.fill('#user_login', u); await p.fill('#user_pass', `${u}-pass-123`); await p.click('#wp-submit'); await p.waitForLoadState('networkidle'); return p; };
  const p = await login('organizer', { width: 1200, height: 900 });
  const nonce = await (await p.goto(U + '/wp-admin/admin-ajax.php?action=rest-nonce')).text();
  const call = (path, method = 'GET', body = null) => p.evaluate(async ([path, method, body, nonce]) => { const r = await fetch('/wp-json/family-notebook/v1' + path, { method, headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: body ? JSON.stringify(body) : undefined }); return r.json(); }, [path, method, body, nonce]);
  const name = 'Camping ' + Date.now();
  const ws = await call('/workspaces/create', 'POST', { name, color: '#0f766e' });
  const made = [ws.id];
  try {
    const folder = await call('/notes/create', 'POST', { workspace_id: ws.id, parent_id: 0, title: 'Gear' });
    await call('/notes/create', 'POST', { workspace_id: ws.id, parent_id: folder.id, title: 'Tent list' });
    await call('/workspaces/' + ws.id + '/users', 'POST', { email: php("echo get_user_by( 'login', 'member' )->user_email;"), role: 'user' });
    await p.goto(`${U}/notebook/#/w/${ws.id}`);
    await p.getByRole('button', { name: 'Workspace actions' }).filter({ visible: true }).first().click();
    await p.getByRole('menuitem', { name: 'Duplicate Workspace' }).click();
    const input = p.getByLabel('Name of the copy');
    check('the sheet opens with "<name> (copy)"', await seen(input) && (await input.inputValue()) === `${name} (copy)`);
    const boxes = p.locator('.fn-duplicate-ws input[type=checkbox]');
    check('Start fresh is on and copying the people is off', (await boxes.nth(0).isChecked()) && !(await boxes.nth(1).isChecked()));
    await p.getByRole('button', { name: 'Duplicate', exact: true }).click();
    await p.waitForFunction((n) => /#\/w\/\d+/.test(location.hash) && !location.hash.startsWith('#/w/' + n), String(ws.id), { timeout: 15000 }).catch(() => {});
    const newId = (/#\/w\/(\d+)/.exec(await p.evaluate(() => location.hash)) || [])[1];
    if (newId) made.push(newId);
    check('Duplicate opens the copy', newId && newId !== String(ws.id) && await seen(p.getByText(`${name} (copy)`)));
    const copied = newId ? await call('/notes?workspace_id=' + newId) : [];
    check('the copy has the folder and note', Array.isArray(copied) && copied.some(n => n.title === 'Gear') && copied.some(n => n.title === 'Tent list'));
    if (!(Array.isArray(copied) && copied.some(n => n.title === 'Tent list'))) console.log(JSON.stringify(copied).slice(0, 300), JSON.stringify(folder).slice(0, 200));
    const m = await login('member', { width: 1200, height: 900 });
    await m.goto(`${U}/notebook/#/w/${ws.id}`);
    await m.getByRole('button', { name: 'Workspace actions' }).filter({ visible: true }).first().click();
    check('a user of the workspace doesn\'t see Duplicate Workspace', await seen(m.getByRole('menuitem', { name: 'Signed-in Devices' })) && (await m.getByRole('menuitem', { name: 'Duplicate Workspace' }).count()) === 0);
    check('no page errors', errs.length === 0); if (errs.length) console.log(errs);
  } finally {
    for (const id of made) await call('/workspaces/' + id, 'DELETE').catch(() => {});
    await b.close();
  }
  console.log(`${ok.filter(Boolean).length}/${ok.length} passed`); process.exitCode = ok.every(Boolean) ? 0 : 1;
})();
