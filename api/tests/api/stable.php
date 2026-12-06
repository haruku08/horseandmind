<?php
declare(strict_types=1);

// crm-structure step 4: own horses + boarders (booking kind «pension»), 9 places.

test('stable routes need a login and the CSRF header', function () {
    [$app, $cookies] = admin_ready();
    foreach ([['POST', '/admin/horses'], ['PATCH', '/admin/horses/h_1'], ['DELETE', '/admin/horses/h_1'], ['PATCH', '/admin/stable']] as [$m, $p]) {
        same(401, call($app, $m, $p, [])->status, "$m $p without login");
        same(403, admin_call($app, $cookies, $m, $p, [])->status, "$m $p without CSRF");
    }
});

test('own horses Starlett, Zappa, Icara and 9 places from the start', function () {
    [$app, $cookies] = admin_ready();
    $d = admin_call($app, $cookies, 'GET', '/admin/data')->body;
    same(['Icara', 'Starlett', 'Zappa'], array_column(array_filter($d['horses'], fn ($h) => $h['kind'] === 'eigen'), 'name'));
    same(['total' => 9, 'own' => 3, 'boarders' => 0, 'free' => 6], $d['stable']);
});

test('new boarder with a new owner: horse + pension booking with box, since and monthly price', function () {
    [$app, $cookies, $csrf] = admin_ready();
    same(400, admin_call($app, $cookies, 'POST', '/admin/horses', ['name' => 'Fiona', 'kind' => 'pension', 'from' => '2027-01-01'], $csrf)->status, 'owner required');
    same(400, admin_call($app, $cookies, 'POST', '/admin/horses', ['name' => 'Fiona', 'kind' => 'pension', 'firstName' => 'Petra', 'lastName' => 'Reiter', 'email' => 'petra@example.ch'], $csrf)->status, 'since required');
    $r = admin_call($app, $cookies, 'POST', '/admin/horses', ['name' => 'Fiona', 'kind' => 'pension', 'breed' => 'Haflinger', 'bornYear' => '2014',
        'salutation' => 'Frau', 'firstName' => 'Petra', 'lastName' => 'Reiter', 'email' => 'Petra@Example.ch', 'phone' => '079 222 22 22',
        'box' => 'Box 4', 'from' => '2027-01-01', 'monthly' => '650'], $csrf);
    same(201, $r->status, json_encode($r->body));
    $d = admin_call($app, $cookies, 'GET', '/admin/data')->body;
    $fiona = array_values(array_filter($d['horses'], fn ($h) => $h['name'] === 'Fiona'))[0];
    $owner = array_values(array_filter($d['contacts'], fn ($c) => $c['email'] === 'petra@example.ch'))[0];
    same([$owner['id'], 'Haflinger', 2014, true], [$fiona['ownerId'], $fiona['breed'], $fiona['bornYear'], $fiona['active']]);
    same('Frau', $owner['salutation']);
    $b = array_values(array_filter($d['bookings'], fn ($b) => $b['kind'] === 'pension'))[0];
    same([$r->body['bookingId'], $owner['id'], $fiona['id'], 'Box 4', '2027-01-01', null, 650, 'gebucht'], [$b['id'], $b['contactId'], $b['horseId'], $b['box'], $b['from'], $b['to'], $b['amount'], $b['status']]);
    same(['total' => 9, 'own' => 3, 'boarders' => 1, 'free' => 5], $d['stable']);
});

test('boarder for an existing contact; full stable asks first', function () {
    [$app, $cookies, $csrf] = admin_ready();
    same(200, admin_call($app, $cookies, 'PATCH', '/admin/stable', ['places' => 4], $csrf)->status);
    same(201, admin_call($app, $cookies, 'POST', '/admin/horses', ['name' => 'Max', 'kind' => 'pension', 'contactId' => 'c_1', 'from' => '2027-02-01', 'monthly' => '600'], $csrf)->status);
    $full = admin_call($app, $cookies, 'POST', '/admin/horses', ['name' => 'Moritz', 'kind' => 'pension', 'contactId' => 'c_1', 'from' => '2027-02-01'], $csrf);
    same(409, $full->status);
    same('Alle 4 Plätze sind belegt. Trotzdem erfassen?', $full->body['error']);
    same(201, admin_call($app, $cookies, 'POST', '/admin/horses', ['name' => 'Moritz', 'kind' => 'pension', 'contactId' => 'c_1', 'from' => '2027-02-01', 'force' => true], $csrf)->status);
    same(400, admin_call($app, $cookies, 'PATCH', '/admin/stable', ['places' => 'viele'], $csrf)->status);
});

test('edit boarding, end it (horse leaves, booking finished), delete only without history', function () {
    [$app, $cookies, $csrf] = admin_ready();
    admin_call($app, $cookies, 'POST', '/admin/horses', ['name' => 'Fiona', 'kind' => 'pension', 'contactId' => 'c_1', 'box' => 'Box 4', 'from' => '2027-01-01', 'monthly' => '650'], $csrf);
    $fid = 'h_' . $app->db()->value("SELECT id FROM horses WHERE name = 'Fiona'");
    same(200, admin_call($app, $cookies, 'PATCH', "/admin/horses/$fid", ['box' => 'Box 7', 'monthly' => '680', 'notes' => 'Bekommt Mash'], $csrf)->status);
    $b = $app->db()->one("SELECT * FROM bookings WHERE kind = 'pension'");
    same(['Box 7', 68000], [$b['box'], (int) $b['amount_rp']]);
    same(400, admin_call($app, $cookies, 'PATCH', "/admin/horses/$fid", ['to' => '2026-01-01'], $csrf)->status, 'until before since');
    same(200, admin_call($app, $cookies, 'PATCH', "/admin/horses/$fid", ['to' => '2027-03-01'], $csrf)->status, 'ends today (tests pin today to 2027-03-01)');
    same(['abgeschlossen', '2027-03-01'], array_values($app->db()->one("SELECT status, period_to FROM bookings WHERE kind = 'pension'")));
    same(0, (int) $app->db()->value("SELECT active FROM horses WHERE name = 'Fiona'"));
    same(409, admin_call($app, $cookies, 'DELETE', "/admin/horses/$fid", [], $csrf)->status, 'has a boarding history');
    same(201, admin_call($app, $cookies, 'POST', '/admin/horses', ['name' => 'Testpony', 'kind' => 'eigen'], $csrf)->status);
    $tid = 'h_' . $app->db()->value("SELECT id FROM horses WHERE name = 'Testpony'");
    same(201, admin_call($app, $cookies, 'POST', '/admin/tasks', ['title' => 'Hufschmied', 'due' => '2027-03-05', 'horseId' => $tid], $csrf)->status, 'to-do about a horse');
    same(409, admin_call($app, $cookies, 'DELETE', "/admin/horses/$tid", [], $csrf)->status);
    $app->db()->run('DELETE FROM tasks');
    same(200, admin_call($app, $cookies, 'DELETE', "/admin/horses/$tid", [], $csrf)->status);
});

test('deleting the owner keeps the horse (without owner, inactive) and removes the boarding', function () {
    [$app, $cookies, $csrf] = admin_ready();
    admin_call($app, $cookies, 'POST', '/admin/horses', ['name' => 'Fiona', 'kind' => 'pension', 'contactId' => 'c_1', 'from' => '2027-01-01'], $csrf);
    same(200, admin_call($app, $cookies, 'DELETE', '/admin/contacts/c_1', ['confirm' => 'sandra.keller@example.ch'], $csrf)->status);
    same([null, 0], array_map(fn ($v) => $v === null ? null : (int) $v, array_values($app->db()->one("SELECT owner_contact_id, active FROM horses WHERE name = 'Fiona'"))));
    same(0, (int) $app->db()->value("SELECT COUNT(*) FROM bookings WHERE kind = 'pension'"));
});

test('an older backup without the stable tables does not wipe them', function () {
    [$app] = admin_ready();
    $crypto = new Crypto($app->config['secret_key']);
    $dir = sys_get_temp_dir() . '/hm-stable-' . bin2hex(random_bytes(3));
    mkdir($dir);
    $file = (new Backup($app->db(), $crypto))->create($dir);
    // make it look like a backup from before migration 008
    $data = (new Backup($app->db(), $crypto))->read($file);
    unset($data['tables']['horses'], $data['tables']['settings']);
    file_put_contents($file, $crypto->encrypt(gzencode(json_encode($data))));
    (new Backup($app->db(), $crypto))->restore($file);
    same(3, (int) $app->db()->value('SELECT COUNT(*) FROM horses'));
    same('9', $app->db()->value("SELECT value FROM settings WHERE name = 'stable_places'"));
    array_map('unlink', glob("$dir/*"));
    rmdir($dir);
});
