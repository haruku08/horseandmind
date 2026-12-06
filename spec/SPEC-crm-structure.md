# Spec: CRM structure v2 (Heute, Buchungen, Aufgaben, Stall, Team)

Status: **draft – owner decisions recorded 6 Dec 2026**, waiting for the go to build. Follows [`crm-admin`](SPEC-crm-admin.md) (live since 6 Dec 2026). Input: UI review of 6 Dec 2026 (frontend-ui-engineering), the owner's Zoho contact screen (screenshot 6 Dec 2026, not stored), Zoho field usage in [`docs/old-site.md`](../docs/old-site.md).

## Objective

Everything Zoho can track – but easier and clearer: **one list of people, one list of everything they book, and a to-do list with due dates** (calls, e-mails, camp preparation). Plus two new areas: **boarding horses (Pensionäre) in the stable** and **team management**. Usable on the phone in the stable, not only at the desk.

Principle against Zoho's clutter: **no empty fields on screen.** A contact page shows what is known (name, phone, children, horses, bookings, open to-dos, timeline); everything else stays hidden until filled in. No «Fax», «Skype-ID», «Abteilung», «Sekretär(in)» – each piece of information gets a real field with a real name.

## What Zoho does today → where it goes

| Zoho | Used for (Manuela) | New CRM |
|---|---|---|
| Kontakt + Lead-Quelle | the person, first touch | **Kontakt** (source kept) |
| Kontakt-Besitzer | who is responsible | **Zuständig** (team member) on contact, booking and to-do |
| «Twitter» | name of the child | **Kinder** (own records, linked to the parent) |
| «Fax» | **the product** (owner, 6 Dec 2026): camp + date, group, coaching, 30-min analysis; «WARTELISTE» prefix for the waitlist | **Buchung** of an Angebot (camp date, group) with **Warteliste** flag |
| Abschluss (deal) with amount + stage | what was sold, for how much, how far | **Buchung** with **Betrag**, **bezahlt** and status Neu → Kontaktiert → Gebucht → Bezahlt → Abgeschlossen. **No separate «Abschlüsse» view** (owner, 6 Dec 2026): Zoho deals are Buchungen; «Buchungen» shows Betrag, CHF total of the selection (without pensions and cancelled), Produkt/Jahr filters, search, an «Alle» chip and a CSV with amounts. The word «Abschlüsse» stays only on the Zoho-Import screen. |
| Offene / geschlossene Aktivitäten, Meetings | calls, tasks with a date | **Aufgaben** (to-dos with due date, type, done/open) |
| Notizen, E-Mails, Zeitlinie | history | **Zeitlinie** per contact: bookings, notes, sent mails, status changes, done to-dos |
| Anhänge | documents | later (contracts for boarders) – see open questions |
| Kampagnen | newsletters | `newsletter` module (Odoo) |

## What the Zoho export shows (6 Dec 2026, structure only – no personal data kept)

Exports «Kontakte» (359 rows, 50 columns) and «Abschlüsse» (333 rows, 31 columns), read for column use and value types only; files deleted from the session afterwards.

- **Contacts:** 359, 3 e-mail addresses twice. Actually used: Anrede (Frau 282, Familie 36, Herr 29, Ms./Mrs. 9), Vorname, Nachname, E-Mail, Mobil (348), postal address (≈335), Lead-Quelle (8 values: «Web From» 155, «Web: Kids Mini Camp» 100, «Web: Reitpädagogik» 38, «Web: Pferdegestütztes Coaching» 35, «… (Warteliste)» 24, …), Beschreibung = message (281), **Fax = the product** (owner: «we misused Fax for the product»; 190; 31 values like «Land der Gefühle 13.-16.07.26», «Reitpädagogik», «Warteliste Mittwoch Gr1: 13.30», and 10× the form bug «Product Name»), **Twitter = child** (68, always together with Fax), Geburtsdatum (8), Telefon privat (6). Unused: 25 of 50 columns (Titel, Abteilung, Tel., Fax-as-fax, Skype, Sekretär, alternative addresses …). E-Mail-Kündigungsoption: 1 contact opted out; 1 contact unsubscribed via an unsubscribe link on 5 Dec 2026 – both must stay opted out after the import.
- **Deals (Abschlüsse):** 333 for 250 contacts (199 contacts 1 deal, 51 contacts 2–6); 109 contacts have no deal. Deals were created 2018–2024 only (2023: 185); **since 2025 Manuela only uses the contact's «Fax» field** – so each contact shows only the latest camp, earlier ones are overwritten. Our CRM fixes that: every sign-up is its own booking.
  - Stufe: Lead 188, Closed Won 134, Waiting List 4, Closed Lost 3, Offer 3, Negotiation/Review 1.
  - Typ (offer kind): Web: Kids Mini Camp 81, Web: Reitpädagogik 50, Web: Kids Mini Camp (Warteliste) 38, Web From 35, Web: Pferdegestütztes Coaching 29, Kids Workshop, 30-Minuten Call, New Business.
  - Kampagne-Quelle = **the concrete offer** (13 values: camp dates, «Kids Intensiv Coaching», «Coaching Erwachsene», «30-Minute Call» …).
  - Betrag = price (270, 0, 360, 40, 280, 220, 110, 250 …); Wahrscheinlichkeit / Erwartete Einnahmen are Zoho's automatic forecast – not needed. Abschlussdatum 128×. «Nächster Schritt» never used, Zoho activities not exported → to-dos are new, keep them simple.
  - Owners: 2 people (Manuela, Kim).

**Mapping for the import (`zoho-import`):** Zoho contact → Kontakt (Anrede → salutation; Ms./Mrs. → Frau); Twitter → Kind; each deal → Buchung (Kampagne-Quelle/Typ → Angebot, Betrag → amount, Stufe: Lead → Neu, Offer/Negotiation → Kontaktiert, Waiting List → Warteliste, Closed Won → Abgeschlossen (past) / Gebucht (future), Closed Lost → Abgesagt; Beschreibung → message); contacts with «Fax» but no deal (2025–26) → one Buchung from the Fax value (parsed camp/date, «Warteliste» → waitlist flag, «Product Name» → unknown offer, flagged in the dry-run report). Old offers (Mini-Camp 2021–2023 etc.) become past Angebote so the history stays readable.

## Information architecture

| Area | Job of the screen | Primary action |
|---|---|---|
| **Heute** (start) | what needs me today: overdue + due to-dos, new requests, today's appointments and camp days, unpaid bookings | tick off a to-do |
| **Buchungen** (today «Anfragen») | everything booked or requested – camp, group, 1:1 appointment, boarding, message – filterable by type and status | + Buchung |
| **Aufgaben** | all to-dos: overdue / today / this week / later / done; per person (Manuela, Kim, …) | + Aufgabe |
| **Kalender** (today «Termine») | appointments, camp days, groups, stable dates in one agenda; opening hours | — |
| **Angebote** (today «Camps») | camp dates, weekly groups, 1:1 services, boarding places – seats/places, waitlist, participant list, CSV | — |
| **Stall** | own horses + boarding horses: horse, owner, box, since, monthly fee, notes | + Pensionär |
| **Kontakte** | people (parents, clients, horse owners) with children and horses | + Kontakt |
| **Team** | team members, role, contact, what they're assigned to; who has a CRM login | + Person |
| **Einstellungen** | own account, 2FA, mail recipients | — |

Navigation: **phone** bottom bar = Heute · Buchungen · Aufgaben · Kontakte · **Mehr** (Kalender, Angebote, Stall, Team, Einstellungen, Website). **Desktop** sidebar in three groups: *Arbeit* (Heute, Buchungen, Aufgaben, Kalender) · *Betrieb* (Angebote, Stall, Team) · *Verwaltung* (Kontakte, Einstellungen).

## Data model additions

| Table | Fields | Notes |
|---|---|---|
| `tasks` | id, title, type (`anruf`, `email`, `aufgabe`, `treffen`), due_at (date, optional time), done_at, contact_id?, booking_id?, offer_id?, horse_id?, assignee (team member), notes, created_by | «when should it be done»: due date drives Heute + Aufgaben; overdue highlighted |
| `team_members` | id, name, role (`leitung`, `camp`, `stall`, `admin`, free text), email, phone, active, user_id? (CRM login, optional) | a CRM user is a team member with a login; helpers without login are possible |
| `assignments` | team_member_id, offer_id? / horse_id?, role | who leads/helps at which camp/group, who cares for which horse |
| `horses` | id, name, owner_contact_id?, kind (`eigen` = our horse, `pension` = boarder), born_year, breed, notes (feeding, character, health), active | Starlett + Zappa as own horses; boarders with owner |
| boarding = **booking** kind `pension` | contact (owner), horse_id, box, start, end?, monthly amount, notes | owner decision 6 Dec 2026: boarding is a booking (shows in Buchungen, on the owner's contact and later in bexio) |
| `bookings` | + `amount_chf`, `paid_at`, `assignee_id` | the «deal» amount; price defaults from the offer |
| `contacts` | + `salutation` (Herr/Frau/Familie), `assignee_id` | as used in Zoho |

Status pipeline stays (Neu → Kontaktiert → Gebucht → Bezahlt → Abgeschlossen, + Abgesagt); each status change can suggest a to-do (e.g. «Kontaktiert» → «Nachfassen in 3 Tagen»), never automatic without a click.

## UI fixes from the review (do first, independent of the rest) – done 6 Dec 2026

1. **Horizontal scroll at 320 px** on every view – the phone top bar (logo + Demo + Zurücksetzen + Website) is wider than the screen → phone top bar = logo + «Mehr»/menu only.
2. **Touch targets under 44 px:** back link «‹ Anfragen» (28 px), logo link, one 18 px link → larger hit areas.
3. **Status control on phones** breaks into 3 + 2 with a hole → one scrollable row (or a compact select) with the same labels.
4. Skip link «Zum Inhalt» for keyboard users; empty states with a next step («Noch keine Aufgaben – + Aufgabe»); loading skeleton instead of «Wird geladen …».

## Design contract (per screen)

- Same look as today (`admin.css`, owner 13 Nov 2026): dark sidebar / bottom bar, brand colours, status pills with text (never colour only), tables from 900 px, cards for detail views.
- Detail pages: **header** (name, key facts, 1–2 actions: Anrufen, E-Mail) → **open to-dos** → **bookings** → **timeline**; editing in place, no separate «Bearbeiten» mode for single fields where possible.
- No empty fields shown; no Zoho-style two-column field dumps.
- Lists: max. 4 columns on desktop, two lines on phones; filters as tabs with counts.
- Every screen: loading, empty, error state; works at 320 / 768 / 1024 / 1440; keyboard + screen reader (labels, landmarks, focus after navigation).

## Phasing (proposal)

1. **UI fixes 1–4** – done 6 Dec 2026 (no horizontal scroll at 320–1440 px; phone top bar = icon buttons 44 px with labels for screen readers; back link + status buttons 44 px; status = one scrollable row on phones, chosen status kept in view; skip link; empty states with a next step; loading skeleton).
2. **Navigation + Heute + Aufgaben** – built 6 Dec 2026 (migration `004_tasks_team.sql`: `team_members` + `tasks`; every CRM user is a team member; to-dos with type, due date/time, assignee, link to booking/contact/camp; Heute start page; Aufgaben grouped Überfällig/Heute/Morgen/Diese Woche/Später, filter Offen/Erledigt and per person; «Nachfassen in 3 Tagen» on a booking; phone nav Heute · Buchungen · Aufgaben · Kontakte · Mehr, desktop sidebar grouped; «Anfragen» renamed «Buchungen») (to-dos with due dates on contacts/bookings/camps; assignee) – the biggest win from Zoho's «Aktivitäten».
3. **Buchungen v2** – built 6 Dec 2026 (migration `006_amounts_salutation.sql`: `bookings.amount_rp` (Rappen) + `paid_at`, `contacts.salutation`; camp sign-ups priced at camp price × children, + Buchung takes an amount; «bezahlt» and status «Bezahlt» kept in step; Heute shows «Offene Zahlungen» (status Gebucht, amount, not paid) with total; contact header with salutation, number of bookings, total and open amount; Zeitlinie per contact (bookings, payments, notes, sent mails, to-dos); CSV exports with Anrede / Betrag / Bezahlt).
4. **Team** – built 6 Dec 2026 (migration `007_assignments.sql`; people with or without CRM login: name, role, mobile, e-mail, note; deactivate instead of delete once they have to-dos or assignments; logins stay active; assignments to camps with a role; Team card on every camp page; to-dos per person; desktop sidebar «Team» under Betrieb, phone via «Mehr»).
5. **Stall** – built 6 Dec 2026 (migration `008_stable.sql`: `horses`, `settings` (stable_places = 9, owner 6 Dec 2026), bookings + `horse_id`, `box`, `period_from`/`period_to`, tasks + `horse_id`; own horses Starlett, Zappa, Icara (Icara: owner 6 Dec 2026); boarder = horse + booking kind `pension` (owner contact, box, since/until, monthly price); places shown and editable, warning before overbooking; ending a boarding finishes the booking and moves the horse to «Ehemalige»; owner deletion keeps the horse without owner; monthly boarding not counted as open payment; restore of an older backup no longer wipes newer tables).
6. **Zoho import** – built 6 Dec 2026 (migrations `009_zoho_ids.sql`, `010_import_mappings.sql`; order and mapping (owner 6 Dec 2026): first Kontakte, then Abschlüsse; after each upload a mapping step (CRM field → file column, with fill count and two examples, proposal from the expected Zoho names, required fields enforced, saved per file type, re-checked against the file before every run); files uploaded directly in the CRM (owner 6 Dec 2026; `POST /admin/import/zoho/upload`, CSV body up to 10 MB, only Zoho exports accepted) to `app/var/import/` (outside the web root), CRM «Konto & Zugänge → Zoho-Import»: Probelauf = whole import in a rolled-back transaction with a report, «Import starten» only with a backup < 26 h, files deleted afterwards; idempotent via `zoho_id`; mapping: Anrede (Ms./Mrs. → Frau), Twitter → children, Beschreibung → contact note / booking message, Fax/Kampagne-Quelle/Typ → product → camp/group offer (linked to the camps.json camp with the same start date, else a closed history offer) or «Angebot» (service), WARTELISTE / (Warteliste) / Waiting List → waitlist, Stufe → status (past → Abgeschlossen, Closed Lost → Abgesagt), Betrag → amount, contacts with «Fax» but no deal (2025–26) → one booking, «Product Name» → flagged, opt-outs → withdrawn newsletter consent; no mails sent).

## Decisions (owner, 6 Dec 2026)

1. **Boarders: basics only** – horse, owner, box, since/until, monthly price, notes. No care plan, no vet/farrier reminders, no contracts, no bexio invoices for now.
2. **Boarding = a booking** (kind `pension`, monthly amount) – visible in Buchungen and on the owner's contact.
3. **Team includes helpers without a CRM login** (camp helpers, stable help) with roles and assignments. They don't log in and see nothing themselves (V1).
4. **No morning e-mail** – to-dos live in the CRM («Heute», «Aufgaben») only.
5. Zoho «Fax» = the product → «Angebot» on each booking.
