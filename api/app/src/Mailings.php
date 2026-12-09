<?php
declare(strict_types=1);

/**
 * Rundmails: one information mail to all contacts (first use: the move to the Svevatoka Hof, Dec 2026).
 * Not a marketing newsletter – no tracking, no images but the logo. Written in the CRM in a light
 * markdown (see parse()), checked with a test mail to oneself, then queued: one outbox row per
 * recipient, spread over time so the unaxus mail server isn't flooded (its limit is unknown): a ramp
 * that starts at mail.bulk_start per hour (default 30) and adds mail.bulk_step each hour (default 20)
 * up to mail.bulk_per_hour (default 100). jobs/send-mail.php (cron, every 10 min) sends what is due.
 * If the server refuses a Rundmail, Outbox::brake() waits an hour and goes on at 80 % of what got
 * through in the last hour – the only feedback PHP mail() gives (mails dropped later are not seen).
 *
 * Recipients: all contacts, or the ones picked in the CRM (audience = list of contact ids);
 * either way only those with a valid e-mail and not unsubscribed (withdrawn
 * newsletter consent – from Zoho opt-outs or «Keine Rundmails» on the contact). Replies with
 * «Abmelden» are handled by hand: tick «Keine Rundmails» on the contact.
 */
final class Mailings
{
    public const KIND = 'mailing';
    public const MAX_BODY = 20000;
    public const DEFAULT_PER_HOUR = 100;
    public const DEFAULT_START = 30;
    public const DEFAULT_STEP = 20;
    public const FOOTER_NOTE = 'Du bekommst diese E-Mail, weil du bei Horse & Mind angemeldet warst oder bist. Keine solchen E-Mails mehr? Antworte einfach mit «Abmelden».';

    public function __construct(private App $app) {}

    /** POST /admin/mailings {subject, preheader, body} */
    public function create(Request $req): Response
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $row = self::input($req->body, true);
        $id = $db->transaction(function () use ($db, $row, $user) {
            $id = $db->insert('mailings', $row + ['status' => 'draft', 'created_by' => $user['id']]);
            (new Audit($db))->log((int) $user['id'], 'mailing.create', 'mailing', 'ml_' . $id, null, ['subject' => $row['subject']]);
            return $id;
        });
        return new Response(201, ['id' => 'ml_' . $id]);
    }

    /** PATCH /admin/mailings/{id} – drafts only; any change asks for a new test mail. */
    public function update(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $m = $this->draft($id);
        $row = self::input($req->body, false);
        if ($row) {
            $db = $this->app->db();
            // New content needs a new test mail; a changed recipient list doesn't.
            $content = array_diff_key($row, ['audience' => 1]);
            $db->update('mailings', (int) $m['id'], $content ? $row + ['test_sent_at' => null] : $row);
            (new Audit($db))->log((int) $user['id'], 'mailing.update', 'mailing', 'ml_' . $m['id'], null, array_keys($row));
        }
        return ['ok' => true];
    }

    /** DELETE /admin/mailings/{id} – drafts only (sent ones stay as a record). */
    public function delete(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $m = $this->draft($id);
        $db = $this->app->db();
        $db->run('DELETE FROM mailings WHERE id = ?', [$m['id']]);
        (new Audit($db))->log((int) $user['id'], 'mailing.delete', 'mailing', 'ml_' . $m['id'], ['subject' => $m['subject']], null);
        return ['ok' => true];
    }

    /** POST /admin/mailings/{id}/test – the real mail to the logged-in person, right away. */
    public function test(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $m = $this->draft($id);
        $mailer = $this->app->mailer() ?? throw new HttpError(409, 'Der E-Mail-Versand ist auf dem Server nicht eingerichtet.');
        try {
            $mailer->send(['to_email' => $user['email'], 'to_name' => $user['name'], 'bulk' => true] + $this->message($m, '[Test] '));
        } catch (Throwable $e) {
            $this->app->log('error', 'mailing test ml_' . $m['id'] . ': ' . $e->getMessage());
            throw new HttpError(502, 'Die Testmail konnte nicht gesendet werden. Bitte versuch es später nochmals.');
        }
        $this->app->db()->run('UPDATE mailings SET test_sent_at = ? WHERE id = ?', [Db::now(), $m['id']]);
        return ['ok' => true, 'to' => $user['email']];
    }

    /**
     * POST /admin/mailings/{id}/send {confirm: <number of recipients>} – queues one mail per recipient.
     * Needs a test mail after the last change, and the number typed in must match (no accidental clicks).
     */
    public function send(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $m = $this->draft($id);
        if ($m['test_sent_at'] === null) {
            throw new HttpError(409, 'Bitte schick dir zuerst eine Testmail und schau sie an.');
        }
        if (!$this->app->mailer()) {
            throw new HttpError(409, 'Der E-Mail-Versand ist auf dem Server nicht eingerichtet.');
        }
        $to = self::audience($db, self::picked($m))['recipients'];
        if (!$to) {
            throw new HttpError(409, $m['audience'] === null ? 'Es gibt keine Kontakte mit E-Mail-Adresse.' : 'Von den ausgewählten Personen hat niemand eine gültige E-Mail-Adresse.');
        }
        $confirm = $req->body['confirm'] ?? null;
        if (!is_numeric($confirm) || (int) $confirm !== count($to)) {
            throw new HttpError(400, 'Zur Bestätigung bitte die Anzahl Empfängerinnen und Empfänger eingeben (' . count($to) . ').');
        }
        $pace = self::pace($this->app->config['mail'] ?? []);
        $offsets = self::schedule(count($to), ...$pace);
        $msg = $this->message($m);
        $outbox = $this->app->outbox();
        $start = time();
        $db->transaction(function () use ($db, $m, $to, $msg, $outbox, $offsets, $pace, $start, $user) {
            // Claim the draft: a double click or a second tab can't send twice.
            if ($db->run("UPDATE mailings SET status = 'queued', queued_at = ?, recipients = ?, updated_at = ? WHERE id = ? AND status = 'draft'", [Db::now(), count($to), Db::now(), $m['id']])->rowCount() !== 1) {
                throw new HttpError(409, 'Diese Rundmail wird schon gesendet.');
            }
            foreach ($to as $i => $c) {
                $outbox->queue([
                    'kind' => self::KIND, 'mailing_id' => (int) $m['id'], 'contact_id' => (int) $c['id'],
                    'to_email' => $c['email'], 'to_name' => $c['name'],
                    'next_at' => gmdate('Y-m-d\TH:i:s\Z', $start + $offsets[$i]),
                ] + $msg);
            }
            (new Audit($db))->log((int) $user['id'], 'mailing.send', 'mailing', 'ml_' . $m['id'], null, ['recipients' => count($to), 'pace' => $pace]);
        });
        try {
            $outbox->send(null, $start, 5); // the first ones now, the cron job does the rest
        } catch (Throwable $e) {
            $this->app->log('error', 'mailing ml_' . $m['id'] . ' first batch: ' . $e->getMessage());
        }
        return ['ok' => true, 'recipients' => count($to), 'hours' => round((end($offsets) + 3600 / $pace[0]) / 3600, 1)];
    }

    /** [start, step, max] mails per hour from config.php mail.bulk_start / bulk_step / bulk_per_hour. */
    public static function pace(array $mail): array
    {
        $max = max(10, min(1000, (int) ($mail['bulk_per_hour'] ?? self::DEFAULT_PER_HOUR)));
        $start = max(10, min($max, (int) ($mail['bulk_start'] ?? self::DEFAULT_START)));
        $step = max(0, min(500, (int) ($mail['bulk_step'] ?? self::DEFAULT_STEP)));
        return [$start, $step, $max];
    }

    /**
     * Seconds after the start for each of $n mails: hour h sends min(start + h·step, max) mails, evenly spaced.
     * @return list<int>
     */
    public static function schedule(int $n, int $start, int $step, int $max): array
    {
        $out = [];
        for ($h = 0; count($out) < $n; $h++) {
            $rate = min($max, $start + $h * $step);
            for ($k = 0; $k < $rate && count($out) < $n; $k++) {
                $out[] = $h * 3600 + intdiv($k * 3600, $rate);
            }
        }
        return $out;
    }

    /** POST /admin/mailings/{id}/cancel – stops what isn't sent yet. */
    public function cancel(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $m = $this->find($id);
        if ($m['status'] !== 'queued') {
            throw new HttpError(409, 'Diese Rundmail wird gerade nicht gesendet.');
        }
        $n = $db->transaction(function () use ($db, $m, $user) {
            $n = $db->run("UPDATE mail_outbox SET status = 'cancelled', updated_at = ? WHERE mailing_id = ? AND status = 'pending'", [Db::now(), $m['id']])->rowCount();
            $db->update('mailings', (int) $m['id'], ['status' => 'cancelled']);
            (new Audit($db))->log((int) $user['id'], 'mailing.cancel', 'mailing', 'ml_' . $m['id'], null, ['notSent' => $n]);
            return $n;
        });
        return ['ok' => true, 'notSent' => $n];
    }

    /** Who gets a Rundmail: valid e-mail, not unsubscribed, each address once. */
    public static function audience(Db $db, ?array $pick = null): array
    {
        $out = self::optedOut($db);
        $only = $pick === null ? null : array_fill_keys($pick, true);
        $recipients = [];
        $seen = [];
        $noEmail = $unsubscribed = 0;
        foreach ($db->all('SELECT id, email, first_name, last_name FROM contacts WHERE deleted_at IS NULL ORDER BY id') as $c) {
            if ($only !== null && !isset($only[(int) $c['id']])) {
                continue;
            }
            $email = mb_strtolower(trim((string) $c['email']));
            if (isset($out[(int) $c['id']])) {
                $unsubscribed++;
                continue;
            }
            try {
                Mailer::email($email);
            } catch (InvalidArgumentException) {
                $noEmail++;
                continue;
            }
            if (isset($seen[$email])) {
                continue;
            }
            $seen[$email] = true;
            $recipients[] = ['id' => (int) $c['id'], 'email' => $email, 'name' => trim($c['first_name'] . ' ' . $c['last_name'])];
        }
        return ['recipients' => $recipients, 'unsubscribed' => $unsubscribed, 'noEmail' => $noEmail];
    }

    /** @return array<int,true> contact ids with a withdrawn newsletter consent and no newer active one */
    public static function optedOut(Db $db): array
    {
        $ids = [];
        foreach ($db->all("SELECT contact_id, withdrawn_at FROM consents WHERE type = 'newsletter' ORDER BY given_at, id") as $r) {
            if ($r['withdrawn_at'] !== null) {
                $ids[(int) $r['contact_id']] = true;
            } else {
                unset($ids[(int) $r['contact_id']]);
            }
        }
        return $ids;
    }

    /** «Keine Rundmails» on a contact (inside the caller's transaction). */
    public static function setOptOut(Db $db, int $contactId, bool $out): void
    {
        $now = Db::now();
        if ($out) {
            $db->run("UPDATE consents SET withdrawn_at = ?, updated_at = ? WHERE contact_id = ? AND type = 'newsletter' AND withdrawn_at IS NULL", [$now, $now, $contactId]);
            if (!$db->value("SELECT id FROM consents WHERE contact_id = ? AND type = 'newsletter'", [$contactId])) {
                $db->insert('consents', ['contact_id' => $contactId, 'type' => 'newsletter', 'given_at' => $now, 'withdrawn_at' => $now, 'source' => 'admin']);
            }
        } else {
            $db->run("DELETE FROM consents WHERE contact_id = ? AND type = 'newsletter' AND withdrawn_at IS NOT NULL", [$contactId]);
        }
    }

    /** For GET /admin/data: the mailings with send progress, and who would get the next one. */
    public static function snapshot(Db $db, callable $local): array
    {
        $counts = [];
        foreach ($db->all('SELECT mailing_id, status, COUNT(*) AS n FROM mail_outbox WHERE mailing_id IS NOT NULL GROUP BY mailing_id, status') as $r) {
            $counts[$r['mailing_id']][$r['status']] = (int) $r['n'];
        }
        $a = self::audience($db);
        // Pace while sending: sent in the last hour, when the next one is due, whether the server refused some.
        $since = gmdate('Y-m-d\TH:i:s\Z', time() - 3600);
        $pace = [];
        foreach ($db->all("SELECT mailing_id, SUM(CASE WHEN status = 'sent' AND sent_at >= ? THEN 1 ELSE 0 END) AS hour_n,
                MIN(CASE WHEN status = 'pending' THEN next_at END) AS next_at,
                SUM(CASE WHEN status IN ('pending', 'failed') AND attempts > 0 THEN 1 ELSE 0 END) AS refused
            FROM mail_outbox WHERE mailing_id IS NOT NULL GROUP BY mailing_id", [$since]) as $r) {
            $pace[$r['mailing_id']] = $r;
        }
        return [
            'mailings' => array_map(function ($m) use ($counts, $local, $db, $a, $pace) {
                $c = $counts[$m['id']] ?? [];
                $pick = self::picked($m);
                $aud = $pick === null ? $a : self::audience($db, $pick);
                $pending = ($c['pending'] ?? 0) + ($c['sending'] ?? 0);
                return [
                    'id' => 'ml_' . $m['id'], 'subject' => $m['subject'], 'preheader' => $m['preheader'], 'body' => $m['body'],
                    'status' => $m['status'] === 'queued' && $pending === 0 ? 'sent' : $m['status'],
                    'recipients' => (int) $m['recipients'],
                    'audience' => $pick === null ? null : ['contactIds' => array_map(fn ($i) => 'c_' . $i, $pick)],
                    'reach' => ['recipients' => count($aud['recipients']), 'unsubscribed' => $aud['unsubscribed'], 'noEmail' => $aud['noEmail']],
                    'progress' => ['sent' => $c['sent'] ?? 0, 'pending' => $pending, 'failed' => $c['failed'] ?? 0, 'cancelled' => $c['cancelled'] ?? 0],
                    'pace' => isset($pace[$m['id']]) ? [
                        'lastHour' => (int) $pace[$m['id']]['hour_n'],
                        'nextAt' => $pace[$m['id']]['next_at'] === null ? null : $local($pace[$m['id']]['next_at']),
                        'refused' => (int) $pace[$m['id']]['refused'],
                    ] : null,
                    'tested' => $m['test_sent_at'] !== null,
                    'queuedAt' => $m['queued_at'] === null ? null : $local($m['queued_at']),
                    'createdAt' => $local($m['created_at']), 'updatedAt' => $local($m['updated_at']),
                ];
            }, $db->all('SELECT * FROM mailings ORDER BY id DESC')),
            'mailingAudience' => ['recipients' => count($a['recipients']), 'unsubscribed' => $a['unsubscribed'], 'noEmail' => $a['noEmail']],
        ];
    }

    /**
     * The mail body language (one blank line between blocks):
     *   # Titel            main heading (first line)
     *   ## Zwischentitel   section heading
     *   - Punkt / * Punkt  bullet list
     *   > Satz             highlighted sentence
     *   **Label:** Wert    info card (consecutive lines)
     *   **fett**           bold anywhere
     * Everything else is a paragraph; single line breaks stay.
     * @return array{heading:string,blocks:list<array>}
     */
    public static function parse(string $body): array
    {
        $heading = '';
        $blocks = [];
        $group = null; // [type, items]
        $flush = function () use (&$group, &$blocks) {
            if ($group) {
                [$type, $items] = $group;
                $blocks[] = match ($type) {
                    'ul', 'details' => [$type, $items],
                    default => [$type, implode("\n", $items)],
                };
            }
            $group = null;
        };
        foreach (preg_split('/\r\n|\r|\n/', $body) ?: [] as $line) {
            $t = trim($line);
            if ($t === '') {
                $flush();
                continue;
            }
            if (preg_match('/^#\s+(.+)$/u', $t, $m)) {
                $flush();
                if ($heading === '' && !$blocks) {
                    $heading = $m[1];
                } else {
                    $blocks[] = ['h2', $m[1]];
                }
                continue;
            }
            if (preg_match('/^##+\s+(.+)$/u', $t, $m)) {
                $flush();
                $blocks[] = ['h2', $m[1]];
                continue;
            }
            [$type, $item] = match (true) {
                (bool) preg_match('/^[-*•]\s+(.+)$/u', $t, $m) => ['ul', $m[1]],
                (bool) preg_match('/^>\s?(.*)$/u', $t, $m) => ['quote', $m[1]],
                (bool) preg_match('/^\*\*([^*]+?)(?::\*\*|\*\*:)\s*(.+)$/u', $t, $m) => ['details', [trim($m[1]), $m[2]]],
                default => ['p', $t],
            };
            if (!$group || $group[0] !== $type) {
                $flush();
                $group = [$type, []];
            }
            $group[1][] = $item;
        }
        $flush();
        return ['heading' => $heading, 'blocks' => $blocks];
    }

    /** subject, body_text, body_html, reply_to for the outbox / mailer. */
    public function message(array $m, string $subjectPrefix = ''): array
    {
        $p = self::parse((string) $m['body']);
        $content = ['heading' => $p['heading'], 'blocks' => $p['blocks'], 'preheader' => (string) $m['preheader']];
        $footer = Notifications::FOOTER . "\n\n" . self::FOOTER_NOTE;
        return [
            'subject' => $subjectPrefix . $m['subject'],
            'reply_to' => (string) ($this->app->config['mail']['from']['email'] ?? ''),
            'body_text' => ($p['heading'] !== '' ? $p['heading'] . "\n\n" : '') . MailLayout::text($content) . "\n\n\n" . $footer,
            'body_html' => MailLayout::html($content, $footer),
        ];
    }

    private static function input(array $body, bool $all): array
    {
        $row = [];
        if (array_key_exists('audience', $body)) {
            $row['audience'] = self::audienceInput($body['audience']);
        }
        foreach (['subject' => 150, 'preheader' => 200, 'body' => self::MAX_BODY] as $k => $max) {
            if (!$all && !array_key_exists($k, $body)) {
                continue;
            }
            $v = $body[$k] ?? '';
            if (!is_scalar($v)) {
                throw new HttpError(400, 'Die Angaben konnten nicht gelesen werden.');
            }
            $v = $k === 'body' ? rtrim(str_replace("\r\n", "\n", (string) $v)) : trim(preg_replace('/\s+/u', ' ', (string) $v) ?? '');
            if (mb_strlen($v) > $max) {
                throw new HttpError(400, match ($k) { 'subject' => 'Der Betreff ist zu lang (max. 150 Zeichen).', 'preheader' => 'Die Vorschauzeile ist zu lang (max. 200 Zeichen).', default => 'Der Text ist zu lang.' });
            }
            if ($v === '' && $k !== 'preheader') {
                throw new HttpError(400, $k === 'subject' ? 'Bitte gib einen Betreff ein.' : 'Der Text ist leer.');
            }
            $row[$k] = $v;
        }
        return $row;
    }

    /** null (all contacts) or {contactIds: ["c_1", …]} → stored JSON list of ints (or null) */
    private static function audienceInput(mixed $a): ?string
    {
        if ($a === null || $a === 'all') {
            return null;
        }
        $ids = is_array($a) ? ($a['contactIds'] ?? null) : null;
        if (!is_array($ids) || count($ids) > 5000) {
            throw new HttpError(400, 'Die Empfänger konnten nicht gelesen werden.');
        }
        $out = [];
        foreach ($ids as $id) {
            if (!is_string($id) || !preg_match('/^c_(\d{1,18})$/', $id, $m)) {
                throw new HttpError(400, 'Die Empfänger konnten nicht gelesen werden.');
            }
            $out[(int) $m[1]] = true;
        }
        if (!$out) {
            throw new HttpError(400, 'Bitte wähle mindestens eine Person aus.');
        }
        $keys = array_keys($out);
        sort($keys);
        return json_encode($keys);
    }

    /** @return list<int>|null */
    private static function picked(array $m): ?array
    {
        return $m['audience'] === null ? null : array_map('intval', json_decode((string) $m['audience'], true) ?: []);
    }

    private function find(string $id): array
    {
        if (!preg_match('/^ml_(\d{1,18})$/', $id, $mm)) {
            throw new HttpError(404, 'Diese Rundmail gibt es nicht.');
        }
        return $this->app->db()->one('SELECT * FROM mailings WHERE id = ?', [(int) $mm[1]]) ?? throw new HttpError(404, 'Diese Rundmail gibt es nicht.');
    }

    private function draft(string $id): array
    {
        $m = $this->find($id);
        if ($m['status'] !== 'draft') {
            throw new HttpError(409, 'Diese Rundmail wurde schon gesendet und kann nicht mehr geändert werden.');
        }
        return $m;
    }
}
