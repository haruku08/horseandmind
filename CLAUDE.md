# Horse & Mind – Project Context

Rebuild of **horseandmind.ch**, the website of Manuela Pattynama (pferdegestütztes Coaching for children and adults, Winterthur). Site language: **German (Swiss)** – use "ss" not "ß", address visitors with "du".

## Where we are (as of 25 Oct 2026)

- Old site: WordPress 7.1 with a page builder, Bookly booking plugin, Calendly for the Erstgespräch, and HTML webforms posting to **Zoho CRM (free edition)**. Replaced by the new site on 29 Nov 2026 (files in `public_html/wp-old/`, locked).
- New site: **static HTML** in this repo, built by `build.mjs` (Node, no dependencies – keep it dependency-free). All pages have content (written 26 Oct from facts found via Google's index of the old site – Manuela to review); remaining gaps are `[PLACEHOLDER]`s and a few todo boxes, both listed by the build. Not deployed yet.
- **Demo of booking + CRM (31 Oct):** `apiBase: "mock"` → `src/assets/js/mock-api.js` answers the booking API in the browser (localStorage, seeded example data) and powers the CRM at `/admin/` (`src/assets/js/admin.js`, `src/assets/css/admin.css`, `src/layout-admin.html`, page meta `"layout": "admin"`). Owner chose: no database, mock slots, no emails for now. Production build fails while mock is on.
- 1 Nov: pages simplified and rebuilt with apple.com-style components (see decision 2). Owner's final designs will follow.
- **13 Nov: old site crawled** (`docs/old-site.md`): all 54 old URLs redirect or exist, Zoho keys + Manuela's field usage wired in, real facts taken over (Reitpädagogik schedule, kids price, AGB, partners), new page Leadership & Team (removed again 15 Nov 2026, owner's decision – URL 301 → /pferdeunterstuetztes-coaching/), **photos from the old site in all 19 photo spots** (web versions until originals arrive), Google Analytics behind a consent banner. Heroes are full-screen.
- **6 Dec 2026: Rundmails module live** (CRM → Rundmails, see decision 9): one info e-mail to all contacts; first use = the move to the Svevatoka Hof (template «Umzug» with Manuela's text). Not sent yet.
- A design proposal canvas exists in claude.ai ("Horse & Mind Redesign"): homepage, camp page, camp sign-up on phone, 1:1 slot picker, mini-CRM inbox.

## Decisions made

1. **Static site, same URLs as the WordPress site** (SEO). Old URLs that changed are 301-redirected in `src/static/.htaccess`.
2. **Components (1 Nov 2026): apple.com as reference for components, not fonts.** `site.css` is a small component system: sticky blurred global nav (`.gnav`, full-screen menu on phones), **mega menu** instead of a section bar (13 Nov 2026: `MENU` in build.mjs → `{{nav_items}}`; Erwachsene/Kids/Über mich open a full-width panel with every page + one-line description + a photo, hover with delay / keyboard focus / first tap on touch, Escape closes, page dimmed behind; on phones the panels are plain lists in the full-screen menu; no CTA inside the panels – the only «Erstgespräch buchen» button is in the top bar), emotional photo hero on every page (`.hero` = one full-width photo `{{ph:…}}` with the text on it in `.hero-content`, dark shade at the bottom, slow settle animation; sizes `.hero` home, `.hero--page`, `.hero--short` for form pages; legal/404/danke have no hero), tiles (`.tiles/.tile`, `--dark`, `--wide`), highlight cards (`.bento/.cell`), numbered steps (`.steps/.step`, only for real sequences), gallery with paddles (`[data-gallery]`), compare columns (`.compare`), spec rows (`.specs`), FAQ accordion, pill buttons (`.btn`, `--secondary`, `--light`, `--sm`) and "›" links (`.more`), form pages in `.form-layout`, booking picker as selection tiles. Footer: Apple-style with breadcrumbs (`{{crumbs}}`). Copy style: short headline with a period, one-line subhead, max. two actions. Radius scale: tiles 28 · cards 18 · controls 12 · pills.
3. **Look (13 Nov 2026): Biings Design System as style reference** (biings.design, CC BY 4.0 – credited in the Impressum and site.css header; their name/logo and their commercial fonts Averta/Plush are not used). Apple-style structure stays; surfaces follow Biings; **colors are the old horseandmind.ch palette (13 Nov 2026)**: dark-brown text `#262318`, rose-white page `#FFF8F7`, tiles `#F6EEE8`, beige `#ECDFCE`, near-black dark tiles `#141618`, brand rose `#C2847A` (decoration only – too light for text) with `#94554B` as the readable accent for buttons/links, amber `#F7AB00` sparingly, small radii (tiles 18 · cards 12 · buttons/fields 9 · tags pill), soft shadows with lift on hover, pastel gradient cards from the old palette (rose, beige, amber, mist – tiles alternate automatically), film grain on tinted areas (`--grain`), gradient titles (dark brown→rose) on tile/compare titles and `.is-gradient` headlines, near-black dark tiles. Fonts: **Ubuntu 700 for the logo**, **Fraunces** for headlines, **Plus Jakarta Sans** for text – all self-hosted in `src/assets/fonts/` with their licenses. The CRM (`admin.css`) uses the same color tokens but an admin layout (13 Nov 2026): dark near-black sidebar with Ubuntu logo and rose active marker on desktop, dark top bar + bottom tabs on phones, tab-style filters, lists as tables from 900px, plain sans-serif (no Fraunces), status as segmented control. Owner: design only, no new CRM features for now. **Contact detail (6 Dec 2026):** no separate edit page any more – every field (Name, E-Mail, Mobile, Adresse, each child) edits in place on `#kontakt/<id>` (pencil or click on the row, Enter saves, Esc cancels; saves only that field via PATCH); key figures strip; from 1180px two columns (details left, tasks/bookings/timeline right). Old `#kontakt-bearbeiten/<id>` links redirect. Imagery is very important to the owner.
4. **Photos:** every `{{ph:Label|class}}` spot now has a photo from the old site (`src/assets/img/photos/<slug>.jpg`, alt texts in `photos.json`); swap in the owner's originals with the same file names when they arrive.
4b. **Analytics + cookies:** Google Analytics 4 `G-RY5BHSBLTG` (site.json → analytics), loaded only in production builds and only after consent. The cookie banner (`site.js`, Akzeptieren/Ablehnen equally prominent) shows on every build incl. previews; choice in localStorage `hm-consent`; declining later deletes the `_ga*` cookies. Cookie policy page `/cookies/` (cookie table, current choice, «Cookie-Einstellungen ändern»); footer links «Cookies» + «Cookie-Einstellungen»; Datenschutz section `#analytics`.
4c. **Photos chosen 15 Nov 2026** from Drive «Imagery» (root folder only; subfolders not used, except the brown-haired girl with Starlett on the Kids pages – the blonde girl must not appear). Portrait = Manuela with the white dog (21.09.23-303), Kontakt = cat and horse (2020). Two river photos (21.09.23-169/170) are never used. Selection page: https://claude.ai/artifact/RadoRSbDCH85mx21GyGHU1. Logo: HORSE& Ubuntu 400 + MIND Ubuntu 700. **Logo mark (15 Nov 2026)** from the owner's Penpot file (horse head + woman's profile line drawing, round badge; their file said «HORSES», owner confirmed «HORSE»): `src/assets/img/logo/` – `horseandmind-mark.svg` (drawing only, currentColor, inlined in the header + CRM via `{{logo_mark}}`), `horseandmind-badge.svg` (round badge from the owner's latest file: HORSE Ubuntu 400 + &MIND Ubuntu 500, text outlined, thin ring, brown #5B3D2C on beige #ECDFCE – footer), `apple-touch-icon.png`; `favicon.svg` = badge zoomed on the head; `og-image.jpg` = badge on the autumn hero photo.
4d. **Team:** Manuela only (Rahel Deloof from the old site left out, owner's decision 13 Nov 2026).
5. **Hosting/deploy:** host is **unaxus.ch (cPanel, Apache; main domain folder `public_html`, cannot be re-pointed → switch by moving WordPress into `public_html/wp-old/`)**, 14 Nov 2026. GitHub repo (public since 13 Nov 2026, for free GitHub Pages) → GitHub Action builds and uploads `dist/` via FTP(S) to the existing host; staging subdomain folder outside `public_html`, FTP accounts limited to the target folder. Test on a staging subdomain first, then switch `FTP_DIR` to the live folder. Secrets needed: `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `FTP_DIR`.
6. **Booking – direction agreed:** drop Bookly, Calendly and eventually Zoho. Build our own:
   - **1:1 sessions** (Erstgespräch, Coaching, Reitpädagogik): free slots read from **Manuela's Google Calendar** (free/busy), booking creates the event and sends the client a Google invite.
   - **Camps:** fixed dates with seat limits, waitlist when full.
   - **Mini-CRM** instead of Zoho: contacts, children (linked to parent), bookings with status (Neu → Kontaktiert → Gebucht → Bezahlt → Abgeschlossen), notes, CSV export, private admin page usable on phone. Each form may have its own fields (store extras in a flexible `details` JSON on the booking) – the owner currently misuses Zoho's ~10 free custom fields, this is a main reason to move.
   - **Backend (15 Nov 2026, owner's decision): own MySQL database at unaxus (cPanel) + small PHP API on the same host**, not on AWS/Supabase (Supabase Zurich was offered; owner wants it on own hosting). This reverses the earlier «no PHP» call – so: API outside the web root where possible, prepared statements only, admin login with 2FA, secrets in a config file outside `public_html`, rate limiting, nightly DB backup. Secrets (Google, DB) must never be in the static site.
   - Confirmation/reminder emails via a sending service (e.g. Resend).
   - Not decided yet: payments online or not.
   - **Until our backend exists ("website only" phase):** contact and camp forms post to the existing **Zoho CRM webform** (`site.json` → `zoho`, keys still to copy from the old site), Erstgespräch via Calendly. Zoho redirects to `/danke/`.
7. **Zoho migration (later):** owner will export Leads/Contacts as CSV and explain which misused field means what. Plan: map fields, dedupe by email, link parents/children, keep Zoho ID, dry run with report, then import; run both systems in parallel 1–2 weeks.

8. **Brand guide (15 Nov 2026, `docs/brand-colors.png`) + newest logo «logo-full-2024»:** Old rose #C2847A, beige #ECDFCE, Licorice #262318, grey #686869, Anti-flash white #F3F6F7, Snow #FFF8F7; semantic Warning #FFA042, Success #6ABC49, Error #FF5998, Info #3AC5FC – too light for text, so each has `-soft` (background) and `-ink` (text, ≥ 4.5:1) tokens in site.css; used for camp seat chips, form messages, CRM status pills. Note: some hex labels in the guide don't match their swatches (Caput mortuum says #64322B, swatch #ECDFCE; Licorice #0b0014 vs #262318; Alice blue #DAE3E7 vs #686869) – the swatch colours are used. **15 Nov 2026: guide colours are the base** – tinted sections/footer = light Old rose #F5EAE8 and CRM background #F9F3F2 (Anti-flash white was too cold, owner 15 Nov 2026; kept only as token --antiflash), dark tiles/CRM sidebar = Licorice #262318 (was #141618), body text Licorice, hairlines beige, field borders grey #686869, labels on photos beige; only derived shades kept are the readable accent #94554B/#7E4840 (Old rose is 2.9:1 on white), the semantic -soft/-ink shades and pastel gradient tints. Logo: rose disc, beige ring + beige drawing, wordmark HORSE (Ubuntu 400) &MIND (700) in grey, tagline «by Manuela Pattynama» (Kreon 300, rose), all text outlined: `logo/horseandmind-logo.svg` (footer), `logo/horseandmind-badge.svg` (disc only: link preview), `favicon.svg` + `apple-touch-icon.png` (zoomed rose disc); header = rose line drawing + grey wordmark.

9. **Rundmails (6 Dec 2026, live):** info e-mails to all contacts, built into our CRM (not the marketing `newsletter` module – no double opt-in, no tracking, no images but the logo). Owner's first use: the move to the Svevatoka Hof (Binzenloo → Eidberg, move 19 Dec 2026, offers resume Mon 4 Jan 2027).
   - **Code:** `api/app/src/Mailings.php` (endpoints `POST /admin/mailings`, `PATCH|DELETE /admin/mailings/{id}` – drafts only, `POST …/{id}/test`, `…/{id}/send {confirm: <count>}`, `…/{id}/cancel`), migration `011_mailings.sql` (`mailings` table; `mail_outbox.mailing_id` + `contact_id`), `MailLayout` blocks (`h2`, `ul`, `quote`, `details`, `p`, preheader; `MailLayout::inline()` = **bold** + clickable e-mail/URL/www.horseandmind.ch/Swiss phone), `Mailer` `bulk` flag (List-Unsubscribe mailto «Abmelden» + Precedence: bulk). CRM: `viewMailings`/`viewMailing` in `admin.js` (templates in `MAIL_TEMPLATES`, JS preview `parseMail`/`mailPreview` mirrors the PHP parser – change both together), demo in `mock-api.js`. Tests: `api/tests/api/mailings.php`. Rendered example: `docs/mail-previews/rundmail-umzug.png` + `.html` (logo inlined). **Preview links:** the «Umzug» mail as it arrives (private artifact, share from its page): https://claude.ai/artifact/NYTJqYzXFEVoGL8c6ku3pq · CRM editor demo (nothing is sent): https://haruku08.github.io/horseandmind/admin/#rundmails. If the «Umzug» template text changes, re-render the `.html`/`.png` and republish the artifact.
   - **Text format** (light markdown): `# Titel` (first line = heading), `## Zwischentitel`, `- Punkt`, `> hervorgehobener Satz`, consecutive `**Label:** Wert` lines = beige info card, `**fett**`; blank line = new paragraph.
   - **Safety rules:** a test mail to the logged-in person is required after every change; sending needs the recipient count typed in; a mail that was sent can't be edited or deleted; «Versand stoppen» cancels what isn't sent yet.
   - **Recipients (picker added 6 Dec 2026):** per Rundmail «Alle Kontakte» (default) or «Personen auswählen» – card «2. Empfänger» in the editor with search (name, e-mail, town), filter (with children, booked kind, per camp), «Alle wählen»/«Keine wählen» for the shown rows, explicit «Empfänger speichern»; also from Kontakte: select rows → bulk action «Rundmail» → pick an existing draft or a new one from a template, the selection becomes its recipient list. Stored as `mailings.audience` (JSON list of contact ids, NULL = all; migration `012_mailing_audience.sql`; API `PATCH /admin/mailings/{id} {audience: null | {contactIds: [...]}}`, snapshot `mailings[].audience` + `reach`). Changing recipients doesn't need a new test mail; the send confirmation uses the picked count. Picked or not: only contacts with a valid e-mail, each address once, except unsubscribed ones (withdrawn `newsletter` consent: Zoho opt-outs, or the «Keine Rundmails (abgemeldet)» checkbox in the contact's «Angaben» card → `PATCH /admin/contacts/{id} {noMail}`; snapshot field `contacts[].noMail`). Footer asks people to reply «Abmelden» – handled by hand with that checkbox.
   - **Sending:** one outbox row per recipient (kind `mailing`), `next_at` spread at `mail.bulk_per_hour` (config.php, default 100, clamp 10–1000); the first are sent right away, the rest by the existing `send-mail.php` cron (every 10 min). Rundmail rows stay out of the booking mail list (`mails` in `/admin/data`); progress per mailing in `mailings[].progress`, audience in `mailingAudience`. Deleting a contact deletes their Rundmail rows.

## Options considered and set aside

- ~~PHP on the shared host~~ – first dropped over security/maintenance concerns; **chosen after all on 15 Nov 2026** (data on own hosting). Supabase/Workers set aside instead.
- **Pure React app** – rejected: a browser-only app can't hold API keys; a static site plus small server functions is faster and better for SEO.
- **Zoho Bookings / keep Calendly** – would work with Zoho CRM, but the owner wants one simple system of their own.
- **Keep Zoho via webform or API** – possible (the free edition does include API access), but its field limits are the problem, so it gets replaced by the mini-CRM. Zoho stays running until the import is done.
- **Keep WordPress, only new theme** – rejected in favour of the static rebuild.

## Repo layout

```
build.mjs                     builder: src/ → dist/  (`node build.mjs`, `npm run preview`)
src/layout.html               header, nav, footer, meta
src/pages/**/index.html       one page per folder; starts with <!--meta {...} -->
src/data/camps.json           camp dates (past ones hide automatically, build + client side)
src/data/camps.mock.json      example camp dates, only merged in demo mode
src/data/site.json            apiBase, zoho webform bridge, services, address, venue, email, summary (feeds schema.org + llms.txt)
src/data/photos.json          alt texts for photos in src/assets/img/photos/ (file name = slot label slug)
src/assets/css|js|img|fonts   styles, site.js (nav, camp dates, forms, Zoho bridge, slot picker), self-hosted fonts
src/static/                   .htaccess, robots.txt → site root
.github/workflows/deploy.yml  build + FTP deploy on push to main
api/app/                      PHP API (outside the web root on the server): src/ classes, migrations/, jobs/ (backup, send-mail cron); tests in api/tests (`php api/tests/run.php`)
api/app/src/Mailings.php      Rundmails (decision 9)
```

Build output also includes `sitemap.xml` (with git `<lastmod>`), `llms.txt` (summary for AI assistants) and per-page schema.org `@graph` (LocalBusiness, BreadcrumbList, Person on /ueber-uns/, Event per upcoming camp). FAQ blocks (`<details class="faq"><summary>…</summary><div class="faq-a">…</div></details>`) become FAQPage schema. `[ALL CAPS]` placeholders are highlighted on the page. The build warns about todo boxes, placeholders and empty photo slots. `SITE_ENV=production` makes the site indexable; anything else = noindex + robots block (deploy requires the repo variable `SITE_ENV`). `BASE_PATH=/sub` serves the site from a subfolder (GitHub Pages preview); links in HTML/CSS get the prefix, scripts use `HM_CONFIG.base`.

Old-site inventory (plugins, Zoho field meaning, facts, photo sources): `docs/old-site.md`. Search Console, GA settings and AI-search plan: `docs/google-and-ai-search.md`.

SEO/AI-search facts (29 Nov 2026): `site.json → business` (alternate names, topics), `person` (Manuela: description, credentials, memberships, sameAs), `offers.list` (one schema.org Service per offer page: audience, minAge, price or null) feed the JSON-LD graph (ProfessionalService + Person + WebSite + WebPage on every page, Service on offer pages) and `llms.txt` (fact sheet, offers, all FAQs by page). Each page's first photo becomes its `og:image` (home keeps og-image.jpg); photos get width/height. Title pattern «Name – what it is | Horse & Mind» (the part before « – » / « | » is the breadcrumb name). IndexNow ping after live deploys (key file `src/static/<key>.txt`).

Page tokens: `{{camps:list:<camp>}}`, `{{camps:band}}`, `{{camps:options:<camp>}}`, `{{ph:Label|class}}`, `{{year}}`. Page meta keys: `title`, `description`, `nav` (erwachsene|kids|camps|ueber), `noindex`.

## Booking API contract (frontend already built against it)

- `POST {apiBase}/bookings/camp` – camp sign-up: date id (or `interesse`), parent fields, `children: [{name, age, notes}]`, message, consent flags, `source`.
- `GET {apiBase}/slots?service=<id>&days=21` → `{ "days": [ { "date": "YYYY-MM-DD", "slots": ["09:00"] } ] }`
- `POST {apiBase}/bookings/appointment` – `service`, `start` (`YYYY-MM-DDTHH:MM`, Swiss time), contact fields.
- `POST {apiBase}/contact` – contact form.
- Responses: 2xx with optional `{message}`; errors with `{error}` (German, shown to user).
- Every form has a honeypot field `company` (must be empty) and `source` (`web:kids-camp`, `web:termin`, `web:kontakt`).
- While `apiBase` is empty: forms post to Zoho if `site.json → zoho.<form>.action` is set, otherwise they ask the visitor to email; `/termin/` shows a Calendly fallback.

## Open to-dos

Website:
- [ ] Manuela reviews all page texts. Facts now from the old site (13 Nov): Reitpädagogik schedule + waitlist, kids 1:1 price on request, AGB, partners. Still generic copy to check: FAQ answers, «Was du mitbringen solltest» (Kursort), /kids/ hub
- [x] 16 Nov 2026: «Familien» removed from target-group copy; no duration shown for Ruhe im Chaos (owner: leave open).
- [x] 15 Nov 2026: prices for Coaching, Ruhe im Chaos, Wingwave, Reitpädagogik = no price shown (rows removed 15 Nov 2026, owner: prices on request; no session count/duration shown); UID CHE-419.735.904; photos © reflected horses, Valentina Marina (reflectedhorses.ch); host unaxus GmbH, Espenstrasse 137, 9443 Widnau
- [x] 22 Nov 2026: kids 1:1 price = «Auf Anfrage» (owner); Starlett/Zappa texts written from the owner's brief (Starlett cute and fine, Zappa nice and gentle). Camp price confirmed CHF 360 (15 Nov 2026, camps.json price; null shows [PREIS CAMP])
- [x] 22 Nov 2026: AGB + Datenschutz approved by owner, todo boxes removed (Kursort «Anreise» = Google Maps route link, owner 15 Nov 2026)
- [ ] Original photos to replace the web versions (same file names), photo og-image
- [ ] Switch forms to Zoho for go-live: `site.json` apiBase `""` (now `"mock"` for the demo); keys are filled. Send one real test lead per form
- [ ] Next camp dates in `camps.json` (all 2026 dates are past)
- [ ] Legal check of Impressum, Datenschutz (now incl. Google Analytics, Zoho EU, Calendly), AGB
- [ ] Google Business Profile with Hegifeldstrasse 6B
- [ ] Search Console lost (15 Nov 2026): the old site's Rank Math verification tag was missing the token's last character. DNS TXT `google-site-verification=…flA6IUI` added in cPanel Zone Editor 15 Nov 2026 – Domain property verified again 15 Nov 2026; full token also in `site.json → searchConsole.verification` (production only). Next: Bing Webmaster Tools (`bingVerification` if import fails). AI-search plan A–D in `docs/google-and-ai-search.md`
- [x] Preview on GitHub Pages: https://haruku08.github.io/horseandmind/ (`.github/workflows/pages.yml`, `BASE_PATH=/horseandmind`). Repo is **public** since 13 Nov 2026. Pages deploys only from `main` → merge the work branch into `main` to update the preview. FTP deploy (`deploy.yml`) is skipped until `SITE_ENV` is set.
- [x] 29 Nov 2026: **Binzenloo switched off** (owner): course location page `/ueber-uns/kursort-binzenloo-winterthur/` kept in src/ with meta `"disabled": true` (not built) and 302 → /ueber-uns/ in `.htaccess`; «Ort» rows, «Wo finden … statt?» FAQs, partner card, menu/footer links removed; `site.json` venue = null (no Event location, no llms.txt line). New location **svevatoka** follows mid-December 2026 → set venue, add Ort/FAQ back, re-enable or replace the page, drop the 302. Texts approved by owner; camp form → Zoho tested OK; launch without camp dates is fine.
- [x] 22 Nov 2026: /kontakt/ has no form any more (owner: show only email + phone, like the old site); Zoho now only gets the camp sign-up.
- [x] Staging live 15 Nov 2026: https://staging.horseandmind.ch (unaxus, FTP account `deploy-staging@` → folder `staging.horseandmind.ch`, repo variable `SITE_ENV=staging`); forms → Zoho (`apiBase ""`), GitHub Pages keeps the demo (`API_BASE=mock`). Since 6 Dec 2026 `/admin/` is in every build: demo data on GitHub Pages, the real CRM (login + 2FA, same-origin `/api`) on horseandmind.ch. Redirect test passed.
- [x] **29 Nov 2026: LIVE.** Full cPanel account backup downloaded; FTP account `deploy@horseandmind.ch` → `/data/horseand/public_html`, `SITE_ENV=production`, `FTP_DIR=./`; WordPress moved to `public_html/wp-old/` (locked with `Require all denied`, original `.htaccess` kept as `.htaccess-wordpress` for rollback). Smoke test passed: 51 old/new URLs 200 or 301 → right page, http/www → https bare domain, robots allows, index meta, 404, wp-old 403. Staging (`staging.horseandmind.ch`) no longer updated. Walkthrough doc: https://claude.ai/artifact/HDi9WTzLB6jznajuX6aUoC
- [ ] **Rundmail «Umzug Svevatoka Hof»** (CRM → Rundmails, live since 6 Dec 2026, recipient picker since 7 Dec 2026, not sent yet; preview: https://claude.ai/artifact/NYTJqYzXFEVoGL8c6ku3pq): Manuela reviews the template text, sends a test mail to herself, then sends (≈354 contacts, ~100/hour via the send-mail cron). Ask unaxus for the outgoing mail limit and set `mail.bulk_per_hour` in config.php if it is lower. Replies «Abmelden» → tick «Keine Rundmails» on the contact. After the move: set the website venue to Svevatoka Hof (address still missing).
- [ ] Aftercare: GA Realtime check + key event `/danke/`, Zoho test lead, Search Console sitemap + indexing, Bing import, 4 weeks of 404 checks; after a week delete `deploy-staging@` FTP account; after 3 months delete `wp-old/` + WP database

Later (backend – replaces mock-api.js, same API + CRM functions):
- [ ] Durations for Coaching / Reitpädagogik in `site.json` services
- [ ] Booking backend (Supabase or Workers) + Google Calendar + emails
- [ ] Mini-CRM admin page
- [ ] Zoho CSV import (field meaning in `docs/old-site.md`)

## Findings from the old site worth remembering

- 26 Oct 2026: «Ruhe im Chaos» is for **parents of neurodivergent children** (ADHS, ASS), a 3-month intensive with Epigenetik, Selbstliebe, Kommunikation – not a general adult offer. "Erwachsene" nav now goes to /pferdeunterstuetztes-coaching/ (hub). More old URLs found and redirected (see `.htaccess`), incl. Bookly pages under /buchung/ (→ /termin/, except our camp sign-up). Old phone on the site: +41 76 507 78 37.

- Review 25 Oct 2026 (via Google index; live site not reachable from the sandbox): indexed URLs include `/kids/` and `/kids/workshop/` – now a `/kids/` hub page and a 301 for the workshop. Official address confirmed: Hegifeldstrasse 6B, 8404 Winterthur (the old Kontakt page's «Schlossackerstrasse 30» is wrong, owner 22 Nov 2026). Public email: info@horseandmind.ch.
- Searching "Manuela Pattynama Horse & Mind" finds nothing – weak entity signal for Google and AI assistants; the Über-mich page, Person schema and consistent name/address across profiles fix that.

- Camp dates were stale (past dates still shown as "Warteliste") – hence automatic hiding.
- Zoho "Lead Source" dropdown was visible to visitors – now a hidden `source` field.
- Impressum, Datenschutz and Cookie Policy all linked to the same page – now separate.
- Steps said "15 Min Kennenlerngespräch" but Calendly is 30 min – resolved to no fixed duration in copy.
- Typos fixed in carried-over text (Voltigier-, Western-Reitstil, übernimmt).

## Working conventions

- Keep the site dependency-free unless there's a strong reason; plain HTML/CSS/JS.
- Accessible markup: real buttons/links/labels, 44px touch targets, visible focus.
- Don't invent facts (prices, durations, dates) – use `[PLACEHOLDER]` and list it in the to-dos.
- Commit messages in English; site copy in Swiss German.
