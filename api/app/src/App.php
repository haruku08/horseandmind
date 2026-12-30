<?php
declare(strict_types=1);

/** Wires config, database and routes. One instance per request (or per test). */
final class App
{
    private ?Db $db = null;
    private ?Router $router = null;

    /** @param array<string,mixed> $config see config.example.php */
    public function __construct(public readonly array $config) {}

    public function db(): Db
    {
        return $this->db ??= Db::connect($this->config['db']);
    }

    /** Swiss date of "today" (config can pin it for tests). */
    public function today(): string
    {
        return $this->config['today'] ?? (new DateTimeImmutable('now', new DateTimeZone('Europe/Zurich')))->format('Y-m-d');
    }

    public function router(): Router
    {
        if ($this->router) {
            return $this->router;
        }
        $r = new Router();
        $offers = new Offers($this->db());
        $bookings = new Bookings($this);
        $r->add('GET', '/offers', fn () => ['offers' => $offers->upcoming($this->today())]);
        $r->add('GET', '/slots', fn (Request $q) => $bookings->slots($q));
        $r->add('GET', '/calendar/{token}.ics', fn (Request $q, array $p) => (new Calendar($this))->download($p['token']));
        $r->add('POST', '/bookings/camp', fn (Request $q) => $bookings->camp($q));
        $r->add('POST', '/bookings/appointment', fn (Request $q) => $bookings->appointment($q));
        $r->add('POST', '/contact', fn (Request $q) => $bookings->contact($q));

        // Admin side: created per request, needs secret_key (public routes work without it)
        $r->add('POST', '/auth/login', fn (Request $q) => $this->auth()->login($q));
        $r->add('POST', '/auth/totp', fn (Request $q) => $this->auth()->totp($q));
        $r->add('POST', '/auth/password-reset', fn (Request $q) => $this->auth()->resetRequest($q));
        $r->add('POST', '/auth/password-reset/confirm', fn (Request $q) => $this->auth()->resetConfirm($q));
        $r->add('GET', '/auth/me', fn (Request $q) => $this->auth()->meEndpoint($q));
        $r->add('POST', '/auth/logout', fn (Request $q) => $this->auth()->logout($q));
        $admin = new Admin($this);
        $r->add('GET', '/admin/data', fn (Request $q) => $admin->data($q));
        $r->add('PATCH', '/admin/bookings/{id}', fn (Request $q, array $p) => $admin->updateBooking($q, $p['id']));
        $r->add('POST', '/admin/bookings/{id}/notes', fn (Request $q, array $p) => $admin->addNote($q, $p['id']));
        $r->add('PATCH', '/admin/offers/{id}', fn (Request $q, array $p) => $admin->updateOffer($q, $p['id']));
        $r->add('GET', '/admin/availability', fn (Request $q) => $admin->availability($q));
        $r->add('PUT', '/admin/availability', fn (Request $q) => $admin->setAvailability($q));
        $r->add('POST', '/admin/users/{id}/reset-2fa', fn (Request $q, array $p) => $admin->reset2fa($q, $p['id']));
        $r->add('POST', '/admin/password', fn (Request $q) => $admin->changePassword($q));
        $records = new AdminRecords($this);
        $r->add('PATCH', '/admin/contacts/{id}', fn (Request $q, array $p) => $records->updateContact($q, $p['id']));
        $r->add('POST', '/admin/contacts/{id}/merge', fn (Request $q, array $p) => $records->mergeContact($q, $p['id']));
        $r->add('DELETE', '/admin/contacts/{id}', fn (Request $q, array $p) => $records->deleteContact($q, $p['id']));
        $r->add('PATCH', '/admin/children/{id}', fn (Request $q, array $p) => $records->updateChild($q, $p['id']));
        $r->add('POST', '/admin/bookings', fn (Request $q) => $records->createBooking($q));
        $r->add('DELETE', '/admin/bookings/{id}', fn (Request $q, array $p) => $records->deleteBooking($q, $p['id']));
        $inv = new Invitations($this);
        $r->add('POST', '/admin/invitations', fn (Request $q) => $inv->invite($q));
        $r->add('POST', '/admin/invitations/{id}/resend', fn (Request $q, array $p) => $inv->resend($q, $p['id']));
        $r->add('DELETE', '/admin/invitations/{id}', fn (Request $q, array $p) => $inv->revoke($q, $p['id']));
        $zoho = new ZohoImportEndpoint($this);
        $r->add('GET', '/admin/import/zoho', fn (Request $q) => $zoho->status($q));
        $r->add('POST', '/admin/import/zoho', fn (Request $q) => $zoho->run($q));
        $r->add('POST', '/admin/import/zoho/upload', fn (Request $q) => $zoho->upload($q));
        $r->add('DELETE', '/admin/import/zoho/files', fn (Request $q) => $zoho->deleteFiles($q));
        $r->add('PUT', '/admin/import/zoho/mapping', fn (Request $q) => $zoho->mapping($q));
        $bexio = new BexioImportEndpoint($this);
        $r->add('GET', '/admin/import/bexio', fn (Request $q) => $bexio->status($q));
        $r->add('POST', '/admin/import/bexio', fn (Request $q) => $bexio->run($q));
        $r->add('POST', '/admin/import/bexio/upload', fn (Request $q) => $bexio->upload($q));
        $r->add('DELETE', '/admin/import/bexio/file', fn (Request $q) => $bexio->deleteFile($q));
        $stable = new Stable($this);
        $r->add('POST', '/admin/horses', fn (Request $q) => $stable->create($q));
        $r->add('PATCH', '/admin/horses/{id}', fn (Request $q, array $p) => $stable->update($q, $p['id']));
        $r->add('DELETE', '/admin/horses/{id}', fn (Request $q, array $p) => $stable->delete($q, $p['id']));
        $r->add('PATCH', '/admin/stable', fn (Request $q) => $stable->settings($q));
        $team = new Team($this);
        $r->add('POST', '/admin/team', fn (Request $q) => $team->create($q));
        $r->add('PATCH', '/admin/team/{id}', fn (Request $q, array $p) => $team->update($q, $p['id']));
        $r->add('DELETE', '/admin/team/{id}', fn (Request $q, array $p) => $team->delete($q, $p['id']));
        $r->add('POST', '/admin/team/{id}/assignments', fn (Request $q, array $p) => $team->assign($q, $p['id']));
        $r->add('DELETE', '/admin/assignments/{id}', fn (Request $q, array $p) => $team->unassign($q, $p['id']));
        $tasks = new Tasks($this);
        $r->add('POST', '/admin/tasks', fn (Request $q) => $tasks->create($q));
        $r->add('PATCH', '/admin/tasks/{id}', fn (Request $q, array $p) => $tasks->update($q, $p['id']));
        $r->add('DELETE', '/admin/tasks/{id}', fn (Request $q, array $p) => $tasks->delete($q, $p['id']));
        $mailings = new Mailings($this);
        $r->add('POST', '/admin/mailings', fn (Request $q) => $mailings->create($q));
        $r->add('PATCH', '/admin/mailings/{id}', fn (Request $q, array $p) => $mailings->update($q, $p['id']));
        $r->add('DELETE', '/admin/mailings/{id}', fn (Request $q, array $p) => $mailings->delete($q, $p['id']));
        $r->add('POST', '/admin/mailings/{id}/test', fn (Request $q, array $p) => $mailings->test($q, $p['id']));
        $r->add('POST', '/admin/mailings/{id}/send', fn (Request $q, array $p) => $mailings->send($q, $p['id']));
        $r->add('POST', '/admin/mailings/{id}/resend', fn (Request $q, array $p) => $mailings->resend($q, $p['id']));
        $r->add('POST', '/admin/mailings/{id}/cancel', fn (Request $q, array $p) => $mailings->cancel($q, $p['id']));
        $bounces = new Bounces($this);
        $r->add('POST', '/admin/bounces', fn (Request $q) => $bounces->run($q));
        $r->add('POST', '/admin/mails/{id}/resend', fn (Request $q, array $p) => $records->resendMail($q, $p['id']));
        $r->add('POST', '/_deploy', fn (Request $q) => (new Deploy($this))->run($q));
        $r->add('POST', '/_mailtest', fn (Request $q) => (new Deploy($this))->mailTest($q));
        $r->add('POST', '/_setup/admin', fn (Request $q) => (new Setup($this))->admin($q));
        $r->add('POST', '/_setup/invite', fn (Request $q) => (new Setup($this))->invite($q));
        $r->add('POST', '/_setup/confirm', fn (Request $q) => (new Setup($this))->confirm($q));
        return $this->router = $r;
    }

    /** Null when config.php has no mail.from – then mails stay queued (pending). */
    public function mailer(): ?Mailer
    {
        $cfg = $this->config['mail'] ?? [];
        if (empty($cfg['from']['email'])) {
            return null;
        }
        $t = $cfg['transport'] ?? 'mail';
        $transport = match (true) {
            $t instanceof MailTransport => $t,
            $t === 'file' => new FileTransport((string) ($cfg['file_dir'] ?? HM_APP . '/var/mail')),
            default => new PhpMailTransport(),
        };
        return new Mailer($transport, $cfg['from'], HM_APP . '/assets/mail-logo.png', $cfg['bulk_from'] ?? null);
    }

    public function outbox(): Outbox
    {
        return new Outbox($this->db(), $this->mailer(), fn (string $level, string $msg) => $this->log($level, $msg));
    }

    public function notifications(): Notifications
    {
        return new Notifications($this, $this->outbox());
    }

    /** After a booking commit: send its mails now. Never throws – the booking already succeeded. */
    public function sendMailsFor(int $bookingId): void
    {
        try {
            $this->outbox()->send($bookingId);
        } catch (Throwable $e) {
            $this->log('error', 'mail send after booking #' . $bookingId . ': ' . $e->getMessage());
        }
    }

    public function auth(): Auth
    {
        return new Auth($this);
    }

    public function handle(Request $req): Response
    {
        try {
            return $this->router()->dispatch($req);
        } catch (HttpError $e) {
            return new Response($e->status, ['error' => $e->getMessage()]);
        } catch (Throwable $e) {
            $this->log('error', $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            return new Response(500, ['error' => 'Etwas ist schiefgelaufen. Bitte versuch es später nochmals oder schreib uns eine E-Mail.']);
        }
    }

    public function handleHttp(): void
    {
        try {
            $req = Request::fromGlobals();
        } catch (HttpError $e) {
            (new Response($e->status, ['error' => $e->getMessage()]))->send();
            return;
        }
        $this->handle($req)->send();
    }

    public function migrate(): array
    {
        return (new Migrator($this->db(), HM_APP . '/migrations'))->run();
    }

    public function log(string $level, string $message): void
    {
        $file = $this->config['log_file'] ?? null;
        if ($file) {
            @file_put_contents($file, sprintf("%s [%s] %s\n", Db::now(), $level, $message), FILE_APPEND | LOCK_EX);
        } else {
            error_log("[hm-api] [$level] $message");
        }
    }
}
