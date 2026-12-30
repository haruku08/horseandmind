// Browser run for the CRM's look (needs Playwright; not part of the deploy).
//   node tests/crm-look.browser.mjs                     content check on all screens, phone and computer
//   node tests/crm-look.browser.mjs --only=kontakt      only screens whose name contains "kontakt"
//   node tests/crm-look.browser.mjs --shots=<folder>    also a picture of every screen
//   node tests/crm-look.browser.mjs --record            write the baseline again (only from the approved build!)
import fs from 'node:fs';
import path from 'node:path';
import { start, openDemo, openPage, VIEW } from './lib/crm-env.mjs';
import { DEMO, LIVE } from './lib/crm-screens.mjs';
import { collect, steady, expected, diff, baseline, FIXTURE } from './lib/crm-content.mjs';

const arg = (n) => { const a = process.argv.find((x) => x === '--' + n || x.startsWith('--' + n + '=')); return a ? a.split('=')[1] || true : null; };
const RECORD = arg('record'), ONLY = arg('only'), SHOTS = arg('shots');
const known = RECORD ? {} : baseline();
const env = await start();
const seen = {}, bad = [];
if (SHOTS) fs.mkdirSync(SHOTS, { recursive: true });

async function run(view, list, page, tidy) {
  for (const [name, open] of list) {
    const key = view + '/' + name;
    try { await open(page); } catch (e) { bad.push(`${key}: not reachable – ${e.message.split('\n')[0]}`); if (list === LIVE) break; continue; }
    const lines = tidy(await page.evaluate(collect));
    seen[key] = lines;
    if (SHOTS && (!ONLY || name.includes(ONLY))) await page.screenshot({ path: path.join(SHOTS, `${view}-${name}.png`), fullPage: true });
    if (!RECORD && (!ONLY || name.includes(ONLY))) {
      if (!known[key]) { bad.push(`${key}: not in the baseline`); continue; }
      const d = diff(expected(name, view, known[key]), lines);
      if (d.length) bad.push(`${key}\n${d.join('\n')}`);
    }
  }
  for (const e of new Set(page.errors)) bad.push(`${view}: error in the page – ${e}`);
}
try {
  // one after the other for the live version: the two runs share one local database
  await Promise.all([
    ...Object.keys(VIEW).map(async (v) => run(v, DEMO, await openDemo(env, VIEW[v]), (l) => l)),
    (async () => { const p = await openPage(env, VIEW.desk, { fixed: false }); await p.goto(env.live + '/admin/'); await run('desk', LIVE, p, steady); })(),
  ]);
} finally { await env.close(); }

if (RECORD) {
  if (bad.length) { console.error(bad.join('\n')); process.exit(1); }
  fs.writeFileSync(FIXTURE, JSON.stringify(Object.fromEntries(Object.keys(seen).sort().map((k) => [k, seen[k]])), null, 1) + '\n');
  console.log(`Recorded ${Object.keys(seen).length} screens.`);
} else {
  console.log(bad.length ? bad.join('\n') + `\n\n${bad.length} of ${Object.keys(seen).length} screens differ` : `Content check: ${Object.keys(seen).length} screens, all the same.`);
  process.exitCode = bad.length ? 1 : 0;
}
