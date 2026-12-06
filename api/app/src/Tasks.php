<?php
declare(strict_types=1);

/**
 * To-dos with a due date («Aufgaben»: calls, e-mails, tasks, meetings), linked to a contact,
 * booking or offer and assigned to a team member. Replaces Zoho's activities (crm-structure step 1).
 */
final class Tasks
{
    public const TYPES = ['anruf', 'email', 'aufgabe', 'treffen'];

    public function __construct(private App $app) {}

    /** Every CRM user is also a team member (so to-dos can be assigned to them). */
    public static function ensureTeamForUsers(Db $db): void
    {
        foreach ($db->all('SELECT u.id, u.name, u.email FROM users u LEFT JOIN team_members t ON t.user_id = u.id WHERE t.id IS NULL') as $u) {
            $db->insert('team_members', ['name' => $u['name'] ?: $u['email'], 'email' => $u['email'], 'user_id' => $u['id']]);
        }
    }

    /** POST /admin/tasks */
    public function create(Request $req): Response
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $row = $this->fields($req->body, true);
        $id = $db->transaction(function () use ($db, $row, $user) {
            $id = $db->insert('tasks', $row + ['created_by' => $user['id']]);
            (new Audit($db))->log((int) $user['id'], 'task.create', 'task', 't_' . $id, null, ['type' => $row['type'], 'due' => $row['due_date']]);
            return $id;
        });
        return new Response(201, ['id' => 't_' . $id]);
    }

    /** PATCH /admin/tasks/{id} – any field, plus {done: true|false} */
    public function update(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $t = $this->task($id);
        $change = $this->fields($req->body, false);
        if (array_key_exists('done', $req->body)) {
            $change['done_at'] = $req->body['done'] ? ($t['done_at'] ?? Db::now()) : null;
        }
        if (!$change) {
            throw new HttpError(400, 'Nichts zu ändern.');
        }
        $db->transaction(function () use ($db, $t, $change, $user) {
            $db->update('tasks', (int) $t['id'], $change);
            $action = array_key_exists('done_at', $change) && count($change) === 1 ? ($change['done_at'] ? 'task.done' : 'task.reopen') : 'task.update';
            (new Audit($db))->log((int) $user['id'], $action, 'task', 't_' . $t['id'], null, null);
        });
        return ['ok' => true];
    }

    /** DELETE /admin/tasks/{id} */
    public function delete(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $t = $this->task($id);
        $db->transaction(function () use ($db, $t, $user) {
            $db->run('DELETE FROM tasks WHERE id = ?', [$t['id']]);
            (new Audit($db))->log((int) $user['id'], 'task.delete', 'task', 't_' . $t['id'], null, null);
        });
        return ['ok' => true];
    }

    /** Validated columns from the request body; $create = title + due date required. */
    private function fields(array $body, bool $create): array
    {
        $db = $this->app->db();
        $out = [];
        if ($create || array_key_exists('title', $body)) {
            $title = trim((string) (is_scalar($body['title'] ?? null) ? $body['title'] : ''));
            if ($title === '' || mb_strlen($title) > 200) {
                throw new HttpError(400, $title === '' ? 'Was ist zu tun? Bitte gib einen Titel ein.' : 'Der Titel ist zu lang.');
            }
            $out['title'] = $title;
        }
        if ($create || array_key_exists('type', $body)) {
            $type = (string) ($body['type'] ?? 'aufgabe');
            if (!in_array($type, self::TYPES, true)) {
                throw new HttpError(400, 'Unbekannte Art.');
            }
            $out['type'] = $type;
        }
        if ($create || array_key_exists('due', $body)) {
            $due = (string) ($body['due'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) || !checkdate((int) substr($due, 5, 2), (int) substr($due, 8, 2), (int) substr($due, 0, 4))) {
                throw new HttpError(400, 'Bitte gib ein Datum an, bis wann es erledigt sein soll.');
            }
            $out['due_date'] = $due;
        }
        if (array_key_exists('time', $body)) {
            $time = (string) ($body['time'] ?? '');
            if ($time !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
                throw new HttpError(400, 'Bitte gib eine gültige Zeit ein (z. B. 14:30).');
            }
            $out['due_time'] = $time === '' ? null : $time;
        }
        if (array_key_exists('notes', $body)) {
            $notes = trim((string) (is_scalar($body['notes']) ? $body['notes'] : ''));
            if (mb_strlen($notes) > 4000) {
                throw new HttpError(400, 'Die Notiz ist zu lang.');
            }
            $out['notes'] = $notes === '' ? null : $notes;
        }
        // Links: prefixed ids like the snapshot ("c_3", "b_7", offer slug, "tm_2"); empty = no link.
        $links = ['contactId' => ['contact_id', 'c', 'contacts'], 'bookingId' => ['booking_id', 'b', 'bookings'], 'assigneeId' => ['assignee_id', 'tm', 'team_members'], 'horseId' => ['horse_id', 'h', 'horses']];
        foreach ($links as $key => [$col, $prefix, $table]) {
            if (!array_key_exists($key, $body)) {
                continue;
            }
            $v = (string) ($body[$key] ?? '');
            if ($v === '') {
                $out[$col] = null;
                continue;
            }
            if (!preg_match('/^' . $prefix . '_(\d{1,18})$/', $v, $m) || !$db->value("SELECT id FROM $table WHERE id = ?", [(int) $m[1]])) {
                throw new HttpError(400, 'Die Verknüpfung gibt es nicht (mehr).');
            }
            $out[$col] = (int) $m[1];
        }
        if (array_key_exists('offerId', $body)) {
            $slug = (string) ($body['offerId'] ?? '');
            $out['offer_id'] = $slug === '' ? null : (int) ((new Offers($db))->bySlug($slug)['id'] ?? throw new HttpError(400, 'Dieses Angebot gibt es nicht.'));
        }
        // A to-do about a booking belongs to that booking's contact as well.
        if (!empty($out['booking_id']) && empty($out['contact_id'])) {
            $out['contact_id'] = (int) $db->value('SELECT contact_id FROM bookings WHERE id = ?', [$out['booking_id']]);
        }
        return $out;
    }

    private function task(string $id): array
    {
        if (!preg_match('/^t_(\d{1,18})$/', $id, $m)) {
            throw new HttpError(404, 'Nicht gefunden.');
        }
        return $this->app->db()->one('SELECT * FROM tasks WHERE id = ?', [(int) $m[1]]) ?? throw new HttpError(404, 'Diese Aufgabe gibt es nicht.');
    }
}
