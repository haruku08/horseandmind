<?php
declare(strict_types=1);

/**
 * Admin writes added in module crm-admin: edit contacts/children, manual bookings («+ Buchung»),
 * delete a contact on request (revDSG), mail status + resend. Every write: session + CSRF + audit log.
 */
final class AdminRecords
{
    public const SALUTATIONS = ['', 'Frau', 'Herr', 'Familie'];
    private const CONTACT_FIELDS = ['firstName' => 'first_name', 'lastName' => 'last_name', 'email' => 'email', 'email2' => 'email2', 'phone' => 'phone', 'street' => 'street', 'zip' => 'zip', 'city' => 'city'];

    public function __construct(private App $app) {}

    /** PATCH /admin/contacts/{id} */
    public function updateContact(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $c = $this->contact($id);
        $change = [];
        if (array_key_exists('salutation', $req->body)) {
            $sal = (string) $req->body['salutation'];
            if (!in_array($sal, self::SALUTATIONS, true)) {
                throw new HttpError(400, 'Bitte wähle Frau, Herr oder Familie.');
            }
            if ($sal !== $c['salutation']) {
                $change['salutation'] = $sal;
            }
        }
        foreach (self::CONTACT_FIELDS as $field => $col) {
            if (!array_key_exists($field, $req->body)) {
                continue;
            }
            $v = $req->body[$field];
            if (!is_scalar($v) && $v !== null) {
                throw new HttpError(400, 'Die Angaben konnten nicht gelesen werden.');
            }
            $v = trim((string) $v);
            if (mb_strlen($v) > (Input::FIELDS[$field] ?? 190)) {
                throw new HttpError(400, 'Eine Angabe ist zu lang. Bitte kürze sie.');
            }
            if ($field === 'email' || $field === 'email2') {
                $v = mb_strtolower($v);
                if (($field === 'email' || $v !== '') && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
                    throw new HttpError(400, 'Bitte gib eine gültige E-Mail-Adresse ein.');
                }
            }
            if ($v !== $c[$col]) {
                $change[$col] = $v;
            }
        }
        foreach (['email', 'email2'] as $col) {
            if (($change[$col] ?? '') === '') {
                continue;
            }
            $other = $db->one('SELECT id, first_name, last_name FROM contacts WHERE (email = ? OR email2 = ?) AND id <> ?', [$change[$col], $change[$col], $c['id']]);
            if ($other) {
                throw new HttpError(409, 'Diese E-Mail gehört schon zu ' . trim($other['first_name'] . ' ' . $other['last_name']) . '.');
            }
        }
        $main = $change['email'] ?? $c['email'];
        $second = $change['email2'] ?? $c['email2'];
        if ($second !== '' && $second === $main) {
            throw new HttpError(400, 'Die zweite E-Mail ist gleich wie die Haupt-E-Mail.');
        }
        if ($change) {
            $db->transaction(function () use ($db, $c, $change, $user) {
                $db->update('contacts', (int) $c['id'], $change);
                (new Audit($db))->log((int) $user['id'], 'contact.update', 'contact', 'c_' . $c['id'], array_intersect_key($c, $change), $change);
            });
        }
        // «Keine Rundmails» (unsubscribed, e.g. after a reply «Abmelden»)
        if (array_key_exists('noMail', $req->body)) {
            $out = (bool) $req->body['noMail'];
            if ($out !== isset(Mailings::optedOut($db)[(int) $c['id']])) {
                $db->transaction(function () use ($db, $c, $out, $user) {
                    Mailings::setOptOut($db, (int) $c['id'], $out);
                    (new Audit($db))->log((int) $user['id'], 'contact.update', 'contact', 'c_' . $c['id'], null, ['noMail' => $out]);
                });
            }
        }
        return ['ok' => true];
    }

    /** PATCH /admin/children/{id} {name?, age?, notes?} – age is turned into a birth year like in the forms */
    public function updateChild(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $k = $db->one('SELECT * FROM children WHERE id = ?', [self::num($id, 'k')]) ?? throw new HttpError(404, 'Dieses Kind gibt es nicht.');
        $change = [];
        if (array_key_exists('name', $req->body)) {
            $name = trim((string) (is_scalar($req->body['name']) ? $req->body['name'] : ''));
            if ($name === '' || mb_strlen($name) > 100) {
                throw new HttpError(400, 'Bitte gib den Namen des Kindes ein.');
            }
            $change['name'] = $name;
        }
        if (array_key_exists('age', $req->body)) {
            $age = $req->body['age'];
            if ($age === null || $age === '') {
                $change['birth_year'] = null;
            } elseif (is_numeric($age) && (int) $age >= 0 && (int) $age <= 25) {
                $change['birth_year'] = (int) substr($this->app->today(), 0, 4) - (int) $age;
            } else {
                throw new HttpError(400, 'Bitte gib ein Alter zwischen 0 und 25 ein.');
            }
        }
        if (array_key_exists('notes', $req->body)) {
            $notes = trim((string) (is_scalar($req->body['notes']) ? $req->body['notes'] : ''));
            if (mb_strlen($notes) > 1000) {
                throw new HttpError(400, 'Die Hinweise sind zu lang.');
            }
            $change['notes'] = $notes;
        }
        if ($change) {
            $db->transaction(function () use ($db, $k, $change, $user) {
                $db->update('children', (int) $k['id'], $change);
                (new Audit($db))->log((int) $user['id'], 'child.update', 'child', 'k_' . $k['id'], array_intersect_key($k, $change), $change);
            });
        }
        return ['ok' => true];
    }

    /**
     * POST /admin/bookings – a booking taken by phone/WhatsApp.
     * {contactId} or {firstName, lastName, email, phone, …}; kind camp|interest|appointment;
     * camp: offer (slug); appointment: service + start; children [{name, age, notes}]; message; sendMail (default false).
     */
    public function createBooking(Request $req): Response
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $body = $req->body;
        $kind = (string) ($body['kind'] ?? '');
        if (!in_array($kind, ['camp', 'interest', 'appointment'], true)) {
            throw new HttpError(400, 'Bitte wähle, was gebucht wurde.');
        }
        $f = Input::fields(array_intersect_key($body, Input::FIELDS));
        $existing = null;
        if (!empty($body['contactId'])) {
            $existing = $this->contact((string) $body['contactId']);
        } else {
            Input::requireContact($f);
        }
        $children = $kind === 'appointment' ? [] : Input::children($body['children'] ?? null);
        if ($kind === 'camp' && !$children) {
            throw new HttpError(400, 'Bitte gib mindestens ein Kind an.');
        }
        $offer = null;
        if ($kind === 'camp') {
            $offer = (new Offers($db))->bySlug((string) ($body['offer'] ?? '')) ?? throw new HttpError(400, 'Bitte wähle ein Camp aus der Liste.');
        }
        if ($kind === 'appointment') {
            if (!(new Slots($db))->knows($f['service']) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $f['start'])) {
                throw new HttpError(400, 'Bitte wähle Angebot, Datum und Zeit.');
            }
        }
        $sendMail = ($body['sendMail'] ?? false) === true;
        $amount = array_key_exists('amount', $body) && $body['amount'] !== '' && $body['amount'] !== null ? Money::parse($body['amount']) : false; // false = default
        $salutation = (string) ($body['salutation'] ?? '');
        if (!in_array($salutation, self::SALUTATIONS, true)) {
            throw new HttpError(400, 'Bitte wähle Frau, Herr oder Familie.');
        }

        $bookingId = $db->transaction(function () use ($db, $kind, $f, $existing, $children, $offer, $user, $amount, $salutation) {
            $contacts = new Contacts($db);
            $contactId = $existing ? (int) $existing['id'] : $contacts->upsert(['source' => 'admin'] + $f);
            if (!$existing && $salutation !== '') {
                $db->update('contacts', $contactId, ['salutation' => $salutation]);
            }
            $kids = $children ? $contacts->upsertChildren($contactId, $children, $this->app->today()) : [];
            $wait = false;
            if ($offer) {
                $o = $db->one('SELECT * FROM offers WHERE id = ?' . $db->forUpdate(), [$offer['id']]);
                $wait = $o['seats'] !== null && (new Offers($db))->seatsTaken((int) $o['id']) + count($kids) > (int) $o['seats'];
            }
            $id = $db->insert('bookings', [
                'contact_id' => $contactId,
                'kind' => $kind,
                'offer_id' => $offer['id'] ?? null,
                'service' => $kind === 'appointment' ? $f['service'] : null,
                'start' => $kind === 'appointment' ? $f['start'] : null,
                'status' => $kind === 'interest' ? 'neu' : 'gebucht',
                'waitlist' => $wait ? 1 : 0,
                'amount_rp' => $amount !== false ? $amount : ($offer && $offer['price_chf'] !== null ? (int) $offer['price_chf'] * 100 * count($kids) : null),
                'source' => 'admin:' . $user['id'],
                'message' => $f['message'],
                'details' => '{}',
            ]);
            foreach ($kids as $k) {
                $db->insert('booking_children', ['booking_id' => $id, 'child_id' => $k['id'], 'age_at_booking' => $k['age']], false);
            }
            (new Audit($db))->log((int) $user['id'], 'booking.create', 'booking', 'b_' . $id, null, ['kind' => $kind, 'contactId' => 'c_' . $contactId, 'waitlist' => $wait]);
            return $id;
        });
        if ($sendMail) {
            $db->transaction(fn () => $this->app->notifications()->queueFor($bookingId, true, false));
            $this->app->sendMailsFor($bookingId);
        }
        $b = $db->one('SELECT contact_id, waitlist FROM bookings WHERE id = ?', [$bookingId]);
        return new Response(201, ['id' => 'b_' . $bookingId, 'contactId' => 'c_' . $b['contact_id'], 'waitlist' => (bool) $b['waitlist']]);
    }

    /** DELETE /admin/contacts/{id} {confirm: <the contact's e-mail>} – erases everything about the person. */
    /**
     * POST /admin/contacts/{id}/merge {into: "c_…"} – a duplicate is merged into another contact and then removed:
     * bookings, notes, tasks, consents, mails and horses move over; children with the same name become one
     * (the bookings keep them); empty fields of the kept contact are filled. The duplicate's e-mail is not kept
     * (add it as second e-mail by hand if it is still used).
     */
    public function mergeContact(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $from = $this->contact($id);
        $into = $this->contact((string) ($req->body['into'] ?? ''));
        if ((int) $from['id'] === (int) $into['id']) {
            throw new HttpError(400, 'Bitte einen anderen Kontakt wählen.');
        }
        $counts = $db->transaction(function () use ($db, $from, $into, $user) {
            $f = (int) $from['id'];
            $t = (int) $into['id'];
            $now = Db::now();
            $n = ['bookings' => 0, 'children' => 0, 'notes' => 0, 'tasks' => 0];
            foreach ($db->all('SELECT * FROM children WHERE contact_id = ?', [$f]) as $k) {
                $same = $db->one('SELECT * FROM children WHERE contact_id = ? AND LOWER(name) = ?', [$t, mb_strtolower(trim($k['name']))]);
                if ($same) {
                    foreach ($db->all('SELECT booking_id FROM booking_children WHERE child_id = ?', [$k['id']]) as $bc) {
                        $dup = $db->value('SELECT booking_id FROM booking_children WHERE booking_id = ? AND child_id = ?', [$bc['booking_id'], $same['id']]);
                        if ($dup === null) {
                            $db->run('UPDATE booking_children SET child_id = ? WHERE booking_id = ? AND child_id = ?', [$same['id'], $bc['booking_id'], $k['id']]);
                        }
                    }
                    $db->run('DELETE FROM booking_children WHERE child_id = ?', [$k['id']]);
                    $fill = array_filter(['birth_year' => $k['birth_year'], 'notes' => $k['notes']], fn ($v, $col) => $v !== null && $v !== '' && ($same[$col] === null || $same[$col] === ''), ARRAY_FILTER_USE_BOTH);
                    if ($fill) {
                        $db->run('UPDATE children SET ' . implode(', ', array_map(fn ($c) => "$c = ?", array_keys($fill))) . ', updated_at = ? WHERE id = ?', [...array_values($fill), $now, $same['id']]);
                    }
                    $db->run('DELETE FROM children WHERE id = ?', [$k['id']]);
                } else {
                    $db->run('UPDATE children SET contact_id = ?, updated_at = ? WHERE id = ?', [$t, $now, $k['id']]);
                }
                $n['children']++;
            }
            $n['bookings'] = $db->run('UPDATE bookings SET contact_id = ? WHERE contact_id = ?', [$t, $f])->rowCount();
            $n['notes'] = $db->run('UPDATE notes SET contact_id = ? WHERE contact_id = ?', [$t, $f])->rowCount();
            $n['tasks'] = $db->run('UPDATE tasks SET contact_id = ? WHERE contact_id = ?', [$t, $f])->rowCount();
            $db->run('UPDATE mail_outbox SET contact_id = ? WHERE contact_id = ?', [$t, $f]);
            $db->run('UPDATE horses SET owner_contact_id = ? WHERE owner_contact_id = ?', [$t, $f]);
            // consents: keep the kept contact's own; a withdrawal (Rundmail opt-out) of the duplicate is not carried over
            $db->run('DELETE FROM consents WHERE contact_id = ?', [$f]);
            $fill = [];
            foreach (['first_name', 'last_name', 'phone', 'street', 'zip', 'city', 'salutation'] as $col) {
                if ((string) $into[$col] === '' && (string) $from[$col] !== '') {
                    $fill[$col] = $from[$col];
                }
            }
            foreach (['zoho_id', 'bexio_contact_id'] as $col) {
                if ($into[$col] === null && $from[$col] !== null) {
                    $fill[$col] = $from[$col];
                }
            }
            if ($from['created_at'] < $into['created_at']) {
                $fill['created_at'] = $from['created_at'];
            }
            $db->run('DELETE FROM contacts WHERE id = ?', [$f]);
            if ($fill) {
                $db->update('contacts', $t, $fill);
            }
            (new Audit($db))->log((int) $user['id'], 'contact.merge', 'contact', 'c_' . $t, null, $n + ['from' => 'c_' . $f]);
            return $n;
        });
        return ['ok' => true, 'into' => 'c_' . $into['id'], 'moved' => $counts];
    }

    public function deleteContact(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $c = $this->contact($id);
        if (mb_strtolower(trim((string) ($req->body['confirm'] ?? ''))) !== $c['email']) {
            throw new HttpError(400, 'Zur Bestätigung bitte die E-Mail-Adresse des Kontakts eingeben.');
        }
        $counts = $db->transaction(function () use ($db, $c, $user) {
            $cid = (int) $c['id'];
            $bookingIds = array_map('intval', array_column($db->all('SELECT id FROM bookings WHERE contact_id = ?', [$cid]), 'id'));
            $childIds = array_map('intval', array_column($db->all('SELECT id FROM children WHERE contact_id = ?', [$cid]), 'id'));
            $in = fn (array $ids) => $ids ? implode(',', array_fill(0, count($ids), '?')) : 'NULL';
            $n = ['mails' => 0, 'notes' => 0, 'tasks' => 0];
            if ($bookingIds) {
                $n['tasks'] += $db->run('DELETE FROM tasks WHERE booking_id IN (' . $in($bookingIds) . ')', $bookingIds)->rowCount();
                $n['mails'] = $db->run('DELETE FROM mail_outbox WHERE booking_id IN (' . $in($bookingIds) . ')', $bookingIds)->rowCount();
                $n['notes'] = $db->run('DELETE FROM notes WHERE booking_id IN (' . $in($bookingIds) . ')', $bookingIds)->rowCount();
                $db->run('DELETE FROM booking_children WHERE booking_id IN (' . $in($bookingIds) . ')', $bookingIds);
            }
            $n['mails'] += $db->run('DELETE FROM mail_outbox WHERE contact_id = ?', [$cid])->rowCount();
            $n['notes'] += $db->run('DELETE FROM notes WHERE contact_id = ?', [$cid])->rowCount();
            $n['tasks'] += $db->run('DELETE FROM tasks WHERE contact_id = ?', [$cid])->rowCount();
            $n['bookings'] = $db->run('DELETE FROM bookings WHERE contact_id = ?', [$cid])->rowCount();
            $n['children'] = $db->run('DELETE FROM children WHERE contact_id = ?', [$cid])->rowCount();
            $db->run('DELETE FROM consents WHERE contact_id = ?', [$cid]);
            // Boarding horses of this owner stay (they are in the stable), without the owner and inactive.
            $db->run('UPDATE horses SET owner_contact_id = NULL, active = 0, updated_at = ? WHERE owner_contact_id = ?', [Db::now(), $cid]);
            // Older audit entries may quote this person's values (address, children's notes) – drop them.
            $refs = array_merge(['c_' . $cid], array_map(fn ($i) => 'b_' . $i, $bookingIds), array_map(fn ($i) => 'k_' . $i, $childIds));
            $db->run("DELETE FROM audit_log WHERE entity IN ('contact', 'booking', 'child') AND entity_id IN (" . $in($refs) . ')', $refs);
            // Bookings deleted earlier keep a copy in the change log – it goes with the person.
            $db->run("DELETE FROM audit_log WHERE action = 'booking.delete' AND after_json LIKE ?", ['%"contactId":"c_' . $cid . '"%']);
            $db->run('DELETE FROM contacts WHERE id = ?', [$cid]);
            // One line stays, without personal data.
            (new Audit($db))->log((int) $user['id'], 'contact.delete', 'contact', 'c_' . $cid, null, $n);
            return $n;
        });
        return ['ok' => true, 'deleted' => $counts];
    }

    /**
     * DELETE /admin/bookings/{id} – removes one booking (test entry, double sign-up …); the contact and the children stay.
     * Notes move to the contact, finished to-dos stay on the contact, open to-dos and the booking's mails are removed
     * (nothing queued goes out any more). The whole booking goes to the change log, so it can be put back by hand.
     */
    public function deleteBooking(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $b = $db->one('SELECT * FROM bookings WHERE id = ?', [self::num($id, 'b')]) ?? throw new HttpError(404, 'Diese Buchung gibt es nicht.');
        $counts = $db->transaction(function () use ($db, $b, $user) {
            $bid = (int) $b['id'];
            $cid = (int) $b['contact_id'];
            $children = $db->all('SELECT child_id, age_at_booking FROM booking_children WHERE booking_id = ?', [$bid]);
            $mails = $db->all('SELECT kind, to_email, status, sent_at FROM mail_outbox WHERE booking_id = ?', [$bid]);
            $n = [
                'notes' => $db->run('UPDATE notes SET booking_id = NULL, contact_id = ? WHERE booking_id = ?', [$cid, $bid])->rowCount(),
                'tasks' => $db->run('DELETE FROM tasks WHERE booking_id = ? AND done_at IS NULL', [$bid])->rowCount(),
                'mails' => $db->run('DELETE FROM mail_outbox WHERE booking_id = ?', [$bid])->rowCount(),
            ];
            $db->run('UPDATE tasks SET contact_id = COALESCE(contact_id, ?), booking_id = NULL WHERE booking_id = ?', [$cid, $bid]);
            $db->run('DELETE FROM booking_children WHERE booking_id = ?', [$bid]);
            $db->run('DELETE FROM bookings WHERE id = ?', [$bid]);
            (new Audit($db))->log((int) $user['id'], 'booking.delete', 'booking', 'b_' . $bid,
                $b + ['children' => $children, 'mails' => $mails], $n + ['contactId' => 'c_' . $cid]);
            return $n;
        });
        return ['ok' => true, 'deleted' => $counts];
    }

    /** POST /admin/mails/{id}/resend – a failed (or stuck) mail is tried again right away. */
    public function resendMail(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $m = $db->one('SELECT id, booking_id, status FROM mail_outbox WHERE id = ?', [self::num($id, 'm')]) ?? throw new HttpError(404, 'Diese E-Mail gibt es nicht.');
        if ($m['status'] === 'sent') {
            throw new HttpError(409, 'Diese E-Mail wurde schon gesendet.');
        }
        $db->update('mail_outbox', (int) $m['id'], ['status' => 'pending', 'attempts' => 0, 'next_at' => Db::now()]);
        (new Audit($db))->log((int) $user['id'], 'mail.resend', 'mail', 'm_' . $m['id'], null, null);
        $this->app->outbox()->send($m['booking_id'] === null ? null : (int) $m['booking_id']);
        $status = (string) $db->value('SELECT status FROM mail_outbox WHERE id = ?', [$m['id']]);
        return ['ok' => $status === 'sent', 'status' => $status];
    }

    private function contact(string $id): array
    {
        return $this->app->db()->one('SELECT * FROM contacts WHERE id = ?', [self::num($id, 'c')]) ?? throw new HttpError(404, 'Diesen Kontakt gibt es nicht.');
    }

    /** "c_12" → 12 */
    private static function num(string $id, string $prefix): int
    {
        if (!preg_match('/^' . $prefix . '_(\d{1,18})$/', $id, $m)) {
            throw new HttpError(404, 'Nicht gefunden.');
        }
        return (int) $m[1];
    }
}
