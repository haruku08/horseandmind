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
        $r->add('POST', '/bookings/camp', fn (Request $q) => $bookings->camp($q));
        $r->add('POST', '/bookings/appointment', fn (Request $q) => $bookings->appointment($q));
        $r->add('POST', '/contact', fn (Request $q) => $bookings->contact($q));

        // Admin side: created per request, needs secret_key (public routes work without it)
        $r->add('POST', '/auth/login', fn (Request $q) => $this->auth()->login($q));
        $r->add('POST', '/auth/totp', fn (Request $q) => $this->auth()->totp($q));
        $r->add('GET', '/auth/me', fn (Request $q) => $this->auth()->meEndpoint($q));
        $r->add('POST', '/auth/logout', fn (Request $q) => $this->auth()->logout($q));
        return $this->router = $r;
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
