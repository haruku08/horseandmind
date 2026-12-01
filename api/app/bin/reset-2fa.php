<?php
declare(strict_types=1);

// Emergency: both admins locked out of 2FA (phone and recovery codes lost).
//   php bin/reset-2fa.php <email>
// Removes the person's 2FA and logs them out; at the next login they set up the app again.
// Normally the other admin does this in the CRM instead. Output contains no secrets.
require dirname(__DIR__) . '/bootstrap.php';

$email = $argv[1] ?? '';
$app = new App(hm_config());
$users = new Users($app->db(), new Crypto($app->config['secret_key']));
$user = $users->byEmail($email);
if (!$user) {
    fwrite(STDERR, "Kein Konto mit dieser E-Mail-Adresse.\n");
    exit(1);
}
$users->reset2fa((int) $user['id']);
$app->db()->run('DELETE FROM sessions WHERE user_id = ?', [$user['id']]);
$app->db()->update('users', (int) $user['id'], ['failed_logins' => 0, 'locked_until' => null]);
(new Audit($app->db()))->log(null, 'user.2fa_reset', 'user', 'u_' . $user['id'], null, ['via' => 'cli']);
echo "2FA für {$user['email']} zurückgesetzt. Beim nächsten Login wird die App neu eingerichtet.\n";
