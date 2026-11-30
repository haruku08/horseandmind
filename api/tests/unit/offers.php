<?php
declare(strict_types=1);

test('migrations create every table and run only once', function () {
    $app = test_app();
    $tables = ['contacts', 'children', 'offers', 'bookings', 'booking_children', 'notes', 'availability', 'blocked_days', 'consents', 'users', 'sessions', 'rate_limits', 'audit_log'];
    foreach ($tables as $t) {
        same(0, (int) $app->db()->value("SELECT COUNT(*) FROM $t"), $t);
    }
    same([], $app->migrate(), 'second run');
});

test('time strings are parsed', function () {
    same(['08:30', '11:30'], Offers::parseTime('08.30–11.30'));
    same(['09:00', '12:00'], Offers::parseTime('9.00 - 12.00'));
    same([null, null], Offers::parseTime('ganztags'));
});

test('sync creates camps, a second sync only updates', function () {
    $app = test_app();
    $offers = new Offers($app->db());
    same(['created' => 3, 'updated' => 0], $offers->syncCamps(fixture_camps()));
    same(['created' => 0, 'updated' => 3], $offers->syncCamps(fixture_camps()));
    $o = $offers->bySlug('ldg-2027-04');
    same('camp', $o['type']);
    same('08:30', $o['time_from']);
    same(6, (int) $o['seats']);
    same(360, (int) $o['price_chf']);
    same('waitlist', $offers->bySlug('ldg-2027-07')['status']);
});

test('sync keeps seats and status set in the admin, updates dates and texts', function () {
    $app = test_app();
    $offers = new Offers($app->db());
    $offers->syncCamps(fixture_camps());
    $id = (int) $offers->bySlug('ldg-2027-04')['id'];
    $app->db()->update('offers', $id, ['seats' => 8, 'status' => 'full']);
    $camps = fixture_camps();
    $camps[1]['seats'] = 2;
    $camps[1]['status'] = 'auto';
    $camps[1]['title'] = 'Neuer Titel';
    $offers->syncCamps($camps);
    $o = $offers->bySlug('ldg-2027-04');
    same(8, (int) $o['seats']);
    same('full', $o['status']);
    same('Neuer Titel', $o['title']);
});

test('sync never deletes and skips invalid ids', function () {
    $app = test_app();
    $offers = new Offers($app->db());
    $offers->syncCamps(fixture_camps());
    same(['created' => 0, 'updated' => 0], $offers->syncCamps([['id' => '../etc', 'title' => 'x']]));
    same(3, (int) $app->db()->value('SELECT COUNT(*) FROM offers'));
});
