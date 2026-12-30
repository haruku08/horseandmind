// Every screen and state of the CRM, in the order the browser run walks through them.
// Each entry: [name, how to get there]. The content list (tests/fixtures/crm-content.json) uses these names.
import path from 'node:path';
import { go, ADMIN, ROOT, totp } from './crm-env.mjs';

const click = async (p, sel) => { await p.locator(sel).first().click({ timeout: 8000 }); await p.waitForTimeout(40); };
const choose = async (p, name, value) => { await p.evaluate(([n, v]) => { const i = document.querySelector(`input[name="${n}"][value="${v}"]`); i.checked = true; i.dispatchEvent(new Event('change', { bubbles: true })); }, [name, value]); await p.waitForTimeout(40); };

export const DEMO = [
  ['heute', (p) => go(p, '#heute')],
  ['buchungen', (p) => go(p, '#anfragen')],
  ['buchungen-alle', (p) => click(p, '[data-filter="alle"]')],
  ['buchungen-gefiltert', async (p) => { await p.locator('[data-b-filter="year"]').selectOption({ index: 1 }); await p.waitForTimeout(40); }],
  ['buchungen-leer', async (p) => { await click(p, '[data-action="b-filter-reset"]'); await p.fill('#b-q', 'zzzz'); await p.waitForTimeout(320); }],
  ['buchung-camp-bezahlt', async (p) => { await p.fill('#b-q', ''); await p.waitForTimeout(320); await go(p, '#anfrage/' + p.ids.campPaid); }],
  ['buchung-camp-neu', (p) => go(p, '#anfrage/' + p.ids.campNew)],
  ['buchung-warteliste', (p) => go(p, '#anfrage/' + p.ids.wait)],
  ['buchung-termin', (p) => go(p, '#anfrage/' + p.ids.appt)],
  ['buchung-nachricht', (p) => go(p, '#anfrage/' + p.ids.msg)],
  ['buchung-interesse', (p) => go(p, '#anfrage/' + p.ids.interest)],
  ['buchung-pension', (p) => go(p, '#anfrage/' + p.ids.pension)],
  ['buchung-neu-camp', (p) => go(p, '#neu')],
  ['buchung-neu-termin', (p) => choose(p, 'kind', 'appointment')],
  ['buchung-neu-kontakt', async (p) => { await choose(p, 'kind', 'interest'); await go(p, '#neu/' + p.ids.keller); await choose(p, 'kind', 'camp'); }],
  ['aufgaben', (p) => go(p, '#aufgaben')],
  ['aufgaben-erledigt', (p) => click(p, '[data-task-filter="erledigt"]')],
  ['aufgabe-neu', async (p) => { await click(p, '[data-task-filter="offen"]'); await go(p, '#aufgabe-neu'); }],
  ['aufgabe', (p) => go(p, '#aufgabe/' + p.ids.task)],
  ['kalender', (p) => go(p, '#termine')],
  ['verfuegbarkeit', (p) => go(p, '#verfuegbarkeit')],
  ['camps', (p) => go(p, '#camps')],
  ['camp', (p) => go(p, '#camp/' + p.ids.camp)],
  ['stall', (p) => go(p, '#stall')],
  ['pferd-pension', (p) => go(p, '#pferd/' + p.ids.boarder)],
  ['pferd-eigen', (p) => go(p, '#pferd/' + p.ids.own)],
  ['pferd-neu', (p) => go(p, '#pferd-neu')],
  ['pferd-neu-eigen', (p) => choose(p, 'hkind', 'eigen')],
  ['team', async (p) => { await choose(p, 'hkind', 'pension'); await go(p, '#team'); }],
  ['person', (p) => go(p, '#person/' + p.ids.member)],
  ['person-inaktiv', (p) => go(p, '#person/' + p.ids.inactive)],
  ['person-neu', (p) => go(p, '#person-neu')],
  ['kontakte', (p) => go(p, '#kontakte')],
  ['kontakte-spalten', (p) => click(p, '.dropdown > summary')],
  ['kontakte-suche', async (p) => { await p.keyboard.press('Escape'); await p.fill('#q', 'winter'); await p.waitForTimeout(60); }],
  ['kontakte-auswahl', async (p) => { await p.fill('#q', ''); await p.waitForTimeout(60); await click(p, 'input[data-sel-all]'); }],
  ...['mail', 'rundmail', 'task', 'edit', 'delete'].map((a) => ['kontakte-dialog-' + a, async (p) => {
    await p.evaluate(() => { const c = document.querySelector('dialog[open] [data-dlg-close]'); if (c) c.click(); });
    await p.waitForTimeout(30); await click(p, `[data-bulk-act="${a}"]`);
  }]),
  ['kontakt', async (p) => { await p.keyboard.press('Escape'); await click(p, '[data-bulk-act="clear"]'); await go(p, '#kontakt/' + p.ids.keller); }],
  ...['name', 'email', 'email2', 'phone', 'address', 'child'].map((k) => ['kontakt-bearbeiten-' + k, async (p) => {
    await p.evaluate(() => { const c = document.querySelector('[data-action="ie-cancel"]'); if (c) c.click(); });
    await click(p, `[data-ie-key="${k}"] [data-action="ie-open"]`);
  }]),
  ['kontakt-wenig', async (p) => { await click(p, '[data-action="ie-cancel"]'); await go(p, '#kontakt/' + p.ids.huber); }],
  ['kontakt-zusammenfuehren', (p) => go(p, '#kontakt-zusammenfuehren/' + p.ids.keller)],
  ['kontakt-zusammenfuehren-suche', async (p) => { await p.fill('[data-merge-search]', 'e'); await p.waitForTimeout(40); }],
  ['kontakt-loeschen', async (p) => { await p.fill('[data-merge-search]', ''); await go(p, '#kontakt-loeschen/' + p.ids.keller); }],
  ['rundmails', (p) => go(p, '#rundmails')],
  ['rundmail-1-text', (p) => go(p, `#rundmail/${p.ids.draft}/text`)],
  ['rundmail-2-empfaenger', (p) => go(p, `#rundmail/${p.ids.draft}/empfaenger`)],
  ['rundmail-2-auswahl', async (p) => { await choose(p, 'pick-mode', 'pick'); await click(p, '[data-action="pick-all"]'); }],
  ['rundmail-3-test', async (p) => { await click(p, '[data-action="pick-save"]'); await go(p, `#rundmail/${p.ids.draft}/test`); }],
  ['rundmail-4-nicht-bereit', (p) => go(p, `#rundmail/${p.ids.draft}/senden`)],
  ['rundmail-3-gesendet', async (p) => { await go(p, `#rundmail/${p.ids.draft}/test`); await click(p, '[data-action="mailing-test"]'); await p.waitForTimeout(60); }],
  ['rundmail-4-bereit', (p) => go(p, `#rundmail/${p.ids.draft}/senden`)],
  ['rundmail-versand', async (p) => { await p.evaluate((id) => { const M = window.HMAdminData, m = M.mailings().filter((x) => x.id === id)[0]; return M.sendMailing(id, m.reach.recipients); }, p.ids.draft); await go(p, '#rundmails'); await go(p, '#rundmail/' + p.ids.draft); }],
  ['nachsenden', (p) => go(p, '#nachsenden/' + p.ids.draft)],
  ['nachsenden-pruefung', async (p) => { await p.fill('textarea[name=text]', 'sandra.keller@example.ch  outgoing mail suspension  Message discarded'); await click(p, 'button[type=submit]'); await p.waitForTimeout(60); }],
  ['unzustellbar', (p) => go(p, '#unzustellbar')],
  ['unzustellbar-pruefung', async (p) => { await p.fill('textarea[name=text]', 'sandra.keller@example.ch unknown user\nkeller.zwei@example.ch\nnadine.frei@example.ch\nfremd@example.ch\nmailer-daemon@example.ch'); await click(p, 'button[type=submit]'); await p.waitForTimeout(60); }],
  ['import', (p) => go(p, '#import')],
  ['bexio', (p) => go(p, '#bexio')],
  ['konto', (p) => go(p, '#konto')],
  ['mehr', (p) => go(p, '#mehr')],
  ['nicht-gefunden', (p) => go(p, '#kontakt/c_gibtesnicht')],
];

const FIX = path.join(ROOT, 'api/tests/fixtures');
const submit = async (p, sel = 'button[type=submit]') => { await p.locator(sel).first().click({ timeout: 8000 }); await p.waitForTimeout(80); };
/** Login, 2FA and the two import screens exist only in the live version (local PHP API, example data). */
export const LIVE = [
  ['login', (p) => p.waitForSelector('[data-login="password"]')],
  ['login-falsch', async (p) => { await p.fill('#f-email', ADMIN.email); await p.fill('#f-password', 'falsch-falsch-falsch'); await submit(p); await p.waitForSelector('[data-error]:not([hidden])'); }],
  ['login-passwort-vergessen', (p) => click(p, '[data-login-action="forgot"]')],
  ['login-link-gesendet', async (p) => { await submit(p); await p.waitForSelector('[role=status]'); }],
  ['login-2fa-einrichten', async (p) => { await click(p, '[data-login-action="back"]'); await p.fill('#f-email', ADMIN.email); await p.fill('#f-password', ADMIN.password); await submit(p); await p.waitForSelector('[data-login="code"]'); p.secret = (await p.locator('.key').first().textContent()).trim(); await p.waitForTimeout(200); }],
  ['login-code-falsch', async (p) => { await p.fill('#f-code', '000000'); await submit(p); await p.waitForSelector('[data-error]:not([hidden])'); }],
  ['live-heute', async (p) => { await p.fill('#f-code', totp(p.secret)); await submit(p); await p.waitForSelector('.today'); }],
  ['live-konto', (p) => go(p, '#konto')],
  ['live-konto-einladung', async (p) => { await p.fill('#f-inviteName', 'Zweite Person'); await p.fill('#f-inviteEmail', 'zweite.person@example.ch'); await submit(p, '[data-form=invite] button[type=submit]'); await p.waitForSelector('[data-action="invite-revoke"]'); await p.waitForTimeout(80); }],
  ['live-import', async (p) => { await go(p, '#import'); await p.waitForSelector('[data-upload]'); }],
  ['live-import-kontakte', async (p) => { await p.setInputFiles('[data-upload="contacts"]', path.join(FIX, 'zoho/Kontakte_2026_12_06.csv')); await p.waitForSelector('[data-form=mapping]'); await submit(p, '[data-form=mapping] button[type=submit]'); await p.waitForTimeout(300); }],
  ['live-import-abschluesse', async (p) => { await p.setInputFiles('[data-upload="deals"]', path.join(FIX, 'zoho/Abschluesse_2026_12_06.csv')); await p.waitForSelector('[data-type=deals]'); await submit(p, '[data-type=deals] button[type=submit]'); await p.waitForTimeout(300); }],
  ['live-import-probelauf', async (p) => { await click(p, '[data-action="import-dry"]'); await p.waitForSelector('[data-action="import-run"]'); }],
  ['live-bexio', async (p) => { await go(p, '#bexio'); await p.waitForSelector('[data-bexio-upload]', { state: 'attached' }); }],
  ['live-bexio-datei', async (p) => { await p.setInputFiles('[data-bexio-upload]', path.join(FIX, 'bexio/bexio_adressen.csv')); await p.waitForSelector('[data-action="bexio-file-delete"]'); }],
  ['live-bexio-probelauf', async (p) => { await click(p, '[data-action="bexio-dry"]'); await p.waitForSelector('[data-action="bexio-run"]'); }],
];
