<?php
declare(strict_types=1);

function camp_app(array $config = []): App
{
    $app = test_app($config);
    (new Offers($app->db()))->syncCamps(fixture_camps());
    return $app;
}

/** A valid camp sign-up as site.js sends it. */
function camp_form(array $over = []): array
{
    return array_merge([
        'date' => 'ldg-2027-04', 'camp' => 'land-der-gefuehle',
        'firstName' => 'Sandra', 'lastName' => 'Keller', 'email' => 'Sandra.Keller@Example.ch', 'phone' => '+41 79 111 22 33',
        'street' => 'Weg 1', 'zip' => '8400', 'city' => 'Winterthur',
        'children' => [['name' => 'Mia', 'age' => '8', 'notes' => 'Pollenallergie'], ['name' => 'Noah', 'age' => '6', 'notes' => '']],
        'message' => 'Gerne zusammen.', 'agb' => 'on', 'privacy' => 'on', 'source' => 'web:kids-camp',
    ], $over);
}

test('camp sign-up stores contact, children, booking and consents', function () {
    $app = camp_app();
    $r = call($app, 'POST', '/bookings/camp', camp_form());
    same(201, $r->status);
    same('Danke! Deine Anmeldung ist angekommen. Wir melden uns mit der Bestätigung.', $r->body['message']);
    $db = $app->db();
    $c = $db->one('SELECT * FROM contacts');
    same('sandra.keller@example.ch', $c['email'], 'email lower-cased');
    same('web:kids-camp', $c['source']);
    same(2021, (int) $db->value("SELECT birth_year FROM children WHERE name = 'Noah'"), 'birth year = 2027 - 6');
    same(2019, (int) $db->value("SELECT birth_year FROM children WHERE name = 'Mia'"), 'birth year = 2027 - 8');
    $b = $db->one('SELECT * FROM bookings');
    same('camp', $b['kind']);
    same('neu', $b['status']);
    same(0, (int) $b['waitlist']);
    same(['agb' => true, 'privacy' => true], json_decode($b['details'], true));
    same(2, (int) $db->value('SELECT COUNT(*) FROM booking_children WHERE booking_id = ?', [$b['id']]));
    same(8, (int) $db->value("SELECT age_at_booking FROM booking_children bc JOIN children k ON k.id = bc.child_id WHERE k.name = 'Mia'"));
    same(['agb', 'privacy'], array_column($db->all('SELECT type FROM consents ORDER BY type'), 'type'));
    same(4, (int) call($app, 'GET', '/offers')->body['offers'][0]['seatsLeft'], 'seats left 6 - 2');
});

test('same email = same contact; newer values win, empty values do not erase', function () {
    $app = camp_app();
    call($app, 'POST', '/bookings/camp', camp_form());
    call($app, 'POST', '/bookings/camp', camp_form(['email' => 'sandra.keller@example.ch', 'city' => 'Seuzach', 'phone' => '', 'children' => [['name' => 'mia', 'age' => '9']]]));
    $db = $app->db();
    same(1, (int) $db->value('SELECT COUNT(*) FROM contacts'));
    $c = $db->one('SELECT * FROM contacts');
    same('Seuzach', $c['city']);
    same('+41 79 111 22 33', $c['phone']);
    same(2, (int) $db->value('SELECT COUNT(*) FROM children'), 'mia = Mia');
    same(2, (int) $db->value('SELECT COUNT(*) FROM bookings'));
});

test('over the seat limit → waitlist with the waitlist message', function () {
    $app = camp_app();
    $kids = fn ($n) => array_map(fn ($i) => ['name' => "Kind $i", 'age' => '7'], range(1, $n));
    same(201, call($app, 'POST', '/bookings/camp', camp_form(['children' => $kids(4)]))->status);
    $r = call($app, 'POST', '/bookings/camp', camp_form(['email' => 'b@example.ch', 'children' => $kids(3)]), [], '203.0.113.8');
    same(201, $r->status);
    check(str_contains($r->body['message'], 'Warteliste'), 'waitlist message');
    same(1, (int) $app->db()->value('SELECT waitlist FROM bookings ORDER BY id DESC LIMIT 1'));
    same(2, call($app, 'GET', '/offers')->body['offers'][0]['seatsLeft'], 'waitlisted children take no seats');
});

test('offer status waitlist/full puts every sign-up on the waitlist', function () {
    $app = camp_app();
    $r = call($app, 'POST', '/bookings/camp', camp_form(['date' => 'ldg-2027-07']));
    check(str_contains($r->body['message'], 'Warteliste'));
});

test('interest without date', function () {
    $app = camp_app();
    $r = call($app, 'POST', '/bookings/camp', camp_form(['date' => 'interesse']));
    same(201, $r->status);
    same('Danke! Wir melden uns, sobald die nächsten Camp-Daten feststehen.', $r->body['message']);
    $b = $app->db()->one('SELECT * FROM bookings');
    same('interest', $b['kind']);
    same(null, $b['offer_id']);
});

test('validation messages match the demo', function () {
    $app = camp_app();
    same('Bitte gib deinen Vor- und Nachnamen an.', call($app, 'POST', '/bookings/camp', camp_form(['lastName' => ' ']))->body['error']);
    same('Bitte prüfe deine E-Mail-Adresse.', call($app, 'POST', '/bookings/camp', camp_form(['email' => 'nope']))->body['error']);
    same('Bitte gib mindestens ein Kind an.', call($app, 'POST', '/bookings/camp', camp_form(['children' => [['name' => ' ']]]))->body['error']);
    $r = call($app, 'POST', '/bookings/camp', camp_form(['date' => 'ldg-2026-10']));
    same(400, $r->status, 'past camp');
    same(400, call($app, 'POST', '/bookings/camp', camp_form(['date' => 'gibts-nicht']))->status);
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM contacts'), 'nothing stored');
});

test('length limits and odd input are rejected', function () {
    $app = camp_app();
    same(400, call($app, 'POST', '/bookings/camp', camp_form(['message' => str_repeat('x', 4001)]))->status);
    same(400, call($app, 'POST', '/bookings/camp', camp_form(['firstName' => ['a']]))->status);
    same(400, call($app, 'POST', '/bookings/camp', camp_form(['extra' => str_repeat('x', 9000)]))->status);
    same(400, call($app, 'POST', '/bookings/camp', camp_form(['bad key' => 'x']))->status);
    same(201, call($app, 'POST', '/bookings/camp', camp_form(['source' => 'evil<script>']))->status);
    same('', $app->db()->value('SELECT source FROM bookings'), 'unknown source dropped');
});

test('more than 4 children: only the first 4 are taken', function () {
    $app = camp_app();
    $kids = array_map(fn ($i) => ['name' => "Kind $i"], range(1, 6));
    call($app, 'POST', '/bookings/camp', camp_form(['children' => $kids]));
    same(4, (int) $app->db()->value('SELECT COUNT(*) FROM booking_children'));
});

test('honeypot: answers like a success but stores nothing', function () {
    $app = camp_app();
    $r = call($app, 'POST', '/bookings/camp', camp_form(['company' => 'Spam AG']));
    same(201, $r->status);
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM bookings'));
});

test('rate limit: the 6th sign-up from one IP within 10 minutes gets 429', function () {
    $app = camp_app();
    for ($i = 1; $i <= 5; $i++) {
        same(201, call($app, 'POST', '/bookings/camp', camp_form(['date' => 'interesse', 'email' => "p$i@example.ch"]))->status);
    }
    $r = call($app, 'POST', '/bookings/camp', camp_form(['date' => 'interesse', 'email' => 'p6@example.ch']));
    same(429, $r->status);
    check(str_contains($r->body['error'], 'Zu viele Anfragen'));
    same(201, call($app, 'POST', '/bookings/camp', camp_form(['date' => 'interesse']), [], '198.51.100.1')->status, 'other IP fine');
    same(0, (int) $app->db()->value("SELECT COUNT(*) FROM rate_limits WHERE bucket LIKE '%203.0.113%'"), 'IP not stored in clear');
});
