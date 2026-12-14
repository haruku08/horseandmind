<?php
declare(strict_types=1);

/**
 * Rundmails: one information mail to all contacts (first use: the move to the Svevatoka Hof, Dec 2026).
 * Not a marketing newsletter – no tracking, no images but the logo. Written in the CRM in a light
 * markdown (see parse()), checked with a test mail to oneself, then queued: one outbox row per
 * recipient, spread over time (mail.bulk_per_hour, default 100) so the unaxus mail server isn't flooded.
 * jobs/send-mail.php (cron, every 10 min) sends what is due; failures retry like every outbox mail.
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
        // Keep the whole draft (text + picked recipients) in the change log, so a draft deleted by mistake can be put back.
        (new Audit($db))->log((int) $user['id'], 'mailing.delete', 'mailing', 'ml_' . $m['id'],
            array_intersect_key($m, array_flip(['subject', 'preheader', 'body', 'audience', 'created_at', 'updated_at'])), null);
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
        $perHour = max(10, min(1000, (int) ($this->app->config['mail']['bulk_per_hour'] ?? self::DEFAULT_PER_HOUR)));
        $msg = $this->message($m);
        $outbox = $this->app->outbox();
        $start = time();
        $db->transaction(function () use ($db, $m, $to, $msg, $outbox, $perHour, $start, $user) {
            // Claim the draft: a double click or a second tab can't send twice.
            if ($db->run("UPDATE mailings SET status = 'queued', queued_at = ?, recipients = ?, updated_at = ? WHERE id = ? AND status = 'draft'", [Db::now(), count($to), Db::now(), $m['id']])->rowCount() !== 1) {
                throw new HttpError(409, 'Diese Rundmail wird schon gesendet.');
            }
            foreach ($to as $i => $c) {
                $outbox->queue([
                    'kind' => self::KIND, 'mailing_id' => (int) $m['id'], 'contact_id' => (int) $c['id'],
                    'to_email' => $c['email'], 'to_name' => $c['name'],
                    'next_at' => gmdate('Y-m-d\TH:i:s\Z', $start + intdiv($i * 3600, $perHour)),
                ] + $msg);
            }
            (new Audit($db))->log((int) $user['id'], 'mailing.send', 'mailing', 'ml_' . $m['id'], null, ['recipients' => count($to), 'perHour' => $perHour]);
        });
        try {
            $outbox->send(null, $start, 5); // the first ones now, the cron job does the rest
        } catch (Throwable $e) {
            $this->app->log('error', 'mailing ml_' . $m['id'] . ' first batch: ' . $e->getMessage());
        }
        return ['ok' => true, 'recipients' => count($to), 'hours' => round(count($to) / $perHour, 1)];
    }

    public const SUSPENSION = '/outgoing mail suspension|enforce_mail_permissions|has exceeded the max (emails|defers)/i';

    /**
     * POST /admin/mailings/{id}/resend {text, mode: dry|run} – who didn't get a sent Rundmail.
     * The owner pastes cPanel «Track Delivery» failures. Only entries our own server dropped because the
     * sender was blocked («outgoing mail suspension») count; real bounces are left out. Those addresses are
     * matched with this Rundmail's recipients (the CRM counted them as sent: mail() had accepted them).
     * run = a new draft with the same text, addressed only to them – test mail and typed count as always.
     */
    public function resend(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $m = $this->find($id);
        if ($m['status'] === 'draft') {
            throw new HttpError(409, 'Diese Rundmail wurde noch nicht gesendet.');
        }
        $text = $req->body['text'] ?? '';
        if (!is_string($text) || trim($text) === '') {
            throw new HttpError(400, 'Bitte füge die Fehlerliste aus «Track Delivery» ein.');
        }
        if (strlen($text) > Bounces::MAX_TEXT) {
            throw new HttpError(400, 'Der Text ist zu lang. Bitte in mehreren Teilen einfügen.');
        }
        $addresses = self::suspended($text);
        if (!$addresses) {
            throw new HttpError(400, 'Im Text steht keine Zeile mit «outgoing mail suspension». Bitte in «Track Delivery» die Fehler (Failures) kopieren.');
        }
        $db = $this->app->db();
        $out = self::optedOut($db);
        $rows = $db->all("SELECT o.to_email, o.contact_id, c.first_name, c.last_name, c.email FROM mail_outbox o
            LEFT JOIN contacts c ON c.id = o.contact_id AND c.deleted_at IS NULL WHERE o.mailing_id = ? AND o.status = 'sent'", [$m['id']]);
        $byEmail = [];
        foreach ($rows as $r) {
            $byEmail[strtolower((string) $r['to_email'])] = $r;
        }
        $report = ['dryRun' => ($req->body['mode'] ?? 'dry') !== 'run', 'found' => count($addresses), 'missed' => [], 'unsubscribed' => [], 'gone' => [], 'other' => []];
        $ids = [];
        foreach ($addresses as $a) {
            $r = $byEmail[$a] ?? null;
            if (!$r) {
                $report['other'][] = $a;
            } elseif ($r['email'] === null) {
                $report['gone'][] = $a;
            } else {
                $row = ['id' => 'c_' . $r['contact_id'], 'name' => trim($r['first_name'] . ' ' . $r['last_name']), 'email' => (string) $r['email']];
                if (isset($out[(int) $r['contact_id']])) {
                    $report['unsubscribed'][] = $row;
                } elseif (!isset($ids[(int) $r['contact_id']])) {
                    $report['missed'][] = $row;
                    $ids[(int) $r['contact_id']] = true;
                }
            }
        }
        if (!$report['dryRun']) {
            if (!$ids) {
                throw new HttpError(409, 'Niemand aus der Liste muss die Rundmail nochmals bekommen.');
            }
            $keys = array_keys($ids);
            sort($keys);
            $report['id'] = 'ml_' . $db->transaction(function () use ($db, $m, $keys, $user) {
                $new = $db->insert('mailings', ['subject' => $m['subject'], 'preheader' => $m['preheader'], 'body' => $m['body'],
                    'audience' => json_encode($keys), 'status' => 'draft', 'created_by' => $user['id']]);
                (new Audit($db))->log((int) $user['id'], 'mailing.resend', 'mailing', 'ml_' . $new, null, ['from' => 'ml_' . $m['id'], 'recipients' => count($keys)]);
                return $new;
            });
        }
        return $report;
    }

    /** Recipient addresses in the Track Delivery entries that were dropped for a sender block. */
    public static function suspended(string $text): array
    {
        $text = str_replace("\r", '', $text);
        // Detail view: one entry = several «Label: value» lines starting with «Event:»; table copy: one entry per line.
        $entries = preg_match('/^\s*Event\s*:/mi', $text) ? preg_split('/^(?=\s*Event\s*:)/mi', $text) : explode("\n", $text);
        $seen = [];
        foreach ($entries as $e) {
            if (!preg_match(self::SUSPENSION, $e)) {
                continue;
            }
            // The recipient: the «Recipient:» line if there is one, else every address that isn't the blocked sender.
            $sender = preg_match('/Sender\s+(\S+@\S+)\s+has an outgoing/i', $e, $sm) ? strtolower(rtrim($sm[1], '.')) : '';
            $cand = preg_match('/^\s*Recipient\s*:\s*(.+)$/mi', $e, $rm) ? Bounces::addresses($rm[1]) : Bounces::addresses($e);
            foreach ($cand as $a) {
                if ($a !== $sender && !preg_match('/^(from|sender)\b/i', $a)) {
                    $seen[$a] = true;
                }
            }
        }
        return array_keys($seen);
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
        return [
            'mailings' => array_map(function ($m) use ($counts, $local, $db, $a) {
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
