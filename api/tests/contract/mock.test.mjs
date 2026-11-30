// Contract cases against the demo backend (src/assets/js/mock-api.js), loaded in a sandbox.
import test from 'node:test';
import fs from 'node:fs';
import vm from 'node:vm';
import { runCases, spec, DEMO_HOURS } from './harness.mjs';

const root = new URL('../../../', import.meta.url);
const site = JSON.parse(fs.readFileSync(new URL('src/data/site.json', root), 'utf8'));
const code = fs.readFileSync(new URL('src/assets/js/mock-api.js', root), 'utf8');

function loadMock() {
  // Start empty (no example bookings) with the demo's opening hours – same state as the fresh PHP backend.
  const store = new Map([['hm-demo-v1', JSON.stringify({
    v: 1, contacts: [], children: [], bookings: [], notes: [], campSeats: {},
    availability: { hours: { 0: [], 1: [], 4: [], ...DEMO_HOURS }, blocked: [] },
  })]]);
  const ctx = {
    localStorage: { getItem: (k) => store.get(k) ?? null, setItem: (k, v) => store.set(k, String(v)), removeItem: (k) => store.delete(k) },
    HM_CONFIG: { services: site.services, timezone: site.timezone || 'Europe/Zurich', camps: spec.camps },
    addEventListener() {},
    setTimeout: (fn) => fn(), // no artificial delay in tests
    Intl, URL, Date, Math, JSON, Promise, console, String, Number, Object, Array,
  };
  ctx.window = ctx;
  vm.createContext(ctx);
  vm.runInContext(code, ctx);
  return ctx.HMMock;
}

test('contract: mock-api.js', async (t) => {
  const mock = loadMock();
  await runCases(t, (method, path, body) => mock.request(method, path, body));
});
