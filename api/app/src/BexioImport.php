<?php
declare(strict_types=1);

/**
 * Import of the bexio address export (Kontakte → Exportieren, CSV or Excel) – owner, 9 Dec 2026.
 * Compares every address with the CRM and adds only the people we don't have yet.
 *
 * Per bexio row (columns as bexio exports them, no mapping step):
 *   - «Firma» (suppliers, shops, insurances …) → not taken over, only counted.
 *   - already linked (contacts.bexio_contact_id = «Kontakt Nr.») → nothing to do.
 *   - same e-mail («E-Mail» or «E-Mail 2») → already in the CRM: empty fields filled, bexio number stored.
 *   - «Bemerkungen» = «zcrm_…» (a Zoho id, cut short by bexio) + same last name as a contact with that Zoho id → same person
 *     under another e-mail: listed to check, nothing created.
 *   - same first + last name, other e-mail → listed to check, nothing created (could be a second address of the same person).
 *   - no valid e-mail → listed, not taken over (every CRM contact needs an e-mail).
 *   - everything else → new contact (source «bexio»); other «Bemerkungen» become a note.
 * Dry run = everything inside a transaction that is rolled back → the report is exactly what a run would do.
 * Idempotent through contacts.bexio_contact_id. No mails are sent.
 */
final class BexioImport
{
    /** Columns the file must have (bexio's own names). */
    public const REQUIRED = ['Kontakt Nr.', 'Kontaktart Beschreibung', 'Vorname', 'Nachname', 'E-Mail'];
    private const PATTERNS = ['bexio_upload.csv', 'bexio_upload.xlsx'];

    private array $report = [];
    /** e-mails created in this run (a second row with the same e-mail = duplicate inside bexio) */
    private array $createdEmails = [];
    /** CRM contact ids already matched in this run */
    private array $seen = [];

    public function __construct(private App $app, private string $dir) {}

    public function dir(): string
    {
        return $this->dir;
    }

    public function file(): ?string
    {
        foreach (self::PATTERNS as $p) {
            if (is_file($this->dir . '/' . $p)) {
                return $this->dir . '/' . $p;
            }
        }
        return null;
    }

    public function deleteFile(): void
    {
        foreach (self::PATTERNS as $p) {
            @unlink($this->dir . '/' . $p);
        }
    }

    /** Store an upload (CSV text or .xlsx bytes) after checking it is a bexio address export. Returns the row count. */
    public function store(string $bytes): int
    {
        $xlsx = str_starts_with($bytes, "PK\x03\x04");
        $tmp = $this->dir . '/bexio_check.' . ($xlsx ? 'xlsx' : 'csv');
        if (file_put_contents($tmp, $bytes) === false) {
            throw new RuntimeException('cannot write import file');
        }
        try {
            $rows = self::rows($tmp);
        } catch (HttpError $e) {
            @unlink($tmp);
            throw $e;
        }
        $missing = array_values(array_diff(self::REQUIRED, $rows ? array_keys($rows[0]) : []));
        if (!$rows || $missing) {
            @unlink($tmp);
            throw new HttpError(400, 'Das ist kein Adress-Export aus bexio' . ($missing ? ' (Spalte «' . $missing[0] . '» fehlt)' : '') . '. Bitte in bexio unter Kontakte → Exportieren die Adressen als Excel oder CSV exportieren.');
        }
        $this->deleteFile();
        $target = $this->dir . '/bexio_upload.' . ($xlsx ? 'xlsx' : 'csv');
        rename($tmp, $target);
        @chmod($target, 0600);
        return count($rows);
    }

    /** @return list<array<string,string>> header → value, from a CSV or the first sheet of an .xlsx */
    public static function rows(string $file): array
    {
        return str_ends_with($file, '.xlsx') ? self::xlsx($file) : ZohoImport::csv($file);
    }

    /** Minimal .xlsx reader (first sheet, shared + inline strings, numbers as text). */
    private static function xlsx(string $file): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new HttpError(400, 'Excel-Dateien kann der Server nicht lesen. Bitte in bexio als CSV exportieren und diese Datei hochladen.');
        }
        $zip = new ZipArchive();
        if ($zip->open($file) !== true) {
            throw new HttpError(400, 'Die Excel-Datei lässt sich nicht öffnen. Bitte in bexio als CSV exportieren.');
        }
        $read = function (string $name) use ($zip): ?SimpleXMLElement {
            $xml = $zip->getFromName($name);
            return $xml === false ? null : (simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET) ?: null);
        };
        $strings = [];
        if ($ss = $read('xl/sharedStrings.xml')) {
            foreach ($ss->si as $si) {
                $t = isset($si->t) ? (string) $si->t : '';
                foreach ($si->r as $r) {
                    $t .= (string) $r->t;
                }
                $strings[] = $t;
            }
        }
        $sheetName = 'xl/worksheets/sheet1.xml';
        if ($zip->locateName($sheetName) === false) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (preg_match('#^xl/worksheets/[^/]+\.xml$#', (string) $zip->getNameIndex($i))) {
                    $sheetName = (string) $zip->getNameIndex($i);
                    break;
                }
            }
        }
        $sheet = $read($sheetName);
        $zip->close();
        if (!$sheet) {
            throw new HttpError(400, 'In der Excel-Datei fehlt die Tabelle. Bitte in bexio als CSV exportieren.');
        }
        $col = function (string $ref): int {
            $n = 0;
            foreach (str_split(preg_replace('/\d+/', '', $ref) ?? '') as $ch) {
                $n = $n * 26 + (ord($ch) - 64);
            }
            return $n - 1;
        };
        $grid = [];
        foreach ($sheet->sheetData->row as $row) {
            $line = [];
            $next = 0;
            foreach ($row->c as $c) {
                $i = isset($c['r']) ? $col((string) $c['r']) : $next;
                $next = $i + 1;
                $type = (string) ($c['t'] ?? '');
                $v = match ($type) {
                    's' => $strings[(int) $c->v] ?? '',
                    'inlineStr' => (string) ($c->is->t ?? ''),
                    default => (string) ($c->v ?? ''),
                };
                if ($type === '' && preg_match('/^-?\d+\.0+$/', $v)) {
                    $v = (string) (int) $v;
                }
                $line[$i] = $v;
            }
            $grid[] = $line;
        }
        $header = array_map('trim', $grid[0] ?? []);
        if (!$header) {
            return [];
        }
        $width = max(array_keys($header)) + 1;
        $names = [];
        for ($i = 0; $i < $width; $i++) {
            $names[$i] = $header[$i] ?? 'Spalte ' . ($i + 1);
        }
        $out = [];
        foreach (array_slice($grid, 1) as $line) {
            if (!array_filter($line, fn ($v) => trim($v) !== '')) {
                continue;
            }
            $r = [];
            foreach ($names as $i => $name) {
                $r[$name] = $line[$i] ?? '';
            }
            $out[] = $r;
        }
        return $out;
    }

    /** @return array report; $dry = roll back at the end */
    public function run(bool $dry, int $userId): array
    {
        $file = $this->file();
        if (!$file) {
            throw new HttpError(409, 'Bitte zuerst den bexio-Export hochladen.');
        }
        $rows = self::rows($file);
        $this->report = [
            'dryRun' => $dry, 'file' => basename($file), 'rows' => count($rows),
            'counts' => ['new' => 0, 'inCrm' => 0, 'alreadyLinked' => 0, 'duplicateInFile' => 0, 'filled' => 0, 'notes' => 0, 'check' => 0, 'noEmail' => 0, 'companies' => 0],
            'companies' => [], 'new' => [], 'inCrm' => [], 'check' => [], 'noEmail' => [],
        ];
        $db = $this->app->db();
        $db->pdo->beginTransaction();
        try {
            foreach ($rows as $r) {
                $this->row($r);
            }
            (new Audit($db))->log($userId, $dry ? 'bexio.dry_run' : 'bexio.import', 'import', '', null, ['counts' => $this->report['counts']]);
            $dry ? $db->pdo->rollBack() : $db->pdo->commit();
        } catch (Throwable $e) {
            if ($db->pdo->inTransaction()) {
                $db->pdo->rollBack();
            }
            throw $e;
        }
        ksort($this->report['companies']);
        foreach (['new', 'inCrm', 'check', 'noEmail'] as $k) {
            usort($this->report[$k], fn ($a, $b) => strcasecmp($a['name'], $b['name']));
        }
        return $this->report;
    }

    private function row(array $r): void
    {
        $db = $this->app->db();
        $c = &$this->report['counts'];
        $nr = self::cut($r['Kontakt Nr.'] ?? '', 40);
        $first = self::cut($r['Vorname'] ?? '', 100);
        $last = self::cut($r['Nachname'] ?? '', 100);
        $name = trim("$first $last");
        if (trim($r['Kontaktart Beschreibung'] ?? '') === 'Firma' || $name === '') {
            $cat = trim($r['Kategorie'] ?? '') ?: 'ohne Kategorie';
            $this->report['companies'][$cat] = ($this->report['companies'][$cat] ?? 0) + 1;
            $c['companies']++;
            return;
        }
        $emails = array_values(array_filter(array_map(fn ($e) => mb_strtolower(trim((string) $e)), [$r['E-Mail'] ?? '', $r['E-Mail 2'] ?? '']),
            fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL) !== false));
        $values = [
            'first_name' => $first, 'last_name' => $last,
            'phone' => self::cut(self::phone(trim($r['Mobile'] ?? '') !== '' ? $r['Mobile'] : ($r['Telefon'] ?? '')), 40),
            'street' => self::cut(self::street($r), 150), 'zip' => self::cut($r['PLZ'] ?? '', 10), 'city' => self::cut($r['Ort'] ?? '', 100),
        ];
        if (count($emails) > 1 && $emails[1] !== $emails[0] && !$db->value('SELECT id FROM contacts WHERE email = ? OR email2 = ?', [$emails[1], $emails[1]])) {
            $values['email2'] = $emails[1];
        }
        $item = ['name' => $name, 'email' => $emails[0] ?? '', 'city' => $values['city'], 'nr' => $nr];

        // 1. linked in an earlier import
        if ($nr !== '' && ($id = $db->value('SELECT id FROM contacts WHERE bexio_contact_id = ?', [$nr]))) {
            $c['alreadyLinked']++;
            return;
        }
        // 2. same e-mail
        foreach ($emails as $email) {
            if ($existing = $db->one('SELECT * FROM contacts WHERE email = ?', [$email]) ?? $db->one('SELECT * FROM contacts WHERE email2 = ? ORDER BY id LIMIT 1', [$email])) {
                if (isset($this->createdEmails[$email]) || isset($this->seen[$existing['id']])) {
                    $c['duplicateInFile']++;
                    $this->fill($existing, $values, null);
                    return;
                }
                if ($existing['deleted_at'] !== null) {
                    $this->check($item, 'Im CRM gelöscht – nicht wieder angelegt');
                    return;
                }
                $this->seen[$existing['id']] = true;
                $c['inCrm']++;
                $this->report['inCrm'][] = $item + ['how' => 'E-Mail', 'crm' => trim($existing['first_name'] . ' ' . $existing['last_name'])];
                $this->fill($existing, $values, $nr);
                return;
            }
        }
        // 3. Zoho id in «Bemerkungen» (bexio cut the number short → prefix) + same last name
        $remark = trim($r['Bemerkungen'] ?? '');
        if (preg_match('/^zcrm_(\d{8,})$/', $remark, $m) && $last !== '') {
            $hits = $db->all("SELECT * FROM contacts WHERE zoho_id LIKE ? AND LOWER(last_name) = ? AND deleted_at IS NULL", ['zcrm_' . $m[1] . '%', mb_strtolower($last)]);
            if (count($hits) === 1) {
                $this->check($item, 'Gleiche Person laut Zoho-Nummer, im CRM aber mit ' . $hits[0]['email'] . ' – nicht neu angelegt');
                return;
            }
        }
        // 4. same name, other e-mail
        if ($first !== '' && $last !== '') {
            $same = $db->all('SELECT email FROM contacts WHERE LOWER(first_name) = ? AND LOWER(last_name) = ? AND deleted_at IS NULL', [mb_strtolower($first), mb_strtolower($last)]);
            if ($same && $emails) {
                $this->check($item, 'Gleicher Name im CRM mit ' . implode(', ', array_column($same, 'email')) . ' – nicht neu angelegt');
                return;
            }
            if ($same) {
                // no e-mail in bexio, but the name is in the CRM: nothing to add
                $c['inCrm']++;
                $this->report['inCrm'][] = $item + ['how' => 'Name', 'crm' => $name];
                return;
            }
        }
        // 5. no e-mail
        if (!$emails) {
            $c['noEmail']++;
            $this->report['noEmail'][] = $item + ['phone' => $values['phone']];
            return;
        }
        // 6. new
        $now = Db::now();
        $cid = $db->insert('contacts', $values + ['email' => $emails[0], 'source' => 'bexio', 'bexio_contact_id' => $nr === '' ? null : $nr, 'created_at' => $now, 'updated_at' => $now], false);
        $this->createdEmails[$emails[0]] = true;
        $c['new']++;
        $this->report['new'][] = $item;
        if ($remark !== '' && !str_starts_with($remark, 'zcrm_')) {
            $db->insert('notes', ['contact_id' => $cid, 'text' => self::cut('Aus bexio: ' . $remark, 4000), 'created_at' => $now, 'updated_at' => $now], false);
            $c['notes']++;
        }
    }

    /** Existing contact: fill only empty fields, remember the bexio number. */
    private function fill(array $existing, array $values, ?string $nr): void
    {
        $fill = array_filter($values, fn ($v, $k) => $v !== '' && (string) $existing[$k] === '', ARRAY_FILTER_USE_BOTH);
        if ($fill) {
            $this->report['counts']['filled']++;
        }
        if ($nr !== null && $nr !== '' && $existing['bexio_contact_id'] === null) {
            $fill['bexio_contact_id'] = $nr;
        }
        if ($fill) {
            $this->app->db()->update('contacts', (int) $existing['id'], $fill);
        }
    }

    private function check(array $item, string $what): void
    {
        $this->report['counts']['check']++;
        $this->report['check'][] = $item + ['what' => $what];
    }

    /** «Adresse» (full line) or «Strasse» + «Haus-Nr.»; «unbekannt» = empty. */
    private static function street(array $r): string
    {
        $v = trim($r['Adresse'] ?? '');
        if ($v === '') {
            $v = trim(trim($r['Strasse'] ?? '') . ' ' . trim($r['Haus-Nr.'] ?? ''));
        }
        return in_array(mb_strtolower($v), ['unbekannt', '-', '?'], true) ? '' : $v;
    }

    /** Swiss numbers → «+41 76 558 62 61» (Excel drops the leading 0: 765586261; also 0765586261, 41765586261); anything else as typed. */
    public static function phone(string $v): string
    {
        $v = trim($v);
        $digits = preg_replace('/\D/', '', $v) ?? '';
        if (preg_match('/^(?:0|41|0041)?([1-9]\d)(\d{3})(\d{2})(\d{2})$/', $digits, $m) && preg_match('/^\+?[\d\s\/.\-]+$/', $v)) {
            return "+41 {$m[1]} {$m[2]} {$m[3]} {$m[4]}";
        }
        return $v;
    }

    private static function cut(string $v, int $max): string
    {
        return mb_substr(trim($v), 0, $max);
    }
}

/** /admin/import/bexio – status, upload, dry run, run. */
final class BexioImportEndpoint
{
    public function __construct(private App $app) {}

    private function importer(): BexioImport
    {
        $dir = (string) ($this->app->config['import_dir'] ?? HM_APP . '/var/import');
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        return new BexioImport($this->app, $dir);
    }

    public function status(Request $req): array
    {
        $this->app->auth()->require($req, false);
        $f = $this->importer()->file();
        $tz = new DateTimeZone('Europe/Zurich');
        return [
            'file' => $f ? ['name' => basename($f), 'rows' => count(BexioImport::rows($f)),
                'uploadedAt' => (new DateTimeImmutable('@' . filemtime($f)))->setTimezone($tz)->format('Y-m-d\TH:i')] : null,
            'imported' => (int) $this->app->db()->value('SELECT COUNT(*) FROM contacts WHERE bexio_contact_id IS NOT NULL'),
        ];
    }

    /** POST /admin/import/bexio/upload – body: the export as it is (CSV text or .xlsx). */
    public function upload(Request $req): array
    {
        $this->app->auth()->require($req, true);
        if (trim($req->raw) === '') {
            throw new HttpError(400, 'Die Datei ist leer.');
        }
        $rows = $this->importer()->store($req->raw);
        (new Audit($this->app->db()))->log(null, 'bexio.upload', 'import', 'bexio', null, ['bytes' => strlen($req->raw), 'rows' => $rows]);
        return $this->status($req);
    }

    public function deleteFile(Request $req): array
    {
        $this->app->auth()->require($req, true);
        $this->importer()->deleteFile();
        return $this->status($req);
    }

    /** {mode: "dry" | "run"} */
    public function run(Request $req): array
    {
        [$user] = $this->app->auth()->require($req, true);
        $mode = (string) ($req->body['mode'] ?? 'dry');
        if (!in_array($mode, ['dry', 'run'], true)) {
            throw new HttpError(400, 'Unbekannter Modus.');
        }
        if ($mode === 'run' && !ZohoImportEndpoint::recentBackup($this->app)) {
            throw new HttpError(409, 'Vor dem Import braucht es ein Backup der letzten 26 Stunden (läuft jede Nacht um 03:17). Bitte morgen nochmals versuchen.');
        }
        $imp = $this->importer();
        $report = $imp->run($mode === 'dry', (int) $user['id']);
        if ($mode === 'run') {
            $imp->deleteFile();
            $report['fileDeleted'] = true;
        }
        return $report;
    }
}
