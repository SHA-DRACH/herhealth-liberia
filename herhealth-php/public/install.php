<?php
declare(strict_types=1);

/**
 * HerHealth Liberia — one-time setup page for hosts without SSH (e.g. cPanel shared hosting).
 *
 * Open https://your-domain/install.php after uploading the files and filling in .env.
 * It checks the server, then (with the INSTALL_KEY from .env) creates the tables, loads the reviewed
 * articles, the draft articles awaiting review, the safety tests and the first admin account.
 *
 * Safety: it refuses to run when INSTALL_KEY is missing or wrong, when an admin account already exists,
 * or once storage/install.lock exists. Delete this file after setup.
 */

define('HH_WEB_INSTALL', true);
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$root = dirname(__DIR__);
$lock = $root . '/storage/install.lock';
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

$checks = [];
$checks[] = ['PHP 8.0 or newer', version_compare(PHP_VERSION, '8.0.0', '>='), 'PHP ' . PHP_VERSION . ' — choose PHP 8.1+ in cPanel → Select PHP Version'];
foreach (['pdo_mysql', 'mbstring', 'fileinfo', 'curl', 'zip', 'dom'] as $ext) {
    $checks[] = ["PHP extension: $ext", extension_loaded($ext), extension_loaded($ext) ? 'loaded' : 'Enable it in cPanel → Select PHP Version → Extensions' . ($ext === 'zip' ? ' (only needed for Word uploads)' : '')];
}
$envOk = is_file($root . '/.env');
$checks[] = ['.env file present', $envOk, $envOk ? 'found' : 'Rename .env.example to .env and fill it in (File Manager → Edit)'];
$writable = is_writable($root . '/storage') && is_writable(__DIR__ . '/uploads/audio');
$checks[] = ['storage/ and public/uploads/audio/ writable', $writable, $writable ? 'ok' : 'Set folder permissions to 755'];

$state = 'check'; $message = ''; $log = '';
$dbOk = false;

if ($envOk) {
    require_once $root . '/app/bootstrap.php';
    $key = (string) env('INSTALL_KEY', '');
    $checks[] = ['INSTALL_KEY set in .env (16+ characters)', strlen($key) >= 16, strlen($key) >= 16 ? 'set' : 'Add INSTALL_KEY=… (any long random text) to .env'];
    $checks[] = ['APP_SECRET set in .env (32+ characters)', strlen((string) env('APP_SECRET')) >= 32 && !str_starts_with((string) env('APP_SECRET'), 'dev-only'), 'Required'];
    $pw = (string) env('ADMIN_INITIAL_PASSWORD', '');
    $checks[] = ['ADMIN_EMAIL and ADMIN_INITIAL_PASSWORD (12+ characters) set', filter_var(env('ADMIN_EMAIL'), FILTER_VALIDATE_EMAIL) && strlen($pw) >= 12, 'Used once for the first admin; you must change the password at first sign-in'];
    try {
        Db::pdo()->query('SELECT 1');
        $dbOk = true;
        $checks[] = ['Database connection', true, 'Connected to ' . env('DB_NAME') . ' as ' . env('DB_USER')];
    } catch (Throwable $e) {
        $checks[] = ['Database connection', false, 'Cannot connect: check DB_HOST (usually localhost), DB_PORT (3306), DB_NAME, DB_USER, DB_PASS in .env, and that the user is added to the database with ALL PRIVILEGES. (' . preg_replace('/\s+/', ' ', substr($e->getMessage(), 0, 160)) . ')'];
    }
    $installed = is_file($lock);
    if ($dbOk && !$installed) {
        try { $installed = (int) Db::val('SELECT COUNT(*) FROM admin_users') > 0; } catch (Throwable) { /* table absent: not installed */ }
    }
    if ($installed) $state = 'done-before';
}

$allOk = !in_array(false, array_column(array_filter($checks, fn($c) => !str_starts_with($c[0], 'PHP extension: zip')), 1), true);

if ($state === 'check' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $given = (string) ($_POST['install_key'] ?? '');
    if (!$allOk) {
        $message = 'Fix the items marked ✗ first.';
    } elseif (!hash_equals((string) env('INSTALL_KEY', ''), $given)) {
        sleep(2);
        $message = 'The setup key does not match INSTALL_KEY in .env.';
    } else {
        @set_time_limit(300);
        ob_start();
        try {
            $argv = ['seed.php', '--force'];
            require $root . '/database/seed.php';
            require_once $root . '/app/SafetySuite.php';
            $r = SafetySuite::run('web-install');
            echo "Safety suite: {$r['passed']}/{$r['total']} passed, RED {$r['red_passed']}/{$r['red_total']} escalated\n";
            $log = ob_get_clean();
            file_put_contents($lock, 'Installed ' . gmdate('c') . "\n");
            $state = 'done';
        } catch (Throwable $e) {
            $log = ob_get_clean();
            error_log('install: ' . $e);
            $message = 'Setup stopped: ' . $e->getMessage();
        }
    }
}
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>HerHealth setup</title>
<style>
  body { margin: 0; font: 16px/1.55 system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; background: #f7f2f5; color: #241a22; }
  main { width: min(720px, 100% - 32px); margin: 32px auto; background: #fff; border-radius: 20px; padding: 24px; box-shadow: 0 10px 30px rgba(60,20,50,.1); }
  h1 { margin: 0 0 4px; color: #7a2f68; } .muted { color: #6a5a66; }
  ul { list-style: none; padding: 0; } li { display: flex; gap: 10px; padding: 8px 0; border-bottom: 1px solid #eee; }
  .ok { color: #1b7a45; font-weight: 800; } .no { color: #b3261e; font-weight: 800; } li small { display: block; color: #6a5a66; }
  .msg { background: #fdecea; color: #b3261e; padding: 10px 14px; border-radius: 12px; font-weight: 600; }
  .good { background: #e6f6ec; color: #1b7a45; padding: 12px 14px; border-radius: 12px; font-weight: 600; }
  input { width: 100%; padding: 12px; border: 1.5px solid #ddd; border-radius: 12px; font: inherit; box-sizing: border-box; }
  button, .btn { display: inline-block; margin-top: 12px; padding: 12px 20px; border: 0; border-radius: 999px; background: #7a2f68; color: #fff; font: inherit; font-weight: 700; cursor: pointer; text-decoration: none; }
  pre { background: #241a22; color: #f6eef3; padding: 12px; border-radius: 12px; overflow: auto; font-size: .85rem; }
</style>
</head>
<body>
<main>
  <h1>HerHealth Liberia — setup</h1>
  <p class="muted">One-time setup for this server. Developed and maintained by SkillBridge Liberia Corporation.</p>

  <?php if ($state === 'done'): ?>
    <p class="good">✓ Setup complete. The database is ready and setup is now locked.</p>
    <pre><?= $h($log) ?></pre>
    <p><strong>Next:</strong> delete <code>public/install.php</code> in File Manager, then sign in at <a href="admin/login">/admin</a> with ADMIN_EMAIL and ADMIN_INITIAL_PASSWORD — you will be asked to choose a new password. Remove ADMIN_INITIAL_PASSWORD and INSTALL_KEY from .env afterwards.</p>
    <a class="btn" href="./">Open HerHealth</a>
  <?php elseif ($state === 'done-before'): ?>
    <p class="good">HerHealth is already set up on this server. Setup is locked.</p>
    <p>For safety, delete <code>public/install.php</code> in File Manager.</p>
    <a class="btn" href="./">Open HerHealth</a>
  <?php else: ?>
    <h2>Server check</h2>
    <ul>
      <?php foreach ($checks as [$label, $ok, $detail]): ?>
        <li><span class="<?= $ok ? 'ok' : 'no' ?>"><?= $ok ? '✓' : '✗' ?></span><div><?= $h($label) ?><small><?= $h($detail) ?></small></div></li>
      <?php endforeach; ?>
    </ul>
    <?php if ($message): ?><p class="msg"><?= $h($message) ?></p><?php endif; ?>
    <?php if ($log): ?><pre><?= $h($log) ?></pre><?php endif; ?>
    <?php if ($allOk): ?>
      <h2>Install</h2>
      <p>This creates all tables and loads the articles, safety tests and first admin. Enter the <code>INSTALL_KEY</code> from your .env file.</p>
      <form method="post" autocomplete="off">
        <label for="k">Setup key (INSTALL_KEY)</label>
        <input id="k" name="install_key" type="password" required>
        <button>Set up HerHealth</button>
      </form>
    <?php else: ?>
      <p class="msg">Fix the items marked ✗, then reload this page.</p>
    <?php endif; ?>
  <?php endif; ?>
</main>
</body>
</html>
