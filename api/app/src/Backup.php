<?php
declare(strict_types=1);

/**
 * Encrypted database backups without shell tools (no mysqldump on shared hosting needed):
 * every table → JSON → gzip → AES-256-GCM (Crypto, key = config secret_key).
 * The format is database-neutral: a MySQL backup restores into SQLite and back.
 */
final class Backup
{
    /** Restore order respects foreign keys. Sessions and rate limits are not worth keeping. */
    public const TABLES = ['contacts', 'horses', 'offers', 'users', 'children', 'bookings', 'booking_children', 'notes', 'consents', 'availability', 'blocked_days', 'audit_log', 'mailings', 'mail_outbox', 'team_members', 'tasks', 'invitations', 'assignments', 'settings', 'import_mappings'];
    public const KEEP_DAYS = 30;
    public const KEEP_MIN = 7;

    public function __construct(private Db $db, private Crypto $crypto) {}

    /** Writes one backup file into $dir and returns its path. */
    public function create(string $dir): string
    {
        if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
            throw new RuntimeException("cannot create $dir");
        }
        $data = [
            'format' => 'hm-backup-1',
            'created_at' => Db::now(),
            'migrations' => array_column($this->db->all('SELECT version FROM schema_migrations ORDER BY version'), 'version'),
            'tables' => [],
        ];
        $this->db->transaction(function () use (&$data) { // consistent snapshot on InnoDB
            foreach (self::TABLES as $t) {
                $data['tables'][$t] = $this->db->all("SELECT * FROM $t");
            }
        });
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $box = $this->crypto->encrypt(gzencode($json, 9) ?: throw new RuntimeException('gzip failed'));
        $file = sprintf('%s/hm-backup-%s.json.gz.enc', rtrim($dir, '/'), gmdate('Ymd-His'));
        $tmp = $file . '.tmp';
        if (file_put_contents($tmp, $box, LOCK_EX) === false || !rename($tmp, $file)) {
            throw new RuntimeException("cannot write $file");
        }
        chmod($file, 0600);
        return $file;
    }

    /** Delete backups older than KEEP_DAYS, but always keep the newest KEEP_MIN. Returns deleted files. */
    public function prune(string $dir, ?int $now = null): array
    {
        $now ??= time();
        $files = glob(rtrim($dir, '/') . '/hm-backup-*.enc') ?: [];
        rsort($files); // newest first (timestamp in the name)
        $deleted = [];
        foreach (array_slice($files, self::KEEP_MIN) as $f) {
            if (filemtime($f) < $now - self::KEEP_DAYS * 86400) {
                unlink($f);
                $deleted[] = basename($f);
            }
        }
        return $deleted;
    }

    /** @return array<string,mixed> decrypted backup content */
    public function read(string $file): array
    {
        $json = gzdecode($this->crypto->decrypt((string) file_get_contents($file)));
        $data = $json === false ? null : json_decode($json, true);
        if (!is_array($data) || ($data['format'] ?? '') !== 'hm-backup-1') {
            throw new RuntimeException('not a Horse & Mind backup');
        }
        return $data;
    }

    /**
     * Replace all data in this (migrated) database with the backup's. Returns row counts per table.
     * @return array<string,int>
     */
    public function restore(string $file): array
    {
        $data = $this->read($file);
        $mine = array_column($this->db->all('SELECT version FROM schema_migrations ORDER BY version'), 'version');
        if (array_diff($data['migrations'], $mine)) {
            throw new RuntimeException('backup is from a newer schema – deploy the matching code first');
        }
        $mysql = $this->db->driver === 'mysql';
        $this->db->pdo->exec($mysql ? 'SET FOREIGN_KEY_CHECKS = 0' : 'PRAGMA foreign_keys = OFF');
        try {
            return $this->db->transaction(function () use ($data) {
                $counts = [];
                // Only tables the backup contains: an older backup must not wipe tables added since (e.g. settings).
                $in = array_values(array_filter(self::TABLES, fn ($t) => array_key_exists($t, $data['tables'])));
                foreach (array_reverse($in) as $t) {
                    $this->db->run("DELETE FROM $t");
                }
                $this->db->run('DELETE FROM sessions');
                foreach ($in as $t) {
                    $rows = $data['tables'][$t];
                    foreach ($rows as $row) {
                        $this->db->insert($t, $row, false);
                    }
                    $counts[$t] = count($rows);
                }
                return $counts;
            });
        } finally {
            $this->db->pdo->exec($mysql ? 'SET FOREIGN_KEY_CHECKS = 1' : 'PRAGMA foreign_keys = ON');
        }
    }
}
