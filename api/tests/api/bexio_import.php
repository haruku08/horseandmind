<?php
declare(strict_types=1);

// bexio address import: compare with the CRM, add only the missing people (made-up test data).

/** admin_ready() + a few CRM contacts + import/backup folders. Returns [app, cookies, csrf, importDir]. */
function bexio_ready(bool $backup = true): array
{
    [$app, $cookies, $csrf] = admin_ready();
    $import = sys_get_temp_dir() . '/hm-bexio-' . bin2hex(random_bytes(3));
    mkdir($import);
    mkdir($import . '-bk');
    if ($backup) {
        touch($import . '-bk/hm-backup-test.json.gz.enc');
    }
    $app2 = new App(array_replace_recursive($app->config, ['import_dir' => $import, 'backup_dir' => $import . '-bk']));
    (fn () => $this->db = $app->db())->call($app2);
    $db = $app2->db();
    $now = Db::now();
    $db->insert('contacts', ['first_name' => 'Anna', 'last_name' => 'Elternteil', 'email' => 'camp@example.ch', 'created_at' => $now, 'updated_at' => $now], false);
    $db->insert('contacts', ['first_name' => 'Zoe', 'last_name' => 'Zoho', 'email' => 'zoe.alt@example.ch', 'zoho_id' => 'zcrm_1234567890123', 'created_at' => $now, 'updated_at' => $now], false);
    $db->insert('contacts', ['first_name' => 'Mia', 'last_name' => 'Muster', 'email' => 'mia@example.ch', 'created_at' => $now, 'updated_at' => $now], false);
    return [$app2, $cookies, $csrf, $import];
}

function bexio_upload(App $app, array $cookies, string $csrf, string $file, string $type): Response
{
    return $app->handle(new Request('POST', '/admin/import/bexio/upload', [], [], ['x-csrf-token' => $csrf, 'content-type' => $type], '203.0.113.7', $cookies, (string) file_get_contents($file)));
}

test('bexio phone numbers: leading 0 lost in Excel', function () {
    same('+41 76 558 62 61', BexioImport::phone('765586261'));
    same('+41 79 111 22 33', BexioImport::phone('079 111 22 33'));
    same('+41 79 000 00 00', BexioImport::phone('+41 79 000 00 00'));
    same('+49 171 1234567', BexioImport::phone('+49 171 1234567'));
    same('+41 79 543 23 61', BexioImport::phone('41795432361'));
    same('+41 41 234 56 78', BexioImport::phone('412345678'));
    same('0796161689 vater 0795883548', BexioImport::phone('0796161689 vater 0795883548'));
    same('', BexioImport::phone(''));
});

test('upload checks the file is a bexio export; CSV and Excel give the same rows', function () {
    [$app, $cookies, $csrf, $import] = bexio_ready();
    $fx = dirname(__DIR__) . '/fixtures/bexio';
    same(401, call($app, 'GET', '/admin/import/bexio')->status);
    same(null, admin_call($app, $cookies, 'GET', '/admin/import/bexio')->body['file']);
    $bad = $app->handle(new Request('POST', '/admin/import/bexio/upload', [], [], ['x-csrf-token' => $csrf], '203.0.113.7', $cookies, "a,b\n1,2\n"));
    same(400, $bad->status);
    $r = bexio_upload($app, $cookies, $csrf, "$fx/bexio_adressen.csv", 'text/csv');
    same(200, $r->status, json_encode($r->body));
    same(['bexio_upload.csv', 9], [$r->body['file']['name'], $r->body['file']['rows']]);
    $csvRows = BexioImport::rows("$import/bexio_upload.csv");
    $r = bexio_upload($app, $cookies, $csrf, "$fx/bexio_adressen.xlsx", 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    same(200, $r->status, json_encode($r->body));
    same(['bexio_upload.xlsx'], array_map('basename', glob("$import/bexio_*")), 'older upload replaced');
    $xlsxRows = BexioImport::rows("$import/bexio_upload.xlsx");
    same($csvRows, $xlsxRows);
});

test('dry run compares with the CRM and changes nothing', function () {
    [$app, $cookies, $csrf, $import] = bexio_ready();
    copy(dirname(__DIR__) . '/fixtures/bexio/bexio_adressen.xlsx', "$import/bexio_upload.xlsx");
    $before = (int) $app->db()->value('SELECT COUNT(*) FROM contacts');
    $r = admin_call($app, $cookies, 'POST', '/admin/import/bexio', ['mode' => 'dry'], $csrf);
    same(200, $r->status, json_encode($r->body));
    $rep = $r->body;
    same(['new' => 2, 'inCrm' => 1, 'alreadyLinked' => 0, 'duplicateInFile' => 1, 'filled' => 1, 'notes' => 1, 'check' => 2, 'noEmail' => 1, 'companies' => 2], $rep['counts']);
    same(['Lena Partner', 'Neue Kundin'], array_column($rep['new'], 'name'));
    same(['Lieferanten' => 1, 'ohne Kategorie' => 1], $rep['companies']);
    same(['Mia Muster', 'Zoe Zoho'], array_column($rep['check'], 'name'));
    check(str_contains($rep['check'][1]['what'], 'zoe.alt@example.ch'), 'Zoho number → CRM e-mail shown');
    same('Ohne Mail', $rep['noEmail'][0]['name']);
    same($before, (int) $app->db()->value('SELECT COUNT(*) FROM contacts'));
    check(is_file("$import/bexio_upload.xlsx"), 'file kept after a dry run');
});

test('import adds the missing people once; second run adds nothing', function () {
    [$app, $cookies, $csrf, $import] = bexio_ready();
    copy(dirname(__DIR__) . '/fixtures/bexio/bexio_adressen.csv', "$import/bexio_upload.csv");
    $db = $app->db();
    $before = (int) $db->value('SELECT COUNT(*) FROM contacts');
    $r = admin_call($app, $cookies, 'POST', '/admin/import/bexio', ['mode' => 'run'], $csrf);
    same(200, $r->status, json_encode($r->body));
    same($before + 2, (int) $db->value('SELECT COUNT(*) FROM contacts'));
    $neu = $db->one('SELECT * FROM contacts WHERE email = ?', ['neue.kundin@example.ch']);
    same(['Neue', 'Kundin', '+41 76 558 62 61', 'Florastr. 8', '8355', 'Aadorf', 'bexio', '101'],
        [$neu['first_name'], $neu['last_name'], $neu['phone'], $neu['street'], $neu['zip'], $neu['city'], $neu['source'], $neu['bexio_contact_id']]);
    $camp = $db->one('SELECT * FROM contacts WHERE email = ?', ['camp@example.ch']);
    same(['+41 79 000 00 00', '', '103'], [$camp['phone'], $camp['street'], $camp['bexio_contact_id']], 'empty phone filled, «unbekannt» not taken');
    same('Aus bexio: Kennt den Stall', $db->value('SELECT n.text FROM notes n JOIN contacts c ON c.id = n.contact_id WHERE c.email = ?', ['lena@example.ch']));
    same(null, $db->value('SELECT id FROM contacts WHERE email = ?', ['info@coop.example']), 'companies not taken over');
    same([], glob("$import/bexio_*"), 'file deleted after the import');
    copy(dirname(__DIR__) . '/fixtures/bexio/bexio_adressen.csv', "$import/bexio_upload.csv");
    $again = admin_call($app, $cookies, 'POST', '/admin/import/bexio', ['mode' => 'run'], $csrf)->body;
    same([0, 3], [$again['counts']['new'], $again['counts']['alreadyLinked']], 'Neue Kundin (twice in the file) and Lena + Anna linked');
    same($before + 2, (int) $db->value('SELECT COUNT(*) FROM contacts'));
});

test('import needs a recent backup', function () {
    [$app, $cookies, $csrf, $import] = bexio_ready(false);
    copy(dirname(__DIR__) . '/fixtures/bexio/bexio_adressen.csv', "$import/bexio_upload.csv");
    same(409, admin_call($app, $cookies, 'POST', '/admin/import/bexio', ['mode' => 'run'], $csrf)->status);
    same(200, admin_call($app, $cookies, 'POST', '/admin/import/bexio', ['mode' => 'dry'], $csrf)->status);
});
