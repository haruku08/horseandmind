<?php
declare(strict_types=1);

// The only public PHP file. Everything else lives outside the web root:
// public_html/api/index.php → /data/horseand/app/bootstrap.php
$bootstrap = dirname(__DIR__, 2) . '/app/bootstrap.php';
if (!is_file($bootstrap)) {
    // Site deployed before the API code (or the app folder is missing): answer clean JSON, not a PHP error page.
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo '{"error":"Die Anmeldung ist gerade nicht erreichbar. Bitte schreib uns eine E-Mail an info@horseandmind.ch."}';
    return;
}
require $bootstrap;

try {
    $config = hm_config();
} catch (Throwable $e) {
    error_log('[hm-api] ' . $e->getMessage());
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo '{"error":"Die Anmeldung ist gerade nicht erreichbar. Bitte schreib uns eine E-Mail an info@horseandmind.ch."}';
    return;
}
(new App($config))->handleHttp();
