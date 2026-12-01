<?php
declare(strict_types=1);

// Restore an encrypted backup into the database of the current config (HM_CONFIG or config.php).
//   php bin/restore.php <backup.json.gz.enc> --check     only decrypt and show counts (changes nothing)
//   php bin/restore.php <backup.json.gz.enc> --yes       REPLACE all data with the backup
// Test restores: point HM_CONFIG at a config with a separate test database (e.g. horseand_restoretest
// or a local SQLite file) – never test on the live database.
require dirname(__DIR__) . '/bootstrap.php';

$file = $argv[1] ?? '';
$mode = $argv[2] ?? '--check';
if (!is_file($file) || !in_array($mode, ['--check', '--yes'], true)) {
    fwrite(STDERR, "Usage: php bin/restore.php <backup-file> --check|--yes\n");
    exit(1);
}
$app = new App(hm_config());
$app->migrate();
$backup = new Backup($app->db(), new Crypto($app->config['secret_key']));
try {
    $data = $backup->read($file);
    echo "Backup vom {$data['created_at']} (Schema " . end($data['migrations']) . ")\n";
    foreach ($data['tables'] as $t => $rows) {
        printf("  %-18s %d\n", $t, count($rows));
    }
    if ($mode === '--yes') {
        $backup->restore($file);
        (new Audit($app->db()))->log(null, 'backup.restore', 'system', basename($file), null, null);
        echo "Wiederhergestellt.\n";
    } else {
        echo "Nur geprüft – nichts geändert (mit --yes wiederherstellen).\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Fehler: ' . $e->getMessage() . "\n");
    exit(1);
}
