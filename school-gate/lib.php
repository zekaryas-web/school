<?php
declare(strict_types=1);
$CFG = require __DIR__ . '/config.php';
date_default_timezone_set($CFG['timezone']);
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
  session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS'])]);
  session_start();
}

function cfg(string $k) { global $CFG; return $CFG[$k] ?? null; }
function db(): PDO {
  static $pdo = null;
  if (!$pdo) {
    $d = cfg('db');
    $pdo = new PDO("mysql:host={$d['host']};dbname={$d['name']};charset={$d['charset']}", $d['user'], $d['pass'],
      [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
  }
  return $pdo;
}
function db_val(string $sql, array $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s->fetchColumn(); }
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function csrf(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf()) . '">'; }
function csrf_check(): void {
  if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) { http_response_code(419); exit('Form expired. Go back, reload the page and try again.'); }
}
function user(): ?array { return $_SESSION['user'] ?? null; }
function require_login(bool $adminOnly = false): void {
  if (!user()) { header('Location: login.php'); exit; }
  if ($adminOnly && user()['role'] !== 'admin') { http_response_code(403); exit('Admins only.'); }
}
function redirect(string $u): void { header("Location: $u"); exit; }
function flash(string $m, bool $err = false): void { $_SESSION['flash'] = $m; $_SESSION['flash_err'] = $err; }

function page_header(string $title, string $active = ''): void {
  $nav = ['index.php'=>'Dashboard','gate.php'=>'Gate','students.php'=>'Students','cards.php'=>'ID cards','attendance.php'=>'Attendance','notifications.php'=>'Messages'];
  if (user() && user()['role'] === 'admin') { $nav['users.php'] = 'Users'; $nav['settings.php'] = 'Settings'; }
  echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title) . ' – ' . e(cfg('school_name')) . '</title><link rel="stylesheet" href="assets/style.css"><link rel="manifest" href="manifest.webmanifest"><meta name="theme-color" content="#14213d"><link rel="apple-touch-icon" href="assets/icon-192.png"></head><body><header class="top"><strong>' . e(cfg('school_name')) . '</strong><nav>';
  foreach ($nav as $f => $l) echo '<a href="' . $f . '"' . ($active === $f ? ' class="on"' : '') . '>' . e($l) . '</a>';
  echo '<a href="logout.php">Sign out</a></nav></header><main>';
  if (!empty($_SESSION['flash'])) { echo '<p class="flash' . (!empty($_SESSION['flash_err']) ? ' err' : '') . '">' . e($_SESSION['flash']) . '</p>'; unset($_SESSION['flash'], $_SESSION['flash_err']); }
  echo '<h1>' . e($title) . '</h1>';
}
function page_footer(): void {
  echo '</main><script>if("serviceWorker" in navigator){navigator.serviceWorker.register("sw.js")}var dp;window.addEventListener("beforeinstallprompt",function(e){e.preventDefault();dp=e;var n=document.querySelector(".top nav");if(!n)return;var b=document.createElement("button");b.className="ghost";b.style.color="inherit";b.textContent="Install app";b.onclick=function(){dp.prompt();b.remove()};n.appendChild(b)})</script></body></html>';
}

function normalize_phone(string $p): string {
  $p = preg_replace('/[^\d+]/', '', trim($p));
  if ($p === '') return '';
  if (preg_match('/^0\d{9}$/', $p)) return '+251' . substr($p, 1);
  if (preg_match('/^251\d{9}$/', $p)) return '+' . $p;
  return $p;
}
function save_photo(?array $f): ?string {
  if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
  if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 2 * 1024 * 1024) throw new RuntimeException('Photo must be a JPG, PNG or WebP under 2 MB.');
  $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
  $ext = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime] ?? null;
  if (!$ext || !@getimagesize($f['tmp_name'])) throw new RuntimeException('Photo must be a JPG, PNG or WebP image.');
  $name = bin2hex(random_bytes(12)) . '.' . $ext;
  if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/uploads/' . $name)) throw new RuntimeException('Could not save the photo. Check that uploads/ is writable.');
  return $name;
}

/* ---------- Scan logic ---------- */
function render_msg(string $event, array $s): string {
  return strtr(cfg('templates')[$event], ['{name}'=>$s['full_name'],'{school}'=>cfg('school_name'),'{time}'=>date('h:i A'),'{date}'=>date('d M Y')]);
}
function process_scan(string $code, string $device = 'gate', ?int $userId = null, bool $sendNow = true): array {
  $pdo = db(); $code = strtoupper(trim($code));
  $pdo->beginTransaction();
  try {
    $st = $pdo->prepare('SELECT * FROM students WHERE code=? AND active=1 FOR UPDATE'); $st->execute([$code]); $s = $st->fetch();
    if (!$s) { $pdo->rollBack(); return ['ok'=>false,'error'=>'Unknown or inactive student ID.']; }
    $l = db_val('SELECT scanned_at FROM attendance WHERE student_id=? ORDER BY id DESC LIMIT 1', [$s['id']]);
    if ($l && time() - strtotime($l) < (int)cfg('debounce_seconds')) {
      $pdo->rollBack(); return ['ok'=>false,'duplicate'=>true,'error'=>'Already scanned a moment ago.','name'=>$s['full_name']];
    }
    $event = $s['is_inside'] ? 'out' : 'in'; $now = date('Y-m-d H:i:s');
    $pdo->prepare('INSERT INTO attendance(student_id,event_type,scanned_at,device,verified_by) VALUES(?,?,?,?,?)')->execute([$s['id'],$event,$now,substr($device,0,40),$userId]);
    $aid = (int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE students SET is_inside=? WHERE id=?')->execute([$event === 'in' ? 1 : 0, $s['id']]);
    $msg = render_msg($event, $s);
    $g = $pdo->prepare('SELECT * FROM guardians WHERE student_id=?'); $g->execute([$s['id']]);
    $ins = $pdo->prepare('INSERT INTO notifications(attendance_id,guardian_id,channel,destination,message,created_at) VALUES(?,?,?,?,?,?)');
    $n = 0;
    foreach ($g->fetchAll() as $gd) {
      if (in_array($gd['channel'], ['sms','both'], true) && $gd['phone'] !== '') { $ins->execute([$aid,$gd['id'],'sms',$gd['phone'],$msg,$now]); $n++; }
      if (in_array($gd['channel'], ['email','both'], true) && $gd['email'] !== '') { $ins->execute([$aid,$gd['id'],'email',$gd['email'],$msg,$now]); $n++; }
    }
    $pdo->commit();
  } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
  if ($sendNow) send_pending($aid);
  return ['ok'=>true,'event'=>$event,'name'=>$s['full_name'],'time'=>date('h:i A', strtotime($now)),'notifications'=>$n,'attendance_id'=>$aid];
}

/* ---------- Sending ---------- */
function http_post(string $url, array $fields, array $headers = [], ?string $userpwd = null, bool $json = false): string {
  $ch = curl_init($url);
  if ($json) { $headers[] = 'Content-Type: application/json'; $body = json_encode($fields); } else { $body = http_build_query($fields); }
  curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>$body, CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>10, CURLOPT_HTTPHEADER=>$headers]);
  if ($userpwd) curl_setopt($ch, CURLOPT_USERPWD, $userpwd);
  $r = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
  if ($r === false) throw new RuntimeException("Network error: $err");
  if ($code >= 300) throw new RuntimeException("Provider returned HTTP $code: " . mb_substr((string)$r, 0, 150));
  return (string)$r;
}
function log_message(string $line): void { file_put_contents(__DIR__ . '/storage/messages.log', date('c') . " $line\n", FILE_APPEND); }
function send_sms(string $to, string $text): void {
  $c = cfg('sms'); $to = normalize_phone($to);
  if ($to === '') throw new RuntimeException('No phone number');
  $need = ['afromessage'=>'afromessage_token', 'africastalking'=>'at_api_key', 'twilio'=>'twilio_token'];
  if (isset($need[$c['provider']]) && trim((string)$c[$need[$c['provider']]]) === '') throw new RuntimeException('SMS provider "' . $c['provider'] . '" is selected but its key is empty in config.php');
  switch ($c['provider']) {
    case 'afromessage':
      $f = ['to'=>$to, 'message'=>$text];
      if ($c['afromessage_sender'] !== '') $f['sender'] = $c['afromessage_sender'];
      if ($c['afromessage_identifier'] !== '') $f['from'] = $c['afromessage_identifier'];
      $r = http_post('https://api.afromessage.com/api/send', $f, ['Authorization: Bearer ' . $c['afromessage_token']], null, true);
      $j = json_decode($r, true);
      if (is_array($j) && isset($j['acknowledge']) && $j['acknowledge'] !== 'success') throw new RuntimeException('AfroMessage: ' . mb_substr($r, 0, 150));
      break;
    case 'africastalking':
      $f = ['username'=>$c['at_username'], 'to'=>$to, 'message'=>$text]; if ($c['at_sender']) $f['from'] = $c['at_sender'];
      http_post('https://api.africastalking.com/version1/messaging', $f, ['apiKey: ' . $c['at_api_key'], 'Accept: application/json']); break;
    case 'twilio':
      http_post("https://api.twilio.com/2010-04-01/Accounts/{$c['twilio_sid']}/Messages.json", ['To'=>$to, 'From'=>$c['twilio_from'], 'Body'=>$text], [], $c['twilio_sid'] . ':' . $c['twilio_token']); break;
    default: log_message("SMS $to: $text");
  }
}

function smtp_read($fp): array {
  $code = 0; $text = '';
  while (($line = fgets($fp, 515)) !== false) {
    $text .= $line; $code = (int)substr($line, 0, 3);
    if (isset($line[3]) && $line[3] === ' ') break;
  }
  return [$code, $text];
}
function smtp_cmd($fp, string $cmd, array $ok): string {
  if ($cmd !== '') fwrite($fp, $cmd . "\r\n");
  [$c, $t] = smtp_read($fp);
  if (!in_array($c, $ok, true)) throw new RuntimeException('SMTP ' . $c . ': ' . trim(mb_substr($t, 0, 150)));
  return $t;
}
function smtp_send(array $c, string $to, string $subject, string $body): void {
  if (trim((string)$c['smtp_host']) === '') throw new RuntimeException('SMTP host is empty in config.php');
  $secure = $c['smtp_secure'];
  $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : '') . $c['smtp_host'] . ':' . (int)$c['smtp_port'], $en, $es, 10, STREAM_CLIENT_CONNECT);
  if (!$fp) throw new RuntimeException("Cannot connect to the mail server: $es");
  stream_set_timeout($fp, 10);
  try {
    $me = preg_replace('/[^A-Za-z0-9.-]/', '', $_SERVER['SERVER_NAME'] ?? 'localhost') ?: 'localhost';
    smtp_cmd($fp, '', [220]);
    smtp_cmd($fp, "EHLO $me", [250]);
    if ($secure === 'tls') {
      smtp_cmd($fp, 'STARTTLS', [220]);
      if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('TLS handshake with the mail server failed');
      smtp_cmd($fp, "EHLO $me", [250]);
    }
    if ($c['smtp_user'] !== '') {
      smtp_cmd($fp, 'AUTH LOGIN', [334]);
      smtp_cmd($fp, base64_encode($c['smtp_user']), [334]);
      smtp_cmd($fp, base64_encode($c['smtp_pass']), [235]);
    }
    $from = str_replace(["\r", "\n", '<', '>'], '', $c['from']);
    $to = str_replace(["\r", "\n", '<', '>'], '', $to);
    smtp_cmd($fp, "MAIL FROM:<$from>", [250]);
    smtp_cmd($fp, "RCPT TO:<$to>", [250, 251]);
    smtp_cmd($fp, 'DATA', [354]);
    $enc = fn(string $s) => '=?UTF-8?B?' . base64_encode(str_replace(["\r", "\n"], ' ', $s)) . '?=';
    $domain = substr(strrchr($from, '@') ?: '@localhost', 1);
    $headers = [
      'Date: ' . date('r'),
      'From: ' . $enc($c['from_name']) . " <$from>",
      "To: <$to>",
      'Subject: ' . $enc($subject),
      'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . $domain . '>',
      'MIME-Version: 1.0',
      'Content-Type: text/plain; charset=UTF-8',
      'Content-Transfer-Encoding: base64',
    ];
    fwrite($fp, implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body)) . "\r\n.\r\n");
    smtp_cmd($fp, '', [250]);
    @fwrite($fp, "QUIT\r\n");
  } finally { fclose($fp); }
}
function send_email(string $to, string $text, ?string $subject = null): void {
  $c = cfg('email'); $subject = $subject ?? (cfg('school_name') . ' attendance');
  if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Invalid email address');
  switch ($c['mode']) {
    case 'smtp': smtp_send($c, $to, $subject, $text); break;
    case 'mail':
      $h = 'From: ' . $c['from_name'] . ' <' . $c['from'] . ">\r\nContent-Type: text/plain; charset=UTF-8";
      if (!mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $text, $h)) throw new RuntimeException('mail() failed on this server. Use mode smtp instead.');
      break;
    default: log_message("EMAIL $to: $text");
  }
}

function send_pending(?int $attendanceId = null, int $limit = 50): int {
  $pdo = db(); $max = (int)cfg('max_attempts');
  $sql = "SELECT * FROM notifications WHERE status='pending' AND attempts<?" . ($attendanceId ? ' AND attendance_id=?' : '') . ' ORDER BY id LIMIT ' . (int)$limit;
  $st = $pdo->prepare($sql); $st->execute($attendanceId ? [$max, $attendanceId] : [$max]);
  $sent = 0;
  foreach ($st->fetchAll() as $n) {
    try {
      $n['channel'] === 'sms' ? send_sms($n['destination'], $n['message']) : send_email($n['destination'], $n['message']);
      $pdo->prepare("UPDATE notifications SET status='sent',attempts=attempts+1,sent_at=?,error=NULL WHERE id=?")->execute([date('Y-m-d H:i:s'), $n['id']]);
      $sent++;
    } catch (Throwable $ex) {
      $failed = $n['attempts'] + 1 >= $max;
      $pdo->prepare('UPDATE notifications SET attempts=attempts+1,status=?,error=? WHERE id=?')->execute([$failed ? 'failed' : 'pending', mb_substr($ex->getMessage(), 0, 250), $n['id']]);
    }
  }
  return $sent;
}
