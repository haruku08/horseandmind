# Spec Delta: crm-look (new look for the CRM) — V1

Status: **implemented, live since 30 Dec 2026** (approved by the owner). Plan: [`tasks/plan-crm-look.md`](../tasks/plan-crm-look.md). Module id `crm-look` in the [capability map](capability-map.md). Changes only the look of what [`crm-admin`](SPEC-crm-admin.md), [`crm-structure`](SPEC-crm-structure.md) and the later modules (Rundmails, imports, bounces) built; everything not mentioned here stays as specified there.

**Design source:** [Horse & Mind brand guidelines](https://claude.ai/artifact/Xa2hkA4PuigoXgssFAJomK) (30 Dec 2026): tokens, 17 components, voice. Component structure from the [Biings Design System](https://biings.design) (CC BY 4.0, credited); colours, fonts and logo are Horse & Mind's own.

## Objective

The CRM grew quickly, screen by screen. It works, but it looks uneven. This change gives it one visibly new, consistent design: clearer titles, more space, calmer cards, avatars, proper dialogs and matching loading states.

- **For:** Manuela and the second admin, every day, on phone and computer equally.
- **Success in one sentence:** it is clearly a new design, and Manuela finds everything where it was.

### Confirmed by the owner (30 Dec 2026)

1. Only the look. Same screens, content, order, functions and workflow.
2. Visibly new, not just repairs.
3. Our colours stay; nothing from the Biings palette.
4. Phone and computer count equally.
5. Approval in the demo first, then live in one step.
6. Two small changes count as look: «Termine» becomes «Kalender»; the contacts list on phones shows two lines per person.

## Current behaviour: the flaws to remove

Found in the demo build on 30 Dec 2026, 20 screens at 1360 px and 390 px.

| # | Flaw | Where | Fixed by |
|---|---|---|---|
| F1 | Amount field has no styling (24 px high, Arial): the `<input>` has no `type`, so no CSS rule matches it | `admin.js` `viewBooking`, `#f-amount` | `input` component styles every text field, whatever its type |
| F2 | Empty beige strip after the last option | `.seg` in + Buchung, + Aufgabe | Toggle tabs as wide as their options |
| F3 | Contacts table cut off at 1360 px (1126 px of content in 1046 px) | `#kontakte` | Default columns fit from 1280 px; more columns scroll with the name column fixed and a visible edge shadow |
| F4 | Up to five lines per contact on phones (row 124 px) | `#kontakte` | Two-line rows, see Contacts |
| F5 | Targets below 44 px on phones (`.btn--sm` 34, `.btn` 40, icon buttons 34–40) | all screens | 44 px on touch screens |
| F6 | 14 px text in fields: iPhones zoom in on tap | all forms | 16 px in every field |
| F7 | Selected option is black, everywhere else rose | `.seg` | One selected style: white, raised, `accent-dark` text |
| F8 | «Speichern» filled in some cards, outlined in others | Camp, Stall, Pferd, Buchung, Verfügbarkeit | Button rule below |
| F9 | Menu says «Kalender», page and back link say «Termine» | `viewAppointments`, `viewAvailability` | «Kalender» everywhere as the area's name; «Termin/Termine» stays for the appointments themselves |
| F10 | Section titles are 12 px grey capitals, weaker than the text below; boxes inside boxes | all screens | `section-title` style; one box level |
| F11 | Field borders at 1.7:1 | all forms | `grey` border, 5.6:1 |
| F12 | 16 confirmations use the browser's own window; one generic loading shape for all pages | `admin.js`, `src/pages/admin/index.html` | Modal component; four skeleton shapes |

## New behaviour

### Foundations

- **Colours, spacing, radii, shadows** exactly as in the guidelines' tokens, defined once as CSS variables. No raw colour values elsewhere, except in the Rundmail preview, which shows the e-mail's own design.
- **Type:** Plus Jakarta Sans only. Sizes: 12, 13, 14, 16, 18, 22, 28 px. Two additions to the guidelines, needed for "clearer titles":

| Style | Size | Use |
|---|---|---|
| `view-title` | 28 px / 700 (22 px below 900 px) | the one `h1` of a screen (today 22 px everywhere) |
| `section-title` | 16 px / 700, `licorice`, sentence case | card and section headings (today 12 px capitals) |

- **Space:** 32 px around the content on computers, 16 px on phones; 24 px between cards on computers, 16 px on phones; 24 px inside cards, 16 px on phones.
- **Width rules stay** (owner, 7 Dec 2026): cards span the full content width, content up to 1120 px, Kontakte and contact pages without a limit, two columns from 1180 px.

### Shell

- **Sidebar** (computer): licorice, 232 px, logo unchanged. Active item: raised ground and white text, no coloured edge. Group names in sentence case. Counts as tags, hidden at zero.
- **Top bar** and **phone tabs:** same entries in the same order. The active tab has an `accent-soft` pill behind its icon, so it is not marked by colour alone.
- **Login, password reset, 2FA set-up, invitation:** logo above one raised box, centred, on `rose-wash`.

### Components

Class names become those of the guidelines, so code and guidelines can be read side by side.

| Today | New | Notes |
|---|---|---|
| `.btn`, `.btn--ghost`, `.btn--sm`, `.btn--danger*`, `.btn-text` | `.button` + `is-primary`, `is-small`, `is-danger`, `is-text` | plain `.button` = neutral |
| `.card` | `.box.is-raised` | never inside another box |
| `.seg` | `.tabs.is-toggle` | stays a radio group in forms |
| `.chips`, `.chip` | `.tabs` with count tags | |
| `.pill--<status>`, `.tag`, `.a-badge` | `.tag` + modifier | status table below |
| `.field`, `.check`, `.search` | `.field`, `.input`, `.select`, `.checkbox`, `.radio`, `.control.has-icon` | |
| `.list--table`, `.ctable` | `.table` look, same markup idea | list rows below 900 px |
| `.dlg` + `confirm()` | `.modal-card` in `<dialog>` | |
| `.toast`, `.note-warn`, `.saved` | `.message` | |
| `.sk*` | `.has-skeleton` | |
| `.col-menu` | `.dropdown` | |
| `.bar` | `.progress` look | |
| none | `.avatar`, `.tooltip` | new |

Layout classes with no counterpart (week strip, timeline, wizard steps, in-place editing …) keep their names and take the new tokens.

**Button rule (F8).** At most one `is-primary` per screen: the action in the screen's header, or the submit button of a form page. Saving inside a card is a neutral `.button`. Destructive steps are red text on the page; the red button appears only in the dialog.

| Screen | Primary |
|---|---|
| Heute, Aufgaben | + Aufgabe |
| Buchungen | + Buchung |
| Buchung (detail) | Als bezahlt markieren, while it is unpaid |
| Kontakt | Anrufen (E-Mail when there is no number) |
| Stall / Team | + Pferd / + Person |
| Pferd, Person, Verfügbarkeit, + Buchung, + Aufgabe | the form's Speichern |
| Rundmail | the step's Weiter or Senden |
| Kontakte, Kalender, Camps, Camp, Mehr | none |

**Status tags.** Neu `is-primary` · Kontaktiert `is-warning` · Gebucht `is-light` · Bezahlt `is-success` + check · Abgeschlossen `is-wired` · Abgesagt `is-danger` + x · Warteliste `is-info`. Mail and Rundmail states use the same tags.

**Avatars.** Initials next to the name on: contacts (list, detail header, booking detail), team and assignees. Beige for contacts, rose for team. Horses keep their icon. Decorative, hidden from screen readers. No photos.

**Dialogs (F12).** One helper replaces all 16 `confirm()` calls and shares its shell with the existing bulk dialogs. The title is the question, the body names who or what is affected, the button repeats the verb. Existing wording and safeguards stay, including the typed recipient count before sending, the number of picked recipients in «Entwurf löschen», and «Trotzdem erfassen» for a full stable. Focus starts on «Abbrechen» for destructive actions; Escape cancels; focus returns to where it was. On phones the dialog sits at the bottom edge.

**Loading.** Four skeletons, chosen from the address before the data arrives: Heute, list, detail, form. The two import screens use the matching one. Buttons show `is-loading` while saving and cannot be pressed twice.

**Tooltips** replace the browser's `title` hints on icon buttons.

### Screens

Same sections in the same order (one exception: the contact buttons on a booking). Only the visible changes are listed.

| Screen | Changes |
|---|---|
| **Heute** | 28 px title with the date below; section titles with count tags; overdue as a red tag with icon and word; week strip as seven equal tiles, today in `accent-soft` |
| **Buchungen** | line tabs with counts; table with status last; total below the table as a calm line |
| **Buchung** | E-Mail and phone buttons at the top, as on a contact; status as toggle tabs (F2, F7); styled amount field (F1); tasks as rows directly in the card, no inner box |
| **Aufgaben** | round tick target 44 px on phones; groups with section titles |
| **Kalender, Verfügbarkeit** | renamed (F9); time fields wide enough for every time format |
| **Camps, Camp** | seats as number + progress bar; participants as rows; allergy and notes with icon in `warning-ink` |
| **Stall, Pferd** | places as key figure + progress bar |
| **Team, Person** | avatars; «CRM-Zugang» as neutral tag |
| **Kontakte (computer)** | small avatar before the name; head in sentence case; F3 |
| **Kontakte (phone)** | see below |
| **Kontakt** | header with large avatar, name, «Kontakt seit»; key figures as one box with three parts; in-place editing with the new fields |
| **Zusammenführen, Löschen** | same form look; consequences in a warning message |
| **Rundmails, Rundmail** | four steps as a step bar with check marks; preview in a `well`; progress bar with real numbers. **The e-mail itself does not change.** |
| **Unzustellbar, Nachsenden, Zoho, bexio** | same boxes, tables and messages; results grouped with count tags |
| **Konto, Mehr** | boxes and rows as elsewhere |

**Kontakte on phones (F4).** Line 1: name. Line 2: town · last activity. With checkbox and small avatar, 64 px high at most. «Spalten» stays: on phones it starts with «Ort» and «Letzte Aktivität», and whatever is switched on is added to line 2 or a further line. The phone choice is stored separately, so a person's column choice on the computer is untouched.

## Technical approach

- Plain HTML, CSS and JavaScript as today; no library, no build step beyond `build.mjs`.
- `src/assets/css/crm-components.css` (new): tokens and the components from the guidelines. `src/assets/css/admin.css`: shell, layout and CRM-only parts, rewritten on top of it.
- `src/assets/js/admin.js`: markup and class names, the dialog helper, avatar helper, skeletons. No change to data calls. `src/layout-admin.html`, `src/pages/admin/index.html`: shell and first skeleton.
- The live security policy stays as it is: files only from our own domain, no inline scripts or `<style>` blocks.
- No change to `api/`, database, `admin-data.js`, `mock-api.js`, `site.css` or the public pages.
- Biings credit in the header of `crm-components.css` and, as today, in the Impressum.

```js
// one way to ask; resolves true only when the person confirms
ask({ title: 'Aufgabe löschen?', body: '«' + task.title + '» wird gelöscht.', action: 'Löschen', danger: true })
  .then(function (ok) { if (ok) save(M.deleteTask(task.id), null, 'Aufgabe gelöscht'); });
```

Text from data always goes through `esc()`. Existing style: ES5 syntax, `'single quotes'`, small functions that return HTML strings.

## Preview and release

**Today a merge to `main` updates the demo and the live CRM at the same time**, so "approve first" needs its own preview.

1. A small change to `.github/workflows/pages.yml`: the demo site additionally builds the work branch into `/horseandmind/neu/`. The current demo stays where it is, so both can be compared. This one file is merged to `main` first and does not change the CRM.
2. The owner and Manuela click through `https://haruku08.github.io/horseandmind/neu/admin/` with example data.
3. After approval: merge, live in one step; then remove the `/neu/` build.
4. Way back: revert the merge. No data is touched, so nothing else has to be undone.

## Commands

```
Demo build:   API_BASE=mock node build.mjs
Preview:      API_BASE=mock npm run preview        → http://localhost:8080/admin/
API tests:    php api/tests/run.php
Contract:     node --test 'api/tests/contract/*.test.mjs'
Look checks:  node --test tests/crm-look.test.mjs       (new, no dependencies)
Browser run:  node tests/crm-look.browser.mjs           (new, needs a machine with Playwright; not in the deploy)
```

## Testing

- **Look checks** (static): no raw colours outside the tokens and the mail preview; every text/ground pair in the token table reaches its contrast; font sizes only from the scale; no `text-transform: uppercase`; no `confirm(` in `admin.js`; none of the replaced class names left.
- **Same-content check** (browser): before any change, record for every screen the headings, links, buttons and fields in order. Afterwards the list must be identical, except for the changes named in this spec.
- **Browser run** at 320, 390, 768, 1024, 1360 and 1920 px: no sideways page scroll, no console errors, target sizes, field text size, keyboard path through menu, dialog, dropdown and in-place editing.
- **Real workflows** in the demo: new booking, status change, amount and payment, task, in-place edit, bulk actions, merge, Rundmail through all four steps, each dialog confirmed and cancelled.
- **Login and 2FA** screens against the local PHP API, because the demo has no login.
- **By hand on an iPhone** by the owner: tapping a field does not zoom.

## Success criteria

1. F1–F12 are gone, each shown with a before/after picture.
2. The same-content check passes on every screen, including Rundmail steps, imports and login.
3. Every screen uses only components and tokens from the guidelines.
4. Phones: every target at least 44 px, every field at least 16 px, at least eight contacts visible on a 390 × 844 screen (today about four).
5. Computer: at 1360 × 900 the contacts table with default columns fits, with at least ten contacts visible.
6. Text at least 4.5:1; field borders, icons and focus ring at least 3:1.
7. Each dialog works by mouse, touch and keyboard, and cancelling changes nothing.
8. With reduced motion switched on, nothing moves.
9. All existing API and contract tests stay green.
10. The owner and Manuela approve the preview.

## Boundaries

- **Always:** update the guidelines when a style changes here (first: `view-title`, `section-title`); show both phone and computer in every review; keep the demo working.
- **Ask first:** moving, renaming or removing anything not named in this spec; any merge to `main`; changes to a workflow file.
- **Never:** change data, API or stored values; weaken a confirmation before deleting or sending; send real e-mails while testing; use real customer data in screenshots or previews; use Biings' colours, logo or fonts.

## Out of scope (deferred)

- New features and changed workflows – owner: look only.
- Dark mode – not defined in the guidelines.
- Photos for horses and team – needs an upload, so a feature.
- The public website in the same components – separate decision.
- The design of e-mails – just used for «Umzug», works.
- Own calendar and time pickers – the phone's own are better.

## Decided with the approval (30 Dec 2026)

1. **Contact buttons on a booking move to the top**, under the title, as on a contact. It is the only section that changes its place.
2. **Separate preview** at `/horseandmind/neu/` next to the current demo, with one small change on `main` that does not touch the CRM.
