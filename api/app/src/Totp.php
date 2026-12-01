<?php
declare(strict_types=1);

/** Time-based one-time passwords (RFC 6238, SHA-1, 30 s) – works with any authenticator app. */
final class Totp
{
    public const PERIOD = 30;
    private const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** New random secret, base32 (160 bit). */
    public static function newSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    /** HOTP value for a raw key and counter (RFC 4226). */
    public static function hotp(string $rawKey, int $counter, int $digits = 6): string
    {
        $hash = hash_hmac('sha1', pack('J', $counter), $rawKey, true);
        $offset = ord($hash[19]) & 0x0f;
        $bin = ((ord($hash[$offset]) & 0x7f) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);
        return str_pad((string) ($bin % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    public static function code(string $secret, int $time, int $digits = 6): string
    {
        return self::hotp(self::base32Decode($secret), intdiv($time, self::PERIOD), $digits);
    }

    /**
     * Accepts the current step ±1 (clock drift). Returns the matched time step, or null.
     * Callers store the step and reject steps ≤ the last used one (no replay).
     */
    public static function verify(string $secret, string $code, int $time, int $lastStep = -1): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (!preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        $key = self::base32Decode($secret);
        $now = intdiv($time, self::PERIOD);
        foreach ([$now - 1, $now, $now + 1] as $step) {
            if ($step > $lastStep && hash_equals(self::hotp($key, $step), $code)) {
                return $step;
            }
        }
        return null;
    }

    /** otpauth:// URI for the QR code. */
    public static function uri(string $secret, string $account, string $issuer = 'Horse & Mind'): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode($account)
            . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=' . self::PERIOD;
    }

    public static function base32Encode(string $bin): string
    {
        $bits = '';
        foreach (str_split($bin) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::B32[bindec(str_pad($chunk, 5, '0'))];
        }
        return $out;
    }

    public static function base32Decode(string $b32): string
    {
        $b32 = strtoupper(preg_replace('/[\s=]/', '', $b32) ?? '');
        $bits = '';
        foreach (str_split($b32) as $c) {
            $i = strpos(self::B32, $c);
            if ($i === false) {
                throw new InvalidArgumentException('invalid base32');
            }
            $bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }
}
