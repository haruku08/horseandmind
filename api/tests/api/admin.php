<?php
declare(strict_types=1);

/** Admin app with offers, one camp booking (two children) and a logged-in admin. */
function admin_ready(): array
{
    [$app, $id, $secret, $codes] = admin_app();
    (new Offers($app->db()))->syncCamps(fixture_camps());
    call($app, 'POST', '/bookings/camp', camp_form(), [], '198.51.100.9');
    [$cookies, $csrf] = login($app, $secret);
    return [$app, $cookies, $csrf, $secret, $id];
}

function admin_call(App $app, array $cookies, string $method, string $path, array $body = [], ?string $csrf = null): Response
{
    return call($app, $method, $path, $body, $csrf === null ? [] : ['X-CSRF-Token' => $csrf], '203.0.113.7', $cookies);
}

test('admin routes need a login', function () {
    [$app] = admin_ready();
    foreach ([['GET', '/admin/data'], ['PATCH', '/admin/bookings/b_1'], ['POST', '/admin/bookings/b_1/notes'], ['PATCH', '/admin/offers/ldg-2027-04'], ['GET', '/admin/availability'], ['PUT', '/admin/availability'], ['POST', '/admin/users/u_1/reset-2fa'], ['POST', '/admin/password']] as [$m, $p]) {
        same(401, call($app, $m, $p, ['status' => 'kontaktiert'])->status, "$m $p");
    }
});

test('writes without the CSRF header are refused', function () {
    [$app, $cookies, $csrf] = admin_ready();
    same(403, admin_call($app, $cookies, 'PATCH', '/admin/bookings/b_1', ['status' => 'kontaktiert'])->status);
    same(403, admin_call($app, $cookies, 'PATCH', '/admin/bookings/b_1', ['status' => 'kontaktiert'], 'wrong')->status);
    same('neu', $app->db()->value('SELECT status FROM bookings'));
});

test('GET /admin/data has the shape the CRM reads', function () {
    [$app, $cookies] = admin_ready();
    $d = admin_call($app, $cookies, 'GET', '/admin/data')->body;
    same(['contacts', 'children', 'bookings', 'notes', 'offers', 'campSeats', 'availability', 'mails', 'tasks', 'team', 'assignments', 'horses', 'stable', 'invitations', 'users', 'mailings', 'mailingAudience'], array_keys($d));
    $c = $d['contacts'][0];
    same(['id', 'salutation', 'firstName', 'lastName', 'email', 'email2', 'phone', 'street', 'zip', 'city', 'source', 'createdAt', 'noMail'], array_keys($c));
    check((bool) preg_match('/^c_\d+$/', $c['id']) && (bool) preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $c['createdAt']));
    $b = $d['bookings'][0];
    same(['camp', 'neu', 'ldg-2027-04', false], [$b['kind'], $b['status'], $b['campId'], $b['waitlist']]);
    same(2, count($b['childIds']));
    same($c['id'], $b['contactId']);
    $mia = array_values(array_filter($d['children'], fn ($k) => $k['name'] === 'Mia'))[0];
    same(8, $mia['age'], 'age from birth year');
    same($mia['contactId'], $c['id']);
    $o = array_values(array_filter($d['offers'], fn ($o) => $o['id'] === 'ldg-2027-04'))[0];
    same([6, 2], [$o['seats'], $o['seatsTaken']]);
    same(['ldg-2027-04' => 6], (array) $d['campSeats']);
    same([['id' => 'u_1', 'name' => 'Kim', 'email' => 'kim@horseandmind.ch', 'has2fa' => true]], array_map(fn ($u) => array_diff_key($u, ['lastLoginAt' => 1]), $d['users']));
    check(!str_contains(json_encode($d), 'password_hash') && !str_contains(json_encode($d), 'totp_secret'), 'no secrets in the snapshot');
});

test('status and waitlist changes are saved and audit-logged', function () {
    [$app, $cookies, $csrf] = admin_ready();
    same(200, admin_call($app, $cookies, 'PATCH', '/admin/bookings/b_1', ['status' => 'bezahlt', 'waitlist' => true], $csrf)->status);
    $b = $app->db()->one('SELECT * FROM bookings');
    same(['bezahlt', 1], [$b['status'], (int) $b['waitlist']]);
    $a = $app->db()->one("SELECT * FROM audit_log WHERE action = 'booking.update'");
    same(['user_id' => 1, 'entity_id' => 'b_1'], ['user_id' => (int) $a['user_id'], 'entity_id' => $a['entity_id']]);
    same(['status' => 'neu', 'waitlist' => 0, 'paid_at' => null], array_map(fn ($v) => is_numeric($v) ? (int) $v : $v, json_decode($a['before_json'], true)));
    same(400, admin_call($app, $cookies, 'PATCH', '/admin/bookings/b_1', ['status' => 'erfunden'], $csrf)->status);
    same(400, admin_call($app, $cookies, 'PATCH', '/admin/bookings/b_1', [], $csrf)->status);
    same(404, admin_call($app, $cookies, 'PATCH', '/admin/bookings/b_99', ['status' => 'neu'], $csrf)->status);
    same(404, admin_call($app, $cookies, 'PATCH', '/admin/bookings/1', ['status' => 'neu'], $csrf)->status);
});

test('notes are added to the booking and its contact', function () {
    [$app, $cookies, $csrf] = admin_ready();
    $r = admin_call($app, $cookies, 'POST', '/admin/bookings/b_1/notes', ['text' => ' Rechnung verschickt. '], $csrf);
    same(201, $r->status);
    $n = admin_call($app, $cookies, 'GET', '/admin/data')->body['notes'][0];
    same(['Rechnung verschickt.', 'b_1', 'c_1'], [$n['text'], $n['bookingId'], $n['contactId']]);
    same(400, admin_call($app, $cookies, 'POST', '/admin/bookings/b_1/notes', ['text' => '  '], $csrf)->status);
});

test('offer seats and status can be changed', function () {
    [$app, $cookies, $csrf] = admin_ready();
    same(200, admin_call($app, $cookies, 'PATCH', '/admin/offers/ldg-2027-04', ['seats' => '8', 'status' => 'waitlist'], $csrf)->status);
    $o = (new Offers($app->db()))->bySlug('ldg-2027-04');
    same([8, 'waitlist'], [(int) $o['seats'], $o['status']]);
    admin_call($app, $cookies, 'PATCH', '/admin/offers/ldg-2027-04', ['seats' => ''], $csrf);
    same(null, (new Offers($app->db()))->bySlug('ldg-2027-04')['seats'], 'empty = unknown');
    same(400, admin_call($app, $cookies, 'PATCH', '/admin/offers/ldg-2027-04', ['seats' => -1], $csrf)->status);
    same(404, admin_call($app, $cookies, 'PATCH', '/admin/offers/gibts-nicht', ['seats' => 3], $csrf)->status);
});

test('opening hours and blocked days replace the old ones and drive /slots', function () {
    [$app, $cookies, $csrf] = admin_ready();
    $r = admin_call($app, $cookies, 'PUT', '/admin/availability', ['hours' => ['2' => [['09:00', '10:00']]], 'blocked' => ['2027-03-09']], $csrf);
    same(200, $r->status);
    same(['hours' => ['2' => [['09:00', '10:00']]], 'blocked' => ['2027-03-09']], json_decode(json_encode($r->body), true));
    $days = call($app, 'GET', '/slots?service=erstgespraech&days=8')->body['days'];
    same(['09:00', '09:30'], $days[0]['slots'], 'Tue 2 March');
    same([], $days[7]['slots'], 'Tue 9 March blocked');
    same(400, admin_call($app, $cookies, 'PUT', '/admin/availability', ['hours' => ['2' => [['10:00', '09:00']]]], $csrf)->status);
    same(400, admin_call($app, $cookies, 'PUT', '/admin/availability', ['hours' => ['9' => [['09:00', '10:00']]]], $csrf)->status);
    same(400, admin_call($app, $cookies, 'PUT', '/admin/availability', ['hours' => [], 'blocked' => ['morgen']], $csrf)->status);
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM availability'), 'failed updates change nothing');
});

test('one admin resets the other one\'s 2FA (with own password + code)', function () {
    [$app, $cookies, $csrf, $secret] = admin_ready();
    $users = new Users($app->db(), new Crypto($app->config['secret_key']));
    $mid = $users->create('manuela@horseandmind.ch', 'Manuela', 'noch ein langes Passwort');
    $users->enrol($mid);
    same(400, admin_call($app, $cookies, 'POST', '/admin/users/u_1/reset-2fa', ['password' => PW, 'code' => Totp::code($secret, time() + 30)], $csrf)->status, 'not yourself');
    same(403, admin_call($app, $cookies, 'POST', "/admin/users/u_$mid/reset-2fa", ['password' => 'falsch falsch', 'code' => Totp::code($secret, time() + 30)], $csrf)->status);
    $r = admin_call($app, $cookies, 'POST', "/admin/users/u_$mid/reset-2fa", ['password' => PW, 'code' => Totp::code($secret, time() + 30)], $csrf);
    same(200, $r->status, json_encode($r->body));
    same('Manuela richtet die App beim nächsten Login neu ein.', $r->body['message']);
    check(!$users->hasTotp($users->byId($mid)));
    same(1, (int) $app->db()->value("SELECT COUNT(*) FROM audit_log WHERE action = 'user.2fa_reset'"));
});

test('change own password: needs current password + code, logs out other devices', function () {
    [$app, $cookies, $csrf, $secret] = admin_ready();
    [$otherDevice] = login($app, $secret, step: 1, ip: '198.51.100.20');
    // each code works only once – simulate "the next code in the app" by clearing the last used step
    $fresh = function () use ($app, $secret) {
        $app->db()->run('UPDATE users SET totp_last_step = -1');
        return Totp::code($secret, time());
    };
    same(403, admin_call($app, $cookies, 'POST', '/admin/password', ['password' => PW, 'code' => Totp::code($secret, time()), 'newPassword' => 'ganz neues langes Passwort'], $csrf)->status, 'code already used');
    same(400, admin_call($app, $cookies, 'POST', '/admin/password', ['password' => PW, 'code' => $fresh(), 'newPassword' => 'kurz'], $csrf)->status);
    $r = admin_call($app, $cookies, 'POST', '/admin/password', ['password' => PW, 'code' => $fresh(), 'newPassword' => 'ganz neues langes Passwort'], $csrf);
    same(200, $r->status, json_encode($r->body));
    same(401, call($app, 'GET', '/auth/me', [], [], '198.51.100.20', $otherDevice)->status, 'other device logged out');
    same(200, admin_call($app, $cookies, 'GET', '/auth/me')->status, 'this device stays');
    check(password_verify('ganz neues langes Passwort', $app->db()->value('SELECT password_hash FROM users')));
});
