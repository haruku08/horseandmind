<?php
declare(strict_types=1);

/** Applies migrations/NNN_name.sql in order, once each. Additive changes only. */
final class Migrator
{
    public function __construct(private Db $db, private string $dir) {}

    /** @return list<string> versions not applied yet */
    public function pending(): array
    {
        $this->db->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(100) NOT NULL PRIMARY KEY, applied_at VARCHAR(20) NOT NULL)');
        $done = array_column($this->db->all('SELECT version FROM schema_migrations'), 'version');
        $files = glob($this->dir . '/*.sql') ?: [];
        sort($files);
        return array_values(array_filter(array_map(fn ($f) => basename($f, '.sql'), $files), fn ($v) => !in_array($v, $done, true)));
    }

    /** @return list<string> versions applied in this run */
    public function run(): array
    {
        $applied = [];
        foreach ($this->pending() as $version) {
            $file = $this->dir . '/' . $version . '.sql';
            // MySQL commits DDL implicitly, so each statement stands alone; files are written to be re-runnable by hand if one fails.
            foreach ($this->statements((string) file_get_contents($file)) as $sql) {
                $this->db->pdo->exec($this->db->sql($sql));
            }
            $this->db->run('INSERT INTO schema_migrations (version, applied_at) VALUES (?, ?)', [$version, Db::now()]);
            $applied[] = $version;
        }
        return $applied;
    }

    /** @return list<string> */
    private function statements(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? '';
        return array_values(array_filter(array_map('trim', explode(';', $sql)), fn ($s) => $s !== ''));
    }
}
