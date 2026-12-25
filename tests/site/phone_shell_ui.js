// Phone-first shell (1.3.2, adapted from Professional Notebook): on a phone, the bottom tab bar
// (Home, Search, Upcoming, Me) replaces the app bar's Search and Upcoming buttons and hides
// while typing; the workspace home shows Coming up and Recently changed; Me holds the account
// things. On a laptop, Switch Workspace lists your other workspaces.
// node tests/site/phone_shell_ui.js (CHROMIUM_PATH: a Chromium to use)
const { chromium } = require('playwright');
const U = 'http://localhost:8099';
(async () => {
  const b = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const ok = []; const check = (n, c) => { ok.push(!!c); console.log(c ? 'PASS' : 'FAIL', n); };
  const errs = [];
  const seen = (loc) => loc.first().waitFor({ timeout: 15000 }).then(() => true, () => false);
  const p = await (await b.newContext({ viewport: { width: 390, height: 844 }, serviceWorkers: 'block' })).newPage();
  p.on('pageerror', e => { if (!/\/wp-includes\/|\/wp-content\/themes\//.test(e.stack || '') && !/^Transition was (aborted|skipped)/.test(e.message)) errs.push(e.message); });
  await p.goto(U + '/wp-login.php'); await p.fill('#user_login', 'member'); await p.fill('#user_pass', 'member-pass-123'); await p.click('#wp-submit'); await p.waitForLoadState('networkidle');
  const nonce = await (await p.goto(U + '/wp-admin/admin-ajax.php?action=rest-nonce')).text();
  const api = (path, data, method) => p.evaluate(async ([path, data, method, nonce]) => (await fetch('/wp-json/family-notebook/v1' + path, { method: method || (data ? 'POST' : 'GET'), headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: data ? JSON.stringify(data) : undefined })).json(), [path, data, method, nonce]);
  const stamp = Date.now();
  const ws = await api('/workspaces/create', { name: 'Shell ' + stamp, color: '#0f766e' });
  const ws2 = await api('/workspaces/create', { name: 'Other ' + stamp, color: '#7c3aed' });
  try {
    const f = await api('/notes/create', { workspace_id: ws.id, title: 'Errands', parent_id: 0 });
    const n = await api('/notes/create', { workspace_id: ws.id, title: 'Weekend jobs', parent_id: f.id });
    const day = await p.evaluate(() => { const d = new Date(); d.setDate(d.getDate() + 2); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; });
    await api(`/notes/${n.id}`, { title: 'Weekend jobs', content: { tabs: [{ id: 't1', title: 'Page 1', blocks: [{ id: 'b1', type: 'checklist', items: [{ id: 'i1', text: 'Mow the lawn', category: '', completed: false, due: day }] }] }] } }, 'PUT');
    const list = await api(`/notes?workspace_id=${ws.id}`);
    check('notes say when they last changed', list.every(x => typeof x.modified === 'number' && x.modified > 0));

    await p.goto(`${U}/notebook/#/w/${ws.id}`);
    const tabs = p.locator('nav.fn-tabs');
    check('a phone gets the tab bar with Home, Search, Upcoming and Me', await seen(tabs) && await tabs.locator('.fn-tab').count() === 4);
    check('Home is the current tab on the workspace home', await tabs.getByRole('button', { name: 'Home', exact: true }).getAttribute('aria-current') === 'page');
    check('the app bar no longer repeats Search and Upcoming', await p.locator('.fn-appbar .fn-upcoming-btn').count() === 0 && await p.locator('.fn-appbar').getByRole('button', { name: /^Search/ }).count() === 0);
    const home = p.locator('.fn-home-summary');
    check('the workspace home shows Coming up', await seen(home.locator('.fn-home-card', { hasText: 'Coming up' }).getByText('Mow the lawn')));
    check('and Recently changed', await seen(home.locator('.fn-home-card', { hasText: 'Recently changed' }).getByText('Weekend jobs')));
    const fab = await p.locator('.fn-fab').boundingBox(); const bar = await tabs.boundingBox();
    check('the + button sits above the tab bar', fab && bar && fab.y + fab.height <= bar.y + 1);
    check('nothing sticks out sideways', await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));

    await home.getByText('Weekend jobs').click();
    check('a recently changed note opens', await seen(p.locator('.fn-appbar h2', { hasText: 'Weekend jobs' })));
    await tabs.getByRole('button', { name: 'Home', exact: true }).click();
    check('Home goes back to the workspace home', await seen(p.locator('.fn-home-summary')) && !/\/n\//.test(p.url()));

    await tabs.getByRole('button', { name: 'Search', exact: true }).click();
    const search = p.locator('.fn-sheet input').first();
    check('Search opens search', await seen(search));
    await search.focus();
    check('the tab bar hides while typing', await p.waitForFunction(() => { const t = document.querySelector('nav.fn-tabs'); return t && getComputedStyle(t).display === 'none'; }, null, { timeout: 5000 }).then(() => true, () => false));
    await p.keyboard.press('Escape');
    await tabs.getByRole('button', { name: /^Upcoming/ }).click();
    check('Upcoming opens the upcoming dates', await seen(p.locator('.fn-upcoming-row', { hasText: 'Mow the lawn' })));
    await p.keyboard.press('Escape');

    await tabs.getByRole('button', { name: 'Me', exact: true }).click();
    const me = p.locator('.fn-sheet', { hasText: 'Signed-in Devices' });
    check('Me shows who is signed in', await seen(me.locator('.fn-me-who', { hasText: 'member' })));
    check('with Sign out', await me.getByRole('button', { name: 'Sign out' }).count() === 1);
    await me.getByRole('button', { name: 'Signed-in Devices' }).click();
    check('Signed-in Devices opens from Me', await seen(p.getByRole('button', { name: 'Sign out on other devices' }).or(p.getByText('You are not signed in anywhere else.'))));
    await p.keyboard.press('Escape');
    await tabs.getByRole('button', { name: 'Me', exact: true }).click();
    await p.locator('.fn-sheet').getByRole('button', { name: 'All workspaces' }).click();
    check('All workspaces goes to the list, without the tab bar', await seen(p.locator('.fn-ws-grid')) && await p.locator('nav.fn-tabs').count() === 0);

    await p.setViewportSize({ width: 1200, height: 900 });
    await p.goto(`${U}/notebook/#/w/${ws.id}`); await p.reload();
    await seen(p.locator('.fn-appbar'));
    check('a laptop has no tab bar', await p.locator('nav.fn-tabs').count() === 0);
    await p.getByRole('button', { name: 'Switch Workspace' }).click();
    await p.getByRole('menuitem', { name: 'Other ' + stamp }).click();
    check('Switch Workspace lists the other workspaces and opens one', await seen(p.locator('.fn-appbar h2', { hasText: 'Other ' + stamp })) && p.url().includes(`#/w/${ws2.id}`));
    check('no page errors', errs.length === 0); if (errs.length) console.log(errs);
  } finally {
    await api(`/workspaces/${ws.id}`, null, 'DELETE').catch(() => {});
    await api(`/workspaces/${ws2.id}`, null, 'DELETE').catch(() => {});
    await b.close();
  }
  console.log(`${ok.filter(Boolean).length}/${ok.length} passed`); process.exitCode = ok.every(Boolean) ? 0 : 1;
})();
