# Plan: backend-core

Status: **draft for review** (30 Nov 2026). Implements [`spec/SPEC-backend-core.md`](../spec/SPEC-backend-core.md) (approved 30 Nov 2026). Task list: [`tasks/todo.md`](todo.md).

## Approach

Build in thin vertical slices, each ending with green tests: first the public API the website already speaks (so the contract is locked early by tests against `mock-api.js`), then login + admin API, then the pieces that touch the server (build, deploy, backup). Nothing goes live until the last phase, and the live forms keep posting to Zoho until the owner switches `apiBase`.

## Components and dependencies

```
Db + Http + Router + test runner (T1)
 ├─ Offers + sync from camps.json + GET /offers (T1)
 ├─ Contacts/children + POST /bookings/camp (T2) ─┐
 ├─ Slots + POST /bookings/appointment, /contact (T3) ─┤→ contract tests vs mock-api.js (T4)
 ├─ Crypto + TOTP + users + create-admin (T5)
 │    └─ Auth: login, 2FA, sessions, CSRF, lock-out (T6)
 │         └─ Admin API + audit log + reset-2fa (T7)
 ├─ build.mjs copies api/public → dist/api, .htaccess (T8)
 ├─ deploy-api job + /_deploy (migrations, offer sync, extension check) (T9)   ← needs T1–T8
 ├─ backup job + restore check (T10)
 └─ MySQL run of the full test suite (T11)
Owner setup on unaxus + live verification (T12)   ← needs everything
```

Parallel-safe: T2 and T3 (after T1); T5 can start after T1; T8 and T10 after T1. In practice I work sequentially; the order below is the order of value.

## Phases and checkpoints

| Phase | Tasks | Checkpoint (must hold before going on) |
|---|---|---|
| A – Public API | T1–T4 | `php api/tests/run.php` + `node --test api/tests/contract/` green; the site built with `API_BASE=http://127.0.0.1:8081/api` takes a camp sign-up and an appointment against the local PHP server |
| B – Admin API | T5–T7 | login + TOTP + every admin route tested incl. 401/403/429; reset-2fa works both ways |
| C – Server pieces | T8–T11 | build output contains `dist/api/` only for non-mock builds; deploy job dry-run passes; backup + restore work locally; full suite green on MySQL |
| D – Go-live of the backend (not of the forms) | T12 | spec success criteria 2–9 checked on unaxus, owner signs off; `apiBase` switch is a separate owner decision |

I'll stop for your review at each checkpoint (short summary + what to look at).

## Risks and mitigations

| Risk | Mitigation |
|---|---|
| SQLite vs MySQL differences (upsert, `FOR UPDATE`, auto-increment, date functions) | portable SQL, the few differences in `Db::sql()`; T11 runs the whole suite on MySQL before deploy |
| `.htaccess` rewrite rules for `/api` clash with the existing redirects | `/api/` excluded at the top of the rules; redirect smoke test from go-live re-run in T12 |
| FTP upload is not atomic – a request during upload could hit half-new code | upload is small and changes only on merges; `/_deploy` runs migrations after the upload; low traffic |
| Shared hosting quirks (missing `openssl`/`PASSWORD_ARGON2ID`, outbound limits) | `/_deploy` reports extensions + PHP features; bcrypt fallback built in |
| Seat over-booking with two sign-ups at the same moment | transaction + `SELECT … FOR UPDATE` on the offer row (MySQL); test with two parallel requests in T11 |
| Secrets leaking into the public repo | `config.php` git-ignored and excluded from upload; `config.example.php` only; a test fails if `api/app/config.php` is tracked |
| Losing data on a bad migration | migrations are additive only; backup job (T10) is in place before the first real booking; `/_deploy` refuses to migrate if the last backup is older than 26 h (once backups run) |

## Out of this plan

Everything listed under «Out of scope (deferred)» in the spec – notably emails/SMS, Google Calendar, rewiring `admin.js`.
