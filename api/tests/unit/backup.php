<?php
declare(strict_types=1);

function backup_dir(): string
{
    $d = sys_get_temp_dir() . '/hm-backup-test-' . bin2hex(random_bytes(4));
    mkdir($d);
    return $d;
}

function rm_dir(string $d): void
{
    array_map('unlink', glob("$d/*") ?: []);
    rmdir($d);
}

test('backup → restore round trip keeps every row; file is encrypted', function () {
    $app = test_app();
    (new Offers($app->db()))->syncCamps(fixture_camps());
    call($app, 'POST', '/bookings/camp', camp_form());
    $app->db()->insert('notes', ['booking_id' => 1, 'contact_id' => 1, 'text' => 'Zahlung eingegangen – «danke»']);
    $crypto = new Crypto($app->config['secret_key']);
    $dir = backup_dir();
    $file = (new Backup($app->db(), $crypto))->create($dir);
    check((bool) preg_match('/hm-backup-\d{8}-\d{6}\.json\.gz\.enc$/', $file));
    same('0600', substr(sprintf('%o', fileperms($file)), -4));
    check(!str_contains((string) file_get_contents($file), 'Keller'), 'no plain text in the file');

    $before = [];
    foreach (Backup::TABLES as $t) {
        $before[$t] = $app->db()->all("SELECT * FROM $t ORDER BY 1");
    }
    $fresh = test_app();
    $counts = (new Backup($fresh->db(), $crypto))->restore($file);
    same(2, $counts['children']);
    foreach (Backup::TABLES as $t) {
        same($before[$t], $fresh->db()->all("SELECT * FROM $t ORDER BY 1"), $t);
    }
    // the restored database keeps working: new booking gets a new id
    same(201, call($fresh, 'POST', '/bookings/camp', camp_form(['email' => 'neu@example.ch']), [], '198.51.100.30')->status);
    same(2, (int) $fresh->db()->value('SELECT MAX(id) FROM bookings'));
    rm_dir($dir);
});

test('restore replaces existing data and refuses other keys and foreign files', function () {
    $app = test_app();
    call($app, 'POST', '/contact', ['firstName' => 'A', 'lastName' => 'B', 'email' => 'a@example.ch']);
    $dir = backup_dir();
    $file = (new Backup($app->db(), new Crypto($app->config['secret_key'])))->create($dir);
    $other = test_app();
    call($other, 'POST', '/contact', ['firstName' => 'X', 'lastName' => 'Y', 'email' => 'x@example.ch']);
    call($other, 'POST', '/contact', ['firstName' => 'Z', 'lastName' => 'Y', 'email' => 'z@example.ch']);
    (new Backup($other->db(), new Crypto($other->config['secret_key'])))->restore($file);
    same(['a@example.ch'], array_column($other->db()->all('SELECT email FROM contacts'), 'email'));
    throws(RuntimeException::class, fn () => (new Backup($other->db(), new Crypto(Crypto::newKey())))->restore($file));
    file_put_contents("$dir/junk.enc", 'v1.' . base64_encode(random_bytes(64)));
    throws(RuntimeException::class, fn () => (new Backup($other->db(), new Crypto($other->config['secret_key'])))->read("$dir/junk.enc"));
    rm_dir($dir);
});

test('prune deletes backups older than 30 days but keeps the newest 7', function () {
    $dir = backup_dir();
    $now = time();
    for ($i = 0; $i < 12; $i++) {
        $f = sprintf('%s/hm-backup-202701%02d-031700.json.gz.enc', $dir, $i + 1);
        touch($f, $now - (40 - $i) * 86400); // all older than 30 days
    }
    $deleted = (new Backup(test_app()->db(), new Crypto(Crypto::newKey())))->prune($dir, $now);
    same(5, count($deleted));
    same(7, count(glob("$dir/*.enc")));
    same('hm-backup-20270101-031700.json.gz.enc', end($deleted) ?: '', 'oldest deleted');
    rm_dir($dir);
});
