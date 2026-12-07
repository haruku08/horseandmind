<?php
declare(strict_types=1);

// «Passwort vergessen?» on the CRM login: link by e-mail + code from the authenticator app.

/** App with one admin (kim@horseandmind.ch, app confirmed) and mail into an array. Returns [app, transport, secret, codes, userId]. */
function reset_app(): array
{
    $t = new ArrayTransport();
    $app = test_app(['ip_salt' => 'salt', 'mail' => ['from' => ['email' => 'm@example.ch', 'name' => 'Horse & Mind'], 'transport' => $t]]);
    $users = new Users($app->db(), new Crypto($app->config['secret_key']));
    $id = $users->create('kim@horseandmind.ch', 'Kim Muster', PW);
    $e = $users->enrol($id);
    $app->db()->update('users', $id, ['totp_last_step' => 0]);
    return [$app, $t, $e['secret'], $e['codes'], $id];
}

function reset_token(ArrayTransport $t): string
{
    preg_match('/#passwort=([A-Za-z0-9_-]+)/', mail_text(end($t->sent)['body']), $m);
    return $m[1] ?? '';
}

test('reset request: same answer for unknown addresses, mail with a one-time link for a real account', function () {
    [$app, $t] = reset_app();
    same(400, call($app, 'POST', '/auth/password-reset', ['email' => 'kaputt'])->status);
    $unknown = call($app, 'POST', '/auth/password-reset', ['email' => 'niemand@example.ch']);
    same(200, $unknown->status);
    same(0, count($t->sent));
    $r = call($app, 'POST', '/auth/password-reset', ['email' => 'Kim@HorseAndMind.ch'], [], '203.0.113.8');
    same($unknown->body, $r->body, 'no hint whether the account exists');
    same(1, count($t->sent));
    same('Neues Passwort fürs Horse & Mind CRM', mb_decode_mimeheader(end($t->sent)['subject']));
    check(str_contains(mail_text(end($t->sent)['body']), 'Hi Kim,'));
    $token = reset_token($t);
    check(strlen($token) >= 40);
    check(!str_contains(json_encode($app->db()->all('SELECT * FROM password_resets')), $token), 'token stored only as hash');
    call($app, 'POST', '/auth/password-reset', ['email' => 'kim@horseandmind.ch'], [], '203.0.113.9');
    same(1, count($t->sent), 'at most one mail every 2 minutes');
});

test('reset needs the code from the app; then the new password works, the old one not, sessions are ended', function () {
    [$app, $t, $secret, $codes] = reset_app();
    [$cookies] = login($app, $secret);
    call($app, 'POST', '/auth/password-reset', ['email' => 'kim@horseandmind.ch']);
    $token = reset_token($t);
    $new = 'ein ganz neues Passwort';
    same(400, call($app, 'POST', '/auth/password-reset/confirm', ['token' => $token, 'password' => 'kurz', 'code' => Totp::code($secret, time() + 30)])->status, 'too short');
    same(400, call($app, 'POST', '/auth/password-reset/confirm', ['token' => $token, 'password' => $new, 'code' => '000000'])->status, 'wrong code');
    same(410, call($app, 'POST', '/auth/password-reset/confirm', ['token' => 'falsch', 'password' => $new, 'code' => Totp::code($secret, time() + 30)])->status);
    $r = call($app, 'POST', '/auth/password-reset/confirm', ['token' => $token, 'password' => $new, 'code' => Totp::code($secret, time() + 30)]);
    same(200, $r->status, json_encode($r->body));
    same('kim@horseandmind.ch', $r->body['email']);
    same(401, call($app, 'GET', '/auth/me', [], [], '203.0.113.7', $cookies)->status, 'old sessions ended');
    same(401, call($app, 'POST', '/auth/login', ['email' => 'kim@horseandmind.ch', 'password' => PW])->status, 'old password gone');
    same(200, call($app, 'POST', '/auth/login', ['email' => 'kim@horseandmind.ch', 'password' => $new])->status);
    same(410, call($app, 'POST', '/auth/password-reset/confirm', ['token' => $token, 'password' => $new, 'code' => $codes[0]])->status, 'link works once');
});

test('a recovery code also confirms; expired links and accounts without 2FA are refused', function () {
    [$app, $t, $secret, $codes, $id] = reset_app();
    call($app, 'POST', '/auth/password-reset', ['email' => 'kim@horseandmind.ch']);
    $token = reset_token($t);
    $app->db()->run('UPDATE password_resets SET expires_at = ?', [gmdate('Y-m-d\TH:i:s\Z', time() - 1)]);
    same(410, call($app, 'POST', '/auth/password-reset/confirm', ['token' => $token, 'password' => 'ein ganz neues Passwort', 'code' => $codes[0]])->status, 'expired');
    $app->db()->run('UPDATE password_resets SET expires_at = ?, created_at = ?', [gmdate('Y-m-d\TH:i:s\Z', time() + 600), '2000-01-01T00:00:00Z']);
    same(200, call($app, 'POST', '/auth/password-reset/confirm', ['token' => $token, 'password' => 'ein ganz neues Passwort', 'code' => $codes[0]])->status, 'recovery code');

    call($app, 'POST', '/auth/password-reset', ['email' => 'kim@horseandmind.ch'], [], '203.0.113.8');
    $token2 = reset_token($t);
    check($token2 !== $token);
    (new Users($app->db(), new Crypto($app->config['secret_key'])))->reset2fa($id);
    same(409, call($app, 'POST', '/auth/password-reset/confirm', ['token' => $token2, 'password' => 'noch ein neues Passwort', 'code' => '123456'])->status, 'e-mail alone is not enough');
});

test('reset requests are rate-limited per IP', function () {
    [$app] = reset_app();
    for ($i = 0; $i < 5; $i++) {
        same(200, call($app, 'POST', '/auth/password-reset', ['email' => "x$i@example.ch"], [], '198.51.100.1')->status);
    }
    same(429, call($app, 'POST', '/auth/password-reset', ['email' => 'x9@example.ch'], [], '198.51.100.1')->status);
});
