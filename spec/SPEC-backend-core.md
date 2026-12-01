# Spec: backend-core — V1

Status: **approved** (owner, 30 Nov 2026). Module id `backend-core` from [`capability-map.md`](capability-map.md); product context in [`docs/crm-spec.md`](../docs/crm-spec.md). Plan: [`tasks/plan.md`](../tasks/plan.md).

## Objective

Replace the browser-only demo backend (`src/assets/js/mock-api.js`) with a real one on the existing unaxus hosting, so that bookings from the live site are stored safely in our own database and can be read and changed by a logged-in admin.

Who uses it:
- **Website visitors** – the camp sign-up and `/termin/` forms post to it (same JSON contract the frontend already uses; switching is `site.json → apiBase: "/api"`).
- **Manuela (admin)** – logs in with password + 2FA; the admin endpoints give the CRM (`/admin/`) everything `HMMock.crm` gives it today. Rewiring `admin.js` to these endpoints is the next module (`crm-admin`), not this one.
- **Later modules** (`notifications`, `appointments`, `zoho-import`, `bexio-link`, `newsletter`) build on this schema and code; none of their features are in here.

Success in one sentence: a camp sign-up and an appointment request made on the live site land in MySQL, are visible through the admin API after login with 2FA, and are in the next night's encrypted backup.

## Decisions this spec builds on

| Decision | Source |
|---|---|
| MySQL 8.4 at unaxus in production, SQLite for local dev + tests | capability map, 30 Nov 2026 |
| PHP, no framework, no Composer packages | CLAUDE.md decision 6 (15 Nov 2026) + «dependency-free» convention |
| Code + config in `/data/horseand/app` (outside web root), only a thin `public_html/api/index.php` public | crm-spec §4, host facts 30 Nov 2026 |
| Deploy automatically via GitHub Action + a second FTP account limited to `/data/horseand/app` | owner, 30 Nov 2026 |
| Weekly Reitpädagogik groups are their own offer type next to camps | owner, 30 Nov 2026 |
| Cron available, PHP CLI `/usr/local/bin/php` | cPanel, 30 Nov 2026 |

## Scope

**In:** database schema + migrations · public API (existing contract) · admin API mirroring `HMMock.crm` · admin login (password + TOTP 2FA, recovery codes) · rate limiting + honeypot · deploy pipeline for the API · nightly encrypted DB backup · tests.

**Out (other modules):** emails/SMS (`notifications`) · Google Calendar slots (`appointments` – until then `/slots` uses opening hours stored in the DB, exactly like the demo) · admin UI changes (`crm-admin`) · Zoho import · bexio · newsletter.

## Data model

Plain portable SQL; JSON is stored as `TEXT` and decoded in PHP (works the same on SQLite and MySQL). IDs are integers internally; the API exposes them as strings with a prefix (`c_12`, `b_40`) so the admin UI keeps its current id format. All tables have `created_at`, `updated_at` (UTC, ISO strings); appointment times are stored as Swiss local time `YYYY-MM-DDTHH:MM` as in the contract.

| Table | Fields (besides id, timestamps) | Notes |
|---|---|---|
| `contacts` | first_name, last_name, email (unique, lower-case), phone, street, zip, city, source (first touch), zoho_id, bexio_contact_id, deleted_at | upsert by email like the demo: newer non-empty form values overwrite |
| `children` | contact_id, name, birth_year (nullable), notes | form sends age → birth_year = current year − age (approximate, documented in the UI later) |
| `offers` | slug (e.g. `ldg-2026-07`, `reit-mi-gr1`), type `camp`\|`group`, title, camp (programme slug), date_from, date_to, weekday (0–6, groups), time_from, time_to, seats (nullable), price_chf (nullable), status `auto`\|`waitlist`\|`full`\|`closed` | camps: one row per date block; groups: one row per weekly group |
| `bookings` | contact_id, kind `camp`\|`interest`\|`group`\|`appointment`\|`contact`, offer_id (nullable), service (nullable), start (nullable), status, waitlist (0/1), source, message, details (JSON text) | statuses: `neu kontaktiert gebucht bezahlt abgeschlossen abgesagt` (same as demo) |
| `booking_children` | booking_id, child_id, age_at_booking | siblings in one camp booking |
| `notes` | booking_id (nullable), contact_id (nullable), text | at least one of the two set |
| `availability` | weekday, time_from, time_to | demo «Öffnungszeiten»; replaced/extended by `appointments` |
| `blocked_days` | date | |
| `consents` | contact_id, type `agb`\|`privacy`\|`newsletter`, given_at, withdrawn_at, source, ip_hash | written on every form post that carries the checkbox |
| `users` | email, name, password_hash, totp_secret (encrypted), recovery_codes (hashed, JSON), failed_logins, locked_until, last_login_at | two full admins: Manuela + Kim (owner, 30 Nov 2026); every account has its own password + 2FA; audit log shows who did what |
| `sessions` | id (random 256 bit, stored hashed), user_id, csrf_token, created_at, last_seen_at, ip_hash | DB sessions, not PHP file sessions (shared hosting) |
| `rate_limits` | key (ip_hash + route), window_start, count | |
| `audit_log` | user_id (nullable), action, entity, entity_id, before (JSON), after (JSON) | every admin write + deletes |
| `schema_migrations` | version | |

Seats taken = sum of children on non-waitlist, non-cancelled bookings of that offer (same rule as `seatsTaken` in the demo). A sign-up that would exceed `seats` is stored with `waitlist = 1` and gets the demo's waitlist message.

**Where camp dates live (proposal):** `camps.json` stays the source for dates and texts (the static build needs them for pages + schema.org Events, and the site must build without the API). The deploy runs `bin/sync-offers.php`, which upserts every camp from `camps.json` into `offers` by slug and never deletes. Seats and status are then managed in the DB (admin). Weekly groups exist only in the DB.

## API

Base `/api`. JSON in, JSON out, UTF-8. Errors: `{ "error": "<German message>" }` with 400 (validation), 401 (not logged in), 403 (CSRF/2FA), 404, 409 (slot taken), 429 (rate limit), 500 (generic «Etwas ist schiefgelaufen …», details only in the server log).

### Public (contract already in CLAUDE.md – unchanged)

| Method + path | Behaviour |
|---|---|
| `GET /slots?service=&days=` | free 30-min-step slots from `availability`, `blocked_days` and existing appointments (port of `freeSlots`), max 60 days, starts tomorrow |
| `POST /bookings/camp` | date = offer slug or `interesse`; upsert contact + children; waitlist logic; consents; `kind` camp/interest |
| `POST /bookings/appointment` | re-check slot (409 if gone) inside a transaction; status `gebucht` |
| `POST /contact` | kept for contract compatibility (no form uses it since 22 Nov) |
| `GET /offers` | **new**: public list of upcoming offers with `seatsLeft` – replaces `HMMock.seatsLeft` for the live seat chips |

All public POSTs: honeypot `company` must be empty (silently answer 201 and store nothing), field length limits (names 100, message 4000, details 8 KB), email check, rate limit 5 POSTs / 10 min / IP, `source` kept as sent (whitelisted prefixes `web:`).

### Admin (login required, CSRF header on every write)

| Method + path | Mirrors `HMMock.crm` |
|---|---|
| `POST /auth/login` (email, password) → `{ needsTotp: true }` | – |
| `POST /auth/totp` (code or recovery code) → sets session cookie | – |
| `POST /auth/logout`, `GET /auth/me` | – |
| `GET /admin/data` | `data()` – full snapshot (contacts, children, bookings, notes, offers, availability). Fine at ~300 contacts; paging deferred |
| `PATCH /admin/bookings/{id}` (status, waitlist) | `setStatus`, `setWaitlist` |
| `POST /admin/bookings/{id}/notes` | `addNote` |
| `PATCH /admin/offers/{id}` (seats, status) | `setSeats` |
| `GET/PUT /admin/availability` | `availability`, `setAvailability` |
| `POST /admin/users/{id}/reset-2fa` (own password + current TOTP code) | – (new: one admin resets the other's 2FA; the other sets it up again on next login) |

Cookie: `hm_admin`, `Secure; HttpOnly; SameSite=Strict; Path=/api`, idle timeout 8 h, absolute 30 days. CSRF token returned by `/auth/me`, sent as `X-CSRF-Token`. Login: 5 wrong attempts → 15 min lock per user and per IP. Passwords: `password_hash` with Argon2id if the host's PHP supports it (`PASSWORD_ARGON2ID` defined), else bcrypt (cost 12). TOTP: RFC 6238, 30 s, 6 digits, ±1 step, implemented in ~60 lines and tested against the RFC test vectors; secret encrypted with a key from `config.php` (openssl AES-256-GCM – sodium cannot be enabled on unaxus, 30 Nov 2026). 10 one-time recovery codes. Admins are created on the server with `bin/create-admin.php <email>` (prints the QR-code URI and the recovery codes once). Login email addresses are not written into the public repo.

**Lost phone *and* recovery codes – fallback chain:**
1. Recovery codes (10, one-time; print or password manager).
2. The other admin resets your 2FA (`reset-2fa` endpoint, needs their password + current code); you log in with your password and scan a new QR code. Both admins notified by email via `notifications` once it exists; audit-logged.
3. Both locked out: `bin/reset-2fa.php <email>` on the server (cPanel Terminal, or a one-time cron job if Terminal is not available) – same effect as 2.
4. cPanel itself lost: unaxus support restores access to the account holder.

So the root of trust is the cPanel login → it must have its own strong password + cPanel two-factor authentication (cPanel → Security → Zwei-Faktor-Authentifizierung), owner task.

## Tech stack

- PHP 8.3 (website PHP on unaxus, CloudLinux «Select PHP Version», checked 30 Nov 2026; phpMyAdmin itself runs 8.4). Code must run on 8.3 – nothing 8.4-only. Extensions: pdo + nd_pdo_mysql (on), openssl, json, mbstring (pdo_sqlite only in tests); **no sodium** (cannot be enabled in the unaxus PHP selector, 30 Nov 2026). The first deploy checks the extensions and reports what is missing. No Composer.
- MySQL 8.4 (unaxus: 8.4.13 Community, utf8mb4, local socket – checked 30 Nov 2026); DB/user names get the cPanel prefix `horseand_` (e.g. `horseand_crm`). SQLite 3 for tests.
- Node 22 (already used by `build.mjs`) only for the contract tests – no npm packages (`node:test`).

## Commands

```
Unit + API tests (SQLite, PHP built-in server):  php api/tests/run.php
Contract tests (same cases vs. mock-api.js and vs. PHP):  node --test 'api/tests/contract/*.test.mjs'
Local API server:  php -S 127.0.0.1:8081 api/dev-router.php      (uses api/app/config.local.php → SQLite file in api/var/)
Site against local API:  API_BASE=http://127.0.0.1:8081/api node build.mjs && python3 -m http.server 8080 -d dist
Migrate (server, also runs automatically after deploy):  /usr/local/bin/php /data/horseand/app/bin/migrate.php
Create admin (server, once per person):  /usr/local/bin/php /data/horseand/app/bin/create-admin.php <email>
Nightly backup (cron 03:17):  /usr/local/bin/php /data/horseand/app/jobs/backup.php
```

## Project structure

```
api/
  public/index.php        → built into dist/api/index.php (only public file; requires ../../app/bootstrap.php)
  public/.htaccess        → dist/api/.htaccess (route everything to index.php, no listing)
  app/                    → deployed to /data/horseand/app (second FTP account)
    bootstrap.php         loads config, autoloads src/ (migrations run via bin/migrate.php and /_deploy, not per request)
    config.example.php    template; real config.php only on the server, never in git or dist/
    src/                  Db.php Http.php Router.php Auth.php Totp.php Crypto.php RateLimit.php
                          Contacts.php Bookings.php Offers.php Slots.php Admin.php
    migrations/           001_init.sql … (portable SQL; dialect differences via Db::sql() helper)
    bin/                  migrate.php create-admin.php reset-2fa.php sync-offers.php
    jobs/                 backup.php
  tests/                  run.php, unit/*.php, api/*.php, contract/*.test.mjs
  dev-router.php          local php -S router
  var/                    local SQLite + logs (git-ignored)
```

On the server: `/data/horseand/app/var/` holds logs; `/data/horseand/backups/` the encrypted dumps (30 days).

`build.mjs` change: copy `api/public/*` into `dist/api/` (only when `apiBase` is not `"mock"`), and `src/static/.htaccess` keeps `/api/` out of the redirect rules.

## Deploy

`deploy.yml` gets a second job `deploy-api` (runs only when `vars.API_DEPLOY == 'true'`, so nothing changes until it's set up):
1. `php api/tests/run.php` must pass.
2. Upload `api/app/` via FTPS to the account `deploy-app@horseandmind.ch` (home `/data/horseand/app`) – secrets `FTP_APP_USERNAME`, `FTP_APP_PASSWORD`. `config.php` and `var/` are excluded and never overwritten.
3. Call `POST /api/_deploy` with header `X-Deploy-Token` (secret `DEPLOY_TOKEN`, same value in `config.php`): runs migrations + `sync-offers`, returns versions. Any other caller gets 404.

The website job (`dist/` incl. `dist/api/index.php`) stays as it is. Order: API job first, then site.

Owner setup (guided, once): create MySQL DB + user (only SELECT/INSERT/UPDATE/DELETE/CREATE/ALTER/INDEX/REFERENCES/LOCK TABLES – REFERENCES is needed for the foreign keys), create FTP account for `/data/horseand/app`, upload `config.php` via File Manager, add the backup cron, set the GitHub secrets.

## Code style

```php
<?php
declare(strict_types=1);

// One class per file, static-free services, constructor-injected PDO. German only in user-facing messages.
final class Bookings
{
    public function __construct(private Db $db, private Contacts $contacts, private Offers $offers) {}

    /** POST /bookings/camp */
    public function camp(array $f): array
    {
        $this->db->transaction(function () use ($f, &$result) {
            $contact = $this->contacts->upsert($f);
            $children = $this->contacts->upsertChildren($contact['id'], $f['children'] ?? []);
            if (!$children) {
                throw new HttpError(400, 'Bitte gib mindestens ein Kind an.');
            }
            // … waitlist check with SELECT … FOR UPDATE on MySQL (no-op on SQLite)
        });
        return $result;
    }
}
```

- `declare(strict_types=1)` everywhere; PSR-12 formatting; English identifiers and comments.
- Every query through `Db` with prepared statements; no string-built SQL with values.
- Validation at the edge (`Http::input()` with explicit field list + max lengths); unknown fields go to `details` only after the length check.
- Errors as `HttpError(status, germanMessage)`; anything else is logged and answered with a generic 500.

## Testing strategy

- **Unit** (`api/tests/unit/`): TOTP (RFC 6238 vectors), slot calculation (ported cases from the demo), seats/waitlist, contact upsert, input validation, crypto round-trip (openssl AES-256-GCM, tamper detection).
- **API** (`api/tests/api/`): in-process requests against a fresh SQLite DB per test – every public and admin route incl. 401/403/429/409 paths, honeypot, CSRF, login lock-out.
- **Contract** (`api/tests/contract/`): the same JSON request/response cases run against `mock-api.js` (in Node with a fake `localStorage`) and against the PHP API over `php -S`, so the demo and the real backend can't drift apart.
- **Before each release** (manual, documented): run the API tests once against a local MySQL 8.4 (installed in the dev container) to catch dialect differences.
- Small own test runner (`run.php`, ~50 lines) instead of PHPUnit – keeps the repo dependency-free.
- Target: every route and every branch of `Bookings`, `Auth`, `Slots` covered; no coverage tool.

## Boundaries

- **Always:** prepared statements · run `php api/tests/run.php` and the contract tests before every commit touching `api/` · keep the API contract backward compatible with `site.js` · audit-log every admin write · keep secrets in `config.php` on the server only · German user messages, English code.
- **Ask first:** any Composer/npm dependency · schema changes after the first production migration (expand/contract only) · changing the public API contract · changing `deploy.yml` beyond the `deploy-api` job · anything touching the live DB by hand.
- **Never:** secrets, real personal data or Zoho exports in git (repo is public) · PHP code other than `index.php` inside `public_html` · log passwords, TOTP codes or full request bodies · delete data without an audit entry · switch `apiBase` on the live site before the owner's go.

## Success criteria

1. `php api/tests/run.php` and `node --test 'api/tests/contract/*.test.mjs'` pass locally and in the GitHub Action.
2. On unaxus, `https://horseandmind.ch/api/offers` answers JSON; no URL reaches `config.php` or other app files (404/403); `/data/horseand/app` contains no file reachable over HTTP.
3. With `apiBase: "/api"` on a test build, a camp sign-up with two children creates 1 contact, 2 children, 1 booking, consents – visible in `GET /admin/data` after login + TOTP; the 2nd sign-up beyond the seat limit is marked waitlist with the waitlist message.
4. An appointment request for a free slot succeeds; the same slot again returns 409 with the German message.
5. Admin A can reset admin B's 2FA (with A's password + code); `bin/reset-2fa.php` does the same on the server; both audit-logged.
6. Wrong password ×5 locks the login for 15 min; a write without CSRF header → 403; 6 public POSTs from one IP in 10 min → 429; honeypot filled → 201 but nothing stored.
7. The backup cron produces an encrypted dump in `/data/horseand/backups/`, older than 30 days are removed, and a restore of that dump into a test DB succeeds (done once, documented).
8. A push to `main` with `API_DEPLOY=true` deploys the API, runs migrations, and leaves `config.php` untouched.
9. The live site keeps working unchanged until `apiBase` is switched (Zoho forms stay active).

## Out of scope (deferred)

- Emails/SMS on new bookings → `notifications`
- Google Calendar free/busy + events → `appointments`
- `admin.js` talking to the real API → `crm-admin`
- Paging / search on the server (snapshot is enough for ~300 contacts)
- Roles (e.g. read-only) – both admins have full rights in V1
- Off-host copy of backups (e.g. to Drive) – decide with `crm-admin`
- Delete-contact (right to erasure) endpoint → `crm-admin`

## Open questions

1. ~~PHP extensions~~ – settled 30 Nov: nd_pdo_mysql on, sodium not available → openssl AES-256-GCM. Only check left: openssl enabled (almost always; the first deploy verifies).
2. ~~Camp dates~~ – settled 30 Nov (owner OK): camps.json = dates, DB = seats/status/waitlist, synced on deploy; «Neues Camp anlegen» in the admin is deferred.
3. ~~Admin login~~ – settled 30 Nov: two admins (Manuela, Kim) with their personal @horseandmind.ch addresses; Manuela has an authenticator app.
4. **Weekly groups:** names, weekdays, times and seats of the current Reitpädagogik groups (can come with the Zoho export; not needed to build).
