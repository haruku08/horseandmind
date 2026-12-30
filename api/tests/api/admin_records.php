<?php
declare(strict_types=1);

// crm-admin: edit contacts/children, + Buchung, delete on request, mail status/resend, double-submit protection.

test('new admin routes need a login and the CSRF header', function () {
    [$app, $cookies] = admin_ready();
    foreach ([['PATCH', '/admin/contacts/c_1'], ['DELETE', '/admin/contacts/c_1'], ['PATCH', '/admin/children/k_1'], ['POST', '/admin/bookings'], ['DELETE', '/admin/bookings/b_1'], ['POST', '/admin/mails/m_1/resend']] as [$m, $p]) {
        same(401, call($app, $m, $p, [])->status, "$m $p without login");
        same(403, admin_call($app, $cookies, $m, $p, [])->status, "$m $p without CSRF");
    }
});

test('edit a contact: fields saved, e-mail stays unique, audit-logged', function () {
    [$app, $cookies, $csrf] = admin_ready();
    call($app, 'POST', '/bookings/camp', camp_form(['email' => 'andere@example.ch', 'firstName' => 'Petra', 'lastName' => 'Muster']), [], '198.51.100.10');
    $r = admin_call($app, $cookies, 'PATCH', '/admin/contacts/c_1', ['firstName' => 'Sandra-Maria', 'city' => 'Seuzach', 'email' => ' Neu@Example.ch '], $csrf);
    same(200, $r->status, json_encode($r->body));
    $c = $app->db()->one('SELECT * FROM contacts WHERE id = 1');
    same(['Sandra-Maria', 'Seuzach', 'neu@example.ch'], [$c['first_name'], $c['city'], $c['email']]);
    $dup = admin_call($app, $cookies, 'PATCH', '/admin/contacts/c_1', ['email' => 'andere@example.ch'], $csrf);
    same(409, $dup->status);
    same('Diese E-Mail gehört schon zu Petra Muster.', $dup->body['error']);
    same(400, admin_call($app, $cookies, 'PATCH', '/admin/contacts/c_1', ['email' => 'kaputt'], $csrf)->status);
    same(404, admin_call($app, $cookies, 'PATCH', '/admin/contacts/c_99', ['city' => 'X'], $csrf)->status);
    same(1, (int) $app->db()->value("SELECT COUNT(*) FROM audit_log WHERE action = 'contact.update'"));
});

test('edit a child: name, age → birth year, notes', function () {
    [$app, $cookies, $csrf] = admin_ready();
    same(200, admin_call($app, $cookies, 'PATCH', '/admin/children/k_1', ['name' => 'Mia Sophie', 'age' => '9', 'notes' => 'Keine Allergie mehr'], $csrf)->status);
    $k = $app->db()->one('SELECT * FROM children WHERE id = 1');
    same(['Mia Sophie', 2018, 'Keine Allergie mehr'], [$k['name'], (int) $k['birth_year'], $k['notes']]);
    same(400, admin_call($app, $cookies, 'PATCH', '/admin/children/k_1', ['age' => '40'], $csrf)->status);
    same(400, admin_call($app, $cookies, 'PATCH', '/admin/children/k_1', ['name' => ''], $csrf)->status);
});

test('+ Buchung: phone booking for a new contact counts seats, no mail by default', function () {
    [$app, $cookies, $csrf] = admin_ready();
    $t = new ArrayTransport();
    $app2 = new App(array_replace_recursive($app->config, ['mail' => ['from' => ['email' => 'm@example.ch'], 'alerts' => ['m@example.ch'], 'transport' => $t]]));
    // same database, mail configured
    (fn () => $this->db = $app->db())->call($app2);
    $r = admin_call($app2, $cookies, 'POST', '/admin/bookings', [
        'kind' => 'camp', 'offer' => 'ldg-2027-04', 'firstName' => 'Lea', 'lastName' => 'Telefon', 'email' => 'lea@example.ch', 'phone' => '079 000 00 00',
        'children' => [['name' => 'Tim', 'age' => '7', 'notes' => '']], 'message' => 'per WhatsApp',
    ], $csrf);
    same(201, $r->status, json_encode($r->body));
    same(false, $r->body['waitlist']);
    $b = $app->db()->one("SELECT * FROM bookings WHERE id = 2");
    same(['camp', 'gebucht', 'admin:1'], [$b['kind'], $b['status'], $b['source']]);
    same(3, (new Offers($app->db()))->seatsTaken(2), '2 + 1 children on the camp');
    same(0, count($t->sent), 'no mail unless asked');
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM mail_outbox WHERE booking_id = 2'));
    same(1, (int) $app->db()->value("SELECT COUNT(*) FROM audit_log WHERE action = 'booking.create'"));
});

test('+ Buchung: existing contact, appointment, with confirmation mail but no staff alert', function () {
    [$app, $cookies, $csrf] = admin_ready();
    $t = new ArrayTransport();
    $app2 = new App(array_replace_recursive($app->config, ['mail' => ['from' => ['email' => 'm@example.ch'], 'alerts' => ['m@example.ch'], 'transport' => $t]]));
    (fn () => $this->db = $app->db())->call($app2);
    $r = admin_call($app2, $cookies, 'POST', '/admin/bookings', ['kind' => 'appointment', 'contactId' => 'c_1', 'service' => 'erstgespraech', 'start' => '2027-03-09T10:00', 'sendMail' => true], $csrf);
    same(201, $r->status, json_encode($r->body));
    same('c_1', $r->body['contactId']);
    same(1, count($t->sent));
    check(str_contains($t->sent[0]['to'], '<sandra.keller@example.ch>'), $t->sent[0]['to']);
    same(['appointment.confirmation'], array_column($app->db()->all('SELECT kind FROM mail_outbox WHERE booking_id = 2'), 'kind'));
    same(400, admin_call($app2, $cookies, 'POST', '/admin/bookings', ['kind' => 'camp', 'contactId' => 'c_1', 'offer' => 'gibt-es-nicht', 'children' => [['name' => 'A', 'age' => '5']]], $csrf)->status);
    same(400, admin_call($app2, $cookies, 'POST', '/admin/bookings', ['kind' => 'camp', 'contactId' => 'c_1', 'offer' => 'ldg-2027-04'], $csrf)->status, 'children required');
    same(400, admin_call($app2, $cookies, 'POST', '/admin/bookings', ['kind' => 'kaffee', 'contactId' => 'c_1'], $csrf)->status);
    same(400, admin_call($app2, $cookies, 'POST', '/admin/bookings', ['kind' => 'interest', 'firstName' => 'Ohne', 'email' => ''], $csrf)->status, 'new contact needs the required fields');
});

test('delete a contact on request: everything about the person is gone', function () {
    [$app, $cookies, $csrf] = admin_ready();
    $db = $app->db();
    call($app, 'POST', '/bookings/camp', camp_form(['email' => 'bleibt@example.ch', 'firstName' => 'Bleibt', 'lastName' => 'Anders']), [], '198.51.100.11');
    admin_call($app, $cookies, 'POST', '/admin/bookings/b_1/notes', ['text' => 'Ruft zurück'], $csrf);
    admin_call($app, $cookies, 'PATCH', '/admin/contacts/c_1', ['city' => 'Seuzach'], $csrf);
    admin_call($app, $cookies, 'PATCH', '/admin/children/k_1', ['notes' => 'Asthma'], $csrf);
    $db->insert('mail_outbox', ['kind' => 'staff.alert', 'booking_id' => 1, 'to_email' => 'team@example.ch', 'subject' => 'Sandra Keller', 'body_text' => 'Keller', 'body_html' => 'h', 'next_at' => Db::now()]);

    same(201, admin_call($app, $cookies, 'POST', '/admin/tasks', ['title' => 'Sandra zurückrufen', 'due' => '2027-03-02', 'bookingId' => 'b_1'], $csrf)->status);
    same(400, admin_call($app, $cookies, 'DELETE', '/admin/contacts/c_1', ['confirm' => 'falsch@example.ch'], $csrf)->status);
    $r = admin_call($app, $cookies, 'DELETE', '/admin/contacts/c_1', ['confirm' => 'Sandra.Keller@example.ch'], $csrf);
    same(200, $r->status, json_encode($r->body));
    same(['mails' => 2, 'notes' => 1, 'tasks' => 1, 'bookings' => 1, 'children' => 2], $r->body['deleted'], 'the queued confirmation + the extra test mail');
    foreach (['contacts', 'children', 'bookings', 'booking_children', 'notes', 'consents', 'mail_outbox', 'tasks'] as $t) {
        $all = json_encode($db->all("SELECT * FROM $t"));
        check(!str_contains($all, 'Keller') && !str_contains($all, 'sandra') && !str_contains($all, 'Asthma'), "$t still mentions the person: $all");
    }
    $audit = json_encode($db->all('SELECT * FROM audit_log'));
    check(!str_contains($audit, 'Seuzach') && !str_contains($audit, 'Asthma'), 'old audit values gone: ' . $audit);
    same(1, (int) $db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'contact.delete' AND entity_id = 'c_1'"));
    same(1, (int) $db->value('SELECT COUNT(*) FROM contacts'), 'the other family stays');
    same(404, admin_call($app, $cookies, 'DELETE', '/admin/contacts/c_1', ['confirm' => 'sandra.keller@example.ch'], $csrf)->status);
});

test('delete a booking: contact + children stay, notes move to the contact, copy in the change log', function () {
    [$app, $cookies, $csrf] = admin_ready();
    $db = $app->db();
    $offer = (int) $db->value('SELECT offer_id FROM bookings WHERE id = 1');
    same(2, (new Offers($db))->seatsTaken($offer), 'two children on the camp before');
    admin_call($app, $cookies, 'POST', '/admin/bookings/b_1/notes', ['text' => 'Doppelt angemeldet'], $csrf);
    same(201, admin_call($app, $cookies, 'POST', '/admin/tasks', ['title' => 'Zurückrufen', 'due' => '2027-03-02', 'bookingId' => 'b_1'], $csrf)->status);
    $done = admin_call($app, $cookies, 'POST', '/admin/tasks', ['title' => 'Angerufen', 'due' => '2027-03-01', 'bookingId' => 'b_1'], $csrf);
    $db->run('UPDATE tasks SET done_at = ? WHERE id = ?', [Db::now(), (int) substr($done->body['id'], 2)]);
    $mails = (int) $db->value('SELECT COUNT(*) FROM mail_outbox WHERE booking_id = 1');

    same(404, admin_call($app, $cookies, 'DELETE', '/admin/bookings/b_99', [], $csrf)->status);
    $r = admin_call($app, $cookies, 'DELETE', '/admin/bookings/b_1', [], $csrf);
    same(200, $r->status, json_encode($r->body));
    same(['notes' => 1, 'tasks' => 1, 'mails' => $mails], $r->body['deleted']);
    same(0, (int) $db->value('SELECT COUNT(*) FROM bookings'));
    same(0, (int) $db->value('SELECT COUNT(*) FROM booking_children'));
    same(0, (int) $db->value('SELECT COUNT(*) FROM mail_outbox'), 'nothing queued goes out any more');
    same(1, (int) $db->value('SELECT COUNT(*) FROM contacts'));
    same(2, (int) $db->value('SELECT COUNT(*) FROM children'));
    same(['booking_id' => null, 'contact_id' => 1], array_map(fn ($v) => $v === null ? null : (int) $v, $db->one('SELECT booking_id, contact_id FROM notes')));
    $left = $db->all('SELECT title, booking_id, contact_id FROM tasks');
    same(1, count($left), 'open to-do gone, finished one stays');
    same(['Angerufen', null, 1], [$left[0]['title'], $left[0]['booking_id'], (int) $left[0]['contact_id']]);
    same(0, (new Offers($db))->seatsTaken($offer), 'seats free again');
    $log = $db->one("SELECT * FROM audit_log WHERE action = 'booking.delete'");
    same('b_1', $log['entity_id']);
    $before = json_decode($log['before_json'], true);
    same('camp', $before['kind']);
    same(2, count($before['children']));
    same(404, admin_call($app, $cookies, 'DELETE', '/admin/bookings/b_1', [], $csrf)->status);
    // Deleting the person later also removes that copy.
    same(200, admin_call($app, $cookies, 'DELETE', '/admin/contacts/c_1', ['confirm' => 'sandra.keller@example.ch'], $csrf)->status);
    same(0, (int) $db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'booking.delete'"));
});

test('mail status in the snapshot and resend of a failed mail', function () {
    [$app, $cookies, $csrf] = admin_ready();
    $t = new ArrayTransport();
    $app2 = new App(array_replace_recursive($app->config, ['mail' => ['from' => ['email' => 'm@example.ch'], 'transport' => $t]]));
    (fn () => $this->db = $app->db())->call($app2);
    // the setup booking queued its confirmation (m_1, pending – no mail config there); mark it failed
    $app->db()->run("UPDATE mail_outbox SET status = 'failed', attempts = 5 WHERE id = 1");
    $mails = admin_call($app2, $cookies, 'GET', '/admin/data')->body['mails'];
    same([['m_1', 'b_1', 'failed', 5]], array_map(fn ($m) => [$m['id'], $m['bookingId'], $m['status'], $m['attempts']], $mails));
    check(!array_key_exists('body_text', $mails[0]) && !array_key_exists('subject', $mails[0]), 'no content in the snapshot');
    $r = admin_call($app2, $cookies, 'POST', '/admin/mails/m_1/resend', [], $csrf);
    same(['ok' => true, 'status' => 'sent'], $r->body);
    same(1, count($t->sent));
    same(409, admin_call($app2, $cookies, 'POST', '/admin/mails/m_1/resend', [], $csrf)->status, 'already sent');
});

test('the exact same form twice within minutes = one booking; a corrected re-submit is new', function () {
    [$app, $t] = notify_app();
    same(201, call($app, 'POST', '/bookings/camp', camp_form())->status);
    $again = call($app, 'POST', '/bookings/camp', camp_form());
    same(201, $again->status);
    same('Danke! Deine Anmeldung ist angekommen. Wir melden uns mit der Bestätigung.', $again->body['message']);
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM bookings'));
    same(3, count($t->sent), 'no second round of mails');
    same(201, call($app, 'POST', '/bookings/camp', camp_form(['city' => 'Seuzach']))->status);
    same(2, (int) $app->db()->value('SELECT COUNT(*) FROM bookings'), 'changed form = real new booking');

    same(201, call($app, 'POST', '/bookings/appointment', appointment_form(), [], '203.0.113.50')->status);
    same(201, call($app, 'POST', '/bookings/appointment', appointment_form(), [], '203.0.113.51')->status, 'double submit is not a 409');
    same(1, (int) $app->db()->value("SELECT COUNT(*) FROM bookings WHERE kind = 'appointment'"));
});
