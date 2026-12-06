<?php
declare(strict_types=1);

/** Public booking endpoints. Responses and messages match mock-api.js. */
final class Bookings
{
    public const STATUSES = ['neu', 'kontaktiert', 'gebucht', 'bezahlt', 'abgeschlossen', 'abgesagt'];
    /** Public POSTs per IP that reach storage, per 10 minutes. */
    public const POST_LIMIT = 5;

    public function __construct(private App $app) {}

    /** POST /bookings/camp */
    public function camp(Request $req): Response
    {
        if (Input::isBot($req->body)) {
            return $this->fakeOk();
        }
        $f = Input::fields($req->body);
        Input::requireContact($f);
        $children = Input::children($req->body['children'] ?? null);
        if (!$children) {
            throw new HttpError(400, 'Bitte gib mindestens ein Kind an.');
        }
        $details = Input::details($req->body);
        $interest = $f['date'] === 'interesse';
        $db = $this->app->db();
        $offers = new Offers($db);
        if (!$interest) {
            $offer = $offers->bySlug($f['date']);
            if (!$offer || $offer['status'] === 'closed' || ($offer['type'] === 'camp' && $offer['date_to'] < $this->app->today())) {
                throw new HttpError(400, 'Bitte wähle ein Datum aus der Liste.');
            }
        }
        $this->limit($req);

        [$response, $bookingId] = $db->transaction(function () use ($db, $offers, $f, $children, $details, $interest, $req) {
            $wait = false;
            $offerId = null;
            if (!$interest) {
                $offer = $db->one('SELECT * FROM offers WHERE slug = ?' . $db->forUpdate(), [$f['date']]);
                $offerId = (int) $offer['id'];
                $full = $offer['seats'] !== null && $offers->seatsTaken($offerId) + count($children) > (int) $offer['seats'];
                $wait = $full || in_array($offer['status'], ['waitlist', 'full'], true);
            }
            $contacts = new Contacts($db);
            $contactId = $contacts->upsert($f);
            $kids = $contacts->upsertChildren($contactId, $children, $this->app->today());
            $bookingId = $db->insert('bookings', [
                'contact_id' => $contactId,
                'kind' => $interest ? 'interest' : (isset($offer) && $offer['type'] === 'group' ? 'group' : 'camp'),
                'offer_id' => $offerId,
                'status' => 'neu',
                'waitlist' => $wait ? 1 : 0,
                'source' => $f['source'],
                'message' => $f['message'],
                'details' => json_encode($details, JSON_UNESCAPED_UNICODE),
            ]);
            foreach ($kids as $k) {
                $db->insert('booking_children', ['booking_id' => $bookingId, 'child_id' => $k['id'], 'age_at_booking' => $k['age']], false);
            }
            $contacts->recordConsents($contactId, $details, $f['source'], $this->ipHash($req));
            $this->queueMails($bookingId);
            if ($interest) {
                return [new Response(201, ['message' => 'Danke! Wir melden uns, sobald die nächsten Camp-Daten feststehen.']), $bookingId];
            }
            if ($wait) {
                return [new Response(201, ['message' => 'Danke! Das Camp ist leider voll – du stehst auf der Warteliste. Wir melden uns, sobald ein Platz frei wird.']), $bookingId];
            }
            return [new Response(201, ['message' => 'Danke! Deine Anmeldung ist angekommen. Wir melden uns mit der Bestätigung.']), $bookingId];
        });
        $this->app->sendMailsFor($bookingId);
        return $response;
    }

    /** GET /slots?service=&days= */
    public function slots(Request $req): array
    {
        $service = (string) ($req->query['service'] ?? '');
        $slots = new Slots($this->app->db());
        if (!$slots->knows($service)) {
            throw new HttpError(400, 'Bitte wähle ein Angebot.');
        }
        return ['days' => $slots->free($service, (int) ($req->query['days'] ?? 21), $this->app->today())];
    }

    /** POST /bookings/appointment */
    public function appointment(Request $req): Response
    {
        $ok = 'Danke! Dein Termin ist eingetragen.';
        if (Input::isBot($req->body)) {
            return new Response(201, ['message' => $ok]);
        }
        $f = Input::fields($req->body);
        Input::requireContact($f);
        $details = Input::details($req->body);
        $db = $this->app->db();
        $slots = new Slots($db);
        if (!$slots->knows($f['service'])) {
            throw new HttpError(400, 'Bitte wähle ein Angebot.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $f['start'])) {
            throw new HttpError(400, 'Bitte wähle einen Termin.');
        }
        $this->limit($req);
        [$response, $bookingId] = $db->withLock('appointments', function () use ($db, $slots, $f, $details, $req, $ok) {
            return $db->transaction(function () use ($db, $slots, $f, $details, $req, $ok) {
                if (!$slots->isFree($f['service'], $f['start'], $this->app->today())) {
                    throw new HttpError(409, 'Diese Zeit ist leider nicht mehr frei. Bitte wähle eine andere.');
                }
                $contacts = new Contacts($db);
                $contactId = $contacts->upsert($f);
                $bookingId = $db->insert('bookings', [
                    'contact_id' => $contactId, 'kind' => 'appointment', 'service' => $f['service'], 'start' => $f['start'],
                    'status' => 'gebucht', 'source' => $f['source'], 'message' => $f['message'],
                    'details' => json_encode($details, JSON_UNESCAPED_UNICODE),
                ]);
                $contacts->recordConsents($contactId, $details, $f['source'], $this->ipHash($req));
                $this->queueMails($bookingId);
                return [new Response(201, ['message' => $ok]), $bookingId];
            });
        });
        $this->app->sendMailsFor($bookingId);
        return $response;
    }

    /** POST /contact – kept for the contract; no page uses it since 22 Nov 2026. */
    public function contact(Request $req): Response
    {
        $ok = 'Danke für deine Nachricht! Ich melde mich so bald wie möglich.';
        if (Input::isBot($req->body)) {
            return new Response(201, ['message' => $ok]);
        }
        $f = Input::fields($req->body);
        Input::requireContact($f);
        $details = Input::details($req->body);
        $this->limit($req);
        $db = $this->app->db();
        $bookingId = $db->transaction(function () use ($db, $f, $details, $req) {
            $contacts = new Contacts($db);
            $contactId = $contacts->upsert($f);
            $bookingId = $db->insert('bookings', [
                'contact_id' => $contactId, 'kind' => 'contact', 'status' => 'neu', 'source' => $f['source'],
                'message' => $f['message'], 'details' => json_encode($details, JSON_UNESCAPED_UNICODE),
            ]);
            $contacts->recordConsents($contactId, $details, $f['source'], $this->ipHash($req));
            $this->queueMails($bookingId);
            return $bookingId;
        });
        $this->app->sendMailsFor($bookingId);
        return new Response(201, ['message' => $ok]);
    }

    /** Mails are queued with the booking; a bug in a mail text must not lose the booking. */
    private function queueMails(int $bookingId): void
    {
        try {
            $this->app->notifications()->queueFor($bookingId);
        } catch (Throwable $e) {
            $this->app->log('error', 'queue mails for booking #' . $bookingId . ': ' . $e::class . ' ' . $e->getMessage());
        }
    }

    /** Bots get the same answer as people, and nothing is stored. */
    private function fakeOk(): Response
    {
        return new Response(201, ['message' => 'Danke! Deine Anmeldung ist angekommen. Wir melden uns mit der Bestätigung.']);
    }

    private function limit(Request $req): void
    {
        (new RateLimit($this->app->db()))->hit('post:' . $this->ipHash($req), (int) ($this->app->config['post_limit'] ?? self::POST_LIMIT), 600);
    }

    /** IPs are never stored in clear; the salt lives in config.php. */
    public function ipHash(Request $req): string
    {
        return hash('sha256', ($this->app->config['ip_salt'] ?? 'hm') . '|' . $req->ip);
    }
}
