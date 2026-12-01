<?php
declare(strict_types=1);

const DEPLOY_TOKEN = 'test-deploy-token-0123456789abcdef0123456789';

test('/_deploy without the right token looks like an unknown route', function () {
    $app = test_app(['deploy_token' => DEPLOY_TOKEN]);
    same(404, call($app, 'POST', '/_deploy')->status);
    same(404, call($app, 'POST', '/_deploy', [], ['X-Deploy-Token' => 'wrong'])->status);
    same('Unbekannte Anfrage.', call($app, 'POST', '/_deploy', [], ['X-Deploy-Token' => 'wrong'])->body['error']);
    same(404, call(test_app(['deploy_token' => 'short']), 'POST', '/_deploy', [], ['X-Deploy-Token' => 'short'])->status, 'weak token disables it');
    same(404, call(test_app(), 'POST', '/_deploy', [], ['X-Deploy-Token' => ''])->status, 'no token configured');
});

test('/_deploy syncs camps and reports the server', function () {
    $app = test_app(['deploy_token' => DEPLOY_TOKEN, 'ip_salt' => 'salt']);
    $r = call($app, 'POST', '/_deploy', [], ['X-Deploy-Token' => DEPLOY_TOKEN]);
    same(200, $r->status, json_encode($r->body));
    same([], $r->body['migrations'], 'test_app already migrated');
    same(['created' => 3, 'updated' => 0], $r->body['offers']);
    same(true, $r->body['checks']['openssl']);
    same(true, $r->body['checks']['php_ok']);
    check(str_starts_with($r->body['checks']['db'], 'sqlite') || str_starts_with($r->body['checks']['db'], 'mysql'));
    same(1, (int) $app->db()->value("SELECT COUNT(*) FROM audit_log WHERE action = 'deploy'"));
});

test('/_deploy refuses schema changes on a database with bookings when there is no fresh backup', function () {
    $dir = sys_get_temp_dir() . '/hm-deploy-' . bin2hex(random_bytes(4));
    mkdir($dir);
    $app = test_app(['deploy_token' => DEPLOY_TOKEN, 'backup_dir' => $dir]);
    $db = $app->db();
    $cid = $db->insert('contacts', ['email' => 'a@example.ch']);
    $db->insert('bookings', ['contact_id' => $cid, 'kind' => 'contact']);
    $db->run("DELETE FROM schema_migrations WHERE version = '002_totp_replay'");
    $db->pdo->exec('ALTER TABLE users DROP COLUMN totp_last_step');
    $r = call($app, 'POST', '/_deploy', [], ['X-Deploy-Token' => DEPLOY_TOKEN]);
    same(409, $r->status);
    check(str_contains($r->body['error'], '002_totp_replay'));
    touch("$dir/hm-backup-1.sql.gz.enc");
    $r = call($app, 'POST', '/_deploy', [], ['X-Deploy-Token' => DEPLOY_TOKEN]);
    same(200, $r->status, json_encode($r->body));
    same(['002_totp_replay'], $r->body['migrations']);
    array_map('unlink', glob("$dir/*"));
    rmdir($dir);
});
