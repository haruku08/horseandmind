# Spec: notifications (V1 = email)

Status: **approved** (owner, 6 Dec 2026); V1 built 6 Dec 2026 (not live yet – forms still on Zoho). Texts for Manuela's review: [`docs/mail-texts.md`](../docs/mail-texts.md). Module of the [capability map](capability-map.md); builds on [`backend-core`](SPEC-backend-core.md) (live since 5 Dec 2026).

## Objective

When someone signs up or books through our own backend, two things happen automatically:

1. **The person gets a confirmation email** with what they booked (camp date or appointment time), from Manuela's address, in Swiss German, «du».
2. **Staff get an alert email** with all details, so nothing is missed while the CRM page (`crm-admin`) isn't on real data yet.

A booking must **never fail because an email fails**: mails go into an outbox in the same database transaction as the booking and are sent right after, with retries.

**Not in V1** (owner, 6 Dec 2026): SMS and WhatsApp – later behind the same outbox (`channel` column). Google Calendar for the Erstgespräch belongs to the `appointments` module.

**Switch from Zoho** (owner, 6 Dec 2026): the camp form keeps posting to Zoho until `crm-admin` works (Manuela can log in at `/admin/` and edit bookings). This module is built and tested now, but live forms only use it after that switch (`apiBase "/api"`).

## Decisions (owner, 6 Dec 2026)

| Question | Decision |
|---|---|
| Sender of customer mails | **Manuela's address** (`From` + `Reply-To`), name «Manuela Pattynama · Horse & Mind». The address lives in `config.php`, not in the repo. |
| Staff alerts to | **Manuela + info@** (both addresses in `config.php`) |
| «Beratungsgespräch» | = the free **Erstgespräch** (30 min, by phone – as on `/termin/`) |
| SMS / WhatsApp | later |
| Zoho switch | after `crm-admin` |

## How mail is sent

- **PHP `mail()` → the local Exim of the unaxus server** (sendmail), envelope sender set to the From address (`-f`). No SMTP login, so **no mailbox password on the server**. Exim signs with the domain's DKIM key; SPF/DMARC already pass for the server (checked 30 Nov 2026).
- Behind a small `Mailer` interface: `MailTransport` (production), `ArrayTransport` (tests, captures mails), `FileTransport` (local dev: writes `.eml` files to `api/var/mail/`). A later switch to SMTP or an API (e.g. MailerSend) only replaces the transport.
- Messages: UTF-8, `multipart/alternative` (plain text + simple HTML, no external images, no tracking), quoted-printable bodies, RFC 2047 encoded headers, `Message-ID` on our domain, `Auto-Submitted: auto-generated` on alerts. Header injection impossible: names/addresses are validated and newline-free before they reach headers.
- Appointment confirmations carry an **`.ics` attachment** (one VEVENT, Europe/Zurich, 30 min, «Erstgespräch mit Manuela Pattynama (Telefon)») so the person can add it to their calendar.

## Outbox

New table `mail_outbox` (migration `003_mail_outbox.sql`):

| Column | |
|---|---|
| `id`, `created_at`, `updated_at` | |
| `kind` | `camp.confirmation`, `camp.waitlist`, `camp.interest`, `appointment.confirmation`, `staff.alert` |
| `booking_id` | nullable FK |
| `to_email`, `to_name` | |
| `subject`, `body_text`, `body_html`, `attachments` (JSON, small) | rendered at insert time, so what was sent is exactly what's stored |
| `status` | `pending` → `sent` / `failed` |
| `attempts`, `last_error`, `sent_at` | |

- Rows are inserted **inside the booking transaction**; after the commit the request sends that booking's pending mails (`Outbox::flush(bookingIds)`), so mails go out within a second.
- **Retry:** cron `jobs/send-mail.php` every 10 minutes sends anything still `pending` (e.g. Exim was down), up to 5 attempts with growing delay; then `failed` + one error line in `api.log`. The nightly backup includes the table.
- **Retention:** bodies of `sent` rows older than 90 days are emptied (keeps who/when/what kind, drops content) – data minimisation, done by the same job.

## Mails (texts drafted by me, reviewed by Manuela before the switch)

All customer mails: greeting with first name, what was booked, what happens next, Manuela's signature (name, Horse & Mind, phone +41 76 507 78 37, horseandmind.ch). No invented facts – anything unknown is an open question below.

| Kind | Sent when | Content |
|---|---|---|
| `camp.confirmation` | camp sign-up with a seat | camp name + dates + times + place, children's names, price per child from `camps.json`, «Manuela meldet sich mit den weiteren Infos» |
| `camp.waitlist` | camp full | same, but «du stehst auf der Warteliste, wir melden uns, sobald ein Platz frei wird» |
| `camp.interest` | «Interesse» (no date yet) | thanks, «wir melden uns, sobald die nächsten Camp-Daten feststehen» |
| `appointment.confirmation` | Erstgespräch booked | date + time (Swiss), 30 min, by phone: «Manuela ruft dich unter <Nummer> an», how to cancel/move (reply to this mail) + `.ics` |
| `staff.alert` | every camp sign-up, appointment, contact message | subject e.g. «Neue Camp-Anmeldung: <Camp> – <Name> (Warteliste)», all form fields incl. `details`, children + notes, consent flags, source, link to `/admin/` |

Contact messages (`POST /contact`, no form on the site at the moment) get only the staff alert.

## Config (`config.php`, server only)

```php
'mail' => [
    'from' => ['email' => '…', 'name' => 'Manuela Pattynama · Horse & Mind'],
    'alerts' => ['…', '…'],          // Manuela + info@
    'transport' => 'mail',            // 'mail' | 'file' (dev) | 'array' (tests)
],
```

Missing `mail` block → bookings still work, customer mails stay `pending` (staff alerts need `alerts` to be queued at all), `/_deploy` check reports `mail: not configured`.

## Testing

- Unit: message building (encodings, multipart, `.ics` validity, header-injection attempts rejected), templates render for every kind with umlauts and odd input.
- API: each booking route inserts the right outbox rows in the same transaction (booking rolled back → no mails); honeypot → no mails; transport failure → booking still 201, row stays `pending`; retry job sends it; 5 failures → `failed`.
- Contract tests unchanged (mails don't change the API).
- Live, before the Zoho switch: one test booking of each kind to Kim's address; check inbox (not spam), DKIM/SPF/DMARC pass in the headers, `.ics` opens in Apple/Google Calendar; one run through mail-tester.com.

## Boundaries

- Always: mails only to the person who booked and the configured staff addresses; no mail content in logs (ids + status only); booking success never depends on mail.
- Ask first: changing texts after Manuela approved them; adding recipients; any external mail service.
- Never: mailbox passwords in the repo or `config.php` for V1; newsletter/marketing mails through this path (that's the `newsletter` module with consent).

## Success criteria

1. Every booking route creates the right mails in the outbox atomically with the booking.
2. Customer mail arrives in a normal inbox (Gmail + one Swiss provider) from Manuela's address; replies reach her mailbox.
3. Staff alert arrives at Manuela + info@ with all fields.
4. Appointment mail's `.ics` adds a correct 30-min event in Europe/Zurich.
5. Mail outage → bookings still succeed; mails go out by the retry job once the server is back.
6. Full test suite green on SQLite and MySQL.

## Open questions (for Manuela)

1. Camp confirmation – **next steps after sign-up**: does she send an invoice / payment details (bexio?) or is it paid on site? What should the mail say?
2. Camp – anything the parents must know right away (what to bring, where exactly – the new location svevatoka from mid-December)?
3. Erstgespräch – **how to cancel or move**: «antworte einfach auf diese Mail» OK?
4. Signature: phone number +41 76 507 78 37 still correct for customers?
5. unaxus: **sending limit per hour/day** (support ticket) – irrelevant at today's volume, but good to know.
6. Datenschutz page: add a sentence that confirmation emails are sent from our own server (when the forms switch from Zoho).
