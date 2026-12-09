<?php
declare(strict_types=1);

/**
 * Free appointment times from the opening hours in the DB (port of freeSlots in mock-api.js).
 * The `appointments` module will add Google Calendar busy times on top.
 */
final class Slots
{
    /** Minutes per service; same examples as the demo until the real durations are known (site.json → services). */
    public const MINUTES = ['erstgespraech' => 15, 'coaching' => 60, 'reitpaedagogik' => 60];
    public const STEP = 30;
    public const MAX_DAYS = 60;

    /** @param array<string,int> $minutes */
    public function __construct(private Db $db, private array $minutes = self::MINUTES) {}

    public function knows(string $service): bool
    {
        return isset($this->minutes[$service]);
    }

    public function minutesOf(string $service): int
    {
        return $this->minutes[$service] ?? 60;
    }

    /** @return list<array{date:string,slots:list<string>}> starting tomorrow */
    public function free(string $service, int $days, string $today): array
    {
        $days = max(1, min($days ?: 21, self::MAX_DAYS));
        $dur = $this->minutesOf($service);
        $first = self::addDays($today, 1);
        $last = self::addDays($today, $days + 1);

        $hours = [];
        foreach ($this->db->all('SELECT weekday, time_from, time_to FROM availability ORDER BY time_from') as $h) {
            $hours[(int) $h['weekday']][] = [self::toMin($h['time_from']), self::toMin($h['time_to'])];
        }
        $blocked = array_column($this->db->all('SELECT day FROM blocked_days WHERE day >= ? AND day < ?', [$first, $last]), 'day');
        $taken = [];
        $rows = $this->db->all(
            "SELECT start, service FROM bookings WHERE kind = 'appointment' AND status <> 'abgesagt' AND start >= ? AND start < ?",
            [$first, $last]
        );
        foreach ($rows as $b) {
            $s = self::toMin(substr($b['start'], 11, 5));
            $taken[substr($b['start'], 0, 10)][] = [$s, $s + $this->minutesOf((string) $b['service'])];
        }

        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $date = self::addDays($first, $i);
            $slots = [];
            if (!in_array($date, $blocked, true)) {
                foreach ($hours[self::weekday($date)] ?? [] as [$from, $to]) {
                    for ($t = $from; $t + $dur <= $to; $t += self::STEP) {
                        $clash = false;
                        foreach ($taken[$date] ?? [] as [$bs, $be]) {
                            if ($t < $be && $bs < $t + $dur) {
                                $clash = true;
                                break;
                            }
                        }
                        if (!$clash) {
                            $slots[] = self::toHHMM($t);
                        }
                    }
                }
            }
            $out[] = ['date' => $date, 'slots' => $slots];
        }
        return $out;
    }

    public function isFree(string $service, string $start, string $today): bool
    {
        $date = substr($start, 0, 10);
        foreach ($this->free($service, self::MAX_DAYS, $today) as $d) {
            if ($d['date'] === $date) {
                return in_array(substr($start, 11, 5), $d['slots'], true);
            }
        }
        return false;
    }

    public static function addDays(string $iso, int $n): string
    {
        return (new DateTimeImmutable($iso . 'T12:00:00Z'))->modify(($n >= 0 ? '+' : '') . $n . ' days')->format('Y-m-d');
    }

    /** 0 = Sunday, like JavaScript's getDay(). */
    public static function weekday(string $iso): int
    {
        return (int) (new DateTimeImmutable($iso . 'T12:00:00Z'))->format('w');
    }

    public static function toMin(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm) + [1 => 0]);
        return $h * 60 + $m;
    }

    public static function toHHMM(int $min): string
    {
        return sprintf('%02d:%02d', intdiv($min, 60), $min % 60);
    }
}
