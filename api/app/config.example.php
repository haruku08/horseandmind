<?php
// Copy to config.php ON THE SERVER ONLY (/data/horseand/app/config.php) and fill in.
// Never commit config.php – the repository is public. The deploy never uploads or overwrites it.
return [
    'db' => [
        'dsn' => 'mysql:host=localhost;dbname=horseand_crm;charset=utf8mb4',
        'user' => 'horseand_crmapp',
        'password' => 'CHANGE-ME',
    ],
    // 32 random bytes, base64: php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
    // Encrypts the 2FA secrets and backups. Keep a copy in the password manager – without it backups can't be restored.
    'secret_key' => 'CHANGE-ME',
    // Random string (e.g. 32+ characters) – IP addresses are only stored as salted hashes.
    'ip_salt' => 'CHANGE-ME',
    // Same value as the GitHub secret DEPLOY_TOKEN (48+ random characters): lets the deploy run migrations.
    'deploy_token' => 'CHANGE-ME',
    // Encrypted nightly backups (jobs/backup.php), outside the web root
    'backup_dir' => dirname(__DIR__) . '/backups',
    // camps.json as uploaded by the deploy (source: src/data/camps.json)
    'camps_json' => __DIR__ . '/data/camps.json',
    'log_file' => __DIR__ . '/var/api.log',
    // Emails (notifications): sent by the server's own mail (PHP mail()), no mailbox password needed.
    // Without 'from' mails are queued but not sent. Addresses only here, never in the repository.
    'mail' => [
        'from' => ['email' => 'CHANGE-ME@horseandmind.ch', 'name' => 'Manuela Pattynama · Horse & Mind'],
        'alerts' => ['CHANGE-ME@horseandmind.ch'],   // staff alerts on every booking
        'transport' => 'mail',                        // 'mail' (server) | 'file' (dev: .eml files in var/mail)
        // Rundmails from their own mailbox (create it in cPanel first). If the host ever blocks it,
        // booking confirmations and Manuela's own mail keep working. Replies still go to 'from'.
        // 'bulk_from' => ['email' => 'CHANGE-ME@horseandmind.ch'],
        // 'bulk_per_hour' => 100,                    // Rundmails: at most this many per hour (default 100, ask unaxus for their limit)
    ],
    'site_url' => 'https://horseandmind.ch',
    // ONLY while setting up admin accounts without shell access: opens /api/setup.html.
    // 32+ random characters (openssl rand -hex 24). Delete this line when all admins are set up.
    // 'setup_code' => 'CHANGE-ME',
];
