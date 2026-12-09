<?php
declare(strict_types=1);

// zoho-import: dry run, run, idempotency, mapping of Manuela's Zoho fields (made-up test data).

/** admin_ready() + import folder with the fixture CSVs + a fresh backup file. Returns [app, cookies, csrf, importDir, backupDir]. */
function zoho_ready(bool $backup = true): array
{
    [$app, $cookies, $csrf] = admin_ready();
    $import = sys_get_temp_dir() . '/hm-zoho-' . bin2hex(random_bytes(3));
    $backups = $import . '-bk';
    mkdir($import);
    mkdir($backups);
    foreach (glob(dirname(__DIR__) . '/fixtures/zoho/*.csv') as $f) {
        copy($f, $import . '/' . basename($f));
    }
    if ($backup) {
        touch($backups . '/hm-backup-test.json.gz.enc');
    }
    $cfg = array_replace_recursive($app->config, ['import_dir' => $import, 'backup_dir' => $backups]);
    $app2 = new App($cfg);
    (fn () => $this->db = $app->db())->call($app2);
    zoho_map($app2, $cookies, $csrf);
    return [$app2, $cookies, $csrf, $import, $backups];
}

/** Save the proposed mapping for the files that are there (what «Zuordnung speichern» does). */
function zoho_map(App $app, array $cookies, string $csrf): void
{
    $st = admin_call($app, $cookies, 'GET', '/admin/import/zoho')->body;
    foreach (['contacts', 'deals'] as $type) {
        if ($st[$type]) {
            same(200, admin_call($app, $cookies, 'PUT', '/admin/import/zoho/mapping', ['type' => $type, 'mapping' => $st[$type]['mapping']], $csrf)->status, "map $type");
        }
    }
}

test('product texts → kind, title, dates, waitlist', function () {
    same(['camp', 'Land der Gefühle', '2026-07-13', '2026-07-16', false], array_values(array_slice(ZohoImport::product('Land der Gefühle 13.-16.07.26'), 0, 5)));
    same(['camp', 'Mini-Camp Herbst', '2023-10-09', '2023-10-12', false], array_values(array_slice(ZohoImport::product('Mini-Camp Herbst 09.10. - 12.10.23'), 0, 5)));
    same(['camp', 'Land der Gefühle', '2024-10-07', '2024-10-10', false], array_values(array_slice(ZohoImport::product('Land der Gefühle 7.- 10.10.24'), 0, 5)));
    same(['camp', 'Land der Gefühle', '2023-10-09', '2023-10-12', false], array_values(array_slice(ZohoImport::product('Land der Gefühle 9.-12.10.2023'), 0, 5)));
    same(['camp', 'Ich bin wertvoll', '2024-08-24', '2024-08-24', false], array_values(array_slice(ZohoImport::product('Ich bin wertvoll - 24.8.24'), 0, 5)));
    same(['camp', 'Land der Gefühle', '2026-07-13', '2026-07-16', true], array_values(array_slice(ZohoImport::product('WARTELISTE Land der Gefühle 13.-16.07.26'), 0, 5)));
    same(['camp', 'Land der Gefühle', null, null, true], array_values(array_slice(ZohoImport::product('Warteliste - Land der Gefühle'), 0, 5)));
    same(['camp', 'Land der Gefühle 17.-20.07.202', null, null, false], array_values(array_slice(ZohoImport::product('Land der Gefühle 17.-20.07.202'), 0, 5)), 'cut-off year → no date, flagged later');
    same(['group', 'Mittwoch Gr1: 13.30 - 15.00', null, null, true], array_values(array_slice(ZohoImport::product('Warteliste Mittwoch Gr1: 13.30 - 15.00'), 0, 5)));
    same('group', ZohoImport::product('Reitpädagogik')['kind']);
    same(['group', 'Reitpädagogik'], [ZohoImport::product('Web: Reitpädagogik')['kind'], ZohoImport::product('Web: Reitpädagogik')['title']], '«Web: » prefix from Zoho «Typ» removed');
    same('service', ZohoImport::product('Coaching - Erwachsene')['kind']);
    same('camp', ZohoImport::product('Web: Kids Mini Camp (Warteliste)')['kind']);
    same(true, ZohoImport::product('Web: Kids Mini Camp (Warteliste)')['waitlist']);
    same(['Mia', 'Noah'], ZohoImport::childNames('Mia, Noah'));
    same(['Mia', 'Noah'], ZohoImport::childNames('Mia und Noah'));
    same(['Frau', 'Frau', 'Herr', 'Familie', ''], array_map([ZohoImport::class, 'salutation'], ['Frau', 'Ms.', 'Herr', 'Familie', '-None-']));
});

test('import status needs a login; shows the files', function () {
    [$app, $cookies] = zoho_ready();
    same(401, call($app, 'GET', '/admin/import/zoho')->status);
    $s = admin_call($app, $cookies, 'GET', '/admin/import/zoho')->body;
    same(['Kontakte_2026_12_06.csv', 'Abschluesse_2026_12_06.csv'], [$s['contacts']['name'], $s['deals']['name']]);
    same(0, $s['imported']['contacts']);
});

test('dry run reports everything and changes nothing', function () {
    [$app, $cookies, $csrf] = zoho_ready();
    $count = fn () => [(int) $app->db()->value('SELECT COUNT(*) FROM contacts'), (int) $app->db()->value('SELECT COUNT(*) FROM bookings'), (int) $app->db()->value('SELECT COUNT(*) FROM offers')];
    $before = $count();
    $r = admin_call($app, $cookies, 'POST', '/admin/import/zoho', ['mode' => 'dry'], $csrf);
    same(200, $r->status, json_encode($r->body));
    $rep = $r->body;
    same(true, $rep['dryRun']);
    same(['contacts' => 8, 'deals' => 5], $rep['rows']);
    same(['new' => 6, 'merged' => 1, 'alreadyImported' => 0, 'skipped' => 1], $rep['contacts'], 'beta twice → merged; no e-mail → skipped');
    same(4, $rep['children'], 'Lia, Ben, Mo, Ella');
    same(2, $rep['optedOut'], 'Kündigungsoption + unsubscribe link');
    same(4, $rep['bookings']['fromDeals'], 'deal without contact left out');
    same(2, $rep['bookings']['fromProductField'], 'Anna (Fax) + Wanda (Fax); Paula = Product Name');
    same(['ldg-2026-10'], $rep['offers']['linked'], 'Anna\'s camp is the camps.json camp of the same start date');
    same(2, $rep['bookings']['waitlist']);
    $checks = array_column($rep['check'], 'what');
    check(in_array('Abschluss ohne Kontakt – nicht importiert', $checks, true));
    check(in_array('Kontakt ohne gültige E-Mail – nicht importiert', $checks, true));
    check(in_array('Produkt unbekannt («Product Name» aus dem alten Formular) – keine Buchung angelegt', $checks, true));
    check(in_array('Camp ohne lesbares Datum (bitte prüfen)', $checks, true), 'Mini-Camp Frühling');
    same($before, $count(), 'nothing stored');
    check(is_file(glob(sys_get_temp_dir() . '/hm-zoho-*/Kontakte_2026_12_06.csv')[0] ?? ''), 'files stay after a dry run');
});

test('real import: contacts, children, notes, opt-outs, bookings with statuses; files deleted; second run adds nothing', function () {
    [$app, $cookies, $csrf, $import] = zoho_ready();
    $r = admin_call($app, $cookies, 'POST', '/admin/import/zoho', ['mode' => 'run'], $csrf);
    same(200, $r->status, json_encode($r->body));
    same(true, $r->body['filesDeleted']);
    same([], glob("$import/*.csv"));
    $db = $app->db();
    $anna = $db->one("SELECT * FROM contacts WHERE email = 'anna@example.ch'");
    same(['Frau', 'Anna', 'Winterthur', 'zcrm_1', 'zoho:Web: Kids Mini Camp', '2026-05-01T10:00:00Z'], [$anna['salutation'], $anna['first_name'], $anna['city'], $anna['zoho_id'], $anna['source'], $anna['created_at']]);
    same(['Ben', 'Lia'], array_column($db->all('SELECT name FROM children WHERE contact_id = ? ORDER BY name', [$anna['id']]), 'name'));
    same('Aus Zoho: Lieber vormittags', $db->value('SELECT text FROM notes WHERE contact_id = ?', [$anna['id']]));
    $ab = $db->one('SELECT b.*, o.slug FROM bookings b JOIN offers o ON o.id = b.offer_id WHERE b.contact_id = ?', [$anna['id']]);
    same(['camp', 'ldg-2026-10', 'abgeschlossen', 0], [$ab['kind'], $ab['slug'], $ab['status'], (int) $ab['waitlist']]);
    same(2, (int) $db->value('SELECT COUNT(*) FROM booking_children WHERE booking_id = ?', [$ab['id']]), 'children linked to the camp booking');
    // merged contact: first values kept, empty ones filled
    $beta = $db->one("SELECT * FROM contacts WHERE email = 'beta@example.ch'");
    same(['Test', 'Frau', 'Seuzach'], [$beta['last_name'], $beta['salutation'], $beta['city']]);
    $bb = $db->all("SELECT b.kind, b.status, b.amount_rp, b.message, o.title, o.status AS ostatus, o.date_from FROM bookings b LEFT JOIN offers o ON o.id = b.offer_id WHERE b.contact_id = ? ORDER BY b.id", [$beta['id']]);
    same(['camp', 'abgeschlossen', 27000, 'Kommt mit Freundin', 'Mini-Camp Herbst', 'closed', '2023-10-09'],
        [$bb[0]['kind'], $bb[0]['status'], (int) $bb[0]['amount_rp'], $bb[0]['message'], $bb[0]['title'], $bb[0]['ostatus'], $bb[0]['date_from']]);
    same(['group', 'abgeschlossen'], [$bb[1]['kind'], $bb[1]['status']], 'old lead → finished, not «Neu» in the inbox');
    same('abgesagt', $db->value("SELECT b.status FROM bookings b JOIN contacts c ON c.id = b.contact_id WHERE c.email = 'carl@example.ch'"));
    same('{"product":"Coaching Erwachsene"}', $db->value("SELECT b.details FROM bookings b JOIN contacts c ON c.id = b.contact_id WHERE c.email = 'carl@example.ch'"));
    same(1, (int) $db->value("SELECT b.waitlist FROM bookings b JOIN contacts c ON c.id = b.contact_id WHERE c.email = 'wanda@example.ch'"));
    same(['carl@example.ch', 'uli@example.ch'], array_column($db->all("SELECT c.email FROM consents s JOIN contacts c ON c.id = s.contact_id WHERE s.type = 'newsletter' AND s.withdrawn_at IS NOT NULL ORDER BY c.email"), 'email'));
    same(0, (int) $db->value('SELECT COUNT(*) FROM mail_outbox WHERE booking_id IN (SELECT id FROM bookings WHERE source = ?)', ['zoho']), 'no mails for imported bookings');
    same(0, (int) $db->value("SELECT COUNT(*) FROM offers WHERE slug LIKE 'zoho-%' AND status <> 'closed'"), 'imported offers never public');
    // second run with the same files: nothing new
    foreach (glob(dirname(__DIR__) . '/fixtures/zoho/*.csv') as $f) {
        copy($f, $import . '/' . basename($f));
    }
    $before = [(int) $db->value('SELECT COUNT(*) FROM contacts'), (int) $db->value('SELECT COUNT(*) FROM bookings'), (int) $db->value('SELECT COUNT(*) FROM children'), (int) $db->value('SELECT COUNT(*) FROM offers')];
    $again = admin_call($app, $cookies, 'POST', '/admin/import/zoho', ['mode' => 'run'], $csrf)->body;
    same(6, $again['contacts']['alreadyImported']);
    same(1, $again['contacts']['merged'], 'the duplicate e-mail is merged again – only empty fields, nothing doubled');
    same(6, $again['bookings']['alreadyImported']);
    same($before, [(int) $db->value('SELECT COUNT(*) FROM contacts'), (int) $db->value('SELECT COUNT(*) FROM bookings'), (int) $db->value('SELECT COUNT(*) FROM children'), (int) $db->value('SELECT COUNT(*) FROM offers')]);
    same(2, (int) $db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'zoho.import'"));
});

test('real import needs a recent backup; missing file and wrong columns give clear messages', function () {
    [$app, $cookies, $csrf, $import] = zoho_ready(false);
    $r = admin_call($app, $cookies, 'POST', '/admin/import/zoho', ['mode' => 'run'], $csrf);
    same(409, $r->status);
    check(str_contains($r->body['error'], 'Backup'));
    same(200, admin_call($app, $cookies, 'POST', '/admin/import/zoho', ['mode' => 'dry'], $csrf)->status, 'a dry run is always fine');
    // a different contacts file: the saved mapping no longer fits → map again before the dry run
    file_put_contents("$import/Kontakte_2026_12_06.csv", "Name;Mail\nA;b@example.ch\n");
    $st = admin_call($app, $cookies, 'GET', '/admin/import/zoho')->body['contacts'];
    same([false, ['Name', 'Mail']], [$st['mappingSaved'], array_column($st['columns'], 'name')]);
    same(409, admin_call($app, $cookies, 'POST', '/admin/import/zoho', ['mode' => 'dry'], $csrf)->status);
    array_map('unlink', glob("$import/*.csv"));
    same(409, admin_call($app, $cookies, 'POST', '/admin/import/zoho', ['mode' => 'dry'], $csrf)->status, 'no contacts file');
});

test('upload the CSV files directly in the CRM (only real Zoho exports, replaces older uploads)', function () {
    [$app, $cookies, $csrf, $import] = zoho_ready();
    array_map('unlink', glob("$import/*.csv"));
    $up = fn (string $type, string $csv, ?string $token = null) => $app->handle(new Request('POST', '/admin/import/zoho/upload', ['type' => $type], [],
        ['x-csrf-token' => $token ?? $csrf, 'content-type' => 'text/csv'], '203.0.113.7', $cookies, $csv));
    $contacts = (string) file_get_contents(dirname(__DIR__) . '/fixtures/zoho/Kontakte_2026_12_06.csv');
    $deals = (string) file_get_contents(dirname(__DIR__) . '/fixtures/zoho/Abschluesse_2026_12_06.csv');
    same(403, $up('contacts', $contacts, 'falsch')->status, 'CSRF');
    same(409, $up('deals', $deals)->status, 'contacts first, then deals');
    same(400, $up('contacts', "nur eine Zeile ohne Trennzeichen")->status, 'not a CSV');
    same(400, $up('bilder', $contacts)->status);
    same(400, $up('contacts', '')->status);
    $r = $up('contacts', $contacts);
    same(200, $r->status, json_encode($r->body));
    same('Kontakte_upload.csv', $r->body['contacts']['name']);
    same('0600', substr(sprintf('%o', fileperms("$import/Kontakte_upload.csv")), -4));
    same(200, $up('deals', $deals)->status);
    file_put_contents("$import/Kontakte_alt.csv", $contacts);
    same(200, $up('contacts', $contacts)->status);
    same(['Abschluesse_upload.csv', 'Kontakte_upload.csv'], array_map('basename', glob("$import/*.csv")), 'older contacts file replaced');
    zoho_map($app, $cookies, $csrf);
    same(6, admin_call($app, $cookies, 'POST', '/admin/import/zoho', ['mode' => 'dry'], $csrf)->body['contacts']['new']);
    same(200, admin_call($app, $cookies, 'DELETE', '/admin/import/zoho/files', [], $csrf)->status);
    same([], glob("$import/*.csv"));
});

test('mapping: columns with examples and a proposal; own column names work; required fields enforced', function () {
    [$app, $cookies, $csrf, $import] = zoho_ready();
    $st = admin_call($app, $cookies, 'GET', '/admin/import/zoho')->body;
    same(true, $st['contacts']['mappingSaved']);
    same(['Fax', 'Twitter'], [$st['contacts']['mapping']['Fax'], $st['contacts']['mapping']['Twitter']], 'Manuela\'s fields proposed');
    $fax = array_values(array_filter($st['contacts']['columns'], fn ($c) => $c['name'] === 'Fax'))[0];
    same(3, $fax['filled']);
    same(2, count($fax['examples']));
    check(in_array(['field' => 'Fax', 'label' => 'Produkt / Camp (bei euch im Feld «Fax»)', 'required' => false], $st['fields']['contacts'], true));
    // a file with other column names (e.g. an older export): map by hand
    $rows = ZohoImport::csv("$import/Kontakte_2026_12_06.csv");
    $fh = fopen("$import/Kontakte_2026_12_06.csv", 'w');
    fputcsv($fh, ['ID', 'Mail', 'Vor', 'Nach', 'Produkt'], ',', '"', '');
    foreach ($rows as $r) {
        fputcsv($fh, [$r['Eintrag-ID'], $r['E-Mail'], $r['Vorname'], $r['Nachname'], $r['Fax']], ',', '"', '');
    }
    fclose($fh);
    array_map('unlink', glob("$import/Abschl*.csv"));
    $st = admin_call($app, $cookies, 'GET', '/admin/import/zoho')->body['contacts'];
    same(false, $st['mappingSaved']);
    same('', $st['mapping']['E-Mail'], 'no proposal for unknown names');
    $map = ['Eintrag-ID' => 'ID', 'E-Mail' => 'Mail', 'Vorname' => 'Vor', 'Nachname' => 'Nach', 'Fax' => 'Produkt'];
    same(400, admin_call($app, $cookies, 'PUT', '/admin/import/zoho/mapping', ['type' => 'contacts', 'mapping' => ['E-Mail' => 'Mail']], $csrf)->status, 'required fields');
    same(400, admin_call($app, $cookies, 'PUT', '/admin/import/zoho/mapping', ['type' => 'contacts', 'mapping' => ['Gibts' => 'x'] + $map + ['Twitter' => 'Gibt es nicht']], $csrf)->status, 'unknown column');
    same(200, admin_call($app, $cookies, 'PUT', '/admin/import/zoho/mapping', ['type' => 'contacts', 'mapping' => $map], $csrf)->status);
    $r = admin_call($app, $cookies, 'POST', '/admin/import/zoho', ['mode' => 'dry'], $csrf)->body;
    same(['new' => 6, 'merged' => 1, 'alreadyImported' => 0, 'skipped' => 1], $r['contacts']);
    same(2, $r['bookings']['fromProductField'], 'products came through the mapped «Produkt» column');
    same(0, $r['children'], 'children column not mapped → none');
});

test('«Interesse nächstes Camp» → Camp-Interesse (Warteliste) with the children and their ages, no fake camp', function () {
    same(['interest', null], [ZohoImport::product('Interesse nächstes Camp')['kind'], ZohoImport::product('Interesse nächstes Camp')['from']]);
    same(['mia' => 9, 'noah' => 6], ZohoImport::childAges("Quelle: web:kids-camp\nKind 1: Mia , 9 Jahre\nKind 2: Noah, 6 Jahre"));
    [$app, $cookies, $csrf, $import] = zoho_ready();
    foreach (glob($import . '/*.csv') as $f) {
        unlink($f);
    }
    $h = ['Eintrag-ID', 'Vorname', 'Nachname', 'E-Mail', 'Mobil', 'Fax', 'Twitter', 'Beschreibung', 'Lead-Quelle', 'Zeitpunkt der Erstellung'];
    $f = fopen($import . '/Kontakte_leads.csv', 'w');
    fputcsv($f, $h, ',', '"', '');
    fputcsv($f, ['zcrm_900', 'Lea', 'Muster', 'lea.muster@example.ch', '0790000000', 'Interesse nächstes Camp', 'Mia, Noah', "Quelle: web:kids-camp\nKind 1: Mia , 9 Jahre\nKind 2: Noah, 6 Jahre", 'Web: Kids Mini Camp', '2027-02-20 08:00:00'], ',', '"', '');
    fclose($f);
    zoho_map($app, $cookies, $csrf);
    $offers = (int) $app->db()->value('SELECT COUNT(*) FROM offers');
    same(200, admin_call($app, $cookies, 'POST', '/admin/import/zoho', ['mode' => 'run'], $csrf)->status);
    $b = $app->db()->one("SELECT * FROM bookings WHERE zoho_id = 'fax:zcrm_900'");
    same(['interest', 'neu', null], [$b['kind'], $b['status'], $b['offer_id']]);
    same($offers, (int) $app->db()->value('SELECT COUNT(*) FROM offers'), 'no offer created');
    same([['Mia', 9], ['Noah', 6]], array_map(fn ($r) => [$r['name'], (int) $r['age']], $app->db()->all('SELECT c.name, bc.age_at_booking AS age FROM booking_children bc JOIN children c ON c.id = bc.child_id WHERE bc.booking_id = ? ORDER BY c.name', [$b['id']])));
});
