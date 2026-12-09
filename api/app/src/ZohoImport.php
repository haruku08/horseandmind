<?php
declare(strict_types=1);

/**
 * One-time import of the Zoho CRM exports (module zoho-import).
 * Files: uploaded via the cPanel File Manager to config import_dir (default app/var/import/), outside the web root:
 *   Kontakte*.csv (Zoho «Kontakte» export) and Abschl*.csv / Abschlu*.csv («Abschlüsse»).
 * Dry run = the whole import inside a transaction that is rolled back → the report is exactly what a run would do.
 * Idempotent: contacts.zoho_id / bookings.zoho_id → a second run only adds what is new. No mails are sent.
 *
 * Mapping (Manuela's Zoho usage, spec/SPEC-crm-structure.md): «Fax» = product → offer; «Twitter» = child;
 * Anrede (Ms./Mrs. → Frau); Beschreibung → note / booking message; E-Mail-Kündigungsoption / Abgemeldet → withdrawn newsletter consent.
 */
final class ZohoImport
{
    private array $report = [];
    /** zoho contact id → our contact id */
    private array $contactIds = [];
    /** offer cache: key → offer row id */
    private array $offerIds = [];

    /**
     * CRM fields the import understands, keyed by the Zoho column name we expect (the default mapping).
     * label = what the mapping screen shows; required = must be mapped before a dry run.
     */
    public const FIELDS = [
        'contacts' => [
            'Eintrag-ID' => ['Zoho-ID des Kontakts', true], 'E-Mail' => ['E-Mail', true], 'Zweite E-Mail-Adresse' => ['Zweite E-Mail', false], 'Vorname' => ['Vorname', true], 'Nachname' => ['Nachname', true],
            'Anrede' => ['Anrede', false], 'Mobil' => ['Mobile', false], 'Telefon privat' => ['Telefon (falls kein Mobile)', false],
            'Postadresse Straße' => ['Strasse', false], 'Postadresse PLZ' => ['PLZ', false], 'Postadresse Stadt' => ['Ort', false],
            'Lead-Quelle' => ['Quelle (woher)', false], 'Fax' => ['Produkt / Camp (bei euch im Feld «Fax»)', false],
            'Twitter' => ['Kind / Kinder (bei euch im Feld «Twitter»)', false], 'Beschreibung' => ['Mitteilung / Notiz', false],
            'E-Mail-Kündigungsoption' => ['Keine E-Mails mehr (Opt-out)', false], 'Abgemeldet-Zeit' => ['Abgemeldet am', false],
            'Zeitpunkt der Erstellung' => ['Erstellt am', false], 'Zeitpunkt der Änderung' => ['Zuletzt geändert am', false],
        ],
        'deals' => [
            'Eintrag-ID' => ['Zoho-ID des Abschlusses', true], 'Kontakt-Name.id' => ['Zoho-ID des Kontakts', true], 'Stufe' => ['Stufe (Lead, Closed Won …)', true],
            'Kampagne-Quelle' => ['Produkt / Camp (Kampagne)', false], 'Typ' => ['Typ (Kids Mini Camp, Reitpädagogik …)', false],
            'Abschluss-Name' => ['Name des Abschlusses', false], 'Betrag' => ['Betrag CHF', false], 'Beschreibung' => ['Beschreibung', false],
            'Zeitpunkt der Erstellung' => ['Erstellt am', false],
        ],
    ];

    public function __construct(private App $app, private string $dir) {}

    /** Saved mapping (field → column of the file) or null when not saved yet. */
    public function savedMapping(string $type): ?array
    {
        $v = $this->app->db()->value('SELECT mapping FROM import_mappings WHERE type = ?', ['zoho_' . $type]);
        return $v === null ? null : (json_decode((string) $v, true) ?: []);
    }

    /** Proposal: a column with the expected Zoho name, else nothing. */
    public static function proposal(string $type, array $columns): array
    {
        $out = [];
        foreach (self::FIELDS[$type] as $field => $_) {
            $out[$field] = in_array($field, $columns, true) ? $field : '';
        }
        return $out;
    }

    public function saveMapping(string $type, array $mapping, array $columns): void
    {
        $clean = [];
        foreach (self::FIELDS[$type] as $field => [$label, $required]) {
            $col = (string) ($mapping[$field] ?? '');
            if ($col !== '' && !in_array($col, $columns, true)) {
                throw new HttpError(400, "Die Spalte «{$col}» gibt es in der Datei nicht.");
            }
            if ($required && $col === '') {
                throw new HttpError(400, "Bitte ordne «{$label}» eine Spalte zu.");
            }
            $clean[$field] = $col;
        }
        $db = $this->app->db();
        $name = 'zoho_' . $type;
        $json = json_encode($clean, JSON_UNESCAPED_UNICODE);
        if ($db->value('SELECT type FROM import_mappings WHERE type = ?', [$name]) !== null) {
            $db->run('UPDATE import_mappings SET mapping = ?, updated_at = ? WHERE type = ?', [$json, Db::now(), $name]);
        } else {
            $db->run('INSERT INTO import_mappings (type, mapping, updated_at) VALUES (?, ?, ?)', [$name, $json, Db::now()]);
        }
    }

    /** Rows rewritten to the expected Zoho column names using the mapping (so the import logic stays the same). */
    private static function applyMapping(array $rows, array $mapping, string $label = ''): array
    {
        $columns = $rows ? array_keys($rows[0]) : [];
        foreach ($mapping as $col) {
            if ($col !== '' && !in_array($col, $columns, true)) {
                throw new HttpError(409, "Die Zuordnung für «{$label}» passt nicht mehr zur Datei (Spalte «{$col}» fehlt) – bitte neu zuordnen.");
            }
        }
        return array_map(function ($r) use ($mapping) {
            $out = [];
            foreach ($mapping as $field => $col) {
                $out[$field] = $col === '' ? '' : (string) ($r[$col] ?? '');
            }
            return $out;
        }, $rows);
    }

    public function dir(): string
    {
        return $this->dir;
    }

    /** @return array{contacts:?string, deals:?string} */
    public function files(): array
    {
        $find = function (array $patterns): ?string {
            foreach ($patterns as $p) {
                foreach (glob($this->dir . '/' . $p) ?: [] as $f) {
                    return $f;
                }
            }
            return null;
        };
        return ['contacts' => $find(['Kontakte*.csv', 'kontakte*.csv', 'Contacts*.csv']), 'deals' => $find(['Abschl*.csv', 'abschl*.csv', 'Deals*.csv'])];
    }

    /** @return array report; $dry = roll back at the end */
    public function run(bool $dry, int $userId): array
    {
        $files = $this->files();
        if (!$files['contacts']) {
            throw new HttpError(409, 'Die Datei mit den Zoho-Kontakten fehlt (Kontakte….csv im Import-Ordner).');
        }
        $mc = $this->savedMapping('contacts');
        if ($mc === null) {
            throw new HttpError(409, 'Bitte zuerst die Spalten der Kontakte zuordnen und speichern.');
        }
        $contacts = self::applyMapping(self::csv($files['contacts']), $mc, 'Kontakte');
        $deals = [];
        if ($files['deals']) {
            $md = $this->savedMapping('deals');
            if ($md === null) {
                throw new HttpError(409, 'Bitte zuerst die Spalten der Abschlüsse zuordnen und speichern.');
            }
            $deals = self::applyMapping(self::csv($files['deals']), $md, 'Abschlüsse');
        }
        $this->report = [
            'dryRun' => $dry, 'files' => array_map(fn ($f) => $f ? basename($f) : null, $files),
            'rows' => ['contacts' => count($contacts), 'deals' => count($deals)],
            'contacts' => ['new' => 0, 'merged' => 0, 'alreadyImported' => 0, 'skipped' => 0],
            'children' => 0, 'notes' => 0, 'optedOut' => 0,
            'offers' => ['linked' => [], 'created' => []],
            'bookings' => ['fromDeals' => 0, 'fromProductField' => 0, 'alreadyImported' => 0, 'byKind' => [], 'byStatus' => [], 'waitlist' => 0],
            'check' => [],
        ];
        $db = $this->app->db();
        $db->pdo->beginTransaction();
        try {
            foreach ($contacts as $row) {
                $this->importContact($row);
            }
            $withDeal = [];
            foreach ($deals as $row) {
                if ($this->importDeal($row)) {
                    $withDeal[$row['Kontakt-Name.id'] ?? ''] = true;
                }
            }
            // Since 2025 Manuela only filled the contact's «Fax» (product) – one booking from it where no deal exists.
            foreach ($contacts as $row) {
                if (!isset($withDeal[$row['Eintrag-ID']]) && trim($row['Fax'] ?? '') !== '') {
                    $this->bookingFromProductField($row);
                }
            }
            (new Audit($db))->log($userId, $dry ? 'zoho.dry_run' : 'zoho.import', 'import', '', null,
                ['contacts' => $this->report['contacts'], 'bookings' => $this->report['bookings']['fromDeals'] + $this->report['bookings']['fromProductField']]);
            if ($dry) {
                $db->pdo->rollBack();
            } else {
                $db->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($db->pdo->inTransaction()) {
                $db->pdo->rollBack();
            }
            throw $e;
        }
        $this->report['offers']['created'] = array_values($this->report['offers']['created']);
        $this->report['offers']['linked'] = array_values(array_unique($this->report['offers']['linked']));
        return $this->report;
    }

    /** Remove the uploaded files (after a real import – data minimisation). */
    public function deleteFiles(): void
    {
        foreach ($this->files() as $f) {
            if ($f) {
                @unlink($f);
            }
        }
    }

    private function importContact(array $r): void
    {
        $db = $this->app->db();
        $zid = trim($r['Eintrag-ID'] ?? '');
        $email = mb_strtolower(trim($r['E-Mail'] ?? ''));
        $name = trim(($r['Vorname'] ?? '') . ' ' . ($r['Nachname'] ?? ''));
        if ($zid === '') {
            $this->report['contacts']['skipped']++;
            return;
        }
        if ($id = $db->value('SELECT id FROM contacts WHERE zoho_id = ?', [$zid])) {
            $this->contactIds[$zid] = (int) $id;
            $this->report['contacts']['alreadyImported']++;
            return;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->report['contacts']['skipped']++;
            $this->report['check'][] = ['what' => 'Kontakt ohne gültige E-Mail – nicht importiert', 'who' => $name ?: $zid];
            return;
        }
        $email2 = mb_strtolower(trim($r['Zweite E-Mail-Adresse'] ?? ''));
        $email2 = $email2 !== $email && filter_var($email2, FILTER_VALIDATE_EMAIL) && !$db->value('SELECT id FROM contacts WHERE email = ? OR email2 = ?', [$email2, $email2]) ? $email2 : '';
        $values = [
            'first_name' => self::cut($r['Vorname'] ?? '', 100), 'last_name' => self::cut($r['Nachname'] ?? '', 100), 'email2' => $email2,
            'phone' => self::cut(trim($r['Mobil'] ?? '') !== '' ? $r['Mobil'] : ($r['Telefon privat'] ?? ''), 40),
            'street' => self::cut($r['Postadresse Straße'] ?? '', 150), 'zip' => self::cut($r['Postadresse PLZ'] ?? '', 10), 'city' => self::cut($r['Postadresse Stadt'] ?? '', 100),
            'salutation' => self::salutation($r['Anrede'] ?? ''),
        ];
        $existing = $db->one('SELECT * FROM contacts WHERE email = ?', [$email]) ?? $db->one('SELECT * FROM contacts WHERE email2 = ? ORDER BY id LIMIT 1', [$email]);
        if ($existing) {
            // same e-mail (main or second address) (twice in Zoho, or already booked on the new site): fill only empty fields
            $fill = array_filter($values, fn ($v, $k) => $v !== '' && (string) $existing[$k] === '', ARRAY_FILTER_USE_BOTH);
            $db->update('contacts', (int) $existing['id'], $fill + ($existing['zoho_id'] === null ? ['zoho_id' => $zid] : []));
            $cid = (int) $existing['id'];
            $this->report['contacts']['merged']++;
        } else {
            $created = self::time($r['Zeitpunkt der Erstellung'] ?? '') ?? Db::now();
            $cid = $db->insert('contacts', $values + ['email' => $email, 'zoho_id' => $zid, 'source' => self::cut('zoho:' . trim($r['Lead-Quelle'] ?? ''), 60), 'created_at' => $created, 'updated_at' => Db::now()], false);
            $this->report['contacts']['new']++;
        }
        $this->contactIds[$zid] = $cid;
        // «Twitter» = child(ren)
        foreach (self::childNames($r['Twitter'] ?? '') as $child) {
            if (!$db->value('SELECT id FROM children WHERE contact_id = ? AND LOWER(name) = ?', [$cid, mb_strtolower($child)])) {
                $db->insert('children', ['contact_id' => $cid, 'name' => $child]);
                $this->report['children']++;
            }
        }
        if (($desc = trim($r['Beschreibung'] ?? '')) !== '') {
            $at = self::time($r['Zeitpunkt der Erstellung'] ?? '') ?? Db::now();
            $db->insert('notes', ['contact_id' => $cid, 'text' => self::cut('Aus Zoho: ' . $desc, 4000), 'created_at' => $at, 'updated_at' => Db::now()], false);
            $this->report['notes']++;
        }
        $optOut = strtolower(trim($r['E-Mail-Kündigungsoption'] ?? '')) === 'true' || trim($r['Abgemeldet-Zeit'] ?? '') !== '';
        if ($optOut) {
            $at = self::time($r['Abgemeldet-Zeit'] ?? '') ?? Db::now();
            $db->insert('consents', ['contact_id' => $cid, 'type' => 'newsletter', 'given_at' => $at, 'withdrawn_at' => $at, 'source' => 'zoho']);
            $this->report['optedOut']++;
        }
    }

    private function importDeal(array $r): bool
    {
        $db = $this->app->db();
        $zid = trim($r['Eintrag-ID'] ?? '');
        if ($zid !== '' && $db->value('SELECT id FROM bookings WHERE zoho_id = ?', [$zid])) {
            $this->report['bookings']['alreadyImported']++;
            return true;
        }
        $cid = $this->contactIds[trim($r['Kontakt-Name.id'] ?? '')] ?? null;
        if (!$cid) {
            $this->report['check'][] = ['what' => 'Abschluss ohne Kontakt – nicht importiert', 'who' => self::cut($r['Abschluss-Name'] ?? $zid, 80)];
            return false;
        }
        $productName = trim($r['Kampagne-Quelle'] ?? '') !== '' ? $r['Kampagne-Quelle'] : (trim($r['Typ'] ?? '') !== '' ? $r['Typ'] : ($r['Abschluss-Name'] ?? ''));
        $p = self::product($productName);
        if (stripos($r['Typ'] ?? '', 'warteliste') !== false || ($r['Stufe'] ?? '') === 'Waiting List') {
            $p['waitlist'] = true;
        }
        $created = self::time($r['Zeitpunkt der Erstellung'] ?? '') ?? Db::now();
        $this->createBooking($cid, $p, [
            'zoho_id' => $zid, 'created' => $created, 'stage' => (string) ($r['Stufe'] ?? ''),
            'amount' => is_numeric(str_replace(["'", ','], ['', '.'], (string) ($r['Betrag'] ?? ''))) && (float) str_replace(["'", ','], ['', '.'], $r['Betrag']) > 0
                ? (int) round((float) str_replace(["'", ','], ['', '.'], $r['Betrag']) * 100) : null,
            'message' => trim($r['Beschreibung'] ?? ''),
        ]);
        $this->report['bookings']['fromDeals']++;
        return true;
    }

    private function bookingFromProductField(array $r): void
    {
        $cid = $this->contactIds[$r['Eintrag-ID']] ?? null;
        if (!$cid) {
            return;
        }
        $fax = trim($r['Fax']);
        if (strcasecmp($fax, 'Product Name') === 0) {
            $this->report['check'][] = ['what' => 'Produkt unbekannt («Product Name» aus dem alten Formular) – keine Buchung angelegt', 'who' => trim(($r['Vorname'] ?? '') . ' ' . ($r['Nachname'] ?? ''))];
            return;
        }
        $zid = 'fax:' . $r['Eintrag-ID'];
        if ($this->app->db()->value('SELECT id FROM bookings WHERE zoho_id = ?', [$zid])) {
            $this->report['bookings']['alreadyImported']++;
            return;
        }
        $created = self::time($r['Zeitpunkt der Änderung'] ?? '') ?? self::time($r['Zeitpunkt der Erstellung'] ?? '') ?? Db::now();
        $p = self::product($fax);
        $this->createBooking($cid, $p, ['zoho_id' => $zid, 'created' => $created, 'stage' => $p['kind'] === 'interest' ? 'Lead' : 'Closed Won', 'amount' => null,
            'message' => $p['kind'] === 'interest' ? trim($r['Beschreibung'] ?? '') : '', 'ages' => self::childAges($r['Beschreibung'] ?? '')]);
        $this->report['bookings']['fromProductField']++;
    }

    /** @param array{kind:string,title:string,from:?string,to:?string,waitlist:bool,raw:string} $p */
    private function createBooking(int $cid, array $p, array $o): void
    {
        $db = $this->app->db();
        $today = $this->app->today();
        $offerId = in_array($p['kind'], ['camp', 'group'], true) ? $this->offer($p) : null;
        $past = $p['to'] !== null ? $p['to'] < $today : substr($o['created'], 0, 10) < date('Y-m-d', strtotime($today . ' -90 days'));
        $status = match ($o['stage']) {
            'Closed Won' => $past ? 'abgeschlossen' : 'gebucht',
            'Closed Lost' => 'abgesagt',
            'Offer', 'Negotiation/Review' => $past ? 'abgeschlossen' : 'kontaktiert',
            default => $past ? 'abgeschlossen' : 'neu', // Lead, Waiting List
        };
        $kind = $p['kind'] === 'group' ? 'group' : $p['kind'];
        $bid = $db->insert('bookings', [
            'contact_id' => $cid, 'kind' => $kind, 'offer_id' => $offerId, 'status' => $status, 'waitlist' => $p['waitlist'] ? 1 : 0,
            'source' => 'zoho', 'message' => $o['message'] === '' ? null : self::cut($o['message'], 4000),
            'details' => json_encode(['product' => $p['raw']], JSON_UNESCAPED_UNICODE), 'amount_rp' => $o['amount'],
            'zoho_id' => $o['zoho_id'], 'created_at' => $o['created'], 'updated_at' => Db::now(),
        ], false);
        if ($kind === 'camp' || $kind === 'interest') {
            foreach ($db->all('SELECT id, name FROM children WHERE contact_id = ?', [$cid]) as $k) {
                $db->insert('booking_children', ['booking_id' => $bid, 'child_id' => $k['id'], 'age_at_booking' => $o['ages'][mb_strtolower(trim($k['name']))] ?? null], false);
            }
        }
        $this->report['bookings']['byKind'][$kind] = ($this->report['bookings']['byKind'][$kind] ?? 0) + 1;
        $this->report['bookings']['byStatus'][$status] = ($this->report['bookings']['byStatus'][$status] ?? 0) + 1;
        if ($p['waitlist']) {
            $this->report['bookings']['waitlist']++;
        }
    }

    /** Find the offer (camps.json camp with the same start date, or one created earlier in this run) or create a closed one. */
    private function offer(array $p): int
    {
        $db = $this->app->db();
        $key = $p['kind'] . '|' . mb_strtolower($p['title']) . '|' . $p['from'];
        if (isset($this->offerIds[$key])) {
            return $this->offerIds[$key];
        }
        if ($p['from'] !== null && ($row = $db->one("SELECT id, slug FROM offers WHERE type = ? AND date_from = ? AND slug NOT LIKE 'zoho-%'", [$p['kind'], $p['from']]))) {
            $this->report['offers']['linked'][] = $row['slug'];
            return $this->offerIds[$key] = (int) $row['id'];
        }
        $slug = 'zoho-' . substr(trim((string) preg_replace('/[^a-z0-9]+/', '-', strtr(mb_strtolower($p['title'] . ($p['from'] ? '-' . $p['from'] : '')), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue'])), '-'), 0, 70);
        if ($id = $db->value('SELECT id FROM offers WHERE slug = ?', [$slug])) {
            return $this->offerIds[$key] = (int) $id;
        }
        // Imported offers are history: always «closed», so they never show on the public website.
        $id = $db->insert('offers', ['slug' => $slug, 'type' => $p['kind'], 'title' => self::cut($p['title'], 150), 'camp' => '', 'date_from' => $p['from'], 'date_to' => $p['to'], 'status' => 'closed']);
        $this->report['offers']['created'][$slug] = ['title' => $p['title'], 'from' => $p['from'], 'to' => $p['to'], 'kind' => $p['kind']];
        if ($p['from'] === null && $p['kind'] === 'camp') {
            $this->report['check'][] = ['what' => 'Camp ohne lesbares Datum (bitte prüfen)', 'who' => $p['raw']];
        }
        return $this->offerIds[$key] = $id;
    }

    /**
     * Product text as Manuela typed it → kind, title, dates, waitlist.
     * «Land der Gefühle 13.-16.07.26», «Mini-Camp Herbst 09.10. - 12.10.23», «Ich bin wertvoll - 24.8.24»,
     * «WARTELISTE Land der Gefühle …», «Warteliste Mittwoch Gr1: 13.30 - 15.00», «Reitpädagogik», «Coaching - Erwachsene».
     * @return array{kind:string,title:string,from:?string,to:?string,waitlist:bool,raw:string}
     */
    public static function product(string $raw): array
    {
        $raw = trim(preg_replace('/\s+/', ' ', $raw) ?? '');
        $raw = trim((string) preg_replace('/^web\s*(from|form)?\s*:\s*/iu', '', $raw)); // Zoho «Typ» values: «Web: Reitpädagogik»
        $text = $raw;
        $wait = false;
        if (preg_match('/^warteliste\b\s*[-:]?\s*/iu', $text, $m)) {
            $wait = true;
            $text = substr($text, strlen($m[0]));
        }
        if (preg_match('/\(warteliste\)/iu', $text)) {
            $wait = true;
            $text = trim(preg_replace('/\(warteliste\)/iu', '', $text) ?? $text);
        }
        $year = fn (string $y): ?int => strlen($y) === 2 ? 2000 + (int) $y : (strlen($y) === 4 ? (int) $y : null);
        $date = fn (?int $y, string $m, string $d): ?string => $y && checkdate((int) $m, (int) $d, $y) ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null;
        $from = $to = null;
        $title = $text;
        if (preg_match('/(\d{1,2})\.(\d{1,2})\.\s*-\s*(\d{1,2})\.(\d{1,2})\.(\d{2,4})\b/u', $text, $m)) {          // 09.10. - 12.10.23
            $y = $year($m[5]);
            [$from, $to] = [$date($y, $m[2], $m[1]), $date($y, $m[4], $m[3])];
            $title = $from ? str_replace($m[0], '', $text) : $text;
        } elseif (preg_match('/(\d{1,2})\.\s*-\s*(\d{1,2})\.(\d{1,2})\.(\d{2,4})\b/u', $text, $m)) {                // 13.-16.07.26
            $y = $year($m[4]);
            [$from, $to] = [$date($y, $m[3], $m[1]), $date($y, $m[3], $m[2])];
            $title = $from ? str_replace($m[0], '', $text) : $text;
        } elseif (preg_match('/\b(\d{1,2})\.(\d{1,2})\.(\d{2,4})\b/u', $text, $m)) {                               // 24.8.24
            $from = $to = $date($year($m[3]), $m[2], $m[1]);
            $title = $from ? str_replace($m[0], '', $text) : $text;
        }
        $title = trim((string) preg_replace('/[\s\-–:]+$/u', '', trim($title)));
        // «Interesse nächstes Camp» (camp form without a date, 9 Dec 2026) = Camp-Interesse, i.e. the waiting list for the next camp
        $kind = $from === null && preg_match('/^interesse\b/iu', $text) ? 'interest'
            : (preg_match('/camp|land der gef|ich bin wertvoll|workshop/iu', $text) ? 'camp'
            : (preg_match('/reitp(ä|ae)d|mittwoch|\bgr\s?\d|gruppe/iu', $text) ? 'group' : 'service'));
        return ['kind' => $kind, 'title' => $title !== '' ? $title : $raw, 'from' => $from, 'to' => $to, 'waitlist' => $wait, 'raw' => $raw];
    }

    /** Ages from the web form text in «Beschreibung»: «Kind 1: Clara , 9 Jahre» → ['clara' => 9] */
    public static function childAges(string $desc): array
    {
        preg_match_all('/Kind\s*\d+\s*:\s*([^,\n]+?)\s*,\s*(\d{1,2})\s*Jahre/iu', $desc, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as [, $name, $age]) {
            $out[mb_strtolower(trim($name))] = (int) $age;
        }
        return $out;
    }

    /** «Mia», «Mia, Noah», «Mia und Noah», «Mia & Noah» */
    public static function childNames(string $v): array
    {
        $parts = preg_split('/\s*(?:,|;|\/|&|\bund\b|\+)\s*/u', trim($v)) ?: [];
        return array_values(array_unique(array_filter(array_map(fn ($p) => self::cut(trim($p), 100), $parts), fn ($p) => $p !== '' && mb_strlen($p) <= 60)));
    }

    public static function salutation(string $v): string
    {
        $v = trim($v);
        return match (true) {
            in_array($v, ['Frau', 'Ms.', 'Mrs.', 'Ms', 'Mrs'], true) => 'Frau',
            in_array($v, ['Herr', 'Mr.', 'Mr'], true) => 'Herr',
            $v === 'Familie' => 'Familie',
            default => '',
        };
    }

    /** Zoho «2023-05-09 03:04:39» → «2023-05-09T03:04:39Z» */
    private static function time(string $v): ?string
    {
        return preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})/', trim($v), $m) ? $m[1] . 'T' . $m[2] . 'Z' : null;
    }

    private static function cut(string $v, int $max): string
    {
        return mb_substr(trim($v), 0, $max);
    }

    /** @return list<array<string,string>> header → value */
    public static function csv(string $file): array
    {
        $fh = fopen($file, 'r');
        if (!$fh) {
            throw new RuntimeException('cannot read ' . basename($file));
        }
        $first = (string) fgets($fh);
        $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        rewind($fh);
        $header = fgetcsv($fh, 0, $delim, '"', '');
        if (!$header) {
            return [];
        }
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        $header = array_map('trim', $header);
        $rows = [];
        while (($line = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
            if ($line === [null]) {
                continue;
            }
            $rows[] = array_combine($header, array_pad(array_slice($line, 0, count($header)), count($header), ''));
        }
        fclose($fh);
        return $rows;
    }
}

/** GET/POST /admin/import/zoho – status, dry run, run. */
final class ZohoImportEndpoint
{
    public function __construct(private App $app) {}

    private function importer(): ZohoImport
    {
        $dir = (string) ($this->app->config['import_dir'] ?? HM_APP . '/var/import');
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        return new ZohoImport($this->app, $dir);
    }

    /** POST /admin/import/zoho/upload?type=contacts|deals – body: the CSV file as exported from Zoho (text/csv). */
    public function upload(Request $req): array
    {
        $this->app->auth()->require($req, true);
        $type = (string) ($req->query['type'] ?? '');
        $spec = ['contacts' => ['Kontakte_upload.csv', ['Eintrag-ID', 'E-Mail', 'Vorname'], ['Kontakte*.csv', 'kontakte*.csv', 'Contacts*.csv'], 'Kontakte'],
                 'deals' => ['Abschluesse_upload.csv', ['Eintrag-ID', 'Stufe', 'Kontakt-Name.id'], ['Abschl*.csv', 'abschl*.csv', 'Deals*.csv'], 'Abschlüsse']][$type] ?? null;
        if (!$spec) {
            throw new HttpError(400, 'Unbekannte Datei.');
        }
        if (trim($req->raw) === '') {
            throw new HttpError(400, 'Die Datei ist leer.');
        }
        $imp = $this->importer();
        if ($type === 'deals' && !$imp->files()['contacts']) {
            throw new HttpError(409, 'Bitte zuerst die Kontakte hochladen, dann die Abschlüsse.');
        }
        // A CSV with a header line and at least one row (the columns are mapped in the next step).
        $lines = preg_split('/\r\n|\n|\r/', trim(preg_replace('/^\xEF\xBB\xBF/', '', $req->raw) ?? '')) ?: [];
        $first = (string) ($lines[0] ?? '');
        if (count($lines) < 2 || max(substr_count($first, ','), substr_count($first, ';')) < 1) {
            throw new HttpError(400, 'Das sieht nicht nach einer CSV-Datei aus (Kopfzeile + Zeilen). Bitte den Export aus Zoho als CSV hochladen.');
        }
        $dir = $imp->dir();
        foreach ($spec[2] as $pattern) {
            foreach (glob($dir . '/' . $pattern) ?: [] as $old) {
                @unlink($old);
            }
        }
        $target = $dir . '/' . $spec[0];
        if (file_put_contents($target, $req->raw) === false) {
            throw new RuntimeException('cannot write import file');
        }
        @chmod($target, 0600);
        (new Audit($this->app->db()))->log(null, 'zoho.upload', 'import', $type, null, ['bytes' => strlen($req->raw)]);
        return $this->status($req);
    }

    /** PUT /admin/import/zoho/mapping {type, mapping: {field: column}} */
    public function mapping(Request $req): array
    {
        $this->app->auth()->require($req, true);
        $type = (string) ($req->body['type'] ?? '');
        if (!isset(ZohoImport::FIELDS[$type])) {
            throw new HttpError(400, 'Unbekannte Datei.');
        }
        $imp = $this->importer();
        $file = $imp->files()[$type] ?? null;
        if (!$file) {
            throw new HttpError(409, 'Bitte die Datei zuerst hochladen.');
        }
        $rows = ZohoImport::csv($file);
        $imp->saveMapping($type, is_array($req->body['mapping'] ?? null) ? $req->body['mapping'] : [], $rows ? array_keys($rows[0]) : []);
        return $this->status($req);
    }

    /** DELETE /admin/import/zoho/files – remove uploaded files without importing. */
    public function deleteFiles(Request $req): array
    {
        $this->app->auth()->require($req, true);
        $this->importer()->deleteFiles();
        return $this->status($req);
    }

    public function status(Request $req): array
    {
        $this->app->auth()->require($req, false);
        $files = $this->importer()->files();
        $tz = new DateTimeZone('Europe/Zurich');
        $imp = $this->importer();
        $info = function (?string $f, string $type) use ($tz, $imp) {
            if (!$f) {
                return null;
            }
            $rows = ZohoImport::csv($f);
            $columns = $rows ? array_keys($rows[0]) : [];
            $cols = array_map(function ($c) use ($rows) {
                $vals = array_values(array_filter(array_map(fn ($r) => trim((string) $r[$c]), $rows), fn ($v) => $v !== ''));
                return ['name' => $c, 'filled' => count($vals), 'examples' => array_map(fn ($v) => mb_substr($v, 0, 40), array_slice(array_values(array_unique($vals)), 0, 2))];
            }, $columns);
            $saved = $imp->savedMapping($type);
            // a saved mapping only counts while its columns still exist in the file
            $valid = $saved !== null && !array_filter($saved, fn ($c) => $c !== '' && !in_array($c, $columns, true));
            return ['name' => basename($f), 'size' => filesize($f), 'rows' => count($rows), 'uploadedAt' => (new DateTimeImmutable('@' . filemtime($f)))->setTimezone($tz)->format('Y-m-d\TH:i'),
                'columns' => $cols, 'mapping' => $valid ? $saved + ZohoImport::proposal($type, $columns) : ZohoImport::proposal($type, $columns), 'mappingSaved' => $valid];
        };
        return [
            'folder' => 'app/var/import',
            'contacts' => $info($files['contacts'], 'contacts'), 'deals' => $info($files['deals'], 'deals'),
            'fields' => array_map(fn ($t) => array_map(fn ($f, $v) => ['field' => $f, 'label' => $v[0], 'required' => $v[1]], array_keys($t), $t), ZohoImport::FIELDS),
            'imported' => ['contacts' => (int) $this->app->db()->value('SELECT COUNT(*) FROM contacts WHERE zoho_id IS NOT NULL'),
                'bookings' => (int) $this->app->db()->value("SELECT COUNT(*) FROM bookings WHERE source = 'zoho'")],
        ];
    }

    /** {mode: "dry" | "run"} */
    public function run(Request $req): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $mode = (string) ($req->body['mode'] ?? 'dry');
        if (!in_array($mode, ['dry', 'run'], true)) {
            throw new HttpError(400, 'Unbekannter Modus.');
        }
        if ($mode === 'run' && !self::recentBackup($this->app)) {
            throw new HttpError(409, 'Vor dem Import braucht es ein Backup der letzten 26 Stunden (läuft jede Nacht um 03:17). Bitte morgen nochmals versuchen.');
        }
        $imp = $this->importer();
        $report = $imp->run($mode === 'dry', (int) $user['id']);
        if ($mode === 'run') {
            $imp->deleteFiles();
            $report['filesDeleted'] = true;
        }
        return $report;
    }

    /** A nightly backup from the last 26 hours exists (required before an import writes). */
    public static function recentBackup(App $app): bool
    {
        $dir = (string) ($app->config['backup_dir'] ?? '');
        $latest = 0;
        foreach (glob($dir . '/*.enc') ?: [] as $f) {
            $latest = max($latest, (int) filemtime($f));
        }
        return $latest > 0 && time() - $latest < Deploy::MAX_BACKUP_AGE;
    }
}
