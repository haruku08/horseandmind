<?php
declare(strict_types=1);

// Usage: php bin/sync-offers.php [path/to/camps.json]
// Upserts camps by id (slug); never deletes; seats/status of existing offers stay as set in the admin.
if (!defined('HM_APP')) {
    require dirname(__DIR__) . '/bootstrap.php';
}
$app ??= new App(hm_config());
$file = $argv[1] ?? $app->config['camps_json'] ?? '';
if (!is_file($file)) {
    fwrite(STDERR, "camps.json not found: $file\n");
    exit(1);
}
$camps = json_decode((string) file_get_contents($file), true)['camps'] ?? null;
if (!is_array($camps)) {
    fwrite(STDERR, "camps.json has no camps list\n");
    exit(1);
}
$r = (new Offers($app->db()))->syncCamps($camps);
echo "Offers: {$r['created']} created, {$r['updated']} updated.\n";
