// Accessibility checks (1.3.2, from Professional Notebook !70): axe-core (WCAG 2.1 A and AA rules)
// on the app's main screens: the sign-in and forgot-password cards, the workspace list, a
// workspace, a note with its blocks, a block being edited and Add Block, the main sheets, and the phone
// layout with its tab bar and Me sheet. Fails on any serious or critical issue; moderate and minor
// ones are listed. Only the app is checked (#family-notebook-root and its sheets), not the theme.
// axe-core comes from AXE_PATH, else Node's search path (CI installs it next to Playwright), else
// the repo's node_modules (a dev dependency of wp-scripts).
// node tests/site/a11y_ui.js (CHROMIUM_PATH: a Chromium to use)
const { chromium } = require('playwright');
const fs = require('fs'); const path = require('path');
const U = 'http://localhost:8099';
const axePath = process.env.AXE_PATH || (() => { for (const paths of [undefined, [path.join(__dirname, '..', '..')]]) { try { return require.resolve('axe-core/axe.min.js', paths ? { paths } : undefined); } catch (e) { /* next */ } } return path.join(__dirname, '..', '..', 'node_modules', 'axe-core', 'axe.min.js'); })();
const AXE = fs.readFileSync(axePath, 'utf8');
(async () => {
  const b = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const ok = []; const check = (n, c, info) => { ok.push(!!c); console.log(c ? 'PASS' : 'FAIL', n); if (!c && info) console.log(info); };
  const minor = [];
  const login = async (u, viewport) => { const p = await (await b.newContext({ viewport: viewport || { width: 1280, height: 900 }, serviceWorkers: 'block', reducedMotion: 'reduce' })).newPage(); await p.goto(U + '/wp-login.php'); await p.fill('#user_login', u); await p.fill('#user_pass', `${u}-pass-123`); await p.click('#wp-submit'); await p.waitForLoadState('networkidle'); return p; };
  const apiOf = async (p) => {
    const nonce = await (await p.goto(U + '/wp-admin/admin-ajax.php?action=rest-nonce')).text();
    return (path, data, method) => p.evaluate(async ([path, data, method, nonce]) => (await fetch('/wp-json/family-notebook/v1' + path, { method: method || (data ? 'POST' : 'GET'), headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: data ? JSON.stringify(data) : undefined })).json(), [path, data, method, nonce]);
  };
  // Runs axe on the app (and any open sheet) and reports serious or critical issues.
  const scan = async (p, name) => {
    await p.waitForTimeout(600);
    if (!(await p.evaluate(() => !!window.axe))) await p.addScriptTag({ content: AXE });
    const res = await p.evaluate(async () => {
      const include = [...document.querySelectorAll('#family-notebook-root, .fn-sheet-overlay, [role="dialog"], .fn-login-card, .fn-delete-card, .fn-invite-card')].filter((e, i, all) => !all.some(o => o !== e && o.contains(e)));
      const r = await window.axe.run(include.length ? { include } : document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] }, resultTypes: ['violations'] });
      return r.violations.map(v => ({ id: v.id, impact: v.impact, help: v.help, nodes: v.nodes.slice(0, 5).map(n => n.target.join(' ') + ' :: ' + (n.failureSummary || '').split('\n').slice(1, 2).join('')), count: v.nodes.length }));
    });
    const bad = res.filter(v => v.impact === 'serious' || v.impact === 'critical');
    res.filter(v => !bad.includes(v)).forEach(v => minor.push(`${name}: ${v.id} (${v.impact}, ${v.count})`));
    check(`${name}: no serious or critical accessibility issues`, bad.length === 0, bad.map(v => `  ${v.id} [${v.impact}] ${v.help} (${v.count})\n    ` + v.nodes.join('\n    ')).join('\n'));
  };
  const openMenu = async (p) => { await p.getByRole('button', { name: 'Workspace actions' }).filter({ visible: true }).first().click(); await p.waitForTimeout(300); };
  const sheet = async (p, item, name) => { await openMenu(p); await p.getByRole('menuitem', { name: item }).click(); await p.locator('.fn-sheet').first().waitFor({ timeout: 15000 }); await scan(p, name); await p.keyboard.press('Escape'); await p.waitForTimeout(300); };

  const v = await (await b.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
  await v.goto(U + '/notebook/'); await v.locator('#loginform, #user_login').first().waitFor({ timeout: 30000 });
  await scan(v, 'sign-in card');
  await v.goto(U + '/notebook/?famnb_lost=1'); await v.locator('#fn-lost-form').waitFor({ timeout: 30000 });
  await scan(v, 'forgot password card');

  const o = await login('organizer'); const api = await apiOf(o);
  const ws = await api('/workspaces/create', { name: 'A11y family', color: '#0f766e' });
  try {
    const f = await api('/notes/create', { workspace_id: ws.id, title: 'Plans', parent_id: 0 });
    const n = await api('/notes/create', { workspace_id: ws.id, title: 'Checklist note', parent_id: f.id });
    await api(`/notes/${n.id}`, { title: 'Checklist note', content: { tabs: [{ id: 't1', title: 'Page 1', blocks: [
      { id: 'b1', type: 'rich-text', content: '<p>Hello <strong>there</strong></p>' },
      { id: 'b2', type: 'checklist', title: 'To do', items: [{ id: 'i1', text: 'Boxes', completed: false, category: 'Packing' }, { id: 'i2', text: 'Tape', completed: true, category: 'Packing' }] },
      { id: 'b3', type: 'chore-chart', rows: [{ id: 'r1', text: 'Dishes', days: [true, false, false, false, false, false, false] }] },
      { id: 'b4', type: 'links', links: [{ id: 'l1', title: 'Example', url: 'https://example.com' }] },
      { id: 'b5', type: 'dates', items: [{ id: 'd1', title: 'Birthday', date: '2027-01-10' }] },
    ] }, { id: 't2', title: 'Page 2', blocks: [] }] } }, 'PUT');

    await o.goto(U + '/notebook/'); await o.getByText('A11y family').first().waitFor({ timeout: 30000 });
    await scan(o, 'workspace list');
    await o.goto('about:blank'); await o.goto(`${U}/notebook/#/w/${ws.id}`); await o.getByText('Plans').first().waitFor({ timeout: 30000 });
    await scan(o, 'workspace home');
    await openMenu(o); await scan(o, 'workspace menu'); await o.keyboard.press('Escape');
    await sheet(o, 'Email Alerts', 'Email Alerts sheet').catch(() => {});
    await sheet(o, 'Your Data', 'Your Data sheet');
    await sheet(o, 'Trash', 'Trash sheet');
    await sheet(o, 'Duplicate Workspace', 'Duplicate Workspace sheet');
    await o.goto('about:blank'); await o.goto(`${U}/notebook/#/w/${ws.id}/f/${f.id}/n/${n.id}`); await o.getByText('Boxes').first().waitFor({ timeout: 30000 });
    await scan(o, 'note with text, checklist, chores, links and dates');
    if (await o.getByRole('button', { name: /^Edit / }).count()) {
      await o.getByRole('button', { name: /^Edit / }).first().click(); await o.waitForTimeout(800);
      await scan(o, 'a block being edited');
      await o.getByRole('button', { name: /Done/ }).first().click(); await o.waitForTimeout(300);
      await o.getByRole('button', { name: '+ Add Block' }).click(); await o.locator('.fn-add-tile').first().waitFor({ timeout: 15000 });
      await scan(o, 'Add Block sheet');
      await o.keyboard.press('Escape'); await o.waitForTimeout(300);
    }

    const ph = await login('organizer', { width: 390, height: 844 });
    await ph.goto(`${U}/notebook/#/w/${ws.id}`); await ph.getByText('Plans').first().waitFor({ timeout: 30000 });
    await scan(ph, 'phone: workspace home and tab bar');
    await ph.getByRole('button', { name: 'Me', exact: true }).click(); await ph.locator('.fn-sheet').first().waitFor({ timeout: 15000 });
    await scan(ph, 'phone: Me sheet');
    await ph.keyboard.press('Escape');
    await ph.goto('about:blank'); await ph.goto(`${U}/notebook/#/w/${ws.id}/f/${f.id}/n/${n.id}`); await ph.getByText('Boxes').first().waitFor({ timeout: 30000 });
    await scan(ph, 'phone: note');
  } finally {
    await api('/workspaces/' + ws.id, null, 'DELETE').catch(() => {});
    await b.close();
  }
  if (minor.length) console.log('Moderate and minor (not failing):\n  ' + minor.join('\n  '));
  console.log(`${ok.filter(Boolean).length}/${ok.length} passed`); process.exitCode = ok.every(Boolean) ? 0 : 1;
})();
