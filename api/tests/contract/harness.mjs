// Runs the shared contract cases against any backend: (method, path, body) => Promise<{status, body}>.
import assert from 'node:assert/strict';
import fs from 'node:fs';

export const spec = JSON.parse(fs.readFileSync(new URL('./cases.json', import.meta.url), 'utf8'));

export async function runCases(t, request) {
  let slot = null;
  for (const c of spec.cases) {
    await t.test(c.name, async () => {
      let body = c.body ? JSON.parse(JSON.stringify(c.body)) : undefined;
      if (body && body.start === '$slot') {
        assert.ok(slot, 'a free slot from the /slots case');
        body.start = slot;
      }
      const res = await request(c.method, c.path, body);
      assert.equal(res.status, c.expect.status, `${c.name}: status (body ${JSON.stringify(res.body)})`);
      if (c.expect.message) assert.equal(res.body.message, c.expect.message);
      if (c.expect.error) assert.equal(res.body.error, c.expect.error);
      if (c.expect.days) {
        assert.equal(res.body.days.length, c.expect.days);
        for (const d of res.body.days) {
          assert.deepEqual(Object.keys(d), ['date', 'slots']);
          assert.match(d.date, /^\d{4}-\d{2}-\d{2}$/);
          d.slots.forEach((s) => assert.match(s, /^\d{2}:\d{2}$/));
        }
        const first = res.body.days.find((d) => d.slots.length);
        assert.ok(first, 'at least one free slot in the next days');
        slot = `${first.date}T${first.slots[0]}`;
      }
    });
  }
}

/** Opening hours the demo seeds (weekday → ranges); the PHP backend gets the same. */
export const DEMO_HOURS = { 2: [['13:30', '17:30']], 3: [['13:30', '17:30']], 5: [['09:00', '12:00'], ['13:30', '17:00']], 6: [['09:00', '12:00']] };
