<?php
declare(strict_types=1);

test('crypto: round trip, random IV, tamper and wrong key detected', function () {
    $c = new Crypto(Crypto::newKey());
    $box = $c->encrypt('JBSWY3DPEHPK3PXP');
    same('JBSWY3DPEHPK3PXP', $c->decrypt($box));
    check($box !== $c->encrypt('JBSWY3DPEHPK3PXP'), 'random IV');
    check(!str_contains($box, 'JBSWY3DP'), 'no plain text');
    $raw = base64_decode(substr($box, 3));
    $raw[30] = $raw[30] === 'a' ? 'b' : 'a';
    throws(RuntimeException::class, fn () => $c->decrypt('v1.' . base64_encode($raw)));
    throws(RuntimeException::class, fn () => (new Crypto(Crypto::newKey()))->decrypt($box));
    throws(RuntimeException::class, fn () => new Crypto('short'));
});

test('totp: RFC 6238 test vectors (SHA-1, 8 digits)', function () {
    $key = '12345678901234567890';
    foreach ([59 => '94287082', 1111111109 => '07081804', 1111111111 => '14050471', 1234567890 => '89005924', 2000000000 => '69279037', 20000000000 => '65353130'] as $t => $code) {
        same($code, Totp::hotp($key, intdiv($t, 30), 8), "T=$t");
    }
});

test('totp: base32 round trip and RFC 4648 vector', function () {
    same('MZXW6YTBOI', Totp::base32Encode('foobar'));
    same('foobar', Totp::base32Decode('MZXW6YTBOI======'));
    $raw = random_bytes(20);
    same($raw, Totp::base32Decode(Totp::base32Encode($raw)));
    same(32, strlen(Totp::newSecret()));
});

test('totp: ±1 step window, no replay, wrong codes refused', function () {
    $s = Totp::newSecret();
    $t = 1_800_000_000;
    $now = intdiv($t, 30);
    same($now, Totp::verify($s, Totp::code($s, $t), $t));
    same($now - 1, Totp::verify($s, Totp::code($s, $t - 30), $t));
    same($now + 1, Totp::verify($s, Totp::code($s, $t + 30), $t));
    same(null, Totp::verify($s, Totp::code($s, $t - 60), $t), 'too old');
    same(null, Totp::verify($s, Totp::code($s, $t), $t, $now), 'replay');
    same(null, Totp::verify($s, 'abcdef', $t));
    $code = Totp::code($s, $t);
    same($now, Totp::verify($s, substr($code, 0, 3) . ' ' . substr($code, 3), $t), 'space allowed');
    check(str_starts_with(Totp::uri($s, 'a@b.ch'), 'otpauth://totp/Horse%20%26%20Mind:a%40b.ch?secret=' . $s));
});

test('users: create, password rules, enrol, TOTP and single-use recovery codes', function () {
    $app = test_app();
    $users = new Users($app->db(), new Crypto($app->config['secret_key']));
    throws(HttpError::class, fn () => $users->create('a@horseandmind.ch', 'A', 'kurz'));
    $id = $users->create('Kim@HorseAndMind.ch', 'Kim', 'ein langes Passwort');
    throws(InvalidArgumentException::class, fn () => $users->create('kim@horseandmind.ch', 'Kim', 'ein langes Passwort'));
    $u = $users->byEmail('kim@horseandmind.ch');
    check(password_verify('ein langes Passwort', $u['password_hash']));
    check(!$users->hasTotp($u));
    $e = $users->enrol($id);
    same(10, count($e['codes']));
    check((bool) preg_match('/^[a-z2-7]{4}-[a-z2-7]{4}$/', $e['codes'][0]));
    $u = $users->byId($id);
    check($users->hasTotp($u));
    check(!str_contains($u['totp_secret'], $e['secret']), 'secret encrypted');
    check(!str_contains((string) $u['recovery_codes'], $e['codes'][0]), 'codes hashed');

    $t = 1_800_000_000;
    check($users->verifySecondFactor($u, Totp::code($e['secret'], $t), $t));
    check(!$users->verifySecondFactor($users->byId($id), Totp::code($e['secret'], $t), $t), 'same code twice');
    check($users->verifySecondFactor($users->byId($id), strtoupper($e['codes'][3]), $t), 'recovery code');
    check(!$users->verifySecondFactor($users->byId($id), $e['codes'][3], $t), 'recovery code used up');
    same(9, $users->remainingRecoveryCodes($users->byId($id)));
    check(!$users->verifySecondFactor($users->byId($id), 'zzzz-zzzz', $t));

    $users->reset2fa($id);
    check(!$users->hasTotp($users->byId($id)));
    check(!$users->verifySecondFactor($users->byId($id), $e['codes'][0], $t), 'old codes gone');
});
