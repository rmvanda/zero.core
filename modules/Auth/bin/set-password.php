<?php
/**
 * Create or update an account that can use the username/password sign-in
 * (POST /auth/password, on when the site sets AUTH_PASSWORD_LOGIN=1).
 *
 * Meant for demo and test accounts. A new account is created verified, since
 * nobody will click an email link for it. An existing account (matched by
 * email) keeps its name and grants, and gets the username/password added.
 *
 * Usage:
 *   php core/modules/Auth/bin/set-password.php --email=a@example.com --username=admin \
 *       --password=secret [--name="Demo Admin"] [--grant=allow.admin ...] [--revoke=allow.x ...]
 *   php core/modules/Auth/bin/set-password.php --email=a@example.com --forget
 *
 * --grant and --revoke take capability keys and may be repeated.
 * --forget removes the username/password; the account itself stays.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// this file is {site}/core/modules/Auth/bin/: the site root is four levels up
require __DIR__ . '/../../../autoload.php';

use Zero\Core\Access\User;
use Zero\Core\Module\Auth\Model\Credential;

$opts = getopt('', ['email:', 'username:', 'password:', 'name:', 'grant:', 'revoke:', 'forget', 'help']);

if (isset($opts['help']) || empty($opts['email'])) {
    fwrite(STDERR, "Usage: set-password.php --email=ADDR --username=NAME --password=PASS [--name=NAME] [--grant=KEY ...] [--revoke=KEY ...]\n"
                 . "       set-password.php --email=ADDR --forget\n");
    exit(isset($opts['help']) ? 0 : 1);
}

$root = dirname(__DIR__, 4);
$ini  = parse_ini_file($root . '/app/config/database.ini', false, INI_SCANNER_RAW);

Zero\Core\Database::init([
    'host' => $ini['HOST'],
    'name' => $ini['NAME'],
    'user' => $ini['USER'],
    'pass' => $ini['PASS'],
]);

$email = User::normalizeEmail($opts['email']);
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Not a valid email address: {$opts['email']}\n");
    exit(1);
}

$user = User::findByEmail($email);

if (isset($opts['forget'])) {
    if ($user) {
        Credential::forget((int) $user->id);
        echo "Removed the password for {$email}.\n";
    } else {
        echo "No account for {$email}.\n";
    }
    exit(0);
}

$username = trim((string) ($opts['username'] ?? ''));
$password = (string) ($opts['password'] ?? '');
if ($username === '' || $password === '') {
    fwrite(STDERR, "--username and --password are required.\n");
    exit(1);
}

if (!$user) {
    $user = User::create([
        'name'     => (string) ($opts['name'] ?? $username),
        'email'    => $email,
        'verified' => 1,
        'pic'      => null,
    ]);
    echo "Created account #{$user->id} for {$email}.\n";
} else {
    if (isset($opts['name'])) {
        $user->name = (string) $opts['name'];
    }
    // A password account has no email round trip, so it must be usable as is.
    $user->verified = 1;
    $user->save();
    $user = User::find((int) $user->id);
    echo "Updated account #{$user->id} ({$email}).\n";
}

Credential::write((int) $user->id, $username, $password);
echo "  username: {$username}\n";

foreach ((array) ($opts['grant'] ?? []) as $key) {
    echo $user->grant($key) ? "  granted {$key}\n" : "  could not grant {$key}\n";
}
foreach ((array) ($opts['revoke'] ?? []) as $key) {
    echo $user->revoke($key) ? "  revoked {$key}\n" : "  could not revoke {$key}\n";
}
