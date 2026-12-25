// Theme compatibility check: runs the app on the active theme (for example Divi 4 or Divi 5)
// and looks for conflicts. Run after tests/site/setup-site.sh, with Node and Playwright:
//   node tests/site/theme_check.js
// Env: SITE_ROOT (default /tmp/famnb-site), OUT (screenshots and reports, default
// $SITE_ROOT/theme-check), BASELINE (an OUT folder from a run on the default theme: the
// app's computed styles are compared with it and differences listed, without failing).
// Prints PASS/FAIL lines and exits 1 when a check fails.
const { chromium, devices } = require('playwright');
const fs = require('fs');
const path = require('path');

const base = 'http://localhost:8099';
const root = process.env.SITE_ROOT || '/tmp/famnb-site';
const out = process.env.OUT || path.join(root, 'theme-check');
const creds = JSON.parse(fs.readFileSync(path.join(root, 'creds.json'), 'utf8'));
const logFile = path.join(root, 'site/wp-content/debug.log');
const isDivi = creds.theme.template === 'Divi';
fs.mkdirSync(out, { recursive: true });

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

// apiFetch sends PUT as POST with an X-HTTP-Method-Override header.
const isSave = (r) => /\/notes\/\d+(\?|$)/.test(r.url()) && ['PUT', 'POST'].includes(r.request().method());
const milkDone = (noteBody) => {
  let c = noteBody && noteBody.content;
  if (typeof c === 'string') { try { c = JSON.parse(c); } catch (e) { return undefined; } }
  for (const tab of (c && c.tabs) || []) for (const b of tab.blocks || []) for (const it of b.items || []) if (it.text === 'milk') return it.completed;
  return undefined;
};

// Styles that a theme most often leaks into plugin markup, read from every element with an
// fn- class (the first three of each class), so a run on Divi can be compared with a run on
// the default theme.
const STYLE_PROPS = ['font-family', 'font-size', 'font-weight', 'line-height', 'color', 'background-color',
  'letter-spacing', 'text-transform', 'text-decoration-line', 'list-style-type', 'padding-top', 'padding-left',
  'margin-top', 'margin-bottom', 'margin-left', 'border-top-width', 'border-radius', 'box-shadow'];
const styleSnapshot = (page) => page.evaluate((props) => {
  const res = {}; const seen = {};
  for (const el of document.querySelectorAll('#family-notebook-root [class*="fn-"], .fn-sheet, .fn-sheet [class*="fn-"], .fn-rte-content ul, .fn-rte-content li, .fn-rte-content p')) {
    const cls = [...el.classList].find((c) => c.startsWith('fn-')) || (el.closest('.fn-rte-content') ? 'text-block-content' : '');
    if (!cls) continue;
    seen[cls] = (seen[cls] || 0) + 1;
    if (seen[cls] > 3) continue;
    const cs = getComputedStyle(el);
    res[`${el.tagName.toLowerCase()}.${cls}#${seen[cls]}`] = Object.fromEntries(props.map((p) => [p, cs.getPropertyValue(p)]));
  }
  return res;
}, STYLE_PROPS);
// The app's own lists (folders, comments, menus) never show bullets or numbers; lists that
// people write in a text block keep theirs.
const bulletedLists = (page) => page.evaluate(() => [...document.querySelectorAll('#family-notebook-root ul[class*="fn-"], #family-notebook-root ol[class*="fn-"], #family-notebook-root ul[style], #family-notebook-root ol[style]')]
  .filter((l) => !l.closest('[contenteditable], .fn-rte-content, .fn-rich-text'))
  .filter((l) => [...l.children].some((li) => li.tagName === 'LI' && getComputedStyle(li).listStyleType !== 'none' && getComputedStyle(li).display === 'list-item'))
  .map((l) => l.tagName.toLowerCase() + '.' + [...l.classList].join('.')));

// True when the middle of the first element matching sel is not under anything else
// (a theme's fixed header, an overlay), so a tap there reaches it.
const onTop = (page, sel) => page.evaluate((s) => {
  const el = document.querySelector(s);
  if (!el) return 'missing';
  const r = el.getBoundingClientRect();
  if (!r.width || !r.height) return 'zero size';
  const x = r.left + r.width / 2; const y = r.top + Math.min(r.height / 2, 20);
  if (y < 0 || y > innerHeight) return 'off screen';
  const hit = document.elementFromPoint(x, y);
  return hit && (el === hit || el.contains(hit)) ? true : 'covered by ' + (hit ? hit.tagName.toLowerCase() + (hit.id ? '#' + hit.id : '') + (typeof hit.className === 'string' && hit.className ? '.' + hit.className.trim().split(/\s+/).join('.') : '') : 'nothing');
}, sel);

(async () => {
  console.log(`Theme: ${creds.theme.name} ${creds.theme.version}`);
  const logStart = fs.existsSync(logFile) ? fs.statSync(logFile).size : 0;

  // Test data: a workspace with a folder and a checklist note, made through the REST API.
  const ws = await api('member', '/workspaces/create', { method: 'POST', body: JSON.stringify({ name: 'Theme Test', color: '#2563eb' }) });
  const W = ws.id || ws.workspace_id;
  const folder = await api('member', '/notes/create', { method: 'POST', body: JSON.stringify({ workspace_id: W, title: 'Lists', parent_id: 0 }) });
  const note = await api('member', '/notes/create', { method: 'POST', body: JSON.stringify({ workspace_id: W, title: 'Groceries', parent_id: folder.id }) });
  await api('member', `/notes/${note.id}`, { method: 'PUT', body: JSON.stringify({ content: { tabs: [{ id: 't1', title: 'List', blocks: [
    { id: 'c1', type: 'checklist', items: [{ id: 'i1', text: 'milk', category: '', completed: false }, { id: 'i2', text: 'bread', category: '', completed: false }] },
    { id: 'r1', type: 'rich-text', content: '<p>Shop on <b>Saturday</b>.</p><ul><li>eggs</li><li>apples</li></ul>' },
  ] }] } }) });
  check('REST API works with the theme active', !!W && !!note.id);

  // CHROMIUM_PATH: a Chromium to use instead of Playwright's own download.
  const browser = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const newContext = async (opts) => {
    const ctx = await browser.newContext(opts);
    // Only the test site: fonts, Gravatar and update checks are out of reach in CI.
    await ctx.route((u) => !u.toString().startsWith(base), (r) => r.abort());
    return ctx;
  };
  const watch = (page, label, errors) => {
    // Errors while signing in come from WordPress's own pages (the password script on the
    // login and profile pages can throw as the page unloads), not from the app or the theme.
    page.on('pageerror', (e) => page.fnSigningIn || errors.push(`${label}: ${e.message} @ ${(e.stack || '').split('\n')[1] || ''}`.trim()));
    page.on('console', (m) => { if (!page.fnSigningIn && m.type() === 'error' && !/Failed to load resource|Permissions policy violation/.test(m.text())) errors.push(`${label}: console: ${m.text()}`); });
    page.on('response', (r) => { if (r.url().startsWith(base) && r.status() >= 400 && !/favicon/.test(r.url())) errors.push(`${label}: HTTP ${r.status()} ${r.url()}`); });
  };
  const login = async (page, user) => {
    page.fnSigningIn = true;
    // Straight to the home page, not wp-admin/profile.php, where WordPress sends subscribers.
    await page.goto(base + '/wp-login.php?redirect_to=' + encodeURIComponent(base + '/'));
    await page.fill('#user_login', user); await page.fill('#user_pass', user + '-pass-123');
    await page.click('#wp-submit'); await page.waitForLoadState('networkidle');
    page.fnSigningIn = false;
  };

  const viewports = {
    desktop: { viewport: { width: 1280, height: 900 } },
    phone: { ...devices['iPhone 13'] },
  };
  const report = {};

  for (const [pageName] of Object.entries(creds.pages)) {
    for (const [vp, opts] of Object.entries(viewports)) {
      const tag = `${pageName} ${vp}`;
      const ctx = await newContext(opts);
      const page = await ctx.newPage(); const errors = [];
      watch(page, tag, errors);
      await login(page, 'member');
      await page.goto(`${base}/${pageName}/`);
      const loaded = await page.waitForSelector('.fn-ws-grid', { timeout: 15000 }).then(() => true, () => false);
      check(`${tag}: app starts and lists workspaces`, loaded);
      if (!loaded) { await page.screenshot({ path: `${out}/${pageName}-${vp}-failed.png` }); await ctx.close(); continue; }
      const assets = await page.evaluate(() => ({
        css: document.querySelectorAll('link[href*="family-notebook/assets/css/app-shell.css"]').length,
        js: document.querySelectorAll('script[src*="family-notebook/build/index.js"]').length,
      }));
      check(`${tag}: app script and styles load once`, assets.css === 1 && assets.js === 1, JSON.stringify(assets));
      await page.screenshot({ path: `${out}/${pageName}-${vp}-workspaces.png` });

      // Open the workspace by tapping its card, then the note by its link.
      await page.locator('.fn-ws-grid').getByText('Theme Test', { exact: true }).first().click();
      const inWs = await page.waitForSelector('text=Lists', { timeout: 10000 }).then(() => true, () => false);
      check(`${tag}: workspace opens`, inWs);
      await page.goto(`${base}/${pageName}/#/w/${W}/f/${folder.id}/n/${note.id}`);
      const inNote = await page.waitForSelector('text=Saturday', { timeout: 10000 }).then(() => true, () => false);
      check(`${tag}: note opens with its blocks`, inNote);
      if (inNote) {
        const box = '#family-notebook-root input[type="checkbox"]:not([disabled])';
        check(`${tag}: checklist box is not covered by the theme`, (await onTop(page, box)) === true, String(await onTop(page, box)));
        const saved = page.waitForResponse((r) => r.url().includes(`/notes/${note.id}`) && isSave(r), { timeout: 10000 }).catch(() => null);
        await page.locator(box).first().click();
        const res = await saved;
        const after = await api('member', `/notes/${note.id}`);
        check(`${tag}: ticking an item saves`, !!res && res.ok() && milkDone(after) === true, res ? `HTTP ${res.status()}, milk done: ${milkDone(after)}` : 'no save request');
        await page.screenshot({ path: `${out}/${pageName}-${vp}-note.png`, fullPage: true });
        report[tag] = await styleSnapshot(page);
        const bullets = await bulletedLists(page);
        check(`${tag}: theme adds no bullets to the app's lists`, bullets.length === 0, bullets.join(', '));
        // Put the item back for the next run.
        if (res && res.ok()) { const back = page.waitForResponse((r) => r.url().includes(`/notes/${note.id}`) && isSave(r), { timeout: 10000 }).catch(() => null); await page.locator(box).first().click(); await back; }

        // Scroll: the app bar must stay visible above the theme's (fixed) header.
        await page.mouse.wheel(0, 700); await page.waitForTimeout(600);
        const bar = await onTop(page, '.fn-appbar');
        check(`${tag}: app bar stays reachable when scrolled`, bar === true || bar === 'missing', String(bar));
        await page.mouse.wheel(0, -2000); await page.waitForTimeout(300);

        // The quick add sheet must open over everything, theme header included.
        if (await page.locator('.fn-fab').count()) {
          await page.locator('.fn-fab').click();
          const sheet = await page.waitForSelector('.fn-sheet', { timeout: 5000 }).then(() => true, () => false);
          const top = sheet ? await onTop(page, '.fn-sheet') : 'did not open';
          check(`${tag}: quick add sheet opens on top`, top === true, String(top));
          await page.screenshot({ path: `${out}/${pageName}-${vp}-sheet.png` });
          await page.keyboard.press('Escape');
        }
      }
      if (vp === 'phone') {
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
        check(`${tag}: no sideways scrolling on a phone`, overflow <= 1, `${overflow}px wider than the screen`);
      } else {
        const w = await page.evaluate(() => document.getElementById('family-notebook-root').getBoundingClientRect().width);
        check(`${tag}: app gets a usable width`, w >= 600, `${Math.round(w)}px`);
      }
      check(`${tag}: no JavaScript errors or failed requests`, errors.length === 0, errors.slice(0, 5).join(' || '));
      await ctx.close();
    }
  }

  // Installed app (standalone): the app shell hides the theme's header and footer.
  {
    const ctx = await newContext(viewports.phone);
    const page = await ctx.newPage(); const errors = [];
    watch(page, 'installed app', errors);
    await login(page, 'member');
    await page.goto(`${base}/notebook/`);
    await page.waitForSelector('.fn-ws-grid', { timeout: 15000 }).catch(() => {});
    await page.evaluate(() => document.body.classList.add('fn-is-standalone'));
    const shown = await page.evaluate(() => [...document.querySelectorAll('header, footer, #main-header, #top-header, #main-footer, .et-l--header, .et-l--footer, .site-header, .site-footer')]
      .filter((el) => !el.closest('#family-notebook-root') && !el.classList.contains('fn-appbar'))
      .filter((el) => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0 && getComputedStyle(el).visibility !== 'hidden'; })
      .map((el) => el.tagName.toLowerCase() + (el.id ? '#' + el.id : '')));
    check('installed app: theme header and footer are hidden', shown.length === 0, shown.join(', '));
    const appHeader = await page.evaluate(() => { const el = document.querySelector('.fn-native-app-header'); return !!el && getComputedStyle(el).display !== 'none'; });
    check('installed app: app header shows', appHeader);
    await page.screenshot({ path: `${out}/installed-app.png` });
    check('installed app: no JavaScript errors', errors.length === 0, errors.slice(0, 5).join(' || '));
    await ctx.close();
  }

  // wp-admin: the plugin's settings page with the theme active, and the theme's own pages
  // with the plugin active.
  {
    const ctx = await newContext(viewports.desktop);
    const page = await ctx.newPage(); const errors = [];
    watch(page, 'admin', errors);
    await login(page, 'admin');
    await page.goto(`${base}/wp-admin/admin.php?page=family-notebook&tab=app`);
    check('admin: Family Notebook settings page opens', await page.locator('h1, h2').filter({ hasText: /Family Notebook/ }).count() > 0);
    // WordPress answers a good save with a redirect to ...&settings-updated=true (then tidies the URL).
    const [saved] = await Promise.all([
      page.waitForResponse((r) => r.url().endsWith('/wp-admin/options.php') && r.request().method() === 'POST', { timeout: 15000 }).catch(() => null),
      page.locator('form[action="options.php"] [type=submit]').first().click(),
    ]);
    await page.waitForLoadState('networkidle');
    const where = saved ? saved.headers().location || '' : '';
    check('admin: settings save', /settings-updated=true/.test(where), saved ? `HTTP ${saved.status()} ${where}` : 'no save request');
    await page.screenshot({ path: `${out}/admin-settings.png`, fullPage: true });
    if (isDivi) {
      const before = errors.length;
      await page.goto(`${base}/wp-admin/admin.php?page=et_divi_options`);
      await page.waitForTimeout(3000);
      check('admin: Divi Theme Options still opens', (await page.title()).length > 0 && await page.locator('body').innerText().then((t) => /Divi|Theme Options/i.test(t)));
      await page.screenshot({ path: `${out}/admin-divi-options.png` });
      // Errors here that don't come from Family Notebook are Divi's own (Divi 4's bundled React
      // against newer WordPress, for example): listed, not failed.
      const divi = errors.splice(before).filter((e) => { if (/family-notebook|famnb/i.test(e)) { errors.push(e); return false; } return true; });
      if (divi.length) console.log('INFO Divi Theme Options page errors not from Family Notebook:\n  ' + divi.slice(0, 5).join('\n  '));
    }
    check('admin: no JavaScript errors or failed requests', errors.length === 0, errors.slice(0, 5).join(' || '));

    // Divi Visual Builder on a page that holds the app: the builder must load cleanly.
    if (isDivi) {
      const vbErrors = [];
      const vb = await ctx.newPage(); watch(vb, 'visual builder', vbErrors);
      await vb.goto(`${base}/divi-notebook/?et_fb=1&PageSpeed=off`);
      const ready = await vb.waitForSelector('#et-fb-app, #et-vb-app-frame', { state: 'attached', timeout: 30000 }).then(() => true, () => false);
      check('Divi Visual Builder opens on the app page', ready);
      // The builder shows where the app goes instead of running it. On a slow runner the builder
      // can take a while to draw the page, so look for the placeholder for up to 40 seconds.
      let shown = false;
      for (let i = 0; i < 20 && !shown; i++) {
        await vb.waitForTimeout(2000);
        const holders = await Promise.all(vb.frames().map((f) => f.locator('.famnb-builder-placeholder').count().catch(() => 0)));
        shown = holders.some((n) => n > 0);
      }
      check('Divi Visual Builder shows the app placeholder', shown);
      await vb.screenshot({ path: `${out}/visual-builder.png` });
      check('Divi Visual Builder: no JavaScript errors', vbErrors.length === 0, vbErrors.slice(0, 5).join(' || '));
    }
    await ctx.close();
  }
  await browser.close();

  // PHP notices: any from Family Notebook fail; the theme's own are listed for information.
  const log = fs.existsSync(logFile) ? fs.readFileSync(logFile, 'utf8') : '';
  const lines = log.split('\n').filter(Boolean);
  const newLines = log.slice(logStart).split('\n').filter(Boolean);
  const ours = lines.filter((l) => /plugins\/family-notebook\//.test(l));
  check('PHP: no errors or notices from Family Notebook', ours.length === 0, ours.slice(0, 5).join(' || '));
  const theirs = [...new Set(lines.filter((l) => !ours.includes(l)).map((l) => l.replace(/^\[[^\]]+\] /, '')))];
  if (theirs.length) console.log(`INFO ${theirs.length} other PHP notice(s), not from Family Notebook:\n  ` + theirs.slice(0, 10).join('\n  '));
  if (newLines.length && !theirs.length && !ours.length) console.log('INFO PHP log has entries');

  fs.writeFileSync(path.join(out, 'styles.json'), JSON.stringify(report, null, 2));
  if (process.env.BASELINE && fs.existsSync(path.join(process.env.BASELINE, 'styles.json'))) {
    const baseStyles = JSON.parse(fs.readFileSync(path.join(process.env.BASELINE, 'styles.json'), 'utf8'));
    const diffs = [];
    for (const [tag, els] of Object.entries(report)) {
      for (const [el, props] of Object.entries(els)) {
        for (const [p, v] of Object.entries(props)) {
          const b = baseStyles[tag] && baseStyles[tag][el] && baseStyles[tag][el][p];
          if (b !== undefined && b !== v && !['width', 'height'].includes(p)) diffs.push(`${tag} | ${el} | ${p}: ${b} -> ${v}`);
        }
      }
    }
    fs.writeFileSync(path.join(out, 'style-diff.txt'), diffs.join('\n') + '\n');
    console.log(`INFO ${diffs.length} style difference(s) from the default theme (see style-diff.txt)` + (diffs.length ? ':\n  ' + diffs.slice(0, 15).join('\n  ') : ''));
  }
  console.log(fails ? `FAILURES ${fails}` : 'ALL PASSED');
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
