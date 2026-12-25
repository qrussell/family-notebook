// Calendar subscription in the browser (1.4.0): Upcoming has "Add to my calendar", which shows
// Subscribe (webcal://), Google Calendar and the address to copy; Turn off removes it. On a phone too.
// node tests/site/calendar_ui.js (CHROMIUM_PATH: a Chromium to use; SHOTS: folder for screenshots)
const { chromium } = require('playwright');
const U = 'http://localhost:8099';
const SHOTS = process.env.SHOTS || '';
(async () => {
  const b = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const ok = []; const check = (n, c) => { ok.push(!!c); console.log(c ? 'PASS' : 'FAIL', n); };
  const errs = [];
  const seen = (loc) => loc.first().waitFor({ timeout: 15000 }).then(() => true, () => false);
  const login = async (u, opts) => { const p = await (await b.newContext({ serviceWorkers: 'block', ...opts })).newPage(); p.on('pageerror', e => { if (!/\/wp-includes\/|\/wp-content\/themes\//.test(e.stack || '') && !/^Transition was (aborted|skipped)/.test(e.message)) errs.push(e.message); }); p.on('dialog', d => d.accept()); await p.goto(U + '/wp-login.php'); await p.fill('#user_login', u); await p.fill('#user_pass', `${u}-pass-123`); await p.click('#wp-submit'); await p.waitForLoadState('networkidle'); return p; };
  const p = await login('organizer', { viewport: { width: 1200, height: 900 } });
  const nonce = await (await p.goto(U + '/wp-admin/admin-ajax.php?action=rest-nonce')).text();
  const call = (path, method = 'GET', body = null) => p.evaluate(async ([path, method, body, nonce]) => { const r = await fetch('/wp-json/family-notebook/v1' + path, { method, headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: body ? JSON.stringify(body) : undefined }); return r.json(); }, [path, method, body, nonce]);
  const ws = await call('/workspaces/create', 'POST', { name: 'Calendar UI ' + Date.now(), color: '#0f766e' });
  try {
    const open = async (pg) => {
      await pg.goto(`${U}/notebook/#/w/${ws.id}`);
      await pg.getByRole('button', { name: /^Upcoming/ }).filter({ visible: true }).first().click({ timeout: 15000 }).catch(async (e) => { await pg.screenshot({ path: '/tmp/cal-fail.png' }); throw e; });
      return pg.getByRole('button', { name: 'Add to my calendar' });
    };
    const btn = await open(p);
    check('Upcoming offers Add to my calendar', await seen(btn));
    await btn.click();
    const sub = p.getByRole('link', { name: 'Subscribe', exact: true });
    check('it shows Subscribe with a webcal:// address', await seen(sub) && /^webcal:\/\/.*famnb_calendar=[A-Za-z0-9]{32}$/.test(await sub.getAttribute('href')));
    const g = await p.getByRole('link', { name: 'Google Calendar' }).getAttribute('href');
    check('and a Google Calendar link', g.startsWith('https://calendar.google.com/calendar/render?cid=webcal%3A%2F%2F'));
    const addr = await p.getByLabel('Calendar address').inputValue();
    check('and the address to copy, which serves the calendar', (await (await p.request.get(addr)).text()).startsWith('BEGIN:VCALENDAR'));
    if (SHOTS) await p.locator('.fn-sheet, [role=dialog]').first().screenshot({ path: SHOTS + '/calendar-desktop.png' });
    await p.getByRole('button', { name: 'Make a new address' }).click();
    await p.waitForFunction((a) => document.querySelector('input[aria-label="Calendar address"]').value !== a, addr, { timeout: 10000 }).catch(() => {});
    const addr2 = await p.getByLabel('Calendar address').inputValue();
    check('Make a new address replaces it; the old one stops', addr2 !== addr && (await p.request.get(addr)).status() === 404);
    await p.getByRole('button', { name: 'Turn off' }).click();
    check('Turn off closes it and the address stops working', await seen(p.getByRole('button', { name: 'Add to my calendar' })) && (await p.request.get(addr2)).status() === 404);

    const m = await login('organizer', { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
    const mb = await open(m);
    check('on a phone too', await seen(mb));
    await mb.click();
    check('the phone gets the same buttons', await seen(m.getByRole('link', { name: 'Subscribe', exact: true })));
    const wide = await m.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1);
    check('no sideways scrolling on the phone', wide);
    if (SHOTS) await m.screenshot({ path: SHOTS + '/calendar-phone.png' });
    await call('/me/calendar', 'DELETE');
    check('no page errors', errs.length === 0); if (errs.length) console.log(errs);
  } finally {
    await call('/workspaces/' + ws.id, 'DELETE').catch(() => {});
    await b.close();
  }
  console.log(`${ok.filter(Boolean).length}/${ok.length} passed`); process.exitCode = ok.every(Boolean) ? 0 : 1;
})();
