<?php
declare(strict_types=1);

/**
 * Unzustellbare Adressen (bounces, 14 Dec 2026): the owner pastes whatever lists the failed
 * addresses – cPanel «Track Delivery» (failures), or the text of «Mail delivery failed» mails –
 * and every e-mail address in it is matched against the contacts.
 *  - main address of a contact → «Keine Rundmails» (newsletter consent withdrawn, like the checkbox
 *    on the contact) + a note on the contact, so the next Rundmail skips it
 *  - already «Keine Rundmails» → nothing to do
 *  - only a contact's second address → listed (Rundmails never go there), nothing changed
 *  - no contact → listed
 *  - our own addresses (horseandmind.ch, the sender, the CRM users) and mail-system addresses
 *    (mailer-daemon, postmaster …) → ignored
 * Dry run first (nothing saved), then «run».
 */
final class Bounces
{
    public const MAX_TEXT = 500000;
    public const MAX_ADDRESSES = 3000;
    private const SYSTEM = '/^(mailer-daemon|postmaster|no-?reply|do-?not-?reply|bounces?|abuse|root|cpanel|exim)[^@]*@/';

    public function __construct(private App $app) {}

    /** POST /admin/bounces {text, mode: dry|run} */
    public function run(Request $req): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $text = $req->body['text'] ?? '';
        if (!is_string($text) || trim($text) === '') {
            throw new HttpError(400, 'Bitte füge die Liste mit den unzustellbaren Adressen ein.');
        }
        if (strlen($text) > self::MAX_TEXT) {
            throw new HttpError(400, 'Der Text ist zu lang. Bitte in mehreren Teilen einfügen.');
        }
        // cPanel «Track Delivery» also lists mails our own server threw away because the sender was blocked
        // («outgoing mail suspension»). Those addresses are fine – marking them would wrongly unsubscribe people.
        if (preg_match(Mailings::SUSPENSION, $text)) {
            throw new HttpError(400, 'Diese Liste enthält Mails, die unser eigener Server wegen einer Sperre des Absenders nicht verschickt hat («outgoing mail suspension»). Diese Adressen sind in Ordnung – bitte nur echte Rückläufer einfügen (z. B. «User unknown», «mailbox does not exist»). Wer deshalb nichts bekommen hat: auf der gesendeten Rundmail «Nicht angekommen? Nochmals senden».');
        }
        $run = ($req->body['mode'] ?? 'dry') === 'run';
        $db = $this->app->db();
        $addresses = self::addresses($text);
        if (!$addresses) {
            throw new HttpError(400, 'Im eingefügten Text ist keine E-Mail-Adresse zu finden.');
        }
        if (count($addresses) > self::MAX_ADDRESSES) {
            throw new HttpError(400, 'Das sind zu viele Adressen auf einmal. Bitte in mehreren Teilen einfügen.');
        }

        $own = $this->ownAddresses($db);
        $out = Mailings::optedOut($db);
        $byMain = $bySecond = [];
        foreach ($db->all('SELECT id, first_name, last_name, email, email2 FROM contacts WHERE deleted_at IS NULL') as $c) {
            if ($c['email'] !== '') {
                $byMain[strtolower($c['email'])] = $c;
            }
            if (($c['email2'] ?? '') !== '') {
                $bySecond[strtolower($c['email2'])] = $c;
            }
        }

        $report = ['dryRun' => !$run, 'found' => count($addresses), 'mark' => [], 'already' => [], 'second' => [], 'unknown' => [], 'ignored' => []];
        $marked = [];
        foreach ($addresses as $a) {
            if (isset($own[$a]) || str_ends_with($a, '@horseandmind.ch') || preg_match(self::SYSTEM, $a)) {
                $report['ignored'][] = $a;
            } elseif (isset($byMain[$a])) {
                $c = $byMain[$a];
                $row = ['id' => 'c_' . $c['id'], 'name' => trim($c['first_name'] . ' ' . $c['last_name']), 'email' => $a];
                if (isset($out[(int) $c['id']]) || isset($marked[(int) $c['id']])) {
                    $report['already'][] = $row;
                } else {
                    $report['mark'][] = $row;
                    $marked[(int) $c['id']] = $a;
                }
            } elseif (isset($bySecond[$a])) {
                $c = $bySecond[$a];
                $report['second'][] = ['id' => 'c_' . $c['id'], 'name' => trim($c['first_name'] . ' ' . $c['last_name']), 'email' => $a];
            } else {
                $report['unknown'][] = $a;
            }
        }

        if ($run && $marked) {
            $db->transaction(function () use ($db, $marked, $user) {
                foreach ($marked as $id => $a) {
                    Mailings::setOptOut($db, $id, true);
                    $db->insert('notes', ['contact_id' => $id, 'user_id' => $user['id'],
                        'text' => 'E-Mail-Adresse ' . $a . ' ist unzustellbar (Bounce) – keine Rundmails mehr. Neue Adresse? Eintragen und «Keine Rundmails» wieder abhaken.']);
                    (new Audit($db))->log((int) $user['id'], 'contact.bounce', 'contact', 'c_' . $id, null, ['email' => $a, 'noMail' => true]);
                }
            });
        }
        $report['marked'] = $run ? count($marked) : 0;
        return $report;
    }

    /** Every e-mail address in the text, lower-cased, each once, in order of appearance. */
    public static function addresses(string $text): array
    {
        preg_match_all('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}/', $text, $m);
        $seen = [];
        foreach ($m[0] as $a) {
            $seen[strtolower(trim($a, '.'))] = true;
        }
        return array_keys($seen);
    }

    /** Sender, alert addresses and the CRM users: in every bounce text, never a contact to mark. */
    private function ownAddresses(Db $db): array
    {
        $mail = $this->app->config['mail'] ?? [];
        $own = [];
        foreach (array_merge([(string) ($mail['from']['email'] ?? '')], array_map('strval', (array) ($mail['alerts'] ?? [])),
            array_column($db->all('SELECT email FROM users'), 'email')) as $a) {
            if ($a !== '') {
                $own[strtolower($a)] = true;
            }
        }
        return $own;
    }
}
