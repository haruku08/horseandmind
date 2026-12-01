<?php
declare(strict_types=1);

/**
 * Symmetric encryption for secrets at rest (2FA secrets, backups): AES-256-GCM via openssl
 * (sodium cannot be enabled on unaxus). Key = 32 random bytes, base64 in config.php → 'secret_key'.
 */
final class Crypto
{
    private const PREFIX = 'v1.';

    private string $key;

    public function __construct(string $base64Key)
    {
        $key = base64_decode($base64Key, true);
        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('secret_key must be 32 bytes, base64 encoded');
        }
        $this->key = $key;
    }

    public static function newKey(): string
    {
        return base64_encode(random_bytes(32));
    }

    public function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($plain, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($ct === false) {
            throw new RuntimeException('encryption failed');
        }
        return self::PREFIX . base64_encode($iv . $tag . $ct);
    }

    public function decrypt(string $box): string
    {
        $raw = str_starts_with($box, self::PREFIX) ? base64_decode(substr($box, strlen(self::PREFIX)), true) : false;
        if ($raw === false || strlen($raw) < 28) {
            throw new RuntimeException('not an encrypted value');
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        if ($plain === false) {
            throw new RuntimeException('decryption failed (wrong key or tampered data)');
        }
        return $plain;
    }

    /** Keyed hash for values we only need to compare (recovery codes). */
    public function mac(string $value): string
    {
        return hash_hmac('sha256', $value, $this->key);
    }
}
