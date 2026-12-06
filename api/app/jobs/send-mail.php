<?php
declare(strict_types=1);

// Retries emails that could not be sent right after a booking, and empties the content of
// mails older than 90 days. cPanel cron, every 10 minutes:
//   */10 * * * *  /usr/local/bin/php /data/horseand/app/jobs/send-mail.php > /dev/null
// Prints only errors (to stderr), so cron mails nothing while all is well.
require dirname(__DIR__) . '/bootstrap.php';

try {
    $app = new App(hm_config());
    $outbox = $app->outbox();
    [$sent, $failed] = $outbox->send();
    $purged = $outbox->purge();
    if ($sent || $failed || $purged) {
        $app->log('info', "send-mail: sent $sent, failed $failed, purged $purged");
    }
    $given = (int) $app->db()->value("SELECT COUNT(*) FROM mail_outbox WHERE status = 'failed' AND updated_at >= ?", [gmdate('Y-m-d\TH:i:s\Z', time() - 600)]);
    if ($given > 0) {
        fwrite(STDERR, "Horse & Mind: $given E-Mail(s) konnten nach mehreren Versuchen nicht gesendet werden – siehe app/var/api.log und CRM.\n");
        exit(1);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Horse & Mind E-Mail-Versand FEHLGESCHLAGEN: ' . $e->getMessage() . "\n");
    exit(1);
}
