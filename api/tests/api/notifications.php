<?php
declare(strict_types=1);

/** App with camps, opening hours and a capturing mail transport. Returns [app, transport]. */
function notify_app(array $config = []): array
{
    $t = new ArrayTransport();
    $app = camp_app(array_replace_recursive([
        'mail' => ['from' => ['email' => 'manuela@example.ch', 'name' => 'Manuela Pattynama · Horse & Mind'], 'alerts' => ['manuela@example.ch', 'info@example.ch'], 'transport' => $t],
        'ip_salt' => 'salt',
    ], $config));
    $app->db()->insert('availability', ['weekday' => 2, 'time_from' => '13:30', 'time_to' => '17:30']);
    return [$app, $t];
}

function outbox_rows(App $app): array
{
    return $app->db()->all('SELECT kind, to_email, status, subject, reply_to FROM mail_outbox ORDER BY id');
}

function sent_to(ArrayTransport $t, string $email): array
{
    return array_values(array_filter($t->sent, fn ($m) => str_contains($m['to'], "<$email>") || $m['to'] === $email));
}

test('camp sign-up: confirmation to the parent + alert to each staff address, sent right away', function () {
    [$app, $t] = notify_app();
    same(201, call($app, 'POST', '/bookings/camp', camp_form())->status);
    $rows = outbox_rows($app);
    same(['camp.confirmation', 'staff.alert', 'staff.alert'], array_column($rows, 'kind'));
    same(['sent', 'sent', 'sent'], array_column($rows, 'status'));
    same(3, count($t->sent));

    $parent = sent_to($t, 'sandra.keller@example.ch')[0];
    same('manuela@example.ch', $parent['from'], 'envelope sender = Manuela');
    $subject = mb_decode_mimeheader($parent['subject']);
    same('Anmeldebestätigung: Das Land der Gefühle (Mo, 19.4. – Do, 22.4.2027)', $subject);
    $text = mail_text($parent['body']);
    foreach (['Hi Sandra,', 'danke für deine Anmeldung für:', 'Datum: Mo, 19.4. – Do, 22.4.2027', 'Zeit: 08:30–11:30 Uhr', 'Kinder: Mia (8), Noah (6)', 'Preis: CHF 360 pro Kind', 'so bald als möglich kontaktieren', '+41 76 507 78 37', 'Lieber Gruss,', 'Manuela Pattynama'] as $s) {
        check(str_contains($text, $s), "missing «{$s}» in:\n$text");
    }
    check(!str_contains($text, 'ß'), 'Swiss spelling');
    check(!str_contains($text, 'Pollenallergie'), 'health notes only go to staff');
    check(str_contains($parent['headers'], 'Reply-To: manuela@example.ch'));

    $alert = sent_to($t, 'info@example.ch')[0];
    same('Neue Camp-Anmeldung: Das Land der Gefühle Mo, 19.4. – Do, 22.4.2027 – Sandra Keller', mb_decode_mimeheader($alert['subject']));
    $a = mail_text($alert['body']);
    foreach (['E-Mail: sandra.keller@example.ch', 'Telefon: +41 79 111 22 33', 'Adresse: Weg 1, 8400 Winterthur', 'Kind: Mia (8)', 'Hinweise: Pollenallergie', 'Gerne zusammen.', 'AGB akzeptiert: Ja', 'Quelle: web:kids-camp', '/admin/'] as $s) {
        check(str_contains($a, $s), "missing «{$s}» in alert:\n$a");
    }
    check(str_contains($alert['headers'], 'Reply-To: sandra.keller@example.ch'), 'staff can reply to the parent directly');
    check(str_contains($alert['headers'], 'Auto-Submitted: auto-generated'));
});

test('waitlist and interest get their own texts', function () {
    [$app, $t] = notify_app();
    call($app, 'POST', '/bookings/camp', camp_form(['date' => 'ldg-2027-07']));
    call($app, 'POST', '/bookings/camp', camp_form(['date' => 'interesse', 'email' => 'interesse@example.ch']), [], '203.0.113.20');
    same(['camp.waitlist', 'staff.alert', 'staff.alert', 'camp.interest', 'staff.alert', 'staff.alert'], array_column(outbox_rows($app), 'kind'));
    $wait = mail_text(sent_to($t, 'sandra.keller@example.ch')[0]['body']);
    check(str_contains($wait, 'Warteliste'), $wait);
    check(!str_contains($wait, 'Preis:'), 'no price line when the price is unknown');
    check(str_contains(mb_decode_mimeheader(sent_to($t, 'info@example.ch')[0]['subject']), '(Warteliste)'));
    $interest = mail_text(sent_to($t, 'interesse@example.ch')[0]['body']);
    check(str_contains($interest, 'Sobald die nächsten Daten feststehen'), $interest);
    check(str_contains($wait, 'ausgebucht'), $wait);
});

test('appointment: confirmation with .ics for the client and for staff', function () {
    [$app, $t] = notify_app();
    same(201, call($app, 'POST', '/bookings/appointment', appointment_form())->status);
    same(['appointment.confirmation', 'staff.alert', 'staff.alert'], array_column(outbox_rows($app), 'kind'));
    $client = sent_to($t, 'thomas.meier@example.ch')[0];
    same('Anmeldebestätigung: Erstgespräch am Di, 2.3.2027 um 14:00 Uhr', mb_decode_mimeheader($client['subject']));
    $text = mail_text($client['body']);
    foreach (['Kostenloses Erstgespräch', 'Datum: Di, 2.3.2027', 'Zeit: 14:00–14:15 Uhr', 'Wo: Am Telefon', 'unter +41 78 222 33 44 an', 'verschieben musst'] as $s) {
        check(str_contains($text, $s), "missing «{$s}» in:\n$text");
    }
    preg_match('#name="termin\.ics"\r\nContent-Disposition: attachment; filename="termin\.ics"\r\nContent-Transfer-Encoding: base64\r\n\r\n([A-Za-z0-9+/=\r\n]+)#', $client['body'], $m);
    $ics = base64_decode(str_replace("\r\n", '', $m[1] ?? ''));
    check(str_contains($ics, 'DTSTART;TZID=Europe/Zurich:20270302T140000'), $ics);
    check(str_contains($ics, 'DTEND;TZID=Europe/Zurich:20270302T141500'));
    check(str_contains($ics, 'mailto:manuela@example.ch'));
    $alert = sent_to($t, 'manuela@example.ch')[0];
    same('Neuer Termin: Erstgespräch Di, 2.3.2027 14:00 – Thomas Meier', mb_decode_mimeheader($alert['subject']));
    check(str_contains($alert['body'], 'termin.ics'), 'staff alert carries the event too');
});

test('Erstgespräch without phone is refused, no mail; contact message alerts staff only', function () {
    [$app, $t] = notify_app();
    same(400, call($app, 'POST', '/bookings/appointment', appointment_form(['phone' => '']))->status);
    same([], sent_to($t, 'thomas.meier@example.ch'));
    call($app, 'POST', '/contact', ['firstName' => 'Lea', 'lastName' => 'Frei', 'email' => 'lea@example.ch', 'message' => 'Hallo!', 'source' => 'web:kontakt'], [], '203.0.113.21');
    same([], sent_to($t, 'lea@example.ch'), 'no customer mail for contact messages');
    $kinds = array_column(outbox_rows($app), 'kind');
    same(['staff.alert', 'staff.alert'], array_slice($kinds, -2));
});

test('no mails for bots, failed validations or a rolled-back double booking', function () {
    [$app, $t] = notify_app();
    call($app, 'POST', '/bookings/camp', camp_form(['company' => 'Spam AG']));
    call($app, 'POST', '/bookings/camp', camp_form(['email' => 'kaputt']));
    same(0, count(outbox_rows($app)));
    call($app, 'POST', '/bookings/appointment', appointment_form(), [], '203.0.113.30');
    same(409, call($app, 'POST', '/bookings/appointment', appointment_form(['email' => 'zweite@example.ch']), [], '203.0.113.31')->status);
    same(3, count(outbox_rows($app)), 'only the first booking has mails');
    same([], sent_to($t, 'zweite@example.ch'));
});

test('mail server down: booking still succeeds, the retry job sends later, gives up after 5 tries', function () {
    [$app, $t] = notify_app();
    $t->fail = true;
    same(201, call($app, 'POST', '/bookings/camp', camp_form())->status);
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM bookings'));
    $rows = $app->db()->all('SELECT status, attempts, next_at FROM mail_outbox');
    same(['pending', 'pending', 'pending'], array_column($rows, 'status'));
    same([1, 1, 1], array_map('intval', array_column($rows, 'attempts')));

    same([0, 0], $app->outbox()->send(), 'not due yet');
    $t->fail = false;
    same([3, 0], $app->outbox()->send(null, time() + 301), 'retry after 5 minutes');
    same(3, count($t->sent));

    // a mail that never goes through ends as failed after MAX_ATTEMPTS
    [$app2, $t2] = notify_app();
    $t2->fail = true;
    call($app2, 'POST', '/bookings/contact', []);
    call($app2, 'POST', '/contact', ['firstName' => 'Lea', 'lastName' => 'Frei', 'email' => 'lea@example.ch', 'source' => 'web:kontakt']);
    $now = time();
    for ($i = 1; $i < Outbox::MAX_ATTEMPTS; $i++) {
        $now += Outbox::RETRY_BASE * 2 ** ($i - 1) + 1;
        $app2->outbox()->send(null, $now);
    }
    same(['failed', 'failed'], array_column($app2->db()->all('SELECT status FROM mail_outbox'), 'status'));
});

test('without mail config bookings work and mails wait in the outbox', function () {
    $app = camp_app(['ip_salt' => 'salt']);
    same(201, call($app, 'POST', '/bookings/camp', camp_form())->status);
    same(['camp.confirmation'], array_column(outbox_rows($app), 'kind'), 'no alert addresses configured');
    same(['pending'], array_column(outbox_rows($app), 'status'));
    same(null, $app->mailer());
});

test('a broken mail text never loses the booking', function () {
    [$app] = notify_app(['mail' => ['alerts' => ['kein gültiger empfänger']]]);
    same(201, call($app, 'POST', '/bookings/camp', camp_form())->status);
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM bookings'));
});

test('purge empties old sent mails but keeps who/when/what', function () {
    [$app] = notify_app();
    call($app, 'POST', '/bookings/camp', camp_form());
    $app->db()->run("UPDATE mail_outbox SET sent_at = '2026-01-01T00:00:00Z'");
    same(3, $app->outbox()->purge());
    $row = $app->db()->one('SELECT * FROM mail_outbox WHERE id = 1');
    same('', $row['body_text']);
    same('camp.confirmation', $row['kind']);
    same('sandra.keller@example.ch', $row['to_email']);
    same(0, $app->outbox()->purge(), 'idempotent');
});

test('/_deploy reports the mail setup', function () {
    [$app] = notify_app(['deploy_token' => DEPLOY_TOKEN]);
    same('configured, 2 alert address(es)', call($app, 'POST', '/_deploy', [], ['X-Deploy-Token' => DEPLOY_TOKEN])->body['checks']['mail']);
});

test('/_mailtest sends one example of every mail to one address, token required, no bookings', function () {
    [$app, $t] = notify_app(['deploy_token' => DEPLOY_TOKEN]);
    same(404, call($app, 'POST', '/_mailtest', ['to' => 'kim@example.ch'])->status);
    same(400, call($app, 'POST', '/_mailtest', ['to' => "x@example.ch\nBcc: y@example.ch"], ['X-Deploy-Token' => DEPLOY_TOKEN])->status);
    $r = call($app, 'POST', '/_mailtest', ['to' => 'kim@example.ch'], ['X-Deploy-Token' => DEPLOY_TOKEN]);
    same(200, $r->status, json_encode($r->body));
    same(['camp.confirmation', 'camp.waitlist', 'camp.interest', 'appointment.confirmation', 'staff.alert', 'staff.alert'], $r->body['sent']);
    same(6, count(sent_to($t, 'kim@example.ch')));
    check(str_starts_with(mb_decode_mimeheader($t->sent[0]['subject']), '[Test] Anmeldebestätigung'));
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM bookings'));
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM mail_outbox'));
    same(409, call(camp_app(['deploy_token' => DEPLOY_TOKEN]), 'POST', '/_mailtest', ['to' => 'kim@example.ch'], ['X-Deploy-Token' => DEPLOY_TOKEN])->status, 'no mail config');
});

test('«In Kalender eintragen»: links in both mails and in the booking response; signed .ics download', function () {
    [$app, $t] = notify_app(['site_url' => 'https://horseandmind.ch']);
    $r = call($app, 'POST', '/bookings/appointment', appointment_form());
    same(201, $r->status);
    $cal = $r->body['calendar'];
    check((bool) preg_match('#^https://horseandmind\.ch/api/calendar/1-c-[a-f0-9]{24}\.ics$#', $cal['ics']), $cal['ics']);
    check(str_starts_with($cal['google'], 'https://calendar.google.com/calendar/render?action=TEMPLATE'));
    check(str_contains($cal['google'], 'dates=20270302T140000%2F20270302T141500') && str_contains($cal['google'], 'ctz=Europe%2FZurich'), $cal['google']);

    $client = sent_to($t, 'thomas.meier@example.ch')[0];
    $text = mail_text($client['body']);
    check(str_contains($text, 'Apple Kalender / Outlook: ' . $cal['ics']), $text);
    check(str_contains($text, 'Google Kalender: https://calendar.google.com/'), $text);
    check(str_contains($client['body'], 'name="termin.ics"'), 'attachment stays');
    $alert = mail_text(sent_to($t, 'manuela@example.ch')[0]['body']);
    check((bool) preg_match('#Apple Kalender / Outlook: (https://horseandmind\.ch/api/calendar/(1-s-[a-f0-9]{24})\.ics)#', $alert, $m), $alert);

    $d = call($app, 'GET', '/calendar/' . $m[2] . '.ics');
    same(200, $d->status);
    same('text/calendar; charset=utf-8', $d->headers['Content-Type']);
    check(str_contains($d->raw, 'SUMMARY:Erstgespräch: Thomas Meier') && str_contains($d->raw, 'LOCATION:Telefon +41 78 222 33 44'), $d->raw);
    $mine = call($app, 'GET', '/calendar/' . basename($cal['ics'], '.ics') . '.ics');
    check(str_contains($mine->raw, 'SUMMARY:Erstgespräch mit Manuela Pattynama') && !str_contains($mine->raw, 'Thomas'), $mine->raw);

    same(404, call($app, 'GET', '/calendar/1-c-000000000000000000000000.ics')->status, 'wrong signature');
    same(404, call($app, 'GET', '/calendar/2-c-' . substr(basename($cal['ics'], '.ics'), 4) . '.ics')->status, 'other booking');
    $app->db()->run("UPDATE bookings SET status = 'abgesagt'");
    same(404, call($app, 'GET', '/calendar/' . basename($cal['ics'], '.ics') . '.ics')->status, 'cancelled');
});
