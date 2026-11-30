<?php
declare(strict_types=1);

/** Fixed-window counter per bucket (e.g. "post:<ip hash>"), stored in the DB (shared hosting, no Redis). */
final class RateLimit
{
    public function __construct(private Db $db) {}

    /** Counts one hit; throws 429 when the bucket is over its limit. */
    public function hit(string $bucket, int $limit, int $windowSeconds, int $now = 0): void
    {
        $now = $now ?: time();
        $this->db->transaction(function () use ($bucket, $limit, $windowSeconds, $now) {
            $row = $this->db->one('SELECT * FROM rate_limits WHERE bucket = ?' . $this->db->forUpdate(), [$bucket]);
            $start = gmdate('Y-m-d\TH:i:s\Z', $now);
            if (!$row) {
                $this->db->insert('rate_limits', ['bucket' => $bucket, 'window_start' => $start, 'hits' => 1]);
                return;
            }
            if (strtotime($row['window_start']) + $windowSeconds <= $now) {
                $this->db->update('rate_limits', (int) $row['id'], ['window_start' => $start, 'hits' => 1]);
                return;
            }
            if ((int) $row['hits'] >= $limit) {
                throw new HttpError(429, 'Zu viele Anfragen in kurzer Zeit. Bitte warte ein paar Minuten und versuch es dann nochmals.');
            }
            $this->db->update('rate_limits', (int) $row['id'], ['hits' => (int) $row['hits'] + 1]);
        });
    }

    /** Old buckets are useless; called now and then. */
    public function cleanup(int $olderThanSeconds = 86400): void
    {
        $this->db->run('DELETE FROM rate_limits WHERE window_start < ?', [gmdate('Y-m-d\TH:i:s\Z', time() - $olderThanSeconds)]);
    }
}
