<?php
declare(strict_types=1);

// Konto → Zugänge: invite people by e-mail; the invitee sets password + 2FA with the link (no setup_code needed).

/** admin_ready() + the same database with mail configured. Returns [app with mail, cookies, csrf, transport]. */
function invite_ready(): array
{
    [$app, $cookies, $csrf] = admin_ready();
    $t = new ArrayTransport();
    $mail = new App(array_replace_recursive($app->config, ['ip_salt' => 'salt', 'mail' => ['from' => ['email' => 'm@example.ch', 'name' => 'Horse & Mind'], 'transport' => $t]]));
    (fn () => $this->db = $app->db())->call($mail);
    return [$mail, $cookies, $csrf, $t];
}

function invite_token(ArrayTransport $t): string
{
    preg_match('/#invite=([A-Za-z0-9_-]+)/', mail_text(end($t->sent)['body']), $m);
    return $m[1] ?? '';
}

test('inviting needs a login and the CSRF header', function () {
    [$app, $cookies] = invite_ready();
    same(401, call($app, 'POST', '/admin/invitations', ['name' => 'Manuela', 'email' => 'm2@example.ch'])->status);
    same(403, admin_call($app, $cookies, 'POST', '/admin/invitations', ['name' => 'Manuela', 'email' => 'm2@example.ch'])->status);
});

test('invite by e-mail: mail with a one-time link, pending in the snapshot, token stored only as hash', function () {
    [$app, $cookies, $csrf, $t] = invite_ready();
    same(400, admin_call($app, $cookies, 'POST', '/admin/invitations', ['name' => 'X', 'email' => 'kaputt'], $csrf)->status);
    same(409, admin_call($app, $cookies, 'POST', '/admin/invitations', ['name' => 'Kim', 'email' => 'kim@horseandmind.ch'], $csrf)->status, 'already has access');
    $r = admin_call($app, $cookies, 'POST', '/admin/invitations', ['name' => 'Manuela Pattynama', 'email' => 'Manuela@Example.ch'], $csrf);
    same(201, $r->status, json_encode($r->body));
    same(true, $r->body['sent']);
    check(!isset($r->body['link']), 'link only shown when the mail could not be sent');
    $m = end($t->sent);
    check(str_contains($m['to'], 'manuela@example.ch'));
    same('Einladung ins Horse & Mind CRM', mb_decode_mimeheader($m['subject']));
    $text = mail_text($m['body']);
    check(str_contains($text, 'Hi Manuela,') && str_contains($text, 'Kim lädt dich ins Horse & Mind CRM ein'), $text);
    $token = invite_token($t);
    check(strlen($token) >= 40);
    check(!str_contains(json_encode($app->db()->all('SELECT * FROM invitations')), $token), 'token never stored in clear');
    $pending = admin_call($app, $cookies, 'GET', '/admin/data')->body['invitations'];
    same([['manuela@example.ch', 'Manuela Pattynama', false]], array_map(fn ($i) => [$i['email'], $i['name'], $i['expired']], $pending));
    check(!str_contains(json_encode($pending), $token));
    check(!str_contains(json_encode($app->db()->all('SELECT * FROM mail_outbox')), $token), 'invitation link never lands in the outbox');
});

test('the invitee sets up the account with the link – no setup_code, no admin cap – and can log in', function () {
    [$app, $cookies, $csrf, $t] = invite_ready();
    admin_call($app, $cookies, 'POST', '/admin/invitations', ['name' => 'Manuela Pattynama', 'email' => 'manuela@example.ch'], $csrf);
    $token = invite_token($t);
    // the cap from the setup code (2 admins) does not apply to invitations
    (new Users($app->db(), new Crypto($app->config['secret_key'])))->create('zweite@example.ch', 'Zweite', 'ein langes Passwort');
    same(['email' => 'manuela@example.ch', 'name' => 'Manuela Pattynama'], call($app, 'POST', '/_setup/invite', ['inviteToken' => $token])->body);
    $r = call($app, 'POST', '/_setup/admin', ['inviteToken' => $token, 'email' => 'boese@example.ch', 'name' => 'Manuela', 'password' => 'mein sehr langes Passwort']);
    same(201, $r->status, json_encode($r->body));
    same('manuela@example.ch', $app->db()->value('SELECT email FROM users ORDER BY id DESC LIMIT 1'), 'e-mail comes from the invitation, not the form');
    same(201, call($app, 'POST', '/_setup/admin', ['inviteToken' => $token, 'name' => 'Manuela', 'password' => 'mein sehr langes Passwort'])->status, 'same link may re-key before confirming');
    $secret = $app->db()->value('SELECT totp_secret FROM users WHERE email = ?', ['manuela@example.ch']);
    $plain = (new Crypto($app->config['secret_key']))->decrypt($secret);
    same(200, call($app, 'POST', '/_setup/confirm', ['inviteToken' => $token, 'password' => 'mein sehr langes Passwort', 'code' => Totp::code($plain, time())])->status);
    same([], admin_call($app, $cookies, 'GET', '/admin/data')->body['invitations'], 'accepted → no longer pending');
    $l1 = call($app, 'POST', '/auth/login', ['email' => 'manuela@example.ch', 'password' => 'mein sehr langes Passwort'], [], '203.0.113.90');
    same(['needsTotp' => true], $l1->body);
    // an hour later the link is dead
    $app->db()->run("UPDATE invitations SET accepted_at = '2020-01-01T00:00:00Z'");
    same(410, call($app, 'POST', '/_setup/invite', ['inviteToken' => $token])->status);
});

test('expired, withdrawn and replaced links stop working; resend gives a new one', function () {
    [$app, $cookies, $csrf, $t] = invite_ready();
    admin_call($app, $cookies, 'POST', '/admin/invitations', ['name' => 'Lena', 'email' => 'lena@example.ch'], $csrf);
    $first = invite_token($t);
    same(200, admin_call($app, $cookies, 'POST', '/admin/invitations/i_1/resend', [], $csrf)->status);
    $second = invite_token($t);
    check($first !== $second);
    same(410, call($app, 'POST', '/_setup/invite', ['inviteToken' => $first])->status, 'old link replaced');
    same(200, call($app, 'POST', '/_setup/invite', ['inviteToken' => $second])->status);
    $app->db()->run("UPDATE invitations SET expires_at = '2020-01-01T00:00:00Z'");
    same(410, call($app, 'POST', '/_setup/invite', ['inviteToken' => $second])->status, 'expired');
    same(true, admin_call($app, $cookies, 'GET', '/admin/data')->body['invitations'][0]['expired']);
    same(200, admin_call($app, $cookies, 'DELETE', '/admin/invitations/i_1', [], $csrf)->status);
    same(404, admin_call($app, $cookies, 'DELETE', '/admin/invitations/i_1', [], $csrf)->status);
    same([], admin_call($app, $cookies, 'GET', '/admin/data')->body['invitations']);
    same(410, call($app, 'POST', '/_setup/invite', ['inviteToken' => 'erfunden-erfunden-erfunden-erfunden-1234'])->status);
    same(['invitation.create', 'invitation.resend', 'invitation.revoke'], array_column($app->db()->all("SELECT action FROM audit_log WHERE entity = 'invitation' ORDER BY id"), 'action'));
});

test('without mail the admin gets the link to pass on; inviting again replaces the open invitation', function () {
    [$app, $cookies, $csrf] = admin_ready();
    $r = admin_call($app, $cookies, 'POST', '/admin/invitations', ['name' => 'Lena', 'email' => 'lena@example.ch'], $csrf);
    same(false, $r->body['sent']);
    check(str_contains($r->body['link'], '/api/setup.html#invite='));
    admin_call($app, $cookies, 'POST', '/admin/invitations', ['name' => 'Lena B.', 'email' => 'lena@example.ch'], $csrf);
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM invitations WHERE revoked_at IS NULL'));
});
