<?php
declare(strict_types=1);

/**
 * «In Kalender eintragen» for appointments (owner, 9 Dec 2026): the same event as the .ics attachment,
 * also as a signed download link (Apple Kalender on Mac/iPhone, Outlook on Windows open it directly)
 * and as a Google Calendar link – in both mails and on the thank-you page.
 * Two versions: 'c' = for the client, 's' = for Manuela (client's name, phone and message in it).
 * The link holds no personal data, only the booking number and an HMAC (config secret_key).
 */
final class Calendar
{
    public function __construct(private App $app) {}

    /** @return array{ics:string,google:string}|null null without secret_key (then only the attachment) */
    public function links(array $b, array $c, string $who): ?array
    {
        $token = $this->token((int) $b['id'], $who);
        if ($token === null) {
            return null;
        }
        $e = $this->event($b, $c, $who);
        $from = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', (string) $b['start'], new DateTimeZone('Europe/Zurich'));
        $to = $from->modify('+' . $e['minutes'] . ' minutes');
        $google = 'https://calendar.google.com/calendar/render?' . http_build_query([
            'action' => 'TEMPLATE',
            'text' => $e['summary'],
            'dates' => $from->format('Ymd\THis') . '/' . $to->format('Ymd\THis'),
            'ctz' => 'Europe/Zurich',
            'details' => $e['description'],
            'location' => $e['location'],
        ], '', '&', PHP_QUERY_RFC3986);
        return ['ics' => $this->site() . '/api/calendar/' . $token . '.ics', 'google' => $google];
    }

    /** The .ics file (attachment and download). */
    public function ics(array $b, array $c, string $who): string
    {
        $e = $this->event($b, $c, $who);
        $from = $this->app->config['mail']['from'] ?? null;
        $organizer = $who === 'c' && !empty($from['email']) ? ['email' => $from['email'], 'name' => 'Manuela Pattynama'] : null;
        $uid = 'booking-' . $b['id'] . ($who === 's' ? '-staff' : '') . '@horseandmind.ch';
        return Ics::event($uid, (string) $b['start'], $e['minutes'], $e['summary'], $e['description'], $e['location'], $organizer);
    }

    /** GET /calendar/{token}.ics */
    public function download(string $token): Response
    {
        $gone = new HttpError(404, 'Diesen Termin gibt es nicht (mehr).');
        if (!preg_match('/^(\d+)-([cs])-([a-f0-9]{24})$/', $token, $m) || !hash_equals((string) $this->token((int) $m[1], $m[2]), $token)) {
            throw $gone;
        }
        $db = $this->app->db();
        $b = $db->one("SELECT * FROM bookings WHERE id = ? AND kind = 'appointment' AND status <> 'abgesagt'", [(int) $m[1]]) ?? throw $gone;
        $c = $db->one('SELECT * FROM contacts WHERE id = ?', [$b['contact_id']]) ?? throw $gone;
        return new Response(200, [], [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="termin.ics"', // inline: iPhone and Mac Safari offer «Zum Kalender hinzufügen»
        ], $this->ics($b, $c, $m[2]));
    }

    /** @return array{minutes:int,summary:string,description:string,location:string} */
    private function event(array $b, array $c, string $who): array
    {
        $service = (string) $b['service'];
        $label = Notifications::SERVICES[$service] ?? $service;
        $call = $service === 'erstgespraech';
        $phone = trim((string) $c['phone']);
        if ($who === 's') {
            $name = trim($c['first_name'] . ' ' . $c['last_name']);
            $msg = trim((string) $b['message']);
            return [
                'minutes' => Slots::MINUTES[$service] ?? 60,
                'summary' => $label . ': ' . $name,
                'description' => "Telefon: {$phone}\nE-Mail: {$c['email']}" . ($msg !== '' ? "\n\n" . $msg : ''),
                'location' => $call ? 'Telefon ' . $phone : '',
            ];
        }
        return [
            'minutes' => Slots::MINUTES[$service] ?? 60,
            'summary' => ($call ? 'Erstgespräch' : $label) . ' mit Manuela Pattynama',
            'description' => $call
                ? 'Kostenloses Erstgespräch am Telefon. Manuela ruft dich an' . ($phone !== '' ? ' unter ' . $phone : '') . ".\nFragen oder verschieben: " . Notifications::PHONE
                : $label . ' bei Horse & Mind',
            'location' => $call ? 'Telefon' : '',
        ];
    }

    private function token(int $id, string $who): ?string
    {
        $key = base64_decode((string) ($this->app->config['secret_key'] ?? ''), true);
        if ($key === false || strlen($key) < 16) {
            return null;
        }
        return $id . '-' . $who . '-' . substr(hash_hmac('sha256', "calendar|{$id}|{$who}", $key), 0, 24);
    }

    private function site(): string
    {
        return rtrim((string) ($this->app->config['site_url'] ?? 'https://horseandmind.ch'), '/');
    }
}
