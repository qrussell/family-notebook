// Trash and note history in the browser (from Professional Notebook): delete a note, restore it from Trash in the
// workspace menu; restore an earlier version from History; delete a workspace and bring it back
// from Recently deleted under the workspace list.
// node tests/site/trash_ui.js (CHROMIUM_PATH: a Chromium to use)
const { chromium } = require('playwright');
const U = 'http://localhost:8099';
(async () => {
  const b = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const ok = []; const check = (n, c) => { ok.push(!!c); console.log(c ? 'PASS' : 'FAIL', n); };
  const errs = [];
  const login = async (u) => { const p = await (await b.newContext({ viewport: { width: 1200, height: 900 }, serviceWorkers: 'block' })).newPage(); p.on('pageerror', e => { if (!/\/wp-includes\/|\/wp-content\/themes\//.test(e.stack || '') && !/^Transition was (aborted|skipped)/.test(e.message)) errs.push(e.message); }); p.on('dialog', d => d.accept()); await p.goto(U + '/wp-login.php'); await p.fill('#user_login', u); await p.fill('#user_pass', `${u}-pass-123`); await p.click('#wp-submit'); await p.waitForLoadState('networkidle'); return p; };
  const p = await login('member');
  const nonce = await (await p.goto(U + '/wp-admin/admin-ajax.php?action=rest-nonce')).text();
  const api = (path, data, method) => p.evaluate(async ([path, data, method, nonce]) => (await fetch('/wp-json/family-notebook/v1' + path, { method: method || (data ? 'POST' : 'GET'), headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: data ? JSON.stringify(data) : undefined })).json(), [path, data, method, nonce]);
  const body = (t) => ({ tabs: [{ id: 't1', title: 'Main', blocks: [{ id: 'b1', type: 'rich-text', content: `<p>${t}</p>` }] }] });
  const WSN = 'UI trash ' + Date.now();
  const ws = await api('/workspaces/create', { name: WSN, color: '#0f766e' });
  const f = await api('/notes/create', { workspace_id: ws.id, title: 'Work', parent_id: 0 });
  const n = await api('/notes/create', { workspace_id: ws.id, title: 'Doomed note', parent_id: f.id });
  const h = await api('/notes/create', { workspace_id: ws.id, title: 'Story', parent_id: f.id });
  await api(`/notes/${h.id}`, { content: body('Old words here') }, 'PUT');
  await api(`/notes/${h.id}`, { content: body('New words now') }, 'PUT');

  const menu = async (label, item) => { await p.getByRole('button', { name: label }).filter({ visible: true }).first().click(); await p.getByRole('menuitem', { name: item }).click(); };
  await p.goto('about:blank'); await p.goto(`${U}/notebook/#/w/${ws.id}/f/${f.id}`);
  const row = p.locator('.fn-row', { hasText: 'Doomed note' });
  await row.waitFor({ timeout: 30000 });
  await row.getByRole('button', { name: 'Note actions' }).click();
  await p.getByRole('menuitem', { name: 'Delete Note' }).click();
  await row.waitFor({ state: 'detached', timeout: 15000 }).catch(() => {});
  check('Delete Note takes it off the list', await row.count() === 0);
  await menu('Workspace actions', 'Trash');
  const sheet = p.locator('.fn-trash');
  await sheet.locator('.fn-trash-row', { hasText: 'Doomed note' }).waitFor({ timeout: 15000 });
  check('Trash in the workspace menu lists it, with who deleted it', await sheet.locator('.fn-trash-row', { hasText: 'Doomed note' }).innerText().then(t => /Deleted by/.test(t)));
  check('the owner of the workspace sees Empty trash', await sheet.getByRole('button', { name: 'Empty trash' }).isVisible());
  await sheet.locator('.fn-trash-row', { hasText: 'Doomed note' }).getByRole('button', { name: 'Restore' }).click();
  await sheet.getByText('The trash is empty.').waitFor({ timeout: 15000 });
  await sheet.getByRole('button', { name: 'Close' }).click();
  await row.waitFor({ timeout: 15000 }).catch(() => {});
  check('Restore puts the note back in the list', await row.count() === 1);

  // History
  const story = p.locator('.fn-row', { hasText: 'Story' });
  await story.getByRole('button', { name: 'Note actions' }).click();
  await p.getByRole('menuitem', { name: 'History' }).click();
  const hs = p.locator('.fn-history');
  await hs.locator('.fn-history-btn').first().waitFor({ timeout: 15000 });
  check('History lists earlier versions', await hs.locator('.fn-history-btn').count() >= 1);
  await hs.locator('.fn-history-btn').last().click();
  await hs.locator('.fn-history-page').first().waitFor({ timeout: 15000 });
  check('a version shows its text', /Old words here/.test(await hs.locator('.fn-history-page').first().innerText()));
  await hs.getByRole('button', { name: 'Restore this version' }).click();
  await hs.waitFor({ state: 'detached', timeout: 15000 });
  await story.click();
  await p.getByText('Old words here').first().waitFor({ timeout: 30000 }).catch(() => {});
  check('Restore this version brings the old text back in the note', await p.getByText('Old words here').count() > 0);

  // Workspaces
  await p.goto('about:blank'); await p.goto(`${U}/notebook/#/w/${ws.id}`);
  await p.getByRole('button', { name: 'Workspace actions' }).first().waitFor({ timeout: 30000 });
  await menu('Workspace actions', 'Delete Workspace');
  const recent = p.locator('.fn-recent');
  await recent.waitFor({ timeout: 30000 }).catch(() => {});
  check('a deleted workspace shows under Recently deleted', await recent.locator('.fn-trash-row', { hasText: WSN }).count() === 1);
  check('and not among the workspaces', await p.locator('.fn-ws-tile', { hasText: WSN }).count() === 0);
  await recent.locator('.fn-trash-row', { hasText: WSN }).getByRole('button', { name: 'Restore' }).click();
  await p.locator('.fn-ws-tile', { hasText: WSN }).waitFor({ timeout: 30000 }).catch(() => {});
  await p.waitForLoadState('networkidle');
  check('Restore brings it back among the workspaces', await p.locator('.fn-ws-tile', { hasText: WSN }).count() === 1);
  const back = await api(`/notes?workspace_id=${ws.id}`);
  const names = Array.isArray(back) ? back.map(x => x.title) : [];
  check('with its notes', ['Work', 'Doomed note', 'Story'].every(t => names.includes(t)));
  check('no page errors', errs.length === 0); if (errs.length) console.log(errs);
  await api(`/workspaces/${ws.id}`, null, 'DELETE'); await api(`/trash/workspaces/${ws.id}`, null, 'DELETE');
  console.log(`${ok.filter(Boolean).length}/${ok.length} passed`); process.exitCode = ok.every(Boolean) ? 0 : 1; await b.close();
})();
