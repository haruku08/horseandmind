<?php
declare(strict_types=1);

/**
 * POST /_deploy – called by the GitHub Action after an upload, with header X-Deploy-Token.
 * Runs pending migrations, syncs camps.json into offers and reports what the server offers.
 * Anyone without the token gets a plain 404.
 */
final class Deploy
{
    public const REQUIRED_EXTENSIONS = ['pdo_mysql', 'openssl', 'mbstring', 'json', 'zlib'];
    /** Before a schema change on a database with bookings, the last backup must be this fresh. */
    public const MAX_BACKUP_AGE = 26 * 3600;

    public function __construct(private App $app) {}

    public function run(Request $req): array
    {
        $this->guard($req);
        $report = ['checks' => $this->checks()];
        $migrator = new Migrator($this->app->db(), HM_APP . '/migrations');
        $pending = $migrator->pending();
        if ($pending && !$this->backupFreshEnough()) {
            throw new HttpError(409, 'Pending migrations (' . implode(', ', $pending) . ') but no backup younger than 26 h – run jobs/backup.php first.');
        }
        $report['migrations'] = $migrator->run();
        $file = (string) ($this->app->config['camps_json'] ?? '');
        $camps = is_file($file) ? (json_decode((string) file_get_contents($file), true)['camps'] ?? null) : null;
        $report['offers'] = is_array($camps) ? (new Offers($this->app->db()))->syncCamps($camps) : 'camps.json not found';
        (new RateLimit($this->app->db()))->cleanup();
        (new Audit($this->app->db()))->log(null, 'deploy', 'system', '', null, ['migrations' => $report['migrations']]);
        $report['ok'] = !in_array(false, $report['checks'], true);
        return $report;
    }

    /**
     * POST /_mailtest {to} – sends one example of every mail ([Test] in the subject) to one address,
     * straight through the mailer (no outbox, no bookings). Same token as /_deploy.
     */
    public function mailTest(Request $req): array
    {
        $this->guard($req);
        $to = trim((string) ($req->body['to'] ?? ''));
        try {
            Mailer::email($to);
        } catch (InvalidArgumentException) {
            throw new HttpError(400, 'to: invalid address');
        }
        $mailer = $this->app->mailer() ?? throw new HttpError(409, 'mail not configured in config.php');
        $from = $this->app->config['mail']['from'];
        $sent = [];
        foreach ($this->app->notifications()->samples() as $m) {
            $customer = $m['kind'] !== 'staff.alert';
            $mailer->send([
                'to_email' => $to,
                'to_name' => '',
                'reply_to' => $customer ? $from['email'] : '',
                'subject' => '[Test] ' . $m['subject'],
                'body_text' => MailLayout::text($m),
                'body_html' => MailLayout::html($m, $customer ? Notifications::FOOTER : 'Automatischer Hinweis der Website horseandmind.ch'),
                'attachments' => $m['attachments'] ?? [],
                'auto' => !$customer,
            ]);
            $sent[] = $m['kind'];
        }
        (new Audit($this->app->db()))->log(null, 'mail.test', 'system', '', null, ['count' => count($sent)]);
        return ['sent' => $sent];
    }

    private function guard(Request $req): void
    {
        $token = (string) ($this->app->config['deploy_token'] ?? '');
        if (strlen($token) < 32 || !hash_equals($token, $req->header('x-deploy-token'))) {
            throw new HttpError(404, 'Unbekannte Anfrage.');
        }
    }

    /** @return array<string,mixed> */
    public function checks(): array
    {
        $c = ['php' => PHP_VERSION, 'php_ok' => PHP_VERSION_ID >= 80100];
        foreach (self::REQUIRED_EXTENSIONS as $ext) {
            $c[$ext] = extension_loaded($ext);
        }
        $c['argon2id'] = defined('PASSWORD_ARGON2ID');
        $c['secret_key'] = !empty($this->app->config['secret_key']);
        $c['ip_salt'] = ($this->app->config['ip_salt'] ?? 'CHANGE-ME') !== 'CHANGE-ME';
        $c['mail'] = empty($this->app->config['mail']['from']['email']) ? 'not configured' : 'configured, ' . count((array) ($this->app->config['mail']['alerts'] ?? [])) . ' alert address(es)';
        $c['db'] = $this->app->db()->driver . ' ' . $this->app->db()->value($this->app->db()->driver === 'mysql' ? 'SELECT VERSION()' : 'SELECT sqlite_version()');
        return $c;
    }

    private function backupFreshEnough(): bool
    {
        $db = $this->app->db();
        $hasData = (bool) $db->value("SELECT COUNT(*) FROM schema_migrations") && $this->tableHasRows('bookings');
        if (!$hasData) {
            return true; // empty or brand-new database: nothing to lose
        }
        $dir = (string) ($this->app->config['backup_dir'] ?? '');
        $latest = 0;
        foreach (glob($dir . '/*.enc') ?: [] as $f) {
            $latest = max($latest, (int) filemtime($f));
        }
        return $latest > 0 && time() - $latest < self::MAX_BACKUP_AGE;
    }

    private function tableHasRows(string $table): bool
    {
        try {
            return (int) $this->app->db()->value("SELECT COUNT(*) FROM $table") > 0;
        } catch (PDOException) {
            return false;
        }
    }
}
