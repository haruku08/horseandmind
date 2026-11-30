<?php
declare(strict_types=1);

/** Camps (fixed dates) and weekly groups, with seats and waitlist. */
final class Offers
{
    public const STATUSES = ['auto', 'waitlist', 'full', 'closed'];

    public function __construct(private Db $db) {}

    /**
     * Upsert camps from camps.json by slug. Dates, texts and price follow the file;
     * seats and status are taken from the file only when the offer is new (afterwards the admin owns them).
     * Never deletes.
     *
     * @param list<array<string,mixed>> $camps
     * @return array{created:int,updated:int}
     */
    public function syncCamps(array $camps): array
    {
        $created = $updated = 0;
        foreach ($camps as $c) {
            $slug = (string) ($c['id'] ?? '');
            if (!preg_match('/^[a-z0-9-]{1,80}$/', $slug)) {
                continue;
            }
            [$from, $to] = self::parseTime((string) ($c['time'] ?? ''));
            $content = [
                'type' => 'camp',
                'title' => mb_substr((string) ($c['title'] ?? $slug), 0, 150),
                'camp' => (string) ($c['camp'] ?? ''),
                'date_from' => (string) ($c['start'] ?? ''),
                'date_to' => (string) ($c['end'] ?? $c['start'] ?? ''),
                'time_from' => $from,
                'time_to' => $to,
                'price_chf' => isset($c['price']) && is_numeric($c['price']) ? (int) $c['price'] : null,
            ];
            $existing = $this->db->one('SELECT id FROM offers WHERE slug = ?', [$slug]);
            if ($existing) {
                $this->db->update('offers', (int) $existing['id'], $content);
                $updated++;
            } else {
                $status = in_array($c['status'] ?? '', self::STATUSES, true) ? $c['status'] : 'auto';
                $seats = isset($c['seats']) && is_numeric($c['seats']) ? (int) $c['seats'] : null;
                $this->db->insert('offers', $content + ['slug' => $slug, 'status' => $status, 'seats' => $seats]);
                $created++;
            }
        }
        return ['created' => $created, 'updated' => $updated];
    }

    /** "08.30–11.30" → ["08:30", "11:30"] */
    public static function parseTime(string $s): array
    {
        if (preg_match('/(\d{1,2})[.:](\d{2})\s*[–-]\s*(\d{1,2})[.:](\d{2})/u', $s, $m)) {
            return [sprintf('%02d:%s', $m[1], $m[2]), sprintf('%02d:%s', $m[3], $m[4])];
        }
        return [null, null];
    }

    public function bySlug(string $slug): ?array
    {
        return $this->db->one('SELECT * FROM offers WHERE slug = ?', [$slug]);
    }

    /** Children on confirmed (not waitlisted, not cancelled) bookings. */
    public function seatsTaken(int $offerId): int
    {
        return (int) $this->db->value(
            "SELECT COUNT(*) FROM booking_children bc JOIN bookings b ON b.id = bc.booking_id
             WHERE b.offer_id = ? AND b.waitlist = 0 AND b.status <> 'abgesagt'",
            [$offerId]
        );
    }

    public function seatsLeft(array $offer): ?int
    {
        if ($offer['seats'] === null) {
            return null;
        }
        return max(0, (int) $offer['seats'] - $this->seatsTaken((int) $offer['id']));
    }

    /** Public list: upcoming camps (until their last day) and open weekly groups. */
    public function upcoming(string $today): array
    {
        $rows = $this->db->all(
            "SELECT * FROM offers WHERE status <> 'closed' AND (type = 'group' OR date_to >= ?) ORDER BY date_from, weekday, time_from",
            [$today]
        );
        return array_map(fn ($o) => [
            'id' => $o['slug'],
            'type' => $o['type'],
            'title' => $o['title'],
            'camp' => $o['camp'],
            'start' => $o['date_from'],
            'end' => $o['date_to'],
            'weekday' => $o['weekday'] === null ? null : (int) $o['weekday'],
            'time' => $o['time_from'] ? $o['time_from'] . '–' . $o['time_to'] : null,
            'status' => $o['status'],
            'seatsLeft' => $this->seatsLeft($o),
        ], $rows);
    }
}
