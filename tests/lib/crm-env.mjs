// Test environment for the CRM browser runs: builds the demo and the live version, serves both
// (the live one with the local PHP API behind /api) and opens pages with a fixed date and fixed "random" ids.
// Example data only. No e-mail leaves the machine (transport "file").
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import http from 'node:http';
import crypto from 'node:crypto';
import { createRequire } from 'node:module';
import { spawn, execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

export const ROOT = fileURLToPath(new URL('../../', import.meta.url));
export const NOW = '2026-12-30T09:15:00Z'; // Wednesday, 10:15 in Zurich
export const ADMIN = { name: 'Test Person', email: 'test.person@example.ch', password: 'nur-fuer-den-test-1' };
const TYPES = { '.html': 'text/html; charset=utf-8', '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml', '.woff2': 'font/woff2', '.jpg': 'image/jpeg', '.png': 'image/png', '.json': 'application/json' };

/** build.mjs always writes to dist/, so two test runs at the same time take turns (flock) and keep a copy each. */
function build(tmp, name, apiBase) {
  const to = path.join(tmp, name);
  execFileSync('flock', [path.join(os.tmpdir(), 'hm-build.lock'), 'sh', '-c', 'node build.mjs >/dev/null && cp -r dist "$1"', 'sh', to], { cwd: ROOT, env: { ...process.env, API_BASE: apiBase, SITE_ENV: 'development', BASE_PATH: '' }, stdio: ['ignore', 'ignore', 'inherit'] });
  return to;
}

function serve(dir, apiPort) {
  const server = http.createServer((req, res) => {
    const url = new URL(req.url, 'http://x');
    const setup = apiPort && /^\/api\/(setup\.html|setup\.js|qrcode\.js)$/.test(url.pathname); // plain files, as in api/public/.htaccess
    if (apiPort && url.pathname.startsWith('/api/') && !setup) {
      const up = http.request({ host: '127.0.0.1', port: apiPort, path: req.url, method: req.method, headers: { ...req.headers, host: `127.0.0.1:${apiPort}` } }, (r) => { res.writeHead(r.statusCode, r.headers); r.pipe(res); });
      up.on('error', () => { res.writeHead(502); res.end('{}'); });
      req.pipe(up);
      return;
    }
    let file = path.join(dir, path.normalize(decodeURIComponent(url.pathname)));
    if (file.startsWith(dir) && fs.existsSync(file) && fs.statSync(file).isDirectory()) file = path.join(file, 'index.html');
    if (!file.startsWith(dir) || !fs.existsSync(file)) { res.writeHead(404); res.end(); return; }
    // Same rule as on the live site: only files from our own domain, no inline scripts or styles blocks
    res.writeHead(200, { 'Content-Type': TYPES[path.extname(file)] || 'application/octet-stream', 'Cache-Control': 'no-store', ...(apiPort && !setup ? { 'Content-Security-Policy': CSP } : {}) });
    fs.createReadStream(file).pipe(res);
  });
  return new Promise((ok) => server.listen(0, '127.0.0.1', () => ok({ url: `http://127.0.0.1:${server.address().port}`, close: () => server.close() })));
}

const CSP = (() => { // taken from the real .htaccess, so the test breaks when the CRM needs more than it allows
  const m = /Content-Security-Policy[^"]*"([^"]+)"/.exec(fs.readFileSync(path.join(ROOT, 'src/static/.htaccess'), 'utf8'));
  if (!m) throw new Error('no Content-Security-Policy found in src/static/.htaccess');
  return m[1].replace(/upgrade-insecure-requests;?/, '');
})();

function phpApi(tmp) {
  const dir = path.join(tmp, 'api');
  fs.mkdirSync(path.join(dir, 'mail'), { recursive: true });
  fs.mkdirSync(path.join(dir, 'import')); // own folder: two runs at the same time must not see each other's uploads
  const config = path.join(dir, 'config.php');
  const q = (s) => `'${s}'`;
  fs.writeFileSync(config, `<?php return ['db' => ['dsn' => ${q('sqlite:' + dir + '/db.sqlite')}], 'camps_json' => ${q(ROOT + 'src/data/camps.json')}, 'log_file' => ${q(dir + '/api.log')},
    'secret_key' => ${q(crypto.randomBytes(32).toString('base64'))}, 'ip_salt' => 'test', 'backup_dir' => ${q(dir + '/backups')}, 'import_dir' => ${q(dir + '/import')}, 'post_limit' => 1000, 'site_url' => 'http://localhost',
    'mail' => ['from' => ['email' => 'test@example.ch', 'name' => 'Test'], 'alerts' => ['alerts@example.ch'], 'transport' => 'file', 'file_dir' => ${q(dir + '/mail')}]];`);
  const env = { ...process.env, HM_CONFIG: config };
  execFileSync('php', [ROOT + 'api/app/bin/migrate.php'], { env, stdio: 'ignore' });
  execFileSync('php', [ROOT + 'api/app/bin/create-admin.php', ADMIN.email, ADMIN.name], { env, input: `${ADMIN.password}\n${ADMIN.password}\n`, stdio: ['pipe', 'ignore', 'inherit'] });
  const port = 19000 + Math.floor(Math.random() * 2000);
  const proc = spawn('php', ['-S', `127.0.0.1:${port}`, ROOT + 'api/dev-router.php'], { env: { ...env, PHP_CLI_SERVER_WORKERS: '4' }, stdio: 'ignore' });
  return { port, dir, close: () => proc.kill() };
}

/** Code of the authenticator app (RFC 6238); step 1 = the next one, because the API accepts each only once. */
export function totp(secret, step = 0) {
  const bits = [...secret.replace(/\s/g, '')].map((c) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.indexOf(c).toString(2).padStart(5, '0')).join('');
  const key = Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)));
  const msg = Buffer.alloc(8); msg.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000) + step));
  const h = crypto.createHmac('sha1', key).update(msg).digest(), o = h[19] & 15;
  return String((h.readUInt32BE(o) & 0x7fffffff) % 1e6).padStart(6, '0');
}

export async function start({ live = true } = {}) {
  const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'hm-crm-'));
  const demo = await serve(build(tmp, 'demo', 'mock'));
  let liveSite = null, api = null;
  if (live) {
    const dir = build(tmp, 'live', '/api');
    api = phpApi(tmp);
    liveSite = await serve(dir, api.port);
  }
  const { chromium } = playwright();
  const browser = await chromium.launch();
  return {
    demo: demo.url, live: liveSite && liveSite.url, api, browser, tmp,
    async close() { await browser.close(); demo.close(); if (liveSite) liveSite.close(); if (api) api.close(); fs.rmSync(tmp, { recursive: true, force: true }); },
  };
}
function playwright() {
  const req = createRequire(import.meta.url);
  try { return req('playwright'); } catch { return req(path.join(execFileSync('npm', ['root', '-g'], { encoding: 'utf8' }).trim(), 'playwright')); }
}

export const VIEW = {
  desk: { viewport: { width: 1360, height: 900 } },
  phone: { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true },
};

/** A page with the date fixed and repeatable ids; collects errors in page.errors. */
export async function openPage(env, view, { fixed = true, ...ctxOpts } = {}) {
  const ctx = await env.browser.newContext({ locale: 'de-CH', timezoneId: 'Europe/Zurich', ...view, ...ctxOpts });
  const page = await ctx.newPage();
  page.errors = [];
  page.on('pageerror', (e) => page.errors.push(e.message));
  page.on('console', (m) => { if (m.type() === 'error' && !/status of 4\d\d|^Blocked script execution in 'about:(srcdoc|blank)'/.test(m.text())) page.errors.push(m.text()); });
  if (fixed) {
    await page.clock.setFixedTime(new Date(NOW));
    await page.addInitScript(() => {
      let n = +(localStorage.getItem('test-seed') || 7); // goes on after a reload, so ids never repeat
      Math.random = () => { n = (n * 48271) % 2147483647; localStorage.setItem('test-seed', n); return n / 2147483647; };
    });
  }
  return page;
}

/** Opens the demo and adds what the example data does not have, so that every kind of row is on screen. */
export async function openDemo(env, view, opts) {
  const page = await openPage(env, view, opts);
  await page.goto(env.demo + '/admin/');
  await page.waitForSelector('.today', { timeout: 8000 });
  page.ids = await page.evaluate(async () => {
    const M = window.HMAdminData, by = (l, f) => M.data().contacts.filter((c) => c[f] === l)[0];
    const camp = M.upcomingCamps()[0].id, keller = by('Keller', 'lastName'), frei = by('Frei', 'lastName'), huber = by('Huber', 'lastName');
    await M.createBooking({ kind: 'interest', contactId: frei.id, children: [{ name: 'Lio', age: '9', notes: '' }], message: '' });
    const wait = await M.createBooking({ kind: 'camp', offer: camp, contactId: frei.id, children: [{ name: 'Lio', age: '9', notes: '' }], message: '' });
    await M.setWaitlist(wait.id, true);
    await M.updateContact(keller.id, { street: 'Beispielweg 4', zip: '8400', city: 'Winterthur', email2: 'keller.zwei@example.ch' });
    await M.updateContact(frei.id, { noMail: true });
    await M.createTask({ title: 'Rückruf Keller', type: 'anruf', due: M.today(), time: '16:00', contactId: keller.id, assigneeId: 'tm_demo1' });
    const done = await M.createTask({ title: 'Flyer nachbestellen', type: 'aufgabe', due: M.today(), assigneeId: 'tm_demo2' });
    await M.updateTask(done.id, { done: true });
    const gone = await M.createMember({ name: 'Nora Beispiel', role: 'Stallhilfe', phone: '+41 79 000 00 00' });
    await M.updateMember(gone.id, { active: false });
    const draft = await M.createMailing({ subject: 'Test-Rundmail', preheader: 'Vorschau', body: '# Titel\n\nLiebe Alle\n\n- Punkt\n\n> Satz\n\n**Ort:** Winterthur' });
    const b = M.data().bookings, k = (kind, st) => b.filter((x) => x.kind === kind && (!st || x.status === st))[0].id;
    await M.setStatus(k('contact'), 'neu');
    return {
      keller: keller.id, frei: frei.id, huber: huber.id, camp, draft: draft.id, inactive: gone.id,
      campPaid: k('camp', 'bezahlt'), campNew: k('camp', 'neu'), wait: wait.id, appt: k('appointment', 'gebucht'), msg: k('contact'), interest: k('interest'), pension: k('pension'),
      own: M.horses().filter((h) => h.kind === 'eigen')[0].id, boarder: M.horses().filter((h) => h.kind === 'pension')[0].id,
      task: M.tasks().filter((t) => !t.doneAt)[0].id, member: 'tm_demo2',
    };
  });
  return page;
}

export async function go(page, hash) {
  await page.evaluate((h) => { if (location.hash === h) dispatchEvent(new HashChangeEvent('hashchange')); else location.hash = h; }, hash);
  await page.waitForTimeout(40);
}
