<?php
declare(strict_types=1);

// Horse & Mind API – loaded by public_html/api/index.php, bin/*, jobs/* and the tests.
// Lives outside the web root on the server: /data/horseand/app

define('HM_APP', __DIR__);
date_default_timezone_set('UTC');

spl_autoload_register(function (string $class): void {
    $map = ['HttpError' => 'Http', 'Request' => 'Http', 'Response' => 'Http',
        'ZohoImportEndpoint' => 'ZohoImport', 'BexioImportEndpoint' => 'BexioImport', 'MailTransport' => 'Mailer', 'PhpMailTransport' => 'Mailer', 'FileTransport' => 'Mailer', 'ArrayTransport' => 'Mailer'];
    $file = HM_APP . '/src/' . ($map[$class] ?? $class) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

/** Config: HM_CONFIG env var (dev/tests) or config.php next to this file (server). */
function hm_config(): array
{
    $file = getenv('HM_CONFIG') ?: HM_APP . '/config.php';
    if (!is_file($file)) {
        throw new RuntimeException('Config missing: ' . $file);
    }
    return require $file;
}
