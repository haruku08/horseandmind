<?php
declare(strict_types=1);

/**
 * Email outbox: queue() inside the booking transaction, send() right after the commit,
 * jobs/send-mail.php retries pending rows. A booking never fails because of email.
 */
final class Outbox
{
    public const MAX_ATTEMPTS = 5;
    /** First retry after 5 min, then 10, 20, 40. */
    public const RETRY_BASE = 300;
    /** Bodies of sent mails are emptied after this many days (data minimisation). */
    public const KEEP_DAYS = 90;
    /** A row stuck in "sending" this long (process died) goes back to pending. */
    public const STUCK = 900;

    public function __construct(private Db $db, private ?Mailer $mailer, private ?Closure $log = null) {}

    /** @param array{kind:string,booking_id?:int|null,mailing_id?:int|null,contact_id?:int|null,next_at?:string,to_email:string,to_name?:string,reply_to?:string,subject:string,body_text:string,body_html:string,attachments?:list<array>} $m */
    public function queue(array $m): int
    {
        Mailer::email($m['to_email']);
        return $this->db->insert('mail_outbox', [
            'kind' => $m['kind'],
            'booking_id' => $m['booking_id'] ?? null,
            'mailing_id' => $m['mailing_id'] ?? null,
            'contact_id' => $m['contact_id'] ?? null,
            'to_email' => $m['to_email'],
            'to_name' => mb_substr((string) ($m['to_name'] ?? ''), 0, 200),
            'reply_to' => (string) ($m['reply_to'] ?? ''),
            'subject' => mb_substr($m['subject'], 0, 250),
            'body_text' => $m['body_text'],
            'body_html' => $m['body_html'],
            'attachments' => !empty($m['attachments']) ? json_encode(array_map(fn ($a) => ['name' => $a['name'], 'type' => $a['type'], 'content' => base64_encode($a['content'])], $m['attachments'])) : null,
            'status' => 'pending',
            'attempts' => 0,
            'next_at' => $m['next_at'] ?? Db::now(),
        ]);
    }

    /**
     * Send due pending mails (all, or only those of one booking). Returns [sent, failed].
     * Without a configured mailer nothing is sent and rows stay pending.
     */
    public function send(?int $bookingId = null, int $now = 0, int $limit = 50): array
    {
        if (!$this->mailer) {
            return [0, 0];
        }
        $now = $now ?: time();
        $nowIso = gmdate('Y-m-d\TH:i:s\Z', $now);
        $this->db->run("UPDATE mail_outbox SET status = 'pending', updated_at = ? WHERE status = 'sending' AND updated_at < ?", [$nowIso, gmdate('Y-m-d\TH:i:s\Z', $now - self::STUCK)]);
        $sql = "SELECT * FROM mail_outbox WHERE status = 'pending' AND next_at <= ?";
        $params = [$nowIso];
        if ($bookingId !== null) {
            $sql .= ' AND booking_id = ?';
            $params[] = $bookingId;
        }
        $rows = $this->db->all($sql . ' ORDER BY id LIMIT ' . max(1, $limit), $params);
        $sent = $failed = 0;
        foreach ($rows as $row) {
            // Claim the row so a parallel run (request + cron) never sends it twice.
            if ($this->db->run("UPDATE mail_outbox SET status = 'sending', updated_at = ? WHERE id = ? AND status = 'pending'", [$nowIso, $row['id']])->rowCount() !== 1) {
                continue;
            }
            try {
                $this->mailer->send([
                    'to_email' => $row['to_email'], 'to_name' => $row['to_name'], 'reply_to' => $row['reply_to'],
                    'subject' => $row['subject'], 'body_text' => $row['body_text'], 'body_html' => $row['body_html'],
                    'attachments' => array_map(fn ($a) => ['name' => $a['name'], 'type' => $a['type'], 'content' => base64_decode($a['content'])], json_decode((string) $row['attachments'], true) ?: []),
                    'auto' => $row['kind'] === 'staff.alert',
                    'bulk' => $row['kind'] === Mailings::KIND,
                ]);
                $this->db->update('mail_outbox', (int) $row['id'], ['status' => 'sent', 'sent_at' => $nowIso, 'attempts' => (int) $row['attempts'] + 1, 'last_error' => null]);
                $sent++;
            } catch (Throwable $e) {
                $attempts = (int) $row['attempts'] + 1;
                $final = $attempts >= self::MAX_ATTEMPTS;
                $this->db->update('mail_outbox', (int) $row['id'], [
                    'status' => $final ? 'failed' : 'pending',
                    'attempts' => $attempts,
                    'next_at' => gmdate('Y-m-d\TH:i:s\Z', $now + self::RETRY_BASE * 2 ** ($attempts - 1)),
                    'last_error' => mb_substr($e->getMessage(), 0, 500),
                ]);
                // Ids and kind only – never addresses or content in the log.
                $this->log('error', sprintf('mail #%d (%s) attempt %d failed%s: %s', $row['id'], $row['kind'], $attempts, $final ? ' – giving up' : '', $e->getMessage()));
                $failed++;
            }
        }
        return [$sent, $failed];
    }

    /** Empty the content of mails sent more than KEEP_DAYS ago; keeps who/when/what kind. */
    public function purge(int $now = 0): int
    {
        $cutoff = gmdate('Y-m-d\TH:i:s\Z', ($now ?: time()) - self::KEEP_DAYS * 86400);
        return $this->db->run(
            "UPDATE mail_outbox SET body_text = '', body_html = '', attachments = NULL WHERE status = 'sent' AND sent_at < ? AND body_text <> ''",
            [$cutoff]
        )->rowCount();
    }

    private function log(string $level, string $msg): void
    {
        if ($this->log) {
            ($this->log)($level, $msg);
        }
    }
}
