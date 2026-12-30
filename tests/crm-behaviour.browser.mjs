// Layout and behaviour of the CRM's look, in the demo build (needs Playwright; not part of the deploy).
//   node tests/crm-behaviour.browser.mjs
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { start, openDemo, openPage, go, VIEW, ROOT, ADMIN, totp } from './lib/crm-env.mjs';
import { LIVE } from './lib/crm-screens.mjs';

const env = await start();
let bad = 0, ok = 0;
async function check(name, fn, view = VIEW.desk) {
  const p = await openDemo(env, view); p.setDefaultTimeout(4000);
  try { await fn(p); assert.deepEqual(p.errors, []); ok++; console.log('✔ ' + name); }
  catch (e) { bad++; console.log('✖ ' + name + '\n   ' + String(e.message).split('\n').slice(0, 14).join('\n   ')); }
  await p.context().close();
}
const ROUTES = (i) => ['heute', 'anfragen', 'anfrage/' + i.campNew, 'anfrage/' + i.campPaid, 'neu', 'aufgaben', 'aufgabe-neu', 'aufgabe/' + i.task, 'termine', 'verfuegbarkeit', 'camps', 'camp/' + i.camp,
  'stall', 'pferd/' + i.boarder, 'pferd-neu', 'team', 'person/' + i.member, 'person-neu', 'kontakte', 'kontakt/' + i.keller, 'kontakt-zusammenfuehren/' + i.keller, 'kontakt-loeschen/' + i.keller,
  'rundmails', `rundmail/${i.draft}/text`, `rundmail/${i.draft}/empfaenger`, `rundmail/${i.draft}/test`, `rundmail/${i.draft}/senden`, 'unzustellbar', 'nachsenden/' + i.draft, 'import', 'bexio', 'konto', 'mehr'];
const dialog = (p) => p.locator('dialog[open]');
const count = (p, what) => p.evaluate((w) => { const M = window.HMAdminData; return w === 'tasks' ? M.tasks().length : w === 'contacts' ? M.data().contacts.length : w === 'horses' ? M.horses().length : w === 'team' ? M.team().length : M.mailings().length; }, what);

const jobs = [320, 390, 768, 1024, 1360, 1920].map((w) => check(`${w} px: no sideways scroll, one h1, one main action, sizes`, async (p) => {
  const found = [];
  for (const r of ROUTES(p.ids)) {
    await go(p, '#' + r);
    found.push(...await p.evaluate(([r, touch]) => {
      const out = [], vis = (e) => e.checkVisibility({ visibilityProperty: true }), app = document.getElementById('app');
      if (document.documentElement.scrollWidth > innerWidth) out.push(r + ': page is ' + document.documentElement.scrollWidth + ' px wide');
      if (app.querySelectorAll('h1').length !== 1) out.push(r + ': h1');
      const main = [...app.querySelectorAll('.button.is-primary')].filter(vis); if (main.length > 1) out.push(r + ': main actions ' + main.map((b) => b.textContent.trim()).join(' | '));
      app.querySelectorAll('.box .box:not(.list)').forEach(() => out.push(r + ': box in a box'));
      app.querySelectorAll('.input, .select select, .textarea').forEach((e) => { const s = getComputedStyle(e); if (vis(e) && parseFloat(s.fontSize) < 16 && (touch || !e.classList.contains('mail-body'))) out.push(r + ': field text ' + s.fontSize); if (vis(e) && e.getBoundingClientRect().height < 43.5) out.push(r + ': field height ' + e.id); });
      if (touch) document.querySelectorAll('#app button, #app .button, #app summary, #app .select select, .a-tabs a, .a-link, .checkbox, .sel-box, .v-back').forEach((e) => { const b = e.getBoundingClientRect(); if (vis(e) && (b.height < 43.5 || b.width < 43.5)) out.push(`${r}: ${Math.round(b.width)}×${Math.round(b.height)} ${(e.getAttribute('aria-label') || e.textContent).trim().slice(0, 30)}`); });
      return out;
    }, [r, w < 900]));
  }
  assert.deepEqual([...new Set(found)], []);
}, w < 900 ? { ...VIEW.phone, viewport: { width: w, height: 844 } } : { ...VIEW.desk, viewport: { width: w, height: 900 } }));

jobs.push(check('Kontakte 1280 px: default columns fit; 1360: ten contacts visible', async (p) => {
  await p.evaluate(async () => { const M = window.HMAdminData; for (let i = 0; i < 12; i++) await M.createBooking({ kind: 'interest', firstName: 'Alexandra', lastName: 'Zimmermann', email: 'alexandra.zimmermann' + i + '@bluewin-example.ch', phone: '+41 79 111 22 ' + (10 + i), children: [{ name: 'Maximilian', age: 7, notes: '' }] }); });
  await go(p, '#kontakte');
  const w = await p.evaluate(() => { const t = document.querySelector('.table-wrap'); return [t.scrollWidth, t.clientWidth]; });
  const cols = await p.evaluate(() => [...document.querySelectorAll('.contacts th')].map((t) => (t.dataset.col || 'sel') + ' ' + Math.round(t.offsetWidth)).join(', '));
  await p.setViewportSize({ width: 1360, height: 900 });
  const n = await p.evaluate(() => [...document.querySelectorAll('.contacts tbody tr')].filter((r) => r.getBoundingClientRect().bottom <= innerHeight).length);
  assert.ok(n >= 10, n + ' visible'); assert.ok(w[0] <= w[1], w.join(' in ') + ': ' + cols);
}, { ...VIEW.desk, viewport: { width: 1280, height: 900 } }));
jobs.push(check('Kontakte phone: rows ≤ 64 px, eight visible, own column choice', async (p) => {
  await p.evaluate(async () => { const M = window.HMAdminData; for (let i = 0; i < 12; i++) await M.createBooking({ kind: 'interest', firstName: 'Alexandra', lastName: 'Zimmermann-Hohenstein-' + i, email: 'z' + i + '@example.ch', phone: '', children: [] }); });
  await go(p, '#kontakte');
  const r = await p.evaluate(() => [...document.querySelectorAll('.contacts tbody tr')].map((x) => x.getBoundingClientRect()).map((b) => [b.height, b.bottom]));
  assert.ok(Math.max(...r.map((x) => x[0])) <= 64, 'height ' + Math.max(...r.map((x) => x[0])));
  const seen = r.filter((x) => x[1] <= 844 - 64).length; assert.ok(seen >= 8, seen + ' visible');
  await p.locator('.dropdown > summary').click(); await p.locator('[data-contact-col="email"]').check();
  const s = await p.evaluate(() => [localStorage.getItem('hm-crm-contact-cols-phone'), localStorage.getItem('hm-crm-contact-cols')]);
  assert.match(s[0], /email/); assert.doesNotMatch(s[1] || '', /^\["address","activity"\]$/);
}, VIEW.phone));
jobs.push(check('Kontakte: sort, row click, column move, bulk edit', async (p) => {
  await go(p, '#kontakte');
  await p.locator('.sort[data-key="name"]').click();
  assert.match(await p.locator('.c-name a').first().textContent(), /Thomas/);
  await p.locator('.contacts th[data-col="phone"]').dragTo(p.locator('.contacts th[data-col="email"]'), { targetPosition: { x: 4, y: 10 } });
  const order = await p.evaluate(() => [...document.querySelectorAll('.contacts th[data-col]')].map((t) => t.dataset.col));
  assert.ok(order.indexOf('phone') < order.indexOf('email'), order.join());
  await p.locator('[data-sel]').first().check(); await p.locator('[data-bulk-act="edit"]').click();
  await p.fill('dialog[open] [name=city]', 'Testort'); await p.locator('dialog[open] button[type=submit]').click();
  await p.locator('.message.is-toast:not([hidden])').waitFor(); await dialog(p).waitFor({ state: 'hidden' });
  assert.match(await p.locator('.contacts').textContent(), /Testort/);
  await p.locator('.contacts tbody tr').first().locator('.c-activity').click(); await p.waitForTimeout(60);
  assert.match(await p.evaluate(() => location.hash), /^#kontakt\/c_/);
}));

/** Cancel (Escape, then the button) changes nothing and gives the focus back; confirming by double click acts once. */
function dialogCheck(name, hash, trigger, what, after) {
  jobs.push(check('Dialog: ' + name, async (p) => {
    await go(p, typeof hash === 'function' ? hash(p.ids) : hash);
    const before = await count(p, what), t = p.locator(trigger).first();
    await t.focus(); await p.keyboard.press('Enter'); await dialog(p).waitFor();
    assert.equal(await p.evaluate(() => document.activeElement.textContent), 'Abbrechen', 'starts on Abbrechen');
    for (let i = 0; i < 4; i++) { await p.keyboard.press('Tab'); assert.ok(await p.evaluate(() => document.activeElement === document.body || !!document.activeElement.closest('dialog')), 'focus stays inside'); }
    await p.keyboard.press('Escape'); await dialog(p).waitFor({ state: 'hidden' });
    assert.ok(await t.evaluate((e) => e === document.activeElement), 'focus returns');
    await t.click(); await dialog(p).getByText('Abbrechen').click(); assert.equal(await count(p, what), before);
    await t.click(); await dialog(p).locator('button[type=submit]').dblclick(); await p.waitForTimeout(120);
    if (after) await after(p); else assert.equal(await count(p, what), before - 1);
  }));
}
dialogCheck('Aufgabe löschen', (i) => '#aufgabe/' + i.task, '[data-action="task-delete"]', 'tasks');
dialogCheck('Entwurf löschen', (i) => `#rundmail/${i.draft}/text`, '[data-action="mailing-delete"]', 'mailings');
dialogCheck('Person entfernen', (i) => '#person/' + i.inactive, '[data-action="member-delete"]', 'team');
dialogCheck('Demo zurücksetzen', '#heute', '.a-top-actions button', 'tasks', async (p) => assert.equal(await p.evaluate(() => location.hash), '#anfragen'));
jobs.push(check('Dialog: Kontakte zusammenführen', async (p) => {
  await go(p, '#kontakt-zusammenfuehren/' + p.ids.huber); const n = await count(p, 'contacts');
  await p.fill('[data-merge-search]', 'Frei'); await p.locator('input[name=into]').first().check(); await p.locator('#app button[type=submit]').click();
  await dialog(p).getByText('Abbrechen').click(); assert.equal(await count(p, 'contacts'), n);
  await p.locator('#app button[type=submit]').click(); await dialog(p).locator('button[type=submit]').click(); await p.waitForTimeout(120);
  assert.equal(await count(p, 'contacts'), n - 1);
}));
jobs.push(check('Dialog: Rundmail senden needs test mail, typed count and a yes', async (p) => {
  await go(p, `#rundmail/${p.ids.draft}/test`); await p.locator('[data-action="mailing-test"]').click(); await p.waitForTimeout(80);
  await go(p, `#rundmail/${p.ids.draft}/senden`);
  const st = () => p.evaluate((id) => window.HMAdminData.mailings().find((m) => m.id === id).status, p.ids.draft), sendBtn = p.locator('[data-form="mailing-send"] button[type=submit]');
  await p.fill('#f-confirm', '1'); await sendBtn.click(); assert.equal(await dialog(p).count(), 0); assert.equal(await st(), 'draft');
  const n = await p.evaluate((id) => window.HMAdminData.mailings().find((m) => m.id === id).reach.recipients, p.ids.draft);
  await p.fill('#f-confirm', String(n)); await sendBtn.click(); await p.keyboard.press('Escape'); await p.waitForTimeout(60); assert.equal(await st(), 'draft');
  await sendBtn.click(); await dialog(p).locator('button[type=submit]').click(); await p.waitForTimeout(150); assert.notEqual(await st(), 'draft');
}));
jobs.push(check('Kontakt: edit in place – Enter saves, Escape cancels, discard is asked', async (p) => {
  await go(p, '#kontakt/' + p.ids.keller);
  const open = (k) => p.locator(`[data-ie-key="${k}"] [data-action="ie-open"]`).first().click(), val = (k) => p.locator(`[data-ie-key="${k}"] .ie-val`).first().textContent();
  await open('phone'); await p.fill('.is-editing input', '+41 79 000 00 00'); await p.keyboard.press('Enter'); await p.waitForTimeout(100); assert.match(await val('phone'), /000 00 00/);
  await open('email'); await p.fill('.is-editing input', 'x@example.ch'); await p.keyboard.press('Escape'); assert.match(await val('email'), /sandra\.keller/);
  await open('email'); await p.fill('.is-editing input', 'x@example.ch'); await open('phone'); await dialog(p).getByText('Abbrechen').click();
  assert.equal(await p.locator('.is-editing input').inputValue(), 'x@example.ch');
  await open('phone'); await dialog(p).locator('button[type=submit]').click(); await p.waitForTimeout(60);
  assert.equal(await p.locator('.is-editing').getAttribute('data-ie-key'), 'phone'); assert.match(await val('email'), /sandra\.keller/);
}));
jobs.push(check('Heute: ticking a task keeps the keyboard focus on the page; Escape closes «Spalten»', async (p) => {
  await go(p, '#heute'); await p.locator('.task-check').first().focus(); await p.keyboard.press('Enter'); await p.waitForTimeout(100);
  assert.equal(await p.locator('.today-due .task').count(), 2);
  await go(p, '#kontakte'); await p.locator('.dropdown > summary').focus(); await p.keyboard.press('Enter'); await p.keyboard.press('Escape');
  assert.equal(await p.locator('.dropdown[open]').count(), 0);
}));
dialogCheck('Pferd entfernen', (i) => '#pferd/' + i.own, '[data-action="horse-delete"]', 'horses');
jobs.push(check('Dialog: unzustellbare Adressen markieren', async (p) => {
  const off = () => p.evaluate(() => window.HMAdminData.data().contacts.filter((c) => c.noMail).length), n = await off();
  await go(p, '#unzustellbar'); await p.fill('#f-text', 'lea.brunner@example.ch: User unknown'); await p.locator('[data-form=bounces] button[type=submit]').click();
  const t = p.locator('[data-action="bounces-run"]'); await t.click(); await p.keyboard.press('Escape'); assert.equal(await off(), n);
  await t.click(); await dialog(p).locator('button[type=submit]').click(); await p.waitForTimeout(100); assert.equal(await off(), n + 1);
}));
jobs.push(check('Dialog: Versand stoppen, Pferd trotzdem erfassen (answers of the API played back)', async (p) => {
  await p.evaluate((id) => { const M = window.HMAdminData, list = M.mailings; window.stopped = 0; window.tries = [];
    M.mailings = () => list().map((m) => (m.id === id ? { ...m, status: 'queued', recipients: 5, progress: { sent: 2, failed: 0, pending: 3 } } : m)); M.cancelMailing = () => { window.stopped++; return Promise.resolve({ notSent: 3 }); };
    M.createHorse = (h) => { window.tries.push(!!h.force); return h.force ? Promise.resolve({ id: 'h_x' }) : Promise.reject(Object.assign(new Error('x'), { userMessage: 'Alle 9 Plätze sind belegt. Trotzdem erfassen?' })); }; }, p.ids.draft);
  await go(p, '#rundmail/' + p.ids.draft); const t = p.locator('[data-action="mailing-cancel"]');
  await t.click(); await p.keyboard.press('Escape'); assert.equal(await p.evaluate(() => window.stopped), 0);
  await t.click(); await dialog(p).locator('button[type=submit]').dblclick(); await p.waitForTimeout(80); assert.equal(await p.evaluate(() => window.stopped), 1);
  await go(p, '#pferd-neu'); await p.fill('#f-name', 'Testpferd'); await p.locator('#app button[type=submit]').click();
  await dialog(p).getByText('Abbrechen').click(); assert.deepEqual(await p.evaluate(() => window.tries), [false]);
  await p.locator('#app button[type=submit]').click(); await dialog(p).locator('button[type=submit]').click(); await p.waitForTimeout(80);
  assert.deepEqual(await p.evaluate(() => window.tries), [false, false, true]);
}));
jobs.push(check('Keyboard: from the menu to a screen; phone tabs', async (p) => {
  await go(p, '#heute'); await p.locator('.a-side a[href="#kontakte"]').focus();
  assert.notEqual(await p.evaluate(() => getComputedStyle(document.activeElement).outlineStyle), 'none');
  await p.keyboard.press('Enter'); await p.waitForTimeout(80);
  assert.equal(await p.evaluate(() => document.activeElement.tagName), 'H1');
  assert.equal(await p.locator('.a-side a[aria-current="page"]').getAttribute('href'), '#kontakte');
}));
for (const v of ['desk', 'phone']) jobs.push(check(`354 contacts (${v}): list, search, select all, recipients`, async (p) => {
  await p.evaluate(async () => {
    const M = window.HMAdminData, a = ['Anna', 'Jean-Pierre', 'Maria Magdalena', 'Urs', 'Zoë'], b = ['Meier', 'von Allmen-Zürcher', 'Li', 'Brönnimann-Schaffhauser', 'Keller'], c = ['Winterthur', 'Rickenbach-Attikon', 'Elgg', 'Zürich', ''];
    for (let i = M.data().contacts.length; i < 354; i++) await M.createBooking({ kind: 'interest', firstName: a[i % 5], lastName: b[(i * 3 + (i / 7 | 0)) % 5] + ' ' + i, email: `person.nummer.${i}@example.ch`, phone: '+41 79 000 0' + (i % 10) + ' 11', city: c[i % 5], children: i % 3 ? [] : [{ name: 'Kind', age: 8, notes: '' }] });
  });
  const t = Date.now(); await go(p, '#kontakte'); await p.locator('.contacts tbody tr').nth(353).waitFor(); assert.ok(Date.now() - t < 6000, 'slow: ' + (Date.now() - t) + ' ms');
  assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'page scrolls sideways');
  if (v === 'phone') assert.ok(await p.evaluate(() => Math.max(...[...document.querySelectorAll('.contacts tbody tr')].map((r) => r.getBoundingClientRect().height))) <= 64, 'row height');
  await p.fill('#q', 'person.nummer.200'); await p.waitForFunction(() => document.querySelectorAll('.contacts tbody tr').length === 1);
  await p.fill('#q', ''); await p.waitForFunction(() => document.querySelectorAll('.contacts tbody tr').length === 354);
  await p.locator('input[data-sel-all]').check(); assert.match(await p.locator('[data-bulk]').textContent(), /354/);
  await go(p, `#rundmail/${p.ids.draft}/empfaenger`); await p.locator('#app input[type=radio]').nth(1).check(); assert.ok(await p.locator('.pick-row').count() >= 350);
}, VIEW[v]));
jobs.push(check('Bookings filter on a phone: both fields readable while filtered', async (p) => {
  await go(p, '#anfragen'); await p.fill('#b-q', 'zzzz'); await p.locator('[data-action="b-filter-reset"]').waitFor();
  for (const w of await p.evaluate(() => [...document.querySelectorAll('.b-filters select')].map((x) => x.getBoundingClientRect().width))) assert.ok(w >= 90, 'only ' + w + ' px wide');
}, VIEW.phone));
jobs.push(check('Reduced motion: nothing moves', async (p) => {
  await p.emulateMedia({ reducedMotion: 'reduce' }); await go(p, '#kontakte'); await p.locator('[data-sel]').first().check(); await p.locator('[data-bulk-act="edit"]').click();
  assert.deepEqual(await p.evaluate(() => document.getAnimations().filter((x) => x.playState === 'running' && x.effect.getTiming().duration > 20).length), 0);
}));
jobs.push((async () => { // the real API with a local test database: import dialogs, invitation, loading shapes
  const p = await openPage(env, VIEW.desk, { fixed: false }); p.setDefaultTimeout(8000);
  const step = (n) => LIVE.find((x) => x[0] === n)[1](p), yes = () => dialog(p).locator('button[type=submit]').click(), no = () => dialog(p).getByText('Abbrechen').click();
  const part = async (name, fn) => { try { await fn(); ok++; console.log('✔ ' + name); } catch (e) { bad++; console.log('✖ ' + name + '\n   ' + String(e.message).split('\n').slice(0, 9).join('\n   ')); } };
  const contacts = () => p.evaluate(() => window.HMAdminData.data().contacts.length);
  await part('Live: sign in with 2FA', async () => { await p.goto(env.live + '/admin/'); for (const n of ['login', 'login-2fa-einrichten', 'live-heute']) { if (n === 'login-2fa-einrichten') await p.locator('[data-login-action="forgot"]').click(); await step(n); } });
  execFileSync('php', [ROOT + 'api/app/jobs/backup.php'], { env: { ...process.env, HM_CONFIG: path.join(env.tmp, 'api', 'config.php') }, stdio: 'ignore' });
  await part('Dialog: Einladung zurückziehen', async () => {
    await step('live-konto'); await step('live-konto-einladung'); const t = p.locator('[data-action="invite-revoke"]');
    await t.click(); await no(); assert.equal(await t.count(), 1); await t.click(); await yes(); await t.waitFor({ state: 'detached' });
  });
  await part('Dialog: Import-Dateien löschen, Zoho-Import starten', async () => {
    await step('live-import'); await step('live-import-kontakte'); const del = p.locator('[data-action="import-files-delete"]');
    await del.click(); await no(); assert.equal(await del.count(), 1); await del.click(); await yes(); await del.waitFor({ state: 'detached' });
    await step('live-import'); await step('live-import-kontakte'); await step('live-import-abschluesse'); await step('live-import-probelauf');
    const n = await contacts(), t = p.locator('[data-action="import-run"]'); await t.click(); await no(); assert.equal(await contacts(), n);
    await t.click(); await yes(); await t.waitFor({ state: 'detached' }); await p.reload(); await p.waitForSelector('#app h1'); assert.ok(await contacts() > n);
  });
  await part('Dialog: bexio-Datei löschen, bexio-Import starten', async () => {
    await step('live-bexio'); await step('live-bexio-datei'); const del = p.locator('[data-action="bexio-file-delete"]');
    await del.click(); await no(); assert.equal(await del.count(), 1); await del.click(); await yes(); await del.waitFor({ state: 'detached' });
    await step('live-bexio-datei'); await step('live-bexio-probelauf'); const n = await contacts(), t = p.locator('[data-action="bexio-run"]');
    await t.click(); await no(); assert.equal(await contacts(), n); await t.click(); await yes(); await t.waitFor({ state: 'detached' });
  });
  await part('Loading shapes: today, list, detail, form', async () => {
    await p.route('**/api/**', async (r) => { await new Promise((x) => setTimeout(x, 700)); await r.continue(); });
    for (const [h, sel] of [['heute', '.sk-cols.is-today'], ['kontakte', '.sk-tabs'], ['kontakt/c_x', '.sk-cols.is-detail'], ['neu', '.sk-field']]) {
      await p.goto(env.live + '/admin/?' + h.replace(/\W/g, '') + '#' + h); await p.waitForSelector('#app ' + sel, { timeout: 650 }).catch(() => { throw new Error('no loading shape on #' + h); });
      if (process.env.SHOTS) await p.screenshot({ path: path.join(process.env.SHOTS, 'sk-' + h.split('/')[0] + '.png') });
      await p.waitForSelector('#app h1');
    }
  });
  await part('Live: links from the mails – invitation and new password', async () => {
    await p.unroute('**/api/**'); await step('live-konto'); await step('live-konto-einladung');
    const dir = path.join(env.tmp, 'api', 'mail');
    const link = (kind = 'passwort') => { for (const f of fs.readdirSync(dir).map((x) => path.join(dir, x)).sort((a, b) => fs.statSync(b).mtimeMs - fs.statSync(a).mtimeMs)) { const m = /#([a-z]+=[A-Za-z0-9_-]{16,})/.exec(fs.readFileSync(f, 'utf8').replace(/=\r?\n/g, '').replace(/=3D/g, '=').replace(/\\\//g, '/')); if (m && m[1].startsWith(kind + '=')) return '#' + m[1]; } throw new Error('no link in the mails'); };
    const other = async (hash) => { const q = await openPage(env, VIEW.phone, { fixed: false }); await q.goto(env.live + '/admin/' + hash); await q.waitForSelector('#app h1'); return q; };
    let q = await openPage(env, VIEW.phone, { fixed: false });
    const bad = []; q.on('response', (r) => { if (r.status() >= 400 && !/setup$/.test(r.url())) bad.push(r.url()); });
    await q.goto(env.live + '/api/setup.html' + link('invite')); await q.locator('#step1').waitFor(); await q.waitForLoadState('networkidle');
    const look = async (n) => { assert.ok(await q.evaluate(() => document.documentElement.scrollWidth <= innerWidth)); if (process.env.SHOTS) await q.screenshot({ path: path.join(process.env.SHOTS, n + '.png'), fullPage: true }); };
    assert.ok(await q.evaluate(() => document.querySelector('.logo').naturalWidth > 0 && document.fonts.check('600 14px "Plus Jakarta Sans"'))); await look('live-einladung-1');
    await q.fill('#name', 'Zweite Person'); await q.fill('#password', 'zweites-passwort-test-1'); await q.fill('#password2', 'zweites-passwort-test-1'); await q.locator('#step1 button').click();
    await q.locator('#step2').waitFor(); await look('live-einladung-2');
    await q.locator('#saved').check(); await q.fill('#code', totp((await q.locator('#key').textContent()).replace(/\s/g, ''))); await q.locator('#step3 button').click(); await q.locator('#toCrm').waitFor(); await look('live-einladung-3');
    assert.deepEqual([bad, q.errors], [[], []]); await q.context().close();
    q = await other(''); await q.locator('[data-login-action="forgot"]').click(); await q.fill('#f-email', ADMIN.email); await q.locator('#app button[type=submit]').click(); await q.waitForSelector('[role=status]'); await q.waitForTimeout(150); await q.context().close();
    q = await other(link()); assert.equal(await q.locator('#app h1').textContent(), 'Neues Passwort'); assert.ok(await q.locator('.login-logo svg').isVisible());
    if (process.env.SHOTS) await q.screenshot({ path: path.join(process.env.SHOTS, 'live-neues-passwort.png') });
    await q.fill('#f-password', 'neues-passwort-fuer-test-2'); if (await q.locator('#f-code').count()) await q.fill('#f-code', '000000'); if (await q.locator('#f-password2').count()) await q.fill('#f-password2', 'neues-passwort-fuer-test-2');
    await q.locator('#app button[type=submit]').click(); await q.waitForSelector('[data-error]:not([hidden])');
    await q.fill('#f-code', totp(p.secret, 1)); await q.locator('#app button[type=submit]').click(); await q.waitForSelector('[data-login="password"]'); assert.deepEqual(q.errors, []); await q.context().close();
  });
  await part('Live: no errors under the real security rules', async () => assert.deepEqual(p.errors, []));
})().catch((e) => { bad++; console.log('✖ Live run: ' + e.message.split('\n')[0]); }));
await Promise.all(jobs); await env.close();
console.log(`${ok} ok, ${bad} failed`); process.exitCode = bad ? 1 : 0;
