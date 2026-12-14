<?php
declare(strict_types=1);

/**
 * Builds MIME messages (UTF-8, text + HTML, attachments) and hands them to a transport.
 * Production: PHP mail() → the server's own Exim (DKIM-signed for the domain, no mailbox password).
 *
 * A message is an array: to_email, to_name, reply_to, subject, body_text, body_html,
 * attachments (list of {name, type, content}), auto (true for staff alerts),
 * bulk (true for Rundmails: List-Unsubscribe by reply to reply_to, Precedence: bulk – no auto-replies).
 */
final class Mailer
{
    /**
     * @param array{email:string,name?:string} $from
     * @param string|null $logo PNG embedded as cid:logo when the HTML asks for it
     */
    /** @param array{email:string,name?:string}|null $bulkFrom own sender for Rundmails (mail.bulk_from), so a block on it never stops booking mails */
    public function __construct(private MailTransport $transport, private array $from, private ?string $logo = null, private ?array $bulkFrom = null) {}

    public function send(array $m): void
    {
        if ($this->logo && is_file($this->logo) && str_contains((string) $m['body_html'], 'cid:logo')) {
            $m['inline'][] = ['cid' => 'logo', 'name' => 'horseandmind.png', 'type' => 'image/png', 'content' => (string) file_get_contents($this->logo)];
        }
        $from = !empty($m['bulk']) && !empty($this->bulkFrom['email']) ? $this->bulkFrom + ['name' => $this->from['name'] ?? ''] : $this->from;
        [$to, $subject, $headers, $body] = self::build($from, $m);
        $this->transport->send($to, $subject, $headers, $body, $from['email']);
    }

    /** @return array{0:string,1:string,2:string,3:string} to, encoded subject, header block, body */
    public static function build(array $from, array $m, ?string $messageId = null): array
    {
        $fromEmail = self::email((string) ($from['email'] ?? ''));
        $toEmail = self::email((string) $m['to_email']);
        $domain = substr($fromEmail, strpos($fromEmail, '@') + 1);
        $eol = "\r\n";

        $h = [];
        $h[] = 'From: ' . self::address($fromEmail, (string) ($from['name'] ?? ''));
        $reply = trim((string) ($m['reply_to'] ?? ''));
        if ($reply !== '') {
            $h[] = 'Reply-To: ' . self::address(self::email($reply), '');
        }
        $h[] = 'Date: ' . date(DATE_RFC2822);
        $h[] = 'Message-ID: <' . ($messageId ?? bin2hex(random_bytes(12))) . '@' . $domain . '>';
        $h[] = 'MIME-Version: 1.0';
        if (!empty($m['auto'])) {
            $h[] = 'Auto-Submitted: auto-generated';
        }
        if (!empty($m['bulk'])) {
            $h[] = 'Precedence: bulk';
            $h[] = 'List-Unsubscribe: <mailto:' . ($reply !== '' ? self::email($reply) : $fromEmail) . '?subject=Abmelden>';
        }

        $alt = 'alt-' . bin2hex(random_bytes(8));
        $altBody = '--' . $alt . $eol
            . 'Content-Type: text/plain; charset=UTF-8' . $eol
            . 'Content-Transfer-Encoding: quoted-printable' . $eol . $eol
            . self::qp((string) $m['body_text']) . $eol
            . '--' . $alt . $eol
            . 'Content-Type: text/html; charset=UTF-8' . $eol
            . 'Content-Transfer-Encoding: quoted-printable' . $eol . $eol
            . self::qp((string) $m['body_html']) . $eol
            . '--' . $alt . '--' . $eol;

        // Embedded images (logo): multipart/related around the alternative part.
        $innerType = 'multipart/alternative; boundary="' . $alt . '"';
        $inner = $altBody;
        if (!empty($m['inline'])) {
            $rel = 'rel-' . bin2hex(random_bytes(8));
            $inner = '--' . $rel . $eol . 'Content-Type: ' . $innerType . $eol . $eol . $altBody;
            foreach ($m['inline'] as $img) {
                $cid = preg_replace('/[^A-Za-z0-9._-]/', '', (string) $img['cid']);
                $inner .= '--' . $rel . $eol
                    . 'Content-Type: ' . (preg_match('#^image/(png|jpeg|gif)$#', (string) $img['type']) ? $img['type'] : 'application/octet-stream') . $eol
                    . 'Content-ID: <' . $cid . '>' . $eol
                    . 'Content-Disposition: inline; filename="' . (preg_replace('/[^A-Za-z0-9._-]/', '', (string) $img['name']) ?: 'bild') . '"' . $eol
                    . 'Content-Transfer-Encoding: base64' . $eol . $eol
                    . rtrim(chunk_split(base64_encode((string) $img['content']), 76, $eol)) . $eol;
            }
            $inner .= '--' . $rel . '--' . $eol;
            $innerType = 'multipart/related; boundary="' . $rel . '"';
        }

        $attachments = $m['attachments'] ?? [];
        if (!$attachments) {
            $h[] = 'Content-Type: ' . $innerType;
            $body = $inner;
        } else {
            $mix = 'mix-' . bin2hex(random_bytes(8));
            $h[] = 'Content-Type: multipart/mixed; boundary="' . $mix . '"';
            $body = '--' . $mix . $eol . 'Content-Type: ' . $innerType . $eol . $eol . $inner;
            foreach ($attachments as $a) {
                $name = preg_replace('/[^A-Za-z0-9._-]/', '', (string) $a['name']) ?: 'anhang';
                $type = preg_match('#^[a-z]+/[a-z0-9.+-]+(; *[a-z-]+=[A-Za-z0-9-]+)*$#', (string) $a['type']) ? $a['type'] : 'application/octet-stream';
                $body .= '--' . $mix . $eol
                    . 'Content-Type: ' . $type . '; name="' . $name . '"' . $eol
                    . 'Content-Disposition: attachment; filename="' . $name . '"' . $eol
                    . 'Content-Transfer-Encoding: base64' . $eol . $eol
                    . rtrim(chunk_split(base64_encode((string) $a['content']), 76, $eol)) . $eol;
            }
            $body .= '--' . $mix . '--' . $eol;
        }
        return [self::address($toEmail, (string) ($m['to_name'] ?? '')), self::header((string) $m['subject']), implode($eol, $h), $body];
    }

    /** Valid single address without anything that could start a new header. */
    public static function email(string $email): string
    {
        $email = trim($email);
        if (preg_match('/[\r\n<>,;"\s]/', $email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('invalid email address');
        }
        return $email;
    }

    public static function address(string $email, string $name): string
    {
        $name = trim(preg_replace('/[\r\n\t]+/', ' ', $name) ?? '');
        if ($name === '') {
            return $email;
        }
        if (preg_match('/^[\x20-\x7E]*$/', $name)) {
            return '"' . addcslashes($name, '"\\') . '" <' . $email . '>';
        }
        return self::header($name) . ' <' . $email . '>';
    }

    /** RFC 2047 encoded header value (no line breaks can survive). */
    public static function header(string $value): string
    {
        $value = trim(preg_replace('/[\r\n\t]+/', ' ', $value) ?? '');
        if (preg_match('/^[\x20-\x7E]*$/', $value) && strlen($value) < 900) {
            return $value;
        }
        return mb_encode_mimeheader($value, 'UTF-8', 'Q', "\r\n");
    }

    private static function qp(string $s): string
    {
        $s = preg_replace("/\r\n|\r|\n/", "\r\n", $s) ?? '';
        return quoted_printable_encode($s);
    }
}

interface MailTransport
{
    /** Throws RuntimeException when the message could not be handed over. */
    public function send(string $to, string $subject, string $headers, string $body, string $envelopeFrom): void;
}

/** PHP mail() → local sendmail/Exim. -f sets the envelope sender (bounces go to that mailbox). */
final class PhpMailTransport implements MailTransport
{
    public function send(string $to, string $subject, string $headers, string $body, string $envelopeFrom): void
    {
        if (!mail($to, $subject, $body, $headers, '-f' . Mailer::email($envelopeFrom))) {
            throw new RuntimeException('mail() refused the message');
        }
    }
}

/** Local development: writes .eml files you can open in a mail program. */
final class FileTransport implements MailTransport
{
    public function __construct(private string $dir) {}

    public function send(string $to, string $subject, string $headers, string $body, string $envelopeFrom): void
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0700, true)) {
            throw new RuntimeException('cannot create ' . $this->dir);
        }
        $file = sprintf('%s/%s-%s.eml', $this->dir, gmdate('Ymd-His'), bin2hex(random_bytes(3)));
        file_put_contents($file, "To: $to\r\nSubject: $subject\r\n$headers\r\n\r\n$body");
    }
}

/** Tests: keeps messages in memory; can be told to fail. */
final class ArrayTransport implements MailTransport
{
    /** @var list<array{to:string,subject:string,headers:string,body:string,from:string}> */
    public array $sent = [];
    public bool $fail = false;

    public function send(string $to, string $subject, string $headers, string $body, string $envelopeFrom): void
    {
        if ($this->fail) {
            throw new RuntimeException('transport down');
        }
        $this->sent[] = ['to' => $to, 'subject' => $subject, 'headers' => $headers, 'body' => $body, 'from' => $envelopeFrom];
    }
}
