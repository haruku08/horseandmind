<?php
declare(strict_types=1);

/**
 * Which emails a booking triggers, and their texts (Swiss German, «du», no ß).
 * queueFor() runs inside the booking transaction; the Outbox sends after the commit.
 * Texts drafted 6 Dec 2026 – Manuela reviews them before the forms switch from Zoho.
 */
final class Notifications
{
    public const SIGNATURE = "Herzliche Grüsse\nManuela\n\nManuela Pattynama\nHorse & Mind – pferdegestütztes Coaching\n+41 76 507 78 37 · horseandmind.ch";
    public const SERVICES = ['erstgespraech' => 'Erstgespräch', 'coaching' => 'Coaching', 'reitpaedagogik' => 'Reitpädagogik'];
    private const WEEKDAYS = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];

    public function __construct(private App $app, private Outbox $outbox) {}

    /** Queue the customer mail (if any) and the staff alerts for one booking. */
    public function queueFor(int $bookingId): void
    {
        $db = $this->app->db();
        $b = $db->one('SELECT * FROM bookings WHERE id = ?', [$bookingId]) ?? throw new InvalidArgumentException('no booking');
        $c = $db->one('SELECT * FROM contacts WHERE id = ?', [$b['contact_id']]);
        $offer = $b['offer_id'] ? $db->one('SELECT * FROM offers WHERE id = ?', [$b['offer_id']]) : null;
        $kids = $db->all(
            'SELECT c.name, c.notes, bc.age_at_booking AS age FROM booking_children bc JOIN children c ON c.id = bc.child_id WHERE bc.booking_id = ? ORDER BY c.id',
            [$bookingId]
        );

        $customer = match ($b['kind']) {
            'camp', 'group' => $this->camp($b, $c, $offer, $kids),
            'interest' => $this->interest($c, $kids),
            'appointment' => $this->appointment($b, $c),
            default => null,
        };
        $from = $this->app->config['mail']['from'] ?? [];
        if ($customer) {
            $this->outbox->queue($customer + [
                'booking_id' => $bookingId,
                'to_email' => $c['email'],
                'to_name' => trim($c['first_name'] . ' ' . $c['last_name']),
                'reply_to' => (string) ($from['email'] ?? ''),
                'body_html' => self::html($customer['body_text']),
            ]);
        }
        $alert = $this->alert($b, $c, $offer, $kids);
        foreach ((array) ($this->app->config['mail']['alerts'] ?? []) as $to) {
            $this->outbox->queue($alert + [
                'kind' => 'staff.alert',
                'booking_id' => $bookingId,
                'to_email' => (string) $to,
                'reply_to' => $c['email'],
                'body_html' => self::html($alert['body_text']),
            ]);
        }
    }

    private function camp(array $b, array $c, ?array $offer, array $kids): array
    {
        $wait = (int) $b['waitlist'] === 1;
        $o = $offer ?? [];
        $facts = [
            'Camp' => $o['title'] ?? '',
            'Datum' => self::dateRange($o['date_from'] ?? null, $o['date_to'] ?? null),
            'Zeit' => !empty($o['time_from']) ? $o['time_from'] . '–' . $o['time_to'] . ' Uhr' : '',
            'Kinder' => self::kidList($kids),
            'Preis' => isset($o['price_chf']) ? 'CHF ' . $o['price_chf'] . ' pro Kind' : '',
        ];
        $intro = $wait
            ? "Danke für deine Anmeldung! Das Camp ist im Moment leider voll – du stehst mit deiner Anmeldung auf der Warteliste. Sobald ein Platz frei wird, melde ich mich bei dir."
            : "Danke für deine Anmeldung! Sie ist bei mir angekommen. Ich melde mich in den nächsten Tagen mit den weiteren Infos zum Camp.";
        return [
            'kind' => $wait ? 'camp.waitlist' : 'camp.confirmation',
            'subject' => ($wait ? 'Warteliste: ' : 'Deine Anmeldung: ') . ($o['title'] ?? 'Camp') . ' (' . self::dateRange($o['date_from'] ?? null, $o['date_to'] ?? null) . ')',
            'body_text' => self::hello($c) . "\n\n" . $intro . "\n\n" . self::facts($facts) . "\n\nHast du Fragen? Antworte einfach auf diese E-Mail.\n\n" . self::SIGNATURE,
        ];
    }

    private function interest(array $c, array $kids): array
    {
        $kidLine = $kids ? "\n\n" . self::facts(['Kinder' => self::kidList($kids)]) : '';
        return [
            'kind' => 'camp.interest',
            'subject' => 'Danke für dein Interesse an den Camps',
            'body_text' => self::hello($c) . "\n\nDanke für dein Interesse an den Camps! Sobald die nächsten Daten feststehen, melde ich mich bei dir." . $kidLine
                . "\n\nHast du Fragen? Antworte einfach auf diese E-Mail.\n\n" . self::SIGNATURE,
        ];
    }

    private function appointment(array $b, array $c): array
    {
        $service = (string) $b['service'];
        $label = self::SERVICES[$service] ?? $service;
        $minutes = Slots::MINUTES[$service] ?? 60;
        [$date, $time] = explode('T', (string) $b['start']);
        $end = (new DateTimeImmutable((string) $b['start']))->modify("+$minutes minutes")->format('H:i');
        $phoneCall = $service === 'erstgespraech';
        $facts = [
            'Termin' => $phoneCall ? 'Kostenloses Erstgespräch' : $label,
            'Datum' => self::date($date),
            'Zeit' => "{$time}–{$end} Uhr",
            'Wo' => $phoneCall ? 'Am Telefon' : '',
        ];
        $how = '';
        if ($phoneCall) {
            $how = $c['phone'] !== ''
                ? "\n\nIch rufe dich zur vereinbarten Zeit unter " . $c['phone'] . ' an.'
                : "\n\nBitte antworte kurz mit deiner Telefonnummer, damit ich dich anrufen kann.";
        }
        $from = $this->app->config['mail']['from'] ?? null;
        $ics = Ics::event(
            'booking-' . $b['id'] . '@horseandmind.ch',
            (string) $b['start'],
            $minutes,
            ($phoneCall ? 'Erstgespräch' : $label) . ' mit Manuela Pattynama',
            $phoneCall ? 'Kostenloses Erstgespräch am Telefon. Manuela ruft dich an.' : $label . ' bei Horse & Mind',
            $phoneCall ? 'Telefon' : '',
            !empty($from['email']) ? ['email' => $from['email'], 'name' => 'Manuela Pattynama'] : null
        );
        return [
            'kind' => 'appointment.confirmation',
            'subject' => 'Dein ' . ($phoneCall ? 'Erstgespräch' : $label) . ' am ' . self::date($date) . ' um ' . $time . ' Uhr',
            'body_text' => self::hello($c) . "\n\nDanke für deine Buchung! Hier sind die Angaben:\n\n" . self::facts($facts) . $how
                . "\n\nIm Anhang findest du den Termin für deinen Kalender.\n\nFalls du den Termin verschieben oder absagen musst, antworte einfach auf diese E-Mail.\n\n" . self::SIGNATURE,
            'attachments' => [['name' => 'termin.ics', 'type' => 'text/calendar; method=PUBLISH; charset=UTF-8', 'content' => $ics]],
        ];
    }

    private function alert(array $b, array $c, ?array $offer, array $kids): array
    {
        $name = trim($c['first_name'] . ' ' . $c['last_name']);
        $o = $offer ?? [];
        switch ($b['kind']) {
            case 'camp':
            case 'group':
                $subject = 'Neue Camp-Anmeldung: ' . ($o['title'] ?? '') . ' ' . self::dateRange($o['date_from'] ?? null, $o['date_to'] ?? null) . ' – ' . $name . ((int) $b['waitlist'] ? ' (Warteliste)' : '');
                break;
            case 'interest':
                $subject = 'Neues Camp-Interesse – ' . $name;
                break;
            case 'appointment':
                [$d, $t] = explode('T', (string) $b['start']);
                $subject = 'Neuer Termin: ' . (self::SERVICES[$b['service']] ?? $b['service']) . ' ' . self::date($d) . ' ' . $t . ' – ' . $name;
                break;
            default:
                $subject = 'Neue Nachricht – ' . $name;
        }
        $address = trim($c['street'] . ', ' . trim($c['zip'] . ' ' . $c['city']), ', ');
        $facts = [
            'Name' => $name,
            'E-Mail' => $c['email'],
            'Telefon' => $c['phone'],
            'Adresse' => $address,
        ];
        if ($offer) {
            $facts['Camp'] = ($o['title'] ?? '') . ', ' . self::dateRange($o['date_from'] ?? null, $o['date_to'] ?? null) . ((int) $b['waitlist'] ? ' – WARTELISTE' : '');
        }
        if ($b['kind'] === 'appointment') {
            [$d, $t] = explode('T', (string) $b['start']);
            $facts['Termin'] = (self::SERVICES[$b['service']] ?? $b['service']) . ', ' . self::date($d) . ', ' . $t . ' Uhr';
        }
        $lines = [self::facts($facts)];
        foreach ($kids as $k) {
            $lines[] = 'Kind: ' . $k['name'] . ($k['age'] !== null ? ' (' . $k['age'] . ')' : '') . (trim((string) $k['notes']) !== '' ? "\n  Hinweise: " . trim((string) $k['notes']) : '');
        }
        if (trim((string) $b['message']) !== '') {
            $lines[] = "Nachricht:\n" . trim((string) $b['message']);
        }
        $details = json_decode((string) $b['details'], true) ?: [];
        if ($details) {
            $d = [];
            foreach ($details as $k => $v) {
                $d[] = $k . ': ' . (is_bool($v) ? ($v ? 'Ja' : 'Nein') : (is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE)));
            }
            $lines[] = "Weitere Angaben:\n" . implode("\n", $d);
        }
        $site = rtrim((string) ($this->app->config['site_url'] ?? 'https://horseandmind.ch'), '/');
        $lines[] = 'Quelle: ' . ($b['source'] ?: '–') . ' · Buchung #' . $b['id'] . "\nCRM: " . $site . '/admin/';
        $lines[] = 'Antworten auf diese E-Mail gehen direkt an ' . $name . '.';
        $alert = ['subject' => $subject, 'body_text' => implode("\n\n", $lines)];
        if ($b['kind'] === 'appointment') {
            $minutes = Slots::MINUTES[$b['service']] ?? 60;
            $alert['attachments'] = [[
                'name' => 'termin.ics',
                'type' => 'text/calendar; method=PUBLISH; charset=UTF-8',
                'content' => Ics::event('booking-' . $b['id'] . '-staff@horseandmind.ch', (string) $b['start'], $minutes,
                    (self::SERVICES[$b['service']] ?? $b['service']) . ': ' . $name,
                    "Telefon: {$c['phone']}\nE-Mail: {$c['email']}" . (trim((string) $b['message']) !== '' ? "\n\n" . trim((string) $b['message']) : ''),
                    $b['service'] === 'erstgespraech' ? 'Telefon ' . $c['phone'] : ''),
            ]];
        }
        return $alert;
    }

    private static function hello(array $c): string
    {
        return 'Hallo' . ($c['first_name'] !== '' ? ' ' . $c['first_name'] : '');
    }

    private static function kidList(array $kids): string
    {
        return implode(', ', array_map(fn ($k) => $k['name'] . ($k['age'] !== null ? ' (' . $k['age'] . ')' : ''), $kids));
    }

    /** "Label: value" lines, empty values left out. */
    private static function facts(array $facts): string
    {
        $out = [];
        foreach ($facts as $k => $v) {
            if (trim((string) $v) !== '') {
                $out[] = $k . ': ' . $v;
            }
        }
        return implode("\n", $out);
    }

    /** "Mo, 13.7.2026" */
    public static function date(?string $ymd): string
    {
        if (!$ymd || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd)) {
            return '';
        }
        $d = new DateTimeImmutable($ymd);
        return self::WEEKDAYS[(int) $d->format('w')] . ', ' . $d->format('j.n.Y');
    }

    /** "Mo, 13.7. – Do, 16.7.2026" (or one date) */
    public static function dateRange(?string $from, ?string $to): string
    {
        if (!$from) {
            return '';
        }
        if (!$to || $to === $from) {
            return self::date($from);
        }
        $a = new DateTimeImmutable($from);
        return self::WEEKDAYS[(int) $a->format('w')] . ', ' . $a->format('j.n.') . ($a->format('Y') !== substr($to, 0, 4) ? $a->format('Y') : '') . ' – ' . self::date($to);
    }

    /** Plain text → simple HTML (escaped; paragraphs; no images, no tracking). */
    public static function html(string $text): string
    {
        $paras = array_map(
            fn ($p) => '<p style="margin:0 0 16px">' . nl2br(htmlspecialchars($p, ENT_QUOTES | ENT_HTML5, 'UTF-8'), false) . '</p>',
            preg_split("/\n{2,}/", trim($text)) ?: []
        );
        return '<!doctype html><html lang="de-CH"><head><meta charset="utf-8"></head>'
            . '<body style="margin:0;padding:24px;background:#FFF8F7;color:#262318;font:16px/1.5 -apple-system,\'Segoe UI\',Helvetica,Arial,sans-serif">'
            . '<div style="max-width:560px;margin:0 auto">' . implode('', $paras) . '</div></body></html>';
    }
}
