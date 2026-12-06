<?php
declare(strict_types=1);

// crm-structure step 2: amount + paid on bookings (Zoho «Betrag»), salutation on contacts (Zoho «Anrede»).

test('camp sign-up gets price × children as amount; interest has none', function () {
    $app = camp_app();
    call($app, 'POST', '/bookings/camp', camp_form()); // 2 children, CHF 360
    call($app, 'POST', '/bookings/camp', camp_form(['date' => 'interesse', 'email' => 'i@example.ch']), [], '203.0.113.60');
    call($app, 'POST', '/bookings/camp', camp_form(['date' => 'ldg-2027-07', 'email' => 'w@example.ch']), [], '203.0.113.61'); // price unknown
    same([72000, null, null], array_map(fn ($v) => $v === null ? null : (int) $v, array_column($app->db()->all('SELECT amount_rp FROM bookings ORDER BY id'), 'amount_rp')));
});

test('Money parses Swiss amounts and rejects nonsense', function () {
    same(36000, Money::parse('360'));
    same(36050, Money::parse('360.50'));
    same(108000, Money::parse("1'080"));
    same(108000, Money::parse('CHF 1’080'));
    same(12550, Money::parse('125,5'));
    same(null, Money::parse(''));
    throws(HttpError::class, fn () => Money::parse('viel'));
    throws(HttpError::class, fn () => Money::parse('-20'));
    same(360.5, Money::chf(36050));
});

test('amount and «bezahlt» in the snapshot; paid and status stay in step', function () {
    [$app, $cookies, $csrf] = admin_ready();
    $b = fn () => admin_call($app, $cookies, 'GET', '/admin/data')->body['bookings'][0];
    same([720, null], [$b()['amount'], $b()['paidAt']]);
    same(200, admin_call($app, $cookies, 'PATCH', '/admin/bookings/b_1', ['amount' => '650'], $csrf)->status, 'sibling discount');
    same(650, $b()['amount']);
    same(400, admin_call($app, $cookies, 'PATCH', '/admin/bookings/b_1', ['amount' => 'gratis?'], $csrf)->status);
    // paid → status bezahlt
    admin_call($app, $cookies, 'PATCH', '/admin/bookings/b_1', ['paid' => true], $csrf);
    check($b()['paidAt'] !== null);
    same('bezahlt', $b()['status']);
    // not paid → back to gebucht
    admin_call($app, $cookies, 'PATCH', '/admin/bookings/b_1', ['paid' => false], $csrf);
    same([null, 'gebucht'], [$b()['paidAt'], $b()['status']]);
    // status bezahlt → paid today
    admin_call($app, $cookies, 'PATCH', '/admin/bookings/b_1', ['status' => 'bezahlt'], $csrf);
    check($b()['paidAt'] !== null, 'paid date set by the status');
    // a finished booking stays finished when the payment is noted later
    admin_call($app, $cookies, 'PATCH', '/admin/bookings/b_1', ['status' => 'abgeschlossen', 'paid' => true], $csrf);
    same('abgeschlossen', $b()['status']);
    same(200, admin_call($app, $cookies, 'PATCH', '/admin/bookings/b_1', ['amount' => ''], $csrf)->status);
    same(null, $b()['amount']);
});

test('+ Buchung: default amount from the camp, or the amount entered; salutation for a new contact', function () {
    [$app, $cookies, $csrf] = admin_ready();
    $r = admin_call($app, $cookies, 'POST', '/admin/bookings', ['kind' => 'camp', 'offer' => 'ldg-2027-04', 'salutation' => 'Familie', 'firstName' => 'Eva', 'lastName' => 'Neu', 'email' => 'eva@example.ch', 'children' => [['name' => 'Tim', 'age' => '7']]], $csrf);
    same(201, $r->status, json_encode($r->body));
    $r2 = admin_call($app, $cookies, 'POST', '/admin/bookings', ['kind' => 'appointment', 'contactId' => 'c_1', 'service' => 'coaching', 'start' => '2027-03-09T10:00', 'amount' => '110'], $csrf);
    same(201, $r2->status);
    $d = admin_call($app, $cookies, 'GET', '/admin/data')->body;
    $amounts = array_column($d['bookings'], 'amount', 'id');
    same(360, $amounts[$r->body['id']]);
    same(110, $amounts[$r2->body['id']]);
    same('Familie', array_column($d['contacts'], 'salutation', 'email')['eva@example.ch']);
    same(400, admin_call($app, $cookies, 'POST', '/admin/bookings', ['kind' => 'interest', 'salutation' => 'Dr.', 'firstName' => 'X', 'lastName' => 'Y', 'email' => 'x@example.ch'], $csrf)->status);
});

test('salutation on a contact: Frau / Herr / Familie / none', function () {
    [$app, $cookies, $csrf] = admin_ready();
    same(200, admin_call($app, $cookies, 'PATCH', '/admin/contacts/c_1', ['salutation' => 'Frau'], $csrf)->status);
    same('Frau', $app->db()->value('SELECT salutation FROM contacts WHERE id = 1'));
    same(400, admin_call($app, $cookies, 'PATCH', '/admin/contacts/c_1', ['salutation' => 'Ms.'], $csrf)->status);
    same(200, admin_call($app, $cookies, 'PATCH', '/admin/contacts/c_1', ['salutation' => ''], $csrf)->status);
    same('', $app->db()->value('SELECT salutation FROM contacts WHERE id = 1'));
});
