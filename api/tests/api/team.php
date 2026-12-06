<?php
declare(strict_types=1);

// crm-structure step 3: team members without login, roles, assignments to camps/groups.

test('team routes need a login and the CSRF header', function () {
    [$app, $cookies] = admin_ready();
    foreach ([['POST', '/admin/team'], ['PATCH', '/admin/team/tm_1'], ['DELETE', '/admin/team/tm_1'], ['POST', '/admin/team/tm_1/assignments'], ['DELETE', '/admin/assignments/as_1']] as [$m, $p]) {
        same(401, call($app, $m, $p, [])->status, "$m $p without login");
        same(403, admin_call($app, $cookies, $m, $p, [])->status, "$m $p without CSRF");
    }
});

test('add a helper without login, edit, deactivate; logins stay active', function () {
    [$app, $cookies, $csrf] = admin_ready();
    admin_call($app, $cookies, 'GET', '/admin/data'); // Kim = tm_1
    same(400, admin_call($app, $cookies, 'POST', '/admin/team', ['name' => ''], $csrf)->status);
    same(400, admin_call($app, $cookies, 'POST', '/admin/team', ['name' => 'Lena', 'email' => 'kaputt'], $csrf)->status);
    $r = admin_call($app, $cookies, 'POST', '/admin/team', ['name' => ' Lena ', 'role' => 'Camp-Helferin', 'phone' => '079 000 00 00', 'email' => 'Lena@Example.ch'], $csrf);
    same(201, $r->status, json_encode($r->body));
    same('tm_2', $r->body['id']);
    $lena = admin_call($app, $cookies, 'GET', '/admin/data')->body['team'];
    $lena = array_values(array_filter($lena, fn ($m) => $m['id'] === 'tm_2'))[0];
    same(['Lena', 'Camp-Helferin', 'lena@example.ch', null, true], [$lena['name'], $lena['role'], $lena['email'], $lena['userId'], $lena['active']]);
    same(200, admin_call($app, $cookies, 'PATCH', '/admin/team/tm_2', ['role' => 'Stallhilfe', 'active' => false], $csrf)->status);
    same(['Stallhilfe', 0], [$app->db()->value('SELECT role FROM team_members WHERE id = 2'), (int) $app->db()->value('SELECT active FROM team_members WHERE id = 2')]);
    same(409, admin_call($app, $cookies, 'PATCH', '/admin/team/tm_1', ['active' => false], $csrf)->status, 'a person with login stays active');
    same(200, admin_call($app, $cookies, 'PATCH', '/admin/team/tm_1', ['role' => 'Leitung'], $csrf)->status, 'role of a login person can change');
});

test('assign a helper to a camp, no double assignment, remove again', function () {
    [$app, $cookies, $csrf] = admin_ready();
    admin_call($app, $cookies, 'POST', '/admin/team', ['name' => 'Lena', 'role' => 'Camp-Helferin'], $csrf);
    same(400, admin_call($app, $cookies, 'POST', '/admin/team/tm_1/assignments', ['offerId' => 'gibt-es-nicht'], $csrf)->status);
    same(201, admin_call($app, $cookies, 'POST', '/admin/team/tm_1/assignments', ['offerId' => 'ldg-2027-04', 'role' => 'Begleitung'], $csrf)->status);
    same(409, admin_call($app, $cookies, 'POST', '/admin/team/tm_1/assignments', ['offerId' => 'ldg-2027-04'], $csrf)->status);
    $as = admin_call($app, $cookies, 'GET', '/admin/data')->body['assignments'];
    same([['as_1', 'tm_1', 'ldg-2027-04', 'Begleitung']], array_map(fn ($a) => [$a['id'], $a['memberId'], $a['offerId'], $a['role']], $as));
    same(409, admin_call($app, $cookies, 'DELETE', '/admin/team/tm_1', [], $csrf)->status, 'has an assignment → deactivate instead');
    same(200, admin_call($app, $cookies, 'DELETE', '/admin/assignments/as_1', [], $csrf)->status);
    same(404, admin_call($app, $cookies, 'DELETE', '/admin/assignments/as_1', [], $csrf)->status);
    same(200, admin_call($app, $cookies, 'DELETE', '/admin/team/tm_1', [], $csrf)->status, 'no history → can be removed');
});

test('a helper with to-dos cannot be deleted; logins cannot be deleted', function () {
    [$app, $cookies, $csrf] = admin_ready();
    admin_call($app, $cookies, 'GET', '/admin/data'); // Kim tm_1
    admin_call($app, $cookies, 'POST', '/admin/team', ['name' => 'Lena'], $csrf);
    admin_call($app, $cookies, 'POST', '/admin/tasks', ['title' => 'Boxen misten', 'due' => '2027-03-02', 'assigneeId' => 'tm_2'], $csrf);
    same(409, admin_call($app, $cookies, 'DELETE', '/admin/team/tm_2', [], $csrf)->status);
    same(409, admin_call($app, $cookies, 'DELETE', '/admin/team/tm_1', [], $csrf)->status);
    same(['team.create'], array_column($app->db()->all("SELECT action FROM audit_log WHERE entity = 'team'"), 'action'), 'refused deletes leave no trace');
    same(2, (int) $app->db()->value('SELECT COUNT(*) FROM team_members'));
});
