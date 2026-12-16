<?php
require __DIR__ . '/lib.php'; require_login();
$today = date('Y-m-d 00:00:00');
$total   = (int)db_val('SELECT COUNT(*) FROM students WHERE active=1');
$inside  = (int)db_val('SELECT COUNT(*) FROM students WHERE active=1 AND is_inside=1');
$arrived = (int)db_val("SELECT COUNT(DISTINCT student_id) FROM attendance WHERE event_type='in' AND scanned_at>=?", [$today]);
$absent  = (int)db_val("SELECT COUNT(*) FROM students s WHERE s.active=1 AND NOT EXISTS (SELECT 1 FROM attendance a WHERE a.student_id=s.id AND a.event_type='in' AND a.scanned_at>=?)", [$today]);
$pend    = (int)db_val("SELECT COUNT(*) FROM notifications WHERE status='pending'");
$fail    = (int)db_val("SELECT COUNT(*) FROM notifications WHERE status='failed'");
$recent  = db()->query("SELECT a.scanned_at,a.event_type,s.full_name,s.code FROM attendance a JOIN students s ON s.id=a.student_id ORDER BY a.id DESC LIMIT 15")->fetchAll();
page_header('Dashboard', 'index.php'); ?>
<div class="stats">
  <div><b><?= $inside ?></b><span>inside school now</span></div>
  <div><b><?= $arrived ?></b><span>arrived today</span></div>
  <div><b><?= $absent ?></b><span>not arrived yet (of <?= $total ?>)</span></div>
  <div><b><?= $pend ?></b><span>messages waiting</span></div>
  <div><b class="<?= $fail ? 'bad' : '' ?>"><?= $fail ?></b><span>messages failed</span></div>
</div>
<div class="card"><h2>Latest scans</h2>
<table><thead><tr><th>Time</th><th>Student</th><th>Event</th></tr></thead><tbody>
<?php foreach ($recent as $r): ?>
<tr><td><?= e(date('d M, h:i A', strtotime($r['scanned_at']))) ?></td><td><?= e($r['full_name']) ?> <code><?= e($r['code']) ?></code></td>
<td><span class="pill <?= $r['event_type'] ?>"><?= $r['event_type'] === 'in' ? 'Entered' : 'Left' ?></span></td></tr>
<?php endforeach; if (!$recent): ?><tr><td colspan="3" class="muted">No scans yet. Open the Gate page to start.</td></tr><?php endif; ?>
</tbody></table></div>
<?php page_footer();
