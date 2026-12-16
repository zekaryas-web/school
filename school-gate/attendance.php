<?php
require __DIR__ . '/lib.php'; require_login();
$from = $_GET['from'] ?? date('Y-m-d'); $to = $_GET['to'] ?? date('Y-m-d');
$q = trim($_GET['q'] ?? ''); $ev = $_GET['event'] ?? '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = date('Y-m-d');
$sql = 'SELECT a.scanned_at,a.event_type,a.device,s.full_name,s.code,s.grade FROM attendance a JOIN students s ON s.id=a.student_id WHERE a.scanned_at BETWEEN ? AND ?';
$p = ["$from 00:00:00", "$to 23:59:59"];
if ($q !== '') { $sql .= ' AND (s.full_name LIKE ? OR s.code LIKE ?)'; $p[] = "%$q%"; $p[] = "%$q%"; }
if (in_array($ev, ['in', 'out'], true)) { $sql .= ' AND a.event_type=?'; $p[] = $ev; }
$sql .= ' ORDER BY a.id DESC LIMIT 5000';
$st = db()->prepare($sql); $st->execute($p); $rows = $st->fetchAll();
if (isset($_GET['csv'])) {
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="attendance_' . $from . '_' . $to . '.csv"');
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
  $safe = fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : $v;
  fputcsv($o, ['Time', 'Student', 'ID', 'Grade', 'Event', 'Device']);
  foreach ($rows as $r) fputcsv($o, [$r['scanned_at'], $safe($r['full_name']), $r['code'], $safe($r['grade']), $r['event_type'], $r['device']]);
  exit;
}
page_header('Attendance', 'attendance.php'); ?>
<form method="get" class="row card">
  <label>From<input type="date" name="from" value="<?= e($from) ?>"></label><label>To<input type="date" name="to" value="<?= e($to) ?>"></label>
  <label>Student<input name="q" value="<?= e($q) ?>" placeholder="Name or ID"></label>
  <label>Event<select name="event"><option value="">All</option><option value="in"<?= $ev === 'in' ? ' selected' : '' ?>>Entered</option><option value="out"<?= $ev === 'out' ? ' selected' : '' ?>>Left</option></select></label>
  <button>Show</button><button name="csv" value="1">Download CSV</button>
</form>
<div class="card wide"><table><thead><tr><th>Time</th><th>Student</th><th>Grade</th><th>Event</th><th>Device</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr><td><?= e(date('d M Y, h:i A', strtotime($r['scanned_at']))) ?></td><td><?= e($r['full_name']) ?> <code><?= e($r['code']) ?></code></td><td><?= e($r['grade']) ?></td>
<td><span class="pill <?= $r['event_type'] ?>"><?= $r['event_type'] === 'in' ? 'Entered' : 'Left' ?></span></td><td><?= e($r['device']) ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="5" class="muted">No scans match these filters.</td></tr><?php endif; ?>
</tbody></table></div>
<?php page_footer();
