<?php
declare(strict_types=1);

/**
 * Builds a clean upload package for cPanel / shared hosting.
 *   php scripts/build_cpanel_zip.php [output.zip]
 *
 * The zip contains ONLY the PHP app, at the top level (extract it straight into the domain's document root):
 * no local .env, no Next.js, node_modules, .git or local data. It adds a fresh production .env with newly
 * generated APP_SECRET and INSTALL_KEY and empty database/admin fields for you to fill in on the server.
 */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
// --update : package for a server that is ALREADY set up — no .env, no install.php or reset-admin.php,
//            so extracting it over the live site keeps the live settings and database untouched.
$update = in_array('--update', $argv, true);
$args = array_values(array_filter(array_slice($argv, 1), fn($a) => $a !== '--update'));
$root = dirname(__DIR__);
$out = $args[0] ?? $root . '/../deploy/' . ($update ? 'herhealth-update.zip' : 'herhealth-cpanel.zip');
@mkdir(dirname($out), 0775, true);
if (is_file($out)) unlink($out);

$skipDirs = ['.git', 'node_modules', 'storage/backups'];
$skipFiles = ['.env', 'storage/install.lock'];
if ($update) array_push($skipFiles, 'public/install.php', 'public/reset-admin.php', 'storage/evidence/.gitkeep', 'public/uploads/audio/.gitkeep');
$zip = new ZipArchive();
if ($zip->open($out, ZipArchive::CREATE) !== true) exit("Cannot create $out\n");
$count = 0;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
foreach ($it as $f) {
    $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
    foreach ($skipDirs as $d) if ($rel === $d || str_starts_with($rel, $d . '/')) continue 2;
    if (in_array($rel, $skipFiles, true)) continue;
    if (str_starts_with($rel, 'public/uploads/audio/') && basename($rel) !== '.gitkeep') continue;   // no local recordings
    if (str_starts_with($rel, 'storage/evidence/') && basename($rel) !== '.gitkeep') continue;      // fresh evidence per server
    if ($f->isDir()) { $zip->addEmptyDir($rel); continue; }
    $zip->addFile($f->getPathname(), $rel);
    $count++;
}

$secret = bin2hex(random_bytes(32));
$installKey = bin2hex(random_bytes(12));
$env = <<<ENV
# HerHealth Liberia — server settings. Fill in the blanks in cPanel → File Manager → Edit.
APP_ENV=production
APP_DEBUG=0
APP_SECRET=$secret
# Leave empty when the app is at the top of the (sub)domain, e.g. https://herhealth.example.com/
APP_BASE_PATH=

# cPanel → MySQL Databases: create a database and a user, add the user to the database with ALL PRIVILEGES.
# cPanel adds your account prefix, e.g. DB_NAME=skilbcqb_herhealth and DB_USER=skilbcqb_hhuser
DB_HOST=localhost
DB_PORT=3306
DB_NAME=
DB_USER=
DB_PASS=

# First admin account, created once by install.php. You must change the password at first sign-in.
ADMIN_EMAIL=
ADMIN_INITIAL_PASSWORD=

# One-time setup key for https://your-domain/install.php. Delete this line after setup.
INSTALL_KEY=$installKey

# Provider-independent AI layer: none | anthropic | openai
AI_PROVIDER=none
AI_API_KEY=
AI_MODEL=

# Trusted-sites web answers (optional). Uses the Anthropic web-search tool. Switch off in Settings for the UNICEF demo.
WEB_SEARCH_API_KEY=
WEB_SEARCH_MODEL=claude-opus-5-5

ENV;
if (!$update) {
    $zip->addFromString('.env', $env);
    $zip->setExternalAttributesName('.env', ZipArchive::OPSYS_UNIX, 0600 << 16);
    $count++;
}
$zip->close();
printf("Built %s (%s package, %d files, %s KB)\n", realpath($out), $update ? 'UPDATE — keeps the server .env and database' : 'NEW INSTALL',
    $count, number_format(filesize($out) / 1024));
