<?php
declare(strict_types=1);

/**
 * Konto → Zugänge: invite people to the CRM by e-mail (like «Neuer Nutzer» in Zoho).
 * The link carries a one-time token in the URL fragment (#invite=…, never sent to the server in requests
 * or logs); only its SHA-256 is stored. Valid 7 days. The invitee sets password + 2FA on /api/setup.html.
 */
final class Invitations
{
    public const DAYS = 7;

    public function __construct(private App $app) {}

    /** POST /admin/invitations {name, email} */
    public function invite(Request $req): Response
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $email = mb_strtolower(trim((string) (is_scalar($req->body['email'] ?? null) ? $req->body['email'] : '')));
        $name = trim((string) (is_scalar($req->body['name'] ?? null) ? $req->body['name'] : ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            throw new HttpError(400, 'Bitte gib eine gültige E-Mail-Adresse ein.');
        }
        if ($name === '' || mb_strlen($name) > 100) {
            throw new HttpError(400, 'Bitte gib den Namen ein.');
        }
        if ($db->value('SELECT id FROM users WHERE email = ?', [$email])) {
            throw new HttpError(409, 'Diese Person hat schon einen Zugang.');
        }
        [$id, $token] = $db->transaction(function () use ($db, $email, $name, $user) {
            // A new invitation replaces an open one for the same address.
            $db->run('UPDATE invitations SET revoked_at = ?, updated_at = ? WHERE email = ? AND accepted_at IS NULL AND revoked_at IS NULL', [Db::now(), Db::now(), $email]);
            $token = self::token();
            $id = $db->insert('invitations', [
                'email' => $email, 'name' => $name, 'token_hash' => hash('sha256', $token), 'invited_by' => $user['id'],
                'expires_at' => gmdate('Y-m-d\TH:i:s\Z', time() + self::DAYS * 86400),
            ]);
            (new Audit($db))->log((int) $user['id'], 'invitation.create', 'invitation', 'i_' . $id, null, ['email' => $email]);
            return [$id, $token];
        });
        return new Response(201, ['id' => 'i_' . $id] + $this->deliver($email, $name, $token, $user));
    }

    /** POST /admin/invitations/{id}/resend – new link (the old one stops working), 7 more days. */
    public function resend(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $inv = $this->open($id);
        $token = self::token();
        $db->update('invitations', (int) $inv['id'], ['token_hash' => hash('sha256', $token), 'expires_at' => gmdate('Y-m-d\TH:i:s\Z', time() + self::DAYS * 86400)]);
        (new Audit($db))->log((int) $user['id'], 'invitation.resend', 'invitation', 'i_' . $inv['id'], null, null);
        return ['ok' => true] + $this->deliver($inv['email'], $inv['name'], $token, $user);
    }

    /** DELETE /admin/invitations/{id} – withdraw: the link stops working. */
    public function revoke(Request $req, string $id): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $db = $this->app->db();
        $inv = $this->open($id);
        $db->update('invitations', (int) $inv['id'], ['revoked_at' => Db::now()]);
        (new Audit($db))->log((int) $user['id'], 'invitation.revoke', 'invitation', 'i_' . $inv['id'], null, null);
        return ['ok' => true];
    }

    /** Open invitations for the snapshot (no tokens). */
    public static function pending(Db $db, callable $local): array
    {
        return array_map(fn ($i) => [
            'id' => 'i_' . $i['id'], 'email' => $i['email'], 'name' => $i['name'],
            'expiresAt' => $local($i['expires_at']), 'expired' => $i['expires_at'] <= Db::now(), 'createdAt' => $local($i['created_at']),
            'invitedBy' => $i['invited_by'] === null ? null : 'u_' . $i['invited_by'],
        ], $db->all('SELECT * FROM invitations WHERE accepted_at IS NULL AND revoked_at IS NULL ORDER BY id'));
    }

    /**
     * Send the invitation mail directly (not through the outbox: the link must not be stored).
     * Without mail (not configured / server refused) the response carries the link so the admin can pass it on.
     */
    private function deliver(string $email, string $name, string $token, array $by): array
    {
        $link = rtrim((string) ($this->app->config['site_url'] ?? 'https://horseandmind.ch'), '/') . '/api/setup.html#invite=' . $token;
        $mailer = $this->app->mailer();
        if (!$mailer) {
            return ['sent' => false, 'link' => $link];
        }
        $first = trim(explode(' ', $name)[0]);
        $content = [
            'heading' => 'Du bist eingeladen.',
            'chip' => ['CRM-Zugang', 'rose'],
            'intro' => ['Hi ' . $first . ',', $by['name'] . ' lädt dich ins Horse & Mind CRM ein – dort siehst du Buchungen, Aufgaben, Camps und Kontakte.'],
            'details' => [['So geht’s', "1. Auf «Einladung annehmen» tippen\n2. Passwort wählen (mind. 12 Zeichen)\n3. Authenticator-App verbinden und Wiederherstellungscodes sichern"], ['Gültig bis', Notifications::date(gmdate('Y-m-d', time() + self::DAYS * 86400))]],
            'button' => ['Einladung annehmen', $link],
            'after' => ['Der Link gilt einmal und nur für dich. Falls du diese Einladung nicht erwartet hast, kannst du sie ignorieren.'],
        ];
        try {
            $mailer->send([
                'to_email' => $email, 'to_name' => $name, 'reply_to' => (string) $by['email'],
                'subject' => 'Einladung ins Horse & Mind CRM',
                'body_text' => MailLayout::text($content), 'body_html' => MailLayout::html($content, 'Horse & Mind · CRM'), 'auto' => true,
            ]);
            return ['sent' => true];
        } catch (Throwable $e) {
            $this->app->log('error', 'invitation mail failed: ' . $e->getMessage());
            return ['sent' => false, 'link' => $link];
        }
    }

    private function open(string $id): array
    {
        if (!preg_match('/^i_(\d{1,18})$/', $id, $m)) {
            throw new HttpError(404, 'Nicht gefunden.');
        }
        $inv = $this->app->db()->one('SELECT * FROM invitations WHERE id = ? AND accepted_at IS NULL AND revoked_at IS NULL', [(int) $m[1]]);
        return $inv ?? throw new HttpError(404, 'Diese Einladung ist nicht mehr offen.');
    }

    private static function token(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }
}
