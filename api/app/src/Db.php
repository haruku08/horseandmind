<?php
declare(strict_types=1);

/**
 * Thin PDO wrapper. Same code runs on MySQL (production) and SQLite (dev/tests):
 * every value goes through prepared statements, dialect differences live in sql().
 */
final class Db
{
    public readonly string $driver;

    public function __construct(public readonly PDO $pdo)
    {
        $this->driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        if ($this->driver === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 5000');
        } else {
            $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+00:00'");
        }
    }

    /** @param array{dsn:string,user?:string,password?:string} $cfg */
    public static function connect(array $cfg): self
    {
        return new self(new PDO($cfg['dsn'], $cfg['user'] ?? null, $cfg['password'] ?? null));
    }

    /** Replace dialect placeholders in schema SQL. */
    public function sql(string $sql): string
    {
        $mysql = $this->driver === 'mysql';
        return strtr($sql, [
            '{{id}}' => $mysql ? 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT',
            '{{ref}}' => $mysql ? 'BIGINT UNSIGNED' : 'INTEGER',
            '{{table}}' => $mysql ? 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '',
        ]);
    }

    public function run(string $sql, array $params = []): PDOStatement
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st;
    }

    /** @return list<array<string,mixed>> */
    public function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function one(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public function value(string $sql, array $params = []): mixed
    {
        $v = $this->run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** Insert a row (column names are code constants, never user input). Returns the new id. */
    public function insert(string $table, array $row, bool $timestamps = true): int
    {
        if ($timestamps) {
            $now = self::now();
            $row += ['created_at' => $now, 'updated_at' => $now];
        }
        $cols = array_keys($row);
        $this->run(
            sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, implode(', ', $cols), implode(', ', array_fill(0, count($cols), '?'))),
            array_values($row)
        );
        return (int) $this->pdo->lastInsertId();
    }

    public function update(string $table, int $id, array $row): void
    {
        if (!$row) {
            return;
        }
        $row['updated_at'] = self::now();
        $set = implode(', ', array_map(fn ($c) => "$c = ?", array_keys($row)));
        $this->run("UPDATE $table SET $set WHERE id = ?", [...array_values($row), $id]);
    }

    /** Row lock inside a transaction (MySQL); SQLite locks the whole DB on write anyway. */
    public function forUpdate(): string
    {
        return $this->driver === 'mysql' ? ' FOR UPDATE' : '';
    }

    /**
     * Named lock across requests (MySQL GET_LOCK); SQLite serialises writers by itself.
     * Used where there is no row to lock, e.g. two people booking the same free slot.
     */
    public function withLock(string $name, callable $fn): mixed
    {
        if ($this->driver !== 'mysql') {
            return $fn();
        }
        if ((int) $this->value('SELECT GET_LOCK(?, 10)', ["hm_$name"]) !== 1) {
            throw new HttpError(503, 'Gerade ist viel los. Bitte versuch es in einem Moment nochmals.');
        }
        try {
            return $fn();
        } finally {
            $this->value('SELECT RELEASE_LOCK(?)', ["hm_$name"]);
        }
    }

    /**
     * @template T
     * @param callable():T $fn
     * @return T
     */
    public function transaction(callable $fn): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $fn();
        }
        for ($attempt = 1; ; $attempt++) {
            $this->pdo->beginTransaction();
            try {
                $out = $fn();
                $this->pdo->commit();
                return $out;
            } catch (Throwable $e) {
                $this->pdo->rollBack();
                // MySQL may pick this transaction as a deadlock victim when many requests arrive at once: run it again.
                if ($attempt < 4 && self::isRetryable($e)) {
                    usleep(random_int(20_000, 80_000) * $attempt);
                    continue;
                }
                throw $e;
            }
        }
    }

    /** Deadlock, lock wait timeout, or a parallel insert of the same unique key. */
    public static function isRetryable(Throwable $e): bool
    {
        if (!$e instanceof PDOException) {
            return false;
        }
        $code = (int) ($e->errorInfo[1] ?? 0);
        return in_array($code, [1213, 1205], true) || ($e->errorInfo[0] ?? '') === '40001'
            || ($code === 1062 && str_contains($e->getMessage(), 'rate_limits'))
            || ($code === 1062 && str_contains($e->getMessage(), 'contacts_email'));
    }

    /** UTC timestamp as stored in created_at/updated_at. */
    public static function now(): string
    {
        return gmdate('Y-m-d\TH:i:s\Z');
    }
}
