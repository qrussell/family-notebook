// Checklist to-dos in the browser (1.4.0, from Professional Notebook): an owner gives a checklist
// item a person and a due date with the block's Edit button; that person sees them on the item and in Upcoming
// (marked For you), and ticks it off.
// node tests/site/todos_ui.js (CHROMIUM_PATH: a Chromium to use)
const { chromium } = require('playwright');
const U = 'http://localhost:8099';
(async () => {
  const b = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const ok = []; const check = (n, c) => { ok.push(!!c); console.log(c ? 'PASS' : 'FAIL', n); };
  const errs = [];
  const seen = (loc) => loc.first().waitFor({ timeout: 15000 }).then(() => true, () => false);
  const signIn = async (user, viewport) => {
    const p = await (await b.newContext({ viewport, serviceWorkers: 'block' })).newPage();
    p.on('pageerror', e => { if (!/\/wp-includes\/|\/wp-content\/themes\//.test(e.stack || '')) errs.push(e.message); });
    await p.goto(U + '/wp-login.php?redirect_to=' + encodeURIComponent(U + '/')); await p.fill('#user_login', user); await p.fill('#user_pass', user + '-pass-123'); await p.click('#wp-submit'); await p.waitForLoadState('networkidle');
    const nonce = await (await p.context().request.get(U + '/wp-admin/admin-ajax.php?action=rest-nonce')).text();
    p.api = async (path, data, method) => (await p.context().request.fetch(U + '/wp-json/family-notebook/v1' + path, { method: method || (data ? 'POST' : 'GET'), headers: { 'X-WP-Nonce': nonce }, data })).json();
    return p;
  };
  const o = await signIn('admin', { width: 1200, height: 900 });
  const ws = await o.api('/workspaces/create', { name: 'UI to-dos ' + Date.now(), color: '#0f766e' });
  try {
    await o.api(`/workspaces/${ws.id}/users`, { email: 'member@example.test', role: 'contributor' });
    const f = await o.api('/notes/create', { workspace_id: ws.id, title: 'Home', parent_id: 0 });
    const n = await o.api('/notes/create', { workspace_id: ws.id, title: 'Jobs', parent_id: f.id });
    await o.api(`/notes/${n.id}`, { title: 'Jobs', content: { tabs: [{ id: 't1', title: 'Page 1', blocks: [{ id: 'b1', type: 'checklist', items: [{ id: 'i1', text: 'Clean room', category: '', completed: false }, { id: 'i2', text: 'Feed fish', category: '', completed: false }] }] }] } }, 'PUT');
    const url = `${U}/notebook/#/w/${ws.id}/f/${f.id}/n/${n.id}`;
    await o.goto(url); await o.reload();
    await o.getByRole('button', { name: /^Edit / }).first().click();
    const fields = o.locator('.fn-todo-fields').first();
    await fields.locator('option', { hasText: /member/i }).waitFor({ state: 'attached', timeout: 15000 });
    const who = await fields.locator('option', { hasText: /member/i }).getAttribute('value');
    await fields.locator('select').selectOption(who);
    const day = await o.evaluate(() => { const d = new Date(); d.setDate(d.getDate() + 1); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; });
    await fields.locator('input[type="date"]').fill(day);
    await o.getByRole('button', { name: /Done/ }).first().click();
    check('the item shows its person and due date', await seen(o.locator('.fn-todo-meta', { hasText: 'Due' })) && await o.locator('.fn-todo-meta').count() === 1 && /member/i.test(await o.locator('.fn-todo-meta').innerText()));
    const c = await signIn('member', { width: 390, height: 844 });
    await c.goto(url);
    check('the person sees it on a phone', await seen(c.locator('.fn-todo-meta', { hasText: 'Due' })));
    check('nothing sticks out sideways', await c.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
    await c.getByRole('button', { name: /^Upcoming/ }).first().click();
    check('it is in Upcoming, marked For you', await seen(c.locator('.fn-upcoming-row', { hasText: 'Clean room' }).getByText('For you')));
    await c.keyboard.press('Escape');
    await c.getByRole('checkbox', { name: 'Clean room' }).check();
    let done = false;
    for (let i = 0; i < 20 && !done; i++) { done = (await c.api(`/notes/${n.id}`)).content.tabs[0].blocks[0].items[0].completed; if (!done) await c.waitForTimeout(300); }
    check('they tick it off and it is saved', done);
    check('no page errors', errs.length === 0); if (errs.length) console.log(errs);
  } finally {
    await o.api(`/workspaces/${ws.id}`, null, 'DELETE').catch(() => {});
    await b.close();
  }
  console.log(`${ok.filter(Boolean).length}/${ok.length} passed`); process.exitCode = ok.every(Boolean) ? 0 : 1;
})();
