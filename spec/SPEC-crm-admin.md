# Spec: crm-admin (the CRM page on real data)

Status: **draft for review** (6 Dec 2026). Module of the [capability map](capability-map.md); builds on [`backend-core`](SPEC-backend-core.md) (admin API, login, 2FA – live since 5 Dec 2026) and [`notifications`](SPEC-notifications.md) (mails – live, waiting for the switch). Product background: [`docs/crm-spec.md`](../docs/crm-spec.md).

## Objective

Manuela (and Kim) log in at **horseandmind.ch/admin/** – on the phone or the computer – and work with the real bookings: see what's new, change the status, write notes, look up a family, check camp seats, set opening hours. Everything the demo CRM on GitHub Pages shows today, but on the real database, behind password + 2FA.

**This module unlocks the switch from Zoho:** once it is live and Manuela has tried it, the camp form (and later the Erstgespräch) post to our backend instead of Zoho (`apiBase "/api"`), and the confirmation mails go out.

**Look (owner, 13 Nov 2026):** the demo CRM's design stays as it is (`admin.css`, dark sidebar / bottom tabs on phones). No redesign in this module.

## What exists

| Piece | State |
|---|---|
| CRM screens `src/assets/js/admin.js` + `admin.css` + `layout-admin.html` | built for the demo; reads `HMMock.crm` **synchronously from localStorage** |
| Admin API (`/api/auth/*`, `/api/admin/*`) | live, tested; snapshot `GET /admin/data` in the shape `admin.js` reads |
| `/admin/` page | built **only in demo builds** (mock); not on horseandmind.ch |

## Scope V1

### 1. Real data behind the existing screens
- A small data layer `HMAdminData` with the **same read functions** `admin.js` uses today (`data()`, `contact()`, `booking()`, `childrenOf()`, `bookingsOf()`, `notesOf()`, `seatsTaken()`, `availability()` …). It loads the snapshot `GET /api/admin/data` once, keeps it in memory, and reloads after every change and when the tab becomes visible again. Writes (`setStatus`, `setWaitlist`, `addNote`, `setSeats`, `setAvailability`) call the API, then reload.
- In the demo build the same layer wraps `HMMock.crm` – one `admin.js` for both.
- Errors are shown in German in the page (e.g. «Keine Verbindung – Änderung nicht gespeichert»), never silently lost.

### 2. Login
- `/admin/` without a session shows a **login screen** in the admin design: e-mail + password → 6-digit code (or a recovery code). After a 2FA reset the screen shows the QR code + recovery codes once (setup flow the API already supports).
- Session ends after 8 h idle / 30 days max (API) → back to the login screen, unsaved input kept where possible.
- «Abmelden» in the sidebar; «Passwort ändern»; for the other admin: «2FA zurücksetzen» (own password + code).
- `noindex`, never in the sitemap; `robots.txt` disallows `/admin/`.

### 3. Gaps a real CRM needs (new)
| Feature | Why |
|---|---|
| **Kontakt bearbeiten** (name, e-mail, phone, address) and **Kind bearbeiten** (name, birth year, notes) | typos in forms; e-mail change must stay unique |
| **+ Buchung** – enter a booking taken by phone/WhatsApp (camp seat, appointment, interest) for a new or existing contact; option «Bestätigung per E-Mail senden» (default off) | capability map; otherwise the CRM is incomplete |
| **Kontakt löschen** on request (revDSG): removes contact, children, bookings, notes, consents, queued/sent mails; audit log keeps only «contact #id deleted by X» | right to erasure |
| **Mail status on a booking**: sent / waiting / failed, with «Erneut senden» for failed ones | the outbox from `notifications` |
| **Duplicate protection**: the same e-mail + same camp/appointment within 10 minutes → no second booking (API answers as usual) | found in the MySQL race test (8 identical submits = 8 bookings) |

### 4. On the live site
- `/admin/` is built in **all** builds. In production it always talks to the same-origin `/api` (independent of the public forms' `apiBase`, so the CRM works while the forms still go to Zoho).
- Headers for `/admin/` via `.htaccess`: `Content-Security-Policy` (scripts/styles/fonts only from our own domain, no inline script), `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Cache-Control: no-store`.

## Not in V1 (later modules)
Zoho import (`zoho-import`), bexio link (`bexio-link`), newsletter (`newsletter`), Google Calendar (`appointments`), creating camps in the CRM (camp dates stay in `camps.json`, owner 30 Nov 2026), statistics/charts, more than two admins / roles, mails triggered by status changes.

## API additions

| Route | Does |
|---|---|
| `PATCH /admin/contacts/{id}` | edit name/e-mail/phone/address (e-mail unique → 409 «Diese E-Mail gehört schon zu …») |
| `PATCH /admin/children/{id}` | edit name/birth year/notes |
| `POST /admin/bookings` | manual booking: `contactId` or new contact fields, `kind`, `offer`/`service`+`start`, children, message, `sendMail` |
| `DELETE /admin/contacts/{id}` | erase on request; body needs `confirm: "<e-mail of the contact>"` |
| `POST /admin/mails/{id}/resend` | failed mail → pending, sent right away |
| `GET /admin/data` | + `mails` per booking (kind, status, sent_at – no bodies) |

All writes: CSRF header, audit log entry, same validation and German messages as the public forms. Public booking routes get the duplicate check.

## Testing
- API tests for every new route (incl. 401/403/409, audit rows, cascade of the delete, dedupe window).
- Contract: `admin.js` runs against both data layers – the demo keeps working on GitHub Pages.
- Browser test (Playwright, phone + desktop size): login with password + TOTP, change a status, add a note, + Buchung, edit contact, delete contact, logout; no console errors.
- Accessibility: login form labels, focus order, 44 px targets (as the rest of the site).
- Live: Kim logs in on horseandmind.ch/admin/ on the phone, creates a test booking, deletes it again.

## Boundaries
- Always: every admin write needs the session + CSRF and lands in the audit log; deleting asks for the contact's e-mail as confirmation.
- Ask first: anything that sends mails to customers from the CRM besides «Erneut senden» and the opt-in on «+ Buchung».
- Never: admin pages cached, indexed or embeddable in frames; customer data in the URL or in localStorage (the demo's localStorage stays demo-only).

## Success criteria
1. Kim and Manuela log in on their phones with password + code and see the real bookings.
2. Status change, note, waitlist toggle, seats, opening hours work and survive a reload.
3. A phone booking entered with «+ Buchung» appears in the inbox, camp seats count it.
4. A contact can be corrected and deleted on request; the delete leaves no personal data behind.
5. The demo on GitHub Pages still works unchanged.
6. Full test suite green on SQLite + MySQL; Playwright run without console errors.

## Open questions (owner)
1. **+ Buchung → Bestätigungsmail:** default **off** (Manuela usually confirms by phone/WhatsApp anyway) – OK?
2. **Kontakt löschen:** really delete (proposed), or keep an anonymised booking for statistics («Camp April 2027: 1 Buchung, Name gelöscht»)?
3. Who switches the forms from Zoho afterwards – right after Manuela has tried the CRM, or on a fixed date (e.g. after the svevatoka location is set)?
