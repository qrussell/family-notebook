// Print or save a note as PDF (1.4.0): the Print button asks Print this page or Print all pages when a note
// has more than one; the print shows only the note (no app bars, page tabs, comments or theme),
// with every page under its title when All pages is picked; Ctrl+P prints only the note too.
// Uses Chromium's PDF output to read what would be printed (pdftotext must be installed).
// node tests/site/print_ui.js (CHROMIUM_PATH: a Chromium to use; SHOTS: folder for screenshots)
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const U = 'http://localhost:8099';
const SHOTS = process.env.SHOTS || '';
(async () => {
  const b = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  const ok = []; const check = (n, c) => { ok.push(!!c); console.log(c ? 'PASS' : 'FAIL', n); };
  const errs = [];
  const seen = (loc) => loc.first().waitFor({ timeout: 15000 }).then(() => true, () => false);
  const login = async (u, opts) => { const p = await (await b.newContext({ serviceWorkers: 'block', ...opts })).newPage(); p.on('pageerror', e => { if (!/\/wp-includes\/|\/wp-content\/themes\//.test(e.stack || '') && !/^Transition was (aborted|skipped)/.test(e.message)) errs.push(e.message); }); await p.goto(U + '/wp-login.php'); await p.fill('#user_login', u); await p.fill('#user_pass', `${u}-pass-123`); await p.click('#wp-submit'); await p.waitForLoadState('networkidle'); return p; };
  const p = await login('organizer', { viewport: { width: 1200, height: 900 } });
  const nonce = await (await p.goto(U + '/wp-admin/admin-ajax.php?action=rest-nonce')).text();
  const call = (path, method = 'GET', body = null) => p.evaluate(async ([path, method, body, nonce]) => { const r = await fetch('/wp-json/family-notebook/v1' + path, { method, headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: body ? JSON.stringify(body) : undefined }); return r.json(); }, [path, method, body, nonce]);
  const ws = await call('/workspaces/create', 'POST', { name: 'Print UI ' + Date.now(), color: '#0f766e' });
  // Stub window.print: record that it was called, and what the page looked like then.
  const stub = (pg) => pg.evaluate(() => { window.__prints = []; window.print = () => window.__prints.push({ marked: document.documentElement.classList.contains('fn-printing'), path: document.querySelectorAll('.fn-print-path').length }); });
  const pdfText = async (pg, name) => { const file = `/tmp/famnb-print-${name}.pdf`; await pg.emulateMedia({ media: 'print' }); await pg.pdf({ path: file, format: 'Letter', printBackground: true }); await pg.emulateMedia({ media: 'screen' }); if (SHOTS) fs.copyFileSync(file, `${SHOTS}/print-${name}.pdf`); return execFileSync('pdftotext', ['-layout', file, '-']).toString(); };
  try {
    const folder = await call('/notes/create', 'POST', { workspace_id: ws.id, parent_id: 0, title: 'Trips' });
    const note = await call('/notes/create', 'POST', { workspace_id: ws.id, parent_id: folder.id, title: 'Camping weekend' });
    await call('/notes/' + note.id, 'PUT', { title: 'Camping weekend', content: { tabs: [
      { id: 't1', title: 'Packing', blocks: [{ id: 'b1', type: 'checklist', items: [{ id: 1, text: 'Tent and poles', category: '', completed: true }, { id: 2, text: 'Headlamps', category: '', completed: false }] }] },
      { id: 't2', title: 'Meals', blocks: [{ id: 'b2', type: 'rich-text', content: '<p>Pancakes on Saturday morning</p>' }] },
    ] } });
    await call('/notes/' + note.id + '/comments', 'POST', { content: 'Bring the blue cooler', page_id: 't1' });
    await p.goto(`${U}/notebook/#/w/${ws.id}/f/${folder.id}/n/${note.id}`);
    check('the note opens', await seen(p.getByText('Tent and poles')));
    await stub(p);
    await p.getByRole('button', { name: 'Print or save as PDF' }).click();
    check('a note with two pages asks Print this page or Print all pages', await seen(p.getByRole('button', { name: /^Print all pages \(2\)/ })) && await seen(p.getByRole('button', { name: /^Print this page: Packing/ })));
    if (SHOTS) await p.locator('.fn-print-choices').locator('xpath=ancestor::*[contains(@class,"fn-sheet")][1]').screenshot({ path: SHOTS + '/print-sheet.png' }).catch(() => {});
    await p.getByRole('button', { name: /^Print all pages/ }).click();
    await p.waitForFunction(() => window.__prints.length > 0, null, { timeout: 8000 }).catch(() => {});
    const calls = await p.evaluate(() => window.__prints);
    check('All pages prints, with only the note marked for printing', calls.length === 1 && calls[0].marked && calls[0].path > 1);
    let text = await pdfText(p, 'all');
    check('the print holds the note title and both pages under their titles', /Camping weekend/.test(text) && /Packing/.test(text) && /Tent and poles/.test(text) && /Meals/.test(text) && /Pancakes on Saturday morning/.test(text));
    check('the pages are on separate sheets', text.indexOf('Pancakes') > text.indexOf('\f'));
    check('no app or theme around it: no app name, workspace bar, buttons, page tabs or comments', !/Print UI|Edit Layout|Comments|Bring the blue cooler|Quick Add|Upcoming/.test(text));
    await p.evaluate(() => window.dispatchEvent(new Event('afterprint')));
    check('after printing the app is back to one page', !(await p.getByText('Pancakes on Saturday morning').isVisible()) && (await p.evaluate(() => !document.documentElement.classList.contains('fn-printing') && !document.querySelector('.fn-print-path'))));

    await p.getByRole('button', { name: 'Print or save as PDF' }).click();
    await p.getByRole('button', { name: /^Print this page/ }).click();
    await p.waitForFunction(() => window.__prints.length > 1, null, { timeout: 8000 }).catch(() => {});
    text = await pdfText(p, 'page');
    check('This page prints only the open page', /Tent and poles/.test(text) && !/Pancakes/.test(text));
    await p.evaluate(() => window.dispatchEvent(new Event('afterprint')));

    // Ctrl+P / the browser menu: beforeprint marks the path too.
    await p.evaluate(() => window.dispatchEvent(new Event('beforeprint')));
    text = await pdfText(p, 'menu');
    check('printing from the browser menu shows only the note too', /Tent and poles/.test(text) && !/Comments|Edit Layout/.test(text));
    await p.evaluate(() => window.dispatchEvent(new Event('afterprint')));

    const m = await login('organizer', { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
    await m.goto(`${U}/notebook/#/w/${ws.id}/f/${folder.id}/n/${note.id}`);
    await seen(m.getByText('Tent and poles'));
    await stub(m);
    await m.evaluate(() => window.dispatchEvent(new Event('beforeprint')));
    text = await pdfText(m, 'phone');
    check('on a phone the print has the note title (hidden on screen) and no tab bar', /Camping weekend/.test(text) && /Tent and poles/.test(text) && !/Home\s+Search|Me\b.*Upcoming/.test(text));
    check('no page errors', errs.length === 0); if (errs.length) console.log(errs);
  } finally {
    await call('/workspaces/' + ws.id, 'DELETE').catch(() => {});
    await b.close();
  }
  console.log(`${ok.filter(Boolean).length}/${ok.length} passed`); process.exitCode = ok.every(Boolean) ? 0 : 1;
})();
