// Sign in with an email link in the browser (1.4.0), on a phone: the sign-in card's link opens the
// email card, the emailed link opens a Welcome back card, and Sign in opens the app.
// node tests/site/email_link_ui.js (CHROMIUM_PATH: a Chromium to use; SHOTS: folder for screenshots)
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const U = 'http://localhost:8099';
const ROOT = process.env.SITE_ROOT || '/tmp/famnb-site';
const MAIL = ROOT + '/site/wp-content/mail.log';
const SHOTS = process.env.SHOTS || '';
const php = (code) => { fs.writeFileSync('/tmp/famnb-link-ui.php', `<?php $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '${ROOT}/site/wp-load.php'; ${code}`); return execFileSync('php', ['/tmp/famnb-link-ui.php']).toString().trim(); };
(async () => {
  const b = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const ok = []; const check = (n, c) => { ok.push(!!c); console.log(c ? 'PASS' : 'FAIL', n); };
  const errs = [];
  const seen = (loc) => loc.first().waitFor({ timeout: 15000 }).then(() => true, () => false);
  php("global $wpdb; $wpdb->query(\"DELETE FROM {$wpdb->options} WHERE option_name LIKE '%famnb_rl_%'\");");
  fs.writeFileSync(MAIL, '');
  const app = php('echo famnb_app_url();');
  const email = php("echo get_user_by('login', 'member')->user_email;");
  try {
    const p = await (await b.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 })).newPage();
    p.on('pageerror', e => errs.push(e.message));
    await p.goto(app);
    const offer = p.getByRole('link', { name: 'Email me a sign-in link instead' });
    check('the sign-in card offers a sign-in link', await seen(offer));
    await offer.click();
    await p.getByLabel('Email').fill(email);
    if (SHOTS) await p.locator('.fn-login-card').screenshot({ path: SHOTS + '/email-link-ask.png' });
    await p.getByRole('button', { name: 'Email me a link' }).click();
    check('it says the link is on its way', await seen(p.getByText('a sign-in link is on its way')));
    const line = fs.readFileSync(MAIL, 'utf8').trim().split('\n').pop();
    const m = /href="([^"]*famnb_signin=[^"]*)"/.exec(JSON.parse(line).message);
    const link = m ? m[1].replace(/&#038;|&amp;/g, '&') : '';
    check('the email holds the link', !!link);
    await p.goto(link);
    check('the link opens a Welcome back card with a Sign in button', await seen(p.getByText('Welcome back, Member.')) && await seen(p.getByRole('button', { name: 'Sign in', exact: true })));
    if (SHOTS) await p.locator('.fn-login-card').screenshot({ path: SHOTS + '/email-link-welcome.png' });
    await p.getByRole('button', { name: 'Sign in', exact: true }).click();
    check('Sign in opens the app', await seen(p.locator('#family-notebook-root .fn-app-container, #family-notebook-root [class^="fn-"]')));
    check('no page errors', errs.length === 0); if (errs.length) console.log(errs);
  } finally {
    await b.close();
  }
  console.log(`${ok.filter(Boolean).length}/${ok.length} passed`); process.exitCode = ok.every(Boolean) ? 0 : 1;
})();
