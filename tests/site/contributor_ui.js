// Browser checks for the Contributor role (1.4.0).
// Run after tests/site/setup-site.sh:  node tests/site/contributor_ui.js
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
  const ws = await api('admin', '/workspaces/create', { method: 'POST', body: JSON.stringify({ name: 'UI contributor ' + Date.now(), color: '#336699' }) });
  const W = Number(ws.id);
  try {
    await api('admin', `/workspaces/${W}/users`, { method: 'POST', body: JSON.stringify({ email: 'member@example.test', role: 'contributor' }) });
    const folder = await api('admin', '/notes/create', { method: 'POST', body: JSON.stringify({ workspace_id: W, title: 'Home', parent_id: 0 }) });
    const note = await api('admin', '/notes/create', { method: 'POST', body: JSON.stringify({ workspace_id: W, title: 'Jobs', parent_id: folder.id }) });
    const items = [{ id: 'i1', text: 'Walk the dog', category: '', completed: false }, { id: 'i2', text: 'Water plants', category: '', completed: false }];
    await api('admin', `/notes/${note.id}`, { method: 'PUT', body: JSON.stringify({ title: 'Jobs', content: { tabs: [{ id: 't1', title: 'Page 1', blocks: [{ id: 'b1', type: 'checklist', items }] }] } }) });

    const ctx = await browser.newContext({ viewport: { width: 1200, height: 900 } });
    const page = await ctx.newPage();
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    await login(page, 'member');
    await page.goto(`${base}/notebook/#/w/${W}/f/${folder.id}/n/${note.id}`);
    await page.getByText('Walk the dog').first().waitFor({ timeout: 15000 });
    const box = page.getByRole('checkbox', { name: 'Walk the dog' });
    check('a Contributor sees the boxes enabled', !(await box.isDisabled()));
    check('a Contributor gets no block tools or Add Block', await page.locator('.fn-block-tools, .fn-insert-block, .fn-add-block-bar').count() === 0);
    check('and no + button to add notes', await page.locator('.fn-fab').count() === 0);
    await box.click();
    let saved = false;
    for (let i = 0; i < 20 && !saved; i++) {
      await page.waitForTimeout(300);
      const n = await api('admin', `/notes/${note.id}`);
      saved = n.content.tabs[0].blocks[0].items[0].completed === true;
    }
    check('ticking a box saves it', saved);
    await page.reload();
    await page.getByText('Walk the dog').first().waitFor({ timeout: 15000 });
    check('the tick is still there after a reload', await page.getByRole('checkbox', { name: 'Walk the dog' }).isChecked());
    await page.goto(`${base}/notebook/`);
    await page.getByText(ws.name).first().waitFor({ timeout: 15000 }).catch(() => {});
    check('the workspace list shows the Contributor role', (await page.locator('#family-notebook-root').innerText()).includes('Contributor'));
    check('no page errors', errors.length === 0, errors.join(' | '));
    await ctx.close();
  } finally {
    await browser.close();
  }
  console.log(fails ? `FAILURES ${fails}` : 'ALL PASS');
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
