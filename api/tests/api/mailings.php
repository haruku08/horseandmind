<?php
declare(strict_types=1);

// Rundmails: write, test mail to oneself, send to all contacts (throttled through the outbox), cancel, opt-outs.

/** admin_ready() with mail configured; 3 more contacts (one unsubscribed). Returns [app, cookies, csrf, transport]. */
function mailing_ready(array $mail = []): array
{
    [$app, $cookies, $csrf] = admin_ready();
    $t = new ArrayTransport();
    $with = new App(array_replace_recursive($app->config, ['ip_salt' => 'salt', 'mail' => ['from' => ['email' => 'm@example.ch', 'name' => 'Horse & Mind'], 'transport' => $t] + $mail]));
    (fn () => $this->db = $app->db())->call($with);
    $db = $with->db();
    foreach ([['Petra', 'petra@example.ch'], ['Ruedi', 'ruedi@example.ch'], ['Ohne', ''], ['Weg', 'weg@example.ch']] as [$first, $email]) {
        $db->insert('contacts', ['first_name' => $first, 'last_name' => 'Muster', 'email' => $email, 'source' => 'zoho']);
    }
    $weg = (int) $db->value("SELECT id FROM contacts WHERE email = 'weg@example.ch'");
    $db->insert('consents', ['contact_id' => $weg, 'type' => 'newsletter', 'given_at' => Db::now(), 'withdrawn_at' => Db::now(), 'source' => 'zoho']);
    return [$with, $cookies, $csrf, $t];
}

const MAILING_BODY = "# Horse & Mind zieht um!\n\n> Manchmal müssen wir vertraute Wege verlassen.\n\nLiebe Kinder, liebe Eltern\n\nWir ziehen um.\n\n## 🌿 Ein Ort mit neuen Möglichkeiten\n\nDer Hof bietet uns:\n- Grosszügige Weideflächen\n- Einen Roundpen\n\n**Umzugstag:** Samstag, 19. Dezember 2026\n**Neuer Standort:** Svevatoka Hof, Eidberg\n\nVon Herzen\nManuela\nwww.horseandmind.ch\n076 507 78 37";

function mailing_create(App $app, array $cookies, string $csrf): string
{
    $r = admin_call($app, $cookies, 'POST', '/admin/mailings', ['subject' => 'Horse & Mind zieht um', 'preheader' => 'Ab 4. Januar am neuen Ort', 'body' => MAILING_BODY], $csrf);
    same(201, $r->status, json_encode($r->body));
    return $r->body['id'];
}

test('Rundmail routes need a login and the CSRF header', function () {
    [$app, $cookies] = mailing_ready();
    foreach ([['POST', '/admin/mailings'], ['PATCH', '/admin/mailings/ml_1'], ['DELETE', '/admin/mailings/ml_1'], ['POST', '/admin/mailings/ml_1/test'], ['POST', '/admin/mailings/ml_1/send'], ['POST', '/admin/mailings/ml_1/cancel']] as [$m, $p]) {
        same(401, call($app, $m, $p, [])->status, "$m $p without login");
        same(403, admin_call($app, $cookies, $m, $p, [])->status, "$m $p without CSRF");
    }
});

test('the light markdown becomes heading, quote, list, info card and paragraphs', function () {
    $p = Mailings::parse(MAILING_BODY);
    same('Horse & Mind zieht um!', $p['heading']);
    same(['quote', 'p', 'p', 'h2', 'p', 'ul', 'details', 'p'], array_column($p['blocks'], 0));
    same(['Grosszügige Weideflächen', 'Einen Roundpen'], $p['blocks'][5][1]);
    same([['Umzugstag', 'Samstag, 19. Dezember 2026'], ['Neuer Standort', 'Svevatoka Hof, Eidberg']], $p['blocks'][6][1]);
    same("Von Herzen\nManuela\nwww.horseandmind.ch\n076 507 78 37", $p['blocks'][7][1]);
    same([['p', '**Wichtig** ohne Doppelpunkt bleibt Text']], Mailings::parse('**Wichtig** ohne Doppelpunkt bleibt Text')['blocks']);
    $html = MailLayout::inline("Ruf an: 076 507 78 37 oder www.horseandmind.ch, **fett** <b>");
    check(str_contains($html, 'href="tel:+41765077837"'), $html);
    check(str_contains($html, 'href="https://horseandmind.ch"'), $html);
    check(str_contains($html, '<strong>fett</strong>') && str_contains($html, '&lt;b&gt;'), $html);
    $html = MailLayout::inline('[Svevatoka Hof, Eidberg](https://maps.app.goo.gl/9XAFcsviauin62q78) · 076 507 78 37');
    check(str_contains($html, '<a href="https://maps.app.goo.gl/9XAFcsviauin62q78" style="color:#94554B;text-decoration:underline">Svevatoka Hof, Eidberg</a>'), $html);
    same(1, substr_count($html, 'maps.app.goo.gl'), 'URL is not linked twice');
    check(str_contains($html, 'tel:+41765077837'), $html);
    same('[Kein Link](javascript:alert(1))', strip_tags(MailLayout::inline('[Kein Link](javascript:alert(1))')), 'only https links');
    same('Svevatoka Hof (https://maps.app.goo.gl/x)', MailLayout::plain('[Svevatoka Hof](https://maps.app.goo.gl/x)'));
});

test('write, change and delete a draft; audience in the snapshot skips unsubscribed and missing e-mails', function () {
    [$app, $cookies, $csrf] = mailing_ready();
    same(400, admin_call($app, $cookies, 'POST', '/admin/mailings', ['subject' => '', 'body' => 'x'], $csrf)->status);
    same(400, admin_call($app, $cookies, 'POST', '/admin/mailings', ['subject' => 'x', 'body' => str_repeat('a', 20001)], $csrf)->status);
    $id = mailing_create($app, $cookies, $csrf);
    same(200, admin_call($app, $cookies, 'PATCH', '/admin/mailings/' . $id, ['subject' => 'Neuer Betreff'], $csrf)->status);
    $d = admin_call($app, $cookies, 'GET', '/admin/data')->body;
    same(['Neuer Betreff', 'draft', false], [$d['mailings'][0]['subject'], $d['mailings'][0]['status'], $d['mailings'][0]['tested']]);
    same(['recipients' => 3, 'unsubscribed' => 1, 'noEmail' => 1], $d['mailingAudience'], 'Sandra + Petra + Ruedi');
    same(true, array_values(array_filter($d['contacts'], fn ($c) => $c['email'] === 'weg@example.ch'))[0]['noMail']);
    same(200, admin_call($app, $cookies, 'DELETE', '/admin/mailings/' . $id, [], $csrf)->status);
    same(404, admin_call($app, $cookies, 'PATCH', '/admin/mailings/' . $id, ['subject' => 'x'], $csrf)->status);
});

test('test mail goes to the logged-in person; sending needs it, and the right number', function () {
    [$app, $cookies, $csrf, $t] = mailing_ready();
    $id = mailing_create($app, $cookies, $csrf);
    $r = admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/send', ['confirm' => 3], $csrf);
    same(409, $r->status);
    same('Bitte schick dir zuerst eine Testmail und schau sie an.', $r->body['error']);
    $r = admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/test', [], $csrf);
    same(200, $r->status, json_encode($r->body));
    $m = end($t->sent);
    check(str_contains($m['to'], 'kim@horseandmind.ch'), $m['to']);
    same('[Test] Horse & Mind zieht um', mb_decode_mimeheader($m['subject']));
    check(str_contains($m['headers'], 'List-Unsubscribe: <mailto:m@example.ch?subject=Abmelden>') && str_contains($m['headers'], 'Precedence: bulk'), $m['headers']);
    $text = mail_text($m['body']);
    check(str_contains($text, 'Horse & Mind zieht um!') && str_contains($text, '• Einen Roundpen') && str_contains($text, 'Umzugstag: Samstag, 19. Dezember 2026'), $text);
    check(str_contains($text, 'Antworte einfach mit «Abmelden»'), 'unsubscribe note');
    same(0, (int) $app->db()->value("SELECT COUNT(*) FROM mail_outbox WHERE kind = 'mailing'"), 'test mail is not queued');
    // a change asks for a new test
    admin_call($app, $cookies, 'PATCH', '/admin/mailings/' . $id, ['body' => MAILING_BODY . "\n\nPS"], $csrf);
    same(409, admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/send', ['confirm' => 3], $csrf)->status);
    admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/test', [], $csrf);
    same(400, admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/send', ['confirm' => 300], $csrf)->status, 'wrong count');
});

test('send: one outbox row per recipient, spread over time, first ones now, the cron sends the rest', function () {
    [$app, $cookies, $csrf, $t] = mailing_ready(['bulk_per_hour' => 60]);
    $id = mailing_create($app, $cookies, $csrf);
    admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/test', [], $csrf);
    $r = admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/send', ['confirm' => '3'], $csrf);
    same(200, $r->status, json_encode($r->body));
    same(3, $r->body['recipients']);
    $rows = $app->db()->all("SELECT * FROM mail_outbox WHERE kind = 'mailing' ORDER BY id");
    same(['sandra.keller@example.ch', 'petra@example.ch', 'ruedi@example.ch'], array_column($rows, 'to_email'));
    same(['sent', 'pending', 'pending'], array_column($rows, 'status'), 'only the first one is due right away (60/h = 1 per minute)');
    same(60, strtotime($rows[1]['next_at']) - strtotime($rows[0]['next_at']));
    same(1, count(array_filter($t->sent, fn ($m) => str_contains($m['headers'], 'Precedence: bulk') && !str_contains(mb_decode_mimeheader($m['subject']), '[Test]'))));
    same(409, admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/send', ['confirm' => 3], $csrf)->status, 'no second send');
    same(409, admin_call($app, $cookies, 'PATCH', '/admin/mailings/' . $id, ['subject' => 'x'], $csrf)->status, 'sent mails are locked');
    $d = admin_call($app, $cookies, 'GET', '/admin/data')->body;
    same(['queued', ['sent' => 1, 'pending' => 2, 'failed' => 0, 'cancelled' => 0]], [$d['mailings'][0]['status'], $d['mailings'][0]['progress']]);
    check(!array_filter($d['mails'], fn ($m) => $m['kind'] === 'mailing'), 'Rundmail rows stay out of the booking mail list');
    // the cron job later
    $app->outbox()->send(null, time() + 3600);
    $d = admin_call($app, $cookies, 'GET', '/admin/data')->body;
    same(['sent', 3], [$d['mailings'][0]['status'], $d['mailings'][0]['progress']['sent']]);
});

test('cancel stops what is not sent; deleting a contact removes their Rundmail row', function () {
    [$app, $cookies, $csrf] = mailing_ready();
    $id = mailing_create($app, $cookies, $csrf);
    admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/test', [], $csrf);
    admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/send', ['confirm' => 3], $csrf);
    $r = admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/cancel', [], $csrf);
    same([200, 2], [$r->status, $r->body['notSent']]);
    $app->outbox()->send(null, time() + 3600);
    same(1, (int) $app->db()->value("SELECT COUNT(*) FROM mail_outbox WHERE kind = 'mailing' AND status = 'sent'"));
    same('cancelled', admin_call($app, $cookies, 'GET', '/admin/data')->body['mailings'][0]['status']);
    $petra = (int) $app->db()->value("SELECT id FROM contacts WHERE email = 'petra@example.ch'");
    same(200, admin_call($app, $cookies, 'DELETE', '/admin/contacts/c_' . $petra, ['confirm' => 'petra@example.ch'], $csrf)->status);
    same(0, (int) $app->db()->value("SELECT COUNT(*) FROM mail_outbox WHERE to_email = 'petra@example.ch'"));
});

test('«Keine Rundmails» on a contact, and back', function () {
    [$app, $cookies, $csrf] = mailing_ready();
    same(200, admin_call($app, $cookies, 'PATCH', '/admin/contacts/c_1', ['noMail' => true], $csrf)->status);
    same(2, admin_call($app, $cookies, 'GET', '/admin/data')->body['mailingAudience']['recipients']);
    $weg = (int) $app->db()->value("SELECT id FROM contacts WHERE email = 'weg@example.ch'");
    admin_call($app, $cookies, 'PATCH', '/admin/contacts/c_' . $weg, ['noMail' => false], $csrf);
    admin_call($app, $cookies, 'PATCH', '/admin/contacts/c_1', ['noMail' => false], $csrf);
    same(4, admin_call($app, $cookies, 'GET', '/admin/data')->body['mailingAudience']['recipients']);
});

test('pick recipients: only picked contacts get it (still no unsubscribed), count follows the pick, no new test needed', function () {
    [$app, $cookies, $csrf] = mailing_ready();
    $id = mailing_create($app, $cookies, $csrf);
    admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/test', [], $csrf);
    $db = $app->db();
    $petra = 'c_' . $db->value("SELECT id FROM contacts WHERE email = 'petra@example.ch'");
    $weg = 'c_' . $db->value("SELECT id FROM contacts WHERE email = 'weg@example.ch'");
    same(400, admin_call($app, $cookies, 'PATCH', '/admin/mailings/' . $id, ['audience' => ['contactIds' => []]], $csrf)->status, 'empty pick');
    same(400, admin_call($app, $cookies, 'PATCH', '/admin/mailings/' . $id, ['audience' => ['contactIds' => ['x_1']]], $csrf)->status);
    same(200, admin_call($app, $cookies, 'PATCH', '/admin/mailings/' . $id, ['audience' => ['contactIds' => [$petra, $weg, $petra]]], $csrf)->status);
    $m = admin_call($app, $cookies, 'GET', '/admin/data')->body['mailings'][0];
    same([['contactIds' => [$petra, $weg]], ['recipients' => 1, 'unsubscribed' => 1, 'noEmail' => 0], true], [$m['audience'], $m['reach'], $m['tested']]);
    same(400, admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/send', ['confirm' => 3], $csrf)->status, 'count of all contacts is wrong now');
    same(200, admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/send', ['confirm' => 1], $csrf)->status);
    same(['petra@example.ch'], array_column($db->all("SELECT to_email FROM mail_outbox WHERE kind = 'mailing'"), 'to_email'));
});

test('back to all contacts with audience null', function () {
    [$app, $cookies, $csrf] = mailing_ready();
    $id = mailing_create($app, $cookies, $csrf);
    admin_call($app, $cookies, 'PATCH', '/admin/mailings/' . $id, ['audience' => ['contactIds' => ['c_1']]], $csrf);
    admin_call($app, $cookies, 'PATCH', '/admin/mailings/' . $id, ['audience' => null], $csrf);
    $m = admin_call($app, $cookies, 'GET', '/admin/data')->body['mailings'][0];
    same([null, 3], [$m['audience'], $m['reach']['recipients']]);
});

test('a deleted draft stays recoverable: full text + picked recipients in the change log, Rundmails in the nightly backup', function () {
    [$app, $cookies, $csrf] = mailing_ready();
    $id = mailing_create($app, $cookies, $csrf);
    $petra = (int) $app->db()->value("SELECT id FROM contacts WHERE email = 'petra@example.ch'");
    same(200, admin_call($app, $cookies, 'PATCH', '/admin/mailings/' . $id, ['audience' => ['contactIds' => ['c_' . $petra]]], $csrf)->status);

    $dir = sys_get_temp_dir() . '/hm-ml-bk-' . bin2hex(random_bytes(4));
    mkdir($dir);
    $file = (new Backup($app->db(), new Crypto($app->config['secret_key'])))->create($dir);
    $data = (new Backup($app->db(), new Crypto($app->config['secret_key'])))->read($file);
    same(1, count($data['tables']['mailings'] ?? []), 'the draft is in the backup');
    same(MAILING_BODY, $data['tables']['mailings'][0]['body']);
    array_map('unlink', glob("$dir/*") ?: []);
    rmdir($dir);

    same(200, admin_call($app, $cookies, 'DELETE', '/admin/mailings/' . $id, [], $csrf)->status);
    $log = json_decode((string) $app->db()->value("SELECT before_json FROM audit_log WHERE action = 'mailing.delete'"), true);
    same('Horse & Mind zieht um', $log['subject']);
    same(MAILING_BODY, $log['body']);
    same([$petra], json_decode($log['audience'], true));
});

test('mail.bulk_from: Rundmails (and their test mail) leave from their own mailbox, replies still go to the main address; booking mails unchanged', function () {
    [$app, $cookies, $csrf, $t] = mailing_ready(['bulk_from' => ['email' => 'rundmail@example.ch']]);
    $id = mailing_create($app, $cookies, $csrf);
    admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/test', [], $csrf);
    same(200, admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/send', ['confirm' => '3'], $csrf)->status);
    $bulk = array_filter($t->sent, fn ($m) => str_contains($m['headers'], 'Precedence: bulk'));
    check(count($bulk) >= 2, 'test mail + first Rundmail');
    foreach ($bulk as $m) {
        same('rundmail@example.ch', $m['from'], 'envelope sender');
        check(str_contains($m['headers'], 'From: "Horse & Mind" <rundmail@example.ch>') || str_contains($m['headers'], 'From: Horse & Mind <rundmail@example.ch>'), $m['headers']);
        check(str_contains($m['headers'], 'Reply-To: m@example.ch') || str_contains($m['headers'], 'Reply-To: <m@example.ch>'), 'replies to the main address');
    }
    $t->sent = [];
    $app->mailer()->send(['to_email' => 'x@example.ch', 'to_name' => 'X', 'subject' => 'Buchung', 'body_text' => 'Hallo', 'body_html' => '<p>Hallo</p>']);
    same('m@example.ch', $t->sent[0]['from'], 'booking mails keep the main sender');
});

test('resend: Track Delivery «outgoing mail suspension» entries → who missed it → new draft only for them', function () {
    [$app, $cookies, $csrf] = mailing_ready();
    $id = mailing_create($app, $cookies, $csrf);
    same(409, admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/resend', ['text' => 'x'], $csrf)->status, 'not for drafts');
    admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/test', [], $csrf);
    same(200, admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/send', ['confirm' => '3'], $csrf)->status);
    $app->outbox()->send(null, time() + 7200);
    $detail = "Event:\tfailure error\nFrom Address:\tm@example.ch\nRecipient:\tPetra@example.ch\nRouter:\tenforce_mail_permissions\nResult:\tSender m@example.ch has an outgoing mail suspension. Message discarded.\n"
        . "Event:\tfailure error\nRecipient:\truedi@example.ch\nResult:\t550 5.1.1 User unknown\n"
        . "Event:\tfailure error\nRecipient:\tfremd@example.org\nResult:\tSender m@example.ch has an outgoing mail suspension. Message discarded.\n";
    $r = admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/resend', ['text' => $detail], $csrf);
    same(200, $r->status, json_encode($r->body));
    same([true, ['petra@example.ch'], ['fremd@example.org']], [$r->body['dryRun'], array_column($r->body['missed'], 'email'), $r->body['other']]);
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM mailings'), 'dry run creates nothing');
    // table copy (one line per entry) works the same; the real bounce (ruedi) is not resent
    $table = "failure\thoraeand\tm@example.ch\tpetra@example.ch\tSender m@example.ch has an outgoing mail suspension. Message discarded.\nfailure\thorseand\tm@example.ch\truedi@example.ch\t550 User unknown";
    same(['petra@example.ch'], Mailings::suspended($table));
    $r = admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/resend', ['text' => $table, 'mode' => 'run'], $csrf);
    same(200, $r->status, json_encode($r->body));
    $new = $app->db()->one('SELECT * FROM mailings WHERE id = ?', [(int) substr($r->body['id'], 3)]);
    $petra = (int) $app->db()->value("SELECT id FROM contacts WHERE email = 'petra@example.ch'");
    same(['draft', 'Horse & Mind zieht um', json_encode([$petra]), null], [$new['status'], $new['subject'], $new['audience'], $new['test_sent_at']]);
    same(400, admin_call($app, $cookies, 'POST', '/admin/mailings/' . $id . '/resend', ['text' => 'ruedi@example.ch 550 User unknown'], $csrf)->status, 'needs suspension entries');
});
