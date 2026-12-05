<?php
declare(strict_types=1);

const SETUP_CODE = 'setup-code-0123456789abcdef0123456789';
const SETUP_PW = 'ein sehr langes Passwort';

function setup_app(array $config = []): App
{
    return test_app(['setup_code' => SETUP_CODE, 'ip_salt' => 'salt'] + $config);
}

function setup_admin(App $app, array $override = [], string $ip = '203.0.113.7'): Response
{
    return call($app, 'POST', '/_setup/admin', $override + [
        'setupCode' => SETUP_CODE, 'email' => 'Erste@Example.ch', 'name' => 'Erste Admin', 'password' => SETUP_PW,
    ], [], $ip);
}

test('setup is invisible without a (long enough) setup_code or with a wrong code', function () {
    same(404, call(test_app(), 'POST', '/_setup/admin', ['setupCode' => ''])->status, 'no setup_code configured');
    same(404, setup_admin(test_app(['setup_code' => 'short']), ['setupCode' => 'short'])->status, 'weak code disables it');
    $app = setup_app();
    $r = setup_admin($app, ['setupCode' => 'wrong']);
    same(404, $r->status);
    same('Unbekannte Anfrage.', $r->body['error']);
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM users'));
});

test('setup creates an admin with 2FA that can log in', function () {
    $app = setup_app();
    $r = setup_admin($app);
    same(201, $r->status, json_encode($r->body));
    same(10, count($r->body['recoveryCodes']));
    check(str_starts_with($r->body['uri'], 'otpauth://totp/'));
    $user = $app->db()->one('SELECT * FROM users');
    same('erste@example.ch', $user['email']);
    check($user['totp_secret'] !== $r->body['secret'], 'secret stored encrypted');
    same(1, (int) $app->db()->value("SELECT COUNT(*) FROM audit_log WHERE action = 'user.create'"));

    $c = call($app, 'POST', '/_setup/confirm', ['setupCode' => SETUP_CODE, 'email' => 'erste@example.ch', 'password' => SETUP_PW, 'code' => Totp::code($r->body['secret'], time())]);
    same(200, $c->status, json_encode($c->body));

    // normal login works with the same app, next 30-second step
    $l1 = call($app, 'POST', '/auth/login', ['email' => 'erste@example.ch', 'password' => SETUP_PW]);
    same(['needsTotp' => true], $l1->body);
    preg_match('/hm_admin=([a-f0-9]*)/', $l1->headers['Set-Cookie'], $m);
    $l2 = call($app, 'POST', '/auth/totp', ['code' => Totp::code($r->body['secret'], time() + 30)], [], '203.0.113.7', ['hm_admin' => $m[1]]);
    same(200, $l2->status, json_encode($l2->body));
});

test('setup validates input and stops after the configured number of admins', function () {
    $app = setup_app();
    same(400, setup_admin($app, ['email' => 'kein-mail'])->status);
    same(400, setup_admin($app, ['name' => ''])->status);
    same(400, setup_admin($app, ['password' => 'zu kurz'])->status);
    same(201, setup_admin($app)->status);
    same(201, setup_admin($app, ['email' => 'zweite@example.ch'], '203.0.113.8')->status);
    $r = setup_admin($app, ['email' => 'dritte@example.ch'], '203.0.113.9');
    same(403, $r->status);
    same(2, (int) $app->db()->value('SELECT COUNT(*) FROM users'));
});

test('a never-confirmed account can get a new key with its password, a confirmed one cannot', function () {
    $app = setup_app();
    $first = setup_admin($app)->body;
    same(409, setup_admin($app, ['password' => 'ein anderes langes Passwort'])->status, 'wrong password');
    $again = setup_admin($app);
    same(201, $again->status);
    check($again->body['secret'] !== $first['secret'], 'new key');
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM users'));
    // old key no longer works, new one does
    $confirm = fn (string $secret) => call($app, 'POST', '/_setup/confirm', ['setupCode' => SETUP_CODE, 'email' => 'erste@example.ch', 'password' => SETUP_PW, 'code' => Totp::code($secret, time())]);
    same(400, $confirm($first['secret'])->status);
    same(200, $confirm($again->body['secret'])->status);
    same(409, setup_admin($app)->status, 'confirmed → no re-key over the setup page');
});

test('confirm needs the right password and a 6-digit app code (no recovery code)', function () {
    $app = setup_app();
    $r = setup_admin($app)->body;
    $base = ['setupCode' => SETUP_CODE, 'email' => 'erste@example.ch', 'password' => SETUP_PW];
    same(400, call($app, 'POST', '/_setup/confirm', ['password' => 'falsch falsch falsch', 'code' => Totp::code($r['secret'], time())] + $base)->status);
    same(400, call($app, 'POST', '/_setup/confirm', ['code' => $r['recoveryCodes'][0]] + $base)->status);
    same(400, call($app, 'POST', '/_setup/confirm', ['code' => '000000'] + $base)->status);
});

test('setup attempts are rate-limited per IP, wrong codes included', function () {
    $app = setup_app();
    for ($i = 0; $i < Setup::ATTEMPTS; $i++) {
        same(404, setup_admin($app, ['setupCode' => "falsch-$i"], '198.51.100.40')->status);
    }
    same(429, setup_admin($app, [], '198.51.100.40')->status, 'even with the right code');
    same(201, setup_admin($app, [], '198.51.100.41')->status, 'other IP unaffected');
});
