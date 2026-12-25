// Browser checks for the fixes carried over from Professional Notebook in 1.3.1.
// Run after tests/site/setup-site.sh:  node tests/site/pn_fixes_ui.js
// Env: SITE_ROOT (default /tmp/famnb-site), CHROMIUM_PATH (a Chromium to use).
const { chromium, devices } = require('playwright');
const fs = require('fs');
const path = require('path');

const base = 'http://localhost:8099';
const root = process.env.SITE_ROOT || '/tmp/famnb-site';
const creds = JSON.parse(fs.readFileSync(path.join(root, 'creds.json'), 'utf8'));

let fails = 0;
const check = (name, ok, detail = '') => {
  console.log((ok ? 'PASS ' : 'FAIL ') + name + (ok || !detail ? '' : ' -- ' + detail));
  if (!ok) fails++;
};
const api = async (user, route, init = {}) => {
  const auth = 'Basic ' + Buffer.from(user + ':' + creds[user].app).toString('base64');
  const r = await fetch(base + '/wp-json/family-notebook/v1' + route, {
    ...init, headers: { Authorization: auth, 'Content-Type': 'application/json', ...(init.headers || {}) },
  });
  const body = await r.json().catch(() => null);
  if (!r.ok) throw new Error(`${init.method || 'GET'} ${route}: ${r.status} ${JSON.stringify(body)}`);
  return body;
};
const login = async (page, user) => {
  await page.goto(base + '/wp-login.php?redirect_to=' + encodeURIComponent(base + '/'));
  await page.fill('#user_login', user); await page.fill('#user_pass', user + '-pass-123');
  await page.click('#wp-submit'); await page.waitForLoadState('networkidle');
};

(async () => {
  const browser = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const ws = await api('admin', '/workspaces/create', { method: 'POST', body: JSON.stringify({ name: 'UI fixes ' + Date.now(), color: '#336699' }) });
  const W = Number(ws.id);
  await api('admin', `/workspaces/${W}/users`, { method: 'POST', body: JSON.stringify({ email: 'viewer@example.test', role: 'viewer' }) });
  const folder = await api('admin', '/notes/create', { method: 'POST', body: JSON.stringify({ workspace_id: W, title: 'Home', parent_id: 0 }) });
  const note = await api('admin', '/notes/create', { method: 'POST', body: JSON.stringify({ workspace_id: W, title: 'Day', parent_id: folder.id }) });
  const items = [
    { id: 'i1', text: 'Make beds', category: 'Morning', completed: false },
    { id: 'i2', text: 'Homework', category: 'Afternoon', completed: false },
    { id: 'i3', text: 'Brush teeth', category: 'Evening', completed: false },
    { id: 'i4', text: 'Breakfast', category: 'Morning', completed: false },
  ];
  await api('admin', `/notes/${note.id}`, { method: 'PUT', body: JSON.stringify({ title: 'Day', content: { tabs: [{ id: 't1', title: 'Page 1', blocks: [{ id: 'b1', type: 'checklist', items }] }] } }) });

  // Viewer: categories in written order, boxes that can't be ticked, labelled boxes.
  {
    const ctx = await browser.newContext({ viewport: { width: 1200, height: 900 } });
    const page = await ctx.newPage();
    await login(page, 'viewer');
    await page.goto(`${base}/notebook/#/w/${W}/f/${folder.id}/n/${note.id}`);
    await page.getByText('Make beds').first().waitFor({ timeout: 15000 });
    const order = await page.evaluate(() => {
      const text = document.querySelector('#family-notebook-root').innerText;
      return ['Morning', 'Afternoon', 'Evening'].map((c) => text.indexOf(c));
    });
    check('checklist categories keep the order they were written in', order.every((v) => v >= 0) && order[0] < order[1] && order[1] < order[2], JSON.stringify(order));
    const box = page.getByRole('checkbox', { name: 'Make beds' });
    check('checklist boxes are labelled with their item', await box.count() === 1);
    check('a Viewer sees the boxes disabled', await box.isDisabled());
    const tab = await page.evaluate(() => {
      const b = document.querySelector('.fn-ptab-btn');
      return b ? { role: b.getAttribute('role'), current: b.getAttribute('aria-current') } : null;
    });
    check('page tabs are buttons with aria-current, not tabs without panels', !tab || (tab.role === null && tab.current === 'true'), JSON.stringify(tab));
    await ctx.close();
  }

  // Editor: editing a checklist lists the categories with up and down buttons.
  {
    const ctx = await browser.newContext({ viewport: { width: 1200, height: 900 } });
    const page = await ctx.newPage();
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    await login(page, 'admin');
    await page.goto(`${base}/notebook/#/w/${W}/f/${folder.id}/n/${note.id}`);
    await page.getByRole('button', { name: /^Edit / }).first().click();
    const box = page.locator('.fn-cat-order');
    await box.waitFor({ timeout: 10000 }).catch(() => {});
    check('editing the checklist shows the Category order list', await box.isVisible());
    await box.getByRole('button', { name: 'Move down: Morning' }).click();
    const cats = await box.locator('span').allInnerTexts();
    check('Move down puts Morning after Afternoon', cats.join(',') === 'Afternoon,Morning,Evening', cats.join(','));
    check('no JavaScript errors while editing a block', errors.length === 0, errors.join('; '));
    await ctx.close();
  }

  // Outsider opens an invite link: a Join card, and nothing happens without a tap.
  {
    const code = (await api('admin', '/workspaces')).find((w) => Number(w.id) === W).join_code;
    const ctx = await browser.newContext({ ...devices['iPhone 13'] });
    const page = await ctx.newPage();
    await login(page, 'outsider');
    await page.goto(`${base}/notebook/?famnb_join=${code}`);
    const sheet = page.getByRole('dialog').filter({ hasText: 'Join a Workspace' });
    await sheet.waitFor({ timeout: 15000 }).catch(() => {});
    check('opening an invite link shows the Join card', await sheet.isVisible());
    check('the card has the code filled in', (await page.locator('#fn-join-code').inputValue()) === code);
    const before = (await api('outsider', '/workspaces')).some((w) => Number(w.id) === W);
    check('not a member before tapping Join', !before);
    const fontSize = await page.locator('#fn-join-code').evaluate((el) => getComputedStyle(el).fontSize);
    check('fields are 16 px on a phone (no zoom on iPhone)', fontSize === '16px', fontSize);
    await sheet.getByRole('button', { name: 'Join', exact: true }).click();
    await page.waitForFunction((w) => location.hash.startsWith(`#/w/${w}`), W, { timeout: 15000 }).catch(() => {});
    check('tapping Join opens the workspace', page.url().includes(`#/w/${W}`), page.url());
    check('the code leaves the address bar', !page.url().includes('famnb_join'), page.url());
    const after = (await api('outsider', '/workspaces')).some((w) => Number(w.id) === W);
    check('member after tapping Join', after);
    await page.reload(); await page.waitForLoadState('networkidle');
    check('a reload does not show the card again', !(await page.getByText('Join a Workspace').isVisible().catch(() => false)));
    await ctx.close();
  }

  // The + button stays inside a narrow app column.
  {
    const ctx = await browser.newContext({ viewport: { width: 1400, height: 900 } });
    const page = await ctx.newPage();
    await login(page, 'admin');
    await page.goto(`${base}/notebook/#/w/${W}`);
    await page.addStyleTag({ content: '.fn-app-container { max-width: 700px !important; margin: 0 auto !important; }' });
    await page.setViewportSize({ width: 1401, height: 900 });
    await page.waitForTimeout(600);
    const pos = await page.evaluate(() => {
      const f = document.querySelector('.fn-fab'); const c = document.querySelector('.fn-app-container');
      return f && c ? { fab: f.getBoundingClientRect().right, app: c.getBoundingClientRect().right } : null;
    });
    check('the + button sits inside the app column', !pos || pos.fab <= pos.app + 1, JSON.stringify(pos));
    await ctx.close();
  }

  await browser.close();
  console.log(fails ? `FAILURES ${fails}` : 'ALL PASS');
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
