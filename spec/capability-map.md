# Capability Map: Horse & Mind CRM, booking, notifications, newsletter

Status: **proposed** (30 Nov 2026) – waiting for owner review.
Product overview and data model: [`docs/crm-spec.md`](../docs/crm-spec.md). This map is the index of the module specs in `spec/`; each module gets its own `spec/SPEC-<module-id>.md`.

| Module id | Responsibility | Depends on |
|---|---|---|
| `backend-core` | MariaDB schema, PHP API for the existing booking contract, admin login + 2FA, deploy of the API outside the web root, nightly backups | — |
| `notifications` | Staff alerts (email + SMS, later WhatsApp) on every new lead/booking; client confirmations (email + SMS) with date; sent through unaxus SMTP + one SMS provider | backend-core |
| `crm-admin` | `/admin/` on real data: contacts, children, bookings, statuses, notes, «+ Buchung» for phone/WhatsApp bookings, CSV export, delete on request | backend-core |
| `zoho-import` | Zoho CSV import: field mapping, dedupe by email, children/camp from misused fields, dry-run report | crm-admin |
| `appointments` | Google Calendar free/busy → slots, booking creates the event (staff invited), client gets email + SMS (replaces Calendly) | backend-core, notifications |
| `bexio-link` | Phase A: bexio contact/invoice numbers by hand; Phase B: nightly paid-status sync | crm-admin |
| `newsletter` | Double opt-in, consent records, our own branded templates + block builder in `/admin/`, sending via phpList through unaxus SMTP (batched), unsubscribe/bounce back to the CRM | backend-core, crm-admin |
| `switch-off` | 1–2 weeks parallel run, then cancel Zoho + Calendly | all of the above |

Build order: `backend-core` → `notifications` → `crm-admin` → `zoho-import`, `appointments` → `bexio-link` → `newsletter` → `switch-off`

## Decisions so far

- **Database:** MariaDB/MySQL at unaxus (cPanel) in production; SQLite for local development and automated tests; contract tests also run once against MariaDB before each release. Queries stay portable, dialect differences in one helper.
- **Newsletter:** our CRM is the master list (consent, segments). phpList on unaxus as sending engine, our own HTML templates and a block builder (fixed blocks, not free drag & drop). Sending through unaxus SMTP in batches below the host's limit. If syncing CRM ↔ phpList becomes a burden, the CRM sends itself and phpList is dropped.
- **SMS/WhatsApp:** the only external messaging service. SMS first, WhatsApp later behind the same interface (needs Meta business verification, own number, approved templates, client opt-in).
- **Mailchimp / Brevo:** set aside for now (owner prefers own hosting; ~300 contacts).

## Deferred (V2)

- WhatsApp messages (after SMS works)
- Own newsletter sender inside the CRM (replacing phpList)
- Free drag & drop email editor
- Online payment (TWINT/card)

## Open questions (owner)

1. unaxus: PHP + MariaDB versions, cron jobs allowed, outgoing mail limit per hour/day; SPF/DKIM/DMARC active (cPanel → Email Deliverability)?
2. SMS provider: Twilio (SMS + WhatsApp later) or ASPSMS (Swiss, SMS only)?
3. Is «Beratungsgespräch» the Erstgespräch, or do Coaching/Reitpädagogik bookings also get client messages?
4. Which @horseandmind.ch addresses and which phone numbers get staff alerts? Is email on Google Workspace or unaxus mailboxes?
5. Deploy of `~/app/` outside `public_html`: second FTP account for that folder, or manual upload?
6. Weekly Reitpädagogik groups (e.g. «Mittwoch Gr1»): own model (course with weekly slots) or treated like camps?
7. Camp dates: stay in `camps.json` (build) with seats in the DB, or move fully to the DB?
