<?php
declare(strict_types=1);

/** Decoded text/plain part of a built message. */
function mail_text(string $body): string
{
    preg_match('#Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n(.*?)\r\n--#s', $body, $m);
    return quoted_printable_decode($m[1] ?? '');
}

function mail_msg(array $override = []): array
{
    return $override + [
        'to_email' => 'eltern@example.ch', 'to_name' => 'Anna Müller', 'reply_to' => 'info@example.ch',
        'subject' => 'Deine Anmeldung: Das Land der Gefühle', 'body_text' => "Hallo Anna\n\nGrüsse – «schön»", 'body_html' => '<p>Hallo</p>',
    ];
}

test('built messages: encoded headers, multipart text + html, UTF-8 body survives', function () {
    [$to, $subject, $headers, $body] = Mailer::build(['email' => 'absender@example.ch', 'name' => 'Manuela Pattynama · Horse & Mind'], mail_msg(), 'fixedid');
    same('Anna Müller <eltern@example.ch>', mb_decode_mimeheader($to));
    check(!preg_match('/[^\x00-\x7F]/', $to), 'recipient name encoded');
    same('Deine Anmeldung: Das Land der Gefühle', mb_decode_mimeheader($subject));
    preg_match('/^From: (.*)$/m', $headers, $fm);
    same('Manuela Pattynama · Horse & Mind <absender@example.ch>', mb_decode_mimeheader($fm[1]));
    check(str_contains($headers, 'Reply-To: info@example.ch'));
    check(str_contains($headers, 'Message-ID: <fixedid@example.ch>'));
    check(str_contains($headers, 'multipart/alternative'));
    check(!str_contains($headers, 'Auto-Submitted'), 'only on staff alerts');
    same("Hallo Anna\r\n\r\nGrüsse – «schön»", mail_text($body));
    check(!preg_match('/[^\x00-\x7F]/', $headers . $body), 'only 7-bit on the wire');
});

test('attachments make multipart/mixed with base64 parts; auto flag adds Auto-Submitted', function () {
    [, , $headers, $body] = Mailer::build(['email' => 'a@example.ch'], mail_msg(['auto' => true, 'attachments' => [['name' => 'termin.ics', 'type' => 'text/calendar; method=PUBLISH; charset=UTF-8', 'content' => "BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n"]]]));
    check(str_contains($headers, 'multipart/mixed'));
    check(str_contains($headers, 'Auto-Submitted: auto-generated'));
    check(str_contains($body, 'Content-Type: text/calendar; method=PUBLISH; charset=UTF-8; name="termin.ics"'));
    check(str_contains($body, base64_encode("BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n")));
});

test('header injection is impossible', function () {
    throws(InvalidArgumentException::class, fn () => Mailer::build(['email' => 'a@example.ch'], mail_msg(['to_email' => "x@example.ch\r\nBcc: victim@example.ch"])));
    throws(InvalidArgumentException::class, fn () => Mailer::build(['email' => 'a@example.ch'], mail_msg(['reply_to' => "x@example.ch\nBcc: v@example.ch"])));
    throws(InvalidArgumentException::class, fn () => Mailer::build(['email' => 'a@example.ch'], mail_msg(['to_email' => 'a@example.ch, b@example.ch'])));
    [$to, $subject, $headers] = Mailer::build(['email' => 'a@example.ch'], mail_msg(['to_name' => "Eve\r\nBcc: v@example.ch", 'subject' => "Hi\r\nBcc: v@example.ch"]));
    check(!str_contains($to . $subject, "\n"), 'names and subjects lose their line breaks');
    check(!preg_match('/^Bcc:/mi', $headers), 'no Bcc header appears');
});

test('the .ics event is valid: Zurich times, 30 minutes, folded lines, escaped text', function () {
    $ics = Ics::event('booking-7@horseandmind.ch', '2027-03-02T09:00', 30, 'Erstgespräch mit Manuela Pattynama', "Zeile 1\nZeile 2; mit, Komma", 'Telefon', ['email' => 'm@example.ch', 'name' => 'Manuela'], 1_800_000_000);
    check(str_contains($ics, "DTSTART;TZID=Europe/Zurich:20270302T090000\r\n"));
    check(str_contains($ics, "DTEND;TZID=Europe/Zurich:20270302T093000\r\n"));
    check(str_contains($ics, 'DESCRIPTION:Zeile 1\nZeile 2\; mit\, Komma'));
    check(str_contains($ics, 'ORGANIZER;CN="Manuela":mailto:m@example.ch'));
    check(str_contains($ics, "BEGIN:VTIMEZONE\r\nTZID:Europe/Zurich"));
    foreach (explode("\r\n", $ics) as $line) {
        check(strlen($line) <= 75, "line too long: $line");
        check(mb_check_encoding($line, 'UTF-8'), 'folding never splits a character');
    }
    $long = Ics::event('u', '2027-10-31T23:45', 30, str_repeat('Gefühle ', 30), '', '', null, 1);
    check(str_contains($long, "\r\n "), 'long summary folded');
    check(str_contains($long, 'DTEND;TZID=Europe/Zurich:20271101T001500'), 'crosses midnight (and the DST end day)');
    throws(InvalidArgumentException::class, fn () => Ics::event('u', 'morgen', 30, 's', '', ''));
});

test('Swiss date formatting', function () {
    same('Mo, 13.7.2026', Notifications::date('2026-07-13'));
    same('Mo, 13.7. – Do, 16.7.2026', Notifications::dateRange('2026-07-13', '2026-07-16'));
    same('Mo, 28.12.2026 – Sa, 2.1.2027', Notifications::dateRange('2026-12-28', '2027-01-02'));
    same('Mo, 13.7.2026', Notifications::dateRange('2026-07-13', '2026-07-13'));
    $html = MailLayout::html(['heading' => 'Hallo <b>', 'details' => [['Name', 'A & B'], ['Leer', '']], 'intro' => ["x\ny"]], 'Fuss');
    check(str_contains($html, 'Hallo &lt;b&gt;') && str_contains($html, 'A &amp; B'), 'HTML escaped');
    check(!str_contains($html, 'LEER') && !str_contains($html, '>Leer<'), 'empty rows left out');
    same("x\ny\n\nName: A & B", MailLayout::text(['heading' => 'ignored in text', 'details' => [['Name', 'A & B'], ['Leer', '']], 'intro' => ["x\ny"]]));
});

test('the logo is embedded (multipart/related, cid:logo) – no external images', function () {
    $t = new ArrayTransport();
    $logo = HM_APP . '/assets/mail-logo.png';
    check(is_file($logo), 'logo file exists');
    (new Mailer($t, ['email' => 'a@example.ch'], $logo))->send(mail_msg(['body_html' => '<img src="cid:logo">', 'attachments' => [['name' => 'termin.ics', 'type' => 'text/calendar', 'content' => 'X']]]));
    $body = $t->sent[0]['body'];
    check(str_contains($t->sent[0]['headers'], 'multipart/mixed'));
    check(str_contains($body, 'multipart/related') && str_contains($body, 'Content-ID: <logo>') && str_contains($body, 'Content-Type: image/png'));
    $html = MailLayout::html(['heading' => 'x'], 'y');
    check(!preg_match('#src="https?://#', $html), 'no remote images');
});
