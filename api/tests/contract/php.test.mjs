// Contract cases against the PHP API, served by `php -S` with a fresh SQLite file.
import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { spawn, execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { runCases, spec, DEMO_HOURS } from './harness.mjs';

const api = fileURLToPath(new URL('../../', import.meta.url));
const port = 18000 + Math.floor(Math.random() * 1000);

function setup() {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'hm-contract-'));
  const camps = path.join(dir, 'camps.json');
  fs.writeFileSync(camps, JSON.stringify({ camps: spec.camps }));
  const config = path.join(dir, 'config.php');
  fs.writeFileSync(config, `<?php return ${phpArray({
    db: { dsn: `sqlite:${path.join(dir, 'db.sqlite')}` },
    camps_json: camps,
    log_file: path.join(dir, 'api.log'),
    post_limit: 1000,
  })};`);
  // Migrate, sync camps and give the backend the demo's opening hours
  execFileSync('php', ['-r', `
    require '${api}app/bootstrap.php';
    $app = new App(hm_config());
    $app->migrate();
    (new Offers($app->db()))->syncCamps(json_decode(file_get_contents('${camps}'), true)['camps']);
    $app->db()->pdo->exec('DELETE FROM availability');
    foreach (json_decode('${JSON.stringify(DEMO_HOURS)}', true) as $wd => $ranges) {
      foreach ($ranges as [$from, $to]) { $app->db()->insert('availability', ['weekday' => (int) $wd, 'time_from' => $from, 'time_to' => $to]); }
    }`], { env: { ...process.env, HM_CONFIG: config } });
  return { dir, config };
}

function phpArray(o) {
  return '[' + Object.entries(o).map(([k, v]) => `'${k}' => ` + (typeof v === 'object' ? phpArray(v) : typeof v === 'number' ? v : `'${String(v).replace(/'/g, "\\'")}'`)).join(', ') + ']';
}

async function waitForServer() {
  for (let i = 0; i < 50; i++) {
    try { await fetch(`http://127.0.0.1:${port}/api/offers`); return; } catch { await new Promise((r) => setTimeout(r, 100)); }
  }
  throw new Error('php -S did not start');
}

test('contract: PHP API', async (t) => {
  const { dir, config } = setup();
  const server = spawn('php', ['-S', `127.0.0.1:${port}`, path.join(api, 'dev-router.php')], { env: { ...process.env, HM_CONFIG: config }, stdio: 'ignore' });
  t.after(() => { server.kill(); fs.rmSync(dir, { recursive: true, force: true }); });
  await waitForServer();
  await runCases(t, async (method, p, body) => {
    const res = await fetch(`http://127.0.0.1:${port}/api${p}`, {
      method, headers: body ? { 'Content-Type': 'application/json' } : {}, body: body ? JSON.stringify(body) : undefined,
    });
    assert.match(res.headers.get('content-type') || '', /application\/json/);
    return { status: res.status, body: await res.json() };
  });
});
