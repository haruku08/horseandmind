<?php
declare(strict_types=1);

// Today is pinned to Monday 2027-03-01 → slots start Tuesday 2027-03-02.

function slots_app(): App
{
    $app = test_app();
    $db = $app->db();
    // Demo hours: Tue 13:30–17:30, Fri 09:00–12:00 + 13:30–17:00
    foreach ([[2, '13:30', '17:30'], [5, '09:00', '12:00'], [5, '13:30', '17:00']] as [$wd, $from, $to]) {
        $db->insert('availability', ['weekday' => $wd, 'time_from' => $from, 'time_to' => $to]);
    }
    return $app;
}

function book_slot(App $app, string $service, string $start, string $status = 'gebucht'): void
{
    $db = $app->db();
    $cid = $db->insert('contacts', ['email' => uniqid('x') . '@example.ch']);
    $db->insert('bookings', ['contact_id' => $cid, 'kind' => 'appointment', 'service' => $service, 'start' => $start, 'status' => $status]);
}

test('date helpers', function () {
    same('2027-03-02', Slots::addDays('2027-03-01', 1));
    same('2027-02-28', Slots::addDays('2027-03-01', -1));
    same('2027-03-28', Slots::addDays('2027-03-27', 1), 'DST change');
    same(2, Slots::weekday('2027-03-02'));
    same(0, Slots::weekday('2027-03-07'));
    same(810, Slots::toMin('13:30'));
    same('09:00', Slots::toHHMM(540));
});

test('slots follow opening hours in 30-minute steps', function () {
    $days = (new Slots(slots_app()->db()))->free('coaching', 7, '2027-03-01');
    same(7, count($days));
    same('2027-03-02', $days[0]['date']);
    same(['13:30', '14:00', '14:30', '15:00', '15:30', '16:00', '16:30'], $days[0]['slots'], 'Tue, 60 min');
    same([], $days[1]['slots'], 'Wed closed');
    same(['09:00', '09:30', '10:00', '10:30', '11:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00'], $days[3]['slots'], 'Fri, two ranges');
});

test('shorter service fits more slots', function () {
    $days = (new Slots(slots_app()->db()))->free('erstgespraech', 1, '2027-03-01');
    same('17:00', end($days[0]['slots']), '15 min, Tue until 17:30');
});

test('seeded Erstgespräch hours: Mo, Di, Do 14:00–16:30, 15 minutes; never over hours already set', function () {
    $app = test_app();
    $db = $app->db();
    $sql = (string) file_get_contents(__DIR__ . '/../../app/migrations/015_erstgespraech_hours.sql');
    $sql = trim((string) preg_replace('/^\s*--.*$/m', '', $sql));
    $db->pdo->exec($db->sql(rtrim($sql, ';')));
    same(15, (new Slots($db))->minutesOf('erstgespraech'));
    $days = (new Slots($db))->free('erstgespraech', 7, '2027-03-01'); // Tue 2.3. … Mon 8.3.
    $grid = ['14:00', '14:30', '15:00', '15:30', '16:00', '16:30'];
    same($grid, $days[0]['slots'], 'Tue');
    same([], $days[1]['slots'], 'Wed');
    same($grid, $days[2]['slots'], 'Thu');
    same([], $days[3]['slots'], 'Fri');
    same($grid, $days[6]['slots'], 'Mon');
    $db->pdo->exec($db->sql(rtrim($sql, ';')));
    same(3, (int) $db->value('SELECT COUNT(*) FROM availability'), 'runs only into an empty table');
});

test('booked appointments block overlapping slots, cancelled ones do not', function () {
    $app = slots_app();
    book_slot($app, 'coaching', '2027-03-02T14:00');
    book_slot($app, 'coaching', '2027-03-02T16:30', 'abgesagt');
    $days = (new Slots($app->db()))->free('coaching', 1, '2027-03-01');
    same(['13:30' => false, '14:00' => false, '14:30' => false, '15:00' => true, '16:30' => true],
        array_map(fn ($t) => in_array($t, $days[0]['slots'], true), ['13:30' => '13:30', '14:00' => '14:00', '14:30' => '14:30', '15:00' => '15:00', '16:30' => '16:30']));
});

test('blocked days have no slots; days are capped at 60', function () {
    $app = slots_app();
    $app->db()->insert('blocked_days', ['day' => '2027-03-02']);
    $s = new Slots($app->db());
    same([], $s->free('coaching', 3, '2027-03-01')[0]['slots']);
    same(60, count($s->free('coaching', 500, '2027-03-01')));
    same(21, count($s->free('coaching', 0, '2027-03-01')), 'default 21');
});

test('isFree checks one exact time', function () {
    $s = new Slots(slots_app()->db());
    check($s->isFree('coaching', '2027-03-02T13:30', '2027-03-01'));
    check(!$s->isFree('coaching', '2027-03-02T13:45', '2027-03-01'), 'not on the grid');
    check(!$s->isFree('coaching', '2027-03-01T13:30', '2027-03-01'), 'today is not bookable');
    check(!$s->isFree('coaching', '2027-03-03T13:30', '2027-03-01'), 'closed day');
});
