// Look checks for the CRM (spec/SPEC-crm-look.md): node --test tests/crm-look.test.mjs   – no dependencies.
import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (p) => { const f = new URL('../' + p, import.meta.url); return fs.existsSync(f) ? fs.readFileSync(f, 'utf8') : ''; };
const bare = (s) => s.replace(/\/\*[\s\S]*?\*\//g, (m) => m.replace(/[^\n]/g, ' ')); // without comments, same line numbers
const COMP = bare(read('src/assets/css/crm-components.css')), ADMIN = bare(read('src/assets/css/admin.css'));
const JS = read('src/assets/js/admin.js'), PAGE = read('src/pages/admin/index.html'), LAYOUT = read('src/layout-admin.html');
const root = (/:root\s*\{([\s\S]*?)\n\}/.exec(COMP) || ['', ''])[1];
const token = Object.fromEntries([...root.matchAll(/--([\w-]+):\s*([^;]+);/g)].map((m) => [m[1], m[2].trim()]));
// The Rundmail preview shows the e-mail's own design, so its colours and sizes are the e-mail's.
const SCREENS = JS.replace(/function mailPreview\(m\)[\s\S]*?\n  \}\n/, '');
const lines = (text, re) => text.split('\n').flatMap((l, i) => (re.test(l) ? [`${i + 1}: ${l.trim().slice(0, 110)}`] : []));

test('colours are defined once, as tokens', () => {
  assert.ok(Object.keys(token).length > 20, 'tokens in crm-components.css');
  const re = /#[0-9a-f]{3,8}\b(?!["'/])|rgba?\(|hsla?\(/i;
  assert.deepEqual(lines(COMP.replace(root, root.replace(/[^\n]/g, ' ')), re), [], 'crm-components.css');
  assert.deepEqual(lines(ADMIN, re), [], 'admin.css');
  assert.deepEqual(lines(SCREENS.replace(/&#39;/g, ''), /#[0-9A-F]{6}\b|rgba?\(/), [], 'admin.js');
});

test('every colour used is a token that exists', () => {
  const used = new Set([...(COMP + ADMIN + SCREENS).matchAll(/var\(--([\w-]+)/g)].map((m) => m[1]));
  assert.deepEqual([...used].filter((n) => !(n in token)), []);
});

const lum = (hex) => { const c = hex.slice(1).match(/../g).map((h) => parseInt(h, 16) / 255).map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)); return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]; };
const contrast = (a, b) => { const [x, y] = [lum(a), lum(b)].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05); };
test('contrast: text 4.5:1, field borders, icons and focus ring 3:1', () => {
  const grounds = ['white', 'rose-wash', 'rose-tint', 'snow', 'hover', 'accent-soft'];
  const pairs = [
    ...grounds.map((g) => ['licorice', g, 4.5]), ...['white', 'rose-wash', 'rose-tint', 'snow', 'hover', 'accent-soft'].map((g) => ['grey', g, 4.5]),
    ...['white', 'rose-wash', 'rose-tint', 'hover'].map((g) => ['accent', g, 4.5]), ['accent-dark', 'accent-soft', 4.5], ['accent-dark', 'white', 4.5],
    ['white', 'accent', 4.5], ['white', 'accent-dark', 4.5], ['white', 'error-ink', 4.5], ['white', 'licorice', 4.5], ['white', 'licorice-raised', 4.5],
    ['on-dark-muted', 'licorice', 4.5], ['on-dark-muted', 'licorice-raised', 4.5], ['old-rose', 'licorice', 3], ['licorice', 'beige', 4.5], ['licorice', 'old-rose', 4.5],
    ...['success', 'warning', 'error', 'info'].flatMap((n) => [[n + '-ink', n + '-soft', 4.5], [n + '-ink', 'white', 4.5]]),
    ['grey', 'white', 3], ['accent', 'rose-wash', 3],
  ];
  const low = pairs.filter(([a, b, min]) => { assert.match(token[a] || '', /^#[0-9A-F]{6}$/i, `token --${a}`); assert.match(token[b] || '', /^#[0-9A-F]{6}$/i, `token --${b}`); return contrast(token[a], token[b]) < min; });
  assert.deepEqual(low.map(([a, b, m]) => `${a} on ${b}: ${contrast(token[a], token[b]).toFixed(2)} < ${m}`), []);
});

test('font sizes only from the scale, no capitals', () => {
  const scale = ['12px', '13px', '14px', '16px', '18px', '22px', '28px'];
  const css = COMP + '\n' + ADMIN, odd = [];
  for (const m of css.matchAll(/font(?:-size)?:\s*([^;}]+)[;}]/g)) {
    const size = /(?:^|\s)(\d*\.?\d+(?:px|em|rem))(?:\/|\s|$)/.exec(m[1]);
    if (size && !scale.includes(size[1])) odd.push(m[0]);
  }
  assert.deepEqual(odd, []);
  assert.deepEqual(lines(css, /text-transform:\s*uppercase/), []);
});

test('the browser\'s own confirm window is gone', () => { assert.deepEqual(lines(JS, /(^|[^.\w])confirm\(/), []); });
test('no browser hints (title="…") in the CRM', () => { assert.deepEqual(lines(SCREENS + LAYOUT, /(<(?!iframe|title)[^<]*\stitle="|\.title = (?!'|\())/).filter((l) => !/document\.title/.test(l)), []); });

test('every text field and select uses the field component', () => {
  const tags = [...SCREENS.matchAll(/<(input|select|textarea)\b[^>]*?(?=>|$)/gm)].map((m) => m[0]);
  const plain = tags.filter((t) => !/type="(checkbox|radio|file|hidden)"/.test(t) && !/class="[^"]*\b(input|textarea)\b/.test(t) && !/^<select/.test(t));
  assert.deepEqual(plain.map((t) => t.slice(0, 90)), []);
});

test('none of the replaced class names is left', () => {
  const old = 'btn|btn--[\\w-]+|btn-text|btn-text--danger|icon-btn|icon-btn--sm|card|card-head|seg|chips?|chip-btn|pill|pill--[\\w-]*|a-badge(?:--top)?|check|search|list--table|ctable(?:-wrap)?|dlg(?:-\\w+)?|toast(?:--error)?|note-warn|saved|sk|sk--\\w+|skeleton|col-menu(?:-panel)?|bar|a-muted|group|group-count|form-error';
  const inHtml = new RegExp(`class(?:Name)?(?:=| = )["'](?:[^"']*\\s)?(${old})(?=[\\s"'])`), inCss = new RegExp(`\\.(${old})(?![\\w-])`);
  const left = [...lines(SCREENS, inHtml).map((l) => 'admin.js ' + l), ...lines(PAGE + LAYOUT, inHtml).map((l) => 'html ' + l), ...lines(ADMIN + COMP, inCss).map((l) => 'css ' + l)];
  assert.equal(left.length, 0, `${left.length} places left, e.g.\n  ` + left.slice(0, 12).join('\n  '));
});

test('nothing moves when reduced motion is switched on', () => { assert.match(COMP, /@media \(prefers-reduced-motion: reduce\)\s*\{\s*\*[^{]*\{[^}]*animation: none !important;[^}]*transition: none !important/); });
test('Biings is credited', () => { assert.match(read('src/assets/css/crm-components.css').slice(0, 600), /Biings[\s\S]*CC BY 4\.0/); });

test('no function is defined twice', () => {
  const names = [...fs.readFileSync(new URL('../src/assets/js/admin.js', import.meta.url), 'utf8').matchAll(/^  function (\w+)/gm)].map((m) => m[1]);
  assert.deepEqual(names.filter((n, i) => names.indexOf(n) !== i), []);
});
