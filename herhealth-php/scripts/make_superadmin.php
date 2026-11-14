<?php
declare(strict_types=1);

/**
 * Prepares a new super-admin login to ship inside an update package.
 *   php scripts/make_superadmin.php <email> <path/to/login-details.txt> [days-valid=7]
 *
 * Writes storage/admin-credentials.php (e-mail + password HASH only) and writes the readable e-mail and
 * generated password to the .txt file you name (keep it on your PC; never upload it). On the server the
 * account is created/updated the first time /admin/login is opened, and the credentials file deletes itself.
 */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
[$_, $email, $txt] = $argv + [null, null, null];
$days = max(1, (int) ($argv[3] ?? 7));
if (!filter_var((string) $email, FILTER_VALIDATE_EMAIL) || !$txt) exit("Usage: php scripts/make_superadmin.php <email> <login-details.txt> [days]\n");

// Readable password: 4 groups of 4 from an unambiguous alphabet, with a digit guaranteed (passes the 12+ letters+numbers rule).
$alpha = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
do {
    $groups = [];
    for ($g = 0; $g < 4; $g++) { $s = ''; for ($i = 0; $i < 4; $i++) $s .= $alpha[random_int(0, strlen($alpha) - 1)]; $groups[] = $s; }
    $password = implode('-', $groups);
} while (!preg_match('/\d/', $password) || !preg_match('/[A-Za-z]/', $password));

$expires = time() + $days * 86400;
$php = "<?php\n// One-time super-admin provisioning (applied and deleted on first visit to /admin/login).\nreturn " . var_export([
    'email' => strtolower($email), 'name' => 'Super Administrator',
    'hash' => password_hash($password, PASSWORD_DEFAULT), 'expires' => $expires,
], true) . ";\n";
$file = dirname(__DIR__) . '/storage/admin-credentials.php';
file_put_contents($file, $php);
file_put_contents($txt, "HerHealth Liberia — super-admin login\r\n\r\nE-mail:   " . strtolower($email) . "\r\nPassword: $password\r\n\r\n"
    . "Sign in at https://herhealth.skillbridgeliberia.com/admin/login after uploading the update package.\r\n"
    . 'The login must be activated before ' . date('j M Y H:i', $expires) . " by opening the sign-in page once.\r\n"
    . "Keep this file private. Delete it after you have saved the password somewhere safe.\r\n");
echo "Wrote storage/admin-credentials.php (hash only, valid until " . date('j M Y H:i', $expires) . ")\n";
echo "Login details written to $txt\n";
