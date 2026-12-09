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

        [$response, $bookingId] = $db->withLock('contact:' . sha1($f['email']), fn () => $db->transaction(function () use ($db, $offers, $f, $children, $details, $interest, $req) {
            $wait = false;
            $offerId = null;
            if (!$interest) {
                $offer = $db->one('SELECT * FROM offers WHERE slug = ?' . $db->forUpdate(), [$f['date']]);
                $offerId = (int) $offer['id'];
            }
            $dup = $this->recentDuplicate('camp', $f, $children, $details, $f['email'], $interest ? 'interest' : null, $offerId, null);
            if ($dup) {
                return [new Response(201, ['message' => $dup['waitlist'] ? 'Danke! Das Camp ist leider voll – du stehst auf der Warteliste. Wir melden uns, sobald ein Platz frei wird.' : ($interest ? 'Danke! Wir melden uns, sobald die nächsten Camp-Daten feststehen.' : 'Danke! Deine Anmeldung ist angekommen. Wir melden uns mit der Bestätigung.')]), null];
            }
            if (!$interest) {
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
                'amount_rp' => !$interest && $offer['price_chf'] !== null ? (int) $offer['price_chf'] * 100 * count($kids) : null,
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
        }));
        if ($bookingId !== null) {
            $this->app->sendMailsFor($bookingId);
        }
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
        if ($f['service'] === 'erstgespraech' && trim($f['phone']) === '') {
            throw new HttpError(400, 'Bitte gib deine Telefonnummer an, damit ich dich anrufen kann.');
        }
        $this->limit($req);
        [$response, $bookingId] = $db->withLock('appointments', function () use ($db, $slots, $f, $details, $req, $ok) {
            return $db->transaction(function () use ($db, $slots, $f, $details, $req, $ok) {
                if ($this->recentDuplicate('appointment', $f, [], $details, $f['email'], 'appointment', null, $f['start'])) {
                    return [new Response(201, ['message' => $ok]), null];
                }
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
                $b = $db->one('SELECT * FROM bookings WHERE id = ?', [$bookingId]);
                $calendar = (new Calendar($this->app))->links($b, $db->one('SELECT * FROM contacts WHERE id = ?', [$contactId]), 'c');
                return [new Response(201, ['message' => $ok] + ($calendar ? ['calendar' => $calendar] : [])), $bookingId];
            });
        });
        if ($bookingId !== null) {
            $this->app->sendMailsFor($bookingId);
        }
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

    /** Seconds within which the same submit (same e-mail, same camp/date/slot) counts as a double click. */
    public const DEDUPE_SECONDS = 600;

    /**
     * The exact same form sent again within a few minutes (double click, flaky network, browser retry)
     * → don't store it twice. A corrected re-submit (any field different) is a new booking as before.
     * Fingerprint of the whole normalised form, remembered in rate_limits for DEDUPE_SECONDS.
     */
    private function recentDuplicate(string $route, array $f, array $children, array $details, string $email, ?string $kind, ?int $offerId, ?string $start): ?array
    {
        $db = $this->app->db();
        $bucket = 'dup:' . hash('sha256', json_encode([$route, $f, $children, $details], JSON_UNESCAPED_UNICODE));
        $cutoff = gmdate('Y-m-d\TH:i:s\Z', time() - self::DEDUPE_SECONDS);
        $seen = $db->one('SELECT id, window_start FROM rate_limits WHERE bucket = ?', [$bucket]);
        if (!$seen || $seen['window_start'] < $cutoff) {
            if ($seen) {
                $db->update('rate_limits', (int) $seen['id'], ['window_start' => Db::now(), 'hits' => 1]);
            } else {
                $db->insert('rate_limits', ['bucket' => $bucket, 'window_start' => Db::now(), 'hits' => 1]);
            }
            return null;
        }
        // Same answer as the first time: find that booking.
        $sql = 'SELECT b.id, b.waitlist FROM bookings b JOIN contacts c ON c.id = b.contact_id WHERE c.email = ? AND b.created_at >= ?';
        $params = [$email, $cutoff];
        if ($offerId !== null) {
            $sql .= ' AND b.offer_id = ?';
            $params[] = $offerId;
        } elseif ($start !== null) {
            $sql .= " AND b.kind = 'appointment' AND b.start = ?";
            $params[] = $start;
        } else {
            $sql .= ' AND b.kind = ?';
            $params[] = $kind;
        }
        $row = $db->one($sql . ' ORDER BY b.id DESC LIMIT 1', $params);
        return $row ? ['id' => (int) $row['id'], 'waitlist' => (bool) $row['waitlist']] : null;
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
