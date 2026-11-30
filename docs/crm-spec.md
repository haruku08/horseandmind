# Spec: Horse & Mind CRM, booking and newsletter

Status: **draft for review** (29 Nov 2026). Replaces Zoho CRM and Calendly, adds a newsletter. bexio stays the accounting system.

## 1. Goal

One small system of our own, sized for a one-person business:

- every person who ever got in touch (lead) or booked something (customer) in **one contact list**, with children linked to their parent;
- per contact: **what they booked, how often, and what was invoiced and paid in bexio**;
- online booking of 1:1 sessions without Calendly, camp sign-ups with seat limits and waitlist;
- a newsletter with proper consent;
- usable by Manuela on her phone.

Success = Zoho and Calendly can be cancelled, and Manuela never has to "misuse" a field again.

## 2. Scope

| In | Out (for now) |
|---|---|
| Contacts (lead/customer), children, bookings, notes, tags | Online payment (open decision, see §10) |
| 1:1 slot booking against Google Calendar (replaces Calendly) | Accounting, invoices, dunning – stays in **bexio** |
| Camp sign-up, seat limits, waitlist | Multi-user roles beyond one admin (+ optional read-only) |
| Newsletter list + consent; sending via an email service | Building our own mass-mail sender |
| Link to bexio: contact ID, invoice number, amount, paid status | Two-way edit sync with bexio |
| Zoho CSV import, CSV export | Marketing automation / drip campaigns |

## 3. Database: MySQL (MariaDB) on unaxus – recommended

Both would work at our size (a few thousand rows for years). The deciding factors are operations on shared cPanel hosting, not performance.

| | **MySQL / MariaDB (cPanel)** | SQLite (file) |
|---|---|---|
| Setup | cPanel → MySQL Databases, 5 min | none, one file |
| Backups | included in cPanel/unaxus account backups; consistent `mysqldump` via cron | file copy while it's being written can be corrupt → needs `.backup` via cron |
| Look at data without our app | phpMyAdmin (already in cPanel) | needs a download + desktop tool |
| Safety | not reachable from the web; separate DB user with only the rights the API needs | file must live outside `public_html`, otherwise downloadable |
| Concurrency | no issue | fine at our size; file locking on shared/network storage can bite |
| Later move (e.g. to Supabase/Postgres) | standard SQL dump | equally easy |

**Proposal: MySQL/MariaDB** – it matches the 15 Nov decision, gets backed up by the host for free and Manuela/we can look into it with phpMyAdmin. The PHP code uses PDO with plain, portable SQL, so **SQLite is used for local development and automated tests** – we get the simplicity of SQLite where it helps without running it in production.

## 4. Architecture

```
Browser (static site, admin at /admin/)
   │  HTTPS, JSON (contract in CLAUDE.md, mock-api.js already speaks it)
   ▼
public_html/api/index.php   ← thin entry point only
   │  require
   ▼
~/app/  (outside web root)  PHP 8.x, no framework, Composer only if unavoidable
   ├── config.php            DB, Google, bexio, mail keys (never in git, never in dist/)
   ├── routes: public (slots, bookings, newsletter) + admin (session + 2FA)
   └── jobs/ (cPanel cron)   bexio sync, reminders, backups, newsletter sync
   │
   ├── MariaDB (cPanel)
   ├── Google Calendar API   free/busy + create event (replaces Calendly)
   ├── bexio API             contacts + invoices (read status, optional create draft)
   └── Email service         transactional + newsletter (see §7)
```

The frontend switches from `apiBase: "mock"` to `apiBase: "/api"`. `mock-api.js` stays for the GitHub Pages demo.

## 5. Data model

One `contacts` table for everyone – no Zoho-style "convert lead to contact". Whether someone is a lead or a customer is **derived**, not typed in:

- **Lead**: no booking with status Gebucht/Bezahlt/Abgeschlossen yet
- **Kunde**: at least one such booking
- **Ehemalig** (optional view): last booking older than 18 months

Tables (all with `created_at`, `updated_at`):

| Table | Key fields |
|---|---|
| `contacts` | id, salutation (Herr/Frau/Familie), first_name, last_name, email (unique, lower-case), phone, street, zip, city, source (first touch, e.g. `web:kids-camp`), tags, **bexio_contact_id**, zoho_id (import), notes_summary, deleted_at |
| `children` | id, contact_id → contacts, first_name, birth_year (instead of age, ages change), notes |
| `services` | id (`erstgespraech`, `coaching`, `reitpaedagogik`, `wingwave`, `ruhe-im-chaos`, `kids-coaching`, …), name, kind (`appointment`/`course`/`camp`), duration_min, bookable_online |
| `camps` | id, title, date_from, date_to, seats, price_chf, status — replaces `camps.json` once the API is live (build can fetch it) |
| `bookings` | id, contact_id, service_id, camp_id (nullable), start (Swiss time), status, waitlist, source, message, **details JSON** (any extra form fields – the end of "misused fields"), google_event_id, **bexio_invoice_id, bexio_invoice_no, amount_chf, paid_at** |
| `booking_children` | booking_id, child_id (a camp booking can cover siblings) |
| `notes` | id, contact_id, booking_id (nullable), text, created_at |
| `consents` | id, contact_id, type (`agb`, `privacy`, `newsletter`), given_at, withdrawn_at, source, ip_hash, double_opt_in_at |
| `users` | admin login: email, password hash (argon2id), TOTP secret, recovery codes |
| `audit_log` | who changed what, when (status changes, deletes, imports) |
| `sync_log` | bexio / newsletter / Google sync runs and errors |

Booking status stays as in the demo: **Neu → Kontaktiert → Gebucht → Bezahlt → Abgeschlossen**, plus **Abgesagt**. "Bezahlt" can be set automatically from bexio (§6).

Numbers shown per contact (computed, not stored): bookings total, bookings per service, first/last booking, invoiced CHF, paid CHF, open CHF.

## 6. bexio – keep separate, link by IDs

bexio stays the source of truth for money (PostFinance connection, invoices, bookkeeping). The CRM only stores **references and a cached copy of amount and paid status**.

Phase A (manual, works from day one):
- In the CRM booking, Manuela types the bexio invoice number. The contact gets the bexio contact number once.

Phase B (bexio API, personal access token, read-mostly):
- **Nightly cron**: for every booking with an invoice ID, read the invoice from bexio → update `amount_chf`, `paid_at`; paid → status Bezahlt.
- **Button "In bexio anlegen"** on a contact: creates/looks up the bexio contact (match by email), stores `bexio_contact_id`.
- Optional **"Rechnungsentwurf in bexio"** on a booking: creates a *draft* invoice with the right article/price; Manuela checks and sends it in bexio as today.
- Never delete or change invoices from the CRM.

Result: on the contact page Manuela sees "4 Buchungen · CHF 1'240 verrechnet · CHF 1'240 bezahlt", each linked to the bexio invoice.

Needed from owner: bexio plan (API access is included in the paid plans – to confirm for ours), a personal access token, the bexio articles we invoice (Coaching, Camp, Reitpädagogik …).

## 7. Newsletter

Principle: **the list and the consent live in our CRM**, sending goes through a service (deliverability, unsubscribe handling, bounce handling – not something to build on shared hosting).

- Sign-up form on the site (footer + /danke/) with **double opt-in**; checkbox "Newsletter" on camp/booking forms (unticked by default).
- Consent with date, source and opt-in confirmation in `consents` (revDSG/GDPR proof).
- Sync subscribed contacts to the service's list via API (cron + on change); unsubscribes from the service come back via webhook → `withdrawn_at`.
- Segments from CRM data: "Eltern Kids-Camp", "Erwachsene Coaching", "Kunden", "Leads".

Service – proposal **Brevo** (EU company and EU hosting, newsletter editor Manuela can use herself, transactional emails in the same account, free tier for small lists). Then we use Brevo also for booking confirmations/reminders instead of Resend – one service, one DPA. Swiss alternative: **mailXpert** (data in Switzerland, paid). Prices/limits to check at decision time.

## 8. Replacing Calendly

As planned in CLAUDE.md §6: `/api/slots` reads Manuela's free/busy from Google Calendar inside her configured working hours per service, `POST /bookings/appointment` creates the calendar event (with Google Meet / phone note for the Erstgespräch) and sends the client a confirmation + `.ics`. Rules: minimum notice (e.g. 24 h), buffer between sessions, max. days ahead (21), cancellation link in the email (AGB: 24 h).

Needed from owner: which Google calendar(s), working hours per service, Erstgespräch length (Calendly today: 30 min).

## 9. Security & privacy (shared hosting)

- API code and config outside `public_html`; only `api/index.php` is public.
- PDO prepared statements only; DB user without DROP/GRANT.
- Admin: password + TOTP 2FA, session cookie `Secure; HttpOnly; SameSite=Strict`, CSRF token, lock-out after failed logins.
- Public endpoints: honeypot `company`, rate limit per IP (DB table), input length limits.
- Nightly encrypted `mysqldump`, keep 30 days, one copy off the host (e.g. Manuela's Drive).
- Datenschutz page: add own DB at unaxus, Google Calendar, bexio link, newsletter service; remove Zoho/Calendly after switch-off.
- Delete function per contact (right to erasure) – keeps only what bookkeeping requires (bexio has the invoices anyway).

## 10. Open decisions (owner)

1. MySQL (proposed) or SQLite in production?
2. Newsletter service: Brevo (proposed) or mailXpert (Swiss-hosted)?
3. bexio: Phase A only, or also Phase B (API)? Which bexio plan, API token?
4. Online payment: no (invoice via bexio as today) or yes (TWINT/card via e.g. Stripe/Payrexx)?
5. Should the CRM know about bookings Manuela takes by phone/WhatsApp? (Proposal: yes, "+ Buchung" in admin.)
6. Second login (read-only) needed?

## 11. Phases & acceptance

| Phase | Delivers | Done when |
|---|---|---|
| **1 Backend core** | DB schema, PHP API for the existing contract, admin login + 2FA, CRM screens on real data | camp sign-up on staging lands in the DB, visible and editable in `/admin/` on a phone |
| **2 Zoho import** | CSV import with field mapping from `docs/old-site.md`, dedupe by email, children from "Twitter", camp/waitlist from "Fax", dry-run report | report reviewed by Manuela; counts match Zoho export |
| **3 Calendly replacement** | Google free/busy slots, event creation, confirmation/reminder emails | test booking creates a calendar event + email; Calendly link removed |
| **4 bexio link** | Phase A fields, then Phase B sync | paid invoice in bexio shows Bezahlt in CRM next morning |
| **5 Newsletter** | sign-up + double opt-in, sync, segments, unsubscribe webhook | test subscriber receives a newsletter, unsubscribes, CRM shows withdrawn |
| **6 Switch-off** | 1–2 weeks parallel run, then cancel Zoho + Calendly | no new leads in Zoho for 2 weeks |

Testing: PHPUnit (or plain PHP test script, keeping dependencies minimal) against SQLite; the same API contract tests run against `mock-api.js` so demo and backend stay in sync.
