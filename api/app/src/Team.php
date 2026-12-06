<?php
declare(strict_types=1);

/**
 * Team (crm-structure step 3): people who work with Horse & Mind – with or without a CRM login
 * (camp helpers, stable help) – and what they look after (camps, groups).
 * People are deactivated rather than deleted once they have history (to-dos, assignments).
 */
final class Team
{
    public function __construct(private App $app) {}

    /** POST /admin/team {name, role, email, phone, notes} */
    public function create(Request $req): Response
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $row = $this->fields($req->body, true);
        $id = $db->transaction(function () use ($db, $row, $user) {
            $id = $db->insert('team_members', $row);
            (new Audit($db))->log((int) $user['id'], 'team.create', 'team', 'tm_' . $id, null, ['name' => $row['name']]);
            return $id;
        });
        return new Response(201, ['id' => 'tm_' . $id]);
    }

    /** PATCH /admin/team/{id} – fields + {active: bool} */
    public function update(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $m = $this->member($id);
        $change = $this->fields($req->body, false);
        if (array_key_exists('active', $req->body)) {
            if (!$req->body['active'] && $m['user_id'] !== null) {
                throw new HttpError(409, 'Personen mit CRM-Zugang bleiben aktiv.');
            }
            $change['active'] = $req->body['active'] ? 1 : 0;
        }
        if (!$change) {
            throw new HttpError(400, 'Nichts zu ändern.');
        }
        $db->transaction(function () use ($db, $m, $change, $user) {
            $db->update('team_members', (int) $m['id'], $change);
            (new Audit($db))->log((int) $user['id'], 'team.update', 'team', 'tm_' . $m['id'], null, array_keys($change));
        });
        return ['ok' => true];
    }

    /** DELETE /admin/team/{id} – only without login and without history; otherwise deactivate. */
    public function delete(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $m = $this->member($id);
        $used = (int) $db->value('SELECT COUNT(*) FROM tasks WHERE assignee_id = ?', [$m['id']]) + (int) $db->value('SELECT COUNT(*) FROM assignments WHERE team_member_id = ?', [$m['id']]);
        if ($m['user_id'] !== null || $used) {
            throw new HttpError(409, 'Diese Person hat Aufgaben oder Einsätze (oder einen CRM-Zugang) – stattdessen deaktivieren.');
        }
        $db->transaction(function () use ($db, $m, $user) {
            $db->run('DELETE FROM team_members WHERE id = ?', [$m['id']]);
            (new Audit($db))->log((int) $user['id'], 'team.delete', 'team', 'tm_' . $m['id'], null, null);
        });
        return ['ok' => true];
    }

    /** POST /admin/team/{id}/assignments {offerId, role} */
    public function assign(Request $req, string $id): Response
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $m = $this->member($id);
        $offer = (new Offers($db))->bySlug((string) ($req->body['offerId'] ?? '')) ?? throw new HttpError(400, 'Bitte wähle ein Camp oder eine Gruppe.');
        $role = trim((string) (is_scalar($req->body['role'] ?? null) ? $req->body['role'] : ''));
        if (mb_strlen($role) > 60) {
            throw new HttpError(400, 'Die Rolle ist zu lang.');
        }
        if ($db->value('SELECT id FROM assignments WHERE team_member_id = ? AND offer_id = ?', [$m['id'], $offer['id']])) {
            throw new HttpError(409, $m['name'] . ' ist hier schon eingeteilt.');
        }
        $aid = $db->transaction(function () use ($db, $m, $offer, $role, $user) {
            $aid = $db->insert('assignments', ['team_member_id' => $m['id'], 'offer_id' => $offer['id'], 'role' => $role]);
            (new Audit($db))->log((int) $user['id'], 'assignment.create', 'team', 'tm_' . $m['id'], null, ['offer' => $offer['slug'], 'role' => $role]);
            return $aid;
        });
        return new Response(201, ['id' => 'as_' . $aid]);
    }

    /** DELETE /admin/assignments/{id} */
    public function unassign(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        if (!preg_match('/^as_(\d{1,18})$/', $id, $mm) || !($a = $db->one('SELECT * FROM assignments WHERE id = ?', [(int) $mm[1]]))) {
            throw new HttpError(404, 'Diesen Einsatz gibt es nicht.');
        }
        $db->transaction(function () use ($db, $a, $user) {
            $db->run('DELETE FROM assignments WHERE id = ?', [$a['id']]);
            (new Audit($db))->log((int) $user['id'], 'assignment.delete', 'team', 'tm_' . $a['team_member_id'], null, null);
        });
        return ['ok' => true];
    }

    /** Snapshot rows. */
    public static function assignments(Db $db, array $slugById): array
    {
        return array_map(fn ($a) => [
            'id' => 'as_' . $a['id'], 'memberId' => 'tm_' . $a['team_member_id'],
            'offerId' => $a['offer_id'] === null ? null : ($slugById[$a['offer_id']] ?? null), 'role' => $a['role'],
        ], $db->all('SELECT * FROM assignments ORDER BY id'));
    }

    private function fields(array $body, bool $create): array
    {
        $out = [];
        $limits = ['name' => 100, 'role' => 60, 'email' => 190, 'phone' => 40, 'notes' => 2000];
        foreach ($limits as $k => $max) {
            if (!$create && !array_key_exists($k, $body)) {
                continue;
            }
            $v = trim((string) (is_scalar($body[$k] ?? null) ? $body[$k] : ''));
            if (mb_strlen($v) > $max) {
                throw new HttpError(400, 'Eine Angabe ist zu lang. Bitte kürze sie.');
            }
            if ($k === 'name' && $v === '') {
                throw new HttpError(400, 'Bitte gib den Namen ein.');
            }
            if ($k === 'email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
                throw new HttpError(400, 'Bitte gib eine gültige E-Mail-Adresse ein.');
            }
            $out[$k] = $k === 'notes' && $v === '' ? null : ($k === 'email' ? mb_strtolower($v) : $v);
        }
        return $out;
    }

    private function member(string $id): array
    {
        if (!preg_match('/^tm_(\d{1,18})$/', $id, $m)) {
            throw new HttpError(404, 'Nicht gefunden.');
        }
        return $this->app->db()->one('SELECT * FROM team_members WHERE id = ?', [(int) $m[1]]) ?? throw new HttpError(404, 'Diese Person gibt es nicht.');
    }
}
