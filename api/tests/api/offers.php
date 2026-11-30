<?php
declare(strict_types=1);

test('GET /offers lists upcoming camps with seats left', function () {
    $app = test_app();
    (new Offers($app->db()))->syncCamps(fixture_camps());
    $r = call($app, 'GET', '/offers');
    same(200, $r->status);
    $ids = array_column($r->body['offers'], 'id');
    same(['ldg-2027-04', 'ldg-2027-07'], $ids, 'past camp hidden');
    same(6, $r->body['offers'][0]['seatsLeft']);
    same('08:30–11:30', $r->body['offers'][0]['time']);
    same(null, $r->body['offers'][1]['seatsLeft'], 'unknown seats');
});

test('a camp stays listed until its last day', function () {
    $app = test_app(['today' => '2027-04-22']);
    (new Offers($app->db()))->syncCamps(fixture_camps());
    same('ldg-2027-04', call($app, 'GET', '/offers')->body['offers'][0]['id']);
});

test('closed offers are hidden, weekly groups are listed', function () {
    $app = test_app();
    $db = $app->db();
    (new Offers($db))->syncCamps(fixture_camps());
    $db->update('offers', (int) $db->value("SELECT id FROM offers WHERE slug = 'ldg-2027-07'"), ['status' => 'closed']);
    $db->insert('offers', ['slug' => 'reit-mi-gr1', 'type' => 'group', 'title' => 'Reitpädagogik Mittwoch Gruppe 1', 'weekday' => 3, 'time_from' => '13:30', 'time_to' => '15:00', 'seats' => 4]);
    $offers = call($app, 'GET', '/offers')->body['offers'];
    same(['reit-mi-gr1', 'ldg-2027-04'], array_column($offers, 'id'));
    same(3, $offers[0]['weekday']);
});

test('unknown route → 404, wrong method → 405, both with German error', function () {
    $app = test_app();
    $r = call($app, 'GET', '/nope');
    same(404, $r->status);
    same('Unbekannte Anfrage.', $r->body['error']);
    same(405, call($app, 'POST', '/offers')->status);
});

test('internal errors are hidden behind a generic message', function () {
    // e.g. database unreachable: no migrations possible, the request must still get clean JSON
    $r = (new App(['db' => ['dsn' => 'sqlite:/nonexistent/dir/x.sqlite'], 'log_file' => '/dev/null']))->handle(new Request('GET', '/offers'));
    same(500, $r->status);
    check(!str_contains($r->body['error'], 'nonexistent'), 'no internals in message');
});
