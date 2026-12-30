# Capability Map: Horse & Mind CRM, booking, notifications, newsletter

Status: **proposed** (30 Nov 2026) – waiting for owner review.
Product overview and data model: [`docs/crm-spec.md`](../docs/crm-spec.md). This map is the index of the module specs in `spec/`; each module gets its own `spec/SPEC-<module-id>.md`.

| Module id | Responsibility | Depends on |
|---|---|---|
| `backend-core` | MySQL schema, PHP API for the existing booking contract, admin login + 2FA, deploy of the API outside the web root, nightly backups | — |
| `notifications` | V1 (owner, 6 Dec 2026): **email only** – client confirmations from Manuela's address + staff alerts to Manuela + info@, via the unaxus server's own mail (PHP `mail()`, no mailbox password), outbox with retries. SMS/WhatsApp later. Spec: [`SPEC-notifications.md`](SPEC-notifications.md) | backend-core |
| `crm-admin` | `/admin/` on real data: contacts, children, bookings, statuses, notes, «+ Buchung» for phone/WhatsApp bookings, CSV export, delete on request. Spec: [`SPEC-crm-admin.md`](SPEC-crm-admin.md) (approved 6 Dec 2026) | backend-core |
| `crm-structure` | CRM v2 (draft 6 Dec 2026): Heute, Buchungen with amount/paid, **Aufgaben** (calls/to-dos with due dates, assignee), Kalender, Angebote, **Stall** (own + boarding horses, vet/farrier reminders), **Team** (members, roles, assignments), timeline per contact. Spec: [`SPEC-crm-structure.md`](SPEC-crm-structure.md) | crm-admin |
| `crm-look` | New look for the CRM (proposed 30 Dec 2026): brand guidelines + Biings component structure in our own colours; look only, no new features, no API changes. Spec: [`SPEC-crm-look.md`](SPEC-crm-look.md) | crm-admin, crm-structure |
| `zoho-import` | Zoho CSV import: field mapping, dedupe by email, children/camp from misused fields, dry-run report | crm-admin |
| `appointments` | Google Calendar free/busy → slots, booking creates the event in Manuela's calendar, client gets email with .ics (replaces Calendly). Manuela has a **normal Google account** (6 Dec 2026) → service account she shares her calendar with (no Google invites to clients without Workspace – the .ics mail covers that). Owner: **later**, after crm-admin | backend-core, notifications |
| `bexio-link` | Phase A: bexio contact/invoice numbers by hand; Phase B: nightly paid-status sync | crm-admin |
| `newsletter` | Sign-up + double opt-in and consent records in our CRM; sending with **Odoo Email Marketing** («One App Free», proposed 30 Nov 2026 – to verify, see open questions); CRM exports subscribers as Odoo CSV, unsubscribes/bounces from Odoo are imported back. Fallback: phpList on unaxus with our own templates | backend-core, crm-admin |
| `switch-off` | 1–2 weeks parallel run, then cancel Zoho + Calendly | all of the above |

Build order: `backend-core` → `notifications` → `crm-admin` → `zoho-import`, `appointments` → `bexio-link` → `newsletter` → `switch-off`

## Decisions so far

- **Info mail about the move to the new stable (owner, 6 Dec 2026):** the first «mass mail» is a one-off information to existing contacts (~354) that the courses move to the new location (svevatoka, mid-December 2026) – not a marketing newsletter. Needs a sender that can handle ~354 mails (not the website's confirmation path). **Built 6 Dec 2026 as «Rundmails» in the CRM** (`Mailings.php`, migration `011_mailings.sql`): write in light markdown with live preview, template «Umzug» with Manuela's text, test mail to oneself (required after every change), then send to all contacts with a valid e-mail except unsubscribed ones (Zoho opt-outs / «Keine Rundmails» on the contact), one outbox row per person, throttled (`mail.bulk_per_hour`, default 100) and sent by the existing `send-mail.php` cron; stoppable; List-Unsubscribe by reply. No tracking. The marketing `newsletter` (double opt-in) stays a separate, later module.

- **Database:** MySQL 8.4 at unaxus (cPanel) in production; SQLite for local development and automated tests; contract tests also run once against MySQL 8.4 before each release. Queries stay portable, dialect differences in one helper.
- **Transactional email** (registration/booking confirmations, staff alerts – a few per week): our PHP app through the unaxus mail server (owner, 30 Nov 2026).
- **Newsletter:** our CRM is the master list (consent, segments). Proposed sender: Odoo Email Marketing, free plan (owner's suggestion 30 Nov 2026) – editor, templates and deliverability come with it, nothing to build or host. Sync by CSV in both directions unless the Odoo plan includes API access. Fallback if Odoo doesn't fit: phpList on unaxus with our own templates + block builder, sent in batches through unaxus SMTP.
- **SMS/WhatsApp:** the only external messaging service. SMS first, WhatsApp later behind the same interface (needs Meta business verification, own number, approved templates, client opt-in).
- **MailerSend** (owner found it, 30 Nov 2026 – for later): transactional email API by MailerLite (EU). Candidate if unaxus mail ever isn't enough for confirmations/alerts, or for delivery reports. Check at `notifications` time: price/free tier, data location, whether its SMS covers Switzerland (as far as known: US/Canada only → SMS provider still needed).
- **Mailchimp / Brevo:** set aside for now (owner prefers own hosting; ~300 contacts).

## Host facts (unaxus, checked in cPanel 30 Nov 2026)

- Server `cloud70.unaxus.net`, cPanel theme Jupiter. Home `/data/horseand`, web root `/data/horseand/public_html` → API code + config go to `/data/horseand/app` (outside the web root).
- Cron jobs available (none set up yet); PHP CLI `/usr/local/bin/php`. Cron email currently goes to the local account mailbox – set a real address with the first job.
- Email deliverability for horseandmind.ch: DKIM, SPF, PTR valid; DMARC added 30 Nov 2026 (`v=DMARC1; p=none;`) → all valid.
- MySQL 8.4.13 Community (utf8mb4), cPanel prefix `horseand_`; 3 old WordPress DBs (`horseand_wp23`, `wp369`, `wp56`) – keep until `wp-old/` is deleted.
- Website PHP 8.3 (CloudLinux PHP selector; phpMyAdmin runs 8.4.28). Extensions 30 Nov 2026: `nd_pdo_mysql` on; `sodium` cannot be enabled (selector refuses) → encryption via openssl. `nd_mysqli` got unticked in the same save – our code uses PDO only; note for a WordPress rollback from `wp-old/`: re-tick `nd_mysqli` (or `mysqli`).
- Still to ask unaxus: outgoing mail limit per hour/day.

## Deferred (V2)

- WhatsApp messages (after SMS works)
- Own newsletter sender inside the CRM (replacing phpList)
- Free drag & drop email editor
- Online payment (TWINT/card)

## Open questions (owner)

0. Odoo (check on odoo.com/pricing, not reachable from our build container): does «One App Free» cover Email Marketing without a paid second app? Monthly/daily sending limit? Sending from @horseandmind.ch with SPF/DKIM? External API on the free plan (if not: CSV sync)? Data hosting region?

1. unaxus: outgoing mail limit per hour/day (cron + deliverability done, see Host facts)?
2. SMS provider: Twilio (SMS + WhatsApp later) or ASPSMS (Swiss, SMS only)?
3. Is «Beratungsgespräch» the Erstgespräch, or do Coaching/Reitpädagogik bookings also get client messages?
4. Which @horseandmind.ch addresses and which phone numbers get staff alerts? Is email on Google Workspace or unaxus mailboxes?
5. Deploy of `~/app/` outside `public_html`: second FTP account for that folder, or manual upload?
6. Weekly Reitpädagogik groups (e.g. «Mittwoch Gr1»): own model (course with weekly slots) or treated like camps?
7. Camp dates: stay in `camps.json` (build) with seats in the DB, or move fully to the DB?
