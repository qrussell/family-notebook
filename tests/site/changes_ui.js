// Light change check in the browser (1.4.0): an open note asks only "what changed?" every 15 s and
// downloads itself again only when someone else saved it; new comments and new notes from others
// show up without reloading. node tests/site/changes_ui.js (CHROMIUM_PATH: a Chromium to use)
const { chromium } = require('playwright');
const U = 'http://localhost:8099';
(async () => {
  const b = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const ok = []; const check = (n, c) => { ok.push(!!c); console.log(c ? 'PASS' : 'FAIL', n); };
  const errs = [];
  const seen = (loc, timeout = 15000) => loc.first().waitFor({ timeout }).then(() => true, () => false);
  const login = async (u, opts) => { const p = await (await b.newContext({ serviceWorkers: 'block', ...opts })).newPage(); p.on('pageerror', e => { if (!/\/wp-includes\/|\/wp-content\/themes\//.test(e.stack || '') && !/^Transition was (aborted|skipped)/.test(e.message)) errs.push(e.message); }); await p.goto(U + '/wp-login.php'); await p.fill('#user_login', u); await p.fill('#user_pass', `${u}-pass-123`); await p.click('#wp-submit'); await p.waitForLoadState('networkidle'); return p; };
  const o = await login('organizer', { viewport: { width: 1200, height: 900 } });
  const nonce = await (await o.goto(U + '/wp-admin/admin-ajax.php?action=rest-nonce')).text();
  const call = (path, method = 'GET', body = null) => o.evaluate(async ([path, method, body, nonce]) => { const r = await fetch('/wp-json/family-notebook/v1' + path, { method, headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: body ? JSON.stringify(body) : undefined }); return r.json(); }, [path, method, body, nonce]);
  const ws = await call('/workspaces/create', 'POST', { name: 'Changes UI ' + Date.now(), color: '#0f766e' });
  const content = (text) => ({ tabs: [{ id: 't1', title: 'Main', blocks: [{ id: 'b1', type: 'rich-text', content: `<p>${text}</p>` }] }] });
  try {
    await call(`/workspaces/${ws.id}/users`, 'POST', { email: 'member@example.test', role: 'user' });
    const folder = await call('/notes/create', 'POST', { workspace_id: ws.id, parent_id: 0, title: 'House' });
    const note = await call('/notes/create', 'POST', { workspace_id: ws.id, parent_id: folder.id, title: 'Plans' });
    await call('/notes/' + note.id, 'PUT', { title: 'Plans', content: content('First version') });
    const m = await login('member', { viewport: { width: 1200, height: 900 } });
    const reqs = [];
    m.on('request', r => { const u = r.url(); if (r.method() === 'GET' && /family-notebook\/v1\//.test(decodeURIComponent(u))) reqs.push(decodeURIComponent(u)); });
    await m.goto(`${U}/notebook/#/w/${ws.id}/f/${folder.id}/n/${note.id}`);
    check('the note opens', await seen(m.getByText('First version')));
    const noteGets = () => reqs.filter(u => new RegExp(`/notes/${note.id}(\\?|$)`).test(u)).length;
    const before = noteGets();
    await m.waitForTimeout(17000);
    check('with no change, the note is not downloaded again; only the small check runs', noteGets() === before && reqs.some(u => u.includes(`/workspaces/${ws.id}/changes?since=`)));
    await call('/notes/' + note.id, 'PUT', { title: 'Plans', content: content('Second version from the organizer') });
    check('someone else\'s save shows up within the check interval', await seen(m.getByText('Second version from the organizer'), 25000));
    check('downloading the note once for it', noteGets() === before + 1);
    await call(`/notes/${note.id}/comments`, 'POST', { content: 'Looks good to me', page_id: 't1' });
    check('a new comment from someone else shows up', await seen(m.getByText('Looks good to me'), 25000));
    await m.goto(`${U}/notebook/#/w/${ws.id}/f/${folder.id}`);
    await seen(m.getByText('Plans'));
    await call('/notes/create', 'POST', { workspace_id: ws.id, parent_id: folder.id, title: 'Garden ideas' });
    check('a note someone else adds appears in the folder', await seen(m.getByText('Garden ideas'), 25000));
    const changes = reqs.filter(u => u.includes('/changes')).length;
    check('about one check per 15 seconds', changes >= 3 && changes <= 12);
    check('no page errors', errs.length === 0); if (errs.length) console.log(errs);
  } finally {
    await call('/workspaces/' + ws.id, 'DELETE').catch(() => {});
    await b.close();
  }
  console.log(`${ok.filter(Boolean).length}/${ok.length} passed`); process.exitCode = ok.every(Boolean) ? 0 : 1;
})();
