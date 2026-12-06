<?php
declare(strict_types=1);

/**
 * Stall (crm-structure step 4, basics only – owner 6 Dec 2026): own horses and boarding horses.
 * Boarding = booking of kind «pension» (contact = owner, amount = monthly price, box, from/until).
 */
final class Stable
{
    public const KINDS = ['eigen', 'pension'];

    public function __construct(private App $app) {}

    /**
     * POST /admin/horses {name, kind, breed, bornYear, notes}
     *   + for a boarder: owner (contactId or firstName/lastName/email/phone), box, from, monthly
     */
    public function create(Request $req): Response
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $body = $req->body;
        $horse = $this->horseFields($body, true);
        $boarding = null;
        $owner = null;
        if ($horse['kind'] === 'pension') {
            $boarding = $this->boardingFields($body, true);
            if (!empty($body['contactId'])) {
                $owner = $db->one('SELECT * FROM contacts WHERE id = ?', [self::num((string) $body['contactId'], 'c')]) ?? throw new HttpError(400, 'Diesen Kontakt gibt es nicht.');
            } else {
                $f = Input::fields(array_intersect_key($body, Input::FIELDS));
                if ($f['firstName'] === '' || $f['lastName'] === '' || !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) {
                    throw new HttpError(400, 'Bitte gib Vor- und Nachname und die E-Mail der Besitzerin / des Besitzers an.');
                }
            }
        }
        $places = self::places($db);
        if ($places['total'] > 0 && $places['free'] === 0 && empty($body['force'])) {
            throw new HttpError(409, 'Alle ' . $places['total'] . ' Plätze sind belegt. Trotzdem erfassen?');
        }
        [$horseId, $bookingId] = $db->transaction(function () use ($db, $horse, $boarding, $owner, $body, $user) {
            $contactId = null;
            if ($boarding) {
                $contactId = $owner ? (int) $owner['id'] : (new Contacts($db))->upsert(['source' => 'admin'] + Input::fields(array_intersect_key($body, Input::FIELDS)));
                $sal = (string) ($body['salutation'] ?? '');
                if (!$owner && in_array($sal, ['Frau', 'Herr', 'Familie'], true)) {
                    $db->update('contacts', $contactId, ['salutation' => $sal]);
                }
            }
            $hid = $db->insert('horses', $horse + ['owner_contact_id' => $contactId]);
            $bid = null;
            if ($boarding) {
                $bid = $db->insert('bookings', [
                    'contact_id' => $contactId, 'kind' => 'pension', 'horse_id' => $hid, 'status' => 'gebucht', 'source' => 'admin:' . $user['id'],
                    'box' => $boarding['box'], 'period_from' => $boarding['period_from'], 'period_to' => $boarding['period_to'] ?? null,
                    'amount_rp' => $boarding['amount_rp'], 'message' => '', 'details' => '{}',
                ]);
            }
            (new Audit($db))->log((int) $user['id'], 'horse.create', 'horse', 'h_' . $hid, null, ['kind' => $horse['kind']]);
            return [$hid, $bid];
        });
        return new Response(201, ['id' => 'h_' . $horseId, 'bookingId' => $bookingId ? 'b_' . $bookingId : null]);
    }

    /** PATCH /admin/horses/{id} – horse fields, active, and (boarders) box / from / until / monthly of the current boarding */
    public function update(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $h = $this->horse($id);
        $change = $this->horseFields($req->body, false);
        unset($change['kind']); // kind is fixed once created
        if (array_key_exists('active', $req->body)) {
            $change['active'] = $req->body['active'] ? 1 : 0;
        }
        $b = $db->one("SELECT * FROM bookings WHERE horse_id = ? AND kind = 'pension' ORDER BY id DESC LIMIT 1", [$h['id']]);
        $bChange = $b ? $this->boardingFields($req->body, false) : [];
        $from = $bChange['period_from'] ?? ($b['period_from'] ?? null);
        $to = array_key_exists('period_to', $bChange) ? $bChange['period_to'] : ($b['period_to'] ?? null);
        if ($from !== null && $to !== null && $to < $from) {
            throw new HttpError(400, '«Bis» liegt vor «seit».');
        }
        // Ending the boarding (until date in the past or today) finishes the booking and the horse leaves the list.
        if (!empty($bChange['period_to']) && $bChange['period_to'] <= $this->app->today()) {
            $bChange['status'] = 'abgeschlossen';
            $change['active'] = 0;
        }
        if (!$change && !$bChange) {
            throw new HttpError(400, 'Nichts zu ändern.');
        }
        $db->transaction(function () use ($db, $h, $b, $change, $bChange, $user) {
            if ($change) {
                $db->update('horses', (int) $h['id'], $change);
            }
            if ($bChange) {
                $db->update('bookings', (int) $b['id'], $bChange);
            }
            (new Audit($db))->log((int) $user['id'], 'horse.update', 'horse', 'h_' . $h['id'], null, array_merge(array_keys($change), array_keys($bChange)));
        });
        return ['ok' => true];
    }

    /** DELETE /admin/horses/{id} – only without bookings or to-dos (otherwise mark inactive). */
    public function delete(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $h = $this->horse($id);
        if ((int) $db->value('SELECT COUNT(*) FROM bookings WHERE horse_id = ?', [$h['id']]) + (int) $db->value('SELECT COUNT(*) FROM tasks WHERE horse_id = ?', [$h['id']])) {
            throw new HttpError(409, 'Dieses Pferd hat eine Pension oder Aufgaben – stattdessen als ehemalig markieren.');
        }
        $db->transaction(function () use ($db, $h, $user) {
            $db->run('DELETE FROM horses WHERE id = ?', [$h['id']]);
            (new Audit($db))->log((int) $user['id'], 'horse.delete', 'horse', 'h_' . $h['id'], null, null);
        });
        return ['ok' => true];
    }

    /** Active horses (own + boarders) vs. places in the stable. */
    public static function places(Db $db): array
    {
        $total = (int) ($db->value("SELECT value FROM settings WHERE name = 'stable_places'") ?? 0);
        $own = (int) $db->value("SELECT COUNT(*) FROM horses WHERE active = 1 AND kind = 'eigen'");
        $boarders = (int) $db->value("SELECT COUNT(*) FROM horses WHERE active = 1 AND kind = 'pension'");
        return ['total' => $total, 'own' => $own, 'boarders' => $boarders, 'free' => max(0, $total - $own - $boarders)];
    }

    /** PATCH /admin/stable {places} */
    public function settings(Request $req): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $p = $req->body['places'] ?? null;
        if (!is_numeric($p) || (int) $p < 0 || (int) $p > 200) {
            throw new HttpError(400, 'Bitte gib die Anzahl Plätze ein (0–200).');
        }
        $db->transaction(function () use ($db, $p, $user) {
            $db->run("UPDATE settings SET value = ?, updated_at = ? WHERE name = 'stable_places'", [(string) (int) $p, Db::now()]);
            (new Audit($db))->log((int) $user['id'], 'stable.places', 'settings', 'stable_places', null, ['places' => (int) $p]);
        });
        return self::places($db);
    }

    public static function snapshot(Db $db): array
    {
        return array_map(fn ($h) => [
            'id' => 'h_' . $h['id'], 'name' => $h['name'], 'kind' => $h['kind'], 'ownerId' => $h['owner_contact_id'] === null ? null : 'c_' . $h['owner_contact_id'],
            'bornYear' => $h['born_year'] === null ? null : (int) $h['born_year'], 'breed' => $h['breed'], 'notes' => (string) $h['notes'], 'active' => (bool) $h['active'],
        ], $db->all('SELECT * FROM horses ORDER BY active DESC, kind, name'));
    }

    private function horseFields(array $body, bool $create): array
    {
        $out = [];
        if ($create || array_key_exists('name', $body)) {
            $name = trim((string) (is_scalar($body['name'] ?? null) ? $body['name'] : ''));
            if ($name === '' || mb_strlen($name) > 60) {
                throw new HttpError(400, 'Bitte gib den Namen des Pferdes ein.');
            }
            $out['name'] = $name;
        }
        if ($create) {
            $kind = (string) ($body['kind'] ?? 'pension');
            if (!in_array($kind, self::KINDS, true)) {
                throw new HttpError(400, 'Eigenes Pferd oder Pensionär?');
            }
            $out['kind'] = $kind;
        }
        if (array_key_exists('breed', $body)) {
            $breed = trim((string) (is_scalar($body['breed']) ? $body['breed'] : ''));
            if (mb_strlen($breed) > 60) {
                throw new HttpError(400, 'Die Rasse ist zu lang.');
            }
            $out['breed'] = $breed;
        }
        if (array_key_exists('bornYear', $body)) {
            $y = $body['bornYear'];
            if ($y === '' || $y === null) {
                $out['born_year'] = null;
            } elseif (is_numeric($y) && (int) $y >= 1980 && (int) $y <= (int) substr($this->app->today(), 0, 4)) {
                $out['born_year'] = (int) $y;
            } else {
                throw new HttpError(400, 'Bitte gib ein Geburtsjahr wie 2012 ein.');
            }
        }
        if (array_key_exists('notes', $body)) {
            $n = trim((string) (is_scalar($body['notes']) ? $body['notes'] : ''));
            if (mb_strlen($n) > 4000) {
                throw new HttpError(400, 'Die Notiz ist zu lang.');
            }
            $out['notes'] = $n === '' ? null : $n;
        }
        return $out;
    }

    /** box, from, until, monthly → booking columns */
    private function boardingFields(array $body, bool $create): array
    {
        $out = [];
        $date = function (string $key, bool $required) use ($body): ?string {
            $v = (string) ($body[$key] ?? '');
            if ($v === '') {
                if ($required) {
                    throw new HttpError(400, 'Bitte gib an, seit wann das Pferd bei uns ist.');
                }
                return null;
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || !checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4))) {
                throw new HttpError(400, 'Bitte gib ein gültiges Datum ein.');
            }
            return $v;
        };
        if ($create || array_key_exists('box', $body)) {
            $box = trim((string) (is_scalar($body['box'] ?? null) ? $body['box'] : ''));
            if (mb_strlen($box) > 40) {
                throw new HttpError(400, 'Die Box-Bezeichnung ist zu lang.');
            }
            $out['box'] = $box === '' ? null : $box;
        }
        if ($create || array_key_exists('from', $body)) {
            $out['period_from'] = $date('from', $create);
        }
        if (array_key_exists('to', $body)) {
            $out['period_to'] = $date('to', false);
        }
        if ($create || array_key_exists('monthly', $body)) {
            $out['amount_rp'] = Money::parse($body['monthly'] ?? null);
        }
        if (isset($out['period_from'], $out['period_to']) && $out['period_to'] < $out['period_from']) {
            throw new HttpError(400, '«Bis» liegt vor «seit».');
        }
        return $out;
    }

    private function horse(string $id): array
    {
        return $this->app->db()->one('SELECT * FROM horses WHERE id = ?', [self::num($id, 'h')]) ?? throw new HttpError(404, 'Dieses Pferd gibt es nicht.');
    }

    private static function num(string $id, string $prefix): int
    {
        if (!preg_match('/^' . $prefix . '_(\d{1,18})$/', $id, $m)) {
            throw new HttpError(404, 'Nicht gefunden.');
        }
        return (int) $m[1];
    }
}
