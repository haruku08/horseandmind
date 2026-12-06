<?php
declare(strict_types=1);

// crm-structure step 1: to-dos with due dates, assigned to team members.

test('task routes need a login and the CRM header', function () {
    [$app, $cookies] = admin_ready();
    foreach ([['POST', '/admin/tasks'], ['PATCH', '/admin/tasks/t_1'], ['DELETE', '/admin/tasks/t_1']] as [$m, $p]) {
        same(401, call($app, $m, $p, [])->status, "$m $p without login");
        same(403, admin_call($app, $cookies, $m, $p, [])->status, "$m $p without CSRF");
    }
});

test('every CRM user is a team member; tasks and team are in the snapshot', function () {
    [$app, $cookies] = admin_ready();
    $d = admin_call($app, $cookies, 'GET', '/admin/data')->body;
    same([['id' => 'tm_1', 'name' => 'Kim', 'active' => true, 'userId' => 'u_1']], array_map(fn ($m) => array_intersect_key($m, ['id' => 1, 'name' => 1, 'userId' => 1, 'active' => 1]), $d['team']));
    same([], $d['tasks']);
    admin_call($app, $cookies, 'GET', '/admin/data');
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM team_members'), 'not created twice');
});

test('create a to-do linked to a booking: contact filled in, assignee, time, audit', function () {
    [$app, $cookies, $csrf] = admin_ready();
    admin_call($app, $cookies, 'GET', '/admin/data'); // creates tm_1
    $r = admin_call($app, $cookies, 'POST', '/admin/tasks', ['title' => ' Sandra anrufen ', 'type' => 'anruf', 'due' => '2027-03-02', 'time' => '09:30', 'bookingId' => 'b_1', 'assigneeId' => 'tm_1', 'notes' => 'wegen Allergie'], $csrf);
    same(201, $r->status, json_encode($r->body));
    same('t_1', $r->body['id']);
    $t = admin_call($app, $cookies, 'GET', '/admin/data')->body['tasks'][0];
    same(['Sandra anrufen', 'anruf', '2027-03-02', '09:30', null, 'c_1', 'b_1', 'tm_1', 'wegen Allergie'],
        [$t['title'], $t['type'], $t['due'], $t['time'], $t['doneAt'], $t['contactId'], $t['bookingId'], $t['assigneeId'], $t['notes']]);
    same(1, (int) $app->db()->value("SELECT COUNT(*) FROM audit_log WHERE action = 'task.create'"));
});

test('validation: title, date, type, time and links', function () {
    [$app, $cookies, $csrf] = admin_ready();
    $base = ['title' => 'X', 'due' => '2027-03-02'];
    same(400, admin_call($app, $cookies, 'POST', '/admin/tasks', ['title' => ''] + $base, $csrf)->status);
    same(400, admin_call($app, $cookies, 'POST', '/admin/tasks', ['due' => '2027-02-30'] + $base, $csrf)->status, 'no 30 Feb');
    same(400, admin_call($app, $cookies, 'POST', '/admin/tasks', ['type' => 'party'] + $base, $csrf)->status);
    same(400, admin_call($app, $cookies, 'POST', '/admin/tasks', ['time' => '25:00'] + $base, $csrf)->status);
    same(400, admin_call($app, $cookies, 'POST', '/admin/tasks', ['contactId' => 'c_99'] + $base, $csrf)->status);
    same(400, admin_call($app, $cookies, 'POST', '/admin/tasks', ['assigneeId' => 'tm_9'] + $base, $csrf)->status);
    same(400, admin_call($app, $cookies, 'POST', '/admin/tasks', ['offerId' => 'gibt-es-nicht'] + $base, $csrf)->status);
    same(201, admin_call($app, $cookies, 'POST', '/admin/tasks', ['offerId' => 'ldg-2027-04', 'type' => 'aufgabe'] + $base, $csrf)->status, 'to-do about a camp');
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM tasks WHERE contact_id IS NOT NULL'));
});

test('tick off, reopen, edit and delete a to-do', function () {
    [$app, $cookies, $csrf] = admin_ready();
    admin_call($app, $cookies, 'POST', '/admin/tasks', ['title' => 'Liste drucken', 'due' => '2027-03-02'], $csrf);
    same(200, admin_call($app, $cookies, 'PATCH', '/admin/tasks/t_1', ['done' => true], $csrf)->status);
    $done = $app->db()->value('SELECT done_at FROM tasks WHERE id = 1');
    check($done !== null);
    admin_call($app, $cookies, 'PATCH', '/admin/tasks/t_1', ['done' => true], $csrf);
    same($done, $app->db()->value('SELECT done_at FROM tasks WHERE id = 1'), 'ticking again keeps the first time');
    same(200, admin_call($app, $cookies, 'PATCH', '/admin/tasks/t_1', ['done' => false, 'due' => '2027-03-05', 'time' => ''], $csrf)->status);
    $t = $app->db()->one('SELECT * FROM tasks WHERE id = 1');
    same([null, '2027-03-05', null], [$t['done_at'], $t['due_date'], $t['due_time']]);
    same(400, admin_call($app, $cookies, 'PATCH', '/admin/tasks/t_1', [], $csrf)->status);
    same(404, admin_call($app, $cookies, 'PATCH', '/admin/tasks/t_9', ['done' => true], $csrf)->status);
    same(200, admin_call($app, $cookies, 'DELETE', '/admin/tasks/t_1', [], $csrf)->status);
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM tasks'));
    same(['task.create', 'task.done', 'task.done', 'task.update', 'task.delete'], array_column($app->db()->all("SELECT action FROM audit_log WHERE entity = 'task' ORDER BY id"), 'action'));
});

test('backup includes team and tasks', function () {
    [$app, $cookies, $csrf] = admin_ready();
    admin_call($app, $cookies, 'GET', '/admin/data');
    admin_call($app, $cookies, 'POST', '/admin/tasks', ['title' => 'Backup-Test', 'due' => '2027-03-02', 'assigneeId' => 'tm_1', 'bookingId' => 'b_1'], $csrf);
    $dir = sys_get_temp_dir() . '/hm-tasks-backup-' . bin2hex(random_bytes(3));
    mkdir($dir);
    $crypto = new Crypto($app->config['secret_key']);
    $file = (new Backup($app->db(), $crypto))->create($dir);
    $fresh = test_app();
    (new Backup($fresh->db(), $crypto))->restore($file);
    same('Backup-Test', $fresh->db()->value('SELECT title FROM tasks'));
    same('Kim', $fresh->db()->value('SELECT name FROM team_members'));
    array_map('unlink', glob("$dir/*"));
    rmdir($dir);
});
