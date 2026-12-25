// Translations in the browser (1.3.2): with a French translation in the plugin's languages folder,
// the main app file and the note editor (an on-demand file with its own JSON translation) both
// show French. Removes its files afterwards.
// node tests/site/i18n_ui.js (CHROMIUM_PATH: a Chromium to use; SITE_ROOT: the test site)
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs'); const path = require('path'); const crypto = require('crypto');
const U = 'http://localhost:8099';
const ROOT = process.env.SITE_ROOT || '/tmp/famnb-site';
const PLUGIN = ROOT + '/site/wp-content/plugins/family-notebook';
const php = (code) => { fs.writeFileSync('/tmp/famnb-i18n-ui.php', `<?php $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '${ROOT}/site/wp-load.php'; ${code}`); return execFileSync('php', ['/tmp/famnb-i18n-ui.php']).toString().trim(); };
(async () => {
  const ok = []; const check = (n, c) => { ok.push(!!c); console.log(c ? 'PASS' : 'FAIL', n); };
  const chunk = fs.readdirSync(PLUGIN + '/build').find(f => /^note-editor\.[0-9a-f]{8}\.js$/.test(f));
  const jed = (texts) => JSON.stringify({ locale_data: { messages: Object.assign({ '': { domain: 'messages', lang: 'fr_FR' } }, Object.fromEntries(Object.entries(texts).map(([k, v]) => [k, [v]]))) } });
  const made = [];
  for (const [rel, texts] of [['build/index.js', { Workspaces: 'Espaces' }], ['build/' + chunk, { 'Add Page': 'Ajouter une page' }]]) {
    const file = path.join(PLUGIN, 'languages', `family-notebook-fr_FR-${crypto.createHash('md5').update(rel).digest('hex')}.json`);
    fs.mkdirSync(path.dirname(file), { recursive: true }); fs.writeFileSync(file, jed(texts)); made.push(file);
  }
  // The site speaks French for this test (a filter: WordPress ignores a language that isn't installed).
  const mu = ROOT + '/site/wp-content/mu-plugins/famnb-test-locale.php';
  fs.writeFileSync(mu, "<?php add_filter( 'locale', function () { return 'fr_FR'; } );\n"); made.push(mu);
  const b = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const p = await (await b.newContext({ viewport: { width: 1200, height: 900 }, serviceWorkers: 'block' })).newPage();
  let api = null; let ws = null;
  try {
    await p.goto(U + '/wp-login.php'); await p.fill('#user_login', 'organizer'); await p.fill('#user_pass', 'organizer-pass-123'); await p.click('#wp-submit'); await p.waitForLoadState('networkidle');
    const nonce = await (await p.goto(U + '/wp-admin/admin-ajax.php?action=rest-nonce')).text();
    api = (pth, data, method) => p.evaluate(async ([pth, data, method, nonce]) => (await fetch('/wp-json/family-notebook/v1' + pth, { method: method || (data ? 'POST' : 'GET'), headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: data ? JSON.stringify(data) : undefined })).json(), [pth, data, method, nonce]);
    ws = await api('/workspaces/create', { name: 'I18n ' + Date.now(), color: '#0f766e' });
    const f = await api('/notes/create', { workspace_id: ws.id, title: 'F', parent_id: 0 });
    const n = await api('/notes/create', { workspace_id: ws.id, title: 'N', parent_id: f.id });
    await p.goto(`${U}/notebook/#/w/${ws.id}/f/${f.id}/n/${n.id}`);
    check('the note editor (an on-demand file) is translated', await p.getByText('Ajouter une page').first().waitFor({ timeout: 15000 }).then(() => true, () => false));
    check('and the main app file too', await p.locator('.fn-crumbs').getByText('Espaces').count() === 1);
  } finally {
    if (ws && api) await api(`/workspaces/${ws.id}`, null, 'DELETE').catch(() => {});
    await b.close();
    made.forEach(f => fs.existsSync(f) && fs.unlinkSync(f));
  }
  console.log(`${ok.filter(Boolean).length}/${ok.length} passed`); process.exitCode = ok.every(Boolean) ? 0 : 1;
})();
