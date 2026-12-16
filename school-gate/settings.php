<?php
require __DIR__ . '/lib.php'; require_login(true);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  try {
    if (($_POST['action'] ?? '') === 'sms') {
      $to = normalize_phone($_POST['phone'] ?? '');
      if ($to === '') throw new RuntimeException('Enter a phone number.');
      send_sms($to, 'Test from ' . cfg('school_name') . ': SMS is working.');
      $p = cfg('sms')['provider'];
      flash($p === 'log' ? "Test mode: the SMS to $to was only written to storage/messages.log. Set a real provider in config.php." : "SMS accepted by $p for $to. It should arrive in a few seconds.");
    } else {
      $to = trim($_POST['email'] ?? '');
      send_email($to, 'This is a test email from ' . cfg('school_name') . '. Email is working.', 'Test email');
      $m = cfg('email')['mode'];
      flash($m === 'log' ? "Test mode: the email to $to was only written to storage/messages.log. Set mode smtp in config.php." : "Email sent to $to using $m. Check the inbox and spam folder.");
    }
  } catch (Throwable $ex) { flash('Failed: ' . $ex->getMessage(), true); }
  redirect('settings.php');
}
$sms = cfg('sms')['provider']; $mail = cfg('email')['mode'];
$old = (int)db_val("SELECT COUNT(*) FROM notifications WHERE status='pending' AND created_at < ?", [date('Y-m-d H:i:s', time() - 600)]);
$checks = [
  ['PHP 8.1 or newer', PHP_VERSION_ID >= 80100, PHP_VERSION],
  ['PHP curl (needed for SMS)', extension_loaded('curl'), ''],
  ['PHP openssl (needed for SMTP TLS)', extension_loaded('openssl'), ''],
  ['PHP pdo_mysql, fileinfo, mbstring', extension_loaded('pdo_mysql') && extension_loaded('fileinfo') && extension_loaded('mbstring'), ''],
  ['uploads/ is writable', is_writable(__DIR__ . '/uploads'), ''],
  ['storage/ is writable', is_writable(__DIR__ . '/storage'), ''],
  ['HTTPS (camera and NFC need it)', !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https', ''],
  ['device_key was changed', cfg('device_key') !== 'CHANGE_ME_TO_A_LONG_RANDOM_STRING', ''],
  ['SMS is real (not log mode)', $sms !== 'log', 'provider: ' . $sms],
  ['Email is real (not log mode)', $mail !== 'log', 'mode: ' . $mail],
  ['Retry job is running (no message waiting over 10 min)', $old === 0, $old ? "$old waiting. Add the cron job." : ''],
];
page_header('Settings and tests', 'settings.php'); ?>
<div class="card"><h2>System check</h2><table><tbody>
<?php foreach ($checks as [$label, $ok, $note]): ?>
<tr><td><?= e($label) ?></td><td><span class="pill <?= $ok ? 'in' : 'out' ?>"><?= $ok ? 'OK' : 'Fix' ?></span></td><td class="muted"><?= e($note) ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<div class="card"><h2>Send a test</h2>
<form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="sms">
<label>Phone number<input name="phone" placeholder="0911 000 000" required></label><button>Send test SMS</button></form>
<form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="email">
<label>Email address<input type="email" name="email" required></label><button>Send test email</button></form>
<p class="muted">Providers are set in <code>config.php</code>. If a test fails, the exact error from the provider or mail server is shown above.</p></div>
<?php page_footer();
