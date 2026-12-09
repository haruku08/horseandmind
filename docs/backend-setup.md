# Backend setup on unaxus – what was done

How the booking backend (PHP API + MySQL, see [`spec/SPEC-backend-core.md`](../spec/SPEC-backend-core.md)) was set up on the unaxus hosting, step by step, Nov–Dec 2026. Written so the next person (or a future session) can check, repeat or undo each step.

> **No secrets in this file.** The repo is public. Passwords, keys and the admins' email addresses live only in the password manager, in `config.php` on the server and in GitHub secrets.

## Overview

| What | Where | Status |
|---|---|---|
| Host | unaxus.ch, cPanel (theme Jupiter), server `cloud70.unaxus.net`, cPanel user `horseand` | – |
| Home folder | `/data/horseand` | – |
| Website (static, built by `build.mjs`) | `/data/horseand/public_html` | live since 29 Nov 2026 |
| API entry point | `public_html/api/index.php` + `.htaccess` (from `api/public/`, copied by the build) | live 5 Dec 2026 (forms not switched yet) |
| API code | `/data/horseand/app` (from `api/app/`, outside the web root) | deployed 5 Dec 2026 |
| Config with secrets | `/data/horseand/app/config.php` (permissions 600) | created 5 Dec 2026 |
| Logs | `/data/horseand/app/var/api.log` | folder created 5 Dec 2026 |
| Backups | `/data/horseand/backups` (permissions 700) | nightly cron 03:17 since 5 Dec 2026 |
| Database | MySQL 8.4 `horseand_crm`, user `horseand_crmapp` | created 5 Dec 2026 |

```
/data/horseand
├── public_html/        website (FTP account deploy@)
│   └── api/            index.php + .htaccess → loads ../../app/bootstrap.php
├── app/                API code (FTP account deploy-app@)
│   ├── config.php      secrets – only on the server, never uploaded by the deploy
│   ├── data/camps.json uploaded by the deploy
│   └── var/api.log     error log
└── backups/            encrypted nightly backups (not reachable by any FTP deploy account)
```

## 1. Host checks (30 Nov 2026)

What the server offers, checked in cPanel / phpMyAdmin:

| Check | Result | Consequence |
|---|---|---|
| PHP version of the website | 8.3 (MultiPHP Manager; phpMyAdmin itself runs 8.4) | code targets PHP ≥ 8.1, CI tests on 8.3 |
| Database | MySQL 8.4.13 Community (not MariaDB), utf8mb4, names prefixed `horseand_` | – |
| PHP extension `nd_pdo_mysql` | on | PDO is used for MySQL |
| PHP extension `sodium` | **cannot be enabled** (conflicts with pdo_mysql in the MultiPHP INI editor) | encryption uses openssl AES-256-GCM instead |
| `nd_mysqli` | got unticked while trying sodium | only matters for a WordPress rollback from `wp-old/` |
| Cron jobs | available, PHP CLI at `/usr/local/bin/php`, cron mail goes to the cPanel user | nightly backup via cron |
| Email deliverability | DKIM, SPF, PTR valid; **DMARC added** `v=DMARC1; p=none;` (record `_dmarc.horseandmind.ch`, via «Vorgeschlagenen Eintrag installieren») – all four valid | transactional mail can go through the unaxus mail server |

Old WordPress databases (`horseand_wp23`, `wp369`, `wp56`) stay until `wp-old/` is deleted (3 months after go-live).

## 2. Account security (5 Dec 2026)

- **2FA on my.unaxus.ch** (customer area) – turned on. This is the login actually used; cPanel is opened from there by single sign-on.
- **cPanel 2FA** – turned on 5 Dec 2026 (cPanel → Two-Factor Authentication; page reloaded first so the key was fresh; key in the password manager). Opening cPanel from my.unaxus.ch («In cPanel anmelden») does **not** ask for the cPanel code – that way in is protected by the my.unaxus.ch 2FA; cPanel 2FA protects the direct login (`…:2083`, user `horseand` + password). The `horseand` password is not needed day to day; recommended: set a new generated one once (my.unaxus.ch → hosting package → «Passwort ändern») and store it – the deploy FTP accounts, the DB user, cron and mailboxes have their own passwords and are not affected. cPanel has no recovery codes: the key is stored in the password manager; otherwise unaxus support can switch it off.
- **cPanel contact email** (Account Preferences → Contact Information) is a mailbox on another provider – intended, so warnings and password resets still arrive if the horseandmind.ch mail has a problem.
- Don't share cPanel URLs or screenshots of the address bar outside this work: they contain a `cpsess…` session token.

## 3. Shell access (5 Dec 2026)

Needed once, to create the admin accounts with `bin/create-admin.php` (hidden password prompt, prints the 2FA key and recovery codes).

- cPanel has no «Terminal» tool on this plan; «SSH Access → Manage SSH Keys» exists.
- SSH key created **on the Mac**, not with cPanel's «Generate a New Key» (the private half must never be on the server):
  ```bash
  ssh-keygen -t ed25519 -C "horseand-unaxus"
  cat ~/.ssh/id_ed25519.pub
  ```
  cPanel → Manage SSH Keys → **Import Key**: name `kim-mac`, only the *public key* field filled → Import → Manage → **Authorize**.
- Test `ssh horseand@cloud70.unaxus.net`: the key is accepted, but the server answers **«Shell access is not enabled on your account»**. (The «post-quantum key exchange» warning from newer macOS OpenSSH is harmless.)
- **Open:** ticket to unaxus asking for jailed shell access for `horseand`. If they refuse: one-time setup page instead (see Open steps).

## 4. Support ticket text (to send / sent)

> Betreff: Shell-Zugang für Konto horseand aktivieren
>
> Könnt ihr für das cPanel-Konto horseand (horseandmind.ch, cloud70) den Shell-Zugang aktivieren? Ein «Jailed Shell» reicht. Der SSH-Schlüssel ist bereits hinterlegt und autorisiert; beim Login erscheint aktuell «Shell access is not enabled on your account». Ich möchte einmalig PHP-Skripte auf der Kommandozeile ausführen (/usr/local/bin/php).
>

## 5. Database (5 Dec 2026)

cPanel → **Manage My Databases** (not the Database Wizard – it suggests «All Privileges»):

1. Create database `crm` → `horseand_crm`.
2. Add user `crmapp` → `horseand_crmapp`, password from the Password Generator, stored in the password manager («horseandmind DB crmapp»).
3. Add user to database with **exactly these 9 privileges**: SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES, LOCK TABLES. Not ALL PRIVILEGES; no DROP, TRIGGER, ROUTINE, EVENT, VIEW (the code needs none of them – checked).

## 6. FTP account for the API code (5 Dec 2026)

cPanel → **FTP Accounts** → Add FTP Account:

- Log in `deploy-app` → `deploy-app@horseandmind.ch`
- Password from the generator, stored in the password manager («horseandmind FTP deploy-app»)
- **Directory `app`** (cPanel prefills `public_html/…` – replaced) → path `/data/horseand/app`
- Quota unlimited

Existing: `deploy@horseandmind.ch` → `/data/horseand/public_html` (website). The staging account `deploy-staging@` is already deleted.

## 7. `config.php` (5 Dec 2026)

Created in the cPanel File Manager in `/data/horseand/app` (plus the empty folder `app/var`), from [`api/app/config.example.php`](../api/app/config.example.php):

```php
<?php
return [
    'db' => [
        'dsn' => 'mysql:host=localhost;dbname=horseand_crm;charset=utf8mb4',
        'user' => 'horseand_crmapp',
        'password' => '…',          // from step 5
    ],
    'secret_key' => '…',            // openssl rand -base64 32
    'ip_salt' => '…',               // openssl rand -hex 24
    'deploy_token' => '…',          // openssl rand -hex 32 – same value as GitHub secret DEPLOY_TOKEN
    'backup_dir' => dirname(__DIR__) . '/backups',
    'camps_json' => __DIR__ . '/data/camps.json',
    'log_file' => __DIR__ . '/var/api.log',
];
```

What the values are for (all stored in the password manager):

| Key | Purpose | If lost |
|---|---|---|
| `secret_key` | encrypts the admins' 2FA secrets and the backups | **backups can't be restored**, admins must set up 2FA again – never change it |
| `ip_salt` | IP addresses for the spam limit are only stored as salted hashes (data protection) | harmless: the rate-limit counter starts from zero |
| `deploy_token` | lets the GitHub deploy call `POST /api/_deploy` (migrations, camp sync) | make a new one, update `config.php` and the GitHub secret |

Permissions: `config.php` **600** (user read + write only), `backups/` **700**. PHP runs as the cPanel user, so it can still read them.

## 8. GitHub (5 Dec 2026)

Repo → Settings → Secrets and variables → Actions:

| Kind | Name | Value |
|---|---|---|
| Secret | `FTP_APP_USERNAME` | `deploy-app@horseandmind.ch` |
| Secret | `FTP_APP_PASSWORD` | from step 6 |
| Secret | `DEPLOY_TOKEN` | same as `deploy_token` in `config.php` |
| Variable | `API_DEPLOY` | `true` |

Already there from the website deploy: `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `FTP_DIR`, variable `SITE_ENV=production`.

How the deploy works (`.github/workflows/deploy.yml`, on every push to `main`):

1. **deploy-api** – runs `php api/tests/run.php` and the contract tests; on failure nothing is uploaded. Then uploads `api/app/` + `src/data/camps.json` to `/data/horseand/app` (never `config.php`, `var/`).
2. **deploy** – builds the site (incl. `dist/api/`), uploads it, then calls `POST /api/_deploy` with `X-Deploy-Token` (server checks, migrations, camps sync; refuses schema changes on a database with bookings if the newest backup is older than 26 h) and runs `api/tests/smoke.sh https://horseandmind.ch`.

## 9. First deploy (5 Dec 2026)

Branch `claude/clever-shannon-xcbr4x` fast-forward merged into `main` (commit `2fed384`).

- deploy-api: tests green, code uploaded ✔
- Website upload ✔ – site answers 200, forms unchanged (still Zoho, `apiBase ""`)
- «Finish API deploy» failed at first: `app/var/api.log` showed `SQLSTATE[HY000] [1045] Access denied for user 'horseand_crmapp'@'localhost'` – the password in `config.php` didn't match. Fix: new DB user password (Manage My Databases → Current Users → Change Password, generator **without symbols**, 32 characters), pasted into `config.php`. Note: `/api/offers` can only work after `/_deploy` has created the tables.
- Failed job re-run → **all green** (12:06 UTC): migrations applied, camps synced, smoke test passed.
- Live check: `/api/offers` → `{"offers":[]}` (all 2026 camps are past), `/api/slots` → 200 with empty days (no opening hours set yet – set in the CRM later), `/api/auth/me` → 401, `/api/_deploy` without token → 404, unknown paths → 404.

**Troubleshooting:** the API's generic «Etwas ist schiefgelaufen» always has the real cause in `/data/horseand/app/var/api.log` (File Manager → View). This session can see whether a GitHub run passed, but not its logs.

## 10. Nightly backup (5 Dec 2026)

cPanel → **Cron Jobs**:

1. «Cron Email» set to a real mailbox (was the default `horseand`, which nobody reads) – cron mails only when a job prints something, and the backup job prints only errors.
2. Test first with a temporary every-minute job that writes its output to a file:
   ```
   * * * * *  /usr/local/bin/php /data/horseand/app/jobs/backup.php > /data/horseand/app/var/cron-test.log 2>&1
   ```
   First result: `cannot write /data/horseand/backups/…` – the folder had **600**; a folder needs Execute → set to **700**. Next run: `hm-backup-20261205-121401.json.gz.enc` ✔ (the job decrypts every new file once before trusting it).
3. Test job deleted, real job:
   ```
   17 3 * * *  /usr/local/bin/php /data/horseand/app/jobs/backup.php > /dev/null
   ```
   Backups older than 30 days are deleted automatically, the newest 7 are always kept. Keep the `secret_key` in the password manager – without it the files can't be decrypted.

Gotcha: a cron job is only saved after clicking «Add New Cron Job» with all six fields filled – check «Current Cron Jobs».

## 11. Admin accounts without shell: one-time setup page (5 Dec 2026)

unaxus has no shell on this plan, so `bin/create-admin.php` can't be run. Instead: `/api/setup.html` (files in `api/public/`, logic in `api/app/src/Setup.php`) does the same over HTTPS:

1. Turn it on: create a code on the Mac (`openssl rand -hex 24`) and add one line to `config.php`:
   ```php
       'setup_code' => '…',
   ```
2. Each person opens `https://horseandmind.ch/api/setup.html` and enters the setup code, name, email, password (min. 12 characters) → the page shows a QR code + key for the authenticator app and the 10 recovery codes (shown once – save them) → test with a 6-digit code from the app.
3. Turn it off: delete the `setup_code` line from `config.php`.

Done so far: Kim's account (6 Dec 2026, deployed with commit `28e2233`). Manuela's follows later; in between the `setup_code` line in `config.php` is commented out with `//` (page answers «abgeschaltet», checked 6 Dec 2026) – remove the `//` for her setup, then comment it out or delete it again.

Safety: without `setup_code` (or with one shorter than 32 characters) the endpoints answer 404 like an unknown route; a wrong code also gives 404; max. 20 attempts per hour per IP; at most 2 accounts (`setup_max_admins`), then it refuses new ones; an account whose 2FA was never confirmed can fetch a new key with its own password, a confirmed one can't; every account creation is in the audit log. Nothing is stored in the browser.

## 12. Emails (notifications V1, 6 Dec 2026)

Spec: [`spec/SPEC-notifications.md`](../spec/SPEC-notifications.md), texts + previews: [`docs/mail-texts.md`](mail-texts.md). Sent by the server's own mail (PHP `mail()` → Exim, DKIM-signed), no mailbox password. Only used once the forms switch from Zoho (after `crm-admin`).

1. Add to `config.php` (before `];`) – the real addresses only here, never in the repo:
   ```php
       'mail' => [
           'from' => ['email' => '<Manuelas Adresse>', 'name' => 'Manuela Pattynama · Horse & Mind'],
           'alerts' => ['<Manuelas Adresse>', 'info@horseandmind.ch'],
           'transport' => 'mail',
       ],
   ```
2. Second cron job (cPanel → Cron Jobs), every 10 minutes – retries + 90-day clean-up, silent unless mails fail for good:
   ```
   */10 * * * *  /usr/local/bin/php /data/horseand/app/jobs/send-mail.php > /dev/null
   ```
   The `mail` block stays in `config.php` permanently (sender + alert recipients are read for every mail; deploys never overwrite the file). To change who gets alerts: edit `alerts` there.
3. Live test: `POST /api/_mailtest` with header `X-Deploy-Token` and `{"to": "<address>"}` sends one example of each mail ([Test] in the subject), no bookings created. Check: inbox not spam, «Received-SPF: pass», «dkim=pass», «dmarc=pass» in the headers, logo shows, .ics opens in the calendar.

**Done 6 Dec 2026:** `mail` block in `config.php`, live test with `/_mailtest` to Kim's horseandmind.ch address, Kim's Gmail and Manuela's address – «it all worked» (owner). Cron jobs checked 6 Dec 2026: `17 3 * * *` backup.php and `*/10 * * * *` send-mail.php (the every-minute backup test job had been left running since 5 Dec – fixed; extra test backups to delete by hand).

**Rundmail pace (10 Dec 2026):** unaxus doesn't publish an outgoing mail limit. Rundmails therefore start slowly and speed up: 30 in the first hour, then 20 more each hour (50, 70, 90), at most 100 per hour (`bulk_start`, `bulk_step`, `bulk_per_hour` in the `mail` block; defaults need no entry). If the server refuses a Rundmail, sending pauses for an hour and goes on at 80 % of what got through in the last hour; the CRM shows it on the Rundmail («Mailserver: … abgewiesen»). PHP `mail()` only reports refusals at hand-over – if Exim accepts mails and drops them later, the CRM doesn't see it. So during the first 2–3 hours look at cPanel → **Track Delivery** (deferred/failed, «exceeded the max emails per hour») and at bounces in the sender mailbox; if something shows up, press «Versand stoppen» and tell Kim.

## 13. Inviting people (6 Dec 2026)

CRM → Konto & Zugänge → «Person einladen» (name + e-mail). The person gets an e-mail «Einladung ins Horse & Mind CRM» with a personal link (`/api/setup.html#invite=…`, valid 7 days, one person, single use; only a hash of the token is stored; the token is in the URL fragment, so it never reaches server logs). They choose their password and connect the authenticator app themselves – **no `setup_code` needed any more**. Open invitations: «Neu senden» (new link, old one stops working) or «Zurückziehen». If the mail can't be sent, the CRM shows the link once to pass on by hand. The `setup_code` in `config.php` still works as a fallback but can stay commented out.

## 14. Zoho import (built 6 Dec 2026)

1. In Zoho: export **Kontakte** and **Abschlüsse** as CSV (Setup → Datenadministration → Export).
2. CRM → Konto & Zugänge → «Zum Import»: **first Kontakte, then Abschlüsse** – after each upload map the columns to the CRM fields (proposal pre-filled: Fax → Produkt / Camp, Twitter → Kind) and «Zuordnung speichern». Files: uploaded directly to `app/var/import/` (outside the web root, files 0600). Only real Zoho exports are accepted (column check). (Uploading via the cPanel File Manager into that folder still works.)
3. CRM → Konto & Zugänge → «Zum Import» → **Probelauf**: report (contacts new/merged/skipped, children, notes, opt-outs, bookings by kind and status, offers linked/created, «Bitte prüfen» list). Nothing is stored.
4. **Import starten** – needs a backup younger than 26 h (nightly 03:17); the CSV files are deleted afterwards. Running it again only adds what is new.

## Open steps

- [x] Fix the first-deploy error, re-run the workflow, `/api/offers` returns `{"offers": …}` (5 Dec 2026)
- [x] Admin account Kim – via the setup page, 2FA confirmed (6 Dec 2026)
- [ ] Admin account Manuela – later, with her phone: remove the `//` before `setup_code` in `config.php`, she uses /api/setup.html, then delete the line
- [x] cPanel 2FA (5 Dec 2026)
- [ ] New generated `horseand` password (my.unaxus.ch → «Passwort ändern»), if not done yet
- [ ] Live verification of the spec's success criteria 2–9, incl. one restore test (`bin/restore.php <file> --check`)

## Forgotten password (7 Dec 2026)

CRM login → «Passwort vergessen?» → e-mail → mail «Neues Passwort fürs Horse & Mind CRM» with a link `/admin/#passwort=…` (1 hour, single use, only a hash stored, token in the URL fragment). New password + **the current code from the authenticator app** (or a recovery code) – e-mail alone is never enough; an account whose 2FA was reset gets «bitte neu einladen». Same answer for unknown addresses, max. 1 mail per account per 2 min, 5 requests per IP per hour. All sessions of the person end. Code: `Auth::resetRequest/resetConfirm`, migration `013_password_resets.sql`, tests `api/tests/api/password_reset.php`.

## 2FA fallback chain (admin login)

1. Recovery code (10 per admin, single-use).
2. The other admin resets your 2FA in the CRM (needs their own password + code). At the next login the CRM shows a new key (app link, QR code on larger screens, key to type) and new recovery codes. Until the first code from the app confirms it, every login shows a fresh key again (7 Dec 2026: before, a setup broken off once left the person locked out).
3. `bin/reset-2fa.php <email>` on the server (shell).
4. unaxus support (database access).

Lock-out: 5 wrong passwords or codes lock that account for 15 min; 20 failures from one connection (IP) block all logins from it for 15 min (7 Dec 2026: was 5, so one person's typos locked everyone on the same Wi-Fi). Unlock at once in phpMyAdmin: `UPDATE users SET failed_logins = 0, locked_until = NULL; DELETE FROM rate_limits WHERE bucket LIKE 'loginfail:%';`

## Rollback

- API only: delete `public_html/api/` – the website is unaffected; forms don't use the API yet.
- Database: `bin/restore.php <backup-file> --check` first, then `--yes`.
- Turn off API deploys: set the variable `API_DEPLOY` to anything but `true`.
