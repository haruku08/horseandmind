<?php
declare(strict_types=1);

/** Admin accounts: password + TOTP + one-time recovery codes. */
final class Users
{
    public const MIN_PASSWORD = 12;
    public const RECOVERY_CODES = 10;

    public function __construct(private Db $db, private Crypto $crypto) {}

    public static function hashPassword(string $password): string
    {
        return defined('PASSWORD_ARGON2ID')
            ? password_hash($password, PASSWORD_ARGON2ID)
            : password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public static function checkPasswordStrength(string $password): void
    {
        if (mb_strlen($password) < self::MIN_PASSWORD) {
            throw new HttpError(400, 'Das Passwort muss mindestens ' . self::MIN_PASSWORD . ' Zeichen lang sein.');
        }
    }

    public function byEmail(string $email): ?array
    {
        return $this->db->one('SELECT * FROM users WHERE email = ?', [mb_strtolower(trim($email))]);
    }

    public function byId(int $id): ?array
    {
        return $this->db->one('SELECT * FROM users WHERE id = ?', [$id]);
    }

    /** Create an admin without 2FA; 2FA is set up with enrol(). */
    public function create(string $email, string $name, string $password): int
    {
        $email = mb_strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('invalid email');
        }
        self::checkPasswordStrength($password);
        if ($this->byEmail($email)) {
            throw new InvalidArgumentException('user exists');
        }
        return $this->db->insert('users', ['email' => $email, 'name' => $name, 'password_hash' => self::hashPassword($password)]);
    }

    /**
     * New TOTP secret + recovery codes. Returns what the person must see once.
     * @return array{secret:string,uri:string,codes:list<string>}
     */
    public function enrol(int $userId): array
    {
        $user = $this->byId($userId) ?? throw new InvalidArgumentException('no user');
        $secret = Totp::newSecret();
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $raw = strtolower(Totp::base32Encode(random_bytes(5)));
            $codes[] = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
        }
        $this->db->update('users', $userId, [
            'totp_secret' => $this->crypto->encrypt($secret),
            'totp_last_step' => -1,
            'recovery_codes' => json_encode(array_map(fn ($c) => $this->crypto->mac($c), $codes)),
        ]);
        return ['secret' => $secret, 'uri' => Totp::uri($secret, $user['email']), 'codes' => $codes];
    }

    /** Remove 2FA (lost phone); the person sets it up again at the next login. */
    public function reset2fa(int $userId): void
    {
        $this->db->update('users', $userId, ['totp_secret' => null, 'recovery_codes' => null, 'totp_last_step' => -1]);
    }

    public function hasTotp(array $user): bool
    {
        return $user['totp_secret'] !== null;
    }

    /** TOTP code (no replay) or recovery code (single use). */
    public function verifySecondFactor(array $user, string $input, int $now): bool
    {
        $input = strtolower(trim($input));
        if ($user['totp_secret'] === null) {
            return false;
        }
        if (preg_match('/^\d[\d\s]{5,7}$/', $input)) {
            $step = Totp::verify($this->crypto->decrypt($user['totp_secret']), $input, $now, (int) $user['totp_last_step']);
            if ($step === null) {
                return false;
            }
            $this->db->update('users', (int) $user['id'], ['totp_last_step' => $step]);
            return true;
        }
        $hashes = json_decode((string) $user['recovery_codes'], true) ?: [];
        $mac = $this->crypto->mac(str_replace(' ', '', $input));
        foreach ($hashes as $i => $h) {
            if (hash_equals($h, $mac)) {
                unset($hashes[$i]);
                $this->db->update('users', (int) $user['id'], ['recovery_codes' => json_encode(array_values($hashes))]);
                return true;
            }
        }
        return false;
    }

    public function remainingRecoveryCodes(array $user): int
    {
        return count(json_decode((string) $user['recovery_codes'], true) ?: []);
    }
}
