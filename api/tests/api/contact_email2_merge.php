<?php
declare(strict_types=1);

// Second e-mail address per contact + merging a duplicate contact (owner, 9 Dec 2026).

function two_contacts(App $app): array
{
    $db = $app->db();
    $now = Db::now();
    $keep = $db->insert('contacts', ['first_name' => 'Tabea', 'last_name' => 'Test', 'email' => 'tabea@example.ch', 'phone' => '', 'created_at' => '2026-12-05T11:42:18Z', 'updated_at' => $now], false);
    $dup = $db->insert('contacts', ['first_name' => 'Tabea', 'last_name' => 'Test', 'email' => 'tabea@example.net', 'phone' => '+41 76 517 07 37', 'zoho_id' => 'zcrm_2', 'created_at' => '2026-12-05T11:43:21Z', 'updated_at' => $now], false);
    $kKeep = $db->insert('children', ['contact_id' => $keep, 'name' => 'Juna', 'created_at' => $now, 'updated_at' => $now], false);
    $kDup = $db->insert('children', ['contact_id' => $dup, 'name' => 'juna', 'birth_year' => 2022, 'created_at' => $now, 'updated_at' => $now], false);
    $kOther = $db->insert('children', ['contact_id' => $dup, 'name' => 'Lio', 'created_at' => $now, 'updated_at' => $now], false);
    $b = $db->insert('bookings', ['contact_id' => $dup, 'kind' => 'camp', 'status' => 'abgeschlossen', 'source' => 'zoho', 'created_at' => $now, 'updated_at' => $now], false);
    $db->insert('booking_children', ['booking_id' => $b, 'child_id' => $kDup], false);
    $db->insert('booking_children', ['booking_id' => $b, 'child_id' => $kOther], false);
    $db->insert('notes', ['contact_id' => $dup, 'text' => 'Aus Zoho: Hallo', 'created_at' => $now, 'updated_at' => $now], false);
    return [$keep, $dup, $kKeep, $b];
}

test('second e-mail: edit, validation, shown in the snapshot', function () {
    [$app, $cookies, $csrf] = admin_ready();
    [$keep, $dup] = two_contacts($app);
    $patch = fn (int $id, array $f) => admin_call($app, $cookies, 'PATCH', '/admin/contacts/c_' . $id, $f, $csrf);
    same(200, $patch($keep, ['email2' => ' Tabea.Alt@Example.ch '])->status);
    same('tabea.alt@example.ch', $app->db()->value('SELECT email2 FROM contacts WHERE id = ?', [$keep]));
    same(400, $patch($keep, ['email2' => 'kein-mail'])->status);
    same(400, $patch($keep, ['email2' => 'tabea@example.ch'])->status, 'same as the main address');
    same(409, $patch($keep, ['email2' => 'tabea@example.net'])->status, 'main address of another contact');
    same(409, $patch($dup, ['email' => 'tabea.alt@example.ch'])->status, 'second address of another contact');
    $c = array_values(array_filter(admin_call($app, $cookies, 'GET', '/admin/data')->body['contacts'], fn ($c) => $c['id'] === 'c_' . $keep))[0];
    same('tabea.alt@example.ch', $c['email2']);
    same(200, $patch($keep, ['email2' => ''])->status, 'can be cleared');
});

test('a sign-up with the second address lands on the same contact', function () {
    [$app, $cookies, $csrf] = admin_ready();
    [$keep] = two_contacts($app);
    admin_call($app, $cookies, 'PATCH', '/admin/contacts/c_' . $keep, ['email2' => 'tabea.alt@example.ch'], $csrf);
    $before = (int) $app->db()->value('SELECT COUNT(*) FROM contacts');
    same(201, call($app, 'POST', '/bookings/camp', camp_form(['email' => 'Tabea.Alt@example.ch', 'firstName' => 'Tabea', 'lastName' => 'Test']), [], '198.51.100.20')->status);
    same($before, (int) $app->db()->value('SELECT COUNT(*) FROM contacts'));
    same('tabea@example.ch', $app->db()->value('SELECT c.email FROM bookings b JOIN contacts c ON c.id = b.contact_id ORDER BY b.id DESC LIMIT 1'));
});

test('merge moves bookings, children, notes into the kept contact and removes the duplicate', function () {
    [$app, $cookies, $csrf] = admin_ready();
    [$keep, $dup, $kKeep, $b] = two_contacts($app);
    $db = $app->db();
    same(401, call($app, 'POST', "/admin/contacts/c_$dup/merge", ['into' => "c_$keep"])->status);
    same(400, admin_call($app, $cookies, 'POST', "/admin/contacts/c_$dup/merge", ['into' => "c_$dup"], $csrf)->status);
    $r = admin_call($app, $cookies, 'POST', "/admin/contacts/c_$dup/merge", ['into' => "c_$keep"], $csrf);
    same(200, $r->status, json_encode($r->body));
    same(['bookings' => 1, 'children' => 2, 'notes' => 1, 'tasks' => 0], $r->body['moved']);
    same(null, $db->one('SELECT id FROM contacts WHERE id = ?', [$dup]));
    same((string) $keep, (string) $db->value('SELECT contact_id FROM bookings WHERE id = ?', [$b]));
    same(['Juna', 'Lio'], array_column($db->all('SELECT name FROM children WHERE contact_id = ? ORDER BY name', [$keep]), 'name'), 'juna = Juna');
    same('2022', (string) $db->value('SELECT birth_year FROM children WHERE id = ?', [$kKeep]), 'empty birth year filled');
    same(2, (int) $db->value('SELECT COUNT(*) FROM booking_children WHERE booking_id = ?', [$b]));
    same((string) $kKeep, (string) $db->value("SELECT child_id FROM booking_children bc JOIN children k ON k.id = bc.child_id WHERE bc.booking_id = ? AND k.name = 'Juna'", [$b]));
    $c = $db->one('SELECT * FROM contacts WHERE id = ?', [$keep]);
    same(['tabea@example.ch', '', '+41 76 517 07 37', 'zcrm_2', '2026-12-05T11:42:18Z'], [$c['email'], $c['email2'], $c['phone'], $c['zoho_id'], $c['created_at']], 'e-mail kept, duplicate address dropped, empty fields filled');
    same(1, (int) $db->value('SELECT COUNT(*) FROM notes WHERE contact_id = ?', [$keep]));
});

test('imports read the second address and match on it', function () {
    [$app] = admin_ready();
    [$keep] = two_contacts($app);
    $app->db()->update('contacts', $keep, ['email2' => 'tabea.alt@example.ch']);
    $dir = sys_get_temp_dir() . '/hm-e2-' . bin2hex(random_bytes(3));
    mkdir($dir);
    file_put_contents("$dir/Kontakte_x.csv", "Eintrag-ID,Vorname,Nachname,E-Mail,Zweite E-Mail-Adresse\nzcrm_9,Tabea,Test,tabea.alt@example.ch,\nzcrm_10,Neu,Person,neu@example.ch,Neu.Zwei@example.ch\n");
    $imp = new ZohoImport($app, $dir);
    $imp->saveMapping('contacts', ZohoImport::proposal('contacts', ['Eintrag-ID', 'Vorname', 'Nachname', 'E-Mail', 'Zweite E-Mail-Adresse']), ['Eintrag-ID', 'Vorname', 'Nachname', 'E-Mail', 'Zweite E-Mail-Adresse']);
    $r = $imp->run(false, 1);
    same(['new' => 1, 'merged' => 1], ['new' => $r['contacts']['new'], 'merged' => $r['contacts']['merged']]);
    same('neu.zwei@example.ch', $app->db()->value('SELECT email2 FROM contacts WHERE email = ?', ['neu@example.ch']));
});
