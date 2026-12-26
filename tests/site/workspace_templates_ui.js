// Workspace templates in the browser (1.4.0): Save as Template in the owner's workspace menu,
// then Start from when creating a workspace makes one with the template's notes and colour.
// node tests/site/workspace_templates_ui.js (CHROMIUM_PATH: a Chromium to use; SHOTS: folder for screenshots)
const { chromium } = require('playwright');
const U = 'http://localhost:8099';
const SHOTS = process.env.SHOTS || '';
(async () => {
  const b = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const ok = []; const check = (n, c) => { ok.push(!!c); console.log(c ? 'PASS' : 'FAIL', n); };
  const errs = [];
  const seen = (loc, timeout = 15000) => loc.first().waitFor({ timeout }).then(() => true, () => false);
  const login = async (u, opts) => { const p = await (await b.newContext({ serviceWorkers: 'block', ...opts })).newPage(); p.on('pageerror', e => { if (!/\/wp-includes\/|\/wp-content\/themes\//.test(e.stack || '') && !/^Transition was (aborted|skipped)/.test(e.message)) errs.push(e.message); }); p.on('dialog', d => d.accept()); await p.goto(U + '/wp-login.php'); await p.fill('#user_login', u); await p.fill('#user_pass', `${u}-pass-123`); await p.click('#wp-submit'); await p.waitForLoadState('networkidle'); return p; };
  const p = await login('organizer', { viewport: { width: 1200, height: 900 } });
  const nonce = await (await p.goto(U + '/wp-admin/admin-ajax.php?action=rest-nonce')).text();
  const call = (path, method = 'GET', body = null) => p.evaluate(async ([path, method, body, nonce]) => { const r = await fetch('/wp-json/family-notebook/v1' + path, { method, headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: body ? JSON.stringify(body) : undefined }); return r.json(); }, [path, method, body, nonce]);
  const stamp = Date.now();
  const ws = await call('/workspaces/create', 'POST', { name: 'School year ' + stamp, color: '#7c3aed' });
  const made = [ws.id];
  try {
    const folder = await call('/notes/create', 'POST', { workspace_id: ws.id, parent_id: 0, title: 'Classes' });
    await call('/notes/create', 'POST', { workspace_id: ws.id, parent_id: folder.id, title: 'Supply list' });
    await p.goto(`${U}/notebook/#/w/${ws.id}`);
    await p.getByRole('button', { name: 'Workspace actions' }).filter({ visible: true }).first().click();
    await p.getByRole('menuitem', { name: 'Save as Template' }).click();
    const nameField = p.getByLabel('Template name');
    check('Save as Template opens with the workspace name', await seen(nameField) && (await nameField.inputValue()) === 'School year ' + stamp);
    await nameField.fill('School year template ' + stamp);
    await p.getByLabel('Description (optional)').fill('Classes and supplies');
    if (SHOTS) await p.locator('.fn-save-ws-template').screenshot({ path: SHOTS + '/ws-template-save.png' });
    await p.getByRole('button', { name: 'Save Template' }).click();
    check('it saves', await seen(p.getByText(`Saved "School year template ${stamp}".`)));
    await p.getByRole('button', { name: 'Done' }).click();
    await p.goto(`${U}/notebook/`);
    await p.getByRole('button', { name: 'New Workspace' }).first().click();
    const option = p.getByRole('radio', { name: new RegExp('School year template ' + stamp) });
    check('New Workspace offers it under Start from', await seen(option));
    await option.check();
    check('picking it takes its colour', (await p.locator('#fn-new-ws-color').inputValue()) === '#7c3aed');
    await p.locator('#fn-new-ws-name').fill('Next school year ' + stamp);
    if (SHOTS) await p.locator('.fn-start-from').locator('xpath=ancestor::form[1]').screenshot({ path: SHOTS + '/ws-template-start.png' });
    await p.getByRole('button', { name: 'Create Workspace' }).click();
    const tile = p.getByRole('button', { name: new RegExp('Next school year ' + stamp) });
    check('the new workspace appears', await seen(tile, 45000));
    const list = await call('/workspaces');
    const created = list.find(w => w.name === 'Next school year ' + stamp);
    if (created) made.push(created.id);
    const notes = created ? await call('/notes?workspace_id=' + created.id) : [];
    check('with the template\'s folder and note', notes.some(n => n.title === 'Classes') && notes.some(n => n.title === 'Supply list'));
    const tpl = (await call('/workspace-templates')).find(t => t.name === 'School year template ' + stamp);
    if (tpl) await call('/workspace-templates/' + tpl.id, 'DELETE');
    check('no page errors', errs.length === 0); if (errs.length) console.log(errs);
  } finally {
    for (const id of made) await call('/workspaces/' + id, 'DELETE').catch(() => {});
    await b.close();
  }
  console.log(`${ok.filter(Boolean).length}/${ok.length} passed`); process.exitCode = ok.every(Boolean) ? 0 : 1;
})();
