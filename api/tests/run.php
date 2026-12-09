<?php
declare(strict_types=1);

// Tiny test runner (no PHPUnit, keeps the repo dependency-free).
//   php api/tests/run.php            all tests on a fresh in-memory SQLite DB per test
//   php api/tests/run.php slots      only files whose name contains "slots"
//   HM_TEST_DSN='mysql:host=127.0.0.1;dbname=hm_test' HM_TEST_USER=… HM_TEST_PASSWORD=… php api/tests/run.php
//                                    same tests on MySQL (tables are dropped and re-created per test)
require dirname(__DIR__) . '/app/bootstrap.php';

final class TestFailure extends Exception {}

$GLOBALS['hm_tests'] = [];
function test(string $name, callable $fn): void
{
    $GLOBALS['hm_tests'][] = [$GLOBALS['hm_test_file'], $name, $fn];
}
function check(bool $ok, string $what = 'expected true'): void
{
    if (!$ok) {
        throw new TestFailure($what);
    }
}
function same(mixed $expected, mixed $actual, string $what = ''): void
{
    if ($expected !== $actual) {
        throw new TestFailure(($what ? "$what: " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}
function throws(string $class, callable $fn): Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $class) {
            return $e;
        }
        throw new TestFailure("expected $class, got " . $e::class . ': ' . $e->getMessage());
    }
    throw new TestFailure("expected $class, nothing thrown");
}

/** Fresh app with an empty, migrated database. */
function test_app(array $config = []): App
{
    $dsn = getenv('HM_TEST_DSN') ?: 'sqlite::memory:';
    $base = [
        'db' => ['dsn' => $dsn, 'user' => getenv('HM_TEST_USER') ?: null, 'password' => getenv('HM_TEST_PASSWORD') ?: null],
        'today' => '2027-03-01',
        'secret_key' => base64_encode(str_repeat('k', 32)),
        'camps_json' => __DIR__ . '/fixtures/camps.json',
        'log_file' => getenv('HM_TEST_LOG') ?: '/dev/null',
    ];
    $app = new App(array_replace_recursive($base, $config));
    if (str_starts_with($dsn, 'mysql:')) {
        $db = $app->db();
        $db->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($db->all('SHOW TABLES') as $row) {
            $db->pdo->exec('DROP TABLE `' . array_values($row)[0] . '`');
        }
        $db->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
    $app->migrate();
    // Tests set their own opening hours; the seeded Erstgespräch hours (migration 015) are checked in unit/slots.
    $app->db()->pdo->exec('DELETE FROM availability');
    return $app;
}

function fixture_camps(): array
{
    return json_decode((string) file_get_contents(__DIR__ . '/fixtures/camps.json'), true)['camps'];
}

/** In-process request. */
function call(App $app, string $method, string $path, array $body = [], array $headers = [], string $ip = '203.0.113.7', array $cookies = []): Response
{
    $parts = parse_url($path);
    parse_str($parts['query'] ?? '', $query);
    return $app->handle(new Request($method, $parts['path'], $query, $body, array_change_key_case($headers), $ip, $cookies));
}

$filter = $argv[1] ?? '';
$files = array_merge(glob(__DIR__ . '/unit/*.php') ?: [], glob(__DIR__ . '/api/*.php') ?: []);
foreach ($files as $file) {
    if ($filter === '' || str_contains(basename($file), $filter)) {
        $GLOBALS['hm_test_file'] = basename(dirname($file)) . '/' . basename($file, '.php');
        require $file;
    }
}

$failed = 0;
foreach ($GLOBALS['hm_tests'] as [$file, $name, $fn]) {
    try {
        $fn();
        echo "  ok   $file › $name\n";
    } catch (Throwable $e) {
        $failed++;
        $where = $e instanceof TestFailure ? '' : ' (' . $e::class . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . ')';
        echo "  FAIL $file › $name\n       " . $e->getMessage() . "$where\n";
    }
}
$total = count($GLOBALS['hm_tests']);
echo "\n" . ($total - $failed) . "/$total passed" . (getenv('HM_TEST_DSN') ? ' on ' . strtok((string) getenv('HM_TEST_DSN'), ':') : ' on sqlite') . "\n";
exit($failed ? 1 : 0);
