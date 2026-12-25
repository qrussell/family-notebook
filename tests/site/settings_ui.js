// Settings page in tabs (Overview, App, Notes and email, Backup, Advanced), from Professional
// Notebook: one tab shows at a time, ?tab= and #anchor links open the right one (also without
// JavaScript for ?tab=), saving from one tab keeps every setting on the others, and a field the
// browser refuses on a hidden tab brings that tab back.
// node tests/site/settings_ui.js (CHROMIUM_PATH: a Chromium to use)
const { chromium } = require('playwright');
const U = 'http://localhost:8099';
const S = U + '/wp-admin/admin.php?page=family-notebook';
(async () => {
  const b = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const ok = []; const check = (n, c) => { ok.push(!!c); console.log(c ? 'PASS' : 'FAIL', n); };
  const errs = [];
  const login = async (js) => {
    const p = await (await b.newContext({ viewport: { width: 1200, height: 900 }, javaScriptEnabled: js })).newPage();
    p.on('pageerror', e => { if (!/\/wp-includes\//.test(e.stack || '')) errs.push(e.message); });
    await p.goto(U + '/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin-pass-123');
    await Promise.all([p.waitForNavigation(), p.click('#wp-submit')]);
    return p;
  };
  const a = await login(true);
  const tabs = a.locator('#famnb-settings .nav-tab');
  const visible = (sel) => a.locator(sel).first().isVisible();
  const active = async () => (await a.locator('#famnb-settings .nav-tab-active').innerText()).trim();

  await a.goto(S);
  check('five tabs in order', JSON.stringify(await tabs.allInnerTexts()) === JSON.stringify(['Overview', 'App', 'Notes and email', 'Backup', 'Advanced']));
  check('Overview opens first, marked as current', await active() === 'Overview' && await a.locator('#famnb-settings .nav-tab[aria-current="page"]').count() === 1);
  check('Overview shows the health check and the notebook page', await visible('#famnb-health-box') && await visible('#famnb-app-page-box') && await visible('#famnb-page-layout'));
  check('other tabs\' settings are hidden', !(await visible('#famnb-app-name')) && !(await visible('input[name="famnb_email_alerts"][type="checkbox"]')) && !(await visible('#famnb_export_all')));
  check('no Save button on Overview', !(await visible('#famnb-settings-form #submit')));

  await tabs.filter({ hasText: 'App' }).first().click();
  check('App tab: name, icon, login link, starter kit, toolbar and offline use', await visible('#famnb-app-name') && await visible('#famnb-app-icon-choose') && await visible('input[name="famnb_app_login_url"]') && await visible('select[name="famnb_starter_workspace_id"]') && await visible('select[name^="famnb_toolbar_roles"]') && await visible('input[name="famnb_offline_mode"][type="checkbox"]'));
  check('switching tabs keeps the page and puts ?tab=app in the address', new URL(a.url()).searchParams.get('tab') === 'app' && !(await visible('#famnb-health-box')));
  await a.getByRole('link', { name: 'Notes and email' }).click();
  check('Notes and email tab: blocks, photos and files, email alerts', await visible('input[name="famnb_media_quota_mb"]') && await visible('input[name="famnb_email_alerts"][type="checkbox"]') && await visible('input[name="famnb_disabled_blocks[on][]"]') && !(await visible('#famnb-app-name')));
  await a.getByRole('link', { name: 'Backup' }).click();
  check('Backup tab: export and import, no Save button', await visible('#famnb_export_all') && await visible('input[name="famnb_import_file"]') && !(await visible('#famnb-settings-form #submit')));
  await a.getByRole('link', { name: 'Advanced' }).click();
  check('Advanced tab: plugin deletion and workspace reassignment', await visible('input[name="famnb_delete_data"][type="checkbox"]') && await visible('input[name="famnb_new_owner_email"]'));

  // Save from Notes and email after changing a field on App: both kept, nothing else reset.
  const opts = () => a.evaluate(async () => {
    const r = await fetch('/wp-admin/admin.php?page=family-notebook&tab=app'); const h = await r.text();
    const d = new DOMParser().parseFromString(h, 'text/html');
    return Array.from(d.querySelectorAll('#famnb-settings-form [name]')).filter(e => !['_wpnonce', '_wp_http_referer', 'option_page', 'action', 'submit'].includes(e.name)).map(e => e.name + '=' + (e.type === 'checkbox' || e.type === 'radio' ? e.checked : e.value)).join('&');
  });
  await a.goto(S + '&tab=app');
  const oldName = await a.locator('#famnb-app-name').inputValue();
  const before = await opts();
  await a.fill('#famnb-app-name', 'Tabs Test Notebook');
  await a.getByRole('link', { name: 'Notes and email' }).click();
  const alerts = a.locator('input[name="famnb_email_alerts"][type="checkbox"]');
  const wasOn = await alerts.isChecked();
  await alerts.setChecked(!wasOn);
  await Promise.all([a.waitForNavigation(), a.locator('#famnb-settings-form #submit').click()]);
  check('after saving, the same tab is open with "Settings saved."', await active() === 'Notes and email' && await a.locator('.notice', { hasText: 'Settings saved' }).count() >= 1);
  check('the App field typed on another tab was saved', (await a.locator('#famnb-app-name').inputValue()) === 'Tabs Test Notebook');
  check('the Notes field was saved', (await alerts.isChecked()) === !wasOn);
  const after = await opts();
  const strip = s => s.split('&').filter(x => !x.startsWith('famnb_app_name=') && !x.startsWith('famnb_email_alerts=')).join('&');
  check('every other setting is unchanged', strip(before) === strip(after) && before.length > 200);
  await alerts.setChecked(wasOn); await a.getByRole('link', { name: 'App', exact: true }).click(); await a.fill('#famnb-app-name', oldName);
  await Promise.all([a.waitForNavigation(), a.locator('#famnb-settings-form #submit').click()]);

  await a.goto(S + '&tab=nonsense');
  check('an unknown tab opens Overview', await active() === 'Overview');
  await a.goto(S + '&tab=app#famnb-health-box');
  check('#anchor opens the tab that holds it', await active() === 'Overview' && await visible('#famnb-health-box'));

  // The browser refuses a bad App Login URL while Notes and email is open: App comes back.
  await a.goto(S + '&tab=app');
  await a.fill('input[name="famnb_app_login_url"]', 'not a link');
  await a.getByRole('link', { name: 'Notes and email' }).click();
  await a.locator('#famnb-settings-form #submit').click();
  await a.waitForTimeout(300);
  check('a refused field on a hidden tab opens that tab', await active() === 'App' && new URL(a.url()).searchParams.get('tab') === 'app');

  // Test email comes back to Overview with its notice.
  await a.goto(S + '&tab=backup');
  await a.getByRole('link', { name: 'Overview' }).click();
  await Promise.all([a.waitForNavigation(), a.locator('#famnb-health-box').getByRole('button', { name: /test email/i }).click()]);
  check('test email comes back to the Overview tab', await active() === 'Overview' && new URL(a.url()).searchParams.get('famnb_test_mail') !== null);

  // Without JavaScript the links still work.
  const n = await login(false);
  await n.goto(S + '&tab=advanced');
  check('without JavaScript, ?tab= shows that tab only', await n.locator('input[name="famnb_new_owner_email"]').isVisible() && !(await n.locator('#famnb-health-box').isVisible()) && !(await n.locator('#famnb-app-name').isVisible()));
  await n.locator('#famnb-settings .nav-tab', { hasText: 'App' }).first().click();
  check('without JavaScript, tab links load that tab', await n.locator('#famnb-app-name').isVisible());

  check('no script errors', errs.length === 0); if (errs.length) console.log(errs);
  await b.close();
  const pass = ok.filter(Boolean).length; console.log(`${pass}/${ok.length} passed`);
  process.exit(pass === ok.length ? 0 : 1);
})();
