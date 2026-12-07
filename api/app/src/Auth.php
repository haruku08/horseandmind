<?php
declare(strict_types=1);

/**
 * Admin login: password → second factor → session cookie.
 * Sessions live in the DB (token stored as SHA-256), cookie "hm_admin" (Secure, HttpOnly, SameSite=Strict, Path=/api).
 */
final class Auth
{
    public const COOKIE = 'hm_admin';
    public const IDLE = 8 * 3600;
    public const ABSOLUTE = 30 * 86400;
    public const PENDING = 600;          // between password and code
    public const MAX_FAILS = 5;
    public const LOCK = 900;             // 15 min
    private const DUMMY_HASH = '$2y$12$wGbjyeG20jIdiRgkwqlxce2KcncdqYSSH3dgCHaaGobuMV5yV9Kgq'; // valid bcrypt hash of a random value: unknown emails cost the same time

    private Users $users;

    public function __construct(private App $app)
    {
        $this->users = new Users($app->db(), new Crypto($app->config['secret_key']));
    }

    public function users(): Users
    {
        return $this->users;
    }

    /** POST /auth/login {email, password} */
    public function login(Request $req): Response
    {
        $email = mb_strtolower(trim((string) (is_scalar($req->body['email'] ?? null) ? $req->body['email'] : '')));
        $password = (string) (is_scalar($req->body['password'] ?? null) ? $req->body['password'] : '');
        $this->guardIp($req);
        $user = $this->users->byEmail($email);
        if ($user && $this->isLocked($user)) {
            throw new HttpError(429, 'Zu viele Fehlversuche. Bitte warte 15 Minuten.');
        }
        $ok = password_verify($password, $user['password_hash'] ?? self::DUMMY_HASH); // same timing for unknown emails
        if (!$user || !$ok) {
            $this->fail($req, $user);
            throw new HttpError(401, 'E-Mail oder Passwort stimmt nicht.');
        }
        if (password_needs_rehash($user['password_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT)) {
            $this->app->db()->update('users', (int) $user['id'], ['password_hash' => Users::hashPassword($password)]);
        }
        [$token] = $this->startSession((int) $user['id'], 'password', $req);
        $body = ['needsTotp' => true];
        if (!$this->users->hasTotp($user) || (int) $user['totp_last_step'] === -1) {
            // 2FA was reset (lost phone) or never confirmed with a code (setup broken off, e.g. QR code on the
            // same phone): show a fresh key every time until the first code from the app confirms it.
            $enrol = $this->users->enrol((int) $user['id']);
            (new Audit($this->app->db()))->log((int) $user['id'], 'user.2fa_enrol', 'user', (string) $user['id'], null, null);
            $body = ['needsTotp' => true, 'setup' => ['secret' => $enrol['secret'], 'uri' => $enrol['uri'], 'recoveryCodes' => $enrol['codes']]];
        }
        return $this->withCookie(new Response(200, $body), $token, self::PENDING);
    }

    /** POST /auth/totp {code} – code from the app or a recovery code */
    public function totp(Request $req): Response
    {
        $session = $this->session($req, 'password') ?? throw new HttpError(401, 'Bitte melde dich zuerst mit E-Mail und Passwort an.');
        $this->guardIp($req);
        $user = $this->users->byId((int) $session['user_id']);
        if (!$user || $this->isLocked($user)) {
            throw new HttpError(429, 'Zu viele Fehlversuche. Bitte warte 15 Minuten.');
        }
        $code = (string) (is_scalar($req->body['code'] ?? null) ? $req->body['code'] : '');
        if (!$this->users->verifySecondFactor($user, $code, $this->now())) {
            $this->fail($req, $user);
            throw new HttpError(401, 'Der Code stimmt nicht. Bitte nimm den aktuellen Code aus deiner App.');
        }
        $db = $this->app->db();
        $db->run('DELETE FROM sessions WHERE id = ?', [$session['id']]);
        [$token, $csrf] = $this->startSession((int) $user['id'], 'full', $req);
        $db->update('users', (int) $user['id'], ['failed_logins' => 0, 'locked_until' => null, 'last_login_at' => Db::now()]);
        $user = $this->users->byId((int) $user['id']);
        return $this->withCookie(new Response(200, $this->me($user, $csrf)), $token, self::ABSOLUTE);
    }

    /** GET /auth/me */
    public function meEndpoint(Request $req): array
    {
        [$user, $session] = $this->require($req, false);
        return $this->me($user, $session['csrf_token']);
    }

    /** POST /auth/logout */
    public function logout(Request $req): Response
    {
        $session = $this->session($req, 'full') ?? $this->session($req, 'password');
        if ($session) {
            $this->app->db()->run('DELETE FROM sessions WHERE id = ?', [$session['id']]);
        }
        return $this->withCookie(new Response(200, ['ok' => true]), '', 0);
    }

    /**
     * Guard for admin routes. Writes need the CSRF header.
     * @return array{0:array,1:array} user, session
     */
    public function require(Request $req, bool $write): array
    {
        $session = $this->session($req, 'full') ?? throw new HttpError(401, 'Bitte melde dich an.');
        if ($write && !hash_equals($session['csrf_token'], $req->header('x-csrf-token'))) {
            throw new HttpError(403, 'Die Sitzung ist abgelaufen. Bitte lade die Seite neu.');
        }
        $user = $this->users->byId((int) $session['user_id']) ?? throw new HttpError(401, 'Bitte melde dich an.');
        $this->app->db()->run('UPDATE sessions SET last_seen_at = ? WHERE id = ?', [Db::now(), $session['id']]);
        return [$user, $session];
    }

    /** Re-check password + current code for sensitive actions (e.g. resetting someone's 2FA). */
    public function confirm(array $user, Request $req): void
    {
        $password = (string) (is_scalar($req->body['password'] ?? null) ? $req->body['password'] : '');
        $code = (string) (is_scalar($req->body['code'] ?? null) ? $req->body['code'] : '');
        if (!password_verify($password, $user['password_hash']) || !$this->users->verifySecondFactor($user, $code, $this->now())) {
            $this->fail($req, $user);
            throw new HttpError(403, 'Passwort oder Code stimmt nicht.');
        }
    }

    private function me(array $user, string $csrf): array
    {
        return [
            'user' => ['id' => 'u_' . $user['id'], 'name' => $user['name'], 'email' => $user['email']],
            'csrf' => $csrf,
            'recoveryCodesLeft' => $this->users->remainingRecoveryCodes($user),
        ];
    }

    /** @return array{0:string,1:string} token, csrf */
    private function startSession(int $userId, string $stage, Request $req): array
    {
        $token = bin2hex(random_bytes(32));
        $csrf = bin2hex(random_bytes(32));
        $this->app->db()->insert('sessions', [
            'token_hash' => hash('sha256', $token), 'user_id' => $userId, 'csrf_token' => $csrf, 'stage' => $stage,
            'ip_hash' => (new Bookings($this->app))->ipHash($req), 'last_seen_at' => Db::now(),
        ]);
        // Housekeeping: drop sessions that can no longer be valid
        $this->app->db()->run('DELETE FROM sessions WHERE created_at < ?', [gmdate('Y-m-d\TH:i:s\Z', $this->now() - self::ABSOLUTE)]);
        return [$token, $csrf];
    }

    private function session(Request $req, string $stage): ?array
    {
        $token = $req->cookies[self::COOKIE] ?? '';
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $s = $this->app->db()->one('SELECT * FROM sessions WHERE token_hash = ? AND stage = ?', [hash('sha256', $token), $stage]);
        if (!$s) {
            return null;
        }
        $now = $this->now();
        $expired = $stage === 'password'
            ? strtotime($s['created_at']) + self::PENDING < $now
            : strtotime($s['created_at']) + self::ABSOLUTE < $now || strtotime($s['last_seen_at']) + self::IDLE < $now;
        if ($expired) {
            $this->app->db()->run('DELETE FROM sessions WHERE id = ?', [$s['id']]);
            return null;
        }
        return $s;
    }

    private function isLocked(array $user): bool
    {
        return $user['locked_until'] !== null && strtotime($user['locked_until']) > $this->now();
    }

    /** Count a failed attempt for the account and the IP. */
    private function fail(Request $req, ?array $user): void
    {
        if ($user) {
            $fails = (int) $user['failed_logins'] + 1;
            $this->app->db()->update('users', (int) $user['id'], $fails >= self::MAX_FAILS
                ? ['failed_logins' => 0, 'locked_until' => gmdate('Y-m-d\TH:i:s\Z', $this->now() + self::LOCK)]
                : ['failed_logins' => $fails]);
            if ($fails >= self::MAX_FAILS) {
                (new Audit($this->app->db()))->log(null, 'user.locked', 'user', (string) $user['id'], null, null);
            }
        }
        try {
            (new RateLimit($this->app->db()))->hit($this->ipBucket($req), self::MAX_FAILS, self::LOCK, $this->now());
        } catch (HttpError) {
            // already over the limit; guardIp() refuses the next attempt
        }
    }

    private function guardIp(Request $req): void
    {
        $row = $this->app->db()->one('SELECT * FROM rate_limits WHERE bucket = ?', [$this->ipBucket($req)]);
        if ($row && (int) $row['hits'] >= self::MAX_FAILS && strtotime($row['window_start']) + self::LOCK > $this->now()) {
            throw new HttpError(429, 'Zu viele Fehlversuche. Bitte warte 15 Minuten.');
        }
    }

    private function ipBucket(Request $req): string
    {
        return 'loginfail:' . (new Bookings($this->app))->ipHash($req);
    }

    private function withCookie(Response $res, string $token, int $maxAge): Response
    {
        $secure = ($this->app->config['cookie_secure'] ?? true) ? '; Secure' : '';
        $res->headers['Set-Cookie'] = self::COOKIE . '=' . $token . '; Path=/api; Max-Age=' . $maxAge . '; HttpOnly; SameSite=Strict' . $secure;
        return $res;
    }

    private function now(): int
    {
        return (int) ($this->app->config['now'] ?? time());
    }
}
