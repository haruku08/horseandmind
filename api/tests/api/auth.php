<?php
declare(strict_types=1);

const PW = 'ein langes Passwort';

/** App with one enrolled admin. Returns [app, userId, totpSecret, recoveryCodes]. */
function admin_app(string $email = 'kim@horseandmind.ch'): array
{
    $app = test_app();
    $users = new Users($app->db(), new Crypto($app->config['secret_key']));
    $id = $users->create($email, 'Kim', PW);
    $e = $users->enrol($id);
    $app->db()->update('users', $id, ['totp_last_step' => 0]); // app confirmed (as after the first code)
    return [$app, $id, $e['secret'], $e['codes']];
}

function cookie_of(Response $r): string
{
    preg_match('/hm_admin=([a-f0-9]*)/', $r->headers['Set-Cookie'] ?? '', $m);
    return $m[1] ?? '';
}

/** Full login; returns [cookies, csrf]. $step shifts the TOTP time so two logins in one test use different codes. */
function login(App $app, string $secret, string $email = 'kim@horseandmind.ch', int $step = 0, string $ip = '203.0.113.7'): array
{
    $r1 = call($app, 'POST', '/auth/login', ['email' => $email, 'password' => PW], [], $ip);
    same(200, $r1->status, 'login: ' . json_encode($r1->body));
    $r2 = call($app, 'POST', '/auth/totp', ['code' => Totp::code($secret, time() + 30 * $step)], [], $ip, ['hm_admin' => cookie_of($r1)]);
    same(200, $r2->status, 'totp: ' . json_encode($r2->body));
    return [['hm_admin' => cookie_of($r2)], $r2->body['csrf']];
}

test('login with password then TOTP gives a session', function () {
    [$app, , $secret] = admin_app();
    $r1 = call($app, 'POST', '/auth/login', ['email' => 'Kim@HorseAndMind.ch', 'password' => PW]);
    same(['needsTotp' => true], $r1->body);
    $cookie = $r1->headers['Set-Cookie'];
    check(str_contains($cookie, 'HttpOnly') && str_contains($cookie, 'SameSite=Strict') && str_contains($cookie, 'Secure') && str_contains($cookie, 'Path=/api'), $cookie);
    same(401, call($app, 'GET', '/auth/me', [], [], '203.0.113.7', ['hm_admin' => cookie_of($r1)])->status, 'half-logged-in is not logged in');

    [$cookies, $csrf] = login($app, $secret, step: 1);
    $me = call($app, 'GET', '/auth/me', [], [], '203.0.113.7', $cookies);
    same(200, $me->status);
    same('kim@horseandmind.ch', $me->body['user']['email']);
    same($csrf, $me->body['csrf']);
    same(10, $me->body['recoveryCodesLeft']);
    check($app->db()->value('SELECT last_login_at FROM users') !== null);
    check(!str_contains(json_encode($app->db()->all('SELECT * FROM sessions')), $cookies['hm_admin']), 'token stored hashed');
});

test('wrong password and unknown email give the same answer', function () {
    [$app] = admin_app();
    $a = call($app, 'POST', '/auth/login', ['email' => 'kim@horseandmind.ch', 'password' => 'falsch falsch']);
    $b = call($app, 'POST', '/auth/login', ['email' => 'nobody@horseandmind.ch', 'password' => PW], [], '198.51.100.3');
    same(401, $a->status);
    same($a->body, $b->body);
    check(!isset($a->headers['Set-Cookie']));
});

test('wrong code is refused; recovery code works once', function () {
    [$app, , $secret, $codes] = admin_app();
    $r1 = call($app, 'POST', '/auth/login', ['email' => 'kim@horseandmind.ch', 'password' => PW]);
    $c = ['hm_admin' => cookie_of($r1)];
    same(401, call($app, 'POST', '/auth/totp', ['code' => '000000'], [], '203.0.113.7', $c)->status);
    same(200, call($app, 'POST', '/auth/totp', ['code' => $codes[0]], [], '203.0.113.7', $c)->status);
    $r1 = call($app, 'POST', '/auth/login', ['email' => 'kim@horseandmind.ch', 'password' => PW]);
    same(401, call($app, 'POST', '/auth/totp', ['code' => $codes[0]], [], '203.0.113.7', ['hm_admin' => cookie_of($r1)])->status, 'used up');
});

test('5 wrong passwords lock the account for 15 minutes (even with the right password)', function () {
    [$app] = admin_app();
    for ($i = 0; $i < 5; $i++) {
        call($app, 'POST', '/auth/login', ['email' => 'kim@horseandmind.ch', 'password' => 'falsch falsch'], [], "198.51.100.$i");
    }
    $r = call($app, 'POST', '/auth/login', ['email' => 'kim@horseandmind.ch', 'password' => PW], [], '198.51.100.99');
    same(429, $r->status);
    same('Zu viele Fehlversuche. Bitte warte 15 Minuten.', $r->body['error']);
    same(1, (int) $app->db()->value("SELECT COUNT(*) FROM audit_log WHERE action = 'user.locked'"));
});

test('one person\'s typos on a shared connection don\'t lock the others; 20 failures block the IP', function () {
    [$app] = admin_app();
    $users = new Users($app->db(), new Crypto($app->config['secret_key']));
    $users->create('manuela@horseandmind.ch', 'Manuela', 'noch ein langes Passwort');
    for ($i = 0; $i < 5; $i++) {
        call($app, 'POST', '/auth/login', ['email' => 'manuela@horseandmind.ch', 'password' => 'falsch falsch']);
    }
    same(429, call($app, 'POST', '/auth/login', ['email' => 'manuela@horseandmind.ch', 'password' => 'noch ein langes Passwort'])->status, 'her account is locked');
    same(200, call($app, 'POST', '/auth/login', ['email' => 'kim@horseandmind.ch', 'password' => PW])->status, 'same Wi-Fi, other account still works');
    for ($i = 0; $i < 15; $i++) {
        call($app, 'POST', '/auth/login', ['email' => "x$i@horseandmind.ch", 'password' => 'falsch falsch']);
    }
    same(429, call($app, 'POST', '/auth/login', ['email' => 'kim@horseandmind.ch', 'password' => PW])->status, '20 failures: IP blocked');
    same(200, call($app, 'POST', '/auth/login', ['email' => 'kim@horseandmind.ch', 'password' => PW], [], '198.51.100.50')->status);
});

test('pending login expires after 10 minutes; sessions expire when idle or old', function () {
    [$app, , $secret] = admin_app();
    $db = $app->db();
    $r1 = call($app, 'POST', '/auth/login', ['email' => 'kim@horseandmind.ch', 'password' => PW]);
    $db->run('UPDATE sessions SET created_at = ?', [gmdate('Y-m-d\TH:i:s\Z', time() - 601)]);
    same(401, call($app, 'POST', '/auth/totp', ['code' => Totp::code($secret, time())], [], '203.0.113.7', ['hm_admin' => cookie_of($r1)])->status);

    [$cookies] = login($app, $secret, step: 1);
    $db->run("UPDATE sessions SET last_seen_at = ? WHERE stage = 'full'", [gmdate('Y-m-d\TH:i:s\Z', time() - 8 * 3600 - 1)]);
    same(401, call($app, 'GET', '/auth/me', [], [], '203.0.113.7', $cookies)->status, 'idle 8 h');
});

test('logout ends the session', function () {
    [$app, , $secret] = admin_app();
    [$cookies] = login($app, $secret);
    $r = call($app, 'POST', '/auth/logout', [], [], '203.0.113.7', $cookies);
    check(str_contains($r->headers['Set-Cookie'], 'Max-Age=0'));
    same(401, call($app, 'GET', '/auth/me', [], [], '203.0.113.7', $cookies)->status);
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM sessions'));
});

test('an unconfirmed app entry is shown again at the next login until a code confirms it', function () {
    [$app, $id] = admin_app();
    $app->db()->update('users', $id, ['totp_last_step' => -1]); // setup broken off before the first code
    $r1 = call($app, 'POST', '/auth/login', ['email' => 'kim@horseandmind.ch', 'password' => PW], [], '203.0.113.7');
    check(isset($r1->body['setup']['secret']), 'never-confirmed account gets the setup');
    $r2 = call($app, 'POST', '/auth/login', ['email' => 'kim@horseandmind.ch', 'password' => PW], [], '203.0.113.7');
    $setup = $r2->body['setup'] ?? null;
    check($setup !== null && $setup['secret'] !== $r1->body['setup']['secret'], 'broken-off setup: new key on the next login');
    same(200, call($app, 'POST', '/auth/totp', ['code' => Totp::code($setup['secret'], time())], [], '203.0.113.7', ['hm_admin' => cookie_of($r2)])->status);
    $r3 = call($app, 'POST', '/auth/login', ['email' => 'kim@horseandmind.ch', 'password' => PW], [], '203.0.113.7');
    check(!isset($r3->body['setup']), 'confirmed: no new key');
});

test('after a 2FA reset the next login sets up a new app entry', function () {
    [$app, $id, $oldSecret] = admin_app();
    (new Users($app->db(), new Crypto($app->config['secret_key'])))->reset2fa($id);
    $r1 = call($app, 'POST', '/auth/login', ['email' => 'kim@horseandmind.ch', 'password' => PW]);
    same(200, $r1->status);
    $setup = $r1->body['setup'];
    check($setup['secret'] !== $oldSecret && str_starts_with($setup['uri'], 'otpauth://') && count($setup['recoveryCodes']) === 10);
    $c = ['hm_admin' => cookie_of($r1)];
    same(401, call($app, 'POST', '/auth/totp', ['code' => Totp::code($oldSecret, time())], [], '203.0.113.7', $c)->status, 'old app entry useless');
    same(200, call($app, 'POST', '/auth/totp', ['code' => Totp::code($setup['secret'], time())], [], '203.0.113.7', $c)->status);
});

test('public routes still work without secret_key in the config', function () {
    $app = test_app(['secret_key' => null]);
    same(200, call($app, 'GET', '/offers')->status);
});
