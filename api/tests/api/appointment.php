<?php
declare(strict_types=1);

function appointment_form(array $over = []): array
{
    return array_merge([
        'service' => 'erstgespraech', 'start' => '2027-03-02T14:00',
        'firstName' => 'Thomas', 'lastName' => 'Meier', 'email' => 'thomas.meier@example.ch', 'phone' => '+41 78 222 33 44',
        'message' => 'Unser Sohn hat oft Bauchweh.', 'privacy' => 'on', 'source' => 'web:termin',
    ], $over);
}

test('GET /slots returns the contract shape', function () {
    $app = slots_app();
    $r = call($app, 'GET', '/slots?service=coaching&days=3');
    same(200, $r->status);
    same(3, count($r->body['days']));
    same(['date', 'slots'], array_keys($r->body['days'][0]));
    same(400, call($app, 'GET', '/slots?service=unbekannt')->status);
});

test('booking a free slot stores an appointment with status gebucht', function () {
    $app = slots_app();
    $r = call($app, 'POST', '/bookings/appointment', appointment_form());
    same(201, $r->status);
    same('Danke! Dein Termin ist eingetragen.', $r->body['message']);
    $b = $app->db()->one('SELECT * FROM bookings');
    same(['appointment', 'erstgespraech', '2027-03-02T14:00', 'gebucht'], [$b['kind'], $b['service'], $b['start'], $b['status']]);
    same('privacy', $app->db()->value('SELECT type FROM consents'));
    $slots = call($app, 'GET', '/slots?service=erstgespraech&days=1')->body['days'][0]['slots'];
    check(!in_array('14:00', $slots, true), 'slot gone');
});

test('the same slot twice → 409 with the demo message', function () {
    $app = slots_app();
    call($app, 'POST', '/bookings/appointment', appointment_form());
    $r = call($app, 'POST', '/bookings/appointment', appointment_form(['email' => 'other@example.ch']), [], '198.51.100.2');
    same(409, $r->status);
    same('Diese Zeit ist leider nicht mehr frei. Bitte wähle eine andere.', $r->body['error']);
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM bookings'));
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM contacts'), 'no contact for a failed booking');
});

test('appointment validation', function () {
    $app = slots_app();
    same(400, call($app, 'POST', '/bookings/appointment', appointment_form(['service' => 'yoga']))->status);
    same(400, call($app, 'POST', '/bookings/appointment', appointment_form(['start' => 'morgen']))->status);
    same('Bitte prüfe deine E-Mail-Adresse.', call($app, 'POST', '/bookings/appointment', appointment_form(['email' => 'x']))->body['error']);
    same(409, call($app, 'POST', '/bookings/appointment', appointment_form(['start' => '2027-03-03T14:00']))->status, 'closed day');
    same('Bitte gib deine Telefonnummer an, damit ich dich anrufen kann.', call($app, 'POST', '/bookings/appointment', appointment_form(['phone' => ' ']))->body['error'], 'Erstgespräch is a phone call');
    same(201, call($app, 'POST', '/bookings/appointment', appointment_form(['company' => 'bot']))->status, 'honeypot');
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM bookings'));
});

test('POST /contact stores a contact request', function () {
    $app = test_app();
    $r = call($app, 'POST', '/contact', ['firstName' => 'Marco', 'lastName' => 'Huber', 'email' => 'marco@example.ch', 'message' => 'Wingwave bei Prüfungsangst?', 'interest' => 'wingwave', 'source' => 'web:kontakt']);
    same(201, $r->status);
    same('Danke für deine Nachricht! Ich melde mich so bald wie möglich.', $r->body['message']);
    $b = $app->db()->one('SELECT * FROM bookings');
    same('contact', $b['kind']);
    same(['interest' => 'wingwave'], json_decode($b['details'], true));
});

test('the rate limit is shared by all public forms', function () {
    $app = slots_app();
    for ($i = 1; $i <= 5; $i++) {
        call($app, 'POST', '/contact', ['firstName' => 'A', 'lastName' => 'B', 'email' => "a$i@example.ch"]);
    }
    same(429, call($app, 'POST', '/bookings/appointment', appointment_form())->status);
});
