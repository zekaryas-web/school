<?php
require __DIR__ . '/../lib.php';
header('Content-Type: application/json');
function out(array $d, int $c = 200): void { http_response_code($c); echo json_encode($d); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['ok'=>false,'error'=>'POST only'], 405);
$in = json_decode(file_get_contents('php://input'), true) ?: $_POST;
$action = $in['action'] ?? 'record';
$code = trim((string)($in['code'] ?? ''));
$key = $_SERVER['HTTP_X_DEVICE_KEY'] ?? '';
$byDevice = $key !== '' && hash_equals((string)cfg('device_key'), $key);
$u = user();
if (!$byDevice) {
  if (!$u) out(['ok'=>false,'error'=>'Not signed in. Reload the page.'], 401);
  if (!hash_equals(csrf(), (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) out(['ok'=>false,'error'=>'Session expired. Reload the page.'], 419);
}
session_write_close();
if ($code === '') out(['ok'=>false,'error'=>'No code received.'], 400);
try {
  if ($action === 'lookup') {
    $st = db()->prepare('SELECT code,full_name,grade,photo,is_inside FROM students WHERE code=? AND active=1');
    $st->execute([strtoupper($code)]); $s = $st->fetch();
    if (!$s) out(['ok'=>false,'error'=>'Unknown or inactive student ID.'], 404);
    out(['ok'=>true,'code'=>$s['code'],'name'=>$s['full_name'],'grade'=>$s['grade'],'photo'=>$s['photo'] ? 'uploads/' . $s['photo'] : null,'inside'=>(bool)$s['is_inside']]);
  }
  $device = $byDevice ? (string)($in['device'] ?? 'reader') : 'gate';
  $res = process_scan($code, $device, $u['id'] ?? null, false);
  if ($res['ok']) {
    // Answer the gate right away, then send the SMS and email in the background.
    $aid = (int)$res['attendance_id']; unset($res['attendance_id']);
    $body = json_encode($res);
    ignore_user_abort(true);
    $fast = function_exists('fastcgi_finish_request');
    if (!$fast) { header('Content-Length: ' . strlen($body)); header('Connection: close'); }
    echo $body;
    if ($fast) fastcgi_finish_request(); else { while (ob_get_level()) ob_end_flush(); flush(); }
    send_pending($aid);
    exit;
  }
  out($res, !empty($res['duplicate']) ? 200 : 404);
} catch (Throwable $ex) {
  out(['ok'=>false,'error'=>'Server error. Check the database connection.'], 500);
}
