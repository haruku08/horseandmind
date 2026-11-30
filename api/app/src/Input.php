<?php
declare(strict_types=1);

/** Validation at the edge: known fields with max lengths, the rest goes to "details". */
final class Input
{
    /** Contact + booking fields that have columns of their own (max length per field). */
    public const FIELDS = [
        'firstName' => 100, 'lastName' => 100, 'email' => 190, 'phone' => 40,
        'street' => 150, 'zip' => 10, 'city' => 100, 'message' => 4000,
        'source' => 60, 'date' => 80, 'camp' => 80, 'service' => 40, 'start' => 16,
    ];
    /** Never stored. */
    private const DROP = ['company', 'children'];
    private const MAX_DETAILS = 8192;

    /** @return array<string,string> trimmed strings for every known field ('' when missing) */
    public static function fields(array $body): array
    {
        $out = [];
        foreach (self::FIELDS as $k => $max) {
            $v = $body[$k] ?? '';
            if (!is_scalar($v)) {
                throw new HttpError(400, 'Die Anfrage konnte nicht gelesen werden.');
            }
            $v = trim((string) $v);
            if (mb_strlen($v) > $max) {
                throw new HttpError(400, 'Eine Angabe ist zu lang. Bitte kürze sie.');
            }
            $out[$k] = $v;
        }
        $out['email'] = mb_strtolower($out['email']);
        if (!str_starts_with($out['source'], 'web:') || !preg_match('/^[a-z0-9:_-]+$/', $out['source'])) {
            $out['source'] = '';
        }
        return $out;
    }

    /** Same rules and messages as the demo backend. */
    public static function requireContact(array $f): void
    {
        if ($f['firstName'] === '' || $f['lastName'] === '') {
            throw new HttpError(400, 'Bitte gib deinen Vor- und Nachnamen an.');
        }
        if (!preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $f['email'])) {
            throw new HttpError(400, 'Bitte prüfe deine E-Mail-Adresse.');
        }
    }

    /** Honeypot "company" filled → bot. */
    public static function isBot(array $body): bool
    {
        return isset($body['company']) && trim((string) (is_scalar($body['company']) ? $body['company'] : 'x')) !== '';
    }

    /** Everything else the form sent (e.g. agb, privacy, interest); "on" → true. */
    public static function details(array $body): array
    {
        $d = [];
        foreach ($body as $k => $v) {
            if (!is_string($k) || isset(self::FIELDS[$k]) || in_array($k, self::DROP, true)) {
                continue;
            }
            if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,39}$/', $k)) {
                throw new HttpError(400, 'Die Anfrage konnte nicht gelesen werden.');
            }
            $d[$k] = $v === 'on' ? true : $v;
        }
        if (strlen((string) json_encode($d, JSON_UNESCAPED_UNICODE)) > self::MAX_DETAILS) {
            throw new HttpError(400, 'Eine Angabe ist zu lang. Bitte kürze sie.');
        }
        return $d;
    }

    /**
     * Children from the camp form: [{name, age, notes}], at most 4.
     * @return list<array{name:string,age:?int,notes:string}>
     */
    public static function children(mixed $list): array
    {
        if (!is_array($list)) {
            return [];
        }
        $out = [];
        foreach (array_slice($list, 0, 4) as $c) {
            if (!is_array($c)) {
                continue;
            }
            $name = trim((string) (is_scalar($c['name'] ?? null) ? $c['name'] : ''));
            $notes = trim((string) (is_scalar($c['notes'] ?? null) ? $c['notes'] : ''));
            $age = $c['age'] ?? '';
            if ($name === '') {
                continue;
            }
            if (mb_strlen($name) > 100 || mb_strlen($notes) > 500) {
                throw new HttpError(400, 'Eine Angabe ist zu lang. Bitte kürze sie.');
            }
            $age = is_numeric($age) && (int) $age >= 0 && (int) $age <= 18 ? (int) $age : null;
            $out[] = ['name' => $name, 'age' => $age, 'notes' => $notes];
        }
        return $out;
    }
}
