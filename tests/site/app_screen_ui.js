// App screen layout and the installed app (1.3.2, from Professional Notebook): the Notebook page
// box offers Page layout; "Inside my theme" keeps the theme around the notebook; "App screen"
// shows only the notebook with a link back to the site, on a laptop and a phone; the installed
// app (?famnb_app=1) always gets the app screen without the toolbar, and an installed app that
// opens the theme layout moves there. Puts the layout back at the end.
// node tests/site/app_screen_ui.js (CHROMIUM_PATH: a Chromium to use)
const { chromium } = require('playwright');
const U = 'http://localhost:8099';
(async () => {
  const b = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const ok = []; const check = (n, c) => { ok.push(!!c); console.log(c ? 'PASS' : 'FAIL', n); };
  const errs = [];
  const seen = (loc) => loc.first().waitFor({ timeout: 15000 }).then(() => true, () => false);
  const page = async (viewport, init) => {
    const c = await b.newContext({ viewport, serviceWorkers: 'block' });
    if (init) await c.addInitScript(init);
    const p = await c.newPage();
    p.on('pageerror', e => { if (!/\/wp-includes\/|\/wp-content\/themes\//.test(e.stack || '') && !/^Transition was (aborted|skipped)/.test(e.message)) errs.push(e.message); });
    return p;
  };
  const login = async (p, u) => { await p.goto(U + '/wp-login.php'); await p.fill('#user_login', u); await p.fill('#user_pass', `${u}-pass-123`); await p.click('#wp-submit'); await p.waitForLoadState('networkidle'); };
  const a = await page({ width: 1200, height: 900 });
  await login(a, 'admin');
  const settings = U + '/wp-admin/admin.php?page=family-notebook';
  const setLayout = async (v) => {
    await a.goto(settings);
    await a.locator(`#famnb-page-layout input[value="${v}"]`).check();
    await Promise.all([a.waitForNavigation(), a.locator('#famnb-page-layout [type=submit]').click()]);
  };
  await a.goto(settings);
  check('settings offer the page layout choice', await a.locator('#famnb-page-layout input[name="famnb_page_layout"]').count() === 2);
  const before = await a.locator('#famnb-page-layout input:checked').getAttribute('value');
  check('a site that already had a notebook page keeps its theme', before === 'theme');
  try {
    await setLayout('theme');
    const v = await page({ width: 1200, height: 900 });
    await v.goto(U + '/notebook/');
    check('inside my theme: the theme is around the sign-in card, no back link', await v.locator('#user_login').count() === 1 && await v.locator('.famnb-screen-back').count() === 0 && await v.locator('body.famnb-app-screen').count() === 0);

    await setLayout('app');
    check('the layout is saved', await a.locator('#famnb-page-layout input[value="app"]').isChecked());
    await v.goto(U + '/notebook/');
    check('app screen: a link back to the site', await v.locator('.famnb-screen-back a').getAttribute('href').then(h => h.replace(/\/$/, '') === U));
    check('app screen: the sign-in card, nothing from the theme', await v.locator('#user_login').count() === 1 && await v.locator('body.famnb-app-screen').count() === 1 && await v.locator('header, footer').count() === 0);

    const m = await page({ width: 390, height: 844 });
    await login(m, 'member');
    await m.goto(U + '/notebook/');
    check('a member gets the app on the app screen', await seen(m.locator('#family-notebook-root .fn-appbar, #family-notebook-root h1, #family-notebook-root button')) && await m.locator('body.famnb-app-screen').count() === 1);
    check('nothing sticks out sideways on a phone', await m.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));

    await setLayout('theme');
    await a.goto(U + '/notebook/?famnb_app=1');
    check('the installed app gets the app screen in the theme layout too', await a.locator('body.famnb-app-screen').count() === 1);
    check('and no WordPress toolbar', await a.locator('#wpadminbar').count() === 0);
    const man = await (await a.request.get(U + '/fn-manifest.json')).json();
    check('the manifest starts the installed app on the notebook page with ?famnb_app=1', /\/notebook\/\?famnb_app=1$/.test(man.start_url) && man.scope === '/notebook/');

    const inst = await page({ width: 390, height: 844 }, () => { Object.defineProperty(navigator, 'standalone', { get: () => true }); });
    await inst.goto(U + '/notebook/#/w/1');
    await inst.waitForURL(/famnb_app=1/, { timeout: 15000 }).catch(() => {});
    check('an installed app that opens the theme layout moves to the app screen', /\?famnb_app=1#\/w\/1$/.test(inst.url()) && await seen(inst.locator('body.famnb-app-screen')));
    check('and is marked as installed', await inst.evaluate(() => document.documentElement.classList.contains('fn-standalone')));
    check('a browser tab is not moved', !/famnb_app/.test(v.url()));
    check('no page errors', errs.length === 0); if (errs.length) console.log(errs);
  } finally {
    await setLayout(before || 'theme').catch(() => {});
    await b.close();
  }
  console.log(`${ok.filter(Boolean).length}/${ok.length} passed`); process.exitCode = ok.every(Boolean) ? 0 : 1;
})();
