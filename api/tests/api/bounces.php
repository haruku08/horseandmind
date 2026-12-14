<?php
declare(strict_types=1);

// Unzustellbare Adressen: paste Track Delivery / bounce mails → matching contacts get «Keine Rundmails» + a note.

const BOUNCE_TEXT = "Delivery Report\nEvent\tSender\tRecipient\tResult\n"
    . "failure\tm@example.ch\tPetra@Example.ch\t550 5.1.1 User unknown\n"
    . "failure\tm@example.ch\tweg@example.ch\t550 mailbox unavailable\n"
    . "Mail delivery failed: returning message to sender <MAILER-DAEMON@cloud70.unaxus.net>\n"
    . "  zweit@example.ch\n    SMTP error from remote mail server after RCPT TO:<niemand@example.org>: 550\n"
    . "Reply to info@horseandmind.ch";

test('bounces need a login and the CSRF header', function () {
    [$app, $cookies] = mailing_ready();
    same(401, call($app, 'POST', '/admin/bounces', ['text' => BOUNCE_TEXT])->status);
    same(403, admin_call($app, $cookies, 'POST', '/admin/bounces', ['text' => BOUNCE_TEXT])->status);
});

test('dry run sorts every address; run marks only main addresses not yet unsubscribed, with a note', function () {
    [$app, $cookies, $csrf] = mailing_ready(); // Petra, Ruedi, Ohne (no e-mail), Weg (already unsubscribed)
    $db = $app->db();
    $ruedi = (int) $db->value("SELECT id FROM contacts WHERE email = 'ruedi@example.ch'");
    $db->update('contacts', $ruedi, ['email2' => 'zweit@example.ch']);
    $petra = (int) $db->value("SELECT id FROM contacts WHERE email = 'petra@example.ch'");

    $r = admin_call($app, $cookies, 'POST', '/admin/bounces', ['text' => BOUNCE_TEXT, 'mode' => 'dry'], $csrf);
    same(200, $r->status, json_encode($r->body));
    $b = $r->body;
    same(true, $b['dryRun']);
    same(['petra@example.ch'], array_column($b['mark'], 'email'), 'case doesn\'t matter');
    same(['weg@example.ch'], array_column($b['already'], 'email'));
    same(['zweit@example.ch'], array_column($b['second'], 'email'));
    same(['niemand@example.org'], $b['unknown']);
    check(in_array('mailer-daemon@cloud70.unaxus.net', $b['ignored'], true) && in_array('info@horseandmind.ch', $b['ignored'], true) && in_array('m@example.ch', $b['ignored'], true), json_encode($b['ignored']));
    check(!isset(Mailings::optedOut($db)[$petra]), 'dry run changes nothing');

    $r = admin_call($app, $cookies, 'POST', '/admin/bounces', ['text' => BOUNCE_TEXT, 'mode' => 'run'], $csrf);
    same(1, $r->body['marked']);
    check(isset(Mailings::optedOut($db)[$petra]), 'Petra gets no more Rundmails');
    check(!isset(Mailings::optedOut($db)[$ruedi]), 'a bounce on the second address changes nothing');
    check(str_contains((string) $db->value('SELECT text FROM notes WHERE contact_id = ?', [$petra]), 'petra@example.ch ist unzustellbar'));
    same(1, (int) $db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'contact.bounce'"));

    $again = admin_call($app, $cookies, 'POST', '/admin/bounces', ['text' => BOUNCE_TEXT, 'mode' => 'run'], $csrf)->body;
    same(0, $again['marked'], 'a second run adds nothing');
    same(['petra@example.ch', 'weg@example.ch'], array_column($again['already'], 'email'));
});

test('empty text or text without addresses is refused', function () {
    [$app, $cookies, $csrf] = mailing_ready();
    same(400, admin_call($app, $cookies, 'POST', '/admin/bounces', ['text' => '  '], $csrf)->status);
    same(400, admin_call($app, $cookies, 'POST', '/admin/bounces', ['text' => 'keine Adresse hier'], $csrf)->status);
});

test('a Track Delivery list of our own «outgoing mail suspension» is refused – those addresses are fine', function () {
    [$app, $cookies, $csrf] = mailing_ready();
    $text = "Event: failure error\nRecipient: petra@example.ch\nRouter: enforce_mail_permissions\nResult: Sender m@example.ch has an outgoing mail suspension. Message discarded.";
    $r = admin_call($app, $cookies, 'POST', '/admin/bounces', ['text' => $text, 'mode' => 'run'], $csrf);
    same(400, $r->status);
    check(str_contains($r->body['error'], 'outgoing mail suspension'));
    same(0, count(Mailings::optedOut($app->db())) - 1, 'only Weg stays unsubscribed');
});
