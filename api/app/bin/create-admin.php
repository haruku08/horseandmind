<?php
declare(strict_types=1);

// Create an admin account on the server (once per person).
//   php bin/create-admin.php <email> "<Name>"
// Asks for the password (hidden). Prints the 2FA setup link + 10 recovery codes ONCE –
// scan/save them right away, then clear the terminal. Never run this from a cron job (the output would be emailed).
require dirname(__DIR__) . '/bootstrap.php';

[$email, $name] = [$argv[1] ?? '', $argv[2] ?? ''];
if ($email === '') {
    fwrite(STDERR, "Usage: php bin/create-admin.php <email> \"<Name>\"\n");
    exit(1);
}

function prompt_hidden(string $label): string
{
    fwrite(STDOUT, $label);
    $tty = stream_isatty(STDIN);
    if ($tty) {
        shell_exec('stty -echo');
    }
    $value = rtrim((string) fgets(STDIN), "\r\n");
    if ($tty) {
        shell_exec('stty echo');
        fwrite(STDOUT, "\n");
    }
    return $value;
}

$app = new App(hm_config());
$users = new Users($app->db(), new Crypto($app->config['secret_key']));
$password = prompt_hidden('Passwort (mind. ' . Users::MIN_PASSWORD . ' Zeichen): ');
if ($password !== prompt_hidden('Passwort wiederholen: ')) {
    fwrite(STDERR, "Die Passwörter stimmen nicht überein.\n");
    exit(1);
}
try {
    $id = $users->create($email, $name, $password);
} catch (HttpError | InvalidArgumentException $e) {
    fwrite(STDERR, 'Fehler: ' . $e->getMessage() . "\n");
    exit(1);
}
$enrol = $users->enrol($id);
(new Audit($app->db()))->log(null, 'user.create', 'user', (string) $id, null, ['email' => mb_strtolower($email)]);

echo "\nKonto angelegt für $email.\n\n";
echo "1) Authenticator-App: neuen Eintrag hinzufügen → «Schlüssel eingeben»:\n   Konto: Horse & Mind ($email)\n   Schlüssel: " . chunk_split($enrol['secret'], 4, ' ') . "\n";
echo "   (oder diesen Link als QR-Code: {$enrol['uri']})\n\n";
echo "2) Wiederherstellungscodes – ausdrucken oder im Passwort-Manager speichern, je einmal gültig:\n";
foreach ($enrol['codes'] as $c) {
    echo "   $c\n";
}
echo "\nDanach das Terminal leeren (clear).\n";
