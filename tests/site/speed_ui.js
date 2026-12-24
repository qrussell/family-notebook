// Speed (1.3.2, from Professional Notebook): the first download is the small main file; the note
// editor, the template gallery, the big blocks and the QR code load when first needed; the page
// carries the workspace list; the offline copy keeps every part; the members table has indexes.
// node tests/site/speed_ui.js (CHROMIUM_PATH: a Chromium to use; SITE_ROOT: the test site)
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const U = 'http://localhost:8099';
const ROOT = process.env.SITE_ROOT || '/tmp/famnb-site';
const php = (code) => { fs.writeFileSync('/tmp/famnb-speed.php', `<?php $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '${ROOT}/site/wp-load.php'; global $wpdb; ${code}`); return execFileSync('php', ['/tmp/famnb-speed.php']).toString().trim(); };
(async () => {
  const b = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const ok = []; const check = (n, c) => { ok.push(!!c); console.log(c ? 'PASS' : 'FAIL', n); };
  const errs = [];
  const seen = (loc) => loc.first().waitFor({ timeout: 15000 }).then(() => true, () => false);
  const offlineBefore = php("echo get_option('famnb_offline_mode', '');");

  // Indexes, added on update as well as on activation.
  php("delete_option('famnb_schema_version'); famnb_maybe_update_schema();");
  check('the schema version is brought up to date', php("echo get_option('famnb_schema_version');") === '2');
  const idx = php("$t = $wpdb->prefix . 'famnb_workspace_members'; $r = $wpdb->get_results(\"SHOW INDEX FROM $t\"); echo implode(',', array_unique(array_map(function ($x) { return $x->Column_name; }, (array) $r)));");
  check('the members table has indexes on workspace and person', /workspace_id/.test(idx) && /user_id/.test(idx));

  const c = await b.newContext({ viewport: { width: 1200, height: 900 }, serviceWorkers: 'block' });
  const p = await c.newPage();
  p.on('pageerror', e => { if (!/\/wp-includes\/|\/wp-content\/themes\//.test(e.stack || '') && !/^Transition was (aborted|skipped)/.test(e.message)) errs.push(e.message); });
  const loaded = [];
  p.on('request', r => { if (/\/family-notebook\/build\//.test(r.url())) loaded.push(r.url().split('/build/')[1].split('?')[0]); });
  await p.goto(U + '/wp-login.php'); await p.fill('#user_login', 'member'); await p.fill('#user_pass', 'member-pass-123'); await p.click('#wp-submit'); await p.waitForLoadState('networkidle');
  const nonce = await (await p.goto(U + '/wp-admin/admin-ajax.php?action=rest-nonce')).text();
  const api = (path, data, method) => p.evaluate(async ([path, data, method, nonce]) => (await fetch('/wp-json/family-notebook/v1' + path, { method: method || (data ? 'POST' : 'GET'), headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: data ? JSON.stringify(data) : undefined })).json(), [path, data, method, nonce]);
  const ws = await api('/workspaces/create', { name: 'Speed ' + Date.now(), color: '#0f766e' });
  try {
    const f = await api('/notes/create', { workspace_id: ws.id, title: 'Lists', parent_id: 0 });
    const n = await api('/notes/create', { workspace_id: ws.id, title: 'Plan', parent_id: f.id });
    await api(`/notes/${n.id}`, { title: 'Plan', content: { tabs: [{ id: 't1', title: 'Page 1', blocks: [{ id: 'b1', type: 'table', title: 'Costs', columns: [{ id: 'c1', name: 'Item', kind: 'text', options: [] }], rows: [{ id: 'r1', cells: { c1: 'Tent' } }] }] }] } }, 'PUT');

    const sizes = php("foreach (glob(FAMNB_PLUGIN_DIR . 'build/*.js') as $f) echo basename($f), ' ', filesize($f), \"\\n\";").split('\n').map(l => l.split(' '));
    const main = sizes.find(s => s[0] === 'index.js');
    check('the main file is under 260 KB', main && Number(main[1]) < 260 * 1024);
    check('the note editor is its own file', sizes.some(s => /^note-editor\.[0-9a-f]{8}\.js$/.test(s[0])));

    loaded.length = 0;
    await p.goto(`${U}/notebook/`);
    const cfg = await p.evaluate(() => ({ chunks: (window.famnbAppConfig || {}).chunks || [], buildUrl: (window.famnbAppConfig || {}).buildUrl, preload: window.famnbPreload }));
    const rest = await api('/workspaces');
    check('the page carries the workspace list, the same as the REST answer', cfg.preload && JSON.stringify(cfg.preload.workspaces.map(w => w.id).sort()) === JSON.stringify(rest.map(w => w.id).sort()));
    check('the page lists the on-demand files', cfg.chunks.length >= 5 && cfg.chunks.every(u => u.startsWith(cfg.buildUrl)));
    const codes = await Promise.all(cfg.chunks.map(u => p.request.get(u).then(r => r.status())));
    check('every listed file is there', codes.every(s => s === 200));
    check('the workspace list draws', await seen(p.locator('.fn-ws-grid').getByText(ws.name)));
    check('the note editor is not downloaded for the list', !loaded.some(u => u.startsWith('note-editor')));

    await p.goto(`${U}/notebook/#/w/${ws.id}/f/${f.id}/n/${n.id}`);
    check('opening a note loads the editor', await seen(p.locator('.fn-appbar h2', { hasText: 'Plan' })) && await p.waitForFunction(() => true).then(() => loaded.some(u => u.startsWith('note-editor'))));
    const tableShown = await seen(p.locator('.fn-table-block, table').first());
    check('and the Table block when the note has one', tableShown && loaded.some(u => u.startsWith('block-table')));
    check('blocks not in the note are not downloaded', !loaded.some(u => u.startsWith('block-board') || u.startsWith('block-meal-plan')));

    // Offline copy keeps every part.
    php("update_option('famnb_offline_mode', '1');");
    const scope = await p.evaluate(() => window.famnbAppConfig.offline.scope);
    await c.addInitScript((k) => { try { localStorage.setItem(k, '1'); } catch (e) {} }, `fn-offline-optin-${scope}`);
    await p.goto(`${U}/notebook/`);
    await seen(p.locator('.fn-ws-grid'));
    let cached = [];
    for (let i = 0; i < 40 && !cached.length; i++) {
      const keys = await p.evaluate(async (scope) => (await (await caches.open(`fn-shell-${scope}`)).keys()).map(r => r.url), scope);
      if (keys.some(k => /note-editor\./.test(k)) && keys.some(k => /block-meal-plan\./.test(k))) cached = keys; else await p.waitForTimeout(500);
    }
    check('the offline copy keeps the on-demand files', cached.length > 0);
    check('no page errors', errs.length === 0); if (errs.length) console.log(errs);
  } finally {
    php(`update_option('famnb_offline_mode', '${offlineBefore}');`);
    await api(`/workspaces/${ws.id}`, null, 'DELETE').catch(() => {});
    await b.close();
  }
  console.log(`${ok.filter(Boolean).length}/${ok.length} passed`); process.exitCode = ok.every(Boolean) ? 0 : 1;
})();
