<?php
declare(strict_types=1);

/**
 * HerHealth — emergency admin password reset for hosts without SSH.
 *
 * 1. Add a line RESET_KEY=<any long random text, 16+ characters> to .env
 * 2. Upload this file to public/ and open https://your-domain/reset-admin.php
 * 3. Enter the RESET_KEY, the admin e-mail and a new password → the account is unlocked and the new
 *    password set (you are asked to change it again at first sign-in).
 * 4. DELETE this file and the RESET_KEY line from .env afterwards.
 *
 * Refuses to work when RESET_KEY is missing/short; wrong keys are slowed down and logged in the audit log.
 */
define('HH_WEB_INSTALL', true);
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

require_once dirname(__DIR__) . '/app/bootstrap.php';
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$key = (string) env('RESET_KEY', '');
$msg = ''; $ok = false; $emails = [];

try { $emails = array_column(Db::all('SELECT email FROM admin_users WHERE role = "ADMIN" ORDER BY id'), 'email'); }
catch (Throwable) { $msg = 'Cannot connect to the database — check the DB_ settings in .env.'; }

if (strlen($key) < 16) {
    $msg = 'Reset is disabled. Add RESET_KEY=… (16+ characters) to .env, save, and reload this page.';
} elseif (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !$msg) {
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $pw = (string) ($_POST['password'] ?? '');
    if (!hash_equals($key, (string) ($_POST['reset_key'] ?? ''))) {
        sleep(3);
        audit('admin_reset_failed', 'admin_user', null, 'wrong reset key', null);
        $msg = 'The reset key does not match RESET_KEY in .env.';
    } elseif ($pw !== ($_POST['password2'] ?? '')) {
        $msg = 'The two passwords do not match.';
    } elseif ($err = Auth::validPassword($pw)) {
        $msg = $err;
    } else {
        $u = Db::one('SELECT id FROM admin_users WHERE email = ?', [$email]);
        if (!$u) {
            $msg = 'No admin account with that e-mail.';
        } else {
            Db::run('UPDATE admin_users SET password_hash = ?, is_active = 1, failed_attempts = 0, locked_until = NULL, must_change_password = 1 WHERE id = ?',
                [password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
            audit('admin_password_reset', 'admin_user', (string) $u['id'], 'reset via reset-admin.php', null);
            $ok = true;
        }
    }
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>HerHealth admin reset</title>
<style>
  body { margin: 0; font: 16px/1.55 system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; background: #f7f2f5; color: #241a22; }
  main { width: min(520px, 100% - 32px); margin: 40px auto; background: #fff; border-radius: 20px; padding: 24px; box-shadow: 0 10px 30px rgba(60,20,50,.1); }
  h1 { margin: 0 0 6px; color: #7a2f68; } label { display: block; font-weight: 600; margin-top: 12px; }
  input { width: 100%; padding: 12px; border: 1.5px solid #ddd; border-radius: 12px; font: inherit; box-sizing: border-box; }
  button { margin-top: 16px; padding: 12px 20px; border: 0; border-radius: 999px; background: #7a2f68; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
  .msg { background: #fdecea; color: #b3261e; padding: 10px 14px; border-radius: 12px; font-weight: 600; }
  .good { background: #e6f6ec; color: #1b7a45; padding: 12px 14px; border-radius: 12px; font-weight: 600; } .muted { color: #6a5a66; }
</style></head>
<body><main>
  <h1>Reset admin password</h1>
  <?php if ($ok): ?>
    <p class="good">✓ Password reset. The account is unlocked.</p>
    <p><strong>Now:</strong> delete <code>public/reset-admin.php</code> and the <code>RESET_KEY</code> line in .env, then sign in at <a href="admin/login">/admin/login</a>. You will be asked to choose a new password.</p>
  <?php else: ?>
    <?php if ($msg): ?><p class="msg"><?= $h($msg) ?></p><?php endif; ?>
    <?php if (strlen($key) >= 16 && $emails): ?>
      <form method="post" autocomplete="off">
        <label for="k">Reset key (RESET_KEY in .env)</label><input id="k" name="reset_key" type="password" required>
        <label for="e">Admin e-mail</label><input id="e" name="email" type="email" required>
        <label for="p">New password (12+ characters, letters and numbers)</label><input id="p" name="password" type="password" minlength="12" required autocomplete="new-password">
        <label for="p2">New password again</label><input id="p2" name="password2" type="password" minlength="12" required autocomplete="new-password">
        <button>Reset password</button>
      </form>
    <?php endif; ?>
  <?php endif; ?>
</main></body></html>
