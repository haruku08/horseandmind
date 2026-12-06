<?php
declare(strict_types=1);

// Local development server – not deployed.
//   php -S 127.0.0.1:8081 api/dev-router.php
// Uses $HM_CONFIG or api/app/config.local.php if present, otherwise a SQLite file in api/var/ (migrated + camps synced on start).
require __DIR__ . '/app/bootstrap.php';

$local = HM_APP . '/config.local.php';
$config = getenv('HM_CONFIG') ? hm_config() : (is_file($local) ? require $local : [
    'db' => ['dsn' => 'sqlite:' . __DIR__ . '/var/dev.sqlite'],
    'camps_json' => dirname(__DIR__) . '/src/data/camps.json',
    'log_file' => __DIR__ . '/var/api.log',
    // local mails land as .eml files in api/var/mail/
    'mail' => ['from' => ['email' => 'test@example.ch', 'name' => 'Horse & Mind (dev)'], 'alerts' => ['alerts@example.ch'], 'transport' => 'file', 'file_dir' => __DIR__ . '/var/mail'],
]);
$app = new App($config);
$app->migrate();
$camps = json_decode((string) file_get_contents($config['camps_json']), true)['camps'] ?? [];
(new Offers($app->db()))->syncCamps($camps);

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (!str_starts_with($path, '/api/')) {
    http_response_code(404);
    echo 'Only /api/* is served here.';
    return;
}
// Setup page files (on the server Apache serves them as static files)
if (preg_match('#^/api/(setup\.html|setup\.js|qrcode\.js)$#', $path, $m)) {
    header('Content-Type: ' . (str_ends_with($m[1], '.html') ? 'text/html' : 'text/javascript') . '; charset=utf-8');
    readfile(__DIR__ . '/public/' . $m[1]);
    return;
}
// The built site may run on another port during development.
header('Access-Control-Allow-Origin: ' . ($_SERVER['HTTP_ORIGIN'] ?? '*'));
header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
header('Access-Control-Allow-Methods: GET, POST, PATCH, PUT, OPTIONS');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    return;
}
$app->handleHttp();
