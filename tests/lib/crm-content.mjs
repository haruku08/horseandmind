// Same-content check: what a person can read, open, press and fill in on a screen, in order.
// The list was recorded from the CRM before the new look (30 Dec 2026). Only the changes in APPROVED may differ.
import { readFileSync } from 'node:fs';

/** Runs in the browser. One line per heading, link, button, field and piece of text, in reading order. */
export function collect() {
  const out = [];
  const shown = (e) => e.checkVisibility({ visibilityProperty: true });
  const quiet = (e) => e.getAttribute('aria-hidden') === 'true' || e.tagName === 'svg' || e.tagName === 'IFRAME' || e.tagName === 'SCRIPT' || e.tagName === 'NOSCRIPT';
  const tidy = (s) => s.replace(/\s+/g, ' ').trim();
  const text = (e) => { let s = ''; for (const n of e.childNodes) { if (n.nodeType === 3) s += n.nodeValue; else if (n.nodeType === 1 && !quiet(n) && shown(n)) s += ' ' + text(n) + ' '; } return s; };
  const name = (e) => tidy(e.getAttribute('aria-label') || text(e));
  const field = (e) => {
    const lab = e.getAttribute('aria-label') || [...(e.labels || [])].map((l) => { const c = l.cloneNode(true); c.querySelectorAll('select,input,textarea,svg,[aria-hidden=true]').forEach((x) => x.remove()); return tidy([...c.childNodes].map((n) => n.textContent).join(' ')); }).join(' ');
    const val = e.tagName === 'SELECT' ? '[' + [...e.options].map((o) => (o.selected ? '*' : '') + tidy(o.textContent)).join(' | ') + ']' : e.type === 'checkbox' || e.type === 'radio' ? (e.checked ? 'an' : 'aus') : e.type === 'file' ? '' : tidy(e.value).slice(0, 60);
    return `feld ${e.tagName === 'INPUT' ? e.type : e.tagName.toLowerCase()} «${lab}»${val ? ' = ' + val : ''}${e.placeholder ? ' (' + e.placeholder + ')' : ''}${e.disabled ? ' gesperrt' : ''}`;
  };
  const walk = (e) => {
    for (const n of e.childNodes) {
      if (n.nodeType === 3) { const t = tidy(n.nodeValue); if (t) out.push('text ' + t); continue; }
      if (n.nodeType !== 1 || quiet(n)) continue;
      const file = n.matches('input[type=file]'), choice = n.matches('input[type=radio],input[type=checkbox]');
      if (!shown(n) && !file && !choice) continue;
      if (n.matches('input,select,textarea')) { if (n.type !== 'hidden' && (shown(n) || n.parentElement.checkVisibility())) out.push(field(n)); }
      else if (/^H[1-6]$/.test(n.tagName) || n.tagName === 'LEGEND') out.push(n.tagName.toLowerCase() + ' ' + name(n));
      else if (n.tagName === 'A') out.push('link ' + name(n) + ' → ' + n.getAttribute('href'));
      else if (n.tagName === 'BUTTON') out.push('knopf ' + name(n) + (n.getAttribute('aria-pressed') === 'true' ? ' (gewählt)' : '') + (n.disabled ? ' (gesperrt)' : ''));
      else if (n.tagName === 'SUMMARY') out.push('klappe ' + name(n));
      else if (n.tagName === 'LABEL' && n.control) { const c = n.querySelector('input,select,textarea'); if (c) out.push(field(c)); }
      else walk(n);
    }
  };
  const dialog = document.querySelector('dialog[open]');
  if (dialog) walk(dialog);
  else for (const sel of ['.skip', '.a-side', '.a-top', '#app']) { const e = document.querySelector(sel); if (e && shown(e)) { out.push('# ' + sel); if (sel === '.skip') out.push('link ' + name(e)); else walk(e); } }
  return out;
}

const DAY = /\b(heute \d\d:\d\d|gestern|vor \d+ Tagen|(?:(?:Mo|Di|Mi|Do|Fr|Sa|So|Heute|Morgen|Gestern), )?\d{1,2}\. (?:Jan\.|Feb\.|März|Apr\.|Mai|Juni|Juli|Aug\.|Sep\.|Okt\.|Nov\.|Dez\.)(?: \d{4})?)/g;
/** The live version uses the real clock and new secrets on every run. */
export function steady(lines) {
  return lines.map((l) => l.replace(DAY, '<Tag>').replace(/([A-Z2-7]{4} ){3,}[A-Z2-7]{1,4}/, '<Schlüssel>').replace(/otpauth:\S+/, '<App-Link>').replace(/^text [0-9a-z]{4,}-[0-9a-z-]{4,}$/i, 'text <Code>').replace(/\b\d\d:\d\d\b/g, '<Zeit>'));
}

/** Approved in spec/SPEC-crm-look.md. [screens, what, change(lines) → lines] */
export const APPROVED = [];

export function expected(screen, view, lines) {
  return APPROVED.filter(([re]) => re.test(screen)).reduce((l, [, , fn]) => fn(l.slice(), view, screen), lines);
}

/** Shortest list of removed (−) and added (+) lines. */
export function diff(a, b) {
  const n = a.length, m = b.length, t = Array.from({ length: n + 1 }, () => new Uint16Array(m + 1));
  for (let i = n - 1; i >= 0; i--) for (let j = m - 1; j >= 0; j--) t[i][j] = a[i] === b[j] ? t[i + 1][j + 1] + 1 : Math.max(t[i + 1][j], t[i][j + 1]);
  const out = [];
  for (let i = 0, j = 0; i < n || j < m;) {
    if (i < n && j < m && a[i] === b[j]) { i++; j++; } else if (j >= m || (i < n && t[i + 1][j] >= t[i][j + 1])) out.push('  − ' + a[i++]); else out.push('  + ' + b[j++]);
  }
  return out;
}

export const FIXTURE = new URL('../fixtures/crm-content.json', import.meta.url);
export const baseline = () => JSON.parse(readFileSync(FIXTURE, 'utf8'));
