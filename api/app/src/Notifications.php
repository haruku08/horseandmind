<?php
declare(strict_types=1);

/**
 * Which emails a booking triggers, and their content (Swiss German, «du», no ß).
 * Wording follows Manuela's own confirmation mails from the old site (6 Dec 2026), with the
 * booking details added; rendered as text + HTML by MailLayout.
 * queueFor() runs inside the booking transaction; the Outbox sends after the commit.
 */
final class Notifications
{
    public const PHONE = '+41 76 507 78 37';
    public const PHONE_TEL = 'tel:+41765077837';
    public const SIGNATURE = "Freue mich auf dich und bis bald.\n\nLieber Gruss,\nManuela Pattynama";
    public const FOOTER = "Horse & Mind · Manuela Pattynama\nHegifeldstrasse 6B, 8404 Winterthur · horseandmind.ch";
    public const SERVICES = ['erstgespraech' => 'Erstgespräch', 'coaching' => 'Coaching', 'reitpaedagogik' => 'Reitpädagogik'];
    private const WEEKDAYS = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
    /** Readable labels for form fields that land in bookings.details. */
    private const DETAIL_LABELS = ['agb' => 'AGB akzeptiert', 'privacy' => 'Datenschutz akzeptiert'];

    public function __construct(private App $app, private Outbox $outbox) {}

    /** Queue the customer mail (if any) and/or the staff alerts for one booking. */
    public function queueFor(int $bookingId, bool $customerMail = true, bool $staffAlerts = true): void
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
        if ($customer && $customerMail) {
            $this->outbox->queue([
                'kind' => $customer['kind'],
                'booking_id' => $bookingId,
                'to_email' => $c['email'],
                'to_name' => trim($c['first_name'] . ' ' . $c['last_name']),
                'reply_to' => (string) ($from['email'] ?? ''),
                'subject' => $customer['subject'],
                'body_text' => MailLayout::text($customer),
                'body_html' => MailLayout::html($customer, self::FOOTER),
                'attachments' => $customer['attachments'] ?? [],
            ]);
        }
        if (!$staffAlerts) {
            return;
        }
        $alert = $this->alert($b, $c, $offer, $kids);
        foreach ((array) ($this->app->config['mail']['alerts'] ?? []) as $to) {
            $this->outbox->queue([
                'kind' => 'staff.alert',
                'booking_id' => $bookingId,
                'to_email' => (string) $to,
                'reply_to' => $c['email'],
                'subject' => $alert['subject'],
                'body_text' => MailLayout::text($alert),
                'body_html' => MailLayout::html($alert, 'Automatischer Hinweis der Website horseandmind.ch'),
                'attachments' => $alert['attachments'] ?? [],
            ]);
        }
    }

    /**
     * Example of every mail with made-up data, for the live test (POST /_mailtest) – no bookings are created.
     * @return list<array> content arrays incl. kind, subject, attachments
     */
    public function samples(): array
    {
        $c = ['first_name' => 'Sandra', 'last_name' => 'Test', 'email' => 'test@example.ch', 'phone' => '+41 79 000 00 00', 'street' => 'Musterweg 1', 'zip' => '8400', 'city' => 'Winterthur'];
        $offer = ['title' => 'Das Land der Gefühle', 'date_from' => '2027-04-19', 'date_to' => '2027-04-22', 'time_from' => '08:30', 'time_to' => '11:30', 'price_chf' => 360];
        $kids = [['name' => 'Mia', 'age' => 8, 'notes' => 'Pollenallergie'], ['name' => 'Noah', 'age' => 6, 'notes' => '']];
        $b = ['id' => 0, 'kind' => 'camp', 'waitlist' => 0, 'service' => null, 'start' => null, 'source' => 'test', 'message' => 'Testnachricht', 'details' => '{"agb":true,"privacy":true}'];
        $appt = ['kind' => 'appointment', 'service' => 'erstgespraech', 'start' => '2027-03-02T14:00'] + $b;
        $alert = $this->alert($b, $c, $offer, $kids) + ['kind' => 'staff.alert'];
        $alertAppt = $this->alert($appt, $c, null, []) + ['kind' => 'staff.alert'];
        return [
            $this->camp($b, $c, $offer, $kids),
            $this->camp(['waitlist' => 1] + $b, $c, $offer, $kids),
            $this->interest($c, $kids),
            $this->appointment($appt, $c),
            $alert,
            $alertAppt,
        ];
    }

    private function camp(array $b, array $c, ?array $offer, array $kids): array
    {
        $wait = (int) $b['waitlist'] === 1;
        $o = $offer ?? [];
        $title = (string) ($o['title'] ?? 'Camp');
        $dates = self::dateRange($o['date_from'] ?? null, $o['date_to'] ?? null);
        return [
            'kind' => $wait ? 'camp.waitlist' : 'camp.confirmation',
            'subject' => ($wait ? 'Warteliste: ' : 'Anmeldebestätigung: ') . $title . ' (' . $dates . ')',
            'chip' => $wait ? ['Warteliste', 'warning'] : ['Anmeldung erhalten', 'success'],
            'heading' => $wait ? 'Du stehst auf der Warteliste.' : 'Danke für deine Anmeldung.',
            'intro' => [self::hello($c), 'danke für deine Anmeldung für:'],
            'details' => [
                ['Camp', $title],
                ['Datum', $dates],
                ['Zeit', !empty($o['time_from']) ? $o['time_from'] . '–' . $o['time_to'] . ' Uhr' : ''],
                ['Kinder', self::kidList($kids)],
                ['Preis', isset($o['price_chf']) ? 'CHF ' . $o['price_chf'] . ' pro Kind' : ''],
            ],
            'after' => [
                $wait ? 'Das Camp ist im Moment leider ausgebucht – du stehst auf der Warteliste. Sobald ein Platz frei wird, melde ich mich bei dir.'
                      : 'Ich werde dich so bald als möglich kontaktieren.',
                'Falls du Fragen zum Camp hast, kannst du mich telefonisch erreichen unter ' . self::PHONE . '.',
            ],
            'button' => ['Manuela anrufen', self::PHONE_TEL],
            'signature' => self::SIGNATURE,
        ];
    }

    private function interest(array $c, array $kids): array
    {
        return [
            'kind' => 'camp.interest',
            'subject' => 'Danke für dein Interesse an den Camps',
            'chip' => ['Interesse vorgemerkt', 'rose'],
            'heading' => 'Schön, dass du dabei sein möchtest.',
            'intro' => [self::hello($c), 'danke für dein Interesse an den Camps!'],
            'details' => [['Kinder', self::kidList($kids)]],
            'after' => [
                'Sobald die nächsten Daten feststehen, melde ich mich bei dir.',
                'Falls du Fragen zu den Camps hast, kannst du mich telefonisch erreichen unter ' . self::PHONE . '.',
            ],
            'button' => ['Manuela anrufen', self::PHONE_TEL],
            'signature' => self::SIGNATURE,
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
        $name = $phoneCall ? 'Erstgespräch' : $label;
        $after = [];
        if ($phoneCall) {
            $after[] = $c['phone'] !== ''
                ? 'Ich rufe dich zur vereinbarten Zeit unter ' . $c['phone'] . ' an.'
                : 'Bitte antworte kurz mit deiner Telefonnummer, damit ich dich anrufen kann.';
        }
        $after[] = 'Im Anhang findest du den Termin für deinen Kalender.';
        $after[] = 'Falls du den Termin verschieben musst oder Fragen hast, kannst du mich telefonisch erreichen unter ' . self::PHONE . ' oder einfach auf diese E-Mail antworten.';
        $from = $this->app->config['mail']['from'] ?? null;
        $ics = Ics::event(
            'booking-' . $b['id'] . '@horseandmind.ch',
            (string) $b['start'],
            $minutes,
            $name . ' mit Manuela Pattynama',
            $phoneCall ? 'Kostenloses Erstgespräch am Telefon. Manuela ruft dich an.' : $label . ' bei Horse & Mind',
            $phoneCall ? 'Telefon' : '',
            !empty($from['email']) ? ['email' => $from['email'], 'name' => 'Manuela Pattynama'] : null
        );
        return [
            'kind' => 'appointment.confirmation',
            'subject' => 'Anmeldebestätigung: ' . $name . ' am ' . self::date($date) . ' um ' . $time . ' Uhr',
            'chip' => ['Termin bestätigt', 'success'],
            'heading' => 'Dein ' . $name . ' ist eingetragen.',
            'intro' => [self::hello($c), 'danke für deine Anmeldung für:'],
            'details' => [
                ['Termin', $phoneCall ? 'Kostenloses Erstgespräch' : $label],
                ['Datum', self::date($date)],
                ['Zeit', "{$time}–{$end} Uhr"],
                ['Wo', $phoneCall ? 'Am Telefon' : ''],
            ],
            'after' => $after,
            'signature' => self::SIGNATURE,
            'attachments' => [['name' => 'termin.ics', 'type' => 'text/calendar; method=PUBLISH; charset=UTF-8', 'content' => $ics]],
        ];
    }

    private function alert(array $b, array $c, ?array $offer, array $kids): array
    {
        $name = trim($c['first_name'] . ' ' . $c['last_name']);
        $o = $offer ?? [];
        $dates = self::dateRange($o['date_from'] ?? null, $o['date_to'] ?? null);
        $wait = (int) $b['waitlist'] === 1;
        $chip = ['Neu', 'info'];
        switch ($b['kind']) {
            case 'camp':
            case 'group':
                $subject = 'Neue Camp-Anmeldung: ' . ($o['title'] ?? '') . ' ' . $dates . ' – ' . $name . ($wait ? ' (Warteliste)' : '');
                $heading = 'Neue Camp-Anmeldung.';
                $chip = $wait ? ['Warteliste', 'warning'] : ['Neu', 'info'];
                break;
            case 'interest':
                $subject = 'Neues Camp-Interesse – ' . $name;
                $heading = 'Neues Camp-Interesse.';
                break;
            case 'appointment':
                [$d, $t] = explode('T', (string) $b['start']);
                $subject = 'Neuer Termin: ' . (self::SERVICES[$b['service']] ?? $b['service']) . ' ' . self::date($d) . ' ' . $t . ' – ' . $name;
                $heading = 'Neuer Termin gebucht.';
                break;
            default:
                $subject = 'Neue Nachricht – ' . $name;
                $heading = 'Neue Nachricht.';
        }
        $details = [
            ['Name', $name],
            ['E-Mail', $c['email']],
            ['Telefon', $c['phone']],
            ['Adresse', trim($c['street'] . ', ' . trim($c['zip'] . ' ' . $c['city']), ', ')],
        ];
        if ($offer) {
            $details[] = ['Camp', ($o['title'] ?? '') . ', ' . $dates . ($wait ? ' – WARTELISTE' : '')];
        }
        if ($b['kind'] === 'appointment') {
            [$d, $t] = explode('T', (string) $b['start']);
            $details[] = ['Termin', (self::SERVICES[$b['service']] ?? $b['service']) . ', ' . self::date($d) . ', ' . $t . ' Uhr'];
        }
        foreach ($kids as $k) {
            $details[] = ['Kind', $k['name'] . ($k['age'] !== null ? ' (' . $k['age'] . ')' : '') . (trim((string) $k['notes']) !== '' ? "\nHinweise: " . trim((string) $k['notes']) : '')];
        }
        $details[] = ['Nachricht', trim((string) $b['message'])];
        foreach (json_decode((string) $b['details'], true) ?: [] as $k => $v) {
            $details[] = [self::DETAIL_LABELS[$k] ?? (string) $k, is_bool($v) ? ($v ? 'Ja' : 'Nein') : (is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE))];
        }
        $details[] = ['Quelle', ($b['source'] ?: '–') . ' · Buchung #' . $b['id']];
        $site = rtrim((string) ($this->app->config['site_url'] ?? 'https://horseandmind.ch'), '/');
        $alert = [
            'subject' => $subject,
            'chip' => $chip,
            'heading' => $heading,
            'details' => $details,
            'after' => ['Antworten auf diese E-Mail gehen direkt an ' . $name . '.'],
            'button' => ['Im CRM öffnen', $site . '/admin/'],
        ];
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
        return 'Hi' . ($c['first_name'] !== '' ? ' ' . $c['first_name'] : '') . ',';
    }

    private static function kidList(array $kids): string
    {
        return implode(', ', array_map(fn ($k) => $k['name'] . ($k['age'] !== null ? ' (' . $k['age'] . ')' : ''), $kids));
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
}
