<?php
declare(strict_types=1);

// Nightly encrypted backup (cPanel cron, e.g. 03:17):
//   17 3 * * *  /usr/local/bin/php /data/horseand/app/jobs/backup.php > /dev/null
// Writes to config backup_dir, keeps 30 days (at least the newest 7). Prints errors to stderr only,
// so cron emails nothing on success and the error on failure.
require dirname(__DIR__) . '/bootstrap.php';

try {
    $app = new App(hm_config());
    $dir = (string) ($app->config['backup_dir'] ?? '');
    if ($dir === '') {
        throw new RuntimeException('backup_dir missing in config.php');
    }
    $backup = new Backup($app->db(), new Crypto($app->config['secret_key']));
    $file = $backup->create($dir);
    $backup->read($file); // verify it decrypts before trusting it
    $deleted = $backup->prune($dir);
    $app->log('info', 'backup ' . basename($file) . ' (' . filesize($file) . ' bytes)' . ($deleted ? ', pruned ' . count($deleted) : ''));
    echo basename($file), "\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Horse & Mind Backup FEHLGESCHLAGEN: ' . $e->getMessage() . "\n");
    exit(1);
}
