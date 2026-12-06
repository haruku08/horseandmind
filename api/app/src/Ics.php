<?php
declare(strict_types=1);

/** One calendar event as an .ics file (RFC 5545), times in Europe/Zurich. */
final class Ics
{
    /**
     * @param string $start local Swiss time "YYYY-MM-DDTHH:MM"
     * @param array{email:string,name?:string}|null $organizer
     */
    public static function event(string $uid, string $start, int $minutes, string $summary, string $description, string $location, ?array $organizer = null, int $now = 0): string
    {
        $tz = new DateTimeZone('Europe/Zurich');
        $from = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $start, $tz);
        if (!$from) {
            throw new InvalidArgumentException('invalid start');
        }
        $to = $from->modify("+$minutes minutes");
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Horse & Mind//Buchung//DE',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VTIMEZONE',
            'TZID:Europe/Zurich',
            'BEGIN:DAYLIGHT',
            'TZOFFSETFROM:+0100',
            'TZOFFSETTO:+0200',
            'TZNAME:CEST',
            'DTSTART:19700329T020000',
            'RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU',
            'END:DAYLIGHT',
            'BEGIN:STANDARD',
            'TZOFFSETFROM:+0200',
            'TZOFFSETTO:+0100',
            'TZNAME:CET',
            'DTSTART:19701025T030000',
            'RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU',
            'END:STANDARD',
            'END:VTIMEZONE',
            'BEGIN:VEVENT',
            'UID:' . self::text($uid),
            'DTSTAMP:' . gmdate('Ymd\THis\Z', $now ?: time()),
            'DTSTART;TZID=Europe/Zurich:' . $from->format('Ymd\THis'),
            'DTEND;TZID=Europe/Zurich:' . $to->format('Ymd\THis'),
            'SUMMARY:' . self::text($summary),
            'DESCRIPTION:' . self::text($description),
            'LOCATION:' . self::text($location),
        ];
        if ($organizer) {
            $cn = trim((string) ($organizer['name'] ?? ''));
            $lines[] = 'ORGANIZER' . ($cn !== '' ? ';CN="' . str_replace(['"', "\r", "\n"], '', $cn) . '"' : '') . ':mailto:' . Mailer::email($organizer['email']);
        }
        $lines[] = 'STATUS:CONFIRMED';
        $lines[] = 'BEGIN:VALARM';
        $lines[] = 'ACTION:DISPLAY';
        $lines[] = 'DESCRIPTION:' . self::text($summary);
        $lines[] = 'TRIGGER:-PT30M';
        $lines[] = 'END:VALARM';
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", array_map([self::class, 'fold'], $lines)) . "\r\n";
    }

    /** Escape TEXT values. */
    public static function text(string $s): string
    {
        $s = preg_replace("/\r\n|\r/", "\n", $s) ?? '';
        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], $s);
    }

    /** Lines longer than 75 octets continue on the next line after a space (never splitting a UTF-8 character). */
    public static function fold(string $line): string
    {
        $out = '';
        while (strlen($line) > 75) {
            $part = mb_strcut($line, 0, $out === '' ? 75 : 74, 'UTF-8');
            $out .= ($out === '' ? '' : "\r\n ") . $part;
            $line = substr($line, strlen($part));
        }
        return $out === '' ? $line : $out . "\r\n " . $line;
    }
}
