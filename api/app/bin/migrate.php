<?php
declare(strict_types=1);

// Usage: php bin/migrate.php   – applies pending migrations, then syncs camps.json into offers.
require dirname(__DIR__) . '/bootstrap.php';

$app = new App(hm_config());
$applied = $app->migrate();
echo $applied ? 'Applied: ' . implode(', ', $applied) . "\n" : "Schema up to date.\n";
require __DIR__ . '/sync-offers.php';
