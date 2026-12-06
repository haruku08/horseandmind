<?php
declare(strict_types=1);

/** CHF amounts: stored as Rappen (int), sent to the CRM as CHF numbers. */
final class Money
{
    /** "360", "360.50", 360, "1'080" → 36000 / 36050 / 108000; '' or null → null. Throws HttpError on nonsense. */
    public static function parse(mixed $v): ?int
    {
        if ($v === null || $v === '') {
            return null;
        }
        $s = str_replace(["'", '’', ' ', 'CHF', 'chf'], '', (string) $v);
        $s = str_replace(',', '.', $s);
        if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $s)) {
            throw new HttpError(400, 'Bitte gib einen Betrag in CHF ein, z. B. 360 oder 360.50.');
        }
        return (int) round((float) $s * 100);
    }

    /** Whole francs as int (720), otherwise with Rappen (360.5). */
    public static function chf(?int $rp): int|float|null
    {
        return $rp === null ? null : ($rp % 100 === 0 ? intdiv($rp, 100) : $rp / 100);
    }
}
