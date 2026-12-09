<?php
declare(strict_types=1);

/**
 * Admin API – the server side of HMMock.crm. Snapshot shape and field names follow mock-api.js,
 * so admin.js can switch over with little change (module crm-admin).
 */
final class Admin
{
    private const TZ = 'Europe/Zurich';

    public function __construct(private App $app) {}

    private function db(): Db
    {
        return $this->app->db();
    }

    /** GET /admin/data – everything the CRM shows (fine at a few hundred contacts). */
    public function data(Request $req): array
    {
        $this->app->auth()->require($req, false);
        $db = $this->db();
        Tasks::ensureTeamForUsers($db);
        $year = (int) substr($this->app->today(), 0, 4);
        $offers = $db->all('SELECT * FROM offers ORDER BY date_from, weekday, time_from');
        $slugById = array_column($offers, 'slug', 'id');
        $childIds = [];
        foreach ($db->all('SELECT booking_id, child_id FROM booking_children ORDER BY child_id') as $bc) {
            $childIds[$bc['booking_id']][] = 'k_' . $bc['child_id'];
        }
        $taken = new Offers($db);
        $optedOut = Mailings::optedOut($db);

        return [
            'contacts' => array_map(fn ($c) => [
                'id' => 'c_' . $c['id'], 'salutation' => $c['salutation'], 'firstName' => $c['first_name'], 'lastName' => $c['last_name'], 'email' => $c['email'],
                'email2' => (string) ($c['email2'] ?? ''), 'phone' => $c['phone'], 'street' => $c['street'], 'zip' => $c['zip'], 'city' => $c['city'],
                'source' => $c['source'], 'createdAt' => $this->local($c['created_at']), 'noMail' => isset($optedOut[(int) $c['id']]),
            ], $db->all('SELECT * FROM contacts WHERE deleted_at IS NULL ORDER BY id')),
            'children' => array_map(fn ($k) => [
                'id' => 'k_' . $k['id'], 'contactId' => 'c_' . $k['contact_id'], 'name' => $k['name'],
                'age' => $k['birth_year'] === null ? null : $year - (int) $k['birth_year'], 'notes' => (string) $k['notes'],
            ], $db->all('SELECT * FROM children ORDER BY id')),
            'bookings' => array_map(fn ($b) => [
                'id' => 'b_' . $b['id'], 'kind' => $b['kind'], 'status' => $b['status'], 'contactId' => 'c_' . $b['contact_id'],
                'campId' => $b['offer_id'] === null ? null : $slugById[$b['offer_id']] ?? null,
                'childIds' => $childIds[$b['id']] ?? [], 'waitlist' => (bool) $b['waitlist'],
                'service' => $b['service'], 'start' => $b['start'], 'createdAt' => $this->local($b['created_at']),
                'source' => $b['source'], 'message' => (string) $b['message'], 'details' => json_decode((string) $b['details'], true) ?: (object) [],
                'amount' => Money::chf($b['amount_rp'] === null ? null : (int) $b['amount_rp']), 'paidAt' => $b['paid_at'] === null ? null : $this->local($b['paid_at']),
                'horseId' => $b['horse_id'] === null ? null : 'h_' . $b['horse_id'], 'box' => $b['box'], 'from' => $b['period_from'], 'to' => $b['period_to'],
            ], $db->all('SELECT * FROM bookings ORDER BY id')),
            'notes' => array_map(fn ($n) => [
                'id' => 'n_' . $n['id'], 'bookingId' => $n['booking_id'] === null ? null : 'b_' . $n['booking_id'],
                'contactId' => $n['contact_id'] === null ? null : 'c_' . $n['contact_id'], 'text' => $n['text'], 'createdAt' => $this->local($n['created_at']),
            ], $db->all('SELECT * FROM notes ORDER BY id')),
            'offers' => array_map(fn ($o) => [
                'id' => $o['slug'], 'type' => $o['type'], 'title' => $o['title'], 'camp' => $o['camp'],
                'start' => $o['date_from'], 'end' => $o['date_to'], 'weekday' => $o['weekday'] === null ? null : (int) $o['weekday'],
                'time' => $o['time_from'] ? $o['time_from'] . '–' . $o['time_to'] : null, 'price' => $o['price_chf'] === null ? null : (int) $o['price_chf'],
                'seats' => $o['seats'] === null ? null : (int) $o['seats'], 'status' => $o['status'], 'seatsTaken' => $taken->seatsTaken((int) $o['id']),
            ], $offers),
            'campSeats' => (object) array_filter(array_column(array_map(fn ($o) => ['k' => $o['slug'], 'v' => $o['seats'] === null ? null : (int) $o['seats']], $offers), 'v', 'k'), fn ($v) => $v !== null),
            'availability' => $this->availabilityData(),
            // Mail status per booking (no bodies, no addresses of staff alerts needed in the UI).
            'mails' => array_map(fn ($m) => [
                'id' => 'm_' . $m['id'], 'bookingId' => $m['booking_id'] === null ? null : 'b_' . $m['booking_id'], 'kind' => $m['kind'],
                'to' => $m['to_email'], 'status' => $m['status'], 'attempts' => (int) $m['attempts'],
                'sentAt' => $m['sent_at'] === null ? null : $this->local($m['sent_at']), 'createdAt' => $this->local($m['created_at']),
            ], $db->all('SELECT id, booking_id, kind, to_email, status, attempts, sent_at, created_at FROM mail_outbox WHERE mailing_id IS NULL ORDER BY id')),
            'tasks' => array_map(fn ($t) => [
                'id' => 't_' . $t['id'], 'title' => $t['title'], 'type' => $t['type'], 'due' => $t['due_date'], 'time' => $t['due_time'],
                'doneAt' => $t['done_at'] === null ? null : $this->local($t['done_at']),
                'contactId' => $t['contact_id'] === null ? null : 'c_' . $t['contact_id'], 'bookingId' => $t['booking_id'] === null ? null : 'b_' . $t['booking_id'],
                'offerId' => $t['offer_id'] === null ? null : ($slugById[$t['offer_id']] ?? null), 'horseId' => $t['horse_id'] === null ? null : 'h_' . $t['horse_id'], 'assigneeId' => $t['assignee_id'] === null ? null : 'tm_' . $t['assignee_id'],
                'notes' => (string) $t['notes'], 'createdAt' => $this->local($t['created_at']),
            ], $db->all('SELECT * FROM tasks ORDER BY due_date, due_time, id')),
            'team' => array_map(fn ($m) => [
                'id' => 'tm_' . $m['id'], 'name' => $m['name'], 'role' => $m['role'], 'email' => $m['email'], 'phone' => $m['phone'],
                'active' => (bool) $m['active'], 'userId' => $m['user_id'] === null ? null : 'u_' . $m['user_id'], 'notes' => (string) $m['notes'],
            ], $db->all('SELECT * FROM team_members ORDER BY active DESC, name')),
            'assignments' => Team::assignments($db, $slugById),
            'horses' => Stable::snapshot($db),
            'stable' => Stable::places($db),
            'invitations' => Invitations::pending($db, fn ($t) => $this->local($t)),
            'users' => array_map(fn ($u) => [
                'id' => 'u_' . $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'has2fa' => $u['totp_secret'] !== null,
                'lastLoginAt' => $u['last_login_at'] === null ? null : $this->local($u['last_login_at']),
            ], $db->all('SELECT * FROM users ORDER BY id')),
        ] + Mailings::snapshot($db, fn ($t) => $this->local($t));
    }

    /** PATCH /admin/bookings/{id} {status?, waitlist?} */
    public function updateBooking(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->db();
        $b = $db->one('SELECT * FROM bookings WHERE id = ?', [$this->num($id, 'b')]) ?? throw new HttpError(404, 'Diese Buchung gibt es nicht.');
        $change = [];
        if (array_key_exists('status', $req->body)) {
            if (!in_array($req->body['status'], Bookings::STATUSES, true)) {
                throw new HttpError(400, 'Unbekannter Status.');
            }
            $change['status'] = $req->body['status'];
        }
        if (array_key_exists('waitlist', $req->body)) {
            $change['waitlist'] = $req->body['waitlist'] ? 1 : 0;
        }
        if (array_key_exists('amount', $req->body)) {
            $change['amount_rp'] = Money::parse($req->body['amount']);
        }
        // «Bezahlt» (paid date) and the status «bezahlt» stay in step:
        // paid → status at least «bezahlt»; status «bezahlt» → paid today if no date yet; not paid → back to «gebucht».
        $status = $change['status'] ?? $b['status'];
        if (array_key_exists('paid', $req->body)) {
            if ($req->body['paid']) {
                $change['paid_at'] = $b['paid_at'] ?? Db::now();
                if (in_array($status, ['neu', 'kontaktiert', 'gebucht'], true)) {
                    $change['status'] = 'bezahlt';
                }
            } else {
                $change['paid_at'] = null;
                if ($status === 'bezahlt') {
                    $change['status'] = 'gebucht';
                }
            }
        } elseif (($change['status'] ?? null) === 'bezahlt' && $b['paid_at'] === null) {
            $change['paid_at'] = Db::now();
        }
        if (!$change) {
            throw new HttpError(400, 'Nichts zu ändern.');
        }
        $db->transaction(function () use ($db, $b, $change, $user) {
            $db->update('bookings', (int) $b['id'], $change);
            (new Audit($db))->log((int) $user['id'], 'booking.update', 'booking', 'b_' . $b['id'],
                array_intersect_key($b, $change), $change);
        });
        return ['ok' => true];
    }

    /** POST /admin/bookings/{id}/notes {text} */
    public function addNote(Request $req, string $id): Response
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->db();
        $b = $db->one('SELECT id, contact_id FROM bookings WHERE id = ?', [$this->num($id, 'b')]) ?? throw new HttpError(404, 'Diese Buchung gibt es nicht.');
        $text = trim((string) (is_scalar($req->body['text'] ?? null) ? $req->body['text'] : ''));
        if ($text === '' || mb_strlen($text) > 4000) {
            throw new HttpError(400, $text === '' ? 'Die Notiz ist leer.' : 'Die Notiz ist zu lang.');
        }
        $noteId = $db->transaction(function () use ($db, $b, $text, $user) {
            $nid = $db->insert('notes', ['booking_id' => $b['id'], 'contact_id' => $b['contact_id'], 'user_id' => $user['id'], 'text' => $text]);
            (new Audit($db))->log((int) $user['id'], 'note.create', 'note', 'n_' . $nid, null, ['bookingId' => 'b_' . $b['id']]);
            return $nid;
        });
        return new Response(201, ['id' => 'n_' . $noteId]);
    }

    /** PATCH /admin/offers/{slug} {seats?, status?} */
    public function updateOffer(Request $req, string $slug): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->db();
        $o = (new Offers($db))->bySlug($slug) ?? throw new HttpError(404, 'Dieses Angebot gibt es nicht.');
        $change = [];
        if (array_key_exists('seats', $req->body)) {
            $s = $req->body['seats'];
            if ($s === null || $s === '') {
                $change['seats'] = null;
            } elseif (is_numeric($s) && (int) $s >= 0 && (int) $s <= 100) {
                $change['seats'] = (int) $s;
            } else {
                throw new HttpError(400, 'Bitte gib eine Zahl zwischen 0 und 100 ein.');
            }
        }
        if (array_key_exists('status', $req->body)) {
            if (!in_array($req->body['status'], Offers::STATUSES, true)) {
                throw new HttpError(400, 'Unbekannter Status.');
            }
            $change['status'] = $req->body['status'];
        }
        if (!$change) {
            throw new HttpError(400, 'Nichts zu ändern.');
        }
        $db->update('offers', (int) $o['id'], $change);
        (new Audit($db))->log((int) $user['id'], 'offer.update', 'offer', $slug, array_intersect_key($o, $change), $change);
        return ['ok' => true];
    }

    /** GET /admin/availability */
    public function availability(Request $req): array
    {
        $this->app->auth()->require($req, false);
        return $this->availabilityData();
    }

    /** PUT /admin/availability {hours: {weekday: [[from, to]]}, blocked: [YYYY-MM-DD]} – replaces both */
    public function setAvailability(Request $req): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $hours = $req->body['hours'] ?? null;
        $blocked = $req->body['blocked'] ?? [];
        if (!is_array($hours) || !is_array($blocked) || count($blocked) > 400) {
            throw new HttpError(400, 'Die Öffnungszeiten konnten nicht gelesen werden.');
        }
        $rows = [];
        foreach ($hours as $wd => $ranges) {
            if (!is_numeric($wd) || (int) $wd < 0 || (int) $wd > 6 || !is_array($ranges) || count($ranges) > 6) {
                throw new HttpError(400, 'Die Öffnungszeiten konnten nicht gelesen werden.');
            }
            foreach ($ranges as $r) {
                if (!is_array($r) || count($r) !== 2 || !$this->isTime($r[0]) || !$this->isTime($r[1]) || $r[0] >= $r[1]) {
                    throw new HttpError(400, 'Bitte prüfe die Zeiten: «von» muss vor «bis» liegen (z. B. 09:00–12:00).');
                }
                $rows[] = ['weekday' => (int) $wd, 'time_from' => $r[0], 'time_to' => $r[1]];
            }
        }
        foreach ($blocked as $d) {
            if (!is_string($d) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                throw new HttpError(400, 'Ein gesperrter Tag hat kein gültiges Datum.');
            }
        }
        $db = $this->db();
        $before = $this->availabilityData();
        $db->transaction(function () use ($db, $rows, $blocked) {
            $db->run('DELETE FROM availability');
            $db->run('DELETE FROM blocked_days');
            foreach ($rows as $row) {
                $db->insert('availability', $row);
            }
            foreach (array_unique($blocked) as $d) {
                $db->insert('blocked_days', ['day' => $d]);
            }
        });
        $after = $this->availabilityData();
        (new Audit($db))->log((int) $user['id'], 'availability.update', 'availability', '', $before, $after);
        return $after;
    }

    /** POST /admin/users/{id}/reset-2fa {password, code} – own password + current code of the person resetting */
    public function reset2fa(Request $req, string $id): array
    {
        $auth = $this->app->auth();
        [$user] = $auth->require($req, true);
        $targetId = $this->num($id, 'u');
        if ($targetId === (int) $user['id']) {
            throw new HttpError(400, 'Dein eigenes 2FA kann nur das andere Konto zurücksetzen.');
        }
        $target = $auth->users()->byId($targetId) ?? throw new HttpError(404, 'Dieses Konto gibt es nicht.');
        $auth->confirm($user, $req);
        $db = $this->db();
        $db->transaction(function () use ($db, $auth, $target, $user) {
            $auth->users()->reset2fa((int) $target['id']);
            $db->run('DELETE FROM sessions WHERE user_id = ?', [$target['id']]);
            (new Audit($db))->log((int) $user['id'], 'user.2fa_reset', 'user', 'u_' . $target['id'], null, null);
        });
        return ['ok' => true, 'message' => $target['name'] . ' richtet die App beim nächsten Login neu ein.'];
    }

    /** POST /admin/password {password, code, newPassword} – change own password */
    public function changePassword(Request $req): array
    {
        $auth = $this->app->auth();
        [$user, $session] = $auth->require($req, true);
        $auth->confirm($user, $req);
        $new = (string) (is_scalar($req->body['newPassword'] ?? null) ? $req->body['newPassword'] : '');
        Users::checkPasswordStrength($new);
        $db = $this->db();
        $db->update('users', (int) $user['id'], ['password_hash' => Users::hashPassword($new)]);
        $db->run('DELETE FROM sessions WHERE user_id = ? AND id <> ?', [$user['id'], $session['id']]); // other devices are logged out
        (new Audit($db))->log((int) $user['id'], 'user.password', 'user', 'u_' . $user['id'], null, null);
        return ['ok' => true];
    }

    private function availabilityData(): array
    {
        $hours = (object) [];
        foreach ($this->db()->all('SELECT weekday, time_from, time_to FROM availability ORDER BY weekday, time_from') as $h) {
            $hours->{$h['weekday']}[] = [$h['time_from'], $h['time_to']];
        }
        return ['hours' => $hours, 'blocked' => array_column($this->db()->all('SELECT day FROM blocked_days ORDER BY day'), 'day')];
    }

    private function isTime(mixed $v): bool
    {
        return is_string($v) && (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v);
    }

    /** "b_12" → 12 */
    private function num(string $id, string $prefix): int
    {
        if (!preg_match('/^' . $prefix . '_(\d{1,18})$/', $id, $m)) {
            throw new HttpError(404, 'Nicht gefunden.');
        }
        return (int) $m[1];
    }

    /** UTC ISO → Swiss local "YYYY-MM-DDTHH:MM" (what the demo stores). */
    private function local(string $utc): string
    {
        return (new DateTimeImmutable($utc))->setTimezone(new DateTimeZone(self::TZ))->format('Y-m-d\TH:i');
    }
}
