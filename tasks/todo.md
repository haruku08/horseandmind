# Tasks: backend-core

Plan: [`tasks/plan.md`](plan.md) · Spec: [`spec/SPEC-backend-core.md`](../spec/SPEC-backend-core.md). Status: **draft for review** (30 Nov 2026).

## Phase A – Public API

- [x] **T1 Skeleton + offers** (30 Nov 2026)
  - Acceptance: `api/` layout as in the spec; `Db` (PDO, SQLite + MySQL DSN from config, `transaction()`, `sql()` dialect helper), `Http` (JSON in/out, `HttpError`), `Router`; migration runner + `001_init.sql` (all tables of the spec); `bin/sync-offers.php` upserts `camps.json` by slug (never deletes); `GET /offers` returns upcoming offers with `seatsLeft`; own test runner `api/tests/run.php`; `api/dev-router.php`; `.gitignore` for `api/var/`, `api/app/config.php`.
  - Verify: `php api/tests/run.php` (migrations apply on empty SQLite; sync twice = same rows; `/offers` hides past camps); `php -S 127.0.0.1:8081 api/dev-router.php` + `curl /api/offers`.
  - Files: `api/public/index.php`, `api/app/bootstrap.php`, `api/app/src/{Db,Http,Router,Offers}.php`, `api/app/migrations/001_init.sql`, `api/app/bin/{migrate,sync-offers}.php`, `api/tests/run.php`, `api/dev-router.php`, `api/app/config.example.php`, `.gitignore`

- [x] **T2 Camp sign-up** (30 Nov 2026)
  - Acceptance: `POST /bookings/camp` = demo behaviour: validation + German errors, contact upsert by email, children upsert (age → birth_year, age_at_booking), `interesse`, waitlist when seats exceeded, consents rows, `details` = unknown fields (length-checked), honeypot → 201 + nothing stored, rate limit 5/10 min/IP → 429.
  - Verify: API tests for each branch.
  - Files: `src/{Contacts,Bookings,RateLimit}.php`, `api/tests/api/camp.php`, `api/tests/unit/contacts.php`

- [x] **T3 Slots, appointment, contact** (30 Nov 2026)
  - Acceptance: `GET /slots` = port of `freeSlots` (availability, blocked days, existing appointments, 30-min steps, max 60 days); `POST /bookings/appointment` re-checks the slot in a transaction → 409 with the demo message; `POST /contact` kept.
  - Verify: unit tests with the demo's cases; API tests incl. double-booking → 409.
  - Files: `src/Slots.php`, `src/Bookings.php`, `api/tests/unit/slots.php`, `api/tests/api/appointment.php`

- [x] **T4 Contract tests** (30 Nov 2026)
  - Acceptance: one JSON case list (request → expected status + body shape/message) run against `mock-api.js` (Node, fake `localStorage`/`HM_CONFIG`) and against PHP over `php -S`; both green.
  - Verify: `node --test 'api/tests/contract/*.test.mjs'`.
  - Files: `api/tests/contract/cases.json`, `api/tests/contract/{mock,php}.test.mjs`

**Checkpoint A** (reached 30 Dec 2026) – local site built with `API_BASE=http://127.0.0.1:8081/api` books a camp + an appointment end-to-end. Review with owner.
  - 30 Nov 2026: passed in Chromium (camp «Interesse» sign-up + Erstgespräch booking, no JS errors, rows in the DB). Found: the seat chips on camp dates only read the demo (`HMMock.seatsLeft`) → with the real API they must read `GET /offers` – added to T8.

## Phase B – Admin API

- [x] **T5 Crypto, TOTP, users** (1 Dec 2026)
  - Acceptance: `Crypto` = openssl AES-256-GCM with key from config (tamper → exception); `Totp` passes the RFC 6238 test vectors, ±1 step; `Passwords` uses Argon2id if available else bcrypt 12; `bin/create-admin.php <email>` creates a user, prints password prompt, QR URI and 10 recovery codes once.
  - Verify: unit tests; run `create-admin.php` against local SQLite.
  - Files: `src/{Crypto,Totp,Passwords,Users}.php`, `bin/create-admin.php`, `api/tests/unit/{crypto,totp}.php`

- [x] **T6 Login + sessions** (1 Dec 2026)
  - Acceptance: `/auth/login` → `needsTotp`; `/auth/totp` (code or recovery code, recovery code single-use) → `hm_admin` cookie (Secure, HttpOnly, SameSite=Strict, Path=/api), DB session (hashed id), 8 h idle / 30 d absolute; `/auth/me` returns user + CSRF token; `/auth/logout`; 5 failures → 15 min lock per user and per IP.
  - Verify: API tests for success, wrong password, wrong code, lock-out, expiry, recovery code reuse.
  - Files: `src/{Auth,Sessions}.php`, `api/tests/api/auth.php`

- [x] **T7 Admin endpoints + audit** (1 Dec 2026)
  - Acceptance: `GET /admin/data` snapshot in the shape `admin.js` reads today (ids with prefixes); `PATCH /admin/bookings/{id}`, `POST …/notes`, `PATCH /admin/offers/{id}`, `GET/PUT /admin/availability`, `POST /admin/users/{id}/reset-2fa` (own password + code); CSRF required on writes (403); every write in `audit_log`; `bin/reset-2fa.php <email>`.
  - Verify: API tests per route incl. 401 without session, 403 without CSRF; snapshot compared with `HMMock.crm.data()` field names.
  - Files: `src/{Admin,Audit}.php`, `bin/reset-2fa.php`, `api/tests/api/admin.php`

**Checkpoint B** – review with owner.

## Phase C – Server pieces

- [x] **T8 Build integration** (1 Dec 2026 – checked on a local Apache 2.4 with the unaxus folder layout; `api/tests/smoke.sh` for the live check)
  - Acceptance: `site.js` reads seat chips from `GET /offers` when `apiBase` is a real API (today only the demo path exists); `build.mjs` copies `api/public/` → `dist/api/` when `apiBase` is not `"mock"`; `src/static/.htaccess` skips redirects for `/api/`; `api/public/.htaccess` routes to `index.php`, no directory listing; `index.php` finds `../../app/bootstrap.php`.
  - Verify: `node build.mjs` (mock → no `dist/api`; `API_BASE=/api` → `dist/api/index.php`); local Apache-free check of paths; existing build warnings unchanged.
  - Files: `build.mjs`, `src/static/.htaccess`, `api/public/.htaccess`

- [x] **T9 Deploy job** (1 Dec 2026 – runs once `API_DEPLOY=true`; `/_deploy` is called after the site upload so `index.php` exists, then `smoke.sh`)
  - Acceptance: `deploy.yml` job `deploy-api` (only if `vars.API_DEPLOY == 'true'`): runs PHP tests, uploads `api/app/` via FTPS (excludes `config.php`, `var/`), then calls `POST /api/_deploy` with `X-Deploy-Token` → migrations + offer sync + JSON report (PHP version, openssl, pdo_mysql, Argon2id). Website job runs after it. Unknown callers of `/_deploy` → 404.
  - Verify: workflow syntax check; `/_deploy` API tests; job stays skipped while `API_DEPLOY` is unset.
  - Files: `.github/workflows/deploy.yml`, `src/Deploy.php`, `api/tests/api/deploy.php`

- [x] **T10 Backup** (1 Dec 2026)
  - Acceptance: `jobs/backup.php` dumps all tables via PDO (no shell `mysqldump` dependency), gzip + openssl encrypt, writes to `/data/horseand/backups/` (path from config), deletes files > 30 days, logs; `bin/restore.php` decrypts into a given DB; mail on failure only.
  - Verify: backup + restore round-trip test on SQLite (and MySQL in T11).
  - Files: `jobs/backup.php`, `bin/restore.php`, `src/Backup.php`, `api/tests/unit/backup.php`

- [x] **T11 MySQL run** (1 Dec 2026 – 61/61 on MySQL 8.0 in the container; race test: 12 parallel sign-ups for 3 seats → 3 placed + 9 waitlist, 12 parallel bookings of one slot → 1 booked + 11×409, after adding deadlock retries to `Db::transaction`. Known: 8 parallel identical submits = 8 bookings (the form disables its button after the first click; server-side dedupe deferred to crm-admin))
  - Acceptance: whole test suite green against a local MySQL 8 in the dev container; parallel camp sign-ups cannot exceed seats.
  - Verify: `HM_TEST_DSN=mysql:… php api/tests/run.php`.
  - Files: `api/tests/run.php` (DSN switch), fixes where needed

**Checkpoint C** – review with owner.

## Phase D – On unaxus

- [ ] **T12 Owner setup + live verification** (guided step by step, like the cPanel checks)
  - Owner: cPanel 2FA on; create DB `horseand_crm` + user with limited rights; FTP account for `/data/horseand/app`; upload `config.php` (I prepare it without secrets, owner fills passwords); GitHub secrets `FTP_APP_USERNAME`, `FTP_APP_PASSWORD`, `DEPLOY_TOKEN` + variable `API_DEPLOY=true`; backup cron 03:17; `create-admin.php` for Manuela and Kim (Terminal or one-time cron). 5 Dec 2026: no shell at unaxus → one-time setup page `/api/setup.html` (`Setup.php`, tests `api/tests/api/setup.php`), see `docs/backend-setup.md` §11.
  - Verify: spec success criteria 2–9 on the live host, incl. one restore test and the old-URL redirect smoke test; then `docs/backend-setup.md` records what was done.
  - Files: `docs/backend-setup.md`, `api/app/config.example.php`

Forms stay on Zoho until the owner decides to switch `apiBase` (that switch belongs with `notifications`, so new bookings also send alerts).

# Tasks: notifications (V1 email)

Spec: [`spec/SPEC-notifications.md`](../spec/SPEC-notifications.md) – approved 6 Dec 2026.

- [x] **N1 Outbox + mailer** (6 Dec 2026): migration `003_mail_outbox.sql`, `Mailer` (MIME, RFC 2047, header-injection safe; transports mail()/file/array), `Ics`, `Outbox` (claim, retry 5×, purge 90 days), backup includes `mail_outbox`, `/_deploy` reports mail config.
- [x] **N2 Texts + hooks** (6 Dec 2026): `Notifications` (camp/waitlist/interest/appointment + staff alert with .ics), queued inside each booking transaction, sent after commit; `jobs/send-mail.php`. Tests `api/tests/unit/mail.php`, `api/tests/api/notifications.php` – 83/83 on SQLite and MySQL; contract 24/24.
- [x] **N2b Design + wording** (6 Dec 2026): `MailLayout` (Horse & Mind look, embedded logo), Manuela's wording from her old confirmation mail; `/_mailtest` for the live test.
- [x] **N3 Server** (6 Dec 2026: config + live test OK; both cron jobs set): `mail` block in `config.php` (Manuela's address as from, Manuela + info@ as alerts), cron `*/10 * * * * … jobs/send-mail.php`, deploy (migration 003), live test mail of each kind to Kim (inbox, DKIM/SPF/DMARC pass, .ics opens), mail-tester.com.
- [ ] **N4 Texts approved by Manuela** ([`docs/mail-texts.md`](../docs/mail-texts.md), 4 open questions) – before the Zoho switch.

# Tasks: crm-admin

Spec: [`spec/SPEC-crm-admin.md`](../spec/SPEC-crm-admin.md) – approved 6 Dec 2026 (+ Buchung mail off, delete everything, Zoho switch after Manuela tried it).

- [x] **C1 API additions** (6 Dec 2026): `AdminRecords` – PATCH contacts/children, POST /admin/bookings (+ Buchung, mail opt-in, customer mail only), DELETE contact (cascade incl. mails + old audit values), mail status in the snapshot + resend; double-submit protection on public routes (fingerprint of the whole form, 10 min; corrected re-submits stay new bookings). Tests `api/tests/api/admin_records.php`; 92/92 SQLite + MySQL; MySQL race: 8 identical parallel submits → 1 booking.
- [x] **C2 Data layer + login** (6 Dec 2026) in `admin.js`: `HMAdminData` (snapshot in memory, writes via API) / demo wraps `HMMock.crm`; login screen (password → code / recovery code, 2FA setup after reset), logout, session expiry, password change, reset other admin's 2FA.
- [x] **C3 New screens** (6 Dec 2026): edit contact/child, + Buchung, delete contact (confirm with e-mail), mail status + «Erneut senden».
- [x] **C4 Live build** (6 Dec 2026; config as JSON block + `admin-config.js`, no inline script): `/admin/` in all builds (same-origin `/api`), `.htaccess` headers (CSP, frame deny, no-store), robots disallow.
- [x] **C5 Browser test** (6 Dec 2026): demo (phone + desktop: + Buchung, edit, delete) and live against `php -S` + built site (login incl. wrong password/code, reload, status, note, mail status, + Buchung, camp seats, contact edit, reset other admin's 2FA, delete, logout, re-setup after reset) – no console errors, no PHP warnings.
- [ ] **C6 Deploy + live check** (6 Dec 2026: deployed `cc32a48`, all checks green; /admin/ sends CSP, X-Frame-Options DENY, no-store, noindex; robots disallows /admin/ + /api/; login page loads in Chromium without CSP errors) – Kim logged in live 6 Dec 2026 ✔ (login screen without CRM chrome, deployed `80afe88`); Manuela tries it → Zoho switch (separate go).

# Tasks: crm-look

Plan: [`tasks/plan-crm-look.md`](plan-crm-look.md) · Spec: [`spec/SPEC-crm-look.md`](../spec/SPEC-crm-look.md) – approved 30 Dec 2026. Status: **plan approved 30 Dec 2026, in progress**.

Every task ends with: demo build, look checks and content check green, screenshots at 390 and 1360 px looked at, commit on the work branch.

## Phase A – Ground

- [x] **L1 Separate preview** (S)
  - Acceptance: a push to the work branch updates `/horseandmind/neu/`; `/horseandmind/` still shows `main`; no live deploy was started by the change.
  - Verify: open both addresses; list of workflow runs.
  - Files: `.github/workflows/pages.yml`, `.github/workflows/preview.yml`
- [x] **L2 Baseline and look checks** (M) – before any change to the CRM
  - Acceptance: content list of every screen (headings, links, buttons, fields in order) recorded from today's build, incl. Rundmail steps, dialogs and login; static checks written and failing for the known flaws.
  - Verify: content check passes against the unchanged build, fails when a button is removed by hand.
  - Files: `tests/crm-look.test.mjs`, `tests/crm-look.browser.mjs`, `tests/fixtures/crm-content.json`
- [x] **L3 Tokens, components, shell** (M; needs L2) – F2, F5, F6, F7, F10, F11
  - Acceptance: sidebar, top bar, phone tabs, headers, buttons, fields, tabs and tags in the new look on all screens; contrast check green; no screen broken.
  - Verify: browser run at 320–1920 px, keyboard through the menu.
  - Files: `src/assets/css/crm-components.css`, `src/assets/css/admin.css`, `src/assets/js/admin.js`, `src/layout-admin.html`
- [x] **L4 Dialogs, messages, loading** (M; needs L3) – F12
  - Acceptance: all 16 browser pop-ups replaced; bulk dialogs in the same shell; cancel changes nothing, double click acts once, focus returns; four skeletons.
  - Verify: browser run confirms and cancels each dialog.
  - Files: `src/assets/js/admin.js`, `src/assets/css/crm-components.css`, `src/pages/admin/index.html`

**Checkpoint A** – preview address works, live CRM unchanged, content check green.

## Phase B – Main screens

- [x] **L5 Heute, Aufgaben, + Aufgabe** (M; needs L3)
  - Acceptance: as in the spec's screen table; phone order Fällig → Kalender → Neue Buchungen kept; tick target 44 px.
  - Files: `admin.js`, `admin.css`
- [x] **L6 Kontakte** (M; needs L4) – F3, F4
  - Acceptance: default columns fit from 1280 px; phones: two lines, at most 64 px, at least eight contacts visible; column choice separate for phone and computer; sorting, column dragging and bulk actions work as before.
  - Files: `admin.js`, `admin.css`
- [x] **L7 Kontakt, Zusammenführen, Löschen** (M; needs L4)
  - Acceptance: avatar header, key figures, in-place editing of every field incl. Enter/Escape and the discard question.
  - Files: `admin.js`, `admin.css`

**Checkpoint B (approved by the owner 30 Dec 2026) – owner judges the direction** on Heute, Kontakte and a contact in the preview. Changes go into the spec and guidelines before phase C.

## Phase C – Other screens

- [x] **L8 Buchungen, Buchung, + Buchung** (M) – F1, F8; contact buttons at the top; status, amount and payment work as before.
- [x] **L9 Kalender, Verfügbarkeit, Camps, Camp** (M) – F8, F9; time fields show the whole time.
- [x] **L10 Stall, Pferd, Team, Person, Mehr** (M) – F8; avatars for the team.
- [x] **L11 Rundmails** (M) – four steps, recipients, progress, Unzustellbar, Nachsenden; typed count and required test mail unchanged; the preview still equals the e-mail (`docs/mail-previews/`).
- [x] **L12 Zoho, bexio, Konto** (S) – checked with the import fixtures against the local PHP API.
- [x] **L13 Login, 2FA, password reset, invitation** (S) – checked against the local PHP API, incl. wrong password and code.

  For L8–L13: acceptance = spec's screen table + content check; files `admin.js`, `admin.css`; each needs L4.

**Checkpoint C** – all screens done, no old class name left, F1–F12 closed. **Reached 30 Dec 2026.** (Invitation page `/api/setup.html` restyled too – not visible in the demo preview, which has no API.)

## Phase D – Release

- [x] **L14 Full check** (M; needs L5–L13)
  - Acceptance: every success criterion of the spec ticked with evidence; before/after pictures for F1–F12; run with 354 generated contacts; keyboard and reduced motion; existing PHP and contract tests green; guidelines updated (`view-title`, `section-title`).
  - Evidence (30 Dec 2026): 1 before/after pictures of F1–F12 screens reviewed · 2 content check 156 screens the same · 3, 6 `crm-look.test.mjs` 11/11 (tokens, contrast, type scale, old classes) · 4, 5, 7, 8 `crm-behaviour.browser.mjs` 32/32 (320–1920 px, contact rows, all dialogs, reduced motion, 354 contacts, invitation + password links) · 9 PHP 159/159, contract 24/24 · 10 open → L15.
- [x] **L15 Go-live** (S; needs the owner's and Manuela's OK)
  - Acceptance: merge to `main` after an explicit yes; live login page loads without errors; owner clicks through the live CRM; `/neu/` preview removed; CLAUDE.md and spec status updated.
  - Live since 30 Dec 2026 (owner's yes); login, invitation page and smoke test checked. Still open: the owner clicks through the live CRM. Rollback: revert the commits after `f89b3ff` on `main`.
