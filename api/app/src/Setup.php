<?php
declare(strict_types=1);

/**
 * One-time admin setup over the web, for hosts without shell access (unaxus: no Terminal/SSH shell).
 * Same result as bin/create-admin.php: account + password + 2FA key + 10 recovery codes.
 *
 * Only active while config.php has 'setup_code' (32+ characters); remove it when done.
 * Creates at most 'setup_max_admins' accounts (default 2), then refuses new ones.
 * Wrong or missing code → 404 like an unknown route; at most 20 attempts per hour per IP.
 *
 *   POST /_setup/admin    {setupCode, email, name, password}        → {secret, uri, recoveryCodes}
 *   POST /_setup/confirm  {setupCode, email, password, code}        → {message}  (proves the app works)
 *
 * An account whose 2FA was never confirmed can call /_setup/admin again with the same password
 * to get a new key (e.g. the scan went wrong).
 */
final class Setup
{
    public const MIN_CODE = 32;
    public const ATTEMPTS = 20;
    public const WINDOW = 3600;

    public function __construct(private App $app) {}

    public function admin(Request $req): Response
    {
        $this->guard($req);
        $email = mb_strtolower(trim((string) ($req->body['email'] ?? '')));
        $name = trim((string) ($req->body['name'] ?? ''));
        $password = (string) ($req->body['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 254) {
            throw new HttpError(400, 'Bitte gib eine gültige E-Mail-Adresse ein.');
        }
        if ($name === '' || mb_strlen($name) > 100) {
            throw new HttpError(400, 'Bitte gib deinen Namen ein.');
        }
        Users::checkPasswordStrength($password);
        if (strlen($password) > 1000) {
            throw new HttpError(400, 'Das Passwort ist zu lang.');
        }

        $users = $this->users();
        $db = $this->app->db();
        return $db->transaction(function () use ($users, $db, $email, $name, $password) {
            $existing = $users->byEmail($email);
            if ($existing) {
                // Only a never-confirmed account may fetch a new key, and only with its own password.
                if ((int) $existing['totp_last_step'] !== -1 || !password_verify($password, (string) $existing['password_hash'])) {
                    throw new HttpError(409, 'Für diese E-Mail-Adresse gibt es schon ein Konto.');
                }
                $id = (int) $existing['id'];
                $action = 'user.setup_rekey';
            } else {
                $max = (int) ($this->app->config['setup_max_admins'] ?? 2);
                if ((int) $db->value('SELECT COUNT(*) FROM users') >= $max) {
                    throw new HttpError(403, 'Die Einrichtung ist abgeschlossen – es gibt bereits alle Konten.');
                }
                $id = $users->create($email, $name, $password);
                $action = 'user.create';
            }
            $enrol = $users->enrol($id);
            (new Audit($db))->log(null, $action, 'user', (string) $id, null, ['email' => $email, 'via' => 'setup']);
            return new Response(201, ['secret' => $enrol['secret'], 'uri' => $enrol['uri'], 'recoveryCodes' => $enrol['codes']]);
        });
    }

    public function confirm(Request $req): Response
    {
        $this->guard($req);
        $users = $this->users();
        $user = $users->byEmail((string) ($req->body['email'] ?? ''));
        $code = preg_replace('/\s+/', '', (string) ($req->body['code'] ?? ''));
        if (!$user || !password_verify((string) ($req->body['password'] ?? ''), (string) $user['password_hash'])) {
            throw new HttpError(400, 'E-Mail oder Passwort stimmen nicht.');
        }
        // Only a 6-digit app code counts here – recovery codes are for emergencies, not for this test.
        if (!preg_match('/^\d{6}$/', $code) || !$users->verifySecondFactor($user, $code, time())) {
            throw new HttpError(400, 'Der Code stimmt nicht. Nimm den aktuellen 6-stelligen Code aus der App und versuch es nochmals.');
        }
        (new Audit($this->app->db()))->log((int) $user['id'], 'user.2fa_confirmed', 'user', (string) $user['id'], null, ['via' => 'setup']);
        return new Response(200, ['message' => 'Alles bereit: Die Zwei-Faktor-Anmeldung funktioniert.']);
    }

    /** Setup mode on + right code, else it looks like an unknown route. Counts every attempt. */
    private function guard(Request $req): void
    {
        $code = (string) ($this->app->config['setup_code'] ?? '');
        if (strlen($code) < self::MIN_CODE) {
            throw new HttpError(404, 'Unbekannte Anfrage.');
        }
        $ip = hash('sha256', ($this->app->config['ip_salt'] ?? 'hm') . '|' . $req->ip);
        (new RateLimit($this->app->db()))->hit("setup:$ip", self::ATTEMPTS, self::WINDOW);
        if (!hash_equals($code, (string) ($req->body['setupCode'] ?? ''))) {
            throw new HttpError(404, 'Unbekannte Anfrage.');
        }
    }

    private function users(): Users
    {
        $key = (string) ($this->app->config['secret_key'] ?? '');
        if ($key === '') {
            throw new RuntimeException('secret_key missing in config.php');
        }
        return new Users($this->app->db(), new Crypto($key));
    }
}
