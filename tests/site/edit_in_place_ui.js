// Edit notes in place (1.4.0): no Edit Layout mode. People who may edit get each block's tools
// (Edit / Done, move up and down, delete) and a + to add a block where they want it; the title is
// renamed where it is; every change saves by itself, also when leaving the note right away.
// Viewers and Contributors get none of it. node tests/site/edit_in_place_ui.js (CHROMIUM_PATH; SHOTS)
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
  const ws = await call('/workspaces/create', 'POST', { name: 'Edit in place ' + Date.now(), color: '#0f766e' });
  const until = async (fn, ms = 8000) => { const end = Date.now() + ms; for (;;) { const v = await fn(); if (v || Date.now() > end) return v; await new Promise(r => setTimeout(r, 400)); } };
  try {
    await call(`/workspaces/${ws.id}/users`, 'POST', { email: 'viewer@example.test', role: 'viewer' });
    const folder = await call('/notes/create', 'POST', { workspace_id: ws.id, parent_id: 0, title: 'Home' });
    const note = await call('/notes/create', 'POST', { workspace_id: ws.id, parent_id: folder.id, title: 'Groceries' });
    await call('/notes/' + note.id, 'PUT', { title: 'Groceries', content: { tabs: [{ id: 't1', title: 'Main', blocks: [
      { id: 'b1', type: 'checklist', items: [{ id: 1, text: 'Milk', category: '', completed: false }] },
      { id: 'b2', type: 'rich-text', content: '<p>Remember the coupons</p>' }] }] } });
    const blocks = async () => (await call('/notes/' + note.id)).content.tabs[0].blocks;
    await p.goto(`${U}/notebook/#/w/${ws.id}/f/${folder.id}/n/${note.id}`);
    check('the note opens with no Edit Layout button', await seen(p.getByText('Milk')) && (await p.getByRole('button', { name: /Edit Layout/ }).count()) === 0);
    await p.getByRole('button', { name: 'Edit Checklist' }).click();
    check('Edit on a block opens just that block, with Done', await seen(p.getByRole('button', { name: /Done/ })) && (await p.locator('.fn-block-shell.is-editing').count()) === 1);
    await p.getByRole('button', { name: '+ Add Item' }).click();
    await p.locator('.fn-block-shell.is-editing input[type=text]').last().fill('Bread');
    if (SHOTS) await p.locator('.fn-print-zone').screenshot({ path: SHOTS + '/edit-in-place-desktop.png' });
    check('typing saves by itself after a pause', await until(async () => JSON.stringify(await blocks()).includes('Bread')));
    if (!JSON.stringify(await blocks()).includes('Bread')) console.log(JSON.stringify(await blocks()).slice(0, 400), await p.evaluate(() => document.activeElement && document.activeElement.outerHTML.slice(0, 200)));
    await p.getByRole('button', { name: /Done/ }).click();
    check('Done shows the block as it reads again', await seen(p.getByRole('button', { name: 'Edit Checklist' })) && (await p.locator('.fn-block-shell.is-editing').count()) === 0);

    const title = p.getByLabel('Note title');
    await title.fill('Weekly groceries'); await title.press('Enter');
    check('the title is renamed where it is, and saved', await until(async () => (await call('/notes/' + note.id)).title === 'Weekly groceries'));
    check('the folder list shows the new name', await seen(p.getByText('Weekly groceries')));

    await p.locator('.fn-block-shell').first().hover();
    await p.getByRole('button', { name: 'Add a block above Checklist' }).click();
    await p.getByRole('button', { name: /Dates/ }).last().click();
    check('+ above a block adds the new block there, saved, and opens it for editing', await until(async () => (await blocks()).map(x => x.type).join() === 'dates,checklist,rich-text') && (await p.locator('.fn-block-shell.is-editing').count()) === 1);
    await p.getByRole('button', { name: /Done/ }).click();
    await p.getByRole('button', { name: 'Move Dates down' }).click();
    check('moving a block saves', await until(async () => (await blocks()).map(x => x.type).join() === 'checklist,dates,rich-text'));
    await p.getByRole('button', { name: 'Delete Dates' }).click();
    check('deleting a block (after asking) saves', await until(async () => (await blocks()).map(x => x.type).join() === 'checklist,rich-text'));

    await p.getByRole('button', { name: 'Edit Checklist' }).click();
    await p.getByRole('button', { name: '+ Add Item' }).click();
    await p.locator('.fn-block-shell.is-editing input[type=text]').last().fill('Eggs');
    await p.getByRole('button', { name: /Back|Home/ }).filter({ visible: true }).first().click();
    check('leaving the note right after typing still saves it', await until(async () => JSON.stringify(await blocks()).includes('Eggs')));

    await p.goto(`${U}/notebook/#/w/${ws.id}/f/${folder.id}/n/${note.id}`);
    await seen(p.getByText('Milk'));
    await p.getByRole('button', { name: '+ Add Block' }).click();
    await p.getByRole('button', { name: /Table/ }).last().click();
    check('+ Add Block at the end adds the block last', await until(async () => (await blocks()).map(x => x.type).join() === 'checklist,rich-text,table'));
    await p.getByRole('button', { name: /Done/ }).click().catch(() => {});

    const v = await login('viewer', { viewport: { width: 1200, height: 900 } });
    await v.goto(`${U}/notebook/#/w/${ws.id}/f/${folder.id}/n/${note.id}`);
    check('a Viewer gets no block tools, + or title field', await seen(v.getByText('Milk')) && (await v.locator('.fn-block-tools, .fn-insert-block, .fn-add-block-open').count()) === 0 && (await v.getByLabel('Note title').count()) === 0);

    const m = await login('organizer', { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
    await m.goto(`${U}/notebook/#/w/${ws.id}/f/${folder.id}/n/${note.id}`);
    await seen(m.getByText('Milk'));
    const tools = m.locator('.fn-block-tools').first();
    check('on a phone the block tools show without hovering', await tools.isVisible() && Number(await tools.evaluate(el => getComputedStyle(el).opacity)) === 1);
    await m.getByRole('button', { name: 'Edit Checklist' }).tap();
    check('and Edit works there', await seen(m.getByRole('button', { name: /Done/ })));
    if (SHOTS) await m.screenshot({ path: SHOTS + '/edit-in-place-phone.png' });
    check('no sideways scrolling on the phone', await m.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
    check('no page errors', errs.length === 0); if (errs.length) console.log(errs);
  } finally {
    await call('/workspaces/' + ws.id, 'DELETE').catch(() => {});
    await b.close();
  }
  console.log(`${ok.filter(Boolean).length}/${ok.length} passed`); process.exitCode = ok.every(Boolean) ? 0 : 1;
})();
